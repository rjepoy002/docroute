# Optional closing remarks

## Previous behavior

Individual Close for native and continued historical assignments already accepted optional remarks through DocumentActionRequest. The historical continuation endpoint required remarks for a Close against a projection. BulkDocumentActionRequest imposed the same requirement on the whole batch whenever it contained a projection token. The individual modal used the presence of a current route to set the required attribute. The bulk modal used a per-row flag from BulkDocumentRouting to set it in JavaScript.

## Changes

- The historical continuation endpoint and bulk Close now accept omitted, null, empty or whitespace-only remarks, including on batches that mix native and historical assignments. Provided values still follow the string and 5,000-character validation rules.
- Laravel's existing request middleware trims input and converts empty strings to null. DocumentWorkflow also normalizes blank closing remarks before writing either kind of closing event. Provided remarks are recorded through the existing tracking and audit history.
- The individual, inline and bulk forms display **Close remarks (optional)**. Confirm Close remains available with an empty remarks field. The shared dialog layout and duplicate-submission guards are unchanged.
- The Close change applies to native assignments, historical projections and historical documents already continued into a current assignment. Ownership, snapshot and historical association checks, transaction boundaries, locks, closing timestamps and event recording are unchanged. Decline still requires a reason. Receive and Forward use their existing validation.
- No schema changes were needed. Tests used isolated synthetic fixtures, including synthetic copies of archived records. The original legacy database was untouched.

## Files changed

| Scope | Files |
| --- | --- |
| Validation and workflow | app/Http/Controllers/DocumentController.php, app/Http/Requests/Documents/BulkDocumentActionRequest.php, app/Services/BulkDocumentRouting.php, app/Services/DocumentWorkflow.php |
| Forms and selection | resources/views/documents/actions.blade.php, resources/views/documents/routing-action-dialog.blade.php, resources/views/documents/list-table.blade.php, resources/js/document-bulk-actions.js |
| Regression tests | tests/Feature/BulkDocumentRoutingTest.php, tests/Feature/DocumentWorkflowTest.php, tests/Feature/LegacyRoutingContinuationTest.php |
| Documentation | docs/status-aware-bulk-document-routing.md, docs/optional-closing-remarks.md |

## Verification

- The complete Laravel suite passed on in-memory SQLite with 204 tests and 2,531 assertions. Coverage includes native and historical Close, continued assignments, mixed batches, missing and whitespace-only remarks, recorded remarks, authorization, replay protection, required Decline reasons and mounted and domain-root redirects.
- Production assets rebuilt successfully with npm run build.
- Verification for this change used Laravel tests and the production asset build. A separate browser or MariaDB run was outside this verification pass.
