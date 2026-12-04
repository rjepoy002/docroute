# Document list UI enhancement

December 3, 2026

## Summary

Incoming, Outgoing, Pending, Unseen, All Documents and Historical Records use one compact document workspace. The update adds category counts, a search toolbar, a filter dialog, sortable results, clickable rows, responsive cards and configurable pagination. Tracking still runs through the existing document detail action.

## Before implementation

`DocumentController::index` served all six existing routes from `documents/index.blade.php`. The controller used the existing native and reconstructed queue scopes and the broader historical visibility scope. It applied server-side search, Manila date filters, latest-activity ordering and 15-row pagination. The sidebar obtained queue totals from `DocumentOverview`. The list displayed the permanent advanced form, inline tracking links and authorized native routing controls. Both native and migrated rows already used Laravel's `documents.show` route with the operational document model. Historical tracking aliases and original numbers were separate display values. The frontend already used Vite, Tailwind, Alpine and native dialogs.

## Changes

- Each workspace has the same icon, heading and creation control. Create document still uses the existing policy. Horizontally scrollable tabs highlight the current category and show the full authorized category counts. The filtered result total appears next to pagination.
- Search continues to match tracking number, original tracking number, title and authorized author metadata. Advanced filters are available through a native dialog with Apply, Cancel and Reset. Sort supports latest activity, both creation-date directions and both title directions using a server-side allowlist. Latest activity remains the default.
- The table keeps one tracking anchor per row. Row and chevron clicks use that anchor's URL, and text selection and nested controls retain their normal behavior. Routing controls remain available under Routing options where the existing policy grants them. The desktop header sticks to the viewport. The same markup and dataset render as cards at narrow widths.
- Seen-state highlighting uses the existing Unseen queue. Native unread and qualifying projected deliveries get the same indicator. Imported assignments with unknown read state are unaffected. Lists and refreshes make no seen-state writes. Status labels continue to come from the effective status resolver, with a neutral Legacy source badge.
- Native, archived and linked-employee metadata retain their existing sources. Original tracking remains visible where different from the operational alias. Dates continue to display in Asia/Manila. Snapshot department information stays separate from current linked employee information.
- Search, filters, sort and page size are URL-backed. Page sizes are 10, 25, 50 and 100, with 25 as the new default. Pagination retains validated values and clamps out-of-range pages. Category tabs start a fresh list. The tracking page offers Back to documents for validated internal list paths. Browser restoration is supplemented by a numeric scroll offset keyed to user and list state.
- Standard GET requests use lightweight loading feedback. Empty categories and empty filtered searches have separate descriptions. Existing application error handling remains in place.

## Queries and performance

The four operational totals come from the existing dashboard service and are supplied once to both tabs and the sidebar. A single authorized aggregate returns both All Documents and Historical Records totals. The paginator supplies the filtered total and data. For non-Unseen pages, the existing queue scope checks only page IDs, and only when the user has any unseen documents. Creator departments and route and projection display data are eager-loaded. Desktop and mobile use one result set. No full document history is loaded for list rendering. The broad authorized aggregate still uses the existing historical visibility query, so its cost depends on workspace size. No schema or index changes were made for this interface.

## Files

| File | Change |
|---|---|
| `app/Http/Controllers/DocumentController.php` | Validates presentation parameters, provides authoritative counts and page-level unread IDs, and validates tracking return destinations. |
| `resources/views/documents/index.blade.php` | Shared workspace, tabs, toolbar, list states and pagination. |
| `resources/views/documents/list-filters.blade.php` | Native advanced filter dialog. |
| `resources/views/documents/list-table.blade.php` | Shared responsive table and card rows. |
| `resources/views/documents/show.blade.php` | Internal Back to documents link. |
| `resources/views/components/docroute-icon.blade.php` and `resources/views/components/document-status.blade.php` | Toolbar icons and status presentation. |
| `resources/js/document-list.js` and `resources/js/app.js` | Scoped dialog, row navigation, loading and scroll behavior using the existing Vite entry point. |
| `tests/Feature/DocumentWorkflowTest.php` | Pagination, invalid presentation input, authorized return state and seen-state regressions. |
| `docs/document-list-ui-enhancement.md` | Implementation report. |

## Verification

| Area | Result | Evidence or limit |
|---|---|---|
| Categories and counts | PASS | Browser fixture checked the six routes and active tabs. The feature suite covered dashboard totals and reconstructed historical lists. |
| Native and legacy tracking and authorization | PASS | Existing native and historical HTTP regressions passed. Chromium exercised native and legacy chevron navigation, Enter on the tracking anchor, and the nested-control and text-selection guards. |
| Filter validation and results | PASS | Isolated HTTP regression covered statuses, departments, Manila dates, inverted ranges, search and pagination. Chromium exercised opening, cancelling, Escape, focus trapping and focus return. |
| Sorting and page sizes | PASS | Isolated HTTP regressions covered both title directions, unsupported sort and page size, all four valid sizes, and out-of-range page clamping. |
| Appearance and responsiveness | PASS | Chromium checked the sticky desktop header, tablet width, and 390px mobile cards and modal. Native and historical status and metadata render through the same template. |
| Unseen lifecycle | PASS | An isolated HTTP test verified that listing leaves a native assignment unseen, while opening tracking marks it seen. Existing reconstructed routing tests also passed. |
| Return state | PASS | HTTP regression verified an internal filtered return and rejected a protocol-relative destination. Chromium exercised returning from native and legacy tracking and restoring the native list's scroll offset. |
| Browser loading and error handling | NOT TESTED | No slow or failing network request was injected. Loading feedback uses normal GET navigation and resets on page restoration. |
| Cross-browser coverage | NOT TESTED | Chromium used rendered synthetic Laravel fixtures. Safari, Firefox and physical touch devices were outside the verification run. |

The complete isolated suite passed with **161 tests and 1,453 assertions**. The frontend build, targeted Pint and `git diff --check` passed. Browser checks used HTML rendered from isolated Laravel HTTP test data and the built assets. No live authenticated browser session was used.

No live employee documents or historical records were opened for testing. No database schemas, migrations, routing rules, authorization policies, authentication, legacy claims, associations or reconstruction services were changed.

## Git summary

Branch `docroute-v2` was clean and tracking `origin/docroute-v2` before implementation. The working tree now contains the files listed above. No commit or push was made.

Suggested commit message: `Enhance document list UI with clickable rows, filter modal and workspace navigation`
