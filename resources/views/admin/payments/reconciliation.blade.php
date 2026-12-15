<x-admin-layout :title="__('Bank Reconciliation')">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h4 class="mb-0">{{ __('Bank Reconciliation') }}</h4>
        <a href="{{ route('admin.payments.checklist') }}" class="btn btn-sm btn-outline-primary">{{ __('Action Checklist') }}</a>
        <a href="{{ route('admin.payments.unresolved-shares') }}" class="btn btn-sm btn-outline-secondary">{{ __('Unresolved Split Shares') }}</a>
    </div>

    <div class="row mb-4">
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5>{{ $summary['unmatched'] }}</h5><small class="text-muted">{{ __('Unmatched') }}</small></div></div>
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5 class="text-warning">{{ $summary['suggested'] ?? 0 }}</h5><small class="text-muted">{{ __('Suggested (pending confirm)') }}</small></div></div>
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5 class="text-info">{{ $summary['partially_assigned'] ?? 0 }}</h5><small class="text-muted">{{ __('Partially assigned') }}</small></div></div>
        <div class="col-md-3"><div class="card dc-card text-center p-3"><h5 class="text-success">{{ $summary['confirmed'] }}</h5><small class="text-muted">{{ __('Confirmed') }}</small></div></div>
    </div>

    <div class="row mb-4">
        <div class="col-md-8">
            <div class="card dc-card">
                <div class="card-header">{{ __('Import Bank Statement') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.payments.import-statement') }}" enctype="multipart/form-data">
                        @csrf
                        <ul class="nav nav-tabs mb-2" role="tablist">
                            <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#importXlsx">{{ __('Excel Upload') }}</a></li>
                            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#importPdf">{{ __('PDF Upload') }}</a></li>
                            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#importText">{{ __('Paste Text') }}</a></li>
                        </ul>
                        <div class="tab-content">
                            <div class="tab-pane active" id="importXlsx">
                                <input type="file" name="statement_xlsx" class="form-control form-control-sm mb-2" accept=".xlsx">
                                <input type="text" name="statement_ref" class="form-control form-control-sm mb-2" placeholder="{{ __('Statement number (optional)') }}">
                                <p class="small text-muted">{{ __('Upload the bank\'s XLSX account-history export. Preferred over PDF: real dates/amounts and a real IBAN for matching, not OCR text.') }}</p>
                            </div>
                            <div class="tab-pane" id="importPdf">
                                <input type="file" name="statement_pdf" class="form-control form-control-sm mb-2" accept=".pdf">
                                <input type="text" name="statement_ref" class="form-control form-control-sm mb-2" placeholder="{{ __('Statement number (optional)') }}">
                                <p class="small text-muted">{{ __('Upload a bank statement PDF. Text-based PDFs are parsed directly; scanned PDFs go through OCR (requires Tesseract).') }}</p>
                            </div>
                            <div class="tab-pane" id="importText">
                                <p class="small text-muted">{{ __('Paste bank statement (one line per transaction: date;amount;communication;counterparty)') }}</p>
                                <textarea name="statement" class="form-control mb-2" rows="5" placeholder="17/03/2026;153.50;CLUB-2026-3-DUPONT MARIE;Marie Dupont"></textarea>
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm">{{ __('Import') }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <form method="POST" action="{{ route('admin.payments.suggest-matches') }}">
                @csrf
                <button class="btn btn-warning w-100 mb-2">{{ __('Suggest Matches') }}</button>
            </form>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.payments.reconciliation') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <label for="tagFilter" class="form-label mb-0 small">{{ __('Filter by Ledger tag') }}</label>
        <select name="tag" id="tagFilter" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All transactions') }}</option>
            @foreach($ledgerTagOptions as $tag)
                <option value="{{ $tag->slug }}" @selected($tagFilter === $tag->slug)>{{ $tag->label }}</option>
            @endforeach
            <option value="__untagged" @selected($tagFilter === '__untagged')>{{ __('Untagged') }}</option>
        </select>
        <div class="form-check">
            <input type="checkbox" name="exclude" value="1" id="excludeTag" class="form-check-input" @checked(request()->boolean('exclude')) onchange="this.form.submit()">
            <label for="excludeTag" class="form-check-label small">{{ __('Exclude selected (show everything else)') }}</label>
        </div>
        @if($tagFilter !== null)
            <a href="{{ route('admin.payments.reconciliation') }}" class="btn btn-sm btn-outline-secondary">{{ __('Clear filter') }}</a>
        @endif
    </form>

    <div class="table-responsive">
        <table class="table table-sm table-hover">
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Communication') }}</th><th>{{ __('Match') }}</th><th>{{ __('Score') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
            @foreach($transactions as $tx)
                <tr class="{{ $tx->status === 'confirmed' ? 'table-success' : ($tx->status === 'suggested' ? 'table-warning' : ($tx->status === 'partially_assigned' ? 'table-info' : '')) }}">
                    <td>{{ $tx->transaction_date->format('d/m/Y') }}</td>
                    <td>€{{ number_format($tx->amount, 2) }}</td>
                    <td class="small">
                        <a href="{{ route('admin.payments.transactions.show', $tx) }}">{{ Str::limit($tx->communication, 40) }}</a>
                        @php($tags = $ledgerTags->get($tx->id))
                        @if($tags && $tags->isNotEmpty())
                            @php($nonCotisation = $tags->doesntContain(fn ($t) => $t->slug === 'cotisation'))
                            <br>
                            @foreach($tags as $tag)
                                <span class="badge bg-{{ $nonCotisation ? 'secondary' : 'success' }}" title="{{ __('Already classified in the Ledger') }}">{{ $tag->label }}</span>
                            @endforeach
                            @if($nonCotisation)
                                <div class="text-muted" style="font-size:.7rem">{{ __('Not a membership due — excluded from auto-matching.') }}</div>
                            @endif
                        @endif
                    </td>
                    <td class="small">
                        {{ $tx->matchedPayment?->user?->name }}
                        @if($tx->status === 'partially_assigned')
                            <div class="text-info">€{{ number_format((float) $tx->pending_amount, 2) }} {{ __('pending') }} — {{ $tx->pending_note }}</div>
                        @endif
                    </td>
                    <td>
                        @if($tx->match_score)
                            <span @if($tx->match_reason) title="{{ $tx->match_reason }}" style="cursor:help" @endif>{{ $tx->match_score }}%{{ $tx->match_reason ? ' 🤖' : '' }}</span>
                        @elseif($tx->match_reason)
                            <span title="{{ $tx->match_reason }}" style="cursor:help" class="text-muted">{{ __('Manual') }}</span>
                        @endif
                    </td>
                    <td><span class="badge bg-{{ $tx->status === 'confirmed' ? 'success' : ($tx->status === 'suggested' ? 'warning text-dark' : ($tx->status === 'partially_assigned' ? 'info text-dark' : 'secondary')) }}">{{ $tx->status === 'partially_assigned' ? __('Partially assigned') : ucfirst($tx->status) }}</span></td>
                    <td class="text-nowrap">
                        <a href="{{ route('admin.payments.transactions.show', $tx) }}" class="btn btn-sm btn-outline-primary">{{ __('Details') }}</a>
                        @if($tx->status === 'suggested')
                            <form method="POST" action="{{ route('admin.payments.confirm-match', $tx) }}" class="d-inline">@csrf <button class="btn btn-sm btn-success">✓</button></form>
                        @endif
                        @if($tx->status !== 'confirmed' && $tx->status !== 'ignored' && $tx->status !== 'partially_assigned')
                            <form method="POST" action="{{ route('admin.payments.ignore', $tx) }}" class="d-inline">@csrf <button class="btn btn-sm btn-outline-secondary">✕</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $transactions->links() }}
</x-admin-layout>
