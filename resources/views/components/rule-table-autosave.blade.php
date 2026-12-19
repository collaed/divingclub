{{--
    Inline-editable-row AJAX behaviour for any table built on
    data-rule-row/data-rule-field/data-rule-delete (see
    .kiro/steering/in-place-ajax.md). Extracted from the old Settings →
    Technical → Email & Forwarding accordion, which was the only user of
    this markup; delegates from `document` rather than a named container
    so any page can drop in `<x-rule-table-autosave />` once.
--}}
@push('scripts')
<script>
(function () {
    let timer = null;

    function saveRow(row) {
        const payload = {};
        row.querySelectorAll('[data-rule-field]').forEach(function (field) {
            payload[field.dataset.ruleField] = field.type === 'checkbox' ? field.checked : field.value;
        });
        window.ajax(row.dataset.url, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        })
        .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
        .then(function () {
            const badge = row.querySelector('[data-rule-saved]');
            if (badge) { badge.classList.remove('d-none'); setTimeout(function () { badge.classList.add('d-none'); }, 1500); }
        })
        .catch(function () { if (typeof showToast === 'function') { showToast('{{ __('Save failed') }}', 'danger'); } });
    }

    document.addEventListener('input', function (e) {
        const field = e.target.closest('[data-rule-field]');
        if (!field || field.type === 'checkbox') { return; }
        const row = field.closest('[data-rule-row]');
        clearTimeout(timer);
        timer = setTimeout(function () { saveRow(row); }, 400);
    });

    document.addEventListener('change', function (e) {
        const field = e.target.closest('[data-rule-field]');
        if (!field || field.type !== 'checkbox') { return; }
        saveRow(field.closest('[data-rule-row]'));
    });

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-rule-delete]');
        if (!btn) { return; }
        e.preventDefault();
        if (!window.confirm(btn.dataset.confirm || 'Delete?')) { return; }

        btn.disabled = true;
        window.ajax(btn.dataset.url, { method: 'DELETE' })
        .then(async function (r) {
            const data = await r.json().catch(function () { return {}; });
            if (!r.ok || !data.ok) { throw new Error(data.message || ('HTTP ' + r.status)); }
            const row = btn.closest('[data-rule-row]');
            if (row) { row.remove(); }
            if (typeof showToast === 'function') { showToast('{{ __('Rule deleted.') }}', 'success'); }
        })
        .catch(function (err) {
            btn.disabled = false;
            if (typeof showToast === 'function') { showToast(err.message || '{{ __('Delete failed') }}', 'danger'); }
        });
    });
})();
</script>
@endpush
