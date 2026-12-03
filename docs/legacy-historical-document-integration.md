# Legacy historical document integration

December 3, 2026

**Implementation status: PARTIAL.** The historical read path is implemented and the isolated suite passes. Clyde Drilon's production-data example still displays zero records because his self-confirmed association lacks independent authorization for the historical group account.

## Existing implementation

The working tree already contained the archive and its operational crosswalk, association and conflict workflows, profile unlinking, an administrator migration-review workspace, and a combined native and legacy timeline. `LegacyRecordsController` handled unlinking. The shared document-list controller, policy and dashboard already supported access through current authorship, native routes and certain linked historical identities.

The prior employee visibility scope ignored archive sender and receiver participation and excluded migration-review documents. There was no Historical Records navigation or historical dashboard count. The earlier findings are documented in the [visibility inspection](legacy-historical-document-visibility-inspection.md).

## Corrective changes

- Historical Records lists migrated documents that the signed-in user can view. All Documents, detail authorization, search and Recent Documents use the same underlying visibility rules. Administrator organization-wide monitoring continues.
- Historical access uses active independently authorized associations and direct legacy mappings backed by a verified identity or an enabled, previously verified legacy credential. A self-confirmed association supplies no historical access. Every fresh request evaluates the current association and mapping, so unlinking removes the association-derived grant and switching evaluates the replacement independently.
- The read query recognizes historical authorship, preserved native participation through an authorized historical identity, and archived sender and receiver participation backed by a matched document or an explicit log resolution. It counts each document once. An unresolved tracking-number collision supplies neither access nor a timeline entry.
- Authorized migration-review details show historical status and tracking in read-only mode. The action policy and assigned folders exclude review rows, and viewing one leaves the seen timestamp and event history untouched. Operational routing continues to depend on the native current assignment.
- The dashboard reports visible migrated records by total and original open or closed status. The existing operational counters retain their original definitions. No employee-facing approval step was added.

## Files changed

| Area | Files |
|---|---|
| Historical evidence and authorization | `app/Services/LegacyRecordLinks.php`, `app/Models/Document.php`, `app/Services/LegacyMigrationReview.php`, `app/Policies/DocumentPolicy.php`, `app/Services/DocumentWorkflow.php` |
| Document browse and navigation | `app/Http/Controllers/DocumentController.php`, `routes/web.php`, `resources/views/layouts/docroute.blade.php`, `resources/views/documents/index.blade.php`, `resources/views/documents/show.blade.php` |
| Dashboard | `app/Support/DocumentOverview.php`, `app/Http/Controllers/DashboardController.php`, `app/Http/Controllers/Admin/DashboardController.php`, `resources/views/dashboard/document-overview.blade.php` |
| Regression coverage | `tests/Feature/Auth/GoogleOnboardingTest.php`, `tests/Feature/LegacyOperationalTest.php` |
| Created | `docs/legacy-historical-document-integration.md` |

No schema changes, reimport, historical data writes, or employee association changes were needed. The Historical Records HTTP route reuses the document list and creates no routing assignments. The original legacy database was left untouched. Live verification used the existing v2 connection inside a read-only transaction.

## Clyde Drilon regression

The active reservation is association **2**, for current user **96** and legacy identity **89**. Identity **89** maps to historical operational user **87**, is marked `group`, and has the archive group flag. The association is `confirmed`. User 96 has no independently authorized archive identity.

| Measure | Before, inspection | After, read-only verification |
|---|---:|---:|
| Traceable distinct historical documents | 292 | 292 |
| Authored historical documents | 4 | 4 |
| Originally open | 270 | 270 |
| Originally closed | 22 | 22 |
| Operational migration-review records | 275 | 275 |
| Operational closed historical records | 17 | 17 |
| Sender log rows | 61 | 61 |
| Receiver log rows | 481 | 481 |
| Reliably matched logs | 541 | 541 |
| Unresolved ambiguous logs | 1 | 1 |
| Authorized traceable records | 0 | 0 |
| Historical records returned by the display query | 0 | 0 |
| Current actionable documents | 0 | 0 |

The display count is the unfiltered paginator total. The new dashboard returned zero total, zero originally open and zero originally closed for user 96. The live account was checked through read queries. Browser behavior was exercised through HTTP feature tests with isolated accounts.

The isolated sender/receiver fixture had three traceable documents and one unresolved candidate. Under the old predicates those three archive-participation-only records had zero authorized and displayed rows. With independent association evidence, three were authorized and displayed, including two originally open and one originally closed. The list, details and historical counters returned to zero after unlinking. The unresolved candidate stayed outside employee access. A separate switching fixture confirmed that the old authorized record disappeared and that a new self-confirmed group match supplied no visibility.

## Verification

- `php artisan test --compact` passed on the test harness's isolated in-memory SQLite database with **154 tests and 1,309 assertions**.
- Coverage included independently authorized authorship, matched sender and receiver evidence, reviewed log resolution, verified direct mappings, legacy credential evidence, group self-confirmation, list and detail agreement, historical counters, routing denial, unlinking, relinking, account switching, and administrator review access.
- `npm.cmd run build` passed. Laravel registered `GET /documents/historical` and `git diff --check` passed.

## Remaining blockers

Clyde needs independent evidence tying him to identity 89 or granting him access to specific historical group records. A group username, matching employee profile and exclusive self-confirmed reservation cannot establish that delegation. The application currently has no verified delegation for this case. The ambiguous transaction also lacks an approved document resolution and remains excluded. No production association was changed to simulate either condition.

## Manual browser verification

1. In an isolated environment, sign in as an active employee with an independently authorized historical association. Check the dashboard’s Historical Records total and original-status counts, then open Historical Records and confirm the unfiltered list total agrees.
2. Find a migration-review record through Historical Records and All Documents. Open it and verify the archived timeline, read-only message, and absence of routing actions. Check Incoming and Pending for current assignments separately.
3. On isolated accounts, use Connected Accounts to unlink with uppercase `UNLINK`. Reload the historical list and try a detail URL previously visible through the association. Verify that independent current access survives. Relink the same authorized record and verify that its visibility returns. To check switching, unlink the old record, confirm a different match and reload. Only records authorized under the replacement should become visible.
4. Sign in as an administrator and check that Migration Review and Legacy Documents remain accessible. For Clyde's live account, check the empty Historical Records list and zero counters without altering the association.
