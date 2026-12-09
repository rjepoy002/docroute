# Document priority visibility and management

## Existing behavior and root cause

Create Document offered Normal, High, and Urgent. The POST request validated those three values, the controller passed validated input to the workflow, and the workflow saved priority in `documents.priority`. The column is an existing non-null `VARCHAR(16)` with a database default of Normal. The workflow also supplied Normal when the request omitted priority.

The shared list query already retrieved the full Document model. The missing indicators came from the list and tracking templates, which rendered routing status and omitted priority. The list controller had no priority filter or ranking, and the dashboard counted routing queues without considering priority.

## Creation and display

The common priority enum defines Urgent, High, Normal, and Low in descending order. Low extends the existing field, and the previous values remain valid. Create Document defaults to Normal, restores a valid selection after validation errors, and uses the existing send confirmation. Routing actions preserve the stored priority.

Incoming, Outgoing, Pending, Unseen, All Documents, and Historical Records share the same Document column. A compact badge beside the tracking number, below the title, shows Urgent in red, High in amber, Normal in neutral gray, and Low in muted blue. Unspecified priorities have no badge in lists. Dashboard Recent Documents uses the same placement and badge. The tracking header shows all four values beside the current status.

## Filtering and sorting

The existing Filter dialog includes Priority and counts it as an active filter. The server validates the value and applies it alongside search, status, department, and dates before pagination. Search, sort, page size, pagination, and validated tracking return links preserve the applied filter. Reset filters clears priority while preserving search and list preferences.

Highest priority first uses Urgent, High, Normal, then Low. Lowest priority first reverses that order. Both put unspecified records after known priorities, then order ties by latest activity and descending document ID. The database applies the ranking to the authorized combined list before pagination. Latest activity remains the default.

## Dashboard

Employee and administrator dashboards include a compact **Urgent Documents Awaiting Action** link in Your Document Overview. Its count and destination both use the signed-in user's Incoming queue filtered to Urgent. The queue covers pending and received native assignments held by that user. Completed assignments and other users' assignments are outside the count.

## Historical compatibility and database

The legacy source schema and archive mapping contain no reliable priority field. Imported rows can inherit the operational column's Normal default, so effective priority is unspecified for any row with a legacy document ID, including continued records. Historical records remain in unfiltered results, are excluded from specific priorities, sort after known priorities, and show **Not specified** in tracking and the administrator's archive detail.

The implementation uses the existing database column. It adds no migrations or backfills and makes no writes to the legacy database. Historical associations, routing projections, list counts, and access rules retain their existing logic.

## Automated verification

- The Laravel suite passed all 182 tests and 1,975 assertions with isolated SQLite fixtures. Regression coverage includes all four saved priorities beside their tracking numbers, the Normal default, invalid values, combined filters, pagination and tie-breaking, historical records, tracking return links, and personal dashboard counts after forwarding and closing.
- `npm.cmd run build` passed and rebuilt the Tailwind and JavaScript assets.
- Headless Chrome checked long-title wrapping and priority badge placement in the list and Dashboard Recent Documents at 390 px and 1440 px. Earlier checks covered responsive table headers, priority and status, the filter modal, reset URL, row click behavior, the tracking return link, and the Receive dialog.

## Manual verification

1. In a test workspace, send a document of each priority to a second test user. Check the confirmation dialog, sender's Outgoing list, recipient's Incoming, Pending and Unseen lists, and tracking headers.
2. Use Filter to combine Priority and Status with a search term. Change the sort and page size, paginate, open a document by clicking its row, and return through the tracking breadcrumb. Check the retained filters and scroll position, then reset the filters.
3. Compare both priority sorts in All Documents across multiple pages. Check that newer activity wins ties and that historical records remain visible at the end. Open a historical record and confirm its status and **Not specified** priority.
4. As the recipient, follow the dashboard's urgent link, then receive, forward, or close an urgent document. Verify that the count follows the current assignment and that the saved priority stays the same.
5. Repeat the list checks at a narrow viewport and a desktop viewport. Confirm that a long title and its badge fit within the Document column.

The browser checks used rendered test fixtures. Live browser history and scroll restoration, physical camera capture, and a live MariaDB workflow were outside those checks.

## Files and Git diff

| Area | Files |
|---|---|
| Priority rules and query scopes | `app/Support/DocumentPriority.php` and `app/Models/Document.php` |
| Creation and list workflow | `app/Http/Requests/Documents/SendDocumentRequest.php`, `app/Services/DocumentWorkflow.php`, and `app/Http/Controllers/DocumentController.php` |
| Document UI | `resources/views/components/document-priority.blade.php`, `resources/views/documents/{create,index,list-filters,list-table,show}.blade.php`, and `resources/views/legacy-documents/show.blade.php` |
| Dashboards | `app/Support/DocumentOverview.php`, `app/Http/Controllers/{DashboardController,Admin/DashboardController}.php`, and `resources/views/dashboard/{document-overview,recent-documents}.blade.php` |
| Regression tests | `tests/Feature/DocumentWorkflowTest.php` |
| Implementation report | `docs/document-priority-visibility-management.md` |

The working-tree diff on `docroute-v2` contains 16 modified files and three new files. It covers the shared priority enum and badge, list and tracking integration, dashboard count, regression coverage, and this report. No commit or push was made.
