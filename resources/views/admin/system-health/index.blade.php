<x-admin-layout :title="__('System Health')">
    @include('admin._hub-tabs')
    <h4 class="mb-1">🩺 {{ __('System Health') }}</h4>
    <p class="text-muted small mb-4">{{ __('Daily audit findings — dependency, quality, infra and security checks run outside this app (see deploy/system-health-check.sh and the daily-audit GitHub Actions workflow).') }}</p>

    @php
        $categoryMeta = [
            'infra' => ['icon' => '🖥️', 'label' => __('Infra / ops')],
            'security' => ['icon' => '🔒', 'label' => __('Security')],
            'quality' => ['icon' => '🧹', 'label' => __('Code quality')],
            'dependencies' => ['icon' => '📦', 'label' => __('Dependencies')],
        ];
        $severityBadge = [
            'critical' => 'bg-danger',
            'warning' => 'bg-warning text-dark',
            'info' => 'bg-info',
            'ok' => 'bg-success',
        ];
    @endphp

    @foreach($categoryMeta as $category => $meta)
        @php($items = $findings->get($category, collect()))
        <div class="card dc-card mb-4">
            <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                <span>{{ $meta['icon'] }} {{ $meta['label'] }}</span>
                <span class="badge bg-secondary">{{ $items->count() }}</span>
            </div>
            @if($items->isEmpty())
                <div class="card-body py-2 text-muted small">{{ __('No active findings.') }}</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('Finding') }}</th><th>{{ __('Severity') }}</th><th>{{ __('First seen') }}</th><th>{{ __('Last seen') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach($items as $finding)
                            <tr>
                                <td>
                                    {{ $finding->title }}
                                    @if($finding->detail)
                                        <br><small class="text-muted">{{ $finding->detail }}</small>
                                    @endif
                                </td>
                                <td><span class="badge {{ $severityBadge[$finding->severity] ?? 'bg-secondary' }}">{{ ucfirst($finding->severity) }}</span></td>
                                <td class="small text-muted">{{ $finding->first_seen_at->diffForHumans() }}</td>
                                <td class="small text-muted">{{ $finding->last_seen_at->diffForHumans() }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.system-health.dismiss', $finding) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary">{{ __('Dismiss') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endforeach
</x-admin-layout>
