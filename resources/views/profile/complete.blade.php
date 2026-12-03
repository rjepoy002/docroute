<x-guest-layout>
    <dialog open data-profile-dialog aria-labelledby="completion-title" aria-describedby="completion-description" class="profile-dialog">
        <header class="auth-heading">
            <span class="auth-kicker">ONE LAST STEP</span>
            <h2 id="completion-title">Complete Your Profile</h2>
            <p id="completion-description">Add your employee details to get started with DocRoute.</p>
        </header>
        @if($user->association_reset_version)
            <div class="auth-notice" role="status"><div><strong>Account Association Reset</strong>
                <p>Your previous DocRoute account association has been removed by the system administrator due to an account linking conflict.</p>
                <p>Your Google account remains active. Please complete your employee profile again.</p>
                <a class="auth-link" href="{{ route('notifications.index') }}">View notifications</a>
            </div></div>
        @endif
        @include('profile.fields', ['completion' => true])
        <form method="post" action="{{ route('logout') }}">@csrf<button class="auth-text-button" type="submit">Sign out</button></form>
    </dialog>
</x-guest-layout>
