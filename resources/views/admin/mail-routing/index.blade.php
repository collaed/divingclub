<x-admin-layout :title="__('Mail Routing')">
    <nav aria-label="breadcrumb" class="small text-muted mb-2">
        <a href="{{ route('admin.settings.index') }}#tab-technical">{{ __('Settings') }}</a> / {{ __('Technical') }} / {{ __('Email & Forwarding') }}
    </nav>
    <h4 class="mb-1">{{ __('Mail Routing') }}</h4>
    <p class="text-muted small mb-4">{{ __('Forwarding rules, personal aliases, and external-contact proxies each get their own page here.') }}</p>

    <div class="row g-4">
        <div class="col-md-4">
            <div class="card dc-card h-100">
                <div class="card-body d-flex flex-column">
                    <h6>@icon('↪️') {{ __('Forwarding Rules') }}</h6>
                    <p class="text-muted small flex-grow-1">{{ __('Mail arriving at one of these addresses forwards unconditionally to its targets — contact mailboxes, trial desk, etc.') }}</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">{{ trans_choice('{0}No rules yet|{1}:count active|[2,*]:count active', $forwardingRulesCount, ['count' => $forwardingRulesCount]) }}</span>
                        <a href="{{ route('admin.mail-routing.forwarding-rules') }}" class="btn btn-sm btn-outline-primary">{{ __('Open') }} →</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card dc-card h-100">
                <div class="card-body d-flex flex-column">
                    <h6>@icon('👤') {{ __('Personal Aliases') }}</h6>
                    <p class="text-muted small flex-grow-1">{{ __('Vanity addresses (sas.{name}@...) activated from a member\'s own profile.') }}</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">{{ trans_choice('{0}No aliases yet|{1}:count active|[2,*]:count active', $personalAliasesCount, ['count' => $personalAliasesCount]) }}</span>
                        <a href="{{ route('admin.mail-routing.personal-aliases') }}" class="btn btn-sm btn-outline-primary">{{ __('Open') }} →</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card dc-card h-100">
                <div class="card-body d-flex flex-column">
                    <h6>@icon('📇') {{ __('External Contacts') }}</h6>
                    <p class="text-muted small flex-grow-1">{{ __('Non-member correspondents with a reusable sas+ reply proxy — name, company, category, notes.') }}</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">{{ trans_choice('{0}No contacts yet|{1}:count contact|[2,*]:count contacts', $externalContactsCount, ['count' => $externalContactsCount]) }}</span>
                        <a href="{{ route('admin.mail-routing.external-contacts') }}" class="btn btn-sm btn-outline-primary">{{ __('Open') }} →</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
