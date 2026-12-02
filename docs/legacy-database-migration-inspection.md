# DocRoute v2 legacy database migration inspection

Inspected December 2, 2026 using the configured Laravel MySQL connection and read-only transactions. Runtime: Laravel 12.70.1 and MariaDB 10.4.32. The counts describe this local snapshot. Both schemas were queried through the same connection. Only aggregate data and selected orphan log IDs are reproduced here. The proposed design requires approval before implementation.

## 1. Live inventory

| Source table | Rows | ID range | Next auto-increment |
|---|---:|---|---:|
| `dr_users` | 94 | 1–97 | 100 |
| `dr_documents` | 10,400 | 1–10,400 | 10,401 |
| `dr_logs` | 52,479 | 1–52,487 | 52,488 |

Source schema: `docrxzp_pal_db`. All three tables are InnoDB with `utf8mb4_general_ci`. Each has an integer auto-increment primary key. The only secondary source index is `dr_logs.idx_dr_logs_tracking_id (id_track,id)`. The database declares no foreign keys or secondary unique constraints for these tables. Relationship evidence comes from joins: `dr_documents.author → dr_users.id`, `dr_logs.sender/receiver → dr_users.id`, and `dr_logs.id_track → dr_documents.id_track`. The last join is ambiguous for repeated tracking strings.

| Destination table | Rows | Next auto-increment |
|---|---:|---:|
| `users` | 1 | 2 |
| `departments` | 9 | 10 |
| `documents` | 0 | 1 |
| `document_numbers` | 0 | 1 |
| `document_routes` | 0 | 1 |
| `document_events` | 0 | 1 |
| `profile_audits` | 3 | 4 |
| `cache` | 4 | — |
| `cache_locks` | 0 | — |
| `failed_jobs` | 0 | 1 |
| `job_batches` | 0 | — |
| `jobs` | 0 | 1 |
| `migrations` | 8 | 9 |
| `password_reset_tokens` | 0 | — |
| `sessions` | 2 | — |

Destination schema: `docroute_v2`. All 15 tables are InnoDB with `utf8mb4_unicode_ci` table collation. The appendix gives the complete live column definitions, defaults, keys and constraints. Live timestamp defaults include implicit `ON UPDATE CURRENT_TIMESTAMP` on event creation, number allocation, route send, and audit creation timestamps. Always supply historical values explicitly and treat those columns as immutable. Only `users.department_id` uses `ON DELETE SET NULL` among the domain foreign keys. The document/current route circular reference requires inserting the document before its routes and assigning the current route afterward.

## 2. Users and department crosswalk

| Legacy department | Destination department ID | Legacy users |
|---|---:|---:|
| ACOD | 2 | 21 |
| ANOD | 3 | 7 |
| ASOD | 4 | 7 |
| CPD | 1 | 8 |
| FSD | 5 | 8 |
| IAD | 7 | 8 |
| ISD | 6 | 20 |
| OGM | 8 | 3 |
| TSD | 9 | 12 |

All nine codes match active department rows. Resolve by code at apply time. The existing seeder and department documentation describe ICT as a division of CPD and the conversion of the prior ICT row to CPD. The inspected source user rows already use CPD. A user’s department is evidence of the value in the source snapshot. Historic department membership at each action is unknown.

| `dr_users` field | Proposed destination and rule |
|---|---|
| `id` | Immutable source key in the user mapping ledger. Use a newly allocated `users.id` or an explicitly approved existing destination ID. |
| `name` | Preserve raw value in restricted provenance. All 94 values are blank. Compose `users.name` from the structured names. |
| `fname`, `lname` | Trim for `first_name`, `last_name`. Both are populated for all 94 rows. Retain source spelling and raw values. |
| `mname` | Derive `middle_initial` from the first letter of a confirmed middle name or initial, consistent with the profile format. Retain the full raw value in restricted provenance. |
| `designation` | `users.designation` and raw provenance. All 94 are populated. |
| `department` | `users.department_id` via approved crosswalk. Retain raw code for historical attribution. |
| `username` | Restricted legacy identity metadata. One normalized duplicate pair. |
| `paleco_username`, `paleco_user_id` | Restricted identity metadata and candidates for an approved directory crosswalk. Both are populated with zero normalized duplicate groups. |
| `password` | Keep within the protected original source or backup under its credential-retention policy. For newly inserted history accounts, generate a unique high-entropy secret, hash it using Laravel and discard the plaintext. |
| `type` | Preserve raw type. Newly inserted accounts get `employee`; the single legacy admin flag conveys no v2 entitlement. |
| `status` | Preserve raw status. All 85 For Approval and 9 Inactive rows should default to disabled for newly inserted accounts. |
| `isgroup` | Preserve raw flag. Nine rows are flagged; import as separate disabled historical identities unless review establishes a different mapping. |
| `datecreated` | `users.created_at` for newly inserted identities after timezone confirmation. All 94 populated. Retain exact source string. |

There is no source email column. All 94 users lack a source email, neither username field contains an @, and neither matches the existing v2 email. Duplicate actual emails cannot be measured before an authoritative crosswalk is supplied. There is one overlapping numeric ID and one v2 account, which is active, profile-complete, admin and already Google-linked. Numeric coincidence, names and usernames are insufficient for linking. A reviewed identity mapping may reference the existing row if validated through authoritative employee and email evidence and approved for historical access. Preserve the existing row and all credentials and profile attributes byte-for-byte. Keep distinct historic group identities; groups appear as author on 1,371 documents, sender on 7,968 logs and receiver on 9,807 logs.

New historical users need a unique non-deliverable email in a reserved domain, for example `legacy-user-<source-id>@docroute.invalid`, subject to operational approval and destination collision checks. An authoritative email should be installed through approved provisioning before any activation. Keep `google_id`, `email_verified_at`, `remember_token`, `contact_number` and `profile_completed_at` null for new historical accounts. Use the historical creation time as the initial `updated_at` only if labeled an import convention, or leave it null. The `User` model applies a hashed password cast, hides password and remember token, and builds display names from structured names when both names are present. Profile completion checks for a completion timestamp, name, department and designation. Import services must explicitly assign fields outside the model's limited fillable list.

PHP identified bcrypt for all 94 legacy passwords and the configured Laravel driver is bcrypt. Algorithm recognition alone establishes neither legacy password preprocessing nor credential portability. Retain existing v2 login/reset behavior. Password login requires a valid email and an active row through the web session guard and Eloquent provider. Registration routes are disabled. Google Sign-In uses Socialite state, requires a verified provider email, looks up exactly one active lowercased email match under a lock, validates the Google subject, and links only eligible existing rows. The callback may set verification and write a profile audit. Never synthesize a Google subject, verification date, privilege, or profile audit during import.

## 3. Documents

| `dr_documents` field | Proposed destination and rule |
|---|---|
| `id` | Source document mapping key; let v2 allocate `documents.id`. |
| `id_track` | Copy unique original numbers into `tracking_number` after destination-collation checks. For collisions consider reassignment with a deterministic suffix for every member of the group, e.g. `<original>-L<legacy-id>`, once approved. Keep original string searchable through a protected crosswalk or a future explicit historical search field. |
| `title` | `documents.title` (150 → 255 chars). Preserve as the source snapshot title. |
| `description` | `documents.description` (500 chars → text). |
| `author` | `documents.created_by` through user mapping. Zero unresolved source authors. |
| `datecreated` | `documents.created_at`, and proposed historical `document_numbers.allocated_at` and local `year` when explicitly labeled as derived from creation. Keep the raw datetime. |
| `status` | Archive raw `open` (8,144) and `closed` (2,256). V2 status is derived from the current route. Apply only approved state rules. |

Set document `updated_at` to the latest confirmed historical activity or creation time, clamped to at least creation time. Preserve the original chronology separately when a log predates creation. Originating department is available via the author snapshot only. Original sender is the author for display. A routed sender, recipient, and received date are log-derived when supported. No standalone document type, recipient, receipt date, department, seen time, or modification time is stored in the source document row. Current and historical departments for a routed item must be labeled by evidence source.

All inspected tracking numbers fit three digit-and-hyphen patterns: 576 have two segments (6 + 4 digits), 1,991 have a one-digit third segment, and 7,833 have a two-digit third segment. No source tracking value matches the native `DR-YYYY-NNNNNN` format and zero overlap the current destination. Source equality and trimmed v2 collation both find 18 duplicate tracking keys across 36 documents. There are no exact duplicate document payloads including tracking number; excluding it yields 90 repeated payload groups covering 193 rows. A repeated payload can represent a separately tracked document. Preserve every source PK.

A v2 number reservation is required and unique per document. Allocate one through normal auto-increment per promoted document within its import transaction, without resetting the sequence or calling the normal send workflow. Future native sends use the global reservation ID in `DR-%d-%06d` with the Manila year. Historical reservations advance this counter by the number consumed plus possible gaps. With 10,400 reservations and no gaps or other inserts, the next native ID would be 10,401. Re-check legacy aliases, existing documents, allocator format and sequence at cutover.

## 4. Log mapping and routing reconstruction

| `dr_logs` field | Proposed destination and rule |
|---|---|
| `id` | Immutable log mapping key. Keep in event context and protected provenance. One raw record per ID, including repeats and exceptions. |
| `id_track` | Resolve through the document crosswalk or approved per-log override. Retain exact value in provenance and context. |
| `sender`, `receiver` | Preserve both legacy IDs and map both to route participants when direction is confirmed. Set `document_events.actor_id` using a verified per-action rule. Keep raw IDs and park events with unsupported attribution. |
| `temp_department` | All 52,479 are null. Preserve raw metadata and record snapshot department provenance for any derived route. |
| `status` | Preserve literal action in event context. Candidate types are `legacy_pending`, `legacy_received`, `legacy_declined`, `legacy_closed` and `legacy_title_changed`. Use distinct legacy kinds to avoid claiming native workflow semantics. |
| `date` | `document_events.created_at`, and supported route action timestamps with confirmed timezone and semantics. Preserve raw datetime. |
| `remarks` | Copy to event remarks, including null (21,363) and any blank strings. Copy to a derived route only when the remarks describe that route’s send. |

Events need a confirmed document and actor, optional matching route, and JSON context with actor, actor_department, sender, from_department, recipient and to_department keys for the current Blade view. Include provenance and raw status. Fill `previous_value` and `new_value` only from defensible evidence. All 2,391 Change Title logs have nonblank remarks. Validate the format against legacy code or reviewed evidence before extracting previous/new titles. Otherwise preserve remarks and use the legacy type, since native `title_changed` requires both JSON title keys in the view.

| Raw action | Rows | Proposed projection after semantic validation |
|---|---:|---|
| Pending | 26,318 | Candidate assignment start. Set `sent_at` and participant departments only with documented direction and provenance. |
| Received | 21,363 | Candidate receipt by assigned recipient. Set `received_at` only for a confidently paired assignment. |
| Declined | 634 | Candidate decline. Set `declined_at` only for a confidently paired assignment. A return route needs separate evidence. |
| Closed | 1,773 | Candidate closure. Set `closed_at` only with a supported assignment, actor and time. |
| Change Title | 2,391 | Event only. Preserve raw remarks and endpoints. |

Order history by source `date, id`. Insert each document’s events in that order so v2’s `created_at, id` ordering resolves ties consistently. There are 3,231 same-time tracking groups containing 6,842 logs. Thirty document rows have a first joined log earlier than creation, including any repeated-key effects in that join. Source document dates span 2024-01-30 10:38:10 through 2026-10-02 14:25:01 and logs span 2024-01-30 10:38:10 through 2026-10-02 14:43:54. Zero sampled range violations below 1970 were found. Source DATETIME has no offset. Local MariaDB reported SYSTEM/Asia/Singapore at UTC+08:00, Laravel uses UTC, and the views display Asia/Manila. Confirm the historical write timezone from legacy evidence. If Manila local time is confirmed, convert to UTC and ensure the writing and reading sessions implement a consistent TIMESTAMP policy. Rehearse round trips against Manila-displayed dates.

All log senders and receivers match source users. One Pending and one Received row have the same sender and receiver within each row. Three Closed logs have no document (IDs 28264–28266). Another 196 logs use the 18 shared tracking keys and lack a unique document link. This leaves 52,280 logs with a unique key match before semantic review. Five documents have no logs. Exact duplicate log payloads occur in 858 groups covering 2,078 rows, or 1,220 rows beyond the first in each group. Retain every log ID and treat repeated actions as separate audit evidence, even when multiple events support one projected route.

| Document status for unique tracking keys | Last non-title action | Documents |
|---|---|---:|
| closed | Closed | 1,744 |
| closed | Declined | 53 |
| closed | Received | 451 |
| open | Declined | 175 |
| open | Pending | 4,746 |
| open | Received | 3,190 |
| open | None | 5 |

The 504 unique-key closed documents without a final Closed action and the 175 open documents ending in Declined need explicit projection rules. A last-action match is only a preliminary screen. Determine route pairing, actor attribution, multiple simultaneous or missing legs, and forwarding semantics from legacy application evidence or reviewed samples. Route creation and update timestamps should reflect supported historical activity. Leave `seen_at` null when unknown. Avoid substituting a receipt for a seen event. Preserve raw history for any records held out of live routing and keep them available through an approved archive surface.

## 5. Compatibility with v2 screens and workflows

Reviewed the models, routing and user/profile migrations, database and auth configuration, auth/web routes, Google controller, document controller, policies, workflow, dashboard queries, Blade views and department seeder. The migrations and live keys agree on the required document relationships. `DocumentWorkflow` mutates a pending or received assignment on view if the viewer is its current recipient and the assignment was unseen. Importing an open item into a live state would therefore affect folders, counts, permissions and audit activity. The incoming, pending and unseen filters and dashboard counters derive from route state and current holder. The main list and detail views dereference the current route and its participant and department relations. The detail workflow itself loads that route with `firstOrFail`. A null pointer is suitable only within the import transaction or in a separately handled archive. A synthetic closed route would misstate provenance, and would change reports and historical access.

Recommended default: store the entire historical snapshot in a restricted archive with immutable per-row provenance. Permit native projection only for verified routes and explicitly approved operational items, or add an approved read-only historical mode with an archive list and detail view. An archive mode needs explicit access rules and review of dashboard and folder inclusion. Existing visibility grants access to admins, the creator and route participants. Event-only participation does not confer access. Linking a historical user to an active account changes who can see the corresponding history. Before promotion, verify creator and participant visibility, action gates, unrelated-user denial, Manila displays, tracking and title search, route status badges, and tracking timeline ordering. Confirm no archived views write seen events or change task totals. The interface was assessed from source; rendering and behavior with imported data require a separate rehearsal.

## 6. Proposed import architecture

Use an approved Laravel Artisan command and a dedicated import service. Introduce ledger/archive schema through separate migrations after approval. Provide a named legacy source connection with SELECT-only privileges and a pinned source snapshot or read-only transaction. Read bounded, PK-ordered batches for users and documents and per-document ordered logs. Fingerprint the snapshot and ruleset. Use a typed archive or a protected immutable payload with source schema/table/PK and original bytes or lossless encoding. Exclude credential material from application-facing storage and diagnostics. Keep a restricted source backup for it. Keep run ID, disposition, source fingerprint and destination ID in the ledger. Use a unique key on source identity per entity and an explicit mapping for approved identities and ambiguous log assignments. Record source references on projections, as well as immutable event context. Require the mapping to prove route and document ownership, since separate foreign keys alone cannot prove a referenced route belongs to that same document.

Dry-run performs the full mapping and validation against the same snapshot and rules, checks destination keys including collation, and emits per-table control totals and redacted exception codes. It uses in-memory or protected external output for diagnostics and consumes no IDs. Compare archive, promote and hold decisions with the source totals. Keep access to row-level diagnostics limited and omit passwords, emails, OAuth fields and free-text document contents from operational logs.

Apply under an import lock and coordinate a destination write window. Use small transactions for user batches and one atomic transaction per document aggregate including the reservation, routes, current pointer, events and ledger updates. Insert the document with a null current route, insert verified routes and events, set the current pointer and validate all invariants before commit. Store unmatched or ambiguous raw logs with a disposition and original key. Each rerun checks unique ledger keys and fingerprints. Skip already applied identical inputs. Flag changed snapshots, changed rules, destination drift and newly conflicting records for review. Keep the ledger write atomic with the projections, and retry transient deadlocks as bounded retries. Use captured actor/department snapshots for event context so later edits to a profile leave historical labels intact.

## 7. Backup, rollback and proposed sequence

1. Obtain approvals for the decisions below. Pin the source snapshot and obtain encrypted, access-controlled backups of both databases with DDL, data and recovery coordinates where available. Verify restore in isolation and document recovery time and data-loss bounds.
2. Rehearse schema deployment, full dry-run, sample review, archive capture, promotion, interface checks, rerun and rollback in a disposable restored environment. Validate counts, source key coverage, chronological ordering, foreign keys, password and Google account preservation, and future allocation.
3. At cutover, pin the reviewed snapshot and ruleset, recheck crosswalks and conflicts, and take a fresh destination backup with a coordinated write window. Deploy any approved additive schema separately from row import. Run and reconcile a fresh dry-run against the destination.
4. Import the immutable archive and record decisions, then insert any approved historical identities and promote verified documents in atomic aggregates. Reconcile every source row to one disposition and prove that native users, system rows and pre-existing documents received no unintended changes. Release access only after validation.
5. Before reopening writes, use a rehearsal-tested restore if validation fails. A selective rollback must be approved and limited to untouched records owned by the run. Verify no later events, assignments, profile changes, sessions or other dependencies require preservation. Clear imported document current pointers, remove approved imported projections in FK order (events, routes, documents, number reservations, then eligible newly inserted users) and reconcile the ledger in the same rollback unit. Preserve audit evidence in protected storage. Event deletion requires a controlled recovery path because the model treats events as append-only. Keep auto-increment gaps. Retain crosswalks and audit artifacts under the approved retention policy.
6. After reopening writes, prefer scoped remediation or restore to a separate instance and reconcile. A whole-database point-in-time restore would also reverse unrelated writes after the chosen restore point. Confirm the recovery boundary before replacing any live database.

## 8. Decisions required before implementation

- Which approved directory maps a legacy employee identifier to verified email and an existing Google-linked account? Who confirms matches, disabled placeholders, group identities and future activation?
- Is the default archive-only display acceptable? Which open items should resume live routing, who owns them, and how should access and counts work?
- What legacy application code or operational evidence establishes actor direction, route pairing, return/forward semantics, title history and the original write timezone?
- Who resolves the 18 duplicate tracking groups and their 196 logs, approves aliases, and handles the three missing-document logs, five logless documents and conflicting state histories?
- What retention, access and restore requirements apply to the historical snapshot, credential-bearing backups, row-level diagnostics and provenance?
- Is advancing the native reservation sequence acceptable, or should a separately approved allocator/schema design be considered before import?

## Appendix. Live schema definitions

The following definitions come from `SHOW CREATE TABLE` in a read-only transaction. They include the source and destination column types, nullability, defaults, primary and secondary indexes, foreign keys and JSON validation.

### `docrxzp_pal_db`

#### `dr_documents`

```sql
CREATE TABLE `dr_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_track` varchar(15) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` varchar(500) NOT NULL,
  `author` int(11) NOT NULL,
  `datecreated` datetime NOT NULL,
  `status` varchar(25) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=10401 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
```

#### `dr_logs`

```sql
CREATE TABLE `dr_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_track` varchar(15) NOT NULL,
  `sender` int(11) NOT NULL,
  `temp_department` varchar(25) DEFAULT NULL,
  `receiver` int(11) NOT NULL,
  `status` varchar(25) NOT NULL,
  `date` datetime NOT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_dr_logs_tracking_id` (`id_track`,`id`)
) ENGINE=InnoDB AUTO_INCREMENT=52488 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
```

#### `dr_users`

```sql
CREATE TABLE `dr_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `fname` varchar(50) NOT NULL,
  `mname` varchar(50) NOT NULL,
  `lname` varchar(50) NOT NULL,
  `designation` varchar(50) NOT NULL,
  `department` varchar(25) NOT NULL,
  `username` varchar(25) NOT NULL,
  `paleco_username` varchar(100) DEFAULT NULL,
  `paleco_user_id` int(11) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `type` varchar(25) DEFAULT NULL,
  `status` varchar(25) DEFAULT NULL,
  `isgroup` int(11) NOT NULL,
  `datecreated` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=100 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
```


### `docroute_v2`

#### `cache`

```sql
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `cache_locks`

```sql
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `departments`

```sql
CREATE TABLE `departments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `code` varchar(20) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `departments_name_unique` (`name`),
  UNIQUE KEY `departments_code_unique` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `documents`

```sql
CREATE TABLE `documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_number_id` bigint(20) unsigned NOT NULL,
  `tracking_number` varchar(40) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `current_route_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `documents_document_number_id_unique` (`document_number_id`),
  UNIQUE KEY `documents_tracking_number_unique` (`tracking_number`),
  UNIQUE KEY `documents_current_route_id_unique` (`current_route_id`),
  KEY `documents_created_by_created_at_index` (`created_by`,`created_at`),
  CONSTRAINT `documents_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `documents_current_route_id_foreign` FOREIGN KEY (`current_route_id`) REFERENCES `document_routes` (`id`),
  CONSTRAINT `documents_document_number_id_foreign` FOREIGN KEY (`document_number_id`) REFERENCES `document_numbers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `document_events`

```sql
CREATE TABLE `document_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint(20) unsigned NOT NULL,
  `document_route_id` bigint(20) unsigned DEFAULT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `event_type` varchar(30) NOT NULL,
  `previous_value` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`previous_value`)),
  `new_value` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_value`)),
  `context` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`context`)),
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `document_events_document_route_id_foreign` (`document_route_id`),
  KEY `document_events_actor_id_foreign` (`actor_id`),
  KEY `document_events_timeline_index` (`document_id`,`created_at`,`id`),
  CONSTRAINT `document_events_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`),
  CONSTRAINT `document_events_document_id_foreign` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`),
  CONSTRAINT `document_events_document_route_id_foreign` FOREIGN KEY (`document_route_id`) REFERENCES `document_routes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `document_numbers`

```sql
CREATE TABLE `document_numbers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `year` smallint(5) unsigned NOT NULL,
  `allocated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `document_routes`

```sql
CREATE TABLE `document_routes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint(20) unsigned NOT NULL,
  `from_user_id` bigint(20) unsigned NOT NULL,
  `to_user_id` bigint(20) unsigned NOT NULL,
  `from_department_id` bigint(20) unsigned NOT NULL,
  `to_department_id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `seen_at` timestamp NULL DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `declined_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `document_routes_from_user_id_foreign` (`from_user_id`),
  KEY `document_routes_from_department_id_foreign` (`from_department_id`),
  KEY `document_routes_to_department_id_foreign` (`to_department_id`),
  KEY `document_routes_to_user_id_status_index` (`to_user_id`,`status`),
  KEY `document_routes_document_id_id_index` (`document_id`,`id`),
  KEY `document_routes_status_index` (`status`),
  CONSTRAINT `document_routes_document_id_foreign` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`),
  CONSTRAINT `document_routes_from_department_id_foreign` FOREIGN KEY (`from_department_id`) REFERENCES `departments` (`id`),
  CONSTRAINT `document_routes_from_user_id_foreign` FOREIGN KEY (`from_user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `document_routes_to_department_id_foreign` FOREIGN KEY (`to_department_id`) REFERENCES `departments` (`id`),
  CONSTRAINT `document_routes_to_user_id_foreign` FOREIGN KEY (`to_user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `failed_jobs`

```sql
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `jobs`

```sql
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `job_batches`

```sql
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `migrations`

```sql
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `password_reset_tokens`

```sql
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `profile_audits`

```sql
CREATE TABLE `profile_audits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `action` varchar(255) NOT NULL,
  `changes` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`changes`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `profile_audits_user_id_index` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `sessions`

```sql
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

#### `users`

```sql
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'employee',
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `google_id` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `contact_number` varchar(40) DEFAULT NULL,
  `profile_completed_at` timestamp NULL DEFAULT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `middle_initial` varchar(5) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_google_id_unique` (`google_id`),
  KEY `users_department_id_foreign` (`department_id`),
  CONSTRAINT `users_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```
