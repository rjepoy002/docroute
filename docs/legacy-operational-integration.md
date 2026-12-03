# DocRoute v2 legacy operational integration

**Verdict: PARTIAL.** The integration ran against the configured local `docroute_v2` database on December 2, 2026. All 94 identities and 10,400 documents are accounted for. Of those documents, **1,426 are integrated as verified closed**, **8,974 require review**, and **0 are ready for live continuation**. The archive retains all 52,479 logs.

## Local results

| Measure | Result |
|---|---:|
| Legacy identity mappings | 94 |
| Disabled individual placeholders awaiting verification | 85 |
| Separate disabled group identities | 9 |
| Live account links or employee provisions applied | 0 |
| Legacy documents discoverable in the main module by authorized users | 10,400 |
| Verified closed legacy documents | 1,426 |
| Legacy documents held in Migration Review | 8,974 |
| Open legacy documents ready for continuation | 0 |
| Original open documents held | 8,144 |
| Original closed documents held | 830 |
| Duplicate tracking groups / aliased documents | 18 / 36 |
| Ambiguous / orphan logs preserved | 196 / 3 |
| Documents without logs preserved for review | 5 |
| Archive logs preserved | 52,479 |
| Native reservations consumed by the integration | 0 |

Before applying, the command reconciled the archive counts and matched fingerprint `1f254ee10971439b82c0bd77aa5ac084ebba07f615a2960f969065bd72ba281d`. The destination dry-run planned 10,400 new documents. Apply created the records in batches and recorded one completion audit. A repeat run added zero documents. The next native reservation remains **1**. Checksums matched for the four archive tables and the three original source tables before and after the operation. Original destination user and migration rows were compared field-for-field. Original departments, audit, native route, native event, and number tables matched the restored cutover baseline.

## Identity, documents and access

- Each historical identity has a unique mapping to an operational user. The archive retains the original identity and PALECO identifiers. The disabled placeholders use unique reserved-domain emails, randomly generated nonlegacy credentials, the employee role, structured names, and department codes. The existing active Google-linked administrator was preserved. No historical password hashes were used.
- Migration Review requires an administrator to confirm an authoritative employee evidence reference and a verified email to link an existing active account or provision its disabled placeholder. Provisioning leaves Google account establishment to the existing OAuth callback. The mapping is unique in both directions. Linking preserves the existing account and transfers mapped historical document ownership and reviewed route references. Group identities remain separate. The ordinary account and password screens cannot activate or repurpose reserved historical accounts.
- The main Documents module searches original and operational tracking numbers, title, operational and historical author names, and filters by department, state and date. For collisions, the unique operational tracking number is the original plus `-L<legacy-document-id>`. The original tracking number and permanent archive link are retained. The legacy archive pages remain the administrative reference.
- Review documents are administrator-only and excluded from actionable lists and personal assignment counts. For confirmed documents, the existing creator and route-participant policies apply. Viewing a historical event alone confers no access. A closure-only record has no current route and cannot be reopened through the document workflow.
- Admin organization totals come from operational documents and categorize them as open, closed or requiring review. Locally the organization has 10,400 documents, 0 actionable open, 1,426 closed, 8,974 requiring review, 95 user rows, 1 active user and 9 departments. Personal counters and recent activity are scoped to the signed-in user's documents or assignments.

## Routing evidence and resolution

The local legacy handlers under `C:\xampp\htdocs\docroute` supplied workflow and timezone evidence:

| Legacy code | Verified behavior |
|---|---|
| `new.php` | Creates an open document and a Pending assignment from its author to the selected recipient. |
| `view.php` | Explicit acceptance writes Received with the original assignment's sender and receiver. |
| `forward.php` | A Change Title entry can precede a new Pending assignment written by the forwarding user. Earlier and later title text is retained in the original remarks. |
| `decline.php` | Declined is recorded with reversed endpoints. The handler creates no automatic replacement Pending row. |
| `close.php` | Closed is recorded from the current recipient toward the prior sender and updates the document's status by tracking number. |

These handlers set Asia/Taipei before writing document/action timestamps. Projections use the v2 application's UTC date convention and Manila display. The raw archive DATETIME values remain byte-for-byte available. The MySQL session timezone configuration was retained to preserve native TIMESTAMP behavior.

Automatic closure requires a unique tracking association, a consistent assignment/receipt sequence, continuity between forwarded legs, and terminal closure in the expected direction. The 1,426 qualifying documents appear as closed in the operational module with the associated archived timeline. Historical department values were unavailable for the routing legs, so no native historical route rows were inferred. The timeline merges associated legacy entries and new operational events by time. Legacy entries tied by timestamp retain log-ID order. Pending, Received, Declined, Closed and Change Title retain their source labels and remarks. Legacy receipt supplies no seen event.

The review interface allows explicit association of a shared log with one matching legacy document. It records the evidence and actor, and preserves the original ambiguous archive row. An orphan remains in the restricted archive exception view. A reviewer can confirm a current route by selecting associated assignment, receipt and closure logs appropriate to the requested state and providing confirmed departments and an evidence reference. Competing or stale terminal evidence blocks promotion. A live continuation also requires active, verified employee mappings in the selected departments. Route publication is atomic and records both a migration audit and an operational confirmation event. There was no verified employee crosswalk or per-route department evidence available for local publication.

## Schema and command

- `documents` now has a unique nullable legacy document FK, original tracking number and migration state. The native reservation FK and uniqueness are retained. Its column is nullable so a legacy record can carry a permanent crosswalk without consuming a native number.
- `legacy_identity_mappings` links an archive user to one unique operational user.
- `legacy_log_resolutions` records one explicitly approved operational association per ambiguous legacy log.
- `legacy_operational_audits` records integration and administrative decisions separately from the immutable archive.
- `php artisan docroute:integrate-legacy --dry-run` verifies the immutable snapshot and reports the proposed result without changing records or reservations. `php artisan docroute:integrate-legacy` applies the verified result to the local destination. The dedicated connection holds a database advisory lock, batches the work inside one transaction, and fails closed on disconnect. If interrupted before commit, mappings and rows roll back together and can be retried. A completed import reconciles its mappings and tracking crosswalk on rerun.

## Backup and recovery

The fresh pre-apply SQL dump is in the restricted Windows recovery directory `%LOCALAPPDATA%\DocRouteRecovery\legacy-20261202-095354\operational\cutover-docroute_v2.sql`.

- Cutover SHA-256: `6f398c03353bb4dd1fba6f3034bf3e8918ec65fb896241b5bd7904c3a5b53b2c`.
- Initial rehearsal dump SHA-256: `9a5db4ab6a3fd994c56d286e7e82105d58f40504d1dba39181fd96d027007def`.
- Both dumps restored into isolated MariaDB. The fresh cutover dump was restored in an empty schema and compared against the configured destination before application. The rehearsal server was shut down afterward.
- For recovery, verify the dump hash and restore into a new isolated database with the intended empty schema selected. Validate counts and original account, archive and document data before replacing anything. A live restore would reverse changes made after the dump, including later valid routing actions. The operational migration refuses to roll back its schema while integrated records exist.

## Validation

| Check | Result |
|---|---|
| Laravel suite | 136 tests passed, 960 assertions. Includes administrator-only review, confirmation validation, identity linking, continued receipt and closure, and existing authentication and workflow tests. |
| Isolated MariaDB | Backup restoration, schema application, dry run, integration, repeat, real archive fingerprint, main document and admin page rendering passed. |
| Concurrent routing | Separate processes raced the same receive, forward and close on an isolated MariaDB document. Each action committed once and rejected the duplicate. The fixture used native reservation ID 1 and created one forward, one closure, and one receipt per route. |
| Configured MariaDB | Dry-run/apply/rerun reconciled 10,400 documents and 94 mappings. Main search found original and operational tracking aliases. Review, closed detail, orphan archive and organization totals rendered. |
| Security and preservation | Guest or employee access to review is blocked. Unresolved rows cannot appear in employee queues. Source and archive checksums matched. Existing Google-linked credentials were preserved and automated Google Sign-In coverage passed. |
| Frontend and code style | Vite production build and targeted Pint checks passed. |

A live external Google OAuth exchange was outside this run. No real employee was provisioned or assigned in local verification. The group identities need an approved delegation rule before group-held records can enter an actionable queue. Source-open conflicts, records with no logs, and cases without consistent terminal evidence remain held. The current resolution form requires usable associated log evidence. Cases that cannot supply it need a separately approved evidence and assignment process.

## Modified files

| Area | Files |
|---|---|
| Command and services | `app/Console/Commands/IntegrateLegacy.php`, `app/Services/LegacyOperationalImporter.php`, `app/Services/LegacyRoutingEvidence.php`, `app/Services/LegacyMigrationReview.php`, `app/Services/LegacyArchiveImporter.php` |
| Migration | `database/migrations/2026_12_02_110000_integrate_legacy_operations.php` |
| HTTP and authorization | `routes/web.php`, `app/Http/Controllers/DocumentController.php`, `app/Http/Controllers/Admin/MigrationReviewController.php`, `app/Http/Controllers/Admin/DashboardController.php`, `app/Http/Controllers/Admin/UserController.php`, `app/Policies/DocumentPolicy.php`, `app/Models/Document.php`, `app/Services/ManageAccounts.php`, `app/Services/DocumentWorkflow.php`, `app/Support/DocumentOverview.php` |
| Views | `resources/views/admin/migration-review/{index,show,feedback,confirmation}.blade.php`, `resources/views/admin/dashboard.blade.php`, `resources/views/components/document-status.blade.php`, `resources/views/dashboard/recent-documents.blade.php`, `resources/views/documents/{index,show}.blade.php`, `resources/views/layouts/docroute.blade.php` |
| Tests and report | `tests/Feature/LegacyOperationalTest.php`, `docs/legacy-operational-integration.md` |
