<x-admin-layout :title="__('Membership renewals')">
    @include('admin._payments-hub-tabs')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0">{{ __('Membership renewals') }} {{ ((int) $year - 1).'-'.$year }}</h4>
            <small class="text-muted">{{ __('Members who have not paid this season yet. Honoraire members are marked as paid automatically on 1 October.') }}</small>
        </div>
        <a href="{{ route('admin.payments.insurance', ['season_year' => $year]) }}" class="btn btn-sm btn-outline-primary">{{ __('Insurance to register') }}</a>
        <a href="{{ route('admin.payments.licence-renewals') }}" class="btn btn-sm btn-outline-primary">{{ __('Licence renewals pending') }}</a>
        <a href="{{ route('admin.payments.checklist', ['season_year' => $year]) }}" class="btn btn-sm btn-outline-primary">{{ __('Action Checklist') }}</a>
        <form method="GET" class="d-flex gap-2 align-items-center">
            <label for="season_year" class="form-label mb-0 small">{{ __('Season') }}</label>
            <input type="number" id="season_year" name="season_year" value="{{ $year }}" class="form-control form-control-sm" style="width:6rem" data-autosubmit>
        </form>
    </div>

    <div class="row mb-3">
        <div class="col-6 col-md-3"><div class="card dc-card text-center p-3"><h5 class="mb-0" data-renewal-count>{{ $rows->count() }}</h5><small class="text-muted">{{ __('Still to pay') }}</small></div></div>
        <div class="col-6 col-md-3"><div class="card dc-card text-center p-3"><h5 class="mb-0">€{{ number_format($total, 2) }}</h5><small class="text-muted">{{ __('Expected in total') }}</small></div></div>
    </div>

    @php
        $noCommitment = $rows->filter(fn (array $r): bool => ! $r['hasUnconfirmedMatch'] && $r['proposal']['source'] !== 'committed')->values();
        $committed = $rows->filter(fn (array $r): bool => ! $r['hasUnconfirmedMatch'] && $r['proposal']['source'] === 'committed')->values();
        $unconfirmedMatch = $rows->filter(fn (array $r): bool => $r['hasUnconfirmedMatch'])->values();
        $tabs = [
            ['id' => 'no-commitment', 'label' => __('No commitment'), 'badge' => 'danger', 'rows' => $noCommitment],
            ['id' => 'committed', 'label' => __('Committed'), 'badge' => 'warning', 'rows' => $committed],
            ['id' => 'unconfirmed-match', 'label' => __('Payment received, unconfirmed'), 'badge' => 'info', 'rows' => $unconfirmedMatch],
        ];
    @endphp

    <ul class="nav nav-tabs mb-2" role="tablist">
        @foreach($tabs as $i => $tab)
            <li class="nav-item">
                <button class="nav-link {{ $i === 0 ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-{{ $tab['id'] }}" type="button">
                    {{ $tab['label'] }}
                    <span class="badge bg-{{ $tab['badge'] }} {{ $tab['badge'] === 'warning' ? 'text-dark' : '' }} ms-1">{{ $tab['rows']->count() }}</span>
                </button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        @foreach($tabs as $i => $tab)
            <div class="tab-pane {{ $i === 0 ? 'active' : '' }}" id="tab-{{ $tab['id'] }}">
                <div class="card dc-card">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{{ __('Member') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Last paid season') }}</th>
                                    <th>{{ __('Insurance last season') }}</th>
                                    <th>{{ __('Insurance this season') }}</th>
                                    <th class="text-end">{{ __('Expected') }}</th>
                                    <th class="text-end">{{ __('Paid so far') }}</th>
                                    <th class="text-end">{{ __('Balance') }}</th>
                                    <th>{{ __('Received') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($tab['rows'] as $row)
                                @include('admin.payments._renewal-row', ['row' => $row, 'year' => $year])
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">{{ __('Nothing here.') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</x-admin-layout>
