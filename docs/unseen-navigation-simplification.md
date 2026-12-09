# Unseen navigation simplification

## Findings

Incoming and Unseen already used the same assignment-based queue scopes. An active native assignment is unseen when its current route belongs to the signed-in recipient and has no `seen_at` timestamp. A reconstructed historical assignment also needs a linked holder, an outstanding state, and a recorded delivery before it qualifies as unseen. The document tracking workflow already records the seen timestamp and event after authorizing access.

## Changes

- The shared desktop sidebar and mobile drawer omit Unseen. Incoming shows the existing authorized unseen count in a compact blue badge and emphasizes the label when there are unseen documents. At zero, the badge disappears. The other category counts retain their existing meanings. The pagination summary still reports the matching result total.
- Unseen rows use a bold title, a blue dot with screen-reader text, and a subtle blue background. Seen Incoming titles use normal weight. Checkbox selection adds a separate outline and leaves the unseen dot visible. Priority, Legacy, and routing status tags remain independent.
- Highest priority first remains the default. The optional **Unseen first** sort uses the existing authorized unseen query to group matching rows before pagination. Within each group, the existing priority ranking applies, then latest activity and descending document ID stabilize ties. The existing Filter modal remains in place with its current fields.
- The legacy Unseen URL redirects through the named Incoming route and retains validated filters, search, sort, page, and page size. Tracking links with a validated old Unseen context now return to Incoming. Both paths retain the deployment base URL.
- Opening tracking still marks eligible assignments as seen without changing their routing status. Bulk selection and confirmation do not invoke that workflow. Bulk Receive and Decline retain their individual workflow semantics and refresh the sidebar with the resulting assignment counts.

## Modified files

| Area | Files |
|---|---|
| Legacy route, sorting, and validated return context | `routes/web.php`, `app/Http/Controllers/DocumentController.php` |
| Sidebar, sort dropdown, and row styling | `resources/views/layouts/docroute.blade.php`, `resources/views/documents/{index,list-table}.blade.php` |
| Regression tests | `tests/Feature/{DocumentWorkflowTest,LegacyRoutingContinuationTest,BulkDocumentRoutingTest,DeploymentBasePathTest}.php` |

## Verification

- All 202 Laravel tests passed with 2,423 assertions. Coverage includes native and historical visibility, unauthorized assignment exclusion, unseen-first ordering across pages, zero-badge behavior, unchanged routing status after viewing, bulk and individual actions, and redirects at a domain root and in a subdirectory.
- The frontend build passed with `npm.cmd run build`.
- Signed-in Chrome checks at 390 px and 1440 px used an isolated subdirectory deployment. They verified the old URL redirect, sidebar badge and drawer, selection and confirmation without marking documents seen, and seeing updated rows and counts through the tracking breadcrumb and browser Back.

The checks used isolated SQLite fixtures. Authenticated testing against the existing Apache database was outside verification. No database schema, original legacy data, or production assignment records were changed. No commit or push was made.
