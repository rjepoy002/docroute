# Document list numbering and default priority sort

## Existing implementation

Incoming, Outgoing, Pending, Unseen, All Documents, and Historical Records share a controller and a Blade table. The controller already ranked priority in the database before pagination when requested. Latest activity was the fallback when the URL omitted a sort. The loading message and empty state render outside the table, so neither uses a column span.

## Changes

- `app/Http/Controllers/DocumentController.php` defaults to Highest priority first and continues to use the existing priority ranking scope. Explicit sort options still take precedence.
- `resources/views/documents/list-table.blade.php` adds a centered, 52 px **No.** column before Document on desktop. Mobile cards show the number beside the document information. The table header stays sticky, and the number participates in the existing clickable row.
- `tests/Feature/DocumentWorkflowTest.php` verifies column order, sequential numbering across pages, numbering for changed search and filters, and the default and explicit sort orders.

The default order is Urgent, High, Normal, then unspecified. Previously stored native Low values rank with Normal, and historical records with unspecified priority sort by latest activity within that group. The existing ranking breaks ties by latest activity descending, then document ID descending. Search, filter, and page-size controls carry the current sort, and pagination and tracking return links retain the requested list state.

The numbers come from the paginator's first item plus each row's index. A 25-row page therefore starts at 1, 26, 51, and so on. Search, filter, sort, and page-size changes recalculate positions for the current result set. The number is a list position and has no effect on document data.

## Verification and limitations

- All 183 Laravel tests passed with 1,991 assertions using isolated SQLite fixtures.
- `npm.cmd run build` passed.
- Headless Chrome checked rendered lists at 390, 768, 1024, and 1440 px. Checks covered number placement, the desktop column width and sticky-header styling, long titles, row clicks, the selected default sort, and filtered empty states.
- The browser checks used rendered fixtures. Live browser history and scroll restoration were outside those checks.

No database schema or document records were changed. No commit or push was made.
