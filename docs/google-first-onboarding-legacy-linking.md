# DocRoute v2 Google-first onboarding and reversible legacy linking

**PARTIAL.** Google-first restricted onboarding, administrator authorization, reversible historical access, direct unlinking and authorized relinking are deployed in the configured local `docroute_v2` database. All 148 automated tests passed. The visual browser walkthrough and a real Google account exchange remain unverified. No real employee claim or association was created during testing.

## Architecture and authentication

The workspace was on branch `docroute-v2` with existing uncommitted migration and authentication work. The installed versions were Laravel 12.70.1, PHP 8.2.12 and MariaDB 10.4.32. The operational import had assigned historical records to mapped historical user IDs through `documents.created_by` and, for verified routes, the sender and recipient user foreign keys. The archive and audit history remain separate. Earlier direct identity mappings remain in place and retain their existing access.

New reversible associations connect a current account to an existing historical identity. The association grants read access to eligible legacy-owned documents and actual historical route participation through the main Documents queries and policy. It grants no native documents owned by the historical placeholder, no event-only authorization, and no removal of review restrictions. A fresh association query runs within the document access predicate. Native ownership and direct route permissions still apply independently. Historical completions, outgoing records and eligible recent activity are included through these relationships. Actionable inbox and pending counts still use actual operational assignments, and routing actions still require direct current-route authority.

Google remains the existing Socialite authorization-code flow with server-side state validation and replay protection. A server-side expiry limits new attempts. The provider exchanges the code using the configured OAuth client and obtains the verified subject and email from Google's authenticated HTTPS UserInfo endpoint. The application consumes no client-supplied ID token. Existing active accounts with the stable subject continue signing in, and a previously verified exact local email retains the existing Google binding path. An unverified existing account needs the established signed-in password confirmation flow where permitted. The existing administrator and username transition remain available. The ordinary Users form cannot edit a Google-bound email and leave its subject stranded.

An unmatched verified subject receives a regenerated, 20-minute restricted guest session. Dashboard, Documents and other authenticated routes still require a current authorized user. No employee row is created during the OAuth callback or under name matching. A first-time authorized applicant receives a new employee-only v2 account with their approved profile and a verified email. A relinking applicant retains the same current account and profile.

## Matching, review and reversible access

- The profile form displays the verified Google address read-only, prefills available names, and loads active departments from master data. Name matching normalizes case, whitespace and common punctuation, with the middle initial considered when available. Department and designation help rank candidates. A transfer or designation change does not disqualify a match.
- The candidate view uses exact names, caps disclosure, and shows the requested name, designation, department and Google email. It uses opaque session candidate tokens and rate-limited searches. Group, inactive, privileged, reserved and independently mapped identities are excluded. Employee-facing views omit old usernames, passwords, hashes and private legacy identifiers.
- A selection submits a pending request unless a still-authorized reversible association already exists for that employee and identity. A no-match applicant may request new employee registration. The administrator reviews independent personnel and ownership evidence, confirms their password and approves or rejects the request. A per-submission revision checked under the request lock prevents stale forms from approving a replacement submission. The live deployment has no trusted first-time identity directory for automatic preapproval.
- Connected Accounts shows current Google verification and the linked historical name and department. The application-styled unlink dialog enables its button only for exact `UNLINK`. The server checks the untrimmed input, rejects supplied account identifiers and derives the target solely from the signed-in account. Ordinary unlinking requires no administrator decision. It soft-unlinks and audits in one transaction, keeps the employee signed in and refreshes the page. Protected document and dashboard responses use private no-store caching and the app refreshes pages restored from browser history.
- The current linked or reserved identity is unique in both directions. Self-service relinking can reactivate the same still-authorized relationship. A different identity needs a new independently reviewed authorization after the prior reservation is corrected. Revoked authorization never auto-reactivates. Corrections and approvals are recorded without deleting the historical identity, document, or older audit events.
- If the historical identity participates in a current pending or received route on a legacy document, unlinking is blocked with a Migration Review explanation. This protects the existing assignment. Neither linking nor unlinking publishes, transfers, cancels or closes such a route. Successful unlinking still preserves any document access independently granted by the normal policy.

## Schema, backup and recovery

| Table | Change |
|---|---|
| `legacy_record_associations` | Adds current and historical identity references, status, evidence and authorization actor, link/unlink times, and unique nullable reservation keys. Linked and unlinked authorizations retain the reservation. A corrected authorization releases it while preserving the row. |
| `google_onboarding_requests` | Stores a single request record per unique Google subject and email, optional current and proposed historical IDs, reviewed profile and revision, status and timestamps. |
| `legacy_operational_audits` | Reused for requests, confirmations, approvals, rejections, links, unlinking, relinks, corrected associations and database uniqueness conflicts. |

There was no existing reversible-association table to backfill. Existing users, legacy mappings, document ownership, routing, native reservation columns, and archive tables needed no transformation. The new additive migration passed on the restored isolated MariaDB instance.

**Recovery incident.** The first feature test run loaded Laravel's cached development configuration despite PHPUnit's SQLite settings. The existing RefreshDatabase trait reset local destination tables. I stopped the tests, verified the fresh backup in isolated MariaDB, and restored the missing rows into the local schema in one transaction. The recovery performed no table drops. The existing migration ledger values were restored and the new migration was recorded after them. I then forced PHPUnit to use an independent config-cache path and added a fail-closed in-memory SQLite check before test database refresh. The subsequent suite ran under the guarded test configuration.

Backup path: `%LOCALAPPDATA%\DocRouteRecovery\legacy-20261202-095354\operational\google-20261202-151824\docroute_v2.sql`. SHA-256: `ba6a8871d84a5639f2827935706508a45f2c997d6ca6d7a69b0d7e21a2091ff2`. This directory is outside the repository and web root and inherits the operator-only recovery access list. The backup restored into an isolated MariaDB service on loopback port 33322. For future recovery, verify the hash and restore into an empty isolated database first. Reconcile counts, account state and ownership before any live recovery decision. The isolated service was stopped after verification.

## Data integrity

| Record | Before | After |
|---|---:|---:|
| Current users | 95 | 95 |
| Active Google-linked administrators | 1 | 1 |
| Departments | 9 | 9 |
| Legacy identities and mappings | 94 each | 94 each |
| Archived documents | 10,400 | 10,400 |
| Archived logs | 52,479 | 52,479 |
| Operational documents | 10,400 | 10,400 |
| Operational routes | 0 | 0 |
| Operational events | 0 | 0 |
| Native document-number reservations | 0 | 0 |
| Reversible associations | 0 | 0 |
| Active reversible associations | 0 | 0 |
| Pending onboarding or link requests | 0 | 0 |

Final checksums matched the pre-test controls for users, departments, operational documents, routes, events, number reservations, identity mappings, archive data, historical resolution and audit tables. The original source tables also matched. The next native document-number reservation remains **1**. Synthetic fixtures were confined to SQLite or the restored isolated MariaDB server.

## Testing and security

| Check | Result |
|---|---|
| Laravel suite | **148 passed, 1,173 assertions, 0 failed** in the final run. Covers existing and first-time Google flows, onboarding restrictions, matching and disclosures, stale and repeated requests, approval and rejection, exact typed confirmation and forged targets, authorization after unlink and relink, independent native/direct access, active routes, audit rollback, and prior application regressions. |
| Isolated MariaDB | Additive migration, conflicting approvals, concurrent duplicate unlink/relink and simultaneous opposite operations passed. The race fixtures retained one coherent association and the original owner. |
| Configured application HTML | Google button before password sign-in, guest onboarding restrictions, Connected Accounts and administrator review rendered through the application HTTP kernel. |
| Build and style | Vite build, targeted Pint and Git whitespace checks passed. |
| Browser and OAuth limits | The browser host was unavailable. Automatic approval review blocked launching the separate browser rehearsal server. No real Google exchange was run. OAuth tests used mocked responses and Socialite state/replay tests with a mock HTTP client. |

## Files changed in this implementation

| Area | Files |
|---|---|
| Schema | `database/migrations/2026_12_02_130000_create_google_onboarding_and_legacy_associations.php` |
| Authentication and review | `app/Http/Controllers/Auth/GoogleOAuthController.php`, `app/Http/Controllers/Auth/GoogleOnboardingController.php`, `app/Http/Controllers/Admin/GoogleOnboardingReviewController.php`, `app/Http/Controllers/LegacyRecordsController.php`, `app/Services/LegacyRecordLinks.php`, `app/Services/ManageAccounts.php`, `app/Services/LegacyAuthentication.php`, `app/Services/LegacyMigrationReview.php`, `routes/web.php`, `bootstrap/app.php` |
| Access and counters | `app/Models/Document.php`, `app/Policies/DocumentPolicy.php`, `app/Http/Controllers/DocumentController.php`, `app/Http/Controllers/ProfileController.php`, `app/Support/DocumentOverview.php` |
| Interfaces | `resources/views/auth/login.blade.php`, `resources/views/auth/google-onboarding/{profile,matches,pending}.blade.php`, `resources/views/admin/users/{index,google-onboarding}.blade.php`, `resources/views/profile/{settings-modal,connected-accounts,unlink-records}.blade.php`, `resources/views/layouts/docroute.blade.php`, `resources/views/components/{google-icon,docroute-icon}.blade.php`, `resources/js/profile-settings.js` |
| Tests and report | `phpunit.xml`, `tests/TestCase.php`, `tests/Feature/Auth/{GoogleOnboardingTest,ProfileCompletionTest}.php`, `docs/google-first-onboarding-legacy-linking.md` |

First-time account authorization remains a personnel review until independently trusted email-to-employee evidence is available. For original directly mapped identities, access remains governed by their existing binding. The new unlink control applies to reversible associations. A real browser and an authorized Google test account are required for the outstanding visual and external OAuth checks.
