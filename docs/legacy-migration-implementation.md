# DocRoute v2 legacy migration implementation

**Verdict: PASS.** The historical archive was imported into the configured local `docroute_v2` MariaDB database on December 2, 2026. The **Legacy Documents** item is available in the Administration sidebar for authorized administrators.

## Implementation and schema

The archive is separate from native accounts and document routing. The importer uses a dedicated Laravel connection with a MariaDB read-only, repeatable-read transaction against `docrxzp_pal_db`. It inspects table structure and verifies the expected counts, then hashes the selected columns and exception classifications in legacy primary-key order. The apply run required the fingerprint from the recovered backup and dry run. Source credential hashes are outside the archive row selection and destination schema.

A MariaDB advisory lock serializes command invocations. Dedicated, nonpersistent connections fail closed on disconnect to preserve the lock and source read-only settings. Schema validation checks the historical DATETIME types, tracking collation and archive document reference. The importer reads and inserts 500-row batches and commits the archive and completion marker in one destination transaction. The audit run starts outside that transaction so a failed or interrupted attempt can be identified. An apply rerun marks stale runs as interrupted and validates the full contents of a completed archive against the pinned source. Dry runs write no rows. The console prints aggregate counts, progress and redacted errors.

Run `php artisan docroute:import-legacy --dry-run` to validate and print the fingerprint. A first apply requires `php artisan docroute:import-legacy --fingerprint=<reviewed-sha256>`. A completed archive can be checked with `php artisan docroute:import-legacy`, which automatically compares its stored fingerprint.

| Added table | Purpose |
|---|---|
| `legacy_users` | Original user IDs and historical identity fields, with indexes on department and name. |
| `legacy_documents` | Original document IDs, author IDs, tracking strings, full text, historical dates and status, with search/filter indexes and a duplicate tracking flag. |
| `legacy_document_logs` | Original log IDs, tracking strings, participants, dates, status and remarks, with a nullable archive document foreign key, match classification and timeline indexes. Original participant references are preserved as source identifiers. |
| `legacy_import_runs` | Run timestamps, snapshot fingerprint, counts, exception totals and import status. |

The admin module offers summary cards, server-side search, filters, sorting, pagination and a detail page keyed by the legacy document ID. It uses the existing PALECO application layout. The server routes apply authentication, active-account, administrator and profile-completion checks through the existing admin middleware. All archive endpoints are GET/HEAD. Historical pages query the imported v2 tables and display raw DATETIME values without conversion.

## Backup and recovery

Backups were written outside the repository and web root under `%LOCALAPPDATA%\DocRouteRecovery\legacy-20261202-095354`. The Windows directory access list was restricted to the operator account. Treat the SQL dumps and restored server files as sensitive because recovery copies contain original credential material.

| Backup | SHA-256 |
|---|---|
| `docrxzp_pal_db.sql` | `a5ae6abec67153e9a5819aa94dfd43d629218896756dc4e0c12197f088cb36d0` |
| `docroute_v2.sql` (initial rehearsal) | `9703adc15b69095e294055ccd87161bc75f7e06c19250725116276999f872761` |
| `cutover-docroute_v2.sql` (fresh pre-apply copy) | `de99b2b97a4aa1d4c6436c6ca4c604479a5e9860be2df59c581f2b5f20988f9c` |

The initial dumps were restored into an isolated loopback MariaDB instance on port 33317. The isolated source and destination supported the rehearsal migration, import, rerun and page tests. A fresh destination dump was restored separately into an empty `docroute_v2_cutover` schema, and its original tables matched the live destination at verification time. Live session activity subsequently changed the session checksum. The import and verification pages made no session-table writes. The eight pre-existing migration rows matched the backup and one archive migration row was added.

For recovery, verify the dump hashes and restore into a new isolated MariaDB database. Load the cutover dump with the intended empty destination schema selected. Verify original counts, accounts, foreign keys and application smoke tests before making any recovery decision. Keep the original source available read-only. A destination restore would reverse later live activity and should be treated as a separate operation. An interrupted row import can be retried against the same fingerprint without restoring the native database.

## Migration results and exceptions

The isolated rehearsal, local dry run, applied archive and local rerun used snapshot fingerprint `1f254ee10971439b82c0bd77aa5ac084ebba07f615a2960f969065bd72ba281d` for the imported fields and classifications.

| Source | Source count | Destination | Final count |
|---|---:|---|---:|
| `dr_users` | 94 | `legacy_users` | 94 |
| `dr_documents` | 10,400 | `legacy_documents` | 10,400 |
| `dr_logs` | 52,479 | `legacy_document_logs` | 52,479 |
| **Source record total** | **62,973** | **Archive record total** | **62,973** |

Local run **1** completed. A fingerprint-checked repeat reconciled the same archive and imported zero additional records. Destination summary counts were **10,400 total**, **8,144 open**, and **2,256 closed**.

- **18 duplicate tracking groups** contain **36 documents**. The UI retains their original tracking strings and uses distinct legacy IDs for details.
- **196 ambiguous logs** have a null archive document reference and appear only as unverified shared history for their tracking group. **3 orphan logs** also have a null reference and appear in the restricted orphan view.
- **52,280 logs** have a unique document association. Timelines order by original date and legacy log ID. Exact duplicate rows remain distinct. The five source documents without logs were accessible with an empty timeline.
- Checksums of all three original source tables matched their recovered backups, including original columns omitted from the archive. All stable original destination tables matched their pre-apply copy. The existing Google-linked administrator and all nine departments were retained. Native documents, events, routes and number reservations each remained at zero, and the next native number ID remained **1**.

## Validation and security

| Check | Result |
|---|---|
| Restored-backup rehearsal | Schema migration, dry run, import, repeat and post-import reconciliation passed. |
| Import safeguards | A missing first-import fingerprint, wrong fingerprint and held import lock all blocked operations in rehearsal. A simulated stale running audit was marked interrupted on retry. |
| Configured local import | Target and backups checked, dry run passed, all rows reconciled, and rerun was a no-op. |
| Laravel tests | **134 passed, 925 assertions.** Coverage includes admin and non-admin access, inactive admin denial, filter combinations, search, stable pagination, timeline order, archive POST denial, Google Sign-In integration, and native creation, routing and allocation. |
| MariaDB HTTP smoke checks | Real archive summary, filters, second page, shared history, orphan view, five logless detail pages and a timeline with all five original actions passed on the restored and configured databases. Query instrumentation observed zero writes from archive page requests. |
| Frontend and code style | Production Vite build and targeted Pint checks passed. |

The live Google OAuth exchange was outside this run. Existing automated OAuth tests passed, and the preserved linked account matched the backup. The original legacy timestamp timezone has not been established. The interface and archive preserve the exact local values as recorded. Attribution of the shared logs remains unverified, as shown in the archive.

## Files

| Path | Change |
|---|---|
| `database/migrations/2026_12_02_100000_create_legacy_archive_tables.php` | Creates all four archive tables. |
| `app/Console/Commands/ImportLegacy.php` | Registers the import and dry-run command. |
| `app/Services/LegacyArchiveImporter.php` | Validates, fingerprints, classifies, imports and reconciles. |
| `app/Http/Controllers/Admin/LegacyDocumentController.php` | Implements read-only list, detail and orphan queries. |
| `routes/web.php` | Registers the three protected read routes. |
| `resources/views/layouts/docroute.blade.php` | Adds the admin sidebar link. |
| `resources/views/components/docroute-icon.blade.php` | Adds the archive and view icons. |
| `resources/views/legacy-documents/index.blade.php` | Summary, filters, list and pagination. |
| `resources/views/legacy-documents/show.blade.php` | Historical document detail and shared-history warning. |
| `resources/views/legacy-documents/timeline.blade.php` | Original log timeline. |
| `resources/views/legacy-documents/exceptions.blade.php` | Paginated orphan exception view. |
| `tests/Feature/LegacyDocumentsTest.php` | Archive and command regression coverage. |
| `docs/legacy-migration-implementation.md` | Consolidated implementation report. |
