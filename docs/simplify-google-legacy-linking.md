# Simplify Google-first legacy account linking

Google-first onboarding now accepts any verified Google email address, including personal Gmail. A first-time user submits a profile with an active department and can go directly to the dashboard with the standard employee role. The registration path no longer checks a work email, staff roster, corporate domain, administrator approval, or legacy credentials. The registered-work-email error and obsolete configuration keys were removed. A verified Google account establishes control of its email address. This workflow does not establish PALECO employment or ownership of a previous DocRoute identity.

## Historical access and account recovery

Selecting **Yes, this is my account** records a self-confirmed association against the current user ID, which holds the verified Google email and subject. The audit records the actor, historical identity and status change. The existing reservation constraints prevent a second user from claiming the same historical identity. Existing group, privileged, ineligible and already-reserved identities remain excluded. A conflict leaves the new employee account usable without the requested historical association.

Only an independently authorized association in the existing `linked` state supplies historical access. Self-confirmation uses `confirmed`. The user can see the match and its access limitation in Connected Accounts, then unlink with the exact word `UNLINK`. Unlinking a self-confirmed match records `unconfirmed`, and relinking restores only `confirmed`. Existing independently authorized links keep their original unlink and relink behavior. Suspended accounts remain blocked, and existing document ownership, routing and review rules still apply.

A user with a saved pending request can return with the same verified Google account and resume using the saved profile. Successful resume completes that request and reuses any authorized existing account. A previously roster-blocked user whose profile is still in session can continue from the match screen. Existing rejected requests remain rejected, and existing Google email and subject uniqueness checks continue to prevent duplicate accounts.

## Verification and deployment

- All **151 automated tests passed** with **1,203 assertions**. Tests covered synthetic personal Gmail onboarding, saved-request resume, competing historical claims, duplicate Google registration, historical access denial after self-confirmation and relinking, existing authorized access, account suspension, and administrator sign-in.
- The Vite production build and Git whitespace checks passed. Local Laravel configuration was refreshed to remove obsolete roster settings.
- Local checks confirmed 95 users, one existing pending request, zero associations, and one active Google-linked administrator. The archive retained 94 identities, 10,400 documents and 52,479 logs. No real employee was signed in or activated during testing.
- No schema changes or legacy import were needed. The original legacy database was queried only for counts. OAuth verification used synthetic fixtures. A live Google exchange was outside this run.

## Files

- `app/Services/LegacyRecordLinks.php`
- `app/Http/Controllers/Auth/GoogleOnboardingController.php`
- `resources/views/auth/google-onboarding/matches.blade.php`
- `resources/views/profile/connected-accounts.blade.php`
- `.env.example` and removal of `config/onboarding.php`
- `tests/Feature/Auth/GoogleOnboardingTest.php`
