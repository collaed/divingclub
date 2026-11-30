<x-admin-layout :title="__('Site analytics')">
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
        <div class="col-lg-7 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Most attempted URIs') }}</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('URI') }}</th><th>{{ __('Type') }}</th><th class="text-end">{{ __('Hits') }}</th></tr></thead>
                        <tbody>
                        @forelse($topUris as $row)
                            <tr>
                                <td class="text-break small"><code>{{ $row->uri }}</code></td>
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

        <div class="col-lg-5 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('IP addresses — real page access') }}</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('IP') }}</th><th class="text-end">{{ __('Hits') }}</th><th>{{ __('First/last seen') }}</th></tr></thead>
                        <tbody>
                        @forelse($ipVisits as $row)
                            <tr>
                                <td><code>{{ $row->ip }}</code></td>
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
    </div>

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
        });
    </script>
</x-admin-layout>
