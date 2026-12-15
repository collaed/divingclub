<x-admin-layout :title="__('Transaction details')">
    @php
        $fees = app(\App\Services\FeeCalculationService::class);
        $pe = $transaction->matchedPayment;
        $backfill = $pe ? null : app(\App\Services\BankReconciliationService::class)->proposeBackfill($transaction);
        $familyProposal = ($pe || ($backfill && $backfill['clean_match'])) ? null : app(\App\Services\BankReconciliationService::class)->proposeFamilyBackfill($transaction);
    @endphp

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <h4 class="mb-0">{{ __('Transaction details') }}</h4>
        <a href="{{ route('admin.payments.reconciliation') }}" class="small">{{ __('Back to reconciliation') }}</a>
    </div>

    <div class="card dc-card mb-4">
        <div class="card-header">{{ __('As received from the bank') }}</div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">{{ __('Date') }}</dt>
                <dd class="col-sm-9">{{ $transaction->transaction_date->format('d/m/Y') }}</dd>
                <dt class="col-sm-3">{{ __('Amount') }}</dt>
                <dd class="col-sm-9">€@money($transaction->amount)</dd>
                <dt class="col-sm-3">{{ __('Communication') }}</dt>
                <dd class="col-sm-9">{{ $transaction->communication ?: '—' }}</dd>
                <dt class="col-sm-3">{{ __('Counterparty') }}</dt>
                <dd class="col-sm-9">{{ $transaction->counterparty ?: '—' }}</dd>
                <dt class="col-sm-3">{{ __('Statement ref.') }}</dt>
                <dd class="col-sm-9">{{ $transaction->statement_ref ?: '—' }}</dd>
                <dt class="col-sm-3">{{ __('Status') }}</dt>
                <dd class="col-sm-9">
                    <span class="badge bg-{{ $transaction->status === 'confirmed' ? 'success' : ($transaction->status === 'suggested' ? 'warning text-dark' : ($transaction->status === 'partially_assigned' ? 'info text-dark' : 'secondary')) }}">
                        {{ $transaction->status === 'partially_assigned' ? __('Partially assigned') : ucfirst($transaction->status) }}
                    </span>
                </dd>
                @if($transaction->status === 'partially_assigned')
                    <dt class="col-sm-3">{{ __('Still pending') }}</dt>
                    <dd class="col-sm-9">€@money($transaction->pending_amount) — {{ $transaction->pending_note }}</dd>
                @endif
                @if($transaction->match_score || $transaction->match_reason)
                    <dt class="col-sm-3">{{ __('Match') }}</dt>
                    <dd class="col-sm-9">
                        @if($transaction->match_score){{ $transaction->match_score }}%@endif
                        @if($transaction->match_reason) <span class="text-muted">— {{ $transaction->match_reason }}</span>@endif
                    </dd>
                @endif
                @if($transaction->status === 'confirmed')
                    <dt class="col-sm-3">{{ __('Confirmed by') }}</dt>
                    <dd class="col-sm-9">{{ $transaction->confirmedByUser?->name }}</dd>
                @endif
            </dl>
        </div>
    </div>

    <div class="card dc-card mb-4">
        <div class="card-header">{{ __('Currently linked to') }}</div>
        <div class="card-body">
            @if(! $pe && $backfill && $backfill['clean_match'])
                <p class="mb-2">{{ __('No payment on file, but this matches :name\'s cotisation: :communication (€:amount).', ['name' => $backfill['user']->name, 'communication' => $backfill['communication'], 'amount' => \App\Helpers\MoneyFormatter::format($backfill['amount_due'])]) }}</p>
                <form method="POST" action="{{ route('admin.payments.backfill-match', $transaction) }}">@csrf <button class="btn btn-sm btn-success">{{ __('Create & confirm') }}</button></form>
            @elseif(! $pe && $familyProposal)
                <p class="mb-2">{{ __('No single-member match, but this could be a family lump payment — review each option below (always requires your confirmation, even at 100%).') }}</p>
                @foreach($familyProposal['candidates'] as $i => $candidate)
                    <div class="border rounded p-2 mb-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge bg-{{ $candidate['confidence'] >= 100 ? 'success' : ($candidate['confidence'] >= 60 ? 'warning text-dark' : 'secondary') }}">{{ __('Confidence') }}: {{ $candidate['confidence'] }}%</span>
                            <form method="POST" action="{{ route('admin.payments.backfill-family-match', $transaction) }}">
                                @csrf
                                <input type="hidden" name="candidate_index" value="{{ $i }}">
                                <button class="btn btn-sm btn-success">{{ __('Create & confirm') }}</button>
                            </form>
                        </div>
                        <table class="table table-sm table-borderless mb-0">
                            @foreach($candidate['breakdown'] as $row)
                                <tr>
                                    <td class="py-0">{{ $row['user']->name }}</td>
                                    <td class="py-0 text-muted">{{ $row['label'] }}</td>
                                    <td class="py-0 text-end" style="width:6rem">€@money($row['amount'])</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endforeach
            @elseif(! $pe && $backfill)
                <p class="text-warning mb-0">{{ __('Looks like :name, but paid €:paid instead of the expected €:due — review manually.', ['name' => $backfill['user']->name, 'paid' => \App\Helpers\MoneyFormatter::format($transaction->amount), 'due' => \App\Helpers\MoneyFormatter::format($backfill['amount_due'])]) }}</p>
            @elseif(! $pe)
                <p class="text-muted mb-0">{{ __('Nothing linked yet — search below.') }}</p>
            @elseif($transaction->splitPayments->count() > 1)
                @foreach($transaction->splitPayments as $split)
                    <p class="mb-2">
                        <strong>{{ $split->user?->name }}</strong>
                        — {{ $split->type === 'membership' ? __('Membership').' '.$split->season_year : ucfirst((string) $split->type) }}
                        <span class="text-muted">(€@money($split->amount_paid))</span>
                    </p>
                @endforeach
                <div class="mt-3">
                    @if($transaction->status !== 'confirmed' && $transaction->status !== 'ignored' && $transaction->status !== 'partially_assigned')
                        <form method="POST" action="{{ route('admin.payments.ignore', $transaction) }}" class="d-inline">@csrf <button class="btn btn-sm btn-outline-secondary">{{ __('Ignore') }}</button></form>
                    @endif
                </div>
            @else
                <p>
                    <strong>{{ $pe->user?->name }}</strong>
                    — {{ $pe->type === 'membership' ? __('Membership').' '.$pe->season_year : ($pe->type === 'event' ? __('Event').($pe->event ? ' — '.$pe->event->title : '') : ucfirst($pe->type)) }}
                    <span class="text-muted">(€@money($pe->amount_paid) / €@money($pe->amount_due))</span>
                </p>
                @if($pe->type === 'membership')
                    <table class="table table-sm table-borderless mb-0" style="max-width:24rem">
                        @foreach($fees->labelComponents($pe->components, (float) $pe->amount_due) as $line)
                            <tr class="{{ $line['muted'] ?? false ? 'text-muted' : '' }}">
                                <td class="py-0 {{ $line['bold'] ?? false ? 'fw-bold' : '' }}">{{ $line['label'] }}</td>
                                <td class="py-0 text-end {{ $line['bold'] ?? false ? 'fw-bold' : '' }}" style="width:6rem">€@money($line['amount'])</td>
                            </tr>
                        @endforeach
                    </table>
                @elseif($pe->type === 'event')
                    <table class="table table-sm table-borderless mb-0" style="max-width:24rem">
                        @foreach($pe->components as $line)
                            <tr>
                                <td class="py-0">{{ $line['label'] }}</td>
                                <td class="py-0 text-end" style="width:6rem">€@money($line['amount'])</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
                <div class="mt-3">
                    @if($transaction->status === 'suggested')
                        <form method="POST" action="{{ route('admin.payments.confirm-match', $transaction) }}" class="d-inline">@csrf <button class="btn btn-sm btn-success">{{ __('Confirm this match') }}</button></form>
                    @endif
                    @if($transaction->status !== 'confirmed' && $transaction->status !== 'ignored')
                        <form method="POST" action="{{ route('admin.payments.ignore', $transaction) }}" class="d-inline">@csrf <button class="btn btn-sm btn-outline-secondary">{{ __('Ignore') }}</button></form>
                    @endif
                    @if($transaction->status === 'confirmed')
                        <form method="POST" action="{{ route('admin.payments.transactions.unlink', $transaction) }}" class="d-inline" data-confirm="{{ __('Unlink this match? :name\'s due goes back to unpaid (or partially paid), and this transaction becomes unmatched again — nothing is deleted.', ['name' => $pe->user?->name]) }}" data-confirm-btn="{{ __('Unlink') }}" data-confirm-style="danger">
                            @csrf
                            <button class="btn btn-sm btn-outline-danger">{{ __('Unlink this match') }}</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if($transaction->status !== 'confirmed')
        <div class="card dc-card">
            <div class="card-header">{{ __('Link to a different member') }}</div>
            <div class="card-body">
                <p class="small text-muted">{{ __('Shows pending dues, closest amount first. Search by member name or the text they put in the transfer.') }}</p>
                <form method="GET" action="{{ route('admin.payments.transactions.show', $transaction) }}" class="d-flex gap-2 mb-3">
                    <input type="text" name="q" class="form-control form-control-sm" style="max-width:20rem" placeholder="{{ __('Search name or communication…') }}" value="{{ $search }}">
                    <button class="btn btn-sm btn-outline-secondary">{{ __('Search') }}</button>
                </form>
                @if($candidates->isEmpty())
                    <p class="small text-muted">{{ __('No matching pending dues found.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>{{ __('Member') }}</th><th>{{ __('For') }}</th><th>{{ __('Due') }}</th><th>{{ __('Communication') }}</th><th></th></tr></thead>
                            <tbody>
                            @foreach($candidates as $candidate)
                                <tr class="{{ $pe && $pe->id === $candidate->id ? 'table-active' : '' }}">
                                    <td class="small">{{ $candidate->user?->name }}</td>
                                    <td class="small">{{ $candidate->type === 'membership' ? __('Membership').' '.$candidate->season_year : ($candidate->type === 'event' ? __('Event') : ucfirst((string) $candidate->type)) }}</td>
                                    <td class="small">€@money($candidate->amount_due)</td>
                                    <td class="small">{{ Str::limit($candidate->communication, 30) }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.payments.transactions.match', $transaction) }}">
                                            @csrf
                                            <input type="hidden" name="payment_id" value="{{ $candidate->id }}">
                                            <button class="btn btn-sm btn-outline-primary">{{ __('Link') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        @if($settledCandidates->isNotEmpty())
            <div class="card dc-card mt-3">
                <div class="card-header">{{ __('Already settled elsewhere') }}</div>
                <div class="card-body">
                    <p class="small text-muted">{{ __('These dues are already marked paid (e.g. recorded directly on Renewals) — linking here only records that this transaction was the money for it; nothing about the payment itself changes.') }}</p>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>{{ __('Member') }}</th><th>{{ __('For') }}</th><th>{{ __('Paid') }}</th><th>{{ __('Communication') }}</th><th></th></tr></thead>
                            <tbody>
                            @foreach($settledCandidates as $candidate)
                                <tr>
                                    <td class="small">{{ $candidate->user?->name }}</td>
                                    <td class="small">{{ $candidate->type === 'membership' ? __('Membership').' '.$candidate->season_year : ($candidate->type === 'event' ? __('Event') : ucfirst((string) $candidate->type)) }}</td>
                                    <td class="small">€@money($candidate->amount_paid)</td>
                                    <td class="small">{{ Str::limit($candidate->communication, 30) }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.payments.transactions.link-settled', $transaction) }}">
                                            @csrf
                                            <input type="hidden" name="payment_id" value="{{ $candidate->id }}">
                                            <button class="btn btn-sm btn-outline-primary">{{ __('Link') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <div class="card dc-card mt-3">
            <div class="card-header">{{ __('Recognize this person') }}</div>
            <div class="card-body">
                <p class="small text-muted mb-2">{{ __('Not in the list above? Pick the member yourself. The account/name is remembered for next time either way; if the amount matches a season fee it\'s linked and confirmed automatically.') }}</p>
                <form method="POST" action="{{ route('admin.payments.transactions.identify', $transaction) }}" class="d-flex gap-2 flex-wrap align-items-start">
                    @csrf
                    <div style="min-width:18rem">
                        <x-member-select name="user_id" :members="$allMembers" class="form-control-sm" placeholder="{{ __('Type member name…') }}" required />
                    </div>
                    <button class="btn btn-sm btn-outline-primary">{{ __('Link this person') }}</button>
                </form>
            </div>
        </div>

        @php $splitTarget = $transaction->status === 'partially_assigned' ? (float) $transaction->pending_amount : (float) $transaction->amount; @endphp
        <div class="card dc-card mt-3">
            <div class="card-header">{{ __('Split across multiple people') }}</div>
            <div class="card-body">
                <p class="small text-muted mb-2">
                    @if($transaction->status === 'partially_assigned')
                        {{ __('Finish accounting for the €:amount still pending (:note).', ['amount' => \App\Helpers\MoneyFormatter::format($splitTarget), 'note' => $transaction->pending_note]) }}
                    @else
                        {{ __('One transfer covering several people\'s dues at once (e.g. a parent paying for themselves and two others in one go) — not limited to a registered family. Each share must add up to the transaction\'s own amount. Typing a name with no matching profile still works — it\'s earmarked and credited automatically once that person gets a profile.') }}
                    @endif
                </p>
                <form method="POST" action="{{ route('admin.payments.transactions.split', $transaction) }}" data-split-form data-split-total="{{ $splitTarget }}">
                    @csrf
                    <div data-split-rows>
                        @foreach([0, 1] as $i)
                            <div class="d-flex gap-2 flex-wrap align-items-start mb-2 split-row">
                                <div style="min-width:18rem">
                                    <x-member-select name="user_ids[]" :id="'split_user_'.$i" :members="$allMembers" class="form-control-sm" placeholder="{{ __('Type member name…') }}" text-name="unresolved_names[]" required />
                                </div>
                                <div class="input-group input-group-sm" style="width:10rem">
                                    <span class="input-group-text">€</span>
                                    <input type="number" step="0.01" min="0.01" name="amounts[]" class="form-control" data-split-amount required aria-label="{{ __('Share amount') }}">
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-danger split-row-del">&#x2715;</button>
                            </div>
                        @endforeach
                    </div>
                    <template id="splitRowTpl">
                        <div class="d-flex gap-2 flex-wrap align-items-start mb-2 split-row">
                            <div style="min-width:18rem">
                                <x-member-select name="user_ids[]" id="split_user___I__" :members="$allMembers" class="form-control-sm" placeholder="{{ __('Type member name…') }}" text-name="unresolved_names[]" required />
                            </div>
                            <div class="input-group input-group-sm" style="width:10rem">
                                <span class="input-group-text">€</span>
                                <input type="number" step="0.01" min="0.01" name="amounts[]" class="form-control" data-split-amount required aria-label="{{ __('Share amount') }}">
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger split-row-del">&#x2715;</button>
                        </div>
                    </template>
                    <div class="d-flex gap-2 align-items-center mb-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="splitRowAdd">+ {{ __('Add person') }}</button>
                        <span class="small text-muted" data-split-running></span>
                    </div>
                    <details class="mb-2" data-pending-box>
                        <summary class="small text-muted">{{ __('Part of this isn\'t resolved yet (no profile for them)…') }}</summary>
                        <div class="d-flex gap-2 flex-wrap align-items-start mt-1">
                            <input type="text" name="pending_note" maxlength="255" class="form-control form-control-sm" style="width:18rem" placeholder="{{ __('e.g. Camelia Chirita — no profile yet') }}" aria-label="{{ __('Who the pending share is for') }}" data-split-pending-note>
                            <div class="input-group input-group-sm" style="width:10rem">
                                <span class="input-group-text">€</span>
                                <input type="number" step="0.01" min="0.01" name="pending_amount" class="form-control" aria-label="{{ __('Pending amount') }}" data-split-pending-amount>
                            </div>
                        </div>
                        <div class="form-check mt-1">
                            <input type="checkbox" name="pending_confirmed" value="1" class="form-check-input" id="pending-confirmed-{{ $transaction->id }}">
                            <label class="form-check-label small text-muted" for="pending-confirmed-{{ $transaction->id }}">{{ __('I understand this amount isn\'t linked to a member account yet — it will be logged as unresolved until someone completes it.') }}</label>
                        </div>
                    </details>
                    <div class="d-flex gap-2 align-items-center">
                        <button class="btn btn-sm btn-primary ms-auto">{{ __('Split & confirm') }}</button>
                    </div>
                    <div class="small mt-2" data-split-message role="status" aria-live="polite"></div>
                </form>
            </div>
        </div>
    @endif

    <script>
    (function(){
        var rowsWrap = document.querySelector('[data-split-rows]');
        var tpl = document.getElementById('splitRowTpl');
        var addBtn = document.getElementById('splitRowAdd');
        var form = document.querySelector('[data-split-form]');
        if (!rowsWrap || !tpl || !addBtn || !form) return;
        var counter = {{ json_encode(count([0, 1])) }};

        addBtn.addEventListener('click', function(){
            var html = tpl.innerHTML.split('__I__').join(String(counter++));
            rowsWrap.insertAdjacentHTML('beforeend', html);
        });
        rowsWrap.addEventListener('click', function(e){
            var del = e.target.closest('.split-row-del');
            if (!del) return;
            if (rowsWrap.querySelectorAll('.split-row').length <= 1) return;
            del.closest('.split-row')?.remove();
            updateRunning();
        });

        var runningEl = form.querySelector('[data-split-running]');
        var pendingAmountInput = form.querySelector('[data-split-pending-amount]');
        var total = parseFloat(form.dataset.splitTotal || '0');
        function updateRunning(){
            var sum = 0;
            form.querySelectorAll('[data-split-amount]').forEach(function(i){ sum += parseFloat(i.value) || 0; });
            sum += parseFloat(pendingAmountInput && pendingAmountInput.value) || 0;
            var diff = Math.round((total - sum) * 100) / 100;
            runningEl.textContent = diff === 0
                ? '{{ __('Matches the transaction amount.') }}'
                : '{{ __('Remaining to assign:') }} €' + diff.toFixed(2);
            runningEl.className = 'small ' + (diff === 0 ? 'text-success' : 'text-muted');
        }
        form.addEventListener('input', function(e){ if (e.target.matches('[data-split-amount], [data-split-pending-amount]')) updateRunning(); });
        updateRunning();

        // Submit via AJAX — a validation failure (most commonly forgetting
        // the pending-share checkbox) must not wipe the rows/amounts the
        // bureau already typed in with a full-page reload.
        var messageEl = form.querySelector('[data-split-message]');
        form.addEventListener('submit', function(e){
            e.preventDefault();
            var submitBtn = form.querySelector('button:not([type="button"])');
            submitBtn.disabled = true;
            messageEl.textContent = '';

            window.ajax(form.action, {
                method: 'POST',
                body: new FormData(form),
            }).then(async function(r){
                var data = await r.json().catch(function(){ return {}; });
                if (r.ok && data.ok) {
                    window.location.reload();
                    return;
                }
                messageEl.className = 'small mt-2 text-danger';
                messageEl.textContent = data.message || '{{ __('Could not save.') }}';
                submitBtn.disabled = false;
            }).catch(function(){
                messageEl.className = 'small mt-2 text-danger';
                messageEl.textContent = '{{ __('Network error — nothing was saved.') }}';
                submitBtn.disabled = false;
            });
        });
    })();
    </script>
</x-admin-layout>
