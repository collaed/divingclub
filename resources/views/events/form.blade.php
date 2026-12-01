<x-layout :title="$event->exists ? __('Edit Event') : __('New Event')">
    <h4 class="mb-4">{{ $event->exists ? __('Edit Event') : __('New Event') }}</h4>

    <form method="POST" action="{{ $event->exists ? route('events.update', $event) : route('events.store') }}">
        @csrf
        @if($event->exists) @method('PUT') @endif

        <div class="row">
            <div class="col-md-8 mb-3">
                <label class="form-label">{{ __('Title') }} *</label>
                <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $event->title) }}" required>
                @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">{{ __('Type') }} *</label>
                <select name="event_type" id="eventType" class="form-select" required>
                    @foreach(['pool','dive','training','theory','social','trip','apnea'] as $t)
                        <option value="{{ $t }}" {{ old('event_type', $event->event_type) === $t ? 'selected' : '' }}>{{ ucfirst($t) }}</option>
                    @endforeach
                </select>
                <div class="form-text">{{ __('The event colour follows its type (config/activity_types.php).') }}</div>
            </div>
            <div class="col-md-1 mb-3">
                <label class="form-label" for="focusGroup">{{ __('Focus') }}</label>
                <select name="focus_group" id="focusGroup" class="form-select">
                    <option value="">—</option>
                    @foreach(config('event_focus_groups') as $slug => $fg)
                        <option value="{{ $slug }}" {{ old('focus_group', $event->focus_group) === $slug ? 'selected' : '' }}>{{ $fg['icon'] }} {{ $fg['label'] }}</option>
                    @endforeach
                </select>
                <div class="form-text">{{ __('Priority equipment access.') }}</div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-3 mb-3">
                <label class="form-label" for="eventDate">{{ __('Date') }} *</label>
                <input type="text" id="eventDate" name="event_date" data-picker="date" class="form-control @error('event_date') is-invalid @enderror" value="{{ old('event_date', $event->event_date?->format('Y-m-d')) }}" required>
                @error('event_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-2 mb-3">
                <label class="form-label" for="eventTime">{{ __('Start Time') }}</label>
                <input type="text" id="eventTime" name="event_time" data-picker="time" class="form-control" value="{{ old('event_time', $event->event_time ? substr($event->event_time, 0, 5) : '') }}">
            </div>
            <div class="col-md-2 mb-3">
                <label class="form-label" for="endTime">{{ __('End Time') }}</label>
                <input type="text" id="endTime" name="end_time" data-picker="time" class="form-control" value="{{ old('end_time', $event->end_time ? substr($event->end_time, 0, 5) : '') }}">
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label" for="endDate">{{ __('End Date') }}</label>
                <input type="text" id="endDate" name="end_date" data-picker="date" class="form-control" value="{{ old('end_date', $event->end_date?->format('Y-m-d')) }}">
            </div>
            <div class="col-md-2 mb-3">
                <label class="form-label">{{ __('Season') }}</label>
                <div class="input-group">
                    <select name="season_id" class="form-select">
                        <option value="">—</option>
                        @foreach($seasons as $s)
                            <option value="{{ $s->id }}" {{ old('season_id', $event->season_id) == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    <a href="{{ route('admin.seasons.create') }}" class="btn btn-outline-secondary btn-sm" target="_blank" title="{{ __('New season') }}">+</a>
                </div>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label" for="eventLocation">{{ __('Location') }}</label>
            <input type="text" id="eventLocation" name="location" class="form-control" list="location-suggestions" value="{{ old('location', $event->location) }}" placeholder="{{ __('Address or place name (used for Google Maps link)') }}">
            <datalist id="location-suggestions">
                @foreach($locationSuggestions ?? [] as $loc)
                    <option value="{{ $loc }}">
                @endforeach
            </datalist>
        </div>

        <div class="row">
            <div class="col-md-4 mb-3">
                <label class="form-label" for="eventWeather">{{ __('Weather') }}</label>
                <input type="text" id="eventWeather" name="weather" class="form-control" value="{{ old('weather', $event->weather) }}" placeholder="{{ __('e.g. Sunny, light wind…') }}">
                <div class="form-text">{{ __('Shown on the fiche de sécurité.') }}</div>
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label" for="eventBoatName">{{ __('Boat') }}</label>
                <input type="text" id="eventBoatName" name="boat_name" class="form-control" value="{{ old('boat_name', $event->boat_name) }}">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label" for="eventBoatRegistration">{{ __('Boat Registration') }}</label>
                <input type="text" id="eventBoatRegistration" name="boat_registration" class="form-control" value="{{ old('boat_registration', $event->boat_registration) }}">
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label" for="eventDescription">{{ __('Description') }}</label>
            <textarea id="eventDescription" name="description" class="tinymce">{{ old('description', $event->description) }}</textarea>
        </div>

        <div class="row">
            <div class="col-md-3 mb-3">
                <label class="form-label">{{ __('Responsible') }}</label>
                <select name="responsible_id" class="form-select">
                    <option value="">—</option>
                    @foreach($instructors as $i)
                        <option value="{{ $i->id }}" {{ old('responsible_id', $event->responsible_id) == $i->id ? 'selected' : '' }}>{{ $i->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">{{ __('Lead Instructor') }}</label>
                <select name="instructor_id" class="form-select">
                    <option value="">—</option>
                    @foreach($instructors as $i)
                        <option value="{{ $i->id }}" {{ old('instructor_id', $event->instructor_id) == $i->id ? 'selected' : '' }}>{{ $i->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label" for="assistantIds">{{ __('Assistants') }}</label>
                <select name="assistant_ids[]" id="assistantIds" class="form-select" multiple size="4">
                    @foreach(\App\Models\User::role(['instructor','bureau_master','bureau_technical'])->with('detail')->orderBy('primary_email')->get() as $u)
                        <option value="{{ $u->id }}" {{ in_array($u->id, old('assistant_ids', $event->assistant_ids ?? [])) ? 'selected' : '' }}>
                            {{ $u->detail?->first_name }} {{ $u->detail?->last_name }}
                        </option>
                    @endforeach
                </select>
                <small class="text-muted">{{ __('Ctrl+click to select multiple') }}</small>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label" for="permissionsExpireDate">{{ __('Permissions Expire') }}</label>
                <input type="text" id="permissionsExpireDate" name="permissions_expire_date" data-picker="date" class="form-control" value="{{ old('permissions_expire_date', $event->permissions_expire_date?->format('Y-m-d')) }}">
            </div>
        </div>

        <div class="row">
            <div class="col-md-2 mb-3">
                <label class="form-label">{{ __('Max Participants') }}</label>
                <input type="number" name="max_participants" class="form-control" value="{{ old('max_participants', $event->max_participants) }}" min="1">
            </div>
            <div class="col-md-2 mb-3">
                <label class="form-label">{{ __('Est. Cost (€)') }}</label>
                <input type="number" name="estimated_cost" class="form-control" value="{{ old('estimated_cost', $event->estimated_cost) }}" step="0.01" min="0">
            </div>
            <div class="col-md-2 mb-3 pt-4">
                <div class="form-check"><input type="hidden" name="waiting_list_enabled" value="0"><input type="checkbox" name="waiting_list_enabled" value="1" class="form-check-input" {{ old('waiting_list_enabled', $event->waiting_list_enabled ?? true) ? 'checked' : '' }}><label class="form-check-label">{{ __('Waiting List') }}</label></div>
            </div>
            <div class="col-md-2 mb-3 pt-4">
                <div class="form-check"><input type="hidden" name="confirmation_required" value="0"><input type="checkbox" name="confirmation_required" value="1" class="form-check-input" {{ old('confirmation_required', $event->confirmation_required) ? 'checked' : '' }}><label class="form-check-label">{{ __('Confirm Req.') }}</label></div>
            </div>
            <div class="col-md-2 mb-3 pt-4">
                <div class="form-check"><input type="hidden" name="inscriptions_closed" value="0"><input type="checkbox" name="inscriptions_closed" value="1" class="form-check-input" {{ old('inscriptions_closed', $event->inscriptions_closed) ? 'checked' : '' }}><label class="form-check-label">{{ __('Closed') }}</label></div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-3 mb-3">
                <label class="form-label" for="registrationMode">{{ __('Registration') }}</label>
                @php $rm = old('registration_mode', $event->registration_mode ?? 'open'); @endphp
                <select name="registration_mode" id="registrationMode" class="form-select">
                    <option value="open" @selected($rm === 'open')>{{ __('Open (default)') }}</option>
                    <option value="required" @selected($rm === 'required')>{{ __('Required') }}</option>
                    <option value="not_needed" @selected($rm === 'not_needed')>{{ __('Not needed') }}</option>
                </select>
                <small class="text-muted">{{ __('"Not needed" still lets instructors register for planning.') }}</small>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">{{ __('Registration opens') }}</label>
                <input type="datetime-local" name="inscription_open_at" class="form-control" value="{{ old('inscription_open_at', $event->inscription_open_at?->clone()->setTimezone(config('club.timezone'))->format('Y-m-d\TH:i')) }}">
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">{{ __('Registration closes') }}</label>
                <input type="datetime-local" name="inscription_close_at" class="form-control" value="{{ old('inscription_close_at', $event->inscription_close_at?->clone()->setTimezone(config('club.timezone'))->format('Y-m-d\TH:i')) }}">
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label" for="requiredFederationId">{{ __('Requires licence from') }}</label>
                @php $requiredFederationId = old('required_federation_id', $event->required_federation_id); @endphp
                <select name="required_federation_id" id="requiredFederationId" class="form-select">
                    <option value="">{{ __('— none —') }}</option>
                    @foreach($federations as $federation)
                        <option value="{{ $federation->id }}" @selected((int) $requiredFederationId === $federation->id)>{{ $federation->acronym }}</option>
                    @endforeach
                </select>
                <small class="text-muted">{{ __('Registrations are held pending an active licence from this federation.') }}</small>
            </div>
        </div>

        {{-- Deposits --}}
        <h6 class="mt-3">{{ __('Deposit Schedule') }}</h6>
        <div class="row">
            @foreach([1,2,3] as $i)
                <div class="col-md-2 mb-3">
                    <label class="form-label small" for="deposit{{ $i }}Date">{{ __('Deposit :n Date', ['n' => $i]) }}</label>
                    <input type="text" id="deposit{{ $i }}Date" name="deposit_{{ $i }}_date" data-picker="date" class="form-control form-control-sm" value="{{ old('deposit_'.$i.'_date', $event->{'deposit_'.$i.'_date'}?->format('Y-m-d')) }}">
                </div>
                <div class="col-md-2 mb-3">
                    <label class="form-label small" for="deposit{{ $i }}Amount">{{ __('Amount €') }}</label>
                    <input type="number" id="deposit{{ $i }}Amount" name="deposit_{{ $i }}_amount" class="form-control form-control-sm" value="{{ old('deposit_'.$i.'_amount', $event->{'deposit_'.$i.'_amount'}) }}" step="0.01" min="0">
                </div>
            @endforeach
        </div>

        @if($event->exists && auth()->user()->isBureau() && ($event->deposit_1_amount || $event->deposit_2_amount || $event->deposit_3_amount))
            <div class="mb-3">
                <small class="form-text d-block mb-1">{{ __('Payment is configured for this event.') }}</small>
                <button type="submit" form="disablePaymentForm" class="btn btn-sm btn-outline-danger">{{ __('Disable Payment') }}</button>
            </div>
        @endif

        {{-- Communication links --}}
        <h6 class="mt-3">{{ __('Communication') }}</h6>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">{{ __('WhatsApp Group URL') }}</label>
                <input type="url" name="whatsapp_group_url" class="form-control" value="{{ old('whatsapp_group_url', $event->whatsapp_group_url) }}" placeholder="https://chat.whatsapp.com/...">
                <small class="text-muted">{{ __('Open WhatsApp → Group → Invite via link → Copy link') }}</small>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label" for="diveSiteId">{{ __('Dive Site') }}</label>
                <select name="dive_site_id" id="diveSiteId" class="form-select">
                    <option value="">{{ __('— None —') }}</option>
                    @foreach($diveSites ?? [] as $site)
                        <option value="{{ $site->id }}" @selected(old('dive_site_id', $event->dive_site_id) == $site->id)>
                            {{ $site->name }}{{ $site->max_depth ? ' (' . $site->max_depth . 'm)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        <a href="{{ route('events.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
    </form>

    @if($event->exists && auth()->user()->isBureau() && ($event->deposit_1_amount || $event->deposit_2_amount || $event->deposit_3_amount))
        <form id="disablePaymentForm" method="POST" action="{{ route('events.disable-payment', $event) }}" data-confirm="{{ __('Disable payment for this event? This clears the deposit schedule and deletes any unpaid payment records it generated. Already-paid or reconciled payments are kept untouched.') }}">
            @csrf
        </form>
    @endif

    <x-rich-editor />
</x-layout>
