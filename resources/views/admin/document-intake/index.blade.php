<x-admin-layout :title="__('Document Intake')">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">@icon('📥') {{ __('Document Intake') }}</h4>
    </div>
    <p class="text-muted small">{{ __('Drop federation licence scans, bank statements, FFESSM brevets exports, or insurance bordereaux here — each one is read automatically (or sent straight to the matching drop area below) and routed to the right place. If a guess is wrong, correct it in the table and it will be reprocessed.') }}</p>

    @if(session('success'))
        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
    @endif
    @error('files.*')
        <div class="alert alert-danger py-2 small">{{ $message }}</div>
    @enderror

    <div class="card dc-card mb-4">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.document-intake.store') }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-end">
                @csrf
                <div class="flex-grow-1">
                    <div class="dc-dropzone rounded d-flex align-items-center justify-content-center gap-2 text-muted small" style="border: 2px dashed #ccc;" tabindex="0" role="button">
                        <span>@icon('📥')</span>
                        <span class="dc-dropzone-label">{{ __('Drop licence scans or bank statements here, or click to browse') }}</span>
                        <input type="file" name="files[]" class="dc-dropzone-input visually-hidden" accept="application/pdf,image/jpeg,image/png" multiple required>
                    </div>
                </div>
                <button type="submit" class="btn btn-sm btn-primary flex-shrink-0">@icon('⬆️') {{ __('Upload') }}</button>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card dc-card h-100">
                <div class="card-body">
                    <h6 class="small fw-bold">@icon('🪪') {{ __('Federation licence scans') }}</h6>
                    <form method="POST" action="{{ route('admin.document-intake.store') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="intake_type" value="licence_scan">
                        <div class="dc-dropzone rounded d-flex align-items-center justify-content-center gap-2 text-muted small mb-2" style="border: 2px dashed #ccc;" tabindex="0" role="button">
                            <span>@icon('🪪')</span>
                            <span class="dc-dropzone-label">{{ __('Drop licence card photos or scanned PDFs here') }}</span>
                            <input type="file" name="files[]" class="dc-dropzone-input visually-hidden" accept="application/pdf,image/jpeg,image/png" multiple required>
                        </div>
                        <div class="d-flex gap-2">
                            <select name="federation_id" class="form-select form-select-sm">
                                <option value="">{{ __('Unsure — review later') }}</option>
                                @foreach($federations as $federation)
                                    <option value="{{ $federation->id }}">{{ $federation->acronym }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary flex-shrink-0">@icon('⬆️') {{ __('Upload') }}</button>
                        </div>
                        <p class="text-muted small mt-1 mb-0">{{ __('Picking a federation routes the scan straight to OCR; leave it unset if cards are mixed and pick it later on the Licence Scans screen.') }}</p>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card dc-card h-100">
                <div class="card-body">
                    <h6 class="small fw-bold">@icon('🏦') {{ __('Bank statements') }}</h6>
                    <form method="POST" action="{{ route('admin.document-intake.store') }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-end">
                        @csrf
                        <input type="hidden" name="intake_type" value="bank_statement">
                        <div class="flex-grow-1">
                            <div class="dc-dropzone rounded d-flex align-items-center justify-content-center gap-2 text-muted small" style="border: 2px dashed #ccc;" tabindex="0" role="button">
                                <span>@icon('🏦')</span>
                                <span class="dc-dropzone-label">{{ __('Drop the bank\'s PDF or xlsx export here') }}</span>
                                <input type="file" name="files[]" class="dc-dropzone-input visually-hidden" accept="application/pdf,.xlsx" multiple required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary flex-shrink-0">@icon('⬆️') {{ __('Upload') }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card dc-card h-100">
                <div class="card-body">
                    <h6 class="small fw-bold">@icon('🏅') {{ __('FFESSM brevets import') }}</h6>
                    <form method="POST" action="{{ route('admin.document-intake.store') }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-end">
                        @csrf
                        <input type="hidden" name="intake_type" value="ffessm_brevet">
                        <div class="flex-grow-1">
                            <div class="dc-dropzone rounded d-flex align-items-center justify-content-center gap-2 text-muted small" style="border: 2px dashed #ccc;" tabindex="0" role="button">
                                <span>@icon('🏅')</span>
                                <span class="dc-dropzone-label">{{ __('Drop a "Liste des brevets" xlsx export here') }}</span>
                                <input type="file" name="files[]" class="dc-dropzone-input visually-hidden" accept=".xlsx" multiple required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary flex-shrink-0">@icon('⬆️') {{ __('Upload') }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card dc-card h-100">
                <div class="card-body">
                    <h6 class="small fw-bold">@icon('🛡️') {{ __('Insurance bordereaux') }}</h6>
                    <form method="POST" action="{{ route('admin.document-intake.store') }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-end">
                        @csrf
                        <input type="hidden" name="intake_type" value="insurance_invoice">
                        <div class="flex-grow-1">
                            <div class="dc-dropzone rounded d-flex align-items-center justify-content-center gap-2 text-muted small" style="border: 2px dashed #ccc;" tabindex="0" role="button">
                                <span>@icon('🛡️')</span>
                                <span class="dc-dropzone-label">{{ __('Drop an insurer\'s bordereau PDF here') }}</span>
                                <input type="file" name="files[]" class="dc-dropzone-input visually-hidden" accept="application/pdf" multiple required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary flex-shrink-0">@icon('⬆️') {{ __('Upload') }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card dc-card h-100">
                <div class="card-body">
                    <h6 class="small fw-bold">@icon('🤿') {{ __('FFESSM licence/brevet invoices') }}</h6>
                    <form method="POST" action="{{ route('admin.document-intake.store') }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-end">
                        @csrf
                        <input type="hidden" name="intake_type" value="ffessm_invoice">
                        <div class="flex-grow-1">
                            <div class="dc-dropzone rounded d-flex align-items-center justify-content-center gap-2 text-muted small" style="border: 2px dashed #ccc;" tabindex="0" role="button">
                                <span>@icon('🤿')</span>
                                <span class="dc-dropzone-label">{{ __('Drop an FFESSM licence/brevet invoice PDF here') }}</span>
                                <input type="file" name="files[]" class="dc-dropzone-input visually-hidden" accept="application/pdf" multiple required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary flex-shrink-0">@icon('⬆️') {{ __('Upload') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div id="documentIntakeResults">
    @if($batchSummary)
        <div class="card dc-card mb-4 border-info">
            <div class="card-body">
                <h6 class="fw-bold">@icon('📋') {{ __('This upload') }}</h6>
                <ul class="list-unstyled small mb-2">
                    @foreach($batchSummary['documents'] as $doc)
                        <li class="mb-1">
                            <strong>{{ $doc['filename'] }}</strong>
                            <span class="badge bg-{{ match($doc['status']) { 'routed' => 'success', 'needs_review' => 'warning text-dark', 'failed' => 'danger', 'duplicate' => 'secondary', default => 'secondary' } }}">{{ __(ucfirst(str_replace('_', ' ', $doc['status']))) }}</span>
                            @if($doc['status'] === 'duplicate')
                                — {{ __('already imported previously (:number)', ['number' => $doc['number'] ?? '—']) }}
                            @elseif($doc['number'])
                                — {{ __(':number — :count row(s), declared total :total €', ['number' => $doc['number'], 'count' => $doc['rows'] ?? 0, 'total' => number_format($doc['total'] ?? 0, 2, ',', ' ')]) }}
                            @elseif($doc['error'])
                                — <span class="text-danger">{{ $doc['error'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if($batchSummary['red'] !== [])
                    <p class="text-danger small mb-1">🛑 {{ __('Needs a manual look: :names', ['names' => implode(', ', $batchSummary['red'])]) }}</p>
                @endif
                @if($batchSummary['amber'] !== [])
                    <p class="text-warning small mb-1">⚠️ {{ __('Worth a check: :names', ['names' => implode(', ', $batchSummary['amber'])]) }}</p>
                @endif

                @if($batchSummary['bonAPayerFileIds'] !== [])
                    <p class="mb-0">
                        @foreach($batchSummary['bonAPayerFileIds'] as $fileId)
                            <a href="{{ route('admin.library.download', $fileId) }}" class="fw-bold">📄 {{ __('Bon à payer') }}</a>@if(!$loop->last), @endif
                        @endforeach
                        — {{ __('total :total €', ['total' => number_format($batchSummary['grandTotal'], 2, ',', ' ')]) }}
                    </p>
                @elseif($batchSummary['stillProcessing'])
                    <p class="text-muted small mb-0">{{ __('Still processing…') }}</p>
                @endif
            </div>
        </div>
    @endif

    @foreach($awaitingDecision as $batchId => $decision)
        <div class="card dc-card mb-4 border-warning">
            <div class="card-body">
                <h6 class="fw-bold mb-1">@icon('⚠️') {{ __('A batch needs a decision') }}</h6>
                @if($decision === 'hold_all')
                    <p class="small text-muted mb-2">{{ __('This batch is on hold until its failed bordereau is fixed. If it turns out unfixable, you can pay for the rest now instead.') }}</p>
                @else
                    <p class="small text-muted mb-2">{{ __('Some of this batch\'s bordereaux failed — generate the Bon à payer for the rest now, or hold the whole batch until the failed one is fixed?') }}</p>
                @endif
                <div class="d-flex gap-2">
                    <form method="POST" action="{{ route('admin.document-intake.batch-decision', $batchId) }}">
                        @csrf
                        <input type="hidden" name="decision" value="generate_partial">
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Generate for the ready ones now') }}</button>
                    </form>
                    @if($decision !== 'hold_all')
                        <form method="POST" action="{{ route('admin.document-intake.batch-decision', $batchId) }}">
                            @csrf
                            <input type="hidden" name="decision" value="hold_all">
                            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('Hold the whole batch') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endforeach

    <div class="table-responsive">
        <table class="table table-hover align-middle table-sm">
            <thead>
                <tr>
                    <th>{{ __('File') }}</th>
                    <th>{{ __('Detected as') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Outcome') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($intakes as $intake)
                    <tr data-intake-status="{{ $intake->status }}">
                        <td class="small">{{ $intake->original_filename }}</td>
                        <td class="small">
                            @if($intake->detected_type === 'licence_scan')
                                🪪 {{ __('Licence scan') }}@if($intake->federation) ({{ $intake->federation->acronym }})@endif
                            @elseif($intake->detected_type === 'bank_statement')
                                🏦 {{ __('Bank statement') }}
                            @elseif($intake->detected_type === 'ffessm_brevet')
                                🏅 {{ __('FFESSM brevets import') }}
                                @if($intake->import_result)
                                    <br><span class="text-muted" style="font-size:.75rem">{{ __('Season :season — :certs cert(s), :licences licence(s)', ['season' => $intake->import_result['season'] ?? '—', 'certs' => ($intake->import_result['certs_created'] ?? 0) + ($intake->import_result['certs_updated'] ?? 0), 'licences' => $intake->import_result['licences_updated'] ?? 0]) }}</span>
                                @endif
                            @elseif($intake->detected_type === 'insurance_invoice')
                                🛡️ {{ __('Insurance bordereau') }}
                                @if($intake->import_result)
                                    <br><span class="text-muted" style="font-size:.75rem">{{ __('Bordereau :number — :updated updated', ['number' => $intake->import_result['bordereau_number'] ?? '—', 'updated' => $intake->import_result['updated'] ?? 0]) }}</span>
                                @elseif($intake->status === 'duplicate' && $intake->bordereau_number)
                                    <br><span class="text-muted" style="font-size:.75rem">{{ __('Bordereau :number', ['number' => $intake->bordereau_number]) }}</span>
                                @endif
                            @elseif($intake->detected_type === 'ffessm_invoice')
                                🤿 {{ __('FFESSM invoice') }}
                                @if($intake->import_result)
                                    <br><span class="text-muted" style="font-size:.75rem">{{ __('Invoice :number — :start to :end', ['number' => $intake->import_result['invoice_number'] ?? '—', 'start' => $intake->import_result['period_start'] ?? '?', 'end' => $intake->import_result['period_end'] ?? '?']) }}</span>
                                @elseif($intake->status === 'duplicate' && $intake->bordereau_number)
                                    <br><span class="text-muted" style="font-size:.75rem">{{ __('Invoice :number', ['number' => $intake->bordereau_number]) }}</span>
                                @endif
                            @else
                                <span class="text-muted">{{ __('Not yet determined') }}</span>
                            @endif
                            @if($intake->detection_reason)
                                <br><span class="text-muted" style="font-size:.75rem" title="{{ $intake->detection_reason }}">ℹ️ {{ Str::limit($intake->detection_reason, 60) }}</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge bg-{{ match($intake->status) { 'routed' => 'success', 'needs_review' => 'warning text-dark', 'failed' => 'danger', 'duplicate' => 'secondary', default => 'secondary' } }}">{{ __(ucfirst(str_replace('_', ' ', $intake->status))) }}</span>
                        </td>
                        <td class="small">
                            @if($intake->licenceScan)
                                <a href="{{ route('admin.licence-scans.index') }}">{{ __('View in Licence Scans') }}</a>
                            @elseif($intake->transactions_created !== null)
                                <a href="{{ route('admin.payments.reconciliation') }}">{{ __(':count transaction(s) → Reconciliation', ['count' => $intake->transactions_created]) }}</a>
                                @if($intake->import_result && isset($intake->import_result['imported']))
                                    <br><a href="{{ route('admin.ledger.index') }}" class="text-muted" style="font-size:.75rem">{{ __(':imported line(s) (:duplicates already known) → Ledger', ['imported' => $intake->import_result['imported'], 'duplicates' => $intake->import_result['duplicates']]) }}</a>
                                @elseif($intake->import_result && isset($intake->import_result['error']))
                                    <br><span class="text-danger" style="font-size:.75rem" title="{{ $intake->import_result['error'] }}">{{ __('Not added to the Ledger — see tooltip.') }}</span>
                                @endif
                            @elseif($intake->detected_type === 'insurance_invoice')
                                @if($intake->status === 'duplicate')
                                    <span class="text-muted">⏭️ {{ __('Already imported previously — skipped, nothing changed.') }}</span>
                                @else
                                    @if($intake->error)
                                        <span class="text-danger">{{ $intake->error }}</span>
                                    @endif
                                    @if(! empty($intake->import_result['no_payment_found']))
                                        <br><span class="text-danger" style="font-size:.75rem">🛑 {{ __(':count member(s) confirmed by the insurer have no matching payment on file — needs review (:names).', ['count' => count($intake->import_result['no_payment_found']), 'names' => implode(', ', $intake->import_result['no_payment_found'])]) }}</span>
                                    @endif
                                    @if(! empty($intake->import_result['caught_up_registrations']))
                                        <br><span class="text-warning" style="font-size:.75rem">⚠️ {{ __(':count payment(s) weren\'t marked registered yet — now caught up (:names).', ['count' => count($intake->import_result['caught_up_registrations']), 'names' => implode(', ', $intake->import_result['caught_up_registrations'])]) }}</span>
                                    @endif
                                    @if(! empty($intake->import_result['unreconciled_payments']))
                                        <br><span class="text-warning" style="font-size:.75rem">⚠️ {{ __(':count payment(s) are marked paid but were never matched to a bank transaction (:names).', ['count' => count($intake->import_result['unreconciled_payments']), 'names' => implode(', ', $intake->import_result['unreconciled_payments'])]) }}</span>
                                    @endif
                                    @if(! empty($intake->import_result['registration_date_mismatches']))
                                        <br><span class="text-warning" style="font-size:.75rem">⚠️ {{ __(':count member(s) have a bordereau date more than a week away from their Action Checklist registration date (:names).', ['count' => count($intake->import_result['registration_date_mismatches']), 'names' => implode(', ', array_column($intake->import_result['registration_date_mismatches'], 'name'))]) }}</span>
                                    @endif
                                    @if($intake->status === 'routed' && empty($intake->import_result['caught_up_registrations']) && empty($intake->import_result['unreconciled_payments']) && empty($intake->import_result['registration_date_mismatches']))
                                        <span class="text-success">{{ __('Applied.') }}</span>
                                    @endif
                                    @if($intake->library_file_id)
                                        <br><a href="{{ route('admin.library.download', $intake->library_file_id) }}" style="font-size:.75rem">📄 {{ __('Bordereau filed → Library') }}</a>
                                    @endif
                                    @if($intake->bon_a_payer_file_id)
                                        <br><a href="{{ route('admin.library.download', $intake->bon_a_payer_file_id) }}" style="font-size:.75rem">📄 {{ __('Bon à payer generated → Library') }}</a>
                                    @endif
                                @endif
                            @elseif($intake->detected_type === 'ffessm_invoice')
                                @if($intake->status === 'duplicate')
                                    <span class="text-muted">⏭️ {{ __('Already imported previously — skipped, nothing changed.') }}</span>
                                @elseif($intake->import_result)
                                    @php($r = $intake->import_result)
                                    @if(! empty($r['period_unparseable']))
                                        <span class="text-warning">⚠️ {{ __('Could not read the billing period — check manually.') }}</span>
                                    @else
                                        {{-- Informational only: licence_request_date/brevet_date aren't kept
                                             per period on the club's own records, so these counts rarely line
                                             up even for a perfectly normal invoice — not a reliable mismatch
                                             signal, just a number to glance at. --}}
                                        <span class="text-muted">
                                            {{ __('Licences: invoice :expected, on file :actual', ['expected' => $r['licence_expected'], 'actual' => $r['licence_actual']]) }}
                                        </span>
                                        <br><span class="text-muted">
                                            {{ __('Brevets: invoice :expected, on file :actual', ['expected' => $r['brevet_expected'], 'actual' => $r['brevet_actual']]) }}
                                        </span>
                                    @endif
                                    <br><span class="text-muted" style="font-size:.75rem">{{ __('Club-level fees: :total €', ['total' => number_format($r['club_fee_total'], 2, ',', ' ')]) }}</span>
                                    @foreach($ffessmOverlaps[$intake->id] ?? [] as $overlap)
                                        <br><span class="text-danger" style="font-size:.75rem">🛑 {{ __('Period overlaps invoice :number (:start to :end) already on file — check whether one of them was retracted.', ['number' => $overlap['number'] ?? '—', 'start' => $overlap['period_start'], 'end' => $overlap['period_end']]) }}</span>
                                    @endforeach
                                @endif
                                @if($intake->library_file_id)
                                    <br><a href="{{ route('admin.library.download', $intake->library_file_id) }}" style="font-size:.75rem">📄 {{ __('Invoice filed → Library') }}</a>
                                @endif
                            @elseif($intake->error)
                                <span class="text-danger">{{ $intake->error }}</span>
                            @elseif($intake->detected_type === 'ffessm_brevet' && $intake->status === 'routed')
                                <span class="text-success">{{ __('Applied.') }}</span>
                            @endif
                        </td>
                        <td>
                            @if($intake->status === 'needs_review' && ! in_array($intake->detected_type, ['ffessm_brevet', 'insurance_invoice', 'ffessm_invoice'], true))
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">{{ __('Set type') }}</button>
                                    <div class="dropdown-menu p-2" style="min-width:220px">
                                        <form method="POST" action="{{ route('admin.document-intake.reclassify', $intake) }}" class="mb-2">
                                            @csrf
                                            <input type="hidden" name="type" value="bank_statement">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary w-100">🏦 {{ __('This is a bank statement') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.document-intake.reclassify', $intake) }}" class="d-flex gap-1">
                                            @csrf
                                            <input type="hidden" name="type" value="licence_scan">
                                            <select name="federation_id" class="form-select form-select-sm" required>
                                                <option value="">{{ __('Federation…') }}</option>
                                                @foreach($federations as $federation)
                                                    <option value="{{ $federation->id }}">{{ $federation->acronym }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-outline-secondary flex-shrink-0">🪪</button>
                                        </form>
                                    </div>
                                </div>
                            @elseif($intake->detected_type === 'ffessm_brevet' && in_array($intake->status, ['needs_review', 'failed'], true))
                                <form method="POST" action="{{ route('admin.document-intake.reclassify', $intake) }}">
                                    @csrf
                                    <input type="hidden" name="type" value="ffessm_brevet">
                                    <button type="submit" class="btn btn-sm btn-outline-primary">🔄 {{ __('Retry') }}</button>
                                </form>
                            @elseif($intake->detected_type === 'insurance_invoice' && in_array($intake->status, ['needs_review', 'failed'], true))
                                <form method="POST" action="{{ route('admin.document-intake.reclassify', $intake) }}">
                                    @csrf
                                    <input type="hidden" name="type" value="insurance_invoice">
                                    <button type="submit" class="btn btn-sm btn-outline-primary">🔄 {{ __('Retry') }}</button>
                                </form>
                            @elseif($intake->detected_type === 'ffessm_invoice' && $intake->status === 'failed')
                                <form method="POST" action="{{ route('admin.document-intake.reclassify', $intake) }}">
                                    @csrf
                                    <input type="hidden" name="type" value="ffessm_invoice">
                                    <button type="submit" class="btn btn-sm btn-outline-primary">🔄 {{ __('Retry') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ __('No documents uploaded yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $intakes->links() }}
    </div>

    <style>
        .dc-dropzone { min-height: 38px; padding: 6px 10px; cursor: pointer; transition: border-color .15s, color .15s; }
        .dc-dropzone.dc-dropzone-active { border-color: #0d6efd !important; color: #0d6efd; }
        .dc-dropzone.dc-dropzone-filled { border-color: #198754 !important; color: #198754; }
    </style>
    <script>
        document.querySelectorAll('.dc-dropzone').forEach(function (zone) {
            var input = zone.querySelector('.dc-dropzone-input');
            var label = zone.querySelector('.dc-dropzone-label');
            var defaultLabel = label.textContent;

            var updateLabel = function () {
                var n = input.files.length;
                zone.classList.toggle('dc-dropzone-filled', n > 0);
                label.textContent = n > 0 ? n + ' ' + '{{ __('file(s) selected') }}' : defaultLabel;
            };

            zone.addEventListener('click', function () { input.click(); });
            zone.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
            });
            input.addEventListener('change', updateLabel);

            ['dragenter', 'dragover'].forEach(function (evt) {
                zone.addEventListener(evt, function (e) { e.preventDefault(); zone.classList.add('dc-dropzone-active'); });
            });
            ['dragleave', 'drop'].forEach(function (evt) {
                zone.addEventListener(evt, function (e) { e.preventDefault(); zone.classList.remove('dc-dropzone-active'); });
            });
            zone.addEventListener('drop', function (e) {
                input.files = e.dataTransfer.files;
                updateLabel();
            });
        });

        // Classification runs on the queue, not in the request that uploaded
        // the file — poll while anything is still "processing" so a bureau
        // member watching the screen sees it land without a manual refresh.
        // Stops polling itself once nothing is left processing.
        (function () {
            var container = document.getElementById('documentIntakeResults');
            if (!container) { return; }

            var timer = setInterval(function () {
                if (!container.querySelector('[data-intake-status="processing"]')) {
                    clearInterval(timer);

                    return;
                }
                fetch(window.location.href).then(function (r) { return r.text(); }).then(function (html) {
                    var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('documentIntakeResults');
                    if (fresh) { container.innerHTML = fresh.innerHTML; }
                }).catch(function () {});
            }, 3000);
        })();
    </script>
</x-admin-layout>
