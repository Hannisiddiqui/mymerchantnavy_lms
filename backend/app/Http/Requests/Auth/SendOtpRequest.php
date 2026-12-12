<?php

namespace App\Http\Requests\Auth;

use App\Models\Setting;
use App\Rules\NotDisposableEmail;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates identifier for login code delivery (email or mobile phone).
 * Dynamically adapts to Admin Setting: email, phone, or hybrid (both).
 */
class SendOtpRequest extends FormRequest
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
            return ['phone' => ['required', 'regex:/^[6-9]\d{9}$/']];
        }

        if ($method === 'both') {
            return [
                'phone' => ['required_without:email', 'nullable', 'regex:/^[6-9]\d{9}$/'],
                'email' => ['required_without:phone', 'nullable', 'email:rfc', 'max:190', new NotDisposableEmail()],
            ];
        }

        // Default 'email': but if request explicitly provides phone, allow it smoothly
        if ($this->filled('phone') && ! $this->filled('email')) {
            return ['phone' => ['required', 'regex:/^[6-9]\d{9}$/']];
        }

        return ['email' => ['required', 'email:rfc', 'max:190', new NotDisposableEmail()]];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Enter your 10-digit mobile number.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.',
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter a valid email address.',
        ];
    }
}
