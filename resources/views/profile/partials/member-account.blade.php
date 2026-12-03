{{-- The member's running credit/debit account — see MemberAccountEntry.
     History is bureau-visible; recording a new adjustment is bureau_master
     only, matching the cotisation-linking block below. --}}
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
    <h6 class="mb-0">{{ __('Account') }}</h6>
    <span class="{{ $accountBalance > 0.005 ? 'text-success' : ($accountBalance < -0.005 ? 'text-danger' : 'text-muted') }}">
        {{ __('Balance: €:amount', ['amount' => number_format($accountBalance, 2)]) }}
    </span>
</div>

@if($accountEntries->isEmpty())
    <p class="small text-muted">{{ __('No adjustments recorded.') }}</p>
@else
    <div class="table-responsive mb-3">
        <table class="table table-sm">
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Reason') }}</th></tr></thead>
            <tbody>
            @foreach($accountEntries as $entry)
                <tr>
                    <td class="small">{{ $entry->created_at->format('d/m/Y') }}</td>
                    <td class="small {{ (float) $entry->amount >= 0 ? 'text-success' : 'text-danger' }}">€{{ number_format((float) $entry->amount, 2, ',', ' ') }}</td>
                    <td class="small">{{ $entry->reason }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

@if($viewer->hasRole('bureau_master'))
    @php $accountEntryRoute = route('admin.profile.account.add', $target); @endphp
    <details class="mb-3">
        <summary class="small text-muted">{{ __('Record an adjustment (refund, bank fee, write-off)…') }}</summary>
        <form method="POST" action="{{ $accountEntryRoute }}" class="d-flex gap-2 flex-wrap mt-1 align-items-center">
            @csrf
            <input type="hidden" name="tab" value="renewal">
            <div class="input-group input-group-sm" style="width:9rem">
                <span class="input-group-text">€</span>
                <input type="number" step="0.01" name="amount" class="form-control" placeholder="{{ __('+/- amount') }}" aria-label="{{ __('Amount') }}" required>
            </div>
            <input type="text" name="reason" maxlength="255" class="form-control form-control-sm" style="width:16rem" placeholder="{{ __('Reason') }}" aria-label="{{ __('Reason') }}" required>
            <button type="submit" class="btn btn-sm btn-outline-success">{{ __('Record') }}</button>
        </form>
    </details>
@endif
