# Document navigation and action bar simplification

December 4, 2026

## A. Executive summary

Native and migrated tracking pages now have one compact breadcrumb. The sidebar highlights the originating workspace, and the sticky footer contains only authorized routing actions. Read-only tracking pages have no action footer.

## B. Pre-implementation findings

The shared tracking template rendered two Back buttons through one partial. Both used the controller's validated return URL and existing browser scroll hook. Sidebar selection matched named routes, so it highlighted a list correctly but lost that context on tracking. Native policy and projected action availability already supplied the same list of eligible actions to the sticky footer and its dialogs. The footer always rendered, including for a read-only document. The list, tracking, routing-action and status-decluttering reports describe the preceding enhancements.

## C. Files

| File | Purpose |
|---|---|
| `app/Http/Controllers/DocumentController.php` | Exposes the category and label from the existing return validator. |
| `resources/views/documents/show.blade.php` | Renders the breadcrumb above the tracking header. |
| `resources/views/documents/tracking-breadcrumb.blade.php` | Replaces the now-unused `tracking-back.blade.php` partial with one compact, accessible navigation link. |
| `resources/views/layouts/docroute.blade.php` | Applies the validated contextual highlight to the shared desktop and mobile sidebar. |
| `resources/views/documents/routing-action-bar.blade.php` | Removes the footer link and renders the right-aligned bar only when actions are available. |
| `tests/Feature/DocumentWorkflowTest.php`, `tests/Feature/LegacyRoutingContinuationTest.php` | Cover native and migrated origins, exact destinations, fallback, modal triggers and footer absence. |
| `docs/document-navigation-action-bar-simplification.md` | Implementation report. |

## D. Breadcrumb

The clickable category comes from the existing validated return path. The tracking number is plain text marked as the current page. The link retains the existing scroll hook and validated search, filters, department, dates, sort, page size and page. Direct or invalid origins use All Documents. That fallback omits the contextual scroll hook so it cannot request restoration of an unrelated list position. The breadcrumb wraps at narrow widths and uses decorative icons and a visible focus outline.

## E. Sidebar

Actual list pages use their named route and `aria-current="page"`. Tracking pages use the validated category or All Documents fallback and `aria-current="location"`. The active link has a visible left accent, tinted background and stronger text. A Pending document opened from Incoming still highlights Incoming. The same markup serves the desktop sidebar and mobile drawer. Sidebar links still go to the standard category URLs and the existing counts use their original data.

## F. Action bar

The sticky footer has no Back link, status or empty navigation wrapper. It keeps secondary actions before primary actions, with existing colors, icons, dialog triggers, wrapping, touch targets and safe-area spacing. The same authorized action list gates both the footer and buttons. When empty, there is no footer, placeholder or reserved spacing. Validation feedback remains available even if an action is no longer eligible.

## G. Preservation

Routing rules, policies, endpoints, form payloads, validation, modal behavior, audit trails, historical metadata and reconstruction, and all action redirects remain unchanged. The breadcrumb reuses the established list-state mechanism. Header status, event presentation, list badges, sidebar counts and mobile navigation remain in place. No schema, migration, operational record or historical record changed.

## H. Verification

| Scenario | Result | Evidence |
|---|---|---|
| Native and migrated breadcrumbs | PASS | Isolated HTTP assertions covered all six category paths, exact query state, a non-link tracking number, historically projected triggers, direct access and invalid or external destinations. |
| Sidebar semantics and mobile highlight | PASS | HTTP assertions checked one contextual highlight, actual list semantics and fresh sidebar destinations. Chromium opened and dismissed the mobile drawer and checked its origin. |
| List state and scrolling | PASS | HTTP assertions covered all supported search and filter parameters. Chromium returned to a filtered, sorted second page at its original scroll offset. |
| Action-only footer and read-only omission | PASS | HTTP and Chromium checked authorized triggers, right-aligned action-only markup and missing footer on read-only pages. |
| Native and projected modal regressions | PASS | Isolated workflow tests covered validation, integrity fields and redirects. Chromium checked existing focus, Escape, repeat-submission guard, loading-state restoration and mobile recipient selection. |
| Responsive presentation and prior status behavior | PASS | Chromium checked desktop and tablet layouts and 390px and 320px widths. The header status, timeline events and 44px mobile action controls remained available. |
| Device-specific and live behavior | NOT TESTED | Chromium used compiled assets and isolated Laravel-rendered fixtures. Safari, Firefox, physical devices and live authenticated submissions were outside this run. |

`php artisan test --compact` passed with **168 tests and 1,603 assertions**. `npm.cmd run build`, targeted `php vendor/bin/pint --test`, and `git diff --check` passed.

## I. Known limitations

Scroll restoration depends on the browser's existing session storage support. The breadcrumb remains navigable when storage is disabled. Invalid or unsupported list parameters use the existing authorized fallback.

## J. Git summary

Branch `docroute-v2` tracks `origin/docroute-v2`. The list, tracking, routing-action and status enhancements were already uncommitted at the start. The working tree retains those changes and the files listed above. Nothing was committed or pushed.

Suggested commit message: `Simplify document navigation with breadcrumbs and action-only footer`
