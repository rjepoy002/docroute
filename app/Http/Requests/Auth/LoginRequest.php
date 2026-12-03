<?php

namespace App\Http\Requests\Auth;

use App\Services\LegacyAuthentication;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $identifier = mb_strtolower(trim($this->validated('identifier')));
        $password = $this->validated('password');
        $remember = $this->boolean('remember');
        $authenticated = false;
        if (str_contains($identifier, '@') && ! str_ends_with($identifier, '.invalid')
            && Validator::make(['email' => $identifier], ['email' => ['email']])->passes()) {
            $authenticated = Auth::attempt(['email' => $identifier, 'password' => $password, 'is_active' => true], $remember);
            if ($authenticated) {
                $this->session()->forget('legacy_login_generation');
            }
        } elseif (! str_contains($identifier, '@') && mb_strlen($identifier) <= 25) {
            $result = app(LegacyAuthentication::class)->attempt($identifier, $password, $remember);
            if ($result !== null) {
                [$user, $generation] = $result;
                Auth::login($user, $remember);
                $this->session()->put('legacy_login_generation', $generation);
                $authenticated = true;
            }
        }

        if (! $authenticated) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('identifier') && $this->has('email')) {
            $this->merge(['identifier' => $this->input('email')]);
        }
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower(trim((string) $this->string('identifier'))).'|'.$this->ip());
    }
}
