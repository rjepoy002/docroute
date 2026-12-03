<x-guest-layout>
    <div class="auth-notice">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v2"/></svg>
        <div><strong>Official PALECO Email Recommended</strong><p>For security and account verification, use your official PALECO email when available. Approved legacy usernames work until you verify an email.</p></div>
    </div>
    <header class="auth-heading"><span class="auth-kicker">EMPLOYEE ACCESS</span><h2>Welcome Back</h2><p>Sign in to your PALECO account.</p></header>
    <x-auth-session-status class="auth-feedback" :status="session('status')" />
    @if(config('services.google.client_id'))

        <a class="auth-google" href="{{ route('auth.google.redirect') }}">
            <x-google-icon />
            Continue with Google
        </a>
        <div class="auth-divider"><span>or sign in with a password</span></div>
    @endif
    <form method="POST" action="{{ route('login') }}" class="auth-form" data-auth-form>
        @csrf
        <div class="auth-field">
            <label for="email">Email address or username</label>
            <input id="email" type="text" name="identifier" value="{{ old('identifier', old('email')) }}" placeholder="Enter your email address or username" required autofocus autocomplete="username" aria-describedby="email-error" @if($errors->hasAny(['identifier', 'email'])) aria-invalid="true" @endif>
            <x-input-error id="email-error" :messages="array_merge($errors->get('identifier'), $errors->get('email'))" />
        </div>
        <div class="auth-field">
            <label for="password">Password</label>
            <x-auth-password id="password" autocomplete="current-password" :invalid="$errors->has('password')" />
            <x-input-error id="password-error" :messages="$errors->get('password')" />
        </div>
        <div class="auth-options">
            <label class="auth-check" for="remember"><input id="remember" type="checkbox" name="remember" @checked(old('remember'))>Remember Me</label>
            <a href="{{ route('password.request') }}">Forgot Password?</a>
        </div>
        <button class="auth-submit" type="submit" data-loading-label="Signing in…">Sign In <span aria-hidden="true">&rarr;</span></button>
    </form>
    <p class="auth-help">Access is reserved for authorized PALECO employees.</p>
</x-guest-layout>
