# Status-aware bulk document routing

## Existing flow and root cause

The Incoming list used BulkDocumentRouting to expose only Receive and Decline. Current assignments without either permission were dropped before the checkbox rendered. Historical projections were selectable only if they offered Receive. The individual action policy and historical continuation already supported additional transitions.

The implementation follows DocumentController, DocumentPolicy, DocumentWorkflow, BulkDocumentRouting, the individual and bulk form requests, the individual routing dialogs, and the existing destination directory. It also uses the existing assignment snapshots, result flash data, validated list return URLs, and list navigation behavior.

## Eligibility

| Assignment | Required ownership and state | Available bulk actions |
| --- | --- | --- |
| Current native or continued historical | Current recipient, pending | Receive. Decline also requires an available previous sender in an active department and an actor with a department. |
| Current native or continued historical | Current recipient, received | Close. Forward also requires the actor to belong to an active department. |
| Historical projection | Linked holder, pending | Receive and Decline. |
| Historical projection | Linked holder, received or returned | Close. Forward also requires the actor to belong to an active department. |
| Current forwarded, declined or closed assignment, closed or unresolved projection, unowned assignment, or review-held current assignment | Existing workflow rejects the action | None. A new current pending assignment created by forwarding or returning is evaluated through the pending rules. |

Existing authentication, account activity and profile requirements apply throughout. The Incoming queue determines which rows reach the selection builder. A displayed status alone never grants a routing action.

## Interface and routes

Selection metadata carries an assignment snapshot and its allowed actions. The toolbar intersects those actions across the full selection. Current-page select-all, its indeterminate state, Clear selection, selected-row styling and navigation clearing are retained. Mixed selections with an empty intersection display an explanation with no routing buttons.

| Method and path | Laravel route name |
| --- | --- |
| POST /documents/bulk-receive | documents.bulk-receive |
| POST /documents/bulk-decline | documents.bulk-decline |
| POST /documents/bulk-forward | documents.bulk-forward |
| POST /documents/bulk-close | documents.bulk-close |

Forward previews the count, titles and tracking numbers. The department dropdown filters the active-recipient directory, and the recipient search filters by name. Every eligible assignment uses the same destination and remarks. Both individual and bulk Forward use the same department and recipient validation rules. The workflow then checks that destination again while processing each document. The current workflow applies the same recipient rules to every authorized assignment, so the common destination directory is the existing active-recipient directory. The modal blocks confirmation if no eligible recipient can be selected.

Close previews the same document details and applies common remarks. The original release matched the individual Close rules at the time. [Optional closing remarks](optional-closing-remarks.md) documents the current behavior for all assignments. Both dialogs lock their submission controls and show a processing indicator until the request returns or navigation starts.

## Transactions, results and compatibility

The bulk request validates the route-selected action's input, source and snapshot token format, distinct document identities, batch size and action-specific fields. Authentication, account verification, profile completion and CSRF run through the existing middleware. The server resolves the source and records independently of the displayed selection flags.

Each item delegates to DocumentWorkflow. For current assignments, the workflow locks the document and current route, verifies the snapshot and authorizes against current state. Historical continuation locks the projection and verifies its version, linked account and holder before applying the existing transition. Forward creates a separate assignment and event for every document. Close uses the existing close timestamp and event for current routes, and the existing state change and timestamped event for projections. Both retain the individual audit trail. Assignment creation and history recording roll back together. There is no batch-wide transaction.

A replay or competing action can only succeed while its snapshot and workflow state still permit it. Historical publication and continuation keep their original archived IDs, tracking history and linked ownership. The source legacy database is untouched. The individual routing workflow currently delivers incoming assignments through the list and unseen badge. It has no separate Forward or Close notification dispatch to extend.

An item with changed state or authorization is counted as skipped. Unexpected failures are rolled back and counted separately. Tracking numbers and safe issue descriptions appear only for records the user still has permission to view. Only failed items whose snapshots still match and whose action remains eligible are reselected. Reloading Incoming updates the results, list and sidebar counts. The endpoints and return URLs are generated by Laravel. Existing validated search, filters, sorting, page size, pagination correction and scroll restoration continue to apply.

Selecting rows or opening either modal leaves seen state unchanged. Forward and Close retain their individual workflow behavior and the sidebar continues to show only a nonzero Incoming unseen count. The unseen row indicators and Historical Records navigation remain in place.

## Files

| Scope | Files |
| --- | --- |
| Backend | app/Http/Controllers/DocumentController.php, app/Http/Requests/Documents/BulkDocumentActionRequest.php, app/Http/Requests/Documents/SendDocumentRequest.php, app/Services/BulkDocumentRouting.php, routes/web.php |
| List and dialogs | resources/views/documents/bulk-actions.blade.php, resources/views/documents/list-table.blade.php, resources/js/document-bulk-actions.js, resources/js/document-list.js |
| Laravel regression coverage | tests/Feature/BulkDocumentRoutingTest.php, tests/Feature/DeploymentBasePathTest.php, tests/Feature/LegacyRoutingContinuationTest.php |
| Report | docs/status-aware-bulk-document-routing.md |

## Verification

- Complete Laravel suite on isolated in-memory SQLite. 204 tests passed with 2,508 assertions, including 26 focused routing, historical continuation and deployment tests.
- Production assets built successfully with npm run build.
- Disposable MariaDB 10.4.32 database. Two separate workers contended for the same locked document in Forward/Forward, Close/Close, and Close/Forward scenarios. Each produced one success, one skip, one terminal event and only the expected assignment count.
- Microsoft Edge at 1440 ? 900 and 390 ? 844. Verified page selection, indeterminate state, action intersection, document previews, recipient search, empty destinations, modal fit and unchanged unseen counts while selecting. Submitted Forward and Close at the mobile viewport and confirmed results, list refresh, search preservation and scroll restoration after Forward. Laravel deployment tests separately covered both mounted and domain-root URLs. The browser run used the root deployment's session cookie path.

No application migration or schema change was needed. The browser and MariaDB concurrency checks used temporary synthetic fixtures. The browser check covers Edge at the tested viewport sizes.
