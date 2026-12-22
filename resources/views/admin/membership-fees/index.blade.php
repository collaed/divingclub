<x-admin-layout :title="__('Membership Fees')">
    <nav aria-label="breadcrumb" class="small text-muted mb-2">
        <a href="{{ route('admin.payments.index') }}">{{ __('Payments') }}</a> / {{ __('Membership Fees') }}
    </nav>
    <h4 class="mb-1">{{ __('Membership Fees (per Year)') }}</h4>
    <p class="text-muted small mb-4">{{ __('Set the absolute membership fee per status per season year. These amounts are decided by the Bureau or the Annual General Meeting.') }}</p>

    <div class="card dc-card">
        <div class="card-body">
            @if($membershipFees->count())
            <table class="table table-sm">
                <thead><tr><th>{{ __('Year') }}</th><th>{{ __('Status') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Label') }}</th><th>{{ __('Notes') }}</th><th></th></tr></thead>
                <tbody>
                @foreach($membershipFees as $mf)
                    <tr>
                        <td>{{ $mf->season_year }}</td>
                        <td><span class="badge bg-secondary">{{ $mf->status?->name }}</span></td>
                        <td>€{{ number_format($mf->amount, 2) }}</td>
                        <td>{{ $mf->label }}</td>
                        <td class="small text-muted">{{ $mf->notes }}</td>
                        <td><form method="POST" action="{{ route('admin.settings.membership-fee.destroy', $mf) }}" class="d-inline" data-confirm="Delete?" data-confirm-style="danger" data-confirm-btn="{{ __('Confirm') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">✕</button></form></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @else
                <p class="text-muted text-center py-3 mb-0">{{ __('No membership fees defined yet.') }}</p>
            @endif
            <form method="POST" action="{{ route('admin.settings.membership-fee.store') }}" class="row g-2 mt-2">
                @csrf
                <div class="col-md-1"><input type="text" name="season_year" class="form-control form-control-sm" placeholder="{{ date('Y') }}" aria-label="{{ __('Season year') }}" value="{{ date('Y') }}" required></div>
                <div class="col-md-2">
                    <select name="status_id" class="form-select form-select-sm" aria-label="{{ __('Status') }}" required>
                        @foreach($statuses as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2"><input type="number" name="amount" class="form-control form-control-sm" placeholder="€" aria-label="{{ __('Amount') }}" step="0.01" min="0" required></div>
                <div class="col-md-2"><input type="text" name="label" class="form-control form-control-sm" placeholder="{{ __('Label (optional)') }}" aria-label="{{ __('Label') }}"></div>
                <div class="col-md-3"><input type="text" name="notes" class="form-control form-control-sm" placeholder="{{ __('Notes (e.g. AG decision)') }}" aria-label="{{ __('Notes') }}"></div>
                <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Set Fee') }}</button></div>
            </form>
        </div>
    </div>
</x-admin-layout>
