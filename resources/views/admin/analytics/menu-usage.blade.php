<x-admin-layout :title="__('Menu usage')">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">@icon('📈') {{ __('Menu usage') }}</h4>
        <a href="{{ route('admin.analytics.index') }}" class="btn btn-sm btn-outline-secondary">&larr; {{ __('Back to analytics') }}</a>
    </div>

    <p class="text-muted small">
        {{ __('How often every menu item — bureau sidebar, member nav, and public nav alike — was actually opened, least-opened first, so items nobody uses stand out. Counted from the day this counter was added; a menu item added earlier won\'t show history from before then.') }}
    </p>

    @php
        $audienceClass = ['bureau' => 'table-primary', 'member' => 'table-info', 'public' => 'table-light'];
        $audienceLabel = ['bureau' => __('Bureau'), 'member' => __('Member'), 'public' => __('Public')];
    @endphp

    <div class="d-flex flex-wrap gap-3 small mb-3">
        @foreach($audienceClass as $audience => $class)
            <span><span class="badge {{ $class }} border">&nbsp;</span> {{ $audienceLabel[$audience] }}</span>
        @endforeach
    </div>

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
                @foreach($tracked as $row)
                    <tr class="{{ $audienceClass[$row['audience']] }}">
                        <td class="text-muted small">{{ $row['group'] }}</td>
                        <td>@icon($row['icon'] ?: '🔗') {{ $row['label'] }}</td>
                        <td class="text-end">{{ number_format($row['hits_7']) }}</td>
                        <td class="text-end">{{ number_format($row['hits_30']) }}</td>
                        <td class="text-end {{ $row['hits_90'] === 0 ? 'text-danger fw-semibold' : '' }}">{{ number_format($row['hits_90']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($untracked->isNotEmpty())
        <div class="card dc-card mb-4">
            <div class="card-header py-2">{{ __('Not tracked') }}</div>
            <p class="text-muted small px-3 pt-2 mb-0">{{ __('These menu entries can\'t be counted individually — an article-page link shares its route with every other article link, and a raw URL (e.g. an external site) never hits this server at all.') }}</p>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Group') }}</th><th>{{ __('Menu item') }}</th></tr></thead>
                    <tbody>
                    @foreach($untracked as $row)
                        <tr class="{{ $audienceClass[$row['audience']] }}">
                            <td class="text-muted small">{{ $row['group'] }}</td>
                            <td>@icon($row['icon'] ?: '🔗') {{ $row['label'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-admin-layout>
