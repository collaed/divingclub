<x-admin-layout :title="__('URI activity')">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">@icon('📄') {{ __('URI activity') }}: <code>{{ $uri }}</code></h4>
        <a href="{{ route('admin.analytics.index') }}" class="btn btn-sm btn-outline-secondary">&larr; {{ __('Back to analytics') }}</a>
    </div>

    <div class="card dc-card mb-4">
        <div class="card-header py-2">{{ __('Hits per day — last 30 days') }}</div>
        <div class="card-body">
            <canvas id="uriTrendChart" height="90"></canvas>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Top IPs') }}</div>
                <p class="text-muted small px-3 pt-2 mb-0">{{ __('Real app routes only — bot-only hits on this URI (if any) won\'t show an IP breakdown here.') }}</p>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('IP') }}</th><th class="text-end">{{ __('Hits') }}</th></tr></thead>
                        <tbody>
                        @forelse($topIps as $row)
                            <tr>
                                <td><a href="{{ route('admin.analytics.ip', $row->ip) }}"><code>{{ $row->ip }}</code></a></td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-muted text-center py-3">{{ __('No data in this window.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6 mb-4">
            <div class="card dc-card h-100">
                <div class="card-header py-2">{{ __('Top referrers') }}</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('Host') }}</th><th class="text-end">{{ __('Hits') }}</th></tr></thead>
                        <tbody>
                        @forelse($topReferrers as $row)
                            <tr>
                                <td class="text-break small"><a href="{{ route('admin.analytics.referrer', $row->host) }}">{{ $row->host }}</a></td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-muted text-center py-3">{{ __('No external referrers in this window.') }}</td></tr>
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
            Chart.defaults.color = isDark ? '#e2e8f0' : '#495057';
            Chart.defaults.borderColor = isDark ? 'rgba(226,232,240,.15)' : 'rgba(0,0,0,.1)';

            new Chart(document.getElementById('uriTrendChart'), {
                type: 'line',
                data: {
                    labels: {!! json_encode($trend['dates']) !!},
                    datasets: [
                        {label: @json(__('Real browser')), data: {!! json_encode($trend['real']) !!}, borderColor: '#0077be', backgroundColor: 'transparent', tension: 0.2},
                        {label: @json(__('Bot/scan')), data: {!! json_encode($trend['bot']) !!}, borderColor: '#dc3545', backgroundColor: 'transparent', tension: 0.2}
                    ]
                },
                options: {scales: {y: {beginAtZero: true, ticks: {precision: 0}}}, elements: {point: {radius: 0}}}
            });
        });
    </script>
</x-admin-layout>
