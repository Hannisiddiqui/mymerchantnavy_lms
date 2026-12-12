<?php

namespace App\Http\Requests\Auth;

use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates identifier and one-time code for login verification.
 * Adapts to Admin Setting: email, phone, or hybrid (both).
 */
class VerifyOtpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email') && filled($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
        if ($this->has('phone') && filled($this->input('phone'))) {
            $this->merge(['phone' => preg_replace('/\D/', '', (string) $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        $method = Setting::get('login_method', config('lms.login_method', 'email'));

        if ($method === 'phone') {
            $identifier = ['phone' => ['required', 'regex:/^[6-9]\d{9}$/']];
        } elseif ($method === 'both') {
            $identifier = [
                'phone' => ['required_without:email', 'nullable', 'regex:/^[6-9]\d{9}$/'],
                'email' => ['required_without:phone', 'nullable', 'email:rfc', 'max:190'],
            ];
        } else {
            // Default email, but allow phone if explicitly supplied
            if ($this->filled('phone') && ! $this->filled('email')) {
                $identifier = ['phone' => ['required', 'regex:/^[6-9]\d{9}$/']];
            } else {
                $identifier = ['email' => ['required', 'email:rfc', 'max:190']];
            }
        }

        return $identifier + [
            'code' => ['required', 'digits:' . config('otp.length', 6)],
            'device_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Enter the verification code.',
            'code.digits' => 'The verification code must be ' . config('otp.length', 6) . ' digits.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number.',
        ];
    }
}
