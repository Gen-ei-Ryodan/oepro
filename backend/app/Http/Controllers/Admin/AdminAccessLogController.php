<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminAccessLogController extends Controller
{
    private const DEFAULT_LOG_PATHS = [
        '/home/alurelab/access-logs/oepro.id.alurelab.com-ssl_log',
        '/home/alurelab/access-logs/oepro.id.alurelab.com',
    ];

    public function index(Request $request)
    {
        $period = $request->get('period', 'all'); // today, 7d, all, custom
        $startDate = trim((string) $request->get('start_date', ''));
        $endDate = trim((string) $request->get('end_date', ''));
        $query = trim((string) $request->get('q', ''));

        $parsed = $this->parseLogs($period, $startDate, $endDate, $query);

        return view('admin.logs.index', [
            'stats' => $parsed['stats'],
            'topPages' => $parsed['top_pages'],
            'topReferrers' => $parsed['top_referrers'],
            'topIps' => $parsed['top_ips'],
            'devices' => $parsed['devices'],
            'browsers' => $parsed['browsers'],
            'dailyHits' => $parsed['daily_hits'],
            'recentLogs' => array_slice($parsed['entries'], 0, 100),
            'logFiles' => $parsed['files'],
            'period' => $period,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'query' => $query,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $period = $request->get('period', 'all');
        $startDate = trim((string) $request->get('start_date', ''));
        $endDate = trim((string) $request->get('end_date', ''));
        $query = trim((string) $request->get('q', ''));

        $parsed = $this->parseLogs($period, $startDate, $endDate, $query);
        $filename = 'oepro-access-logs-' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($parsed) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Waktu', 'IP', 'Method', 'Path', 'Status', 'Bytes', 'Device', 'Browser', 'Referrer', 'User Agent']);

            foreach ($parsed['entries'] as $row) {
                fputcsv($handle, [
                    $row['time_formatted'],
                    $row['ip'],
                    $row['method'],
                    $row['path'],
                    $row['status'],
                    $row['bytes'],
                    $row['device'],
                    $row['browser'],
                    $row['referrer'],
                    $row['user_agent'],
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function getLogPaths(): array
    {
        $envPaths = env('ACCESS_LOG_PATHS');
        if ($envPaths) {
            return array_values(array_filter(array_map('trim', explode(',', $envPaths))));
        }

        return self::DEFAULT_LOG_PATHS;
    }

    private function parseLogs(string $period, string $startDate, string $endDate, string $query): array
    {
        $paths = $this->getLogPaths();
        $entries = [];
        $filesInfo = [];

        $rangeStart = null;
        $rangeEnd = null;

        if ($startDate !== '' || $endDate !== '') {
            $rangeStart = $startDate !== '' ? Carbon::parse($startDate)->startOfDay() : null;
            $rangeEnd = $endDate !== '' ? Carbon::parse($endDate)->endOfDay() : null;
        } else {
            $rangeStart = match ($period) {
                'today' => Carbon::today(),
                '7d' => Carbon::now()->subDays(7)->startOfDay(),
                default => null,
            };
        }

        $pattern = '/^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) ([^"]*) [^"]*" (\d{3}) (\S+) "([^"]*)" "([^"]*)"/';

        foreach ($paths as $path) {
            $exists = is_file($path) && is_readable($path);
            $filesInfo[] = [
                'path' => $path,
                'readable' => $exists,
                'size' => $exists ? filesize($path) : 0,
            ];

            if (!$exists) {
                continue;
            }

            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!$lines) {
                continue;
            }

            foreach ($lines as $line) {
                if (!preg_match($pattern, $line, $m)) {
                    continue;
                }

                [, $ip, $rawTime, $method, $requestPath, $status, $bytes, $referrer, $ua] = $m;

                // Skip internal health/asset noise? Keep all or parse timestamp
                try {
                    $dt = Carbon::createFromFormat('d/M/Y:H:i:s O', $rawTime);
                } catch (\Throwable $e) {
                    continue;
                }

                if ($rangeStart && $dt->lt($rangeStart)) {
                    continue;
                }
                if ($rangeEnd && $dt->gt($rangeEnd)) {
                    continue;
                }

                $cleanPath = strtok($requestPath, '?') ?: $requestPath;

                if ($query !== '') {
                    $haystack = strtolower($ip . ' ' . $requestPath . ' ' . $referrer . ' ' . $ua);
                    if (!str_contains($haystack, strtolower($query))) {
                        continue;
                    }
                }

                $device = $this->detectDevice($ua);
                $browser = $this->detectBrowser($ua);

                $entries[] = [
                    'timestamp' => $dt->timestamp,
                    'date' => $dt->format('Y-m-d'),
                    'time_formatted' => $dt->format('d M Y H:i:s'),
                    'ip' => $ip,
                    'method' => $method,
                    'path' => $cleanPath,
                    'status' => (int) $status,
                    'bytes' => $bytes === '-' ? 0 : (int) $bytes,
                    'referrer' => $referrer === '-' ? 'Direct' : $referrer,
                    'user_agent' => $ua,
                    'device' => $device,
                    'browser' => $browser,
                ];
            }
        }

        // Urutkan terbaru dulu
        usort($entries, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        $uniqueIps = [];
        $pages = [];
        $referrers = [];
        $devices = ['Desktop' => 0, 'Mobile' => 0];
        $browsers = [];
        $dailyHits = [];

        foreach ($entries as $entry) {
            $uniqueIps[$entry['ip']] = ($uniqueIps[$entry['ip']] ?? 0) + 1;

            if (!$this->isStaticAsset($entry['path'])) {
                $pages[$entry['path']] = ($pages[$entry['path']] ?? 0) + 1;
            }

            if ($entry['referrer'] !== 'Direct' && !str_contains($entry['referrer'], 'oepro.id')) {
                $host = parse_url($entry['referrer'], PHP_URL_HOST) ?: $entry['referrer'];
                $referrers[$host] = ($referrers[$host] ?? 0) + 1;
            }

            $devices[$entry['device']] = ($devices[$entry['device']] ?? 0) + 1;
            $browsers[$entry['browser']] = ($browsers[$entry['browser']] ?? 0) + 1;
            $dailyHits[$entry['date']] = ($dailyHits[$entry['date']] ?? 0) + 1;
        }

        arsort($uniqueIps);
        arsort($pages);
        arsort($referrers);
        arsort($browsers);
        ksort($dailyHits);

        return [
            'entries' => $entries,
            'files' => $filesInfo,
            'stats' => [
                'total_hits' => count($entries),
                'unique_ips' => count($uniqueIps),
                'top_page' => array_key_first($pages) ?? '-',
                'mobile_count' => $devices['Mobile'] ?? 0,
                'desktop_count' => $devices['Desktop'] ?? 0,
            ],
            'top_pages' => array_slice($pages, 0, 10, true),
            'top_referrers' => array_slice($referrers, 0, 10, true),
            'top_ips' => array_slice($uniqueIps, 0, 10, true),
            'devices' => $devices,
            'browsers' => array_slice($browsers, 0, 8, true),
            'daily_hits' => $dailyHits,
        ];
    }

    private function isStaticAsset(string $path): bool
    {
        return (bool) preg_match('/\.(css|js|png|jpg|jpeg|gif|webp|svg|ico|woff2?|ttf|map)$/i', $path);
    }

    private function isBot(string $ua): bool
    {
        return (bool) preg_match('/bot|crawl|spider|slurp|mediapartners|bingpreview|facebookexternalhit|whatsapp|telegram|python|curl|wget|headless/i', $ua);
    }

    private function detectDevice(string $ua): string
    {
        return preg_match('/mobile|android|iphone|ipad|ipod/i', $ua) ? 'Mobile' : 'Desktop';
    }

    private function detectBrowser(string $ua): string
    {
        if (str_contains($ua, 'Edg/')) {
            return 'Edge';
        }
        if (str_contains($ua, 'Chrome/') && !str_contains($ua, 'Chromium')) {
            return 'Chrome';
        }
        if (str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome/')) {
            return 'Safari';
        }
        if (str_contains($ua, 'Firefox/')) {
            return 'Firefox';
        }
        if (str_contains($ua, 'OPR/') || str_contains($ua, 'Opera')) {
            return 'Opera';
        }

        return 'Other';
    }
}
