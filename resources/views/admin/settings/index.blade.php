<x-admin-layout :title="__('System Settings')">
    @include('admin._settings-hub-tabs')
    <h4 class="mb-4">{{ __('System Settings') }}</h4>

    {{-- Tab navigation --}}
    <ul class="nav nav-tabs mb-4" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-club" type="button">@icon('🏢') {{ __('Club & Finance') }}</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-rules" type="button">@icon('📋') {{ __('Rules & Compliance') }}</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-appearance" type="button">@icon('🎨') {{ __('Appearance') }}</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-technical" type="button">@icon('⚙️') {{ __('Technical') }}</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-languages" type="button">@icon('🌍') {{ __('Languages') }}</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-license" type="button">@icon('🔑') {{ __('License') }}</button></li>
    </ul>

    <div class="tab-content">

    {{-- TAB 1: Club & Finance --}}
    <div class="tab-pane fade show active" id="tab-club">
    <div class="accordion" id="clubAccordion">

        {{-- Member Statuses --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" aria-expanded="true" data-bs-target="#statusSection">{{ __('Member Statuses') }}</button></h2>
            <div id="statusSection" class="accordion-collapse collapse show" data-bs-parent="#clubAccordion">
                <div class="accordion-body" id="statusesSection" data-statuses-region>
                    <table class="table table-sm align-middle">
                        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Slug') }}</th><th>{{ __('Description') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
                        <tbody>
                        @foreach($statuses as $s)
                            <tr data-status-id="{{ $s->id }}" data-status-row data-url="{{ route('admin.settings.status.update', $s) }}">
                                <td><input type="text" class="form-control form-control-sm" value="{{ $s->name }}" required aria-label="{{ __('Name') }}" data-status-field="name"></td>
                                <td><code>{{ $s->slug }}</code></td>
                                <td><input type="text" class="form-control form-control-sm" value="{{ $s->description }}" aria-label="{{ __('Description') }}" data-status-field="description"></td>
                                <td class="text-end text-nowrap">
                                    <span class="text-success small me-2 d-none" data-status-saved>@icon('✓') {{ __('Saved') }}</span>
                                    @unless(in_array($s->slug, \App\Models\MemberStatus::inactiveSlugs(), true))
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                                data-status-delete
                                                data-url="{{ route('admin.settings.status.destroy', $s) }}"
                                                data-confirm="{{ __('Delete the status “:name”? This cannot be undone.', ['name' => $s->name]) }}"
                                                title="{{ __('Delete') }}">@icon('🗑️')</button>
                                    @else
                                        <span class="badge bg-secondary" title="{{ __('Protected lifecycle status') }}">{{ __('system') }}</span>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <form method="POST" action="{{ route('admin.settings.status.store') }}" class="row g-2 mt-2">
                        @csrf
                        <div class="col-md-3"><input type="text" name="name" class="form-control form-control-sm" placeholder="{{ __('Name') }}" aria-label="{{ __('Name') }}" required></div>
                        <div class="col-md-3"><input type="text" name="slug" class="form-control form-control-sm" placeholder="{{ __('slug') }}" aria-label="{{ __('slug') }}" required></div>
                        <div class="col-md-3"><input type="text" name="description" class="form-control form-control-sm" placeholder="{{ __('Description') }}" aria-label="{{ __('Description') }}"></div>
                        <div class="col-md-3"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Status') }}</button></div>
                    </form>
                    <p class="text-muted small mt-2 mb-0">{{ __('A status can only be deleted when no member uses it and no membership fee is defined for it. Deleting a status also removes it from the dues calculator selector.') }}</p>

                    @push('scripts')
                    <script>
                    (function () {
                        const region = document.getElementById('statusesSection');
                        if (!region) { return; }

                        let timer = null;

                        function saveRow(row) {
                            const payload = {
                                name: row.querySelector('[data-status-field="name"]')?.value ?? '',
                                description: row.querySelector('[data-status-field="description"]')?.value ?? '',
                            };
                            window.ajax(row.dataset.url, {
                                method: 'PUT',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify(payload),
                            })
                            .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                            .then(function () {
                                const badge = row.querySelector('[data-status-saved]');
                                if (badge) { badge.classList.remove('d-none'); setTimeout(function () { badge.classList.add('d-none'); }, 1500); }
                            })
                            .catch(function () { if (typeof showToast === 'function') { showToast('{{ __('Save failed') }}', 'danger'); } });
                        }

                        region.addEventListener('input', function (e) {
                            const field = e.target.closest('[data-status-field]');
                            if (!field) { return; }
                            const row = field.closest('[data-status-row]');
                            clearTimeout(timer);
                            timer = setTimeout(function () { saveRow(row); }, 400);
                        });

                        region.addEventListener('click', function (e) {
                            const btn = e.target.closest('[data-status-delete]');
                            if (!btn) { return; }
                            e.preventDefault();
                            if (!window.confirm(btn.dataset.confirm || 'Delete?')) { return; }

                            btn.disabled = true;
                            window.ajax(btn.dataset.url, { method: 'DELETE' })
                            .then(async function (r) {
                                const data = await r.json().catch(function () { return {}; });
                                if (!r.ok || !data.ok) { throw new Error(data.message || ('HTTP ' + r.status)); }
                                const row = btn.closest('[data-status-row]');
                                if (row) { row.remove(); }
                                if (typeof showToast === 'function') { showToast('{{ __('Status deleted.') }}', 'success'); }
                            })
                            .catch(function (err) {
                                btn.disabled = false;
                                if (typeof showToast === 'function') { showToast(err.message || '{{ __('Delete failed') }}', 'danger'); }
                            });
                        });
                    })();
                    </script>
                    @endpush
                </div>
            </div>
        </div>

        {{-- Membership Fees (absolute amounts per status per year) --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#feesSection">{{ __('Membership Fees (per Year)') }}</button></h2>
            <div id="feesSection" class="accordion-collapse collapse" data-bs-parent="#clubAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('Set the absolute membership fee per status per season year. These amounts are decided by the Bureau or the Annual General Meeting.') }}</p>
                    @if($membershipFees->count())
                    <table class="table table-sm">
                        <thead><tr><th>{{ __('Year') }}</th><th>{{ __('Status') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Label') }}</th><th>{{ __('Notes') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach($membershipFees as $mf)
                            <tr>
                                <td>{{ $mf->season_year }}</td>
                                <td><span class="badge bg-secondary">{{ $mf->status?->name }}</span></td>
                                <td>€{{ number_format($mf->amount, 2) }}</td>
                                <td>{{ $mf->label }}</td>
                                <td class="small text-muted">{{ $mf->notes }}</td>
                                <td><form method="POST" action="{{ route('admin.settings.membership-fee.destroy', $mf) }}" class="d-inline" data-confirm="Delete?" data-confirm-style="danger" data-confirm-btn="{{ __('Confirm') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">✕</button></form></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @endif
                    <form method="POST" action="{{ route('admin.settings.membership-fee.store') }}" class="row g-2 mt-2">
                        @csrf
                        <div class="col-md-1"><input type="text" name="season_year" class="form-control form-control-sm" placeholder="{{ date('Y') }}" aria-label="{{ __('Season year') }}" value="{{ date('Y') }}" required></div>
                        <div class="col-md-2">
                            <select name="status_id" class="form-select form-select-sm" aria-label="{{ __('Status') }}" required>
                                @foreach($statuses as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-2"><input type="number" name="amount" class="form-control form-control-sm" placeholder="€" aria-label="{{ __('Amount') }}" step="0.01" min="0" required></div>
                        <div class="col-md-2"><input type="text" name="label" class="form-control form-control-sm" placeholder="{{ __('Label (optional)') }}" aria-label="{{ __('Label') }}"></div>
                        <div class="col-md-3"><input type="text" name="notes" class="form-control form-control-sm" placeholder="{{ __('Notes (e.g. AG decision)') }}" aria-label="{{ __('Notes') }}"></div>
                        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Set Fee') }}</button></div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Status Sets (eligibility base categories) --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#statusSetsSection">{{ __('Status Sets (Eligibility)') }}</button></h2>
            <div id="statusSetsSection" class="accordion-collapse collapse" data-bs-parent="#clubAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('A status set is a member\'s sticky base category. It defines which statuses a member may hold across seasons. Tick the statuses each set offers; mark one as the default (full membership). Changes save automatically.') }}</p>

                    @foreach(($statusSets ?? []) as $set)
                        @php $setStatusIds = $set->statuses->pluck('id')->all(); $defaultId = optional($set->statuses->firstWhere('pivot.is_default', true))->id; @endphp
                        <div class="card dc-card mb-2" data-set-id="{{ $set->id }}" data-url="{{ route('admin.settings.status-set.update', $set) }}">
                            <div class="card-body py-2">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <strong>{{ $set->name }}</strong> <code class="small text-muted">{{ $set->slug }}</code>
                                    <form method="POST" action="{{ route('admin.settings.status-set.destroy', $set) }}" class="d-inline" data-confirm="{{ __('Delete this set?') }}" data-confirm-style="danger">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">✕</button></form>
                                </div>
                                <div class="row">
                                    @foreach($statuses as $s)
                                        <div class="col-md-3 col-6">
                                            <div class="form-check">
                                                <input type="checkbox" class="form-check-input js-set-status" data-set="{{ $set->id }}" value="{{ $s->id }}" id="set{{ $set->id }}_st{{ $s->id }}" {{ in_array($s->id, $setStatusIds) ? 'checked' : '' }}>
                                                <label class="form-check-label small" for="set{{ $set->id }}_st{{ $s->id }}">{{ $s->name }}</label>
                                                <input type="radio" name="default_set{{ $set->id }}" class="form-check-input ms-2 js-set-default" data-set="{{ $set->id }}" value="{{ $s->id }}" title="{{ __('Default (full)') }}" aria-label="{{ __('Default (full)') }}" {{ $defaultId == $s->id ? 'checked' : '' }}>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <form method="POST" action="{{ route('admin.settings.status-set.store') }}" class="row g-2 mt-2">
                        @csrf
                        <div class="col-md-4"><input type="text" name="name" class="form-control form-control-sm" placeholder="{{ __('Set name') }}" aria-label="{{ __('Set name') }}" required></div>
                        <div class="col-md-3"><input type="text" name="slug" class="form-control form-control-sm" placeholder="{{ __('slug') }}" aria-label="{{ __('slug') }}" required></div>
                        <div class="col-md-3"><input type="text" name="description" class="form-control form-control-sm" placeholder="{{ __('Description') }}" aria-label="{{ __('Description') }}"></div>
                        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Set') }}</button></div>
                    </form>

                    @push('scripts')
                    <script>
                    (function () {
                        const section = document.getElementById('statusSetsSection');
                        if (!section) return;

                        function saveSet(setCard) {
                            const setId = setCard.dataset.setId;
                            const statuses = Array.from(setCard.querySelectorAll('.js-set-status:checked')).map(c => c.value);
                            const defaultRadio = setCard.querySelector('.js-set-default:checked');
                            const payload = { statuses: statuses, default_status_id: defaultRadio ? defaultRadio.value : null };
                            window.ajax(setCard.dataset.url, {
                                method: 'PATCH',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify(payload),
                            })
                            .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                            .then(() => { if (typeof showToast === 'function') showToast('{{ __('✓ Saved') }}', 'success'); })
                            .catch(() => { if (typeof showToast === 'function') showToast('{{ __('Save failed') }}', 'danger'); });
                        }

                        section.addEventListener('change', function (e) {
                            const el = e.target.closest('.js-set-status, .js-set-default');
                            if (!el) return;
                            const card = el.closest('[data-set-id]');
                            if (card) saveSet(card);
                        });
                    })();
                    </script>
                    @endpush
                </div>
            </div>
        </div>

        {{-- Club Identity --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#identitySection">{{ __('Club Identity') }}</button></h2>
            <div id="identitySection" class="accordion-collapse collapse" data-bs-parent="#clubAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('These details appear on public pages, emails, QR codes, and payment communications.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="club_full_name">{{ __('Club Full Name') }}</label>
                                <input type="text" id="club_full_name" name="club_full_name" class="form-control" value="{{ $themeSettings['club_full_name'] ?? '' }}" placeholder="My Diving Club" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="club_short_code">{{ __('Short Code') }}</label>
                                <input type="text" id="club_short_code" name="club_short_code" class="form-control" value="{{ $themeSettings['club_short_code'] ?? '' }}" placeholder="MDC" maxlength="10">
                                <small class="text-muted">{{ __('Used in payment communications (e.g. MDC-2026-42-NAME)') }}</small>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="club_email">{{ __('Contact Email') }}</label>
                                <input type="email" id="club_email" name="club_email" class="form-control" value="{{ $themeSettings['club_email'] ?? '' }}" placeholder="info@club.example">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="club_address">{{ __('Postal Address') }}</label>
                                <input type="text" id="club_address" name="club_address" class="form-control" value="{{ $themeSettings['club_address'] ?? '' }}" placeholder="B.P. 1162, L-1011 Luxembourg">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="club_phone">{{ __('Phone') }}</label>
                                <input type="text" id="club_phone" name="club_phone" class="form-control" value="{{ $themeSettings['club_phone'] ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="club_country">{{ __('Country') }}</label>
                                <input type="text" id="club_country" name="club_country" class="form-control" value="{{ $themeSettings['club_country'] ?? '' }}" placeholder="Luxembourg">
                            </div>
                        </div>
                        <hr>
                        <h6>@icon('🏠') {{ __('Warehouse / Club House') }}</h6>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="warehouse_address">{{ __('Warehouse Address') }}</label>
                                <input type="text" id="warehouse_address" name="warehouse_address" class="form-control" value="{{ $themeSettings['warehouse_address'] ?? '' }}" placeholder="123 Main Street, City">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="warehouse_lat">{{ __('Latitude') }}</label>
                                <input type="text" id="warehouse_lat" name="warehouse_lat" class="form-control" value="{{ $themeSettings['warehouse_lat'] ?? '' }}" placeholder="49.6547">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="warehouse_lon">{{ __('Longitude') }}</label>
                                <input type="text" id="warehouse_lon" name="warehouse_lon" class="form-control" value="{{ $themeSettings['warehouse_lon'] ?? '' }}" placeholder="6.2197">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save Club Identity') }}</button>
                    </form>

                    {{-- Training Locations --}}
                    <hr>
                    <h6>@icon('📍') {{ __('Training Locations') }}</h6>
                    <p class="text-muted small">{{ __('Add your pool, quarry, or meeting locations. These appear on the contact page with map links.') }}</p>
                    @php $locations = json_decode($themeSettings['training_locations'] ?? '[]', true) ?: []; @endphp
                    <div id="training-locations">
                        @foreach($locations as $i => $loc)
                            <div class="row g-2 mb-2 location-row">
                                <div class="col-md-4"><input type="text" name="loc_name[]" class="form-control form-control-sm" value="{{ $loc['name'] ?? '' }}" placeholder="{{ __('Name (e.g. City Pool)') }}" aria-label="{{ __('Name (e.g. City Pool)') }}"></div>
                                <div class="col-md-4"><input type="text" name="loc_address[]" class="form-control form-control-sm" value="{{ $loc['address'] ?? '' }}" placeholder="{{ __('Address') }}" aria-label="{{ __('Address') }}"></div>
                                <div class="col-md-1"><input type="text" name="loc_lat[]" class="form-control form-control-sm" value="{{ $loc['lat'] ?? '' }}" placeholder="{{ __('Lat') }}" aria-label="{{ __('Latitude') }}"></div>
                                <div class="col-md-1"><input type="text" name="loc_lon[]" class="form-control form-control-sm" value="{{ $loc['lon'] ?? '' }}" placeholder="{{ __('Lon') }}" aria-label="{{ __('Longitude') }}"></div>
                                <div class="col-md-2"><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('.location-row').remove()">✕</button></div>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mb-3" onclick="document.getElementById('training-locations').insertAdjacentHTML('beforeend', '<div class=\'row g-2 mb-2 location-row\'><div class=\'col-md-4\'><input type=\'text\' name=\'loc_name[]\' class=\'form-control form-control-sm\' placeholder=\'{{ __("Name") }}\'></div><div class=\'col-md-4\'><input type=\'text\' name=\'loc_address[]\' class=\'form-control form-control-sm\' placeholder=\'{{ __("Address") }}\'></div><div class=\'col-md-1\'><input type=\'text\' name=\'loc_lat[]\' class=\'form-control form-control-sm\' placeholder=\'Lat\'></div><div class=\'col-md-1\'><input type=\'text\' name=\'loc_lon[]\' class=\'form-control form-control-sm\' placeholder=\'Lon\'></div><div class=\'col-md-2\'><button type=\'button\' class=\'btn btn-sm btn-outline-danger\' onclick=\'this.closest(&quot;.location-row&quot;).remove()\'>✕</button></div></div>')">+ {{ __('Add Location') }}</button>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <input type="hidden" name="training_locations" id="training_locations_json">
                        <button type="submit" class="btn btn-sm btn-primary" onclick="let locs=[];document.querySelectorAll('.location-row').forEach(r=>{let n=r.querySelector('[name=\'loc_name[]\']').value;if(n)locs.push({name:n,address:r.querySelector('[name=\'loc_address[]\']').value,lat:r.querySelector('[name=\'loc_lat[]\']').value,lon:r.querySelector('[name=\'loc_lon[]\']').value})});document.getElementById('training_locations_json').value=JSON.stringify(locs)">{{ __('Save Locations') }}</button>
                    </form>

                    {{-- Social Profile Links --}}
                    <hr>
                    <h6>@icon('🔗') {{ __('Social Media Profiles') }}</h6>
                    <p class="text-muted small">{{ __('Public profile URLs shown on the contact page. Leave blank to hide.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-md-6"><label class="form-label" for="social_facebook">Facebook</label><input type="url" id="social_facebook" name="social_facebook" class="form-control form-control-sm" value="{{ $themeSettings['social_facebook'] ?? '' }}" placeholder="https://facebook.com/yourclub"></div>
                            <div class="col-md-6"><label class="form-label" for="social_instagram">Instagram</label><input type="url" id="social_instagram" name="social_instagram" class="form-control form-control-sm" value="{{ $themeSettings['social_instagram'] ?? '' }}" placeholder="https://instagram.com/yourclub"></div>
                            <div class="col-md-6"><label class="form-label" for="social_youtube">YouTube</label><input type="url" id="social_youtube" name="social_youtube" class="form-control form-control-sm" value="{{ $themeSettings['social_youtube'] ?? '' }}" placeholder="https://youtube.com/@yourclub"></div>
                            <div class="col-md-6"><label class="form-label" for="social_tiktok">TikTok</label><input type="url" id="social_tiktok" name="social_tiktok" class="form-control form-control-sm" value="{{ $themeSettings['social_tiktok'] ?? '' }}" placeholder="https://tiktok.com/@yourclub"></div>
                            <div class="col-md-6"><label class="form-label" for="social_x">X / Twitter</label><input type="url" id="social_x" name="social_x" class="form-control form-control-sm" value="{{ $themeSettings['social_x'] ?? '' }}" placeholder="https://x.com/yourclub"></div>
                            <div class="col-md-6"><label class="form-label" for="social_whatsapp">WhatsApp</label><input type="url" id="social_whatsapp" name="social_whatsapp" class="form-control form-control-sm" value="{{ $themeSettings['social_whatsapp'] ?? '' }}" placeholder="https://chat.whatsapp.com/invite-link"></div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save Social Links') }}</button>
                    </form>

                    <hr class="my-4">
                    <h6>📬 {{ __('Newsletter Settings') }}</h6>
                    <p class="text-muted small">{{ __('Override the base URL for article links in newsletters. Leave blank to use the current site URL.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-md-8">
                                <label class="form-label" for="newsletter_article_base_url">{{ __('Article Base URL') }}</label>
                                <input type="url" id="newsletter_article_base_url" name="newsletter_article_base_url" class="form-control form-control-sm" value="{{ $themeSettings['newsletter_article_base_url'] ?? '' }}" placeholder="https://www.clubcep.eu">
                                <div class="form-text">{{ __('e.g. https://www.clubcep.eu — article links will become https://www.clubcep.eu/article/slug') }}</div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="newsletter_font">{{ __('Newsletter Font') }}</label>
                                @php $currentFont = $themeSettings['newsletter_font'] ?? 'clean'; @endphp
                                <select id="newsletter_font" name="newsletter_font" class="form-select form-select-sm">
                                    <option value="clean" @selected($currentFont === 'clean')>Clean — IBM Plex Sans</option>
                                    <option value="classic" @selected($currentFont === 'classic')>Classic — Libre Baskerville</option>
                                    <option value="sharp" @selected($currentFont === 'sharp')>Sharp — JetBrains Mono</option>
                                    <option value="modern" @selected($currentFont === 'modern')>Modern — DM Sans</option>
                                </select>
                                <div class="form-text">{{ __('Font used in email newsletters. Clean is the default.') }}</div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save Newsletter Settings') }}</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Banking --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#bankingSection">{{ __('Banking (IBAN / SEPA)') }}</button></h2>
            <div id="bankingSection" class="accordion-collapse collapse" data-bs-parent="#clubAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('The club IBAN, BIC and beneficiary are shown on the membership dues calculator as the bank-transfer details.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <label class="form-label">{{ __('Club IBAN') }}</label>
                                <input type="text" name="club_iban" data-mask="iban" class="form-control" value="{{ $themeSettings['club_iban'] ?? '' }}" placeholder="LU00 0000 0000 0000 0000">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">{{ __('BIC / SWIFT') }}</label>
                                <input type="text" name="club_bic" class="form-control" value="{{ $themeSettings['club_bic'] ?? '' }}" placeholder="REDACTED-BIC">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Beneficiary Name') }}</label>
                                <input type="text" name="club_full_name" class="form-control" value="{{ $themeSettings['club_full_name'] ?? '' }}">
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <label class="form-label">{{ __('Bank Name') }}</label>
                                <input type="text" name="club_bank_name" class="form-control" value="{{ $themeSettings['club_bank_name'] ?? '' }}" placeholder="BCEE">
                            </div>
                        </div>

                        <hr>
                        <p class="text-muted small mb-2">{{ __('Dues season taper: the reduction is evaluated at today plus the grace days below, so the cutoff falls a little later than today to leave time for processing. Set an absolute reference date to freeze the rate.') }}</p>
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label" for="dues_cutoff_grace_days">{{ __('Cutoff grace (days)') }}</label>
                                <input type="number" min="0" max="120" id="dues_cutoff_grace_days" name="dues_cutoff_grace_days" class="form-control" value="{{ $themeSettings['dues_cutoff_grace_days'] ?? '0' }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="fee_taper_reference_date">{{ __('Freeze taper date (optional)') }}</label>
                                <input type="date" id="fee_taper_reference_date" name="fee_taper_reference_date" class="form-control" value="{{ $themeSettings['fee_taper_reference_date'] ?? '' }}">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save Banking Details') }}</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Medical Compliance Rules --}}
        </div>{{-- end clubAccordion --}}
        </div>{{-- end tab-club --}}

        {{-- TAB 2: Rules & Compliance --}}
        <div class="tab-pane fade" id="tab-rules">
        <div class="accordion" id="rulesAccordion">

        {{-- Medical Compliance Rules --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#medRulesSection">{{ __('Medical Compliance Rules') }}</button></h2>
            <div id="medRulesSection" class="accordion-collapse collapse show" data-bs-parent="#rulesAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('Define which certificates are required per federation, age bracket, and type. Validity is in months from issue date.') }}</p>
                    <form id="medrule-bulk" method="POST" action="{{ route('admin.settings.medical-rules.bulk-update') }}">@csrf @method('PUT')</form>
                    <table class="table table-sm">
                        <thead><tr><th>{{ __('Federation') }}</th><th>{{ __('Age From') }}</th><th>{{ __('Age To') }}</th><th>{{ __('Cert Type') }}</th><th>{{ __('Validity (months)') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach($medicalRules as $r)
                            <tr>
                                <td>
                                    <select form="medrule-bulk" name="rule[{{ $r->id }}][federation_id]" class="form-select form-select-sm" aria-label="{{ __('Federation') }}">
                                        @foreach($federations as $f)
                                            <option value="{{ $f->id }}" {{ $r->federation_id == $f->id ? 'selected' : '' }}>{{ $f->acronym }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td><input type="number" form="medrule-bulk" name="rule[{{ $r->id }}][age_bracket_low]" class="form-control form-control-sm" value="{{ $r->age_bracket_low }}" min="0" style="width:70px" aria-label="{{ __('Age from') }}"></td>
                                <td><input type="number" form="medrule-bulk" name="rule[{{ $r->id }}][age_bracket_high]" class="form-control form-control-sm" value="{{ $r->age_bracket_high }}" min="0" style="width:70px" aria-label="{{ __('Age to') }}"></td>
                                <td>
                                    <select form="medrule-bulk" name="rule[{{ $r->id }}][cert_type]" class="form-select form-select-sm" aria-label="{{ __('Certificate type') }}">
                                        @foreach(['gp' => 'GP', 'ent' => 'ENT', 'cardio' => 'Cardio', 'ophthalmologist' => 'Ophthalmologist', 'other' => 'Other'] as $v => $l)
                                            <option value="{{ $v }}" {{ $r->cert_type === $v ? 'selected' : '' }}>{{ $l }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td><input type="number" form="medrule-bulk" name="rule[{{ $r->id }}][validity_months]" class="form-control form-control-sm" value="{{ $r->validity_months }}" min="1" style="width:70px" aria-label="{{ __('Validity (months)') }}"></td>
                                <td class="text-end text-nowrap">
                                    <form method="POST" action="{{ route('admin.settings.medical-rule.destroy', $r) }}" class="d-inline" data-confirm="Delete?" data-confirm-style="danger" data-confirm-btn="{{ __('Confirm') }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">✕</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <button type="submit" form="medrule-bulk" class="btn btn-sm btn-primary">{{ __('Save all rules') }}</button>
                    <form method="POST" action="{{ route('admin.settings.medical-rule.store') }}" class="row g-2 mt-2">
                        @csrf
                        <div class="col-md-2">
                            <select name="federation_id" class="form-select form-select-sm" aria-label="{{ __('Federation') }}" required>
                                <option value="">{{ __('Federation') }}</option>
                                @foreach($federations as $f)<option value="{{ $f->id }}">{{ $f->acronym }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-1"><input type="number" name="age_bracket_low" class="form-control form-control-sm" placeholder="{{ __('From') }}" aria-label="{{ __('Age from') }}" min="0" required></div>
                        <div class="col-md-1"><input type="number" name="age_bracket_high" class="form-control form-control-sm" placeholder="{{ __('To') }}" aria-label="{{ __('Age to') }}" min="0" required></div>
                        <div class="col-md-2">
                            <select name="cert_type" class="form-select form-select-sm" aria-label="{{ __('Certificate type') }}" required>
                                <option value="gp">GP</option><option value="ent">ENT</option><option value="cardio">Cardio</option><option value="ophthalmologist">Ophthalmologist</option><option value="other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-2"><input type="number" name="validity_months" class="form-control form-control-sm" placeholder="{{ __('Months') }}" aria-label="{{ __('Validity (months)') }}" min="1" required></div>
                        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Rule') }}</button></div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Equipment Maintenance Rules --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#eqptRulesSection">{{ __('Equipment Maintenance Rules') }}</button></h2>
            <div id="eqptRulesSection" class="accordion-collapse collapse" data-bs-parent="#rulesAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('Define maintenance requirements per equipment type. Mandatory rules affect equipment compliance status.') }}</p>
                    <form id="maintrule-bulk" method="POST" action="{{ route('admin.settings.maintenance-rules.bulk-update') }}">@csrf @method('PUT')</form>
                    <table class="table table-sm">
                        <thead><tr><th>{{ __('Equipment Type') }}</th><th>{{ __('Maintenance') }}</th><th>{{ __('Interval (months)') }}</th><th>{{ __('Mandatory') }}</th><th>{{ __('Regulation') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach($maintenanceRules as $r)
                            <tr>
                                <td><input type="text" form="maintrule-bulk" name="rule[{{ $r->id }}][equipment_type]" class="form-control form-control-sm" value="{{ $r->equipment_type }}" aria-label="{{ __('Equipment Type') }}" required></td>
                                <td><input type="text" form="maintrule-bulk" name="rule[{{ $r->id }}][maintenance_name]" class="form-control form-control-sm" value="{{ $r->maintenance_name }}" aria-label="{{ __('Maintenance') }}" required></td>
                                <td><input type="number" form="maintrule-bulk" name="rule[{{ $r->id }}][interval_months]" class="form-control form-control-sm" value="{{ $r->interval_months }}" min="1" style="width:70px" aria-label="{{ __('Interval (months)') }}"></td>
                                <td><input type="checkbox" form="maintrule-bulk" name="mandatory[]" value="{{ $r->id }}" class="form-check-input" aria-label="{{ __('Mandatory') }}" {{ $r->is_mandatory ? 'checked' : '' }}></td>
                                <td><input type="text" form="maintrule-bulk" name="rule[{{ $r->id }}][regulation_reference]" class="form-control form-control-sm" value="{{ $r->regulation_reference }}" aria-label="{{ __('Regulation') }}"></td>
                                <td class="text-end text-nowrap">
                                    <form method="POST" action="{{ route('admin.settings.maintenance-rule.destroy', $r) }}" class="d-inline" data-confirm="Delete?" data-confirm-style="danger" data-confirm-btn="{{ __('Confirm') }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">✕</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <button type="submit" form="maintrule-bulk" class="btn btn-sm btn-primary">{{ __('Save all rules') }}</button>
                    <form method="POST" action="{{ route('admin.settings.maintenance-rule.store') }}" class="row g-2 mt-2">
                        @csrf
                        <div class="col-md-2"><input type="text" name="equipment_type" class="form-control form-control-sm" placeholder="{{ __('Type (e.g. regulator)') }}" aria-label="{{ __('Type (e.g. regulator)') }}" required></div>
                        <div class="col-md-3"><input type="text" name="maintenance_name" class="form-control form-control-sm" placeholder="{{ __('Maintenance name') }}" aria-label="{{ __('Maintenance name') }}" required></div>
                        <div class="col-md-1"><input type="number" name="interval_months" class="form-control form-control-sm" placeholder="{{ __('Mo.') }}" aria-label="{{ __('Interval (months)') }}" min="1" required></div>
                        <div class="col-md-1">
                            <div class="form-check mt-1"><input type="hidden" name="is_mandatory" value="0"><input type="checkbox" name="is_mandatory" value="1" id="new_maintrule_mandatory" class="form-check-input" checked><label class="form-check-label small" for="new_maintrule_mandatory">{{ __('Mand.') }}</label></div>
                        </div>
                        <div class="col-md-3"><input type="text" name="regulation_reference" class="form-control form-control-sm" placeholder="{{ __('Regulation ref (optional)') }}" aria-label="{{ __('Regulation reference') }}"></div>
                        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Rule') }}</button></div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Theme & Appearance --}}
        </div>{{-- end rulesAccordion --}}
        </div>{{-- end tab-rules --}}

        {{-- TAB 3: Appearance --}}
        <div class="tab-pane fade" id="tab-appearance">
        <div class="accordion" id="appearanceAccordion">

        {{-- Theme & Appearance --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#themeSection">{{ __('Theme & Appearance') }}</button></h2>
            <div id="themeSection" class="accordion-collapse collapse show" data-bs-parent="#appearanceAccordion">
                <div class="accordion-body">
                    {{-- Presets --}}
                    {{-- Icon toggle (default for guests) --}}
                    <h6>{{ __('Menu Icons') }}</h6>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}" class="mb-4">
                        @csrf
                        <div class="form-check form-switch">
                            <input type="hidden" name="ui_show_icons" value="0">
                            <input class="form-check-input" type="checkbox" name="ui_show_icons" value="1" id="uiShowIcons" {{ ($themeSettings['ui_show_icons'] ?? '1') === '1' ? 'checked' : '' }} onchange="this.form.submit()">
                            <label class="form-check-label" for="uiShowIcons">{{ __('Show emoji icons in menus and headings (default for guests; members can override in their profile)') }}</label>
                        </div>
                    </form>

                    {{-- Landing announcement bar --}}
                    <h6>{{ __('Landing announcement bar') }}</h6>
                    <p class="text-muted small mb-2">{{ __('A one-line banner across the top of the visual landing page. Leave the text empty to hide it; it also hides itself after the "show until" date.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}" class="row g-2 mb-4">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label small mb-1" for="landing_cta_text">{{ __('Text') }}</label>
                            <input type="text" id="landing_cta_text" name="landing_cta_text" class="form-control form-control-sm" maxlength="160" value="{{ $themeSettings['landing_cta_text'] ?? '' }}" placeholder="{{ __('Free discovery evening — Wednesday 30 September') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="landing_cta_url">{{ __('Link') }}</label>
                            <input type="url" id="landing_cta_url" name="landing_cta_url" class="form-control form-control-sm" value="{{ $themeSettings['landing_cta_url'] ?? '' }}" placeholder="https://…">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-1" for="landing_cta_until">{{ __('Show until') }}</label>
                            <input type="date" id="landing_cta_until" name="landing_cta_until" class="form-control form-control-sm" value="{{ $themeSettings['landing_cta_until'] ?? '' }}">
                        </div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">{{ __('Save') }}</button></div>
                    </form>

                    {{-- Site Layout --}}
                    <h6>{{ __('Site Layout') }}</h6>
                    <p class="text-muted small mb-2">{{ __('Controls the overall header, navigation, and page structure. Affects all visitors.') }}</p>
                    <div class="row g-3 mb-4" role="group" aria-label="{{ __('Site Layout') }}">
                        @foreach(\App\Services\ThemeService::layoutPresets() as $key => $meta)
                            @php $isActive = ($themeSettings['site_layout'] ?? 'default') === $key; @endphp
                            <div class="col-md-4">
                                <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                                    @csrf
                                    <input type="hidden" name="site_layout" value="{{ $key }}">
                                    <button type="submit" class="w-100 text-start p-3 border rounded {{ $isActive ? 'border-primary bg-primary bg-opacity-10' : '' }}" aria-pressed="{{ $isActive ? 'true' : 'false' }}" title="{{ __($meta['desc']) }}">
                                        <div class="fw-bold mb-1">{{ $meta['icon'] }} {{ __($meta['label']) }}
                                            @if($isActive)
                                                <span class="badge bg-primary ms-1">{{ __('Active') }}</span>
                                            @endif
                                        </div>
                                        <div class="text-muted small">{{ __($meta['desc']) }}</div>
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>

                    {{-- UI Style presets --}}
                    <h6>{{ __('UI Style') }}</h6>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach(\App\Services\ThemeService::stylePresets() as $key => $meta)
                            <form method="POST" action="{{ route('admin.settings.theme.update') }}" class="d-inline">
                                @csrf
                                <input type="hidden" name="ui_style" value="{{ $key }}">
                                <button class="btn btn-sm {{ ($themeSettings['ui_style'] ?? 'rounded') === $key ? 'btn-primary' : 'btn-outline-secondary' }}" title="{{ $meta['desc'] }}">
                                    {{ $meta['label'] }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                    <p class="text-muted small mb-3">
                        @php $currentStyle = \App\Services\ThemeService::stylePresets()[$themeSettings['ui_style'] ?? 'rounded'] ?? null; @endphp
                        {{ $currentStyle['desc'] ?? '' }}
                    </p>

                    {{-- Color Presets --}}
                    <h6>{{ __('Quick Presets') }}</h6>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach($themePresets as $name => $colors)
                            <form method="POST" action="{{ route('admin.settings.theme.preset') }}" class="d-inline">
                                @csrf
                                <input type="hidden" name="preset" value="{{ $name }}">
                                <button class="btn btn-sm {{ ($themeSettings['preset'] ?? '') === $name ? 'btn-primary' : 'btn-outline-secondary' }}" style="border-left: 4px solid {{ $colors['primary_color'] }}">
                                    {{ ucfirst($name) }}
                                </button>
                            </form>
                        @endforeach
                    </div>

                    {{-- Custom colors --}}
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <h6>{{ __('Colors') }}</h6>
                        <div class="row g-2 mb-3">
                            @foreach(['primary_color' => 'Primary', 'secondary_color' => 'Secondary', 'accent_color' => 'Accent', 'header_gradient_start' => 'Header Start', 'header_gradient_end' => 'Header End', 'footer_bg' => 'Footer BG'] as $key => $label)
                                <div class="col-md-2">
                                    <label class="form-label small" for="{{ $key }}">{{ $label }}</label>
                                    <input type="color" id="{{ $key }}" name="{{ $key }}" class="form-control form-control-color w-100" value="{{ $themeSettings[$key] ?? '#003366' }}">
                                </div>
                            @endforeach
                        </div>

                        <h6>{{ __('Branding') }}</h6>
                        <div class="row g-2 mb-3">
                            <div class="col-md-1"><label class="form-label small" for="logo_emoji">{{ __('Emoji') }}</label><input type="text" id="logo_emoji" name="logo_emoji" class="form-control form-control-sm" value="{{ $themeSettings['logo_emoji'] ?? '🤿' }}"></div>
                            <div class="col-md-2"><label class="form-label small" for="logo_accent_text">{{ __('Accent Text') }}</label><input type="text" id="logo_accent_text" name="logo_accent_text" class="form-control form-control-sm" value="{{ $themeSettings['logo_accent_text'] ?? 'Diving' }}"></div>
                            <div class="col-md-2"><label class="form-label small" for="logo_plain_text">{{ __('Plain Text') }}</label><input type="text" id="logo_plain_text" name="logo_plain_text" class="form-control form-control-sm" value="{{ $themeSettings['logo_plain_text'] ?? 'Club' }}"></div>
                            {{-- id suffixed _branding: "club_full_name" is already the id of the Club
                                 Identity field above, in a different <form> — duplicate ids on one
                                 page are invalid HTML even across separate forms. --}}
                            <div class="col-md-4"><label class="form-label small" for="club_full_name_branding">{{ __('Club Full Name') }}</label><input type="text" id="club_full_name_branding" name="club_full_name" class="form-control form-control-sm" value="{{ $themeSettings['club_full_name'] ?? '' }}"></div>
                        </div>

                        <h6>{{ __('Layout') }}</h6>
                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label small" for="layout_width">{{ __('Width') }}</label>
                                <select id="layout_width" name="layout_width" class="form-select form-select-sm">
                                    @foreach(['container' => 'Normal', 'container-lg' => 'Wide', 'container-xl' => 'Extra Wide', 'container-fluid' => 'Full Width'] as $v => $l)
                                        <option value="{{ $v }}" {{ ($themeSettings['layout_width'] ?? 'container-lg') === $v ? 'selected' : '' }}>{{ $l }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">{{ __('Header Bubbles') }}</label>
                                <select name="header_bubbles" class="form-select form-select-sm">
                                    <option value="1" {{ ($themeSettings['header_bubbles'] ?? '1') === '1' ? 'selected' : '' }}>{{ __('On') }}</option>
                                    <option value="0" {{ ($themeSettings['header_bubbles'] ?? '1') === '0' ? 'selected' : '' }}>{{ __('Off') }}</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">{{ __('Winter Mode') }}</label>
                                <select name="winter_mode" class="form-select form-select-sm">
                                    <option value="auto" {{ ($themeSettings['winter_mode'] ?? 'auto') === 'auto' ? 'selected' : '' }}>{{ __('Auto (December)') }}</option>
                                    <option value="on" {{ ($themeSettings['winter_mode'] ?? 'auto') === 'on' ? 'selected' : '' }}>{{ __('Always on') }}</option>
                                    <option value="off" {{ ($themeSettings['winter_mode'] ?? 'auto') === 'off' ? 'selected' : '' }}>{{ __('Off') }}</option>
                                </select>
                                <small class="text-muted">{{ __('Falling snow + a snowman by the logo.') }}</small>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save Theme') }}</button>
                    </form>

                    {{-- Article type backgrounds --}}
                    <hr>
                    <h6>{{ __('Article Type Backgrounds') }}</h6>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <div class="row g-2 mb-3">
                            @foreach(\App\Models\Article::TYPES as $key => $meta)
                                <div class="col-md-3 col-lg-2">
                                    <label class="form-label small">{{ $meta['icon'] }} {{ __($meta['label']) }}</label>
                                    <input type="color" name="article_bg_{{ $key }}" class="form-control form-control-color w-100" value="{{ $themeSettings['article_bg_' . $key] ?? $meta['color'] . '10' }}">
                                </div>
                            @endforeach
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save') }}</button>
                    </form>

                    {{-- Logo upload --}}
                    <hr>
                    <h6>{{ __('Custom Logo') }}</h6>
                    <form method="POST" action="{{ route('admin.settings.theme.logo') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-4"><input type="file" name="logo" class="form-control form-control-sm" accept="image/*"></div>
                        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Upload') }}</button></div>
                        @if($themeSettings['logo_image'] ?? null)
                            <div class="col-md-3"><img src="{{ asset('storage/' . $themeSettings['logo_image']) }}" alt="Logo" style="max-height:40px"></div>
                        @endif
                    </form>
                </div>
            </div>
        </div>

        {{-- API Configuration Guide --}}
        </div>{{-- end appearanceAccordion --}}
        </div>{{-- end tab-appearance --}}

        {{-- TAB 4: Technical --}}
        <div class="tab-pane fade" id="tab-technical">
        <div class="accordion" id="technicalAccordion">

        {{-- Email & Forwarding --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#mailSection">{{ __('Email & Forwarding') }}</button></h2>
            <div id="mailSection" class="accordion-collapse collapse show" data-bs-parent="#technicalAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('The public contact address members see is set under Club & Finance → Club Identity → Contact Email.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label" for="mail_from_address">{{ __('Default From Address') }}</label>
                                <input type="email" id="mail_from_address" name="mail_from_address" class="form-control" value="{{ $themeSettings['mail_from_address'] ?? '' }}" placeholder="{{ config('mail.from.address') }}">
                                <small class="text-muted">{{ __('Sender used for app-generated mail that doesn\'t set its own From.') }}</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="mail_from_name">{{ __('Default From Name') }}</label>
                                <input type="text" id="mail_from_name" name="mail_from_name" class="form-control" value="{{ $themeSettings['mail_from_name'] ?? '' }}" placeholder="{{ config('mail.from.name') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="mail_reply_to">{{ __('Default Reply-To') }}</label>
                                <input type="email" id="mail_reply_to" name="mail_reply_to" class="form-control" value="{{ $themeSettings['mail_reply_to'] ?? '' }}" placeholder="{{ __('none') }}">
                                <small class="text-muted">{{ __('Applied only when a send doesn\'t already set its own Reply-To.') }}</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="mail_inbound_address">{{ __('Inbound Alias Base') }}</label>
                                <input type="email" id="mail_inbound_address" name="mail_inbound_address" class="form-control" value="{{ $themeSettings['mail_inbound_address'] ?? '' }}" placeholder="{{ config('club.mail_address') }}">
                                <small class="text-muted">{{ __('Base address plus-addressed aliases are built from, e.g. club+bureau@domain.') }}</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="mail_bare_aliases">{{ __('Bare Alias Addresses') }}</label>
                                <select id="mail_bare_aliases" name="mail_bare_aliases" class="form-select">
                                    <option value="0" {{ ($themeSettings['mail_bare_aliases'] ?? '0') === '0' ? 'selected' : '' }}>{{ __('No — plus-addressed (club+bureau@domain)') }}</option>
                                    <option value="1" {{ ($themeSettings['mail_bare_aliases'] ?? '0') === '1' ? 'selected' : '' }}>{{ __('Yes — bare (bureau@domain)') }}</option>
                                </select>
                                <small class="text-muted">{{ __('Only enable this if your mail server delivers every address at this domain to the inbound mailbox (a domain-wide catch-all) — otherwise mail to these addresses will bounce.') }}</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="mail_personal_alias_cc">{{ __('Personal Alias CC') }}</label>
                                <input type="email" id="mail_personal_alias_cc" name="mail_personal_alias_cc" class="form-control" value="{{ $themeSettings['mail_personal_alias_cc'] ?? '' }}" placeholder="{{ config('club.contact_email') }}">
                                <small class="text-muted">{{ __('Also cc\'d on every member\'s personal vanity alias (sas.{name}@...), activated from their profile.') }}</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="mail_contact_cc">{{ __('External Contact CC') }}</label>
                                <input type="email" id="mail_contact_cc" name="mail_contact_cc" class="form-control" value="{{ $themeSettings['mail_contact_cc'] ?? '' }}" placeholder="{{ config('club.contact_email') }}">
                                <small class="text-muted">{{ __('Also cc\'d whenever a reply to an external-contact proxy address (sas+...@...) is relayed on to the real contact.') }}</small>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save Email Settings') }}</button>
                    </form>
                    <hr>
                    <h6>@icon('↪️') {{ __('Forwarding Rules') }}</h6>
                    <p class="text-muted small">{{ __('Mail arriving at one of these addresses is forwarded unconditionally to its targets, bypassing the normal member-only sender check — for public-facing addresses (e.g. a contact mailbox) where the sender is never a club member.') }}</p>
                    <div id="forwardingRulesSection" data-rules-region>
                        <table class="table table-sm align-middle">
                            <thead><tr><th>{{ __('Incoming address') }}</th><th>{{ __('Forwards to') }}</th><th>{{ __('Label') }}</th><th>{{ __('Enabled') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
                            <tbody>
                            @foreach($forwardingRules as $r)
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
                            @endforeach
                            </tbody>
                        </table>
                        <form method="POST" action="{{ route('admin.settings.forwarding-rule.store') }}" class="row g-2 mt-2">
                            @csrf
                            <div class="col-md-3"><input type="email" name="from_address" class="form-control form-control-sm" placeholder="{{ __('info@club.example') }}" aria-label="{{ __('Incoming address') }}" required></div>
                            <div class="col-md-3"><input type="text" name="to_addresses" class="form-control form-control-sm" placeholder="{{ __('target@gmail.example, other@example.com') }}" aria-label="{{ __('Forwards to') }}" required></div>
                            <div class="col-md-3"><input type="text" name="label" class="form-control form-control-sm" placeholder="{{ __('Label') }}" aria-label="{{ __('Label') }}"></div>
                            <div class="col-md-3"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Rule') }}</button></div>
                        </form>

                        <hr>
                        <h6>@icon('👤') {{ __('Personal Aliases') }}</h6>
                        <p class="text-muted small">{{ __('Vanity addresses (sas.{name}@...) activated from a member\'s profile — mail forwards to their own address + the Personal Alias CC above.') }}</p>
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

                        <hr>
                        <h6>@icon('📇') {{ __('External Contacts') }}</h6>
                        <p class="text-muted small">{{ __('Non-member correspondents whose mail was forwarded onward — each gets a reusable reply proxy (sas+...@...) so replies route back through our own domain instead of going straight to their real inbox.') }}</p>
                        <datalist id="externalContactCategories">
                            <option value="Business as usual">
                            <option value="Trip">
                            <option value="Potential members">
                        </datalist>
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
                        <form method="POST" action="{{ route('admin.settings.external-contact.store') }}" class="row g-2 mt-2">
                            @csrf
                            <div class="col-md-2"><input type="email" name="email" class="form-control form-control-sm" placeholder="{{ __('contact@example.com') }}" aria-label="{{ __('Email') }}" required></div>
                            <div class="col-md-2"><input type="text" name="name" class="form-control form-control-sm" placeholder="{{ __('Name') }}" aria-label="{{ __('Name') }}"></div>
                            <div class="col-md-2"><input type="text" name="company" class="form-control form-control-sm" placeholder="{{ __('Company') }}" aria-label="{{ __('Company') }}"></div>
                            <div class="col-md-2"><input type="text" name="category" class="form-control form-control-sm" list="externalContactCategories" placeholder="{{ __('Category') }}" aria-label="{{ __('Category') }}"></div>
                            <div class="col-md-2"><input type="text" name="purpose" class="form-control form-control-sm" placeholder="{{ __('Purpose') }}" aria-label="{{ __('Purpose') }}"></div>
                            <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary">{{ __('Add Contact') }}</button></div>
                        </form>

                        @push('scripts')
                        <script>
                        (function () {
                            const region = document.getElementById('forwardingRulesSection');
                            if (!region) { return; }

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

                            region.addEventListener('input', function (e) {
                                const field = e.target.closest('[data-rule-field]');
                                if (!field || field.type === 'checkbox') { return; }
                                const row = field.closest('[data-rule-row]');
                                clearTimeout(timer);
                                timer = setTimeout(function () { saveRow(row); }, 400);
                            });

                            region.addEventListener('change', function (e) {
                                const field = e.target.closest('[data-rule-field]');
                                if (!field || field.type !== 'checkbox') { return; }
                                saveRow(field.closest('[data-rule-row]'));
                            });

                            region.addEventListener('click', function (e) {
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
                    </div>
                </div>
            </div>
        </div>

        {{-- API Configuration Guide --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#apiSection">{{ __('API Keys & Configuration') }}</button></h2>
            <div id="apiSection" class="accordion-collapse collapse show" data-bs-parent="#technicalAccordion">
                <div class="accordion-body">
                    <p class="text-muted">{{ __('API keys are stored in the .env file on the server. Below is the current status of each integration.') }}</p>
                    <table class="table table-sm">
                        <thead><tr><th>{{ __('Service') }}</th><th>{{ __('Status') }}</th><th>{{ __('Notes') }}</th></tr></thead>
                        <tbody>
                            @php $keys = [
                                'Google OAuth' => ['key' => 'services.google.client_id', 'help' => 'console.cloud.google.com/apis/credentials'],
                                'Microsoft OAuth' => ['key' => 'services.microsoft.client_id', 'help' => 'portal.azure.com'],
                                'Facebook OAuth' => ['key' => 'services.facebook.client_id', 'help' => 'developers.facebook.com/apps'],
                                'X OAuth' => ['key' => 'services.x.client_id', 'help' => 'developer.x.com'],
                                'Amazon OAuth' => ['key' => 'services.amazon.client_id', 'help' => 'developer.amazon.com/loginwithamazon'],
                                'Google Maps' => ['key' => 'club.google_maps_key', 'help' => 'console.cloud.google.com — Maps JavaScript API'],
                            ]; @endphp
                            @foreach($keys as $name => $info)
                                <tr>
                                    <td>{{ $name }}</td>
                                    <td>
                                        @if(config($info['key']))
                                            <span class="badge bg-success">{{ __('Configured') }}</span>
                                        @else
                                            <span class="badge bg-warning text-dark">{{ __('Not set') }}</span>
                                        @endif
                                    </td>
                                    <td class="small text-muted">{{ $info['help'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="alert alert-info small mt-3">
                        {{ __('To update API keys, edit the .env file on the server and run') }} <code>php artisan config:clear</code>
                    </div>
                </div>
            </div>
        </div>

        {{-- Social Media Auto-Publish --}}
        <div class="accordion-item">
            <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#socialSection">{{ __('Social Media Auto-Publish') }}</button></h2>
            <div id="socialSection" class="accordion-collapse collapse" data-bs-parent="#technicalAccordion">
                <div class="accordion-body">
                    <p class="text-muted small">{{ __('When enabled, event photos with GDPR consent will be auto-published to configured social media platforms.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label" for="social_auto_publish">{{ __('Auto-Publish') }}</label>
                                <select id="social_auto_publish" name="social_auto_publish" class="form-select">
                                    <option value="0" {{ ($themeSettings['social_auto_publish'] ?? '0') === '0' ? 'selected' : '' }}>{{ __('Disabled') }}</option>
                                    <option value="1" {{ ($themeSettings['social_auto_publish'] ?? '0') === '1' ? 'selected' : '' }}>{{ __('Enabled') }}</option>
                                </select>
                            </div>
                        </div>

                        <h6 class="mt-3">Facebook <small class="text-muted">({{ __('private group') }})</small></h6>
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label" for="fb_publish_enabled">{{ __('Publish to Facebook') }}</label>
                                <select id="fb_publish_enabled" name="fb_publish_enabled" class="form-select">
                                    <option value="0" {{ ($themeSettings['fb_publish_enabled'] ?? '1') === '0' ? 'selected' : '' }}>{{ __('No') }}</option>
                                    <option value="1" {{ ($themeSettings['fb_publish_enabled'] ?? '1') === '1' ? 'selected' : '' }}>{{ __('Yes') }}</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="fb_group_is_closed">{{ __('FB Group is Closed') }}</label>
                                <select id="fb_group_is_closed" name="fb_group_is_closed" class="form-select">
                                    <option value="0" {{ ($themeSettings['fb_group_is_closed'] ?? '0') === '0' ? 'selected' : '' }}>{{ __('No / Unknown') }}</option>
                                    <option value="1" {{ ($themeSettings['fb_group_is_closed'] ?? '0') === '1' ? 'selected' : '' }}>{{ __('Yes, confirmed closed') }}</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="fb_group_id">{{ __('Facebook Group ID') }}</label>
                                <input type="text" id="fb_group_id" name="fb_group_id" class="form-control" value="{{ $themeSettings['fb_group_id'] ?? '' }}" placeholder="123456789012345">
                            </div>
                        </div>

                        <h6 class="mt-3">Instagram <small class="text-muted">({{ __('public — content rules may differ') }})</small></h6>
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label" for="ig_publish_enabled">{{ __('Publish to Instagram') }}</label>
                                <select id="ig_publish_enabled" name="ig_publish_enabled" class="form-select">
                                    <option value="0" {{ ($themeSettings['ig_publish_enabled'] ?? '0') === '0' ? 'selected' : '' }}>{{ __('No') }}</option>
                                    <option value="1" {{ ($themeSettings['ig_publish_enabled'] ?? '0') === '1' ? 'selected' : '' }}>{{ __('Yes') }}</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="ig_account_id">{{ __('Instagram Business Account ID') }}</label>
                                <input type="text" id="ig_account_id" name="ig_account_id" class="form-control" value="{{ $themeSettings['ig_account_id'] ?? '' }}" placeholder="17841400000000000">
                            </div>
                        </div>

                        <div class="alert alert-info small py-2">
                            ℹ️ {{ __('Facebook: requires') }} <code>FACEBOOK_PAGE_TOKEN</code> {{ __('in .env. Group must be confirmed closed.') }}<br>
                            ℹ️ {{ __('Instagram: requires') }} <code>INSTAGRAM_ACCESS_TOKEN</code> {{ __('in .env. Uses Instagram Graph API (Business account). Since Instagram is public, photos with faces or from minors are automatically excluded.') }}
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">{{ __('Save Social Settings') }}</button>
                    </form>
                </div>
            </div>
        </div>

    </div>{{-- end technicalAccordion --}}
    </div>{{-- end tab-technical --}}

    {{-- TAB: Languages --}}
    <div class="tab-pane fade" id="tab-languages">
        <div class="card dc-card">
            <div class="card-body">
                <h6>@icon('🌍') {{ __('Enabled Languages') }}</h6>
                <p class="text-muted small">{{ __('Uncheck languages you don\'t need. The language selector and translations will only show enabled languages.') }}</p>
                <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                    @csrf
                    @php $enabled = \App\Http\Middleware\SetLocale::enabledLocales(); @endphp
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="default_locale">{{ __('Default Language') }}</label>
                        <select id="default_locale" name="default_locale" class="form-select form-select-sm" style="max-width:300px">
                            @foreach(config('languages', []) as $code => $lang)
                                @if(in_array($code, $enabled))
                                    <option value="{{ $code }}" {{ \App\Models\ThemeSetting::get('default_locale', config('app.locale')) === $code ? 'selected' : '' }}>
                                        {{ $lang['flag'] }} {{ $lang['native'] }} ({{ $lang['label'] }})
                                    </option>
                                @endif
                            @endforeach
                        </select>
                        <small class="text-muted">{{ __('Used for new visitors and as the fallback language.') }}</small>
                    </div>
                    <div class="row">
                        @foreach(config('languages', []) as $code => $lang)
                            <div class="col-6 col-md-4 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="enabled_locales[]" value="{{ $code }}" id="locale_{{ $code }}"
                                        {{ in_array($code, $enabled) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="locale_{{ $code }}">
                                        {{ $lang['flag'] }} {{ $lang['native'] }} <span class="text-muted small">({{ $lang['label'] }})</span>
                                    </label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm mt-3">{{ __('Save Languages') }}</button>
                </form>
            </div>
        </div>
    </div>

    {{-- TAB 5: License --}}
    <div class="tab-pane fade" id="tab-license">
        @php $lic = \App\Services\LicenseService::status(); @endphp
        <div class="card dc-card mb-3">
            <div class="card-body">
                <h6>@icon('📊') {{ __('Installation Status') }}</h6>
                <p>{{ __('Active members') }}: <strong>{{ $lic['member_count'] }}</strong> / {{ $lic['free_tier_limit'] }} {{ __('free tier') }}</p>
                @if($lic['is_valid'])
                    <span class="badge bg-success fs-6">@icon('✅') {{ $lic['needs_license'] ? __('Licensed') : __('Free Tier') }}</span>
                @else
                    <span class="badge bg-danger fs-6">@icon('🔒') {{ __('License Required') }}</span>
                    <p class="text-danger mt-2">{{ __('New member registration is blocked. Enter a valid license key below.') }}</p>
                @endif
                @if($lic['license_details'])
                    <p class="mb-0 mt-2 small text-muted">
                        {{ __('Licensed for up to :max members, expires :date.', ['max' => $lic['license_details']['max_members'] ?? '—', 'date' => $lic['license_details']['expires'] ?? '—']) }}
                    </p>
                @endif
                @if(!($lic['integrity_ok'] ?? true))
                    <div class="alert alert-danger mt-2 mb-0 py-1 small">@icon('⚠️') {{ __('Integrity check failed — license service may have been tampered with.') }}</div>
                @endif
            </div>
        </div>
        <div class="card dc-card">
            <div class="card-body">
                <h6>@icon('🔑') {{ __('License Key') }}</h6>
                <form method="POST" action="{{ route('admin.settings.theme.update') }}">
                    @csrf
                    <div class="mb-3">
                        <textarea name="license_key" class="form-control font-monospace" rows="3" placeholder="{{ __('Paste your license key here...') }}" aria-label="{{ __('License Key') }}">{{ $themeSettings['license_key'] ?? '' }}</textarea>
                        <small class="text-muted">{{ __('License keys are signed codes that unlock member registration beyond 200 members.') }}</small>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">{{ __('Save License Key') }}</button>
                </form>
            </div>
        </div>
    </div>{{-- end tab-license --}}

    </div>{{-- end tab-content --}}

    <script>
    // Remember open tab + accordion section across saves
    document.querySelectorAll('[data-bs-toggle="tab"]').forEach(t => t.addEventListener('shown.bs.tab', () => sessionStorage.setItem('settings_tab', t.dataset.bsTarget)));
    document.querySelectorAll('.accordion-collapse').forEach(c => c.addEventListener('shown.bs.collapse', () => sessionStorage.setItem('settings_section', c.id)));
    const savedTab = sessionStorage.getItem('settings_tab');
    const savedSection = sessionStorage.getItem('settings_section');
    if (savedTab) { const t = document.querySelector('[data-bs-target="'+savedTab+'"]'); if (t) new bootstrap.Tab(t).show(); }
    if (savedSection) { const s = document.getElementById(savedSection); if (s) new bootstrap.Collapse(s, {toggle: true}); }
    </script>
</x-admin-layout>
