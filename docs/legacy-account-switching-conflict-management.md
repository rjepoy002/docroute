# Legacy account switching and conflict management

December 3, 2026

**Status: PARTIAL.** The application changes and local MariaDB migration are deployed. The automated suite, concurrent-claim rehearsal, local HTML checks and read-only discovery of the real Clyde Drilon record passed. An interactive browser walkthrough and a live Google exchange remain unverified.

## Discovery and switching

Clyde Drilon's legacy identity 89 was previously filtered out by `isgroup = 0` and the requirement that its mapping state be `unverified`. Discovery now compares normalized first and last names before checking availability. Middle initial, designation and department rank candidates. Classification and reservations determine the displayed state separately. The real service returned **Clyde Gabo Drilon, available for linking**, without altering the identity, association or account.

Matches distinguish available, currently linked, occupied, restricted and no-match results. Occupied records reveal no current holder information to the requester. New claims use session-bound opaque candidates, and confirmation rechecks the persisted mapping and reservation under lock. Successful linking synchronizes historical first name, last name and middle initial, while retaining the currently submitted designation and active department. Searching leaves the profile intact.

Employee unlinking requires exact uppercase `UNLINK`, ends the active association and releases both reservations. It keeps the existing Google account, profile and documents. Switching then uses the same account and user ID. Each relink creates a new association generation, keeping the earlier row and audit history. Self-confirmed links, including group links, grant no historical document permissions. A still-valid independently authorized association for the same user may regain its prior access when it is the latest released generation and the identity is individual. Existing document ownership, direct permissions and review rules continue to apply.

## Conflicts and administrator reset

An explicit attempt to claim an occupied identity creates a conflict against that active generation. Repeats update the attempt count and timestamp, append an audit event and avoid duplicate administrator notifications. The database notification is saved in the conflict transaction and is visible after commit. The existing header bell opens the notification panel, which shows unread count and supports marking individual messages read. Notifications use no email or other external transport.

From **Users ? Legacy Account Conflicts**, administrators can search, filter, review details and history, dismiss a conflict, or unlink and reset the associated employee. Dismissal records its reason and preserves the association. Reset requires the current administrator password, a reason, and exact `UNLINK`. It checks the disputed association generation and original holder, releases it, clears the affected employee profile, and records both the reset and the released reservation. It preserves the Google subject, verified email, user ID, role, and all document records. It notifies both employees. A claimant can retry after release. They receive no automatic transfer.

Employee unlink and administrator reset resolve outstanding conflicts for the released generation and record the actual method. The account reset version blocks candidate tokens from before the reset, including after profile completion. Pending saved selections are invalidated. Existing sessions reload the account on the next protected request. Incomplete reset accounts are redirected to profile completion, and JSON requests receive a 403 with the completion URL. Active pending or received legacy routing dependencies block removal of an independently authorized link. The application preserves the assignment and reports that Migration Review is required.

## Database safety and verification

The additive migration `2026_12_03_100000_create_legacy_link_conflicts` added `users.association_reset_version`, `legacy_link_conflicts`, and Laravel-compatible `notifications`. It checks existing active reservation consistency before changing the schema. The existing unique nullable user and historical-identity reservation indexes enforce one active association in each direction. The conflict table has a unique association-generation/requester pair. One old inactive association's reservations were released and audited, while its association and profile were preserved.

The destination dump was restored into isolated MariaDB on port 33323 before deployment. Backup: `%LOCALAPPDATA%\DocRouteRecovery\legacy-20261202-095354\operational\switching-20261203-094731\docroute_v2.sql`. SHA-256: `64375f81ef8348b5becd2f12d806eb6e23f738e01d577f49c6bca3856b28cc12`. Use an empty isolated instance to rehearse recovery from this dump before any live recovery decision. The rehearsal service was shut down after verification.

Checksums and original values matched the restored baseline for the archive, mappings, accounts, native workflow data and original legacy source. The live counts were 96 users, 94 archived identities, 10,400 operational and archived documents, 52,479 archived logs, zero current route rows, zero number reservations, one association history row, and zero conflicts or notifications. Synthetic fixtures remained in isolated databases. The original database received only read queries.

## Tests

- `php artisan test --compact` passed **153 tests with 1,256 assertions** under the guarded in-memory SQLite configuration. It includes the synthetic Cabanting-to-Drilon switch, conflict deduplication, administrator reset, stale action rejection, self-service release, dismissal, mark-read, private historical access, existing sign-in, and application regressions.
- Separate concurrent PHP processes against restored MariaDB produced one confirmed association, one unresolved conflict, and an administrator notification.
- `npm.cmd run build`, targeted Pint, and `git diff --check` passed. Local HTTP rendering checks passed for Users filters, conflicts and the notification panel.
- A real browser and external Google exchange were outside this verification. No real employee was switched or reset.

## Files

- Added `database/migrations/2026_12_03_100000_create_legacy_link_conflicts.php`, `app/Services/LegacyLinkConflicts.php`, `app/Http/Controllers/Admin/LegacyLinkConflictController.php`, and `app/Http/Controllers/LegacyNotificationController.php`.
- Added `resources/views/admin/users/legacy-conflicts/{index,show}.blade.php`, `resources/views/profile/legacy-notifications.blade.php`, and `resources/views/layouts/legacy-notification-bell.blade.php`.
- Updated `app/Services/LegacyRecordLinks.php`, `app/Http/Controllers/Auth/GoogleOnboardingController.php`, `app/Http/Controllers/Admin/{GoogleOnboardingReviewController,UserController}.php`, `app/Http/Controllers/ProfileCompletionController.php`, `app/Http/Middleware/{EnsureAccountIsActive,EnsureProfileIsComplete}.php`, and `routes/web.php`.
- Updated `resources/views/auth/google-onboarding/matches.blade.php`, `resources/views/profile/complete.blade.php`, `resources/views/layouts/docroute.blade.php`, and `resources/views/admin/users/{form,index,google-onboarding}.blade.php`.
- Updated `tests/Feature/Auth/GoogleOnboardingTest.php` and added this report.

## Manual browser walkthrough

On an isolated instance, sign into a synthetic Google-linked employee and start from Profile Settings. Unlink by typing exact `UNLINK`, search for a synthetic group identity, confirm it, and inspect Connected Accounts and the protected document URL. From a second synthetic account, report a conflict against the same identity. As an administrator, open the bell and review the conflict, test dismissal and then reset a fresh disputed generation. In the affected employee's existing tab, refresh a protected URL and verify the profile completion notice. In the requester's tab, check the availability notification and retry manually.
