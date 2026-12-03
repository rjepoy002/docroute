# Remove administrator approval from Google-first onboarding

The Google-first flow can now activate roster-eligible ordinary employees directly. Automatic legacy linking requires a separate trusted mapping. The local deployment has no trusted roster entries, so real first-time activation remains unavailable until PALECO supplies its authoritative roster. Existing sign-in paths remain available.

## Root cause

The confirmation service wrote a pending onboarding request and returned a pending result. The profile controller interpreted that record as a reason to render the Awaiting authorization page. The only completion path created a user or linked records after a manual decision from the administrator review page.

## Changes

The verified Google session now completes onboarding through a transaction that checks employee eligibility, department and unique account identity. Success creates the employee account, authenticates the user in a regenerated session and redirects to the dashboard. An eligible employee with no matching historical account can continue as a new user. New onboarding does not create a pending approval row.

When the employee confirms a candidate, the historical identity must be eligible, unreserved or reserved by that employee, and explicitly associated with the verified email in the trusted roster. A roster-bound Google subject, if configured, must also match. Missing or conflicting historical evidence leaves the employee account active without historical access. Profile Settings explains that outcome. A still-authorized existing association can be relinked without a new decision. Previously revoked authorization is not automatically reactivated.

The normal approval endpoint, pending page, approval notices and approve/reject forms were removed. Administrators retain account management, prior request and association history, and the audited correction control. Exact typed UNLINK, direct self-service unlink, active-route protection, ownership and document authorization continue to use the existing mechanisms.

## Pending request recovery

A fresh verified Google session for the same subject and email can resume a saved pending request. The form can use the saved profile and candidate directly or let the employee correct profile details. The same automated eligibility and historical ownership checks apply. A successful resume updates the original row to completed and records an audit entry. The flow checks existing user bindings and will not reactivate a rejected request, silently create a duplicate, or grant history based on the saved candidate alone.

There was one pending request before the change and one afterward. No production user or historical association was created. Local record checks showed 95 users, one active Google-linked administrator, 94 historical users, 10,400 archived documents, 52,479 archived logs and zero reversible associations. Original legacy table counts also matched. No database schema changes or legacy imports were needed.

## Trusted configuration

Set `ONBOARDING_EMPLOYEE_ROSTER` from an authoritative PALECO employee directory. The JSON object uses exact lowercase verified email addresses as keys. Each eligible entry must have `eligible: true` and an active `department` code. Optional `google_subject` pins a known verified subject. Optional integer `legacy_user_id` is an independently verified historical identity binding. `ONBOARDING_ROSTER_STEWARD_ID` identifies the active administrator responsible for roster provenance when a new historical link is created. It does not require a per-employee click. A domain, self-declared employee details, and Google's email verification alone do not establish employment or historical ownership.

The local trusted roster is empty. Application configuration was refreshed. Live first-time activation and automatic linking require trusted entries and were exercised only in synthetic tests. No live Google exchange was performed for this change.

## Verification

The guarded in-memory SQLite suite passed **150 tests, 1,182 assertions**. Coverage includes immediate new registration, trusted historical linking, pending recovery without unverified historical access, rejected request protection, existing authentication, document access, typed unlink and relinking. The Vite production build and Git whitespace checks passed.

## Files

- `.env.example` and `config/onboarding.php`
- `app/Services/LegacyRecordLinks.php`
- `app/Http/Controllers/Auth/GoogleOnboardingController.php`
- `app/Http/Controllers/Admin/GoogleOnboardingReviewController.php`
- `routes/web.php`
- `resources/views/auth/google-onboarding/profile.blade.php` and `matches.blade.php`
- `resources/views/auth/google-onboarding/pending.blade.php` removed
- `resources/views/admin/users/google-onboarding.blade.php`
- `resources/views/profile/connected-accounts.blade.php`
- `tests/Feature/Auth/GoogleOnboardingTest.php`
- `docs/remove-onboarding-approval.md`
