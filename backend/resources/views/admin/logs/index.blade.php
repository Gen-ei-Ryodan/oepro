@extends('layouts.admin')

@section('title', 'Log Kunjungan - Admin OEPRO')
@section('page-title', 'Analisa Log Kunjungan (Real-time)')

@section('header-actions')
<a href="{{ route('admin.log.export', request()->only(['period', 'start_date', 'end_date', 'q'])) }}"
   class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 sm:py-2.5 bg-primary hover:bg-dark text-white text-xs font-bold rounded-xl transition shadow-xs whitespace-nowrap">
    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
    </svg>
    <span class="hidden sm:inline">Export CSV</span>
    <span class="sm:hidden">CSV</span>
</a>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Filter Bar --}}
    <div class="bg-white p-4 sm:p-5 rounded-2xl border border-gray-200 shadow-2xs">
        <form method="GET" action="{{ route('admin.log.index') }}" class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
            <div class="relative flex-1 max-w-md">
                <input type="text" name="q" value="{{ $query }}" placeholder="Cari IP, path URL, atau referrer..."
                       class="w-full pl-9 pr-4 py-2 text-xs bg-gray-50 border border-gray-200 rounded-xl text-gray-900 focus:bg-white focus:border-primary focus:outline-hidden transition">
                <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>

            <div class="grid grid-cols-1 sm:flex sm:flex-wrap items-center gap-2">
                <select name="period" onchange="this.form.submit()" class="w-full sm:w-auto text-xs bg-gray-50 border border-gray-200 rounded-xl px-3 py-2.5 sm:py-2 text-gray-700 focus:outline-hidden">
                    <option value="all" {{ $period === 'all' ? 'selected' : '' }}>Semua Log Tersedia</option>
                    <option value="today" {{ $period === 'today' ? 'selected' : '' }}>Hari Ini</option>
                    <option value="7d" {{ $period === '7d' ? 'selected' : '' }}>7 Hari Terakhir</option>
                </select>

                <div class="grid grid-cols-1 sm:flex items-center gap-2 min-w-0">
                    <input type="date" name="start_date" value="{{ $startDate }}" title="Dari tanggal"
                           class="w-full min-w-0 sm:w-auto text-xs bg-gray-50 border border-gray-200 rounded-xl px-3 py-2.5 sm:py-2 text-gray-700 focus:outline-hidden">
                    <span class="hidden sm:inline text-xs text-gray-400">s/d</span>
                    <input type="date" name="end_date" value="{{ $endDate }}" title="Sampai tanggal"
                           class="w-full min-w-0 sm:w-auto text-xs bg-gray-50 border border-gray-200 rounded-xl px-3 py-2.5 sm:py-2 text-gray-700 focus:outline-hidden">
                </div>

                <button type="submit" class="w-full sm:w-auto px-4 py-2.5 sm:py-2 bg-gray-100 hover:bg-gray-200 text-xs font-bold rounded-xl text-gray-800 transition">
                    Terapkan
                </button>
            </div>
        </form>
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Total Hits</div>
            <div class="text-2xl font-extrabold text-gray-900 mt-1">{{ number_format($stats['total_hits']) }}</div>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Unique Visitor (IP)</div>
            <div class="text-2xl font-extrabold text-gray-900 mt-1">{{ number_format($stats['unique_ips']) }}</div>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Halaman Terpopuler</div>
            <div class="text-sm font-bold text-gray-900 mt-2 truncate" title="{{ $stats['top_page'] }}">{{ $stats['top_page'] }}</div>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-2xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Mobile vs Desktop</div>
            <div class="text-sm font-bold text-gray-900 mt-2">
                {{ number_format($stats['mobile_count']) }} Mobile / {{ number_format($stats['desktop_count']) }} Desktop
            </div>
        </div>
    </div>

    {{-- Top Pages, Top Referrers & Top Unique IPs --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 font-bold text-xs uppercase tracking-wider text-gray-600">
                Top Halaman Dikunjungi
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($topPages as $path => $count)
                <div class="px-5 py-3 flex items-center justify-between gap-4 text-xs">
                    <span class="font-mono text-gray-800 truncate">{{ $path }}</span>
                    <span class="font-bold text-gray-900 shrink-0">{{ number_format($count) }}</span>
                </div>
                @empty
                <div class="px-5 py-6 text-center text-xs text-gray-400">Belum ada data halaman.</div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 font-bold text-xs uppercase tracking-wider text-gray-600">
                Top Referrer Eksternal
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($topReferrers as $ref => $count)
                <div class="px-5 py-3 flex items-center justify-between gap-4 text-xs">
                    <span class="text-gray-800 truncate">{{ $ref }}</span>
                    <span class="font-bold text-gray-900 shrink-0">{{ number_format($count) }}</span>
                </div>
                @empty
                <div class="px-5 py-6 text-center text-xs text-gray-400">Belum ada referrer eksternal.</div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 font-bold text-xs uppercase tracking-wider text-gray-600">
                Top IP Unik
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($topIps as $ip => $count)
                <div class="px-5 py-3 flex items-center justify-between gap-4 text-xs">
                    <span class="font-mono text-gray-800 truncate">{{ $ip }}</span>
                    <span class="font-bold text-gray-900 shrink-0">{{ number_format($count) }} hits</span>
                </div>
                @empty
                <div class="px-5 py-6 text-center text-xs text-gray-400">Belum ada data IP.</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Device, Browser & Daily Hits --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 font-bold text-xs uppercase tracking-wider text-gray-600">
                Perangkat
            </div>
            <div class="divide-y divide-gray-100">
                @foreach($devices as $device => $count)
                <div class="px-5 py-3 flex items-center justify-between text-xs">
                    <span class="text-gray-700">{{ $device }}</span>
                    <span class="font-bold text-gray-900">{{ number_format($count) }}</span>
                </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 font-bold text-xs uppercase tracking-wider text-gray-600">
                Browser
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($browsers as $browser => $count)
                <div class="px-5 py-3 flex items-center justify-between text-xs">
                    <span class="text-gray-700">{{ $browser }}</span>
                    <span class="font-bold text-gray-900">{{ number_format($count) }}</span>
                </div>
                @empty
                <div class="px-5 py-6 text-center text-xs text-gray-400">Belum ada data.</div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 font-bold text-xs uppercase tracking-wider text-gray-600">
                Kunjungan Harian
            </div>
            <div class="divide-y divide-gray-100 max-h-60 overflow-y-auto">
                @forelse($dailyHits as $date => $count)
                <div class="px-5 py-3 flex items-center justify-between text-xs">
                    <span class="font-mono text-gray-700">{{ $date }}</span>
                    <span class="font-bold text-gray-900">{{ number_format($count) }} hits</span>
                </div>
                @empty
                <div class="px-5 py-6 text-center text-xs text-gray-400">Belum ada data harian.</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Recent Logs Table --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <span class="font-bold text-xs uppercase tracking-wider text-gray-600">100 Aktivitas Terbaru</span>
            <span class="text-[11px] text-gray-400">
                Sumber: {{ collect($logFiles)->where('readable', true)->count() }}/{{ count($logFiles) }} file log aktif
            </span>
        </div>
        {{-- Mobile Card List --}}
        <div class="md:hidden divide-y divide-gray-100">
            @forelse($recentLogs as $log)
            <div class="p-4 space-y-1.5 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono font-bold text-gray-900">{{ $log['ip'] }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $log['status'] >= 400 ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                        {{ $log['status'] }}
                    </span>
                </div>
                <div class="font-mono text-gray-800 break-all">
                    <span class="font-bold text-gray-500 mr-1">{{ $log['method'] }}</span>{{ $log['path'] }}
                </div>
                <div class="flex items-center justify-between gap-2 text-[11px] text-gray-500">
                    <span>{{ $log['device'] }} · {{ $log['browser'] }}</span>
                    <span>{{ $log['time_formatted'] }}</span>
                </div>
                @if($log['referrer'] !== 'Direct')
                <div class="text-[11px] text-gray-400 truncate">Ref: {{ $log['referrer'] }}</div>
                @endif
            </div>
            @empty
            <div class="py-8 text-center text-xs text-gray-400">Tidak ada data log yang cocok dengan filter.</div>
            @endforelse
        </div>

        {{-- Desktop Table --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-gray-50 border-b border-gray-200 text-[10px] font-bold uppercase tracking-wider text-gray-500">
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4">IP</th>
                        <th class="py-3 px-4">Path</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Device / Browser</th>
                        <th class="py-3 px-4">Referrer</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recentLogs as $log)
                    <tr class="hover:bg-gray-50/70">
                        <td class="py-2.5 px-4 whitespace-nowrap text-gray-600">{{ $log['time_formatted'] }}</td>
                        <td class="py-2.5 px-4 whitespace-nowrap font-mono text-gray-800">{{ $log['ip'] }}</td>
                        <td class="py-2.5 px-4 font-mono text-gray-800 max-w-xs truncate" title="{{ $log['path'] }}">
                            <span class="font-bold text-gray-500 mr-1">{{ $log['method'] }}</span>{{ $log['path'] }}
                        </td>
                        <td class="py-2.5 px-4 whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $log['status'] >= 400 ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                                {{ $log['status'] }}
                            </span>
                        </td>
                        <td class="py-2.5 px-4 whitespace-nowrap text-gray-700">{{ $log['device'] }} · {{ $log['browser'] }}</td>
                        <td class="py-2.5 px-4 text-gray-500 max-w-xs truncate" title="{{ $log['referrer'] }}">{{ $log['referrer'] }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-8 text-center text-gray-400">Tidak ada data log yang cocok dengan filter.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
