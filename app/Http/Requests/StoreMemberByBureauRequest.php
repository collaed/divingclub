<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Bureau-side exception to normal self-registration: e.g. an older member
 * with no email, someone joined on paper, or a minor dependant with no
 * email of their own (no_personal_email — see MemberController::store()).
 * Deliberately lighter than RegisterUserRequest — the bureau may not have
 * every field on hand yet and can fill the rest in from the profile
 * afterwards.
 */
class StoreMemberByBureauRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->user()?->isBureau() ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'no_personal_email' => 'sometimes|boolean',
            'email' => ['required_if:no_personal_email,0', 'nullable', 'email', 'unique:user_emails,email', 'unique:users,primary_email'],
            'status_id' => 'nullable|exists:member_statuses,id',
            'date_of_birth' => ['nullable', 'date', 'before:today', 'required_if:no_personal_email,1'],
            'phone_mobile' => 'nullable|string|max:20',
            'nationality' => ['nullable', 'string', Rule::in(config('countries.all'))],
        ];
    }

    /** A dependant with no personal email must actually be a minor — the only case the existing guardian system was built for. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->boolean('no_personal_email') || ! $this->filled('date_of_birth')) {
                return;
            }

            $dob = Carbon::parse($this->input('date_of_birth'));
            if ($dob->age >= 18) {
                $validator->errors()->add('date_of_birth', __('A profile with no personal email must be for a minor (under 18) — link an adult the normal way.'));
            }
        });
    }
}
