<x-admin-layout :title="__('Referrer activity')">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">@icon('🔗') {{ __('Referrer activity') }}: {{ $host }}</h4>
        <a href="{{ route('admin.analytics.index') }}" class="btn btn-sm btn-outline-secondary">&larr; {{ __('Back to analytics') }}</a>
    </div>

    <p class="text-muted small">{{ __('Pages this referrer sent traffic to, last 30 days (bot traffic excluded).') }}</p>

    <div class="card dc-card">
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>{{ __('URI') }}</th><th class="text-end">{{ __('Hits') }}</th></tr></thead>
                <tbody>
                @forelse($uris as $row)
                    <tr>
                        <td class="text-break small"><a href="{{ route('admin.analytics.uri', ['uri' => $row->uri]) }}"><code>{{ $row->uri }}</code></a></td>
                        <td class="text-end">{{ number_format($row->hits) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="text-muted text-center py-3">{{ __('No activity in this window.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-admin-layout>
