<x-admin-layout :title="__('IP activity')">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">@icon('🔎') {{ __('IP activity') }}: <code>{{ $ip }}</code></h4>
        <a href="{{ route('admin.analytics.index') }}" class="btn btn-sm btn-outline-secondary">&larr; {{ __('Back to analytics') }}</a>
    </div>

    <p class="text-muted small">{{ __('Real app routes hit by this IP, last 30 days. Bot/scanner traffic and probe URIs are excluded — same population as the IP-visits table on the main analytics page.') }}</p>

    <div class="card dc-card">
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>{{ __('URI') }}</th><th class="text-end">{{ __('Hits') }}</th><th>{{ __('First/last seen') }}</th></tr></thead>
                <tbody>
                @forelse($uris as $row)
                    <tr>
                        <td class="text-break small"><a href="{{ route('admin.analytics.uri', ['uri' => $row->uri]) }}"><code>{{ $row->uri }}</code></a></td>
                        <td class="text-end">{{ number_format($row->hits) }}</td>
                        <td class="small text-muted">{{ $row->first_seen }} – {{ $row->last_seen }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-muted text-center py-3">{{ __('No activity in this window.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-admin-layout>
