# Legacy routing continuation and operational queues

December 3, 2026

**Implementation status: PASS.** The local v2 database has 10,400 routing projections. Clyde Drilon's existing confirmed group association exposes 245 Incoming, 2 Outgoing and 96 Pending documents. The live checks matched the inspection's complete document-ID sets. The publication created zero native routes, events or tracking number allocations.

## Backup, baseline and deployment

The working tree already contained uncommitted legacy account, archive, visibility and routing-review work. That work was preserved. The configured MariaDB schema was `docroute_v2`. The original application is at `C:\xampp\htdocs\docroute` and its migration source is `docrxzp_pal_db`.

The pre-change backup is stored outside the repository at `%LOCALAPPDATA%\DocRouteRecovery\routing-20261203-144557\docroute_v2.sql`. Its SHA-256 is `C3D79E876E909E0353A8AD542B4D7F6B35DE01549C386984AC4E76A20F4C65FD`. I restored it before implementation into the separately named MariaDB schema `docroute_routing_rehearsal_144557`. Source and restored baseline counts agreed: 94 archive users, 10,400 archive documents, 52,479 archive logs, 1,426 v2 closed records, 8,974 v2 review records, zero native routes and zero events. Original document statuses were 8,144 open and 2,256 closed.

The first rehearsal command inherited Laravel's cached database configuration. The shell database override was ignored, so the migration and fingerprint-matching publication ran on local v2 before the rehearsal publication. I verified the actual connection, bypassed the cache for the isolated schema, and completed the rehearsal there before mutating any synthetic action fixtures. Live verification was read-only apart from the intended projection publication. No employee document action or association change was performed on live v2. The command now accepts an expected-database guard.

## Architecture and schema

V2 already had an immutable archive, uniquely mapped operational documents, a merged timeline, self-confirmed account reservations, native route policy and administrator evidence review. The new projection remains keyed to original historical identities. Linking still follows the existing confirmed-or-linked rule for individual and group identities. The current holder can act only through a current active reservation for that exact historical identity. The current operational account and historical placeholder remain distinct.

Migration `2026_12_03_150000_create_legacy_routing_projections.php` creates one projection per migrated document, with unique archive and operational references, historical sender and holder FKs, supporting assignment, receipt and terminal log IDs, UTC assignment/receipt times, replay evidence and unresolved reason, current state and version, and nullable native route and v2 delivery/seen fields. The historical department is obtained from the archived profile snapshot. It is not treated as a leg's department at the time of routing. Publication leaves the archived document status, historical authorship, tracking numbers and timestamps intact.

Existing native routes take precedence. A projected responsibility stays under the historical identity until an authorized new action continues it. Unlinking, switching and administrator reset change queue access without moving native responsibilities or changing ownership. Unlinked holders remain visible in administrator monitoring. The dashboard counts outstanding states and linked, unlinked and source-inactive holders. The Migration Review list filters effective unresolved status and displays reconstruction reasons.

## Reconstruction and reconciliation

Replay groups evidence by archive document ID and orders it by date and log ID. A reviewed resolution takes precedence over automatic archive attribution. Only validated send, receipt, decline and closure sequences establish routing state. A title change leaves custody with the current holder. Pending, received and returned rows carry responsibility. Closed and unresolved rows have no current holder.

```powershell
php artisan docroute:reconstruct-legacy-routing --dry-run --expect-database=docroute_v2
php artisan docroute:reconstruct-legacy-routing --apply --expect-database=docroute_v2 --fingerprint=ac7a2fc4bafd6516d74e54ce1bf10b012485a853520bae7fe30a26aebff91e9b
```

The command replays bounded batches and reports the classifications and exception counts. Apply verifies the reviewed fingerprint before publishing staged results. Regular reruns preserve existing projections, routes and action history. For a reviewed log resolution, obtain a fresh dry-run fingerprint and use `--apply --reconcile` to refresh an untouched unresolved projection. Reconciliation skips records with existing native routing or actual v2 events.

The reviewed dry-run and both database publications produced fingerprint `ac7a2fc4bafd6516d74e54ce1bf10b012485a853520bae7fe30a26aebff91e9b`. The guarded live rerun published and reconciled zero rows.

| Classification | Originally open | Originally closed | Dry-run and applied |
|---|---:|---:|---:|
| Pending | 4,104 | 0 | 4,104 |
| Received | 2,816 | 0 | 2,816 |
| Returned | 158 | 0 | 158 |
| Reliably closed | 0 | 1,450 | 1,450 |
| Ambiguous relationship | 28 | 8 | 36 |
| Missing history | 5 | 0 | 5 |
| Uncertain order | 877 | 137 | 1,014 |
| Conflicting document and terminal status | 0 | 474 | 474 |
| Invalid time or participant | 8 | 4 | 12 |
| Other invalid transition | 148 | 183 | 331 |
| **Total** | **8,144** | **2,256** | **10,400** |

The live projection has **7,078 outstanding**, **1,450 closed** and **1,872 unresolved** records. Of the outstanding responsibilities, **245** have an active associated employee and **6,833** do not. The 1,872 unresolved records remain in Migration Review, including 1,066 originally open and 806 originally closed. The archive still has 94 users, 10,400 documents and 52,479 logs.

## Queues, actions and tracking

- Incoming combines native assignments with projected Pending, Received and Returned responsibilities for the holder. Pending contains only assignments awaiting acceptance. Outgoing retains the native routing scope and adds projected Pending sends by the associated historical sender. Historical authorship and past participation remain available in the broad lists.
- Imported read state starts unknown. A fresh native delivery or an actual projected return can count as Unseen. A qualifying recipient opening the detail clears the new delivery's unread state. Imported historical rows have no fabricated seen timestamp.
- Shared queue predicates supply list pagination, sidebar badges and dashboard totals. The effective status distinguishes Pending, Received, Returned, Closed and Migration Review. Lists and details show historical holders with their profile department snapshot and the current linked employee and department where applicable.
- Receive records the current actor and receipt. With a representable current sender and department it materializes one native Received assignment. Otherwise the projection advances to Received and keeps the historical sender and assignment time.
- Forward from Received or Returned creates the normal native delivery from the authenticated actor to the selected current recipient. The projection is consumed. An actual title change receives its own event. The document keeps its tracking number, owner and creation date.
- Decline records the actor and reason, returns responsibility to the preceding historical sender, and creates a new v2 unread delivery in the projection. This works for an unlinked sender and preserves Returned semantics without creating a Pending route to a placeholder.
- Close records the actor, time and required remarks, clears the holder, and excludes the item from outstanding queues. It works on Received and Returned. Closed and unresolved items are read-only.
- The timeline preserves archive names, IDs and dates and displays actual v2 events with actor and projection provenance. Ambiguous unresolved rows remain outside a document timeline. Projection and association checks run inside the action transaction. Projection version and reservation generation reject stale submissions.

## Clyde Drilon live verification

Association **2** remains `confirmed`, with current user **96**, archive group identity **89** and historical operational placeholder **87**. No relinking or employee approval was used.

| Menu | Before | After |
|---|---:|---:|
| Incoming | 0 | 245 |
| Outgoing | 0 | 2 |
| Pending | 0 | 96 |
| Unseen | 0 | 0 |
| All Documents | 292 | 292 |
| Historical Records | 292 | 292 |

The post-publication read-only query compared all **96 Pending IDs**, **149 Received IDs** and **2 Outgoing IDs** against the inspection appendix. The sets matched exactly. Document **178** is Pending and Incoming. Document **6654** is Received and Incoming. Documents **7368** and **7369** are Outgoing. There are zero Returned responsibilities for this account. The Pending search for the original number of document 178 returned one matching row. Dashboard counters matched the unfiltered paginators.

## Verification and performance

Against the isolated MariaDB rehearsal, separate PHP processes contended on synthetic documents. Duplicate Receive produced one receipt and one stale rejection. Receive versus Decline produced one transition. Forward versus Close produced one native route and one forward event. Unlink won the observed Receive versus Unlink race, leaving the projection unchanged and denying the stale actor. Concurrent association claims produced one confirmed reservation and one conflict. No duplicate routes or events were created.

The complete isolated suite passed with **159 tests and 1,424 assertions**. The frontend build, targeted Pint and `git diff --check` passed. The live comparison against the restored baseline found zero differences in document ownership, tracking and creation time or archived routing timestamps and endpoints. It found zero live employee projection actions.

MariaDB plans used the unique active reservation index, the holder/state and sender/state projection indexes, and existing native route indexes. Live local query timings were about 47 ms Incoming, 53 ms Outgoing, 26 ms Pending and 33 ms Unseen, including plan collection. The summary counters took about 398 ms, and Pending search took 48 ms. These timings exclude HTML rendering and are a local sample. No page replays the full archive.

## Files changed

- Added `app/Console/Commands/ReconstructLegacyRouting.php`, `app/Services/LegacyRoutingReplay.php`, `app/Models/LegacyRoutingProjection.php` and the projection migration.
- Integrated document state and queues in `app/Models/Document.php`, `app/Support/DocumentOverview.php` and `app/Http/Controllers/DocumentController.php`.
- Integrated actions and review protections in `app/Services/DocumentWorkflow.php`, `app/Services/LegacyRecordLinks.php`, `app/Services/LegacyMigrationReview.php` and `routes/web.php`.
- Updated the administrator dashboard and Migration Review controllers and views, document list/detail and status views, recent documents, and added the historical action form.
- Added `tests/Feature/LegacyRoutingContinuationTest.php` and this report.

## Manual verification and recovery

1. Open Clyde's dashboard in the local browser. Compare the sidebar figures with the table above. In Incoming, search the original tracking number shown in the inspection and verify Pending and Received status and the displayed historical holder. Open Outgoing and verify both expected records. Avoid submitting actions on live employee documents.
2. On an isolated schema with synthetic documents, open a projected Pending assignment as its linked holder. Receive it, check its combined timeline, and confirm that Incoming retains it while Pending decreases. Forward to a current recipient and confirm native Pending and Unseen. Decline another projected item to an unlinked sender, then link that sender and check the Returned item. Close it and verify that it leaves the queues.
3. Before rollback, verify the backup SHA-256 and restore it into a new isolated schema. Compare the baseline counts. The projection migration refuses rollback after versioned projected actions exist. If actions have occurred, retain the projection and append-only events for recovery. A full live restore would lose later legitimate work and requires a separately reviewed recovery decision.

The original legacy database, live archived records, ownership and employee associations were preserved. No commit or push was performed.
