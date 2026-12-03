<x-admin-layout :title="__('Menu usage')">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">@icon('📈') {{ __('Menu usage') }}</h4>
        <a href="{{ route('admin.analytics.index') }}" class="btn btn-sm btn-outline-secondary">&larr; {{ __('Back to analytics') }}</a>
    </div>

    <p class="text-muted small">
        {{ __('How often each bureau menu item (and its sub-pages) was opened by a signed-in user — least-opened first, so items nobody uses stand out. Counted from the day this counter was added; a menu item added earlier won\'t show history from before then.') }}
    </p>

    <div class="card dc-card mb-4">
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                <tr>
                    <th>{{ __('Group') }}</th>
                    <th>{{ __('Menu item') }}</th>
                    <th class="text-end">{{ __('Last 7 days') }}</th>
                    <th class="text-end">{{ __('Last 30 days') }}</th>
                    <th class="text-end">{{ __('Last 90 days') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($rows as $row)
                    <tr class="{{ $row['hits_90'] === 0 ? 'table-warning' : '' }}">
                        <td class="text-muted small">{{ $row['group'] }}</td>
                        <td>@icon($row['icon']) {{ $row['label'] }}</td>
                        <td class="text-end">{{ number_format($row['hits_7']) }}</td>
                        <td class="text-end">{{ number_format($row['hits_30']) }}</td>
                        <td class="text-end">{{ number_format($row['hits_90']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-admin-layout>
