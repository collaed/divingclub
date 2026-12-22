<x-admin-layout :title="__('External Contacts')">
    <nav aria-label="breadcrumb" class="small text-muted mb-2">
        <a href="{{ route('admin.mail-routing.index') }}">{{ __('Mail Routing') }}</a> / {{ __('External Contacts') }}
    </nav>
    <h4 class="mb-1">@icon('📇') {{ __('External Contacts') }}</h4>
    <p class="text-muted small mb-4">{{ __('Non-member correspondents whose mail was forwarded onward — each gets a reusable reply proxy (sas+...@...) so replies route back through our own domain instead of going straight to their real inbox.') }}</p>

    <datalist id="externalContactCategories">
        <option value="Business as usual">
        <option value="Trip">
        <option value="Potential members">
    </datalist>

    <div class="card dc-card">
        <div class="card-body">
            <div style="overflow-x:auto">
            <table class="table table-sm align-middle">
                <thead><tr><th>{{ __('Email') }}</th><th>{{ __('Proxy address') }}</th><th>{{ __('Name') }}</th><th>{{ __('Company') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Purpose') }}</th><th>{{ __('Category') }}</th><th>{{ __('Notes') }}</th><th>{{ __('Last forwarded') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
                <tbody>
                @forelse($externalContacts as $c)
                    <tr data-rule-id="{{ $c->id }}" data-rule-row data-url="{{ route('admin.settings.external-contact.update', $c) }}">
                        <td><code>{{ $c->email }}</code></td>
                        <td><code>{{ $c->proxy_address }}</code></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $c->name }}" aria-label="{{ __('Name') }}" data-rule-field="name"></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $c->company }}" aria-label="{{ __('Company') }}" data-rule-field="company"></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $c->phone }}" aria-label="{{ __('Phone') }}" data-rule-field="phone"></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $c->purpose }}" aria-label="{{ __('Purpose') }}" data-rule-field="purpose"></td>
                        <td><input type="text" class="form-control form-control-sm" list="externalContactCategories" value="{{ $c->category }}" aria-label="{{ __('Category') }}" data-rule-field="category"></td>
                        <td><input type="text" class="form-control form-control-sm" value="{{ $c->notes }}" aria-label="{{ __('Notes') }}" data-rule-field="notes"></td>
                        <td class="small text-muted">{{ $c->last_forwarded_at?->diffForHumans() ?? __('Never') }}</td>
                        <td class="text-end text-nowrap">
                            <span class="text-success small me-2 d-none" data-rule-saved>@icon('✓') {{ __('Saved') }}</span>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-rule-delete data-url="{{ route('admin.settings.external-contact.destroy', $c) }}" data-confirm="{{ __('Delete the external contact “:email”?', ['email' => $c->email]) }}" title="{{ __('Delete') }}">@icon('🗑️')</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-muted text-center py-3">{{ __('No external contacts yet — one is created automatically the first time a forwarding rule relays mail from a new external sender.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
            <form method="POST" action="{{ route('admin.settings.external-contact.store') }}" class="row g-2 mt-2">
                @csrf
                <div class="col-md-2"><input type="email" name="email" class="form-control form-control-sm" placeholder="{{ __('contact@example.com') }}" aria-label="{{ __('Email') }}" required></div>
                <div class="col-md-2"><input type="text" name="name" class="form-control form-control-sm" placeholder="{{ __('Name') }}" aria-label="{{ __('Name') }}"></div>
                <div class="col-md-2"><input type="text" name="company" class="form-control form-control-sm" placeholder="{{ __('Company') }}" aria-label="{{ __('Company') }}"></div>
                <div class="col-md-2"><input type="text" name="category" class="form-control form-control-sm" list="externalContactCategories" placeholder="{{ __('Category') }}" aria-label="{{ __('Category') }}"></div>
                <div class="col-md-2"><input type="text" name="purpose" class="form-control form-control-sm" placeholder="{{ __('Purpose') }}" aria-label="{{ __('Purpose') }}"></div>
                <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Contact') }}</button></div>
            </form>
        </div>
    </div>

    <x-rule-table-autosave />
</x-admin-layout>
