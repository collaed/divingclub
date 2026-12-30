@extends('admin.guide.partials.guide-layout')
@section('content')
<h5>Fee Calculation</h5>
<p>Formula: <code>final = (base × status_multiplier × (1 − age_discount)) + optional_components</code></p>
<table class="table table-sm">
    <thead><tr><th>Factor</th><th>Value</th></tr></thead>
    <tbody>
        <tr><td>Age &lt; 18</td><td>50% discount</td></tr>
        <tr><td>Age ≥ 65</td><td>25% discount</td></tr>
        <tr><td>Honorary status</td><td>Always €0</td></tr>
        <tr><td>Status multiplier</td><td>Configured per status in Settings</td></tr>
    </tbody>
</table>

<h5>Fee Components</h5>
<p>Go to Payments → Fee Components. Create:</p>
<ul>
    <li>One <strong>base</strong> component (e.g., "Base Membership €120")</li>
    <li>Optional components: insurance levels, double affiliation, etc.</li>
</ul>
<p>Components can be tied to a specific season or be season-independent (applies to all).</p>

<h5>Generating Fees</h5>
<p>From the Payments page, select a member and click "Generate Fee". The system calculates the amount and creates a <code>payment_expected</code> record with a unique communication string:</p>
<pre class="bg-light p-2 rounded"><code>CLUB-2026-42-DUPONT MARIE+insurance_standard</code></pre>
<p>This string is used for bank reconciliation matching.</p>

<h5>Bank Reconciliation</h5>
<ol>
    <li>Go to Payments → Reconciliation</li>
    <li><strong>Import</strong> — paste bank statement text (format: <code>date;amount;communication;counterparty</code> per line)</li>
    <li><strong>Auto-match</strong> — system fuzzy-matches transactions against expected payments using communication string (+80), amount (+20), last name (+30), and IBAN (+50). Score 0–100, threshold 60 to auto-match</li>
    <li><strong>Review</strong> — confirm correct matches, ignore false positives</li>
    <li>Confirmed matches update payment status to "paid"</li>
</ol>

<h5>SEPA QR Codes</h5>
<p>Members can generate a SEPA EPC QR code for their payment. Scanning it in a banking app pre-fills the transfer with IBAN, amount, and communication string. Configure <code>CLUB_IBAN</code> in <code>.env</code>.</p>

<h5>Event Deposits</h5>
<p>Events with deposit schedules automatically create payment_expected records per instalment per registered participant.</p>

<h5>Document Intake</h5>
<p>Admin → Document Intake is a shared upload point for four document types — drop a file on the matching zone (or the generic one, which auto-detects) and it's classified and routed automatically:</p>
<ul>
    <li><strong>Federation licence scans</strong> — OCR'd and matched to a member</li>
    <li><strong>Bank statements</strong> (PDF or XLSX) — parsed into reconciliation transactions, same as pasting text under Reconciliation above</li>
    <li><strong>FFESSM brevets exports</strong> — bulk-updates certification levels from the federation's own export</li>
    <li><strong>Insurance bordereaux</strong> — LAFONT's "bordereau d'adhésions valant facture" PDFs; see below</li>
</ul>
<p>Uploading several files together in one submission is a <strong>batch</strong>. If anything can't be resolved automatically (an unrecognized name, a mismatched total), the row is flagged "needs review" instead of being guessed — correct it or retry from the Document Intake table. After upload you land back on this screen with an information panel summarizing that batch: each document's status, every red/amber warning, and the resulting "Bon à payer" total once it's ready.</p>

<h5>Insurance Bordereaux &amp; the "Bon à payer"</h5>
<p>Each row of a LAFONT bordereau updates the matched member's insurance tier and enrolment date on their licence, and checks their membership payment: if it was already marked paid but not yet flagged "insurance registered," that flag is caught up automatically (⚠️ noted); if no matching payment can be found at all, that's flagged more strongly (🛑) and the whole document is marked "needs review" — the insurance update itself still applies either way, since the insurer's confirmation is correct independently of our own bookkeeping. If a member was already flagged "insurance registered" through the Action Checklist and the bordereau's own date for them is more than a week off from that registration date, that mismatch is flagged (⚠️) too, without blocking anything.</p>
<p>A bordereau whose number was already imported before (by any batch) is detected and skipped as a <strong>duplicate</strong> — nothing is reprocessed, and it's excluded from any new "Bon à payer".</p>
<p>Once every file in a batch has finished processing, the system generates one <strong>"Bon à payer"</strong> PDF recapping the whole batch — bordereau references, every member and tier at their individual price, and the grand total — and files it, alongside each individual bordereau it was built from, in the Library under <code>Bureau/Compta/{season}</code> (e.g. <code>2026-2027</code>). Links to both appear on that batch's rows in the Document Intake table, and a matched member's own profile links to their bordereau too.</p>
@endsection
