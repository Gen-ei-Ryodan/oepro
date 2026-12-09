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
        $period = $request->get('period', 'all'); // today, 7d, all
        $botFilter = $request->get('bot', 'exclude'); // exclude, include, only
        $query = trim((string) $request->get('q', ''));

        $parsed = $this->parseLogs($period, $botFilter, $query);

        return view('admin.logs.index', [
            'stats' => $parsed['stats'],
            'topPages' => $parsed['top_pages'],
            'topReferrers' => $parsed['top_referrers'],
            'devices' => $parsed['devices'],
            'browsers' => $parsed['browsers'],
            'dailyHits' => $parsed['daily_hits'],
            'recentLogs' => array_slice($parsed['entries'], 0, 100),
            'logFiles' => $parsed['files'],
            'period' => $period,
            'botFilter' => $botFilter,
            'query' => $query,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $period = $request->get('period', 'all');
        $botFilter = $request->get('bot', 'exclude');
        $query = trim((string) $request->get('q', ''));

        $parsed = $this->parseLogs($period, $botFilter, $query);
        $filename = 'oepro-access-logs-' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($parsed) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Waktu', 'IP', 'Method', 'Path', 'Status', 'Bytes', 'Device', 'Browser', 'Bot', 'Referrer', 'User Agent']);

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
                    $row['is_bot'] ? 'Ya' : 'Tidak',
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

    private function parseLogs(string $period, string $botFilter, string $query): array
    {
        $paths = $this->getLogPaths();
        $entries = [];
        $filesInfo = [];

        $cutoff = match ($period) {
            'today' => Carbon::today(),
            '7d' => Carbon::now()->subDays(7)->startOfDay(),
            default => null,
        };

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

                if ($cutoff && $dt->lt($cutoff)) {
                    continue;
                }

                $isBot = $this->isBot($ua);
                if ($botFilter === 'exclude' && $isBot) {
                    continue;
                }
                if ($botFilter === 'only' && !$isBot) {
                    continue;
                }

                $cleanPath = strtok($requestPath, '?') ?: $requestPath;

                if ($query !== '') {
                    $haystack = strtolower($ip . ' ' . $requestPath . ' ' . $referrer . ' ' . $ua);
                    if (!str_contains($haystack, strtolower($query))) {
                        continue;
                    }
                }

                $device = $isBot ? 'Bot' : $this->detectDevice($ua);
                $browser = $isBot ? 'Bot/Crawler' : $this->detectBrowser($ua);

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
                    'is_bot' => $isBot,
                ];
            }
        }

        // Urutkan terbaru dulu
        usort($entries, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        $uniqueIps = [];
        $pages = [];
        $referrers = [];
        $devices = ['Desktop' => 0, 'Mobile' => 0, 'Bot' => 0];
        $browsers = [];
        $dailyHits = [];

        foreach ($entries as $entry) {
            $uniqueIps[$entry['ip']] = true;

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
