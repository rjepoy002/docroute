# Legacy historical document visibility inspection

December 3, 2026

**PASS for the inspection.** The current association and all 292 traceable documents were found. The live policy permits user 96 to view zero of them. The empty list is consistent with the current code. No corrective changes were applied.

## Root cause and live association

| Item | Verified result |
|---|---|
| Current operational user | 96, active employee, complete profile, verified email and Google binding |
| Structured profile | Clyde G. Drilon, HR Assistant, department 6 (ISD) |
| Active association | ID 2, current user 96, historical identity 89, status `confirmed`, no unlink timestamp |
| Active reservations | Current user 96 and legacy identity 89, both match the association |
| Prior Leobert Cabanting association | ID 1, legacy identity 9, status `unconfirmed`, unlink timestamp recorded and both reservations null |
| Historical mapping | Legacy ID 89 → historical operational user 87, mapping state `group`, archive `isgroup = 1` |
| Historical access state | No separate authorization flag. `confirmed` carries no historical access. The read query requires `linked` |
| Live reproduction | Historical alias resolved to null. All Documents, Recent Documents, and all five personal counters returned zero. Direct `DocumentPolicy::view` calls allowed zero of the 292 operational rows |

The primary cause is **D, self-confirmed authorization**. `LegacyRecordLinks::historicalUser` filters by the current user's reservation and `status = 'linked'`. ID 2 is persisted and exclusive but only `confirmed`. The app deliberately uses both statuses for Connected Accounts. [Association and access predicates](../app/Services/LegacyRecordLinks.php#L24)

There are additional independent limits. **F** excludes all 275 review rows from employee read access, including all four documents authored by identity 89. **G, H and I** restrict employee queries to current or authorized historical authorship and native route records. They never use archive log participants to authorize access or count assignments. The other 17 documents are verified closed, all authored by other identities, with no operational routes. Even an independently authorized alias for user 87 would therefore expose none of these 292 under today’s predicates. **E** matters when issuing authorization: group self-confirmations stay `confirmed`, and the previous authorized-relink path requires an individual identity. There is no independent group predicate in the document read query. **A, B and C** are ruled out for the traceable set. **J** was not needed to reproduce the empty result with a fresh database query. Already rendered browser content was outside this inspection. The combined diagnosis is **K**. [Access scope](../app/Models/Document.php#L40) · [Policy](../app/Policies/DocumentPolicy.php#L20) · [Counters](../app/Support/DocumentOverview.php#L13)

## Identity and data relationships

```text
Verified Google subject → users.id 96
                            │
                            └→ legacy_record_associations.id 2
                               user_id/reserved_user_id = 96
                               legacy_user_id/reserved_legacy_user_id = 89
                               status = confirmed → historical access query stops
                                             │
                     legacy_identity_mappings.legacy_user_id = 89
                                 ├→ legacy_users.id 89
                                 │   ├← legacy_documents.author
                                 │   └← legacy_document_logs.sender / receiver
                                 └→ users.id 87
                                     └← documents.created_by / document_routes user FKs

legacy_documents.id ← documents.legacy_document_id
legacy_document_logs.legacy_document_id → archive document when uniquely matched
legacy_log_resolutions.document_id → operational document for a reviewed association
documents.current_route_id → operational document_routes.id
```

Reservation and identity FKs reference operational users and the legacy mapping. The nullable unique reservation indexes make the association exclusive in both directions. Exclusivity supplies no evidence of historical ownership. Archive author, sender and receiver use **89**. The four operational authors use **87**. The current account uses **96** and has no authored operational rows. Historical logs preserve original identifiers and are never reinterpreted as operational participant IDs. `Document::creator`, `currentRoute`, `routes` and `events` represent the native relations. [Document relations](../app/Models/Document.php#L20) · [Operational mapping and import](../app/Services/LegacyOperationalImporter.php#L89)

## Historical counts and diagnostic table

Historical document counts below use proven document associations. Sender and receiver document sets overlap. All four authored records also appear in participation, so the combined set is 292. The receiver set includes one ambiguous log on a tracking number shared by two archive documents. Neither possible association was inferred. There were no orphan logs for this identity and no approved override for the ambiguous log.

| Record category | Historical count | Operational count | Authorized count | Displayed count | Reason for exclusion |
|---|---:|---:|---:|---:|---|
| Authored documents | 4 | 4 mapped to user 87 | 0 | 0 | No authorized alias, and all four are review rows |
| Distinct sender documents | 39 from 61 logs | 39 document rows, 0 native sender routes | 0 | 0 | Archive sender evidence supplies no current access |
| Distinct receiver documents | 288 from 481 logs, with 1 unresolved log excluded | 288 document rows, 0 native receiver routes | 0 | 0 | Archive receiver evidence supplies no current access |
| Distinct documents with any participation | 292 | 292 | 0 | 0 | Proven archive participants are not in the read scope |
| Distinct authored or participating documents | 292 | 292 | 0 | 0 | Same set after deduplication |
| Historical open documents within the proven set | 270 | 270, all review | 0 | 0 | Original open status is not an operational assignment |
| Historical closed documents within the proven set | 22 | 22, including 17 closed and 5 review | 0 | 0 | Review gate and absent authorized author/route relationship |
| Migration-review documents | 275 of the proven set | 275 | 0 | 0 | Employee visibility excludes review rows outright |
| Historical transaction logs involving ID 89 | 542, including 541 matched and 1 ambiguous | 541 attachable archived logs, 0 native events | 0 | 0 | Timeline access follows document policy |
| Current actionable documents | Not applicable to historical logs | 0 | 0 | 0 | No current route assignments |

Sender statuses in source and archive agree: Pending 21, Received 21, Declined 2, Closed 17. Receiver statuses agree: Pending 290, Received 189, Closed 2. Those are log rows. No explicit forwarding or Change Title row involves this ID in the checked sets. A later Pending entry can represent a forward, and the status totals alone cannot separate it from an initial send.

Across the database there are 10,400 migrated documents, 1,426 with operational state `closed`, 8,974 with state `review`, zero native route rows and zero native events. The nine archived group identities span four departments. Eight are For Approval and one Inactive, all mapped as `group`. Together they authored 1,371 documents and appear on 7,968 sender and 9,807 receiver log rows. One has a current self-confirmed association. The aggregate activity and classification do not establish which documents were acted on personally versus in a shared capacity.

## Dashboard and list behavior

The employee [Dashboard](../app/Http/Controllers/DashboardController.php) uses [DocumentOverview](../app/Support/DocumentOverview.php#L13). There is no separate employee Total, My Documents, Received or Closed counter. Incoming, Pending and Unseen match the direct current recipient ID and route state. Outgoing counts direct authorship, direct current sender on a continued record, and authorized historical authorship. Completed counts closed work for the direct or authorized historical author/current recipient, once per document. All exclude review. Recent Documents uses the broader visible participant scope and returns the latest five. The [administrator dashboard](../app/Http/Controllers/Admin/DashboardController.php#L15) has organization-wide totals, includes review as its own category, and counts open operational routes rather than raw legacy open statuses.

| Actual page | Scope and additional filters |
|---|---|
| All Documents | `DocumentController::index` starts with `visibleTo`. Employees need current authorship, any native route participation, or an authorized historical alias with those relationships on a migrated document. Review rows are hidden. Active admins can monitor the organization. |
| Incoming | Adds direct current `to_user_id` in pending or received. The historical alias cannot create an assignment. |
| Pending and Unseen | Use Incoming as the base and add pending status or null seen timestamp, respectively. |
| Outgoing | Adds current author, authorized historical author, or the direct current sender of a continued route. Review stays excluded. General historical sender participation does not make a document Outgoing. |
| Search, Received and Closed filters | Use the same list route and visibility scope. Search matches operational/original tracking number, title and current or archived author names. Received checks current route status. Closed checks current route or legacy closed state. Review as a filter cannot recover employee-hidden records. There are no standalone Received, Closed or My Documents routes. |

All ordinary lists paginate 15 per page sorted by activity then ID. Optional department filtering uses current receiver department or the original author's department code. It never grants access through the user's department or the archive participant's department. Optional dates narrow creation time in Manila. No optional filter explains this case because the unfiltered scope is already empty. [Listing implementation](../app/Http/Controllers/DocumentController.php#L24) · [Route inventory](../routes/web.php#L27)

## Details, timelines, actions and consistency

`DocumentWorkflow::view` authorizes detail access before returning the record. The policy uses the same `visibleTo` scope for employees, and detail GETs on protected history cannot bypass it. An authorized legacy document can show a timeline without a current route. The detail controller merges native events with logs selected by the archived document ID or reviewed override, ordered by time with stable underlying log order. Archive logs join legacy names by sender and receiver. The admin Legacy Documents archive can show unmatched/shared history separately. Incoming and Outgoing are lists, not alternate timeline endpoints. No separate document JSON API, AJAX history endpoint, export or download route was registered. [Detail workflow](../app/Services/DocumentWorkflow.php#L91) · [Timeline composition](../app/Http/Controllers/DocumentController.php#L108) · [Archive lookup](../app/Services/LegacyMigrationReview.php#L22) · [Admin archive](../app/Http/Controllers/Admin/LegacyDocumentController.php#L66)

For an active complete employee, the broad All Documents list and detail policy agree. A valid detail can still be absent from a narrower folder or counter. In the isolated fixture an authorized alias could view a historical sender's native-route document through All Documents and detail, while Completed did not count it because the alias was neither author nor current recipient. This is a scope difference. Admin archive access is a separate administrative boundary. The action policy requires the direct current recipient and pending status for receive/decline, or received status for forward/close. The locked workflow checks the submitted route ID. A historical alias supplies no action authority. Action-policy predicates do not themselves check `legacy_state`, so the invariant that review rows have no actionable current route matters. There are no live routes, and review authorization and route resolution are separate. [Action predicate](../app/Policies/DocumentPolicy.php#L25) · [Transition workflow](../app/Services/DocumentWorkflow.php#L35) · [Review resolution](../app/Services/LegacyMigrationReview.php#L103)

## Switching, reset and isolated results

Self-service unlink clears both reservations and ends the generation, leaving the current account and document ownership intact. Subsequent requests have no alias from that generation. The new self-confirmed generation is recognized in Connected Accounts but supplies no alias to the dashboard or document scope. Admin reset releases the same reservations, clears profile fields and increments the revision that invalidates old match tokens. Active account middleware refreshes the database user and blocks protected HTML and JSON requests when the reset profile is incomplete. The visibility subquery is read from the database on each document request, and protected document/dashboard responses use private no-store. A page already rendered in another tab can still contain data that was previously delivered. It cannot authorize a fresh protected request. Current route dependencies block unsafe removal, and the association transaction never rewrites ownership or routes. Unique reservations, conflict deduplication, administrative resolution and profile reset are separate from document authorization. [Unlink and reset](../app/Services/LegacyRecordLinks.php#L179) · [Current-session enforcement](../app/Http/Middleware/EnsureAccountIsActive.php#L14)

| Isolated synthetic scenario | Expected and observed |
|---|---|
| No association, self-confirmed individual, self-confirmed group | No historical list, detail or counter access in all three cases |
| Independently authorized individual | Authored, native sender and native receiver documents visible. Archive-log-only and review documents remained forbidden |
| Search, timeline and dashboard | Authorized sender document appeared in search and rendered the archived timeline. Completed counted only the closed author/current receiver fixtures. Closed recipient history did not become Incoming |
| Switching, unlinking and administrator reset | Existing regression fixtures passed for association-derived permission removal, retained independent access and ownership, profile completion enforcement and stale action rejection |
| Active route protection and archive review | Existing regression fixtures passed for blocked unsafe unlink, admin-only review and isolated archive history |

A temporary external PHPUnit probe passed **1 test with 39 assertions**. The complete unchanged guarded in-memory suite passed **153 tests with 1,256 assertions**. All fixture writes were isolated. No live document detail requests were used because normal detail reads can produce seen events. The direct live policy was evaluated read-only for all 292 documents instead.

## Future implementation

Keep the association layer responsible for discovery, reservations, switching and conflict history. Add a distinct historical read-entitlement layer keyed to the current user and the verified identity or approved document scope. A common query should authorize lists, search, detail, timelines and historical counters using deduplicated authorship and verified archive participation. Treat review visibility as its own explicit read permission if adopted, with neutral labels and no active holder or actionable counter. Keep the existing direct-recipient, current-route, review and lock rules for operational actions. An entitlement must never create a route or change document ownership.

The code recognizes the existing independently authorized `linked` status and audited legacy identity review and routing resolutions. There is no verified individual ownership or group delegation evidence for Clyde's association. Google proves control of the current sign-in identity. A name match, group display name, and exclusive reservation do not establish entitlement. Without authoritative data, the least disruptive option is a scoped exception review for historical access, such as a verified employee crosswalk plus group delegation or per-document authorization. It can be administered separately without adding approval to ordinary self-service linking. Keep ambiguous rows excluded until resolved.

Likely future touchpoints include `LegacyRecordLinks`, a dedicated historical entitlement/query service, `Document`, `DocumentPolicy`, `DocumentOverview`, `DocumentController`, and the document views. A new privilege table could store user, historical identity or document, scope, evidence, authorizer, expiry and revocation. Existing uniquely associated logs already support participant projections. Add indexes only after query-plan validation. No schema change is proposed for operational routes solely to make history visible. Reconcile source statuses independently from operational statuses.

No browser session or external identity directory was accessed. No live records, schema, grants, associations, classifications or application code were changed. The only repository deliverable is this report.
