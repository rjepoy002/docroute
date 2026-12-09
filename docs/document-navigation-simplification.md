# Document navigation simplification

## Implementation

The six shared document lists now use the existing sidebar for category navigation. The horizontal tab container was removed, and the search and action toolbar follows the heading with 16 px of spacing. The toolbar retains search, filters and their active count, sort, and refresh. The heading retains the description and authorized Create document button.

The sidebar reuses its existing links and PALECO active styling. List routes mark their category as the current page. Tracking pages highlight the originating category when the existing return destination passes validation. Row numbering, priority sorting and tags, status badges, and the document table remain in place.

## Sidebar counts

Incoming, Outgoing, Pending, and Unseen retain their existing queue scopes and totals. When the page already has queue counts, the sidebar reuses them. All Documents and Historical Records use the existing visibility-scoped aggregate for both totals in one query. Counts are independent of search, filters, and pagination and retain the established native and historical visibility rules.

## Mobile verification

Before removal, headless Chrome confirmed all six links were reachable in the existing mobile drawer. The check also reproduced that Escape closed the drawer without returning focus to the menu button. The drawer now restores focus after Alpine makes the page interactive again.

After removal, Chrome checked the rendered list and tracking pages at 390 px and 1440 px. The mobile drawer exposed all six links, opened with focus on its close button, and restored focus after Escape and the close button. Both widths showed the sidebar counts, correct active category, and toolbar directly below the heading.

## Modified files

- `resources/views/documents/index.blade.php` and `resources/views/documents/list-filters.blade.php` remove the tabs and retain category-specific list controls.
- `resources/views/layouts/docroute.blade.php` renders all six count indicators and restores mobile drawer focus.
- `app/Support/DocumentOverview.php` and `app/Http/Controllers/DocumentController.php` consolidate sidebar count rendering around the existing queue and visibility queries.
- `tests/Feature/DocumentWorkflowTest.php` verifies the sidebar links, counts, highlighting, toolbar placement, and historical count.

## Test results and limitations

All 184 Laravel tests passed with 2,117 assertions using isolated SQLite fixtures. The frontend asset build passed with `npm.cmd run build`. The browser check used rendered fixtures. Live browser back and forward navigation and scroll restoration were outside the browser check.

No database schema or records were changed. No commit or push was made.
