<x-admin-layout :title="__('Site analytics')">
    @include('admin._hub-tabs')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">@icon('📈') {{ __('Site analytics') }}</h4>
        <span class="text-muted small">{{ __('Last 30 days, built from the server access log') }}</span>
    </div>

    <p class="text-muted small">
        {{ __('Every request to the site (anonymous and bot traffic included). "Anonymous" means the request carried no session cookie — a fresh visitor or a bot, not necessarily a logged-out member. "Bot" matches known scanner/crawler signatures; the top-URIs list below keeps bot rows (tagged) rather than hiding them, since what\'s being probed is useful to see.') }}
    </p>

    <div class="card dc-card mb-4">
        <div class="card-header py-2">{{ __('Requests per day') }}</div>
        <div class="card-body">
            <canvas id="trafficHistoryChart" height="90"></canvas>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Response codes per day') }}</div>
                <div class="card-body">
                    <canvas id="statusChart" height="110"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-6 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Data transferred & avg. response time') }}</div>
                <div class="card-body">
                    <canvas id="volumeChart" height="110"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Browser') }}</div>
                <div class="card-body">
                    <canvas id="browserChart" height="140"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Device') }}</div>
                <div class="card-body">
                    <canvas id="deviceChart" height="140"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">@icon('🔒') {{ __('Failed logins per day') }}</div>
                <div class="card-body">
                    <canvas id="failedLoginsChart" height="140"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="card dc-card mb-4">
        <div class="card-header py-2">{{ __('Usage by hour & day of week') }}</div>
        <div class="card-body">
            <p class="text-muted small mb-2">{{ __('Bot/scanner traffic excluded — this shows when members actually use the site.') }}</p>
            @php
                $dowLabels = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
                $peak = max(array_merge(...array_map('array_values', $heatmap)) ?: [0]) ?: 1;
            @endphp
            <div class="table-responsive">
                <table class="table table-sm mb-0 text-center" style="font-size:0.7rem">
                    <thead>
                        <tr>
                            <th></th>
                            @for($h = 0; $h < 24; $h++)<th>{{ $h }}</th>@endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dowLabels as $dow => $label)
                            <tr>
                                <th class="text-start">{{ $label }}</th>
                                @for($h = 0; $h < 24; $h++)
                                    @php $v = $heatmap[$dow][$h] ?? 0; $alpha = $v > 0 ? 0.15 + 0.85 * ($v / $peak) : 0; @endphp
                                    <td style="background: rgba(13,110,253,{{ $alpha }});" title="{{ $label }} {{ $h }}:00 — {{ $v }}">{{ $v > 0 ? number_format($v) : '' }}</td>
                                @endfor
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-5 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Most attempted URIs') }}</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('URI') }}</th><th>{{ __('Type') }}</th><th class="text-end">{{ __('Hits') }}</th></tr></thead>
                        <tbody>
                        @forelse($topUris as $row)
                            <tr>
                                <td class="text-break small"><a href="{{ route('admin.analytics.uri', ['uri' => $row->uri]) }}"><code>{{ $row->uri }}</code></a></td>
                                <td>
                                    @if($row->is_bot)
                                        <span class="badge bg-secondary">{{ __('Bot/scan') }}</span>
                                    @else
                                        <span class="badge bg-success">{{ __('Browser') }}</span>
                                    @endif
                                </td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted text-center py-3">{{ __('No data yet — run php artisan traffic:sync-stats.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('IP addresses — real page access') }}</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('IP') }}</th><th class="text-end">{{ __('Hits') }}</th><th>{{ __('First/last seen') }}</th></tr></thead>
                        <tbody>
                        @forelse($ipVisits as $row)
                            <tr>
                                <td><a href="{{ route('admin.analytics.ip', $row->ip) }}"><code>{{ $row->ip }}</code></a></td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                                <td class="small text-muted">{{ $row->first_seen }} – {{ $row->last_seen }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted text-center py-3">{{ __('No data yet.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-3 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Top referrers') }}</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('Host') }}</th><th class="text-end">{{ __('Hits') }}</th></tr></thead>
                        <tbody>
                        @forelse($referrers as $row)
                            <tr>
                                <td class="text-break small"><a href="{{ route('admin.analytics.referrer', $row->host) }}">{{ $row->host }}</a></td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-muted text-center py-3">{{ __('No external referrers yet.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Least accessed pages') }}</div>
                <p class="text-muted small px-3 pt-2 mb-0">{{ __('Real browser hits only, among pages hit at least once in the window — a page nobody requested at all simply has no row to show here.') }}</p>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('URI') }}</th><th class="text-end">{{ __('Hits') }}</th></tr></thead>
                        <tbody>
                        @forelse($bottomUris as $row)
                            <tr>
                                <td class="text-break small"><a href="{{ route('admin.analytics.uri', ['uri' => $row->uri]) }}"><code>{{ $row->uri }}</code></a></td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-muted text-center py-3">{{ __('No data yet.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Menu usage') }}</div>
                <div class="card-body">
                    <p class="text-muted small">{{ __('How often every menu item — bureau, member, and public alike — is actually opened. See which ones never get used.') }}</p>
                    <a href="{{ route('admin.analytics.menu-usage') }}" class="btn btn-sm btn-outline-primary">{{ __('Open menu usage report') }}</a>
                </div>
            </div>
        </div>
    </div>

    @php
        $failedLoginSeries = collect($history['dates'])->map(fn ($d) => (int) ($failedLogins[$d]->hits ?? 0))->values();
    @endphp
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
            var fg = isDark ? '#e2e8f0' : '#495057';
            var grid = isDark ? 'rgba(226,232,240,.15)' : 'rgba(0,0,0,.1)';
            Chart.defaults.color = fg;
            Chart.defaults.borderColor = grid;

            new Chart(document.getElementById('trafficHistoryChart'), {
                type: 'line',
                data: {
                    labels: {!! json_encode($history['dates']) !!},
                    datasets: [
                        {label: @json(__('Total')), data: {!! json_encode($history['total']) !!}, borderColor: '#0077be', backgroundColor: 'transparent', tension: 0.2},
                        {label: @json(__('Anonymous')), data: {!! json_encode($history['anon']) !!}, borderColor: '#6f42c1', backgroundColor: 'transparent', tension: 0.2},
                        {label: @json(__('Bot/scan')), data: {!! json_encode($history['bot']) !!}, borderColor: '#dc3545', backgroundColor: 'transparent', tension: 0.2}
                    ]
                },
                options: {scales: {y: {beginAtZero: true}}, elements: {point: {radius: 0}}}
            });

            new Chart(document.getElementById('statusChart'), {
                type: 'bar',
                data: {
                    labels: {!! json_encode($history['dates']) !!},
                    datasets: [
                        {label: @json(__('2xx')), data: {!! json_encode($history['status_2xx']) !!}, backgroundColor: '#198754'},
                        {label: @json(__('3xx')), data: {!! json_encode($history['status_3xx']) !!}, backgroundColor: '#0dcaf0'},
                        {label: @json(__('4xx')), data: {!! json_encode($history['status_4xx']) !!}, backgroundColor: '#ffc107'},
                        {label: @json(__('5xx')), data: {!! json_encode($history['status_5xx']) !!}, backgroundColor: '#dc3545'}
                    ]
                },
                options: {scales: {x: {stacked: true}, y: {stacked: true, beginAtZero: true}}}
            });

            new Chart(document.getElementById('volumeChart'), {
                type: 'bar',
                data: {
                    labels: {!! json_encode($history['dates']) !!},
                    datasets: [
                        {label: @json(__('MB transferred')), data: {!! json_encode($history['mb']) !!}, backgroundColor: 'rgba(0,119,190,.5)', yAxisID: 'y'},
                        {label: @json(__('Avg. response (ms)')), data: {!! json_encode($history['avg_ms']) !!}, type: 'line', borderColor: '#dc3545', backgroundColor: 'transparent', tension: 0.2, yAxisID: 'y1', elements: {point: {radius: 0}}}
                    ]
                },
                options: {
                    scales: {
                        y: {beginAtZero: true, position: 'left', title: {display: true, text: 'MB'}},
                        y1: {beginAtZero: true, position: 'right', grid: {drawOnChartArea: false}, title: {display: true, text: 'ms'}}
                    }
                }
            });

            var donutPalette = ['#0077be', '#6f42c1', '#198754', '#ffc107', '#dc3545', '#6c757d', '#0dcaf0'];

            new Chart(document.getElementById('browserChart'), {
                type: 'doughnut',
                data: {
                    labels: {!! json_encode($browsers->pluck('browser')) !!},
                    datasets: [{data: {!! json_encode($browsers->pluck('hits')) !!}, backgroundColor: donutPalette}]
                }
            });

            new Chart(document.getElementById('deviceChart'), {
                type: 'doughnut',
                data: {
                    labels: {!! json_encode($devices->pluck('device')) !!},
                    datasets: [{data: {!! json_encode($devices->pluck('hits')) !!}, backgroundColor: donutPalette}]
                }
            });

            new Chart(document.getElementById('failedLoginsChart'), {
                type: 'bar',
                data: {
                    labels: {!! json_encode($history['dates']) !!},
                    datasets: [{label: @json(__('Failed logins')), data: {!! json_encode($failedLoginSeries) !!}, backgroundColor: 'rgba(220,53,69,.6)'}]
                },
                options: {scales: {y: {beginAtZero: true, ticks: {precision: 0}}}}
            });
        });
    </script>
</x-admin-layout>
