# Legacy routing state reconstruction inspection

December 3, 2026

**Inspection status: PASS.** The full migrated inventory reconciles, and a read-only replay identified **7,078 outstanding historical responsibilities across 73 historical identities**. That is **68.1% of all 10,400 documents** and **86.9% of the 8,144 originally open documents**. These are reconstruction candidates. There are currently zero native route rows.

For Clyde Drilon, the replay identifies **245 Incoming**, including **96 Pending** and **149 Received**, and **2 Outgoing** under the recommended continuation rules. Both broad document lists remain at **292**. The original system supplies no reliable unread flag. A continuation phase can show these responsibilities before anyone links, then authorize the first new action through the active association and the reconstructed holder.

## Environment and inventory

The active workspace is `C:\xampp\htdocs\docroute-v2`. The original PHP checkout is `C:\xampp\htdocs\docroute`. Laravel's resolved runtime database is `docroute_v2` on MariaDB 10.4.32. The original checkout's executable local connection statements name `local_pal_db`, which did not expose the three relevant tables to the configured connection. The actual migration source, `docrxzp_pal_db`, was accessible and queried directly. The PHP checkout supplies workflow evidence and `docrxzp_pal_db` supplies the source data. No configuration changes were needed.

I read the [operational integration](legacy-operational-integration.md), [account switching](legacy-account-switching-conflict-management.md), [visibility inspection](legacy-historical-document-visibility-inspection.md), [historical integration](legacy-historical-document-integration.md), [access simplification](legacy-historical-access-simplification.md) and [final access report](legacy-historical-access-final.md). The final access report supersedes the earlier account-authorization conclusions.

| Item | Reference | Verified |
|---|---:|---:|
| Users in source and archive | 94 | 94 |
| Documents in source, archive and v2 | 10,400 | 10,400 |
| Logs in source and archive | 52,479 | 52,479 |
| Originally open | 8,144 | 8,144 |
| Originally closed | 2,256 | 2,256 |
| v2 verified closed | 1,426 | 1,426 |
| v2 Migration Review | 8,974 | 8,974 |
| Native routes | 0 | 0 |

There are also zero native events, allocated document numbers, current route pointers or reviewed log resolutions. Source-to-archive comparison by primary key found zero differences in document tracking, author, creation time and status, and zero differences in log tracking, endpoints, timestamp, status and temporary department.

## Original database and workflow

| Table | Relevant data and relationships |
|---|---|
| `dr_documents` | Auto-increment `id INT` primary key, `id_track VARCHAR(15)`, `author INT`, `datecreated DATETIME`, `status VARCHAR(25)`, title and description. Author refers to a user. Tracking is neither unique nor a declared foreign key. There is no department, holder, route or seen column. |
| `dr_logs` | Auto-increment `id INT` primary key, `id_track VARCHAR(15)`, `sender INT`, `receiver INT`, `date DATETIME` at second precision, `status VARCHAR(25)`, nullable historical context in `temp_department VARCHAR(25)` where populated, and remarks. The secondary index is `(id_track,id)`. Endpoints refer to users. Tracking relates a log to a document only when attribution is reliable. |
| `dr_users` | Auto-increment `id INT` primary key, name fields, `department VARCHAR(25)`, `designation VARCHAR(50)`, `isgroup INT`, `status VARCHAR(25)` and account metadata. A profile department describes the user snapshot. |

The three source tables declare zero foreign keys. Log IDs are distinct and support deterministic same-second ordering together with the timestamp. The checkout writes a title change before its paired send, which corroborates that tie-breaker. A deterministic row order alone cannot resolve a broken custody chain. The handlers configure Asia/Taipei time. The archive preserves raw DATETIME values and v2 converts for presentation.

| Original file and location | Observed behavior |
|---|---|
| `new.php:94,281–285` | Department-based tracking generation, then an open document and a Pending log from author to the selected recipient. |
| `main.php:146,244,358,491,633` | Four transaction-driven work areas and a receive handler. The receive write preserves original sending direction. |
| `view.php:85,176,215,283` | Tracking detail joins document, author and archived endpoint names, and loads logs by tracking without an explicit SQL ordering clause. Opening is a read. Accept writes Received. Incoming offers Accept or Decline, and Receivables offers Forward or Close. |
| `forward.php:74,88,294–303` | Reads tracking and logs, optionally writes Change Title and updates the document title, then writes a new Pending from the actor to the selected recipient. |
| `decline.php:59,75–85` | Decline explicitly returns responsibility to the prior sender. Writes a reversed Declined log. The document stays open and the handler does not insert a new Pending row. |
| `close.php:61,103–111` | Writes a reversed Closed log, then sets the document status to closed by tracking. Duplicate tracking can make the update affect multiple documents. |
| `search.php:160–167`, `main2.php:139,225,313,419`, `main2_i.php:124`, `main2_r.php:131`, `main2_o.php:124` | Tracking, author and title search. Group dashboard and peer drill-down pages use corresponding original predicates. `index.php:117` enters `main.php`, and `main.php:83` branches to the group dashboard. The dated `main_10172023.php` is a separate version and did not supply the active predicates. |

## Exact original menu rules

The active sections join logs to documents by tracking. All four use the same **uncorrelated** date filter. A timestamp qualifies if it is the maximum timestamp for *any* tracking group. Another document's matching timestamp, equal timestamps in one history, and duplicate tracking joins can all admit extra rows.

```sql
FROM dr_logs AS a
LEFT JOIN dr_documents AS b ON a.id_track = b.id_track
WHERE a.date IN (SELECT MAX(date) FROM dr_logs GROUP BY id_track)
-- Incoming, main.php:146
AND a.receiver = :legacy_user AND a.status = 'Pending'
-- Receivables, main.php:244
AND a.receiver = :legacy_user AND a.status <> 'Pending' AND b.status = 'Open'
-- Outgoing, main.php:358
AND a.sender = :legacy_user AND a.status = 'Pending'
-- Released, main.php:491, ordered by descending date with LIMIT 10
AND a.sender = :legacy_user AND a.status <> 'Pending'
AND a.status <> 'Change Title' AND a.status <> 'Closed'
```

Each comment marks an alternative suffix, and `:legacy_user` represents the original current ID. Group summaries add `GROUP BY a.sender` for Incoming and Receivables, or `GROUP BY a.receiver` for Outgoing, using `COUNT(*)` per peer. Drill-down adds the corresponding peer filter and returns qualifying rows. Other counters found in the standard dashboard are rendering counters. The original pages provide no independent Pending or Unseen sidebar counter.

- **Incoming.** The recipient is `dr_logs.receiver`. Its intended queue is unaccepted send legs. Receipt moves a valid item into the separate Receivables list. Forwarding moves responsibility to the next recipient, and declining returns it to the previous sender. The Incoming predicate does not explicitly filter closed documents, so stale Pending rows can leak through its date filter. Receivables explicitly requires an open document, but its broad non-Pending predicate can also admit Declined or Change Title.
- **Outgoing.** The sender is `dr_logs.sender`. An authored initial send and a forwarded send qualify on the same basis. Authorship alone does not qualify. Once a leg is received or declined, the Pending row should leave this queue. Released separately includes qualifying Received and Declined movements by their logged sender. Closed is explicitly excluded from Released. The ungrouped lists show transaction join rows and do not deduplicate documents.
- **Pending.** A Pending log is a send awaiting acceptance, including a forward. An earlier leg is superseded by a valid receipt, reversal or custody transfer. Decline itself does not establish a new Pending leg.
- **Unseen.** No source field or view-time write tracks an unread state. Received confirms acceptance of a transaction by its recipient. Earlier viewing of that assignment, including a Pending assignment, is unknown.

## Transaction inventory and semantics

| Status | Rows | Direction and effect |
|---|---:|---|
| Pending | 26,318 | Author or current responsible actor → new recipient. Opens an outstanding leg and makes the new recipient responsible. |
| Received | 21,363 | Same sender → same recipient as the Pending leg. Acceptance retains the recipient as holder and moves the item out of the unaccepted queues. |
| Declined | 634 | Pending recipient → prior sender. Ends the unaccepted leg and records returned responsibility. The document remains open. No replacement Pending is recorded. |
| Closed | 1,773 | Received holder → prior sender. Terminates custody and outstanding routing when consistent with the document status. The original handler also updates the document to closed. |
| Change Title | 2,391 | Current holder → selected forward destination. Records title history and leaves custody in place until a valid subsequent Pending send. |
| **Total** | **52,479** | These are all distinct source statuses. Historical visibility follows reliably matched participation independently of current custody. |

## Deterministic in-memory reconstruction

The replay used the archive document ID as the unit of work. The source rows and current v2 data were read in explicit read-only transactions. The following queries show the inventory, log relation and association predicates used. Application scopes supplied the live list and dashboard values.

```sql
SELECT status, COUNT(*) FROM docrxzp_pal_db.dr_logs GROUP BY status;
SELECT legacy_state, COUNT(*) FROM documents GROUP BY legacy_state;
SELECT l.id, l.id_track, l.sender, l.receiver, l.status, l.date,
       l.match_status, l.legacy_document_id, d.legacy_document_id AS resolved
FROM legacy_document_logs l
LEFT JOIN legacy_log_resolutions x ON x.legacy_log_id = l.id
LEFT JOIN documents d ON d.id = x.document_id
ORDER BY l.date, l.id;

SELECT a.id, a.legacy_user_id, m.user_id AS historical_v2_user, a.user_id
FROM legacy_record_associations a
JOIN legacy_identity_mappings m ON m.legacy_user_id = a.legacy_user_id
WHERE a.status IN ('confirmed', 'linked') AND a.unlinked_at IS NULL
  AND a.user_id = a.reserved_user_id
  AND a.legacy_user_id = a.reserved_legacy_user_id;
```

1. Attach an explicit reviewed resolution to its operational document's archive ID. Otherwise attach only a reliably matched row with a non-null archive document ID. Keep orphan logs separate. Flag an unresolved duplicate-key row as a competitor only for documents it could affect, using the creation-time floor and tracking collation. The inspection compared this snapshot's tracking strings case-insensitively with trailing spaces trimmed.
2. Replay rows sorted by `(date,id)`. The first Pending must originate with the author. Receipt must match both Pending endpoints. A forward must come from the holder of a received or returned record. Reverse the original Pending endpoints for Declined and assign returned responsibility to the previous sender. Reverse a received leg for Closed and clear the holder. A title change by the current received or returned holder keeps the holder and leg intact.
3. Keep the terminal meaningful row, its ID and endpoints, its preceding assignment and receipt, the source author and status, and the holder's historical ID. Reject pre-creation events, self-transfers, missing endpoints, broken transitions or actions after closure. Keep repeated rows as evidence. A repeated send or receipt that cannot be justified is an exception. A valid tied sequence is allowed. A failed history with a tie goes to the broad uncertain-order bucket even if the tie alone may not explain the failure. An ID/date inversion also goes there. No inversion was found.
4. Apply the primary class order in the next section. The archived document status and terminal state must agree. For valid open states, retain responsibility under the historical identity even if it has no available employee account. Snapshot department and active employee department are different facts. Seen remains unrecorded.

### Mutually exclusive classification

Precedence is competing unresolved attribution, no usable history, uncertain order, other validation failure, document/terminal conflict, then the valid terminal state. An unresolved tracking group with no assigned logs therefore appears only in the ambiguity row.

| Primary class | Originally open | Originally closed | Total |
|---|---:|---:|---:|
| Reliably pending, unaccepted terminal leg | 4,104 | 0 | 4,104 |
| Reliably received, accepted terminal leg | 2,816 | 0 | 2,816 |
| Reliably returned, validated terminal decline | 158 | 0 | 158 |
| Reliably closed, validated terminal closure | 0 | 1,450 | 1,450 |
| Competing unresolved document relationship | 28 | 8 | 36 |
| Missing transaction history | 5 | 0 | 5 |
| Uncertain order, inversion or unsuccessful tied replay | 877 | 137 | 1,014 |
| Conflicting document and terminal routing status | 0 | 474 | 474 |
| Other, invalid time or participant | 8 | 4 | 12 |
| Other, invalid transition without a tie | 148 | 183 | 331 |
| **Total** | **8,144** | **2,256** | **10,400** |

The 7,078 valid open responsibilities comprise 6,920 pending or received legs and 158 returns. The 1,450 closure candidates include all existing 1,426 verified closures and 24 review records. The proposed replay recognizes valid decline-and-resend paths, which the existing importer rejects when it encounters a Declined row. The 1,872 unresolved records include 1,066 originally open and 806 originally closed. No production document status was updated.

| Reconstructed holder | Pending | Received | Returned | Total |
|---|---:|---:|---:|---:|
| Held by a historical identity with an active employee association | 96 | 149 | 0 | 245 |
| Held by a historical identity with no active employee association | 4,008 | 2,667 | 158 | 6,833 |
| **Total responsibilities** | **4,104** | **2,816** | **158** | **7,078** |

The following diagnostics overlap the primary classes. Group identities hold 1,273 responsibilities, and source-inactive identities hold 465. There are 2,296 documents with same-second logs and 671 with a repeated adjacent transition tuple (same timestamp, status, endpoints and temporary department). That diagnostic does not compare remarks. The source has 18 duplicate tracking groups containing 36 documents, 196 ambiguous logs, and three orphan Closed logs (IDs 28264–28266). There are 41 documents without provably associated logs, including all 36 duplicate-group documents and five with no logs at all. No reviewed resolutions exist. In this snapshot each of the 36 duplicate-group documents had a potentially competing row on or after creation. The replay will not quarantine an otherwise valid document merely because a different tracking group, or an earlier incompatible timestamp, has an ambiguity.

### Representative source rows

IDs below are archive IDs. Arrows use legacy identity IDs and give the logged direction.

| Scenario | Evidence and result |
|---|---|
| Initial send | Document 309, log 792 `Pending 20→17`. Holder 17, pending. |
| Initial receipt | Document 6, logs 10 and 12 `7→14`. Holder 14, received. |
| Received and forwarded | Document 156, logs 389/428 `12→11`, then 7640 `Pending 11→12`. Holder 12, pending. |
| Multiple forwards | Document 3 finishes with 1320/1415 `6→14` after several accepted hops. Holder 14, received, without an active association. |
| Declined | Document 72, log 118 `Pending 13→14`, then 890 `Declined 14→13`. Responsibility returns to 13. There is no new Pending. |
| Closed | Document 4 received the leg `12→6` at log 962. Log 33979 `Closed 6→12` and the document's closed flag agree. No holder. |
| Title and equal timestamp | Document 12 has Change Title 5332 then Pending 5333 at 10:12:41. The title row alone leaves holder 1. The send moves custody to 10. A later valid send and receipt return custody to group identity 1, which has no active association. |
| Missing history | Document 310 is open and has no matching log. No holder reconstructed. |
| Duplicate tracking | Documents 2431 and 2832 share a tracking string. Unresolved rows cannot safely assign an outstanding route to either. |
| Failed chain with a tie | Document 29 has a valid same-second title/send pair at 42492/42493 but 43111 sends again without an intervening receipt. The conservative replay leaves it unresolved. |
| Group association | Document 178 ends at log 4214 `Pending 18→89`, so historical group identity 89 holds it. Association 2 resolves the historical holder to current employee 96. |
| Status conflict | Document 1 is marked closed but ends with a Received log, without a matching closure. It stays unresolved. |

## Association and department resolution

| Evidence | Meaning in continuation |
|---|---|
| `legacy_users.id` | Original participant and responsibility key. It is the ID used by archive author, sender and receiver. |
| `legacy_identity_mappings.legacy_user_id → user_id` | Historical operational crosswalk, used for the v2 permanent ownership reference. There are 85 unverified and nine group mappings. All 94 mapped user accounts are disabled in this database snapshot. |
| `legacy_record_associations` | An active reserved `confirmed` or `linked` association maps the historical identity to a current account. Both reservation columns are unique. The current user still must be active and pass the existing authenticated employee and profile checks. |
| `users.department_id → departments.id` | Current profile department. Used to validate new operational actions in today's organization. |
| `legacy_users.department` | Last available legacy profile department. All 94 are populated across nine codes. All 94 mapped operational placeholder codes agree with the archive. Clyde's sole active association has ISD on both sides. There is no verified department change in the active-association sample. |

The 52,479 transaction rows have no populated `temp_department`. `dr_documents` has no separate department field. An original author department rendered by either application is a profile join. It cannot establish a sender's or receiver's department at the time of a leg. Display the archive department as a snapshot and the current active employee department as current. Capture actual current department values on new actions. A native route requires valid department FKs, so avoid populating reconstructed historical endpoints with guessed departments.

Under the approved login rule, an available identity plus confirmation supplies an active association and historical read access for both group and individual accounts. A projected assignment should authorize actions only when its current historical holder matches that employee's active reservation and its evidence supports the requested transition. Authorship, prior participation and open status alone carry no action permission. The existing conflict service continues to block and notify on occupied identities.

Keep unresolved or inactive participants' responsibilities under their original historical IDs and surface them to the existing administrator monitoring. A linked employee gets their historical queue on the next request. Unlink, switch or administrator reset releases the person's projected queue access while the responsibility stays on the historical ID. A reset still clears the profile and keeps the operational user and Google binding. Group classification remains descriptive. A source-inactive flag alone cannot establish present eligibility. Require the current account to be active before it can act. Native assignments created by actual v2 actions stay with their native recipient after any later unlink or switch.

## Current v2 routing and list behavior

| Area | Current implementation |
|---|---|
| Schema and holder | `documents.current_route_id` is a unique FK pointer. `document_routes` stores the document and native sender/recipient user and department FKs, status and assignment timestamps, including nullable `seen_at`. `document_events` captures the actual actor, type, route, context, remarks and time. Its route FK is nullable. `document_numbers` reserves numbers for native creations. Imported documents keep a unique `legacy_document_id` and the original tracking string separately from the operational alias. |
| Archive | `legacy_documents` and `legacy_document_logs` retain original IDs, names through archive joins, statuses and dates. The log has an archive FK and match state. `legacy_log_resolutions` has one row per log and points to an operational document. These tables do not create current routing by themselves. |
| Incoming, Pending and Unseen | `Document::assignedTo` requires a non-review document and a current native route addressed to the current user with `pending` or `received` status. Pending adds `pending`. Unseen adds null `seen_at`. A received native assignment can remain in Incoming and Unseen. Legacy's Incoming excluded Received. |
| Outgoing and Completed | Outgoing uses current authorship, mapped historical authorship on a migrated document, or current native sender on a continued document, excluding review. It can include authored documents regardless of whether a current Pending leg exists. Completed counts qualifying closed documents by creator or current recipient. Neither is the original transaction-driven Outgoing or Released query. |
| Sidebar, dashboard and scopes | Sidebar uses `DocumentOverview::forUser`, the employee dashboard uses the same counts, and Historical Records dashboard counts use original open/closed status for visible migrated documents. Admin dashboard evaluates organization-wide route and review counts. Lists use `DocumentController::index`, separate SQL conditions and pagination. List/counter parity should be verified with shared predicates in the continuation phase, especially on actionless or continued rows. |
| Details and actions | Details join the current route for holder and destination department and show status from that route or the legacy state. Review is read-only and directly visible where historical participation allows it. Tracking combines reliably related archive logs with native events. Receive or decline requires the direct current pending recipient. Forward or close requires the direct current received recipient. The update transaction locks the document and checks the submitted route ID. A qualifying native recipient opening its detail records a seen timestamp and event. |
| Importer and review | `LegacyOperationalImporter` currently verifies closure using `LegacyRoutingEvidence`, leaves open documents in review and creates no routes. `LegacyMigrationReview::resolve` can publish a native route from selected terminal evidence. It currently requires verified and active mappings and confirmed current departments for live continuation, so it cannot represent today's unlinked or group responsibility. A normal historical link does not invoke it. |

Implementation sources are [Document](../app/Models/Document.php), [User](../app/Models/User.php), [DocumentPolicy](../app/Policies/DocumentPolicy.php), [DocumentWorkflow](../app/Services/DocumentWorkflow.php), [LegacyRecordLinks](../app/Services/LegacyRecordLinks.php), [LegacyMigrationReview](../app/Services/LegacyMigrationReview.php), [LegacyOperationalImporter](../app/Services/LegacyOperationalImporter.php), [LegacyRoutingEvidence](../app/Services/LegacyRoutingEvidence.php), [DocumentOverview](../app/Support/DocumentOverview.php), [DocumentController](../app/Http/Controllers/DocumentController.php), [routes](../routes/web.php), [dashboard](../resources/views/dashboard/document-overview.blade.php), [sidebar](../resources/views/layouts/docroute.blade.php) and [detail](../resources/views/documents/show.blade.php).

## Clyde Drilon and proposed menus

The current association is **2**, status **confirmed**, for employee **96**, original identity **89**, and historical operational user **87**. The original classification is group. The read-only archive projection returned 4 authored records, 39 distinct sent and 288 distinct received, deduplicated to 292, with 270 originally open and 22 originally closed. There are 275 v2 review rows. Log counts are 61 as sender and 481 as receiver, of which 541 are matched and one is unresolved (log 16758). Current actionable count is zero.

The proposed classification of the 292 is 102 pending, 151 received, 18 reliably closed, 13 uncertain and 8 other invalid transitions. Only **96 of the 102 pending** and **149 of the 151 received** are currently held by identity 89. Prior sender or receiver participation in the other records still carries historical read access.

As a cross-check, running the original predicates against the source for identity 89 returned 102 Incoming transaction join rows representing 101 distinct tracking strings, 153 Receivables rows representing 152 distinct strings, two Outgoing rows, and two Released rows before applying the ten-row limit. That literal result carries the original date-filter and join defects. It is distinct from validated custody.

| Menu | Current | Projected with the recommended definitions |
|---|---:|---:|
| Incoming | 0 | **245**. Keep the v2 combined work queue for validated pending, received and returned responsibility, with badges or filters so the original distinction is explicit. Clyde has no terminal returns. |
| Outgoing | 0 | **2**. Keep native scope, and include historical outstanding Pending sends by the applicable historical sender, whether initial or forwarded. Keep historical authorship and completed sends in the broad lists. |
| Pending | 0 | **96**. Pending to the historical holder only. Received and returns do not qualify. |
| Unseen | 0 | **0 imported contributions** under the proposed initialization policy. Genuine original unread count is unknown. |
| All Documents | 292 | **292**. Preserve the current native/historical union. |
| Historical Records | 292 | **292**. Preserve archived ownership, details and timelines. |

Document 178 is Incoming and Pending through leg 4214. Document 6654 is Incoming but not Pending after the matching receipt 36336. Documents 7368 and 7369 are Outgoing. In document 7368, log 40225 accepts the previous leg and 40228 forwards from identity 89 to original identity 87. Original identity 87 in that log is a different key from historical **operational** user ID 87. One additional accepted leg sent by identity 89 belongs to another holder and does not qualify for Outgoing. The appendix gives all qualifying archive IDs.

Initialize imported assignment read state to **unknown**, outside Unseen. Subject to owner approval, initialize Unseen only from an explicit new v2 delivery event, with a normal recipient view clearing it. A pre-existing received record gives evidence of acceptance and no evidence of when it was viewed. Avoid converting an unknown archive read state into a fake date or a mass unread queue.

## Architecture comparison and recommendation

| Approach | Accuracy and integrity | Continuity, switches and unlinked identities | Performance, compatibility and audit |
|---|---|---|---|
| A. Reconstruct native current routes | One native pointer is simple, but endpoints and non-null department FKs require representing unknown history as if it were verified. Initial routes could look like newly performed actions. | Current code cannot assign an active employee for 6,833 responsibilities. Using placeholder assignees would require native reassignment when claims change. | Native counters can be reused. Would require bulk native writes, careful deduplication and provenance and substantial adaptations for placeholders. |
| B. Historical routing projection | Keeps evidence, original holder and unknown attributes intact. Pure on-request replay orders and validates too much history repeatedly. | Supports linked, unlinked and changed associations naturally. A checked conversion on the first new action is needed to enter native workflow. | Good auditability. Precomputation and a native/projected query union are needed for responsive counters and pagination. |
| C. Hybrid continuation | Persist validated historical responsibilities and their evidence separately, keep unresolved records in review, and leave already-native assignments authoritative. | Preserves historical holders without a Google account. Projected access follows the active reservation. Convert atomically when a genuine native action needs a route, or record a real projected return when the previous historical holder cannot receive a native route. | Predictable indexed queues and shared counters. Slightly more state than bulk native routes, but no fabricated departmental assignments or forced association changes. |

**Recommend C, using a materialized historical projection and lazy native continuation.** Seed one deterministic responsibility per reliably open migrated document. Keep a stable anchor to the historical sender, holder and terminal evidence IDs. Keep already-native assignments authoritative and suppress their seeded projections from live queues. An inactive or unlinked holder keeps a responsibility in administrator monitoring. It is never reassigned merely because an employee links, unlinks or switches.

### First new action

- **Receive.** Check that the projected state is Pending and the authenticated user holds the active historical reservation. Record the real receipt once. Publish a native current assignment when valid native endpoints and departments can be represented. If the historical sender cannot be represented, advance the projection to received with a new receipt event and continue into native routing on the next forward. Preserve the historical sender and sent time in the archive. This permits receipt even when the previous sender has never linked.
- **Forward.** Check received or explicitly returned responsibility. Validate the new destination using the current workflow, create the native route with the actual actor as sender, and preserve the archived prefix. Record only the new forward and any new title change.
- **Decline.** Check pending responsibility and record the employee's actual decline and reason. Return to the preceding historical identity. If that identity cannot accept a native return, retain the returned obligation in the projection and append the actual decline event with document/projection provenance. The event schema permits a null route. This avoids assigning an open native route to a disabled placeholder.
- **Close.** After a permitted action on received or explicitly returned responsibility, record actual closure and remove the outstanding item. Preserve the archived closed flag as source evidence. Already-closed archive records remain read-only. Define returned-item Forward and Close explicitly during implementation to match the original Receivables behavior without manufacturing a receipt.
- **View tracking.** Continue merging the preserved archive with new, actor-attributed v2 events. Use current scope to decide whether details are visible. Only a real v2 read event under the chosen seen policy can establish a v2 seen timestamp.

All new action paths should lock the document, its projection and relevant active association generation consistently with switching and reset. Recheck holder, status and version inside the transaction. Mark the projection consumed when the native assignment is created, and record evidence and actual actor separately from legacy timestamps. A repeated or stale request must fail cleanly without duplicate routes, events or numbers. Existing native policy and ownership remain authoritative. A historical pending flag never suffices to bypass the holder check or current destination validation.

## Performance and implementation scope

Read-only `EXPLAIN` used `idx_dr_logs_tracking_id` for the selected source tracking timeline (estimated nine rows), `legacy_logs_document_timeline` on `(legacy_document_id,date,id)` for an archive timeline (estimated two rows), and the unique reservation index for holder resolution (one row, constant lookup). V2 also has a unique archive-document crosswalk, a reviewed-log lookup by document ID, and native indexes on recipient/status and route document ID. The source menu's uncorrelated maximum-date subquery is unsuitable for a repeated work-list query.

Replay by bounded archive-ID batches once and on explicit evidence changes. Persist a unique projection FK per document, with evidence references, holder and sender legacy IDs, state, resolution/version and nullable verified historical department context. Start with `(holder_legacy_user_id,state,document_id)` for Incoming and Pending and `(sender_legacy_user_id,state,document_id)` for Outgoing. Retain exact and alias tracking indexes. Measure combined search, sorting and pagination before adding optional indexes. Compare query plans using real aggregate sizes in an isolated rehearsal. Avoid global log replay, automatic reassignment, or notification polling to refresh counts on a page request.

**Mandatory consolidated phase**

1. Extend `LegacyRoutingEvidence` or add a dedicated replay service and idempotent Artisan command. Add a projection migration with unique document, evidence and holder references. Read existing `legacy_log_resolutions`, preserve all archive rows and record unresolved reasons. Keep `LegacyOperationalImporter` compatible with the pinned archive without reimporting it.
2. Integrate shared native/projected scopes in `Document.php`, `DocumentOverview.php`, `DocumentController.php`, both dashboard controllers as applicable, and the document and sidebar Blade views. Use the same predicate for unfiltered list and badge counts. Deduplicate by document ID and show original versus current departments and reliable holder state.
3. Add a checked projected continuation entry point alongside `DocumentWorkflow.php`, `DocumentPolicy.php` and `routes/web.php`. Keep the native route checks and append only new events with original log provenance. Use `LegacyRecordLinks.php` and the conflict/reset services to recheck the current generation. Extend `LegacyMigrationReview.php` for adjudicated evidence and exceptional cases, retaining its administrator boundaries without adding employee approval screens.
4. Rehearse counts, transaction replay and rollback in isolation. Cover title ties, duplicate logs, returns to unlinked users, group and individual confirmation, receipt and native hand-off, inactive users, unlink/switch/reset races, existing closed records, and exact counter/list parity. Review the initial Unseen rule before publishing projected queues.

**Optional improvements** include richer reporting of unresolved reasons, a supervisor filter for source-inactive holders, and faster search indexes if measured plans justify them. No owner choice is needed to preserve the current association rule. Owner decisions remain on the Unseen initialization and the handling of genuinely uncertain responsibility. The 7,078 figure measures validated historical responsibility under this conservative replay, not the number of native routes deployable through the existing review handler.

No application code, source or v2 database records, schemas, assignments, events, employee associations, ownership, groups or document numbers were modified. No live HTTP route was invoked. Temporary replay code ran outside the workspace in read-only transactions. Nothing was committed or pushed.

## Appendix. Clyde's projected queue by archive document ID

**Pending (96)**

```text
178, 388, 495, 730, 864, 984, 1269, 1465, 1466, 1729, 1912, 1959, 2271, 2317, 2407
2526, 2580, 2688, 2732, 3141, 3324, 3374, 3417, 3464, 3465, 3479, 3595, 3596, 3597, 3754
3828, 3858, 4041, 4756, 4767, 4839, 5156, 5157, 5245, 5424, 5453, 5455, 5490, 5512, 5575
5618, 5739, 5775, 5811, 5954, 6003, 6014, 6024, 6048, 6049, 6068, 6083, 6104, 6125, 6126
6127, 6129, 6191, 6193, 6194, 6195, 6198, 6280, 6282, 6341, 6365, 6366, 6429, 6471, 7943
8232, 9533, 9949, 9950, 10371, 10372, 10373, 10374, 10375, 10376, 10377, 10378, 10379, 10383, 10387
10392, 10395, 10396, 10397, 10398, 10399
```

**Received (149)**

```text
6654, 6704, 6716, 6724, 6773, 6808, 7189, 7307, 7438, 7442, 7576, 7647, 7702, 7709, 7737
7752, 7754, 7767, 7798, 7868, 7870, 7945, 7951, 8024, 8045, 8073, 8078, 8108, 8156, 8191
8228, 8267, 8278, 8299, 8331, 8355, 8374, 8410, 8418, 8420, 8448, 8509, 8540, 8545, 8559
8596, 8597, 8598, 8599, 8632, 8679, 8692, 8693, 8709, 8725, 8738, 8759, 8774, 8781, 8801
8802, 8803, 8809, 8820, 8859, 8860, 8865, 8875, 8876, 8877, 8878, 8966, 9021, 9034, 9084
9093, 9201, 9202, 9204, 9273, 9285, 9291, 9339, 9383, 9384, 9386, 9437, 9438, 9439, 9506
9541, 9543, 9628, 9634, 9643, 9644, 9645, 9706, 9707, 9736, 9738, 9739, 9740, 9751, 9754
9755, 9756, 9768, 9769, 9770, 9782, 9786, 9789, 9849, 9941, 9963, 9977, 9994, 10000, 10002
10029, 10070, 10115, 10125, 10163, 10173, 10195, 10209, 10216, 10228, 10264, 10283, 10312, 10324, 10341
10354, 10356, 10357, 10359, 10360, 10361, 10362, 10364, 10365, 10366, 10367, 10368, 10369, 10370
```

**Outgoing (2)**

```text
7368, 7369
```

