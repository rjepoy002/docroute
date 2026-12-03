<x-guest-layout>
    <header class="auth-heading"><h2>Complete your profile</h2><p>Provide your employee details to help us locate your existing DocRoute account.</p></header>
    @if($pending === 'rejected')<p class="auth-notice" role="status">Your previous request was declined. Contact the PALECO account team if your employee record needs correction.</p>@endif
    @if($canResume)
        <form method="POST" action="{{ route(auth()->check() ? 'profile.legacy-match.resume' : 'onboarding.resume') }}" class="mb-4">
            @csrf
            <p class="mb-2 text-sm">You can resume with the employee details you already submitted.</p>
            <button class="auth-submit" type="submit">Resume Onboarding</button>
        </form>
    @endif
    <form method="POST" action="{{ route(auth()->check() ? 'profile.legacy-match.find' : 'onboarding.find') }}" class="auth-form" data-auth-form>
        @csrf
        <div class="auth-field"><label for="google-email">Verified Google email</label><input id="google-email" type="email" value="{{ $identity['email'] }}" readonly></div>
        @foreach(['last_name' => 'Last name', 'first_name' => 'First name', 'middle_initial' => 'Middle initial (optional)', 'designation' => 'Designation'] as $field => $label)
            <div class="auth-field">
                <label for="{{ $field }}">{{ $label }}</label>
                <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $profile[$field] ?? '') }}" maxlength="{{ $field === 'middle_initial' ? 2 : ($field === 'designation' ? 120 : 100) }}" @required($field !== 'middle_initial')>
                <x-input-error :messages="$errors->get($field)" />
            </div>
        @endforeach
        <div class="auth-field"><label for="department_id">Department</label>
            <select id="department_id" class="rounded-lg border-slate-300" name="department_id" required>
                <option value="">Select your department</option>
                @foreach($departments as $department)<option value="{{ $department->id }}" @selected(old('department_id', $profile['department_id'] ?? '') == $department->id)>{{ $department->display_name }}</option>@endforeach
            </select>
            <x-input-error :messages="$errors->get('department_id')" />
        </div>
        <x-input-error :messages="$errors->all()" />
        <button class="auth-submit" type="submit" data-loading-label="Searching...">Find My Existing Account</button>
        @auth<a class="auth-link" href="{{ route('dashboard', ['profile' => 'settings']) }}">Back to Profile Settings</a>@endauth
    </form>
</x-guest-layout>
