# Final historical account access

December 3, 2026

**Implementation status: PASS.** Clyde Drilon's existing confirmed group association now returns all 292 traceable historical documents in the live v2 database. All 292 pass document detail authorization.

## Restrictions removed

Historical read access now follows an active association with either `confirmed` or `linked` status. The resolver checks the current user ID, the matching current-user and historical-identity reservations, and the absence of an unlink timestamp. Prior ownership evidence, a previous authorization, and group delegation are no longer prerequisites for association-derived reads.

Existing active associations take effect on the next request. Connected Accounts displays both statuses as linked. The existing historical participation query serves Historical Records, All Documents, search, details, timelines and dashboard counts. Independent document permissions and operational route authorization continue through their existing checks.

The existing conflict flow blocks occupied identities, notifies the administrator and leaves the current reservation in place. Both reservation uniqueness constraints continue to protect against competing writes. Unlinking removes association-derived visibility, and switching applies the newly reserved identity. Administrator reset continues to revoke the reservation and require profile completion.

## Live verification

The authenticated-user scope was evaluated with operational user **96** in a read-only v2 database transaction. Association **2** remained `confirmed`, reserved to user **96** and historical identity **89**, with a null unlink timestamp. Identity **89** remained classified as `group` and mapped to historical operational user **87**.

| Measure | Before | After |
|---|---:|---:|
| Traceable historical documents | 292 | 292 |
| Historical documents in unfiltered list paginator | 0 | 292 |
| Historical documents authorized for detail | 0 | 292 |
| Originally open documents displayed | 0 | 270 |
| Originally closed documents displayed | 0 | 22 |
| Migration-review documents visible read-only | 0 | 275 |
| Reliably matched participation logs | 541 | 541 |
| Unresolved ambiguous logs | 1 | 1 |
| Current actionable documents | 0 | 0 |

The dashboard counters matched the live paginator and original-status totals. Detail policy checks succeeded for every returned document. The unresolved log remains excluded because its document relationship is unknown. The live checks used application queries and policy calls. Browser-facing behavior was exercised in isolated HTTP feature tests.

## Files modified

- `app/Services/LegacyRecordLinks.php` consolidates active-association resolution and retains existing unlink status handling.
- `resources/views/profile/connected-accounts.blade.php` shows linked state for both active statuses.
- `tests/Feature/Auth/GoogleOnboardingTest.php` covers first-time confirmed individual and group access, deduplication, timelines, counters, unlinking, switching, administrator reset, and competing reservation writes.
- `docs/legacy-historical-access-final.md` records the implementation and verification.

## Automated verification

The complete isolated suite passed with **155 tests and 1,332 assertions** using `php artisan test --compact`. The 292-document group fixture first failed under the old rule and then passed without a prior association. Competing-write coverage exercises both database uniqueness constraints directly. It does not simulate simultaneous requests against the live database. Targeted Pint and `git diff --check` passed.

No association or historical record was modified during live verification. No database migration, import, historical ownership change, native routing assignment, commit or push was performed.
