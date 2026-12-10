<x-admin-layout :title="__('Payments & Fees')">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0">{{ __('Payments & Fees') }}</h4>
        <a href="{{ route('admin.payments.components') }}" class="btn btn-sm btn-outline-primary">{{ __('Fee Components') }}</a>
    </div>

    <div id="payments-stats-results" class="row mb-4">
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5 class="text-success">€{{ number_format($payments->where('status', 'paid')->sum('amount_paid'), 2) }}</h5><small class="text-muted">{{ __('Collected') }}</small></div></div>
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5 class="text-warning">€{{ number_format($payments->where('status', 'pending')->sum('amount_due'), 2) }}</h5><small class="text-muted">{{ __('Outstanding') }}</small></div></div>
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5>{{ $payments->where('status', 'paid')->count() }}</h5><small class="text-muted">{{ __('Paid') }}</small></div></div>
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5>{{ $payments->where('status', 'pending')->count() }}</h5><small class="text-muted">{{ __('Pending') }}</small></div></div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
            <input type="text" name="search" data-instant-search="table-payments" data-instant-search-extra="payments-stats-results" class="form-control form-control-sm" placeholder="{{ __('Search member, communication…') }}" value="{{ request('search') }}">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm" data-autosubmit>
                <option value="">{{ __('All Statuses') }}</option>
                @foreach(['pending','paid','partial','cancelled'] as $s)
                    <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <input type="number" step="0.01" min="0" name="amount_min" class="form-control form-control-sm" placeholder="{{ __('Due ≥') }}" value="{{ $amountMin }}">
        </div>
        <div class="col-md-2">
            <input type="number" step="0.01" min="0" name="amount_max" class="form-control form-control-sm" placeholder="{{ __('Due ≤') }}" value="{{ $amountMax }}">
        </div>
        <div class="col-md-1">
            <button class="btn btn-sm btn-outline-primary">{{ __('Search') }}</button>
            @if(request('search') || $amountMin !== null || $amountMax !== null)
                <a href="{{ route('admin.payments.index', request()->except(['search', 'amount_min', 'amount_max', 'page'])) }}" class="btn btn-sm btn-outline-secondary">✕</a>
            @endif
        </div>
    </form>

    <div id="table-payments-results">
    <div class="table-responsive">
        <table id="table-payments" class="table table-sm table-hover">
            <thead><tr>
                <th>{{ __('Member') }}</th>
                <th><x-sortable-th column="type" :label="__('Type')" /></th>
                <th><x-sortable-th column="amount_due" :label="__('Due')" /></th>
                <th><x-sortable-th column="amount_paid" :label="__('Paid')" /></th>
                <th>{{ __('Communication') }}</th>
                <th><x-sortable-th column="status" :label="__('Status')" /></th>
            </tr></thead>
            <tbody>
            @foreach($payments as $p)
                <tr>
                    <td>
                        @if($p->user)
                            <a href="{{ route('admin.profile.show', $p->user) }}">{{ $p->user->name }}</a>
                        @endif
                    </td>
                    <td><span class="badge bg-secondary">{{ $p->type }}</span></td>
                    <td>€{{ number_format($p->amount_due, 2) }}</td>
                    <td>€{{ number_format($p->amount_paid, 2) }}</td>
                    <td><code class="small">{{ $p->communication }}</code></td>
                    <td><span class="badge bg-{{ $p->status === 'paid' ? 'success' : ($p->status === 'pending' ? 'warning text-dark' : 'secondary') }}">{{ ucfirst($p->status) }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $payments->links() }}
    </div>

    <div class="mt-4">
        <a href="{{ route('admin.payments.renewals') }}" class="btn btn-success">{{ __('Membership renewals') }}</a>
        <a href="{{ route('admin.payments.reconciliation') }}" class="btn btn-primary">{{ __('Bank Reconciliation') }}</a>
        <a href="{{ route('admin.payments.checklist') }}" class="btn btn-outline-primary">{{ __('Action Checklist') }}</a>
    </div>
</x-admin-layout>

@include("components.clickable-rows")
