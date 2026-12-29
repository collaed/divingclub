@php
    $dayNames = [__('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday'), __('Sunday')];
    $ruleTypeLabels = [
        \App\Models\EventAutomationRule::TYPE_MIN_REGISTRATIONS => __('Minimum registrations'),
        \App\Models\EventAutomationRule::TYPE_REQUIRES_LIFEGUARD => __('Requires a lifeguard'),
    ];
    $triggerLabels = [
        \App\Models\EventAutomationRule::TRIGGER_REGISTRATION_CLOSE => __('When registrations close'),
        \App\Models\EventAutomationRule::TRIGGER_HOURS_BEFORE_EVENT => __('A fixed number of hours before the event'),
    ];
@endphp
<x-admin-layout :title="__('Event Automation Rules')">
    @include('admin._diving-config-hub-tabs')
    <h4 class="mb-3">@icon('🤖') {{ __('Event Automation Rules') }}</h4>
    <p class="text-muted small">{{ __('Checked every 15 minutes and fired once due — either when registrations close, or a fixed number of hours before the event, depending on the rule. A rule on a pattern is the default for every event it generates; a rule on one specific event overrides the pattern\'s rule of the same type for that event only.') }}</p>

    @if(session('success'))
        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
    @endif

    <div class="card dc-card mb-4">
        <div class="card-header">{{ __('Add rule') }}</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.event-automation-rules.store') }}" class="row g-2">
                @csrf
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="rule-target">{{ __('Applies to') }}</label>
                    <select name="target" id="rule-target" class="form-select form-select-sm dc-target-select" required>
                        <option value="pattern">{{ __('A recurring pattern (default)') }}</option>
                        <option value="event">{{ __('One specific event (override)') }}</option>
                    </select>
                </div>
                <div class="col-md-4 dc-target-pattern">
                    <label class="form-label small mb-1" for="rule-season-pattern">{{ __('Pattern') }}</label>
                    <select name="season_pattern_id" id="rule-season-pattern" class="form-select form-select-sm">
                        @foreach($patterns as $p)
                            <option value="{{ $p->id }}">{{ $dayNames[$p->day_of_week] ?? $p->day_of_week }} {{ $p->start_time }} — {{ $p->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 dc-target-event" hidden>
                    <label class="form-label small mb-1" for="rule-event">{{ __('Event') }}</label>
                    <select name="event_id" id="rule-event" class="form-select form-select-sm">
                        @foreach($events as $e)
                            <option value="{{ $e->id }}">{{ $e->event_date?->format('d/m/Y') }} — {{ $e->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="rule-type">{{ __('Rule') }}</label>
                    <select name="rule_type" id="rule-type" class="form-select form-select-sm dc-rule-type" required>
                        @foreach($ruleTypeLabels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 dc-threshold-field">
                    <label class="form-label small mb-1" for="rule-threshold">{{ __('Threshold') }}</label>
                    <input type="number" name="threshold" id="rule-threshold" min="0" class="form-control form-control-sm" placeholder="{{ __('e.g. 4') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="rule-trigger">{{ __('When to check') }}</label>
                    <select name="trigger" id="rule-trigger" class="form-select form-select-sm dc-trigger-select">
                        @foreach($triggerLabels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 dc-hours-before-field" hidden>
                    <label class="form-label small mb-1" for="rule-hours-before">{{ __('Hours before') }}</label>
                    <input type="number" name="hours_before_event" id="rule-hours-before" min="1" class="form-control form-control-sm" placeholder="{{ __('e.g. 6') }}">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check">
                        <input type="hidden" name="cancels_event" value="0">
                        <input type="checkbox" name="cancels_event" value="1" class="form-check-input" id="dc-cancels-event">
                        <label class="form-check-label small" for="dc-cancels-event">{{ __('Also cancel the event') }}</label>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small mb-1" for="rule-email-subject">{{ __('Email subject') }}</label>
                    <input type="text" name="email_subject" id="rule-email-subject" class="form-control form-control-sm" placeholder="{{ __('Left blank: a default subject is used') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label small mb-1" for="rule-extra-recipients">{{ __('Extra fixed recipients') }}</label>
                    <input type="text" name="extra_recipients" id="rule-extra-recipients" class="form-control form-control-sm" placeholder="{{ __('comma-separated addresses') }}">
                </div>
                <div class="col-12">
                    <label class="form-label small mb-1" for="rule-email-body">{{ __('Email text') }}</label>
                    <textarea name="email_body" id="rule-email-body" rows="3" class="form-control form-control-sm" placeholder="{{ __('What the recipients will read — you can use {event}, {date}, {time}, {datetime}, {location}') }}"></textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-primary">@icon('➕') {{ __('Add rule') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>{{ __('Applies to') }}</th>
                    <th>{{ __('Rule') }}</th>
                    <th>{{ __('When') }}</th>
                    <th>{{ __('Cancels?') }}</th>
                    <th>{{ __('Recipients') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($rules as $rule)
                    <tr>
                        <td class="small">
                            @if($rule->seasonPattern)
                                <span class="badge bg-secondary">{{ __('Pattern') }}</span> {{ $dayNames[$rule->seasonPattern->day_of_week] ?? '' }} — {{ $rule->seasonPattern->title }}
                            @elseif($rule->event)
                                <span class="badge bg-info text-dark">{{ __('Event') }}</span> {{ $rule->event->title }}
                            @else
                                <span class="text-muted">{{ __('(deleted)') }}</span>
                            @endif
                        </td>
                        <td class="small">
                            {{ $ruleTypeLabels[$rule->rule_type] ?? $rule->rule_type }}
                            @if($rule->rule_type === \App\Models\EventAutomationRule::TYPE_MIN_REGISTRATIONS) (&lt; {{ $rule->threshold }}) @endif
                        </td>
                        <td class="small">
                            @if($rule->trigger === \App\Models\EventAutomationRule::TRIGGER_HOURS_BEFORE_EVENT)
                                {{ __(':hours h before the event', ['hours' => $rule->hours_before_event]) }}
                            @else
                                {{ __('Registration close') }}
                            @endif
                        </td>
                        <td class="small">{{ $rule->cancels_event ? __('Yes') : __('No') }}</td>
                        <td class="small text-muted">{{ $rule->extra_recipients ?: '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.event-automation-rules.destroy', $rule) }}" data-confirm="{{ __('Remove this rule?') }}" data-confirm-style="danger">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">@icon('🗑️') {{ __('Remove') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted text-center py-4">{{ __('No automation rules configured yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <script>
        // No inline handlers, event delegation per project JS convention.
        var targetSelect = document.querySelector('.dc-target-select');
        var patternField = document.querySelector('.dc-target-pattern');
        var eventField = document.querySelector('.dc-target-event');
        var ruleTypeSelect = document.querySelector('.dc-rule-type');
        var thresholdField = document.querySelector('.dc-threshold-field');
        var triggerSelect = document.querySelector('.dc-trigger-select');
        var hoursBeforeField = document.querySelector('.dc-hours-before-field');

        function syncTarget() {
            var isEvent = targetSelect.value === 'event';
            eventField.hidden = !isEvent;
            patternField.hidden = isEvent;
        }
        function syncThreshold() {
            thresholdField.hidden = ruleTypeSelect.value !== '{{ \App\Models\EventAutomationRule::TYPE_MIN_REGISTRATIONS }}';
        }
        function syncTrigger() {
            hoursBeforeField.hidden = triggerSelect.value !== '{{ \App\Models\EventAutomationRule::TRIGGER_HOURS_BEFORE_EVENT }}';
        }
        targetSelect.addEventListener('change', syncTarget);
        ruleTypeSelect.addEventListener('change', syncThreshold);
        triggerSelect.addEventListener('change', syncTrigger);
        syncTarget();
        syncThreshold();
        syncTrigger();
    </script>
</x-admin-layout>
