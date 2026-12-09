# Incoming document bulk processing

## Existing implementation

The document categories share one list view, paginator, and client-side navigation handler. Incoming combines native assignments with reconstructed historical assignments. Individual actions use `DocumentWorkflow::transition` for active operational routes and `DocumentWorkflow::continueHistorical` for projected assignments. Those methods already lock and revalidate assignments, own the transaction boundaries, and write routing events. The sidebar recalculates authorized counts when the list reloads.

## Changes

- Removed the redundant Create document button from all six shared lists. Authorized users can still open Create Document from the sidebar, and the creation form retains its Send Document button.
- Added Incoming-only checkboxes before the No. column. Select-all acts on eligible rows on the current page and supports an indeterminate state. The mobile card layout has an equivalent select-all control. Checkbox clicks leave the user on the list without triggering the tracking-page seen logic.
- The contextual toolbar shows the selection count, Clear selection, and the available Receive and Decline actions. If any selected document is ineligible for an action, the whole action is disabled. The confirmation dialog previews every selected title and tracking number. Bulk Decline uses one required reason and keeps it in the dialog if validation fails.
- Selection clears when the list begins navigation or when the search input changes. A restored browser page clears its previous selections. After a batch, only a failed item that is still visible and eligible for the attempted action can be selected again automatically.

## Endpoints and safeguards

| Route | Purpose |
|---|---|
| `POST /documents/bulk-receive` | Receive the selected assignments |
| `POST /documents/bulk-decline` | Decline the selected assignments using a shared reason |

Both endpoints use the existing authenticated, verified, active-account and complete-profile route group, with web CSRF protection. The request validates the batch, rejects duplicate document identities even when their assignment snapshots differ, and applies the shared decline-reason rules. The limit is 100 documents and can be changed through `document-routing.bulk_max_documents`.

Selections include a source-specific ID and the current native route ID or historical projection version and association ID. The existing workflow locks and rechecks the assignment and user for each document. Each item commits or rolls back independently. Stale or unauthorized items are skipped and unexpected errors are reported as failures. Replaying a completed assignment cannot repeat its routing event.

Projected historical actions use the same allowed states and association checks as individual actions. Existing operational routes on continued historical documents use the native transition while retaining their historical source identifier. The bulk endpoint preserves the existing event, notification, and seen behavior of each workflow.

Results show processed, skipped, and failed counts. Document-specific issue details are rendered only for records the user can still view. The return URL is validated for Incoming, preserving applied search, filters, sorting, and page size. If the current page empties, the list redirects to the last available page and keeps the batch result visible.

## Files changed

| Area | Files |
|---|---|
| Routes, request validation, and list reload | `routes/web.php`, `app/Http/Controllers/DocumentController.php`, `app/Http/Requests/Documents/{BulkDocumentActionRequest,DocumentActionRequest}.php` |
| Routing and configuration | `app/Services/{BulkDocumentRouting,DocumentWorkflow}.php`, `app/Models/LegacyRoutingProjection.php`, `config/document-routing.php` |
| Views and JavaScript | `resources/views/documents/{bulk-actions,index,list-table,show}.blade.php`, `resources/js/{app,document-list,document-bulk-actions}.js` |
| Regression coverage | `tests/Feature/{BulkDocumentRoutingTest,DocumentWorkflowTest,LegacyRoutingContinuationTest}.php` |

## Verification

- All 190 Laravel tests passed with 2,263 assertions. Coverage includes CSRF, limits, duplicate and stale identifiers, authorization, partial success, rollback and retry selection, archive preservation, and the individual routing regressions.
- Two concurrent PHP workers tested each action against an isolated SQLite database. Each race committed one action, including one return event for Decline. SQLite reported lock contention to the competing worker, which produced a safe failure and no duplicate event.
- Headless Chrome exercised signed-in desktop and mobile sessions against isolated fixtures. It verified visible-page selection, indeterminate select-all, checkbox clicks, page changes, mixed eligibility, both dialogs, duplicate-click prevention, reason validation, and refreshed results.
- The frontend build passed with `npm.cmd run build`. Concurrent production-engine execution was outside verification.

## Manual verification

1. In a test workspace, open Incoming and select one pending assignment. Check the partial select-all state, then select the entire page. Navigate to another page and confirm the selection clears and row numbers continue.
2. Select at least two eligible rows and confirm Receive. Check the result count, received routing events, and updated Pending count.
3. Select pending rows and open Decline. Submit whitespace, then enter a reason and retry. Check that the same reason appears on each tracking record and that the current filters remain applied. If the current page empties, verify that the last available page opens.
4. Repeat on mobile and with a mix of native and linked historical assignments. Confirm Create Document is available in the existing sidebar.

There are no schema changes. Verification used isolated fixtures and left the original legacy database and production records untouched. No commit or push was made.
