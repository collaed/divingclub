@php
    $u = $row['user']; $p = $row['proposal']; $balance = $row['balance'];
@endphp
<tr data-renewal-row data-url="{{ route('admin.payments.renewals.received', $u) }}" data-override-url="{{ route('admin.payments.renewals.override', $u) }}" data-year="{{ $year }}">
    <td>
        <a href="{{ route('admin.profile.show', $u) }}">{{ $u->detail?->last_name }} {{ $u->detail?->first_name }}</a>
        <a href="{{ route('admin.profile.show', $u) }}?tab=renewal#member-transactions" class="small text-muted d-block" title="{{ __('Their last bank transactions') }}">{{ __('Transactions') }}</a>
    </td>
    <td>{{ $u->status?->name ?? '—' }}</td>
    <td>{{ $row['lastPaid'] ?? '—' }}</td>
    <td class="small">{{ $row['lastYearInsuranceLabel'] ?? '—' }}</td>
    <td class="small">{{ $row['thisYearInsuranceLabel'] ?? '—' }}</td>
    <td class="text-end">
        <strong>€{{ number_format($p['amount'], 2) }}</strong>
        <div class="small text-muted">
            @if($p['source'] === 'committed') <span class="badge bg-warning text-dark">{{ __('They committed to this amount') }}</span>
            @else {{ __('Same options as last season') }} @endif
        </div>
    </td>
    <td class="text-end">€{{ number_format($row['paidSoFar'], 2) }}</td>
    <td class="text-end">
        @if($balance > 0.005)
            <span class="text-success">€{{ number_format($balance, 2) }}</span>
        @else
            €0.00
        @endif
    </td>
    <td style="min-width:20rem">
        @if($row['hasUnconfirmedMatch'])
            <a href="{{ route('admin.payments.reconciliation') }}" class="btn btn-sm btn-info rounded-0" title="{{ __('Already identified on the bank statement — confirm the match there.') }}">{{ __('Confirm on Reconciliation') }}</a>
        @else
            <div class="d-flex gap-2 flex-wrap" data-renewal-actions>
                <button type="button" class="btn btn-sm btn-success" data-renewal-received>{{ __('Received €:amount', ['amount' => number_format($p['amount'], 2)]) }}</button>
                <div class="input-group input-group-sm" style="width:11rem">
                    <span class="input-group-text">€</span>
                    <input type="number" step="0.01" min="0" class="form-control" data-renewal-amount placeholder="{{ __('Other amount') }}" aria-label="{{ __('Amount received') }}">
                    <button type="button" class="btn btn-outline-primary" data-renewal-check>{{ __('Check') }}</button>
                </div>
            </div>
            <details class="mt-1" data-renewal-override-box>
                <summary class="small text-muted">{{ __('Paid another way (cash, other)…') }}</summary>
                <div class="d-flex gap-2 flex-wrap mt-1 align-items-center">
                    <select class="form-select form-select-sm" style="width:auto" data-renewal-method aria-label="{{ __('How it was paid') }}">
                        <option value="cash">{{ __('Cash') }}</option>
                        <option value="transfer">{{ __('Transfer (not reconciled)') }}</option>
                        <option value="other">{{ __('Other') }}</option>
                    </select>
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm" style="width:7rem" data-renewal-override-amount placeholder="{{ number_format($p['amount'], 2, '.', '') }}" aria-label="{{ __('Amount received') }}">
                    <input type="text" maxlength="255" class="form-control form-control-sm" style="width:12rem" data-renewal-note placeholder="{{ __('Note (optional)') }}" aria-label="{{ __('Note') }}">
                    <button type="button" class="btn btn-sm btn-outline-success" data-renewal-override>{{ __('Mark as paid') }}</button>
                </div>
                @if($balance > 0.005)
                    <div class="form-check form-check-sm mt-1">
                        <input type="checkbox" class="form-check-input" id="apply-credit-{{ $u->id }}" data-renewal-apply-credit data-renewal-credit-balance="{{ number_format($balance, 2, '.', '') }}" data-renewal-expected="{{ number_format($p['amount'], 2, '.', '') }}">
                        <label class="form-check-label small text-muted" for="apply-credit-{{ $u->id }}">{{ __('Apply their €:amount credit', ['amount' => number_format($balance, 2)]) }}</label>
                    </div>
                @endif
            </details>
        @endif
        <div class="small mt-1" data-renewal-message role="status" aria-live="polite"></div>
    </td>
</tr>
