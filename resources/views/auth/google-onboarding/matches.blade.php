<x-guest-layout>
    @php($back = route(auth()->check() ? 'profile.legacy-match' : 'onboarding.profile'))
    @php($confirm = route(auth()->check() ? 'profile.legacy-match.confirm' : 'onboarding.confirm'))
    <x-input-error :messages="$errors->all()" />
    @if($candidates->isNotEmpty())
        <header class="auth-heading">
            <h2>{{ $candidates->count() === 1 ? 'Existing account found' : 'Possible existing accounts found' }}</h2>
            <p>{{ $candidates->count() === 1 ? 'We found an existing DocRoute account matching your employee details.' : 'Select the account that matches your details.' }}</p>
        </header>
        <div class="space-y-3">
            @foreach($candidates as $candidate)
                @php($employee = $candidate['employee'])
                <article class="rounded-xl border border-slate-200 p-4">
                    <h3 class="break-words text-lg font-semibold">{{ trim(implode(' ', array_filter([$employee->fname, $employee->mname, $employee->lname]))) }}</h3>
                    @if($employee->availability === 'restricted')
                        <p class="mt-2 text-sm text-slate-600">This historical identity is unavailable for linking.</p>
                    @else
                    <dl class="mt-2 grid gap-2 text-sm">
                        <div><dt class="font-medium">Designation</dt><dd>{{ $employee->designation }}</dd></div>
                        <div><dt class="font-medium">Department</dt><dd>{{ $departmentNames[$employee->department] ?? $employee->department }}</dd></div>
                        <div><dt class="font-medium">Google email to be linked</dt><dd class="break-all">{{ $identity['email'] }}</dd></div>
                    </dl>
                    @if($employee->availability === 'current')
                        <p class="mt-2 text-sm font-medium">Currently linked</p>
                        <a class="auth-link" href="{{ route('dashboard', ['profile' => 'settings']) }}">Back to Profile Settings</a>
                    @else
                    @if($employee->availability === 'occupied')
                        <p class="mt-2 font-semibold">Previous Account Already Linked</p>
                        <p class="text-sm">This previous DocRoute account is already associated with another user. Only one user can be associated with a previous DocRoute account at a time.</p>
                    @else
                        <p class="mt-2 text-sm font-medium">Available for linking</p>
                    @endif
                    <form method="POST" action="{{ $confirm }}" class="mt-3" data-auth-form>
                        @csrf
                        <input type="hidden" name="candidate" value="{{ $candidate['token'] }}">
                        <button class="auth-submit" type="submit" data-loading-label="Submitting...">{{ $employee->availability === 'occupied' ? 'Report Linking Conflict' : 'Yes, this is my account' }}</button>
                    </form>
                    @endif
                    @endif
                </article>
            @endforeach
        </div>
        <div class="auth-notice mt-4"><div><strong>Retain your previous documents</strong>
            <p>Confirming the match saves it to your DocRoute account. Access to historical documents and routing records is authorized separately.</p>
            <p>Your Google email address will be used for easier and more convenient access to DocRoute v2.</p>
        </div></div>
        <a class="auth-google mt-4" href="{{ $back }}">This is not my account</a>
        <a class="auth-link mt-3 block" href="{{ $back }}">Back to profile details</a>
    @else
        <header class="auth-heading">
            <h2>{{ $ambiguous ? 'Multiple previous accounts match' : 'No previous DocRoute account found' }}</h2>
            <p>{{ $ambiguous ? 'Several records match those details. You can review your profile or continue without linking previous records.' : 'We could not find a previous DocRoute account matching your employee details. You may continue with a new account registration or review your profile information.' }}</p>
        </header>
        <a class="auth-link block" href="{{ $back }}">Review Profile Details</a>
        @auth<a class="auth-link mt-2 block" href="{{ route('dashboard', ['profile' => 'settings']) }}">Back to Profile Settings</a>@endauth
    @endif
    @guest
        <form method="POST" action="{{ $confirm }}" class="mt-4" data-auth-form>
            @csrf
            <button class="{{ $candidates->isEmpty() ? 'auth-submit' : 'auth-google' }}" type="submit" data-loading-label="Submitting...">Continue as New User</button>
        </form>
    @endguest
</x-guest-layout>
