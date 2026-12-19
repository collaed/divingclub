<x-admin-layout :title="__('Personal Aliases')">
    <nav aria-label="breadcrumb" class="small text-muted mb-2">
        <a href="{{ route('admin.mail-routing.index') }}">{{ __('Mail Routing') }}</a> / {{ __('Personal Aliases') }}
    </nav>
    <h4 class="mb-1">@icon('👤') {{ __('Personal Aliases') }}</h4>
    <p class="text-muted small mb-4">{{ __('Vanity addresses (sas.{name}@...) activated from a member\'s profile — mail forwards to their own address + the Personal Alias CC set under Settings → Technical.') }}</p>

    <div class="card dc-card">
        <div class="card-body">
            <table class="table table-sm align-middle">
                <thead><tr><th>{{ __('Member') }}</th><th>{{ __('Address') }}</th><th>{{ __('Forwards to') }}</th><th>{{ __('Enabled') }}</th><th>{{ __('Last used') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
                <tbody>
                @forelse($personalAliases as $r)
                    <tr data-rule-id="{{ $r->id }}" data-rule-row data-url="{{ route('admin.settings.forwarding-rule.update', $r) }}">
                        <td>{{ $r->user?->name ?? '—' }}</td>
                        <td><code>{{ $r->from_address }}</code></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $r->to_addresses }}" required aria-label="{{ __('Forwards to') }}" data-rule-field="to_addresses"></td>
                        <td><input type="checkbox" class="form-check-input" data-rule-field="enabled" {{ $r->enabled ? 'checked' : '' }}></td>
                        <td class="small text-muted">
                            @php $last = $r->lastForwardedAt(); @endphp
                            {{ $last ? $last->diffForHumans() : __('Never') }}
                        </td>
                        <td class="text-end text-nowrap">
                            <span class="text-success small me-2 d-none" data-rule-saved>@icon('✓') {{ __('Saved') }}</span>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-rule-delete data-url="{{ route('admin.settings.forwarding-rule.destroy', $r) }}" data-confirm="{{ __('Delete the personal alias for “:name”?', ['name' => $r->user?->name ?? $r->from_address]) }}" title="{{ __('Delete') }}">@icon('🗑️')</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted text-center py-3">{{ __('No personal aliases activated yet — activate one from a member\'s profile.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-rule-table-autosave />
</x-admin-layout>
