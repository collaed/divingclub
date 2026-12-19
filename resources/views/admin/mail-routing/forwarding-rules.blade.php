<x-admin-layout :title="__('Forwarding Rules')">
    <nav aria-label="breadcrumb" class="small text-muted mb-2">
        <a href="{{ route('admin.mail-routing.index') }}">{{ __('Mail Routing') }}</a> / {{ __('Forwarding Rules') }}
    </nav>
    <h4 class="mb-1">@icon('↪️') {{ __('Forwarding Rules') }}</h4>
    <p class="text-muted small mb-4">{{ __('Mail arriving at one of these addresses is forwarded unconditionally to its targets, bypassing the normal member-only sender check — for public-facing addresses (e.g. a contact mailbox) where the sender is never a club member.') }}</p>

    <div class="card dc-card">
        <div class="card-body">
            <table class="table table-sm align-middle">
                <thead><tr><th>{{ __('Incoming address') }}</th><th>{{ __('Forwards to') }}</th><th>{{ __('Label') }}</th><th>{{ __('Enabled') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
                <tbody>
                @forelse($forwardingRules as $r)
                    <tr data-rule-id="{{ $r->id }}" data-rule-row data-url="{{ route('admin.settings.forwarding-rule.update', $r) }}">
                        <td><code>{{ $r->from_address }}</code></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $r->to_addresses }}" required aria-label="{{ __('Forwards to') }}" data-rule-field="to_addresses"></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $r->label }}" aria-label="{{ __('Label') }}" data-rule-field="label"></td>
                        <td><input type="checkbox" class="form-check-input" data-rule-field="enabled" {{ $r->enabled ? 'checked' : '' }}></td>
                        <td class="text-end text-nowrap">
                            <span class="text-success small me-2 d-none" data-rule-saved>@icon('✓') {{ __('Saved') }}</span>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-rule-delete data-url="{{ route('admin.settings.forwarding-rule.destroy', $r) }}" data-confirm="{{ __('Delete the forwarding rule for “:name”?', ['name' => $r->from_address]) }}" title="{{ __('Delete') }}">@icon('🗑️')</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted text-center py-3">{{ __('No forwarding rules yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            <form method="POST" action="{{ route('admin.settings.forwarding-rule.store') }}" class="row g-2 mt-2">
                @csrf
                <div class="col-md-3"><input type="email" name="from_address" class="form-control form-control-sm" placeholder="{{ __('info@club.example') }}" aria-label="{{ __('Incoming address') }}" required></div>
                <div class="col-md-3"><input type="text" name="to_addresses" class="form-control form-control-sm" placeholder="{{ __('target@gmail.example, other@example.com') }}" aria-label="{{ __('Forwards to') }}" required></div>
                <div class="col-md-3"><input type="text" name="label" class="form-control form-control-sm" placeholder="{{ __('Label') }}" aria-label="{{ __('Label') }}"></div>
                <div class="col-md-3"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Rule') }}</button></div>
            </form>
        </div>
    </div>

    <x-rule-table-autosave />
</x-admin-layout>
