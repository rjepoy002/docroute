# Legacy historical access simplification

December 3, 2026

**Implementation status: PARTIAL.** An active association automatically carries forward existing trusted ownership for the same employee and historical identity. The isolated group regression displays all 292 traceable documents. Clyde Drilon's live group association still has no verified ownership or delegation evidence, so it displays zero.

## Access rules

- Historical archive IDs and mapped operational aliases now use the same active association rule. It checks both reservations, the employee ID and the unlink timestamp. A confirmed association can reuse a previously authorized association when the immediately preceding association for that historical identity ended by unlinking and belonged to the same employee. An intervening claim or revocation prevents reuse.
- Group classification no longer prevents an employee from reusing their own prior authorization. The archive participation query and existing shared-record boundary apply to both individual and group identities. Current associations and audit history were left intact.
- Existing direct verified identity mappings and enabled legacy credential evidence continue to work. A new name match alone cannot copy another employee's authorization. Google verification establishes the current login, while the editable profile fields used for historical discovery do not establish ownership.
- Connected Accounts reflects the effective association access. No extra approval, sign-in or profile step is required when trusted evidence already exists. Unlinking releases access derived from the association, and switching evaluates the replacement identity on the next request.
- Historical Records, All Documents, search, details, timelines and dashboard counts continue to share the historical read rules. Unresolved transaction matches stay excluded. Current assignments and routing actions remain governed by the operational workflow.

## Clyde Drilon verification

The read-only v2 query found association **2** with status **confirmed**, reserved to employee **96** and archive identity **89**. The historical operational mapping is user **87** with state **group**. This is the only association for identity 89. Historical participation was projected from archived authorship and reliably matched or explicitly resolved transactions, then compared separately with policy authorization and the list paginator.

| Measure | Live before | Live after |
|---|---:|---:|
| Distinct traceable documents | 292 | 292 |
| Originally open | 270 | 270 |
| Originally closed | 22 | 22 |
| Migration-review documents | 275 | 275 |
| Reliably matched transaction logs | 541 | 541 |
| Unresolved ambiguous logs | 1 | 1 |
| Authorized traceable documents | 0 | 0 |
| Displayed historical documents | 0 | 0 |
| Current actionable documents | 0 | 0 |

The isolated equivalent used a group-classified identity and a confirmed association with a prior trusted binding to the same employee. The prior status-only rule would have displayed zero. The updated list and dashboard both returned **292**, with **270 originally open** and **22 originally closed**. The review detail showed matched historical transactions in read-only mode. It omitted the unresolved transaction, and the pending list remained empty. Unlinking revoked subsequent detail access. An unrelated same-name user with a confirmed reservation received zero historical access.

## Files modified

- `app/Services/LegacyRecordLinks.php`
- `resources/views/profile/connected-accounts.blade.php`
- `tests/Feature/Auth/GoogleOnboardingTest.php`
- `docs/legacy-historical-access-simplification.md` (created)

## Verification and limitations

- `php artisan test --compact` passed with **155 tests and 1,328 assertions** on isolated in-memory SQLite. The suite covers access, unlinking, switching, administrator reset, competing claims, and operational routing.
- The final visibility query ran successfully against the v2 MariaDB database in a read-only transaction. Pint and `git diff --check` passed.
- Clyde's live association lacks a trusted link to the group history. The current dataset therefore cannot establish which records he may see. The one unresolved log still lacks a reliable document match.
- No database records, historical ownership or native routes were changed. No reimport, schema migration, commit or push was performed.
