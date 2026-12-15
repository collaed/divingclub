<x-admin-layout :title="__('Add Member')">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h4 class="mb-0">{{ __('Add Member') }}</h4>
        <a href="{{ route('admin.members.index') }}" class="btn btn-outline-secondary btn-sm">← {{ __('Back to member list') }}</a>
    </div>

    <p class="text-muted small">{{ __('Members are expected to register themselves. Use this only for exceptions — no email, joined on paper, etc. The member is created active and gets a link to set their own password; you can fill in the rest of their profile afterwards.') }}</p>

    <div class="card dc-card">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.members.store') }}" class="row g-3">
                @csrf
                <div class="col-md-6">
                    <label class="form-label">{{ __('First name') }}</label>
                    <input type="text" name="first_name" class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name') }}" required>
                    @error('first_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Last name') }}</label>
                    <input type="text" name="last_name" class="form-control @error('last_name') is-invalid @enderror" value="{{ old('last_name') }}" required>
                    @error('last_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Email') }}</label>
                    <input type="email" name="email" id="memberEmail" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}" required>
                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input type="checkbox" name="no_personal_email" value="1" class="form-check-input" id="noPersonalEmail" {{ old('no_personal_email') ? 'checked' : '' }}>
                        <label class="form-check-label small" for="noPersonalEmail">{{ __('No personal email (e.g. a child brought to the pool) — manage them via a guardian link instead. Must be a minor.') }}</label>
                    </div>
                    @error('no_personal_email') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Status') }}</label>
                    <select name="status_id" class="form-select @error('status_id') is-invalid @enderror">
                        <option value="" {{ old('status_id') ? '' : 'selected' }}>{{ __('— Select (defaults to Active) —') }}</option>
                        @foreach($statuses as $s)
                            <option value="{{ $s->id }}" {{ old('status_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    @error('status_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Date of birth') }}</label>
                    <input type="date" name="date_of_birth" id="memberDob" class="form-control @error('date_of_birth') is-invalid @enderror" value="{{ old('date_of_birth') }}">
                    @error('date_of_birth') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Mobile phone') }}</label>
                    <input type="tel" data-phone name="phone_mobile" class="form-control @error('phone_mobile') is-invalid @enderror" value="{{ old('phone_mobile') }}">
                    @error('phone_mobile') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Nationality') }}</label>
                    <x-country-select name="nationality" :value="old('nationality')" />
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">@icon('➕') {{ __('Create member') }}</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function(){
        var checkbox = document.getElementById('noPersonalEmail');
        var email = document.getElementById('memberEmail');
        var dob = document.getElementById('memberDob');
        if (!checkbox || !email || !dob) return;
        function sync(){
            email.required = !checkbox.checked;
            email.disabled = checkbox.checked;
            dob.required = checkbox.checked;
        }
        checkbox.addEventListener('change', sync);
        sync();
    })();
    </script>
</x-admin-layout>
