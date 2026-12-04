# Document routing action UI simplification

December 3, 2026

## A. Summary

The sticky tracking action bar is the only persistent routing control on the detail page. Receive, Decline, Forward and Close each open a native dialog containing one authorized form. The old visible Routing actions card was removed. Both contextual Back buttons and the existing list state still work.

## B. Prior implementation

The shared native and migrated detail page rendered a visible action section and a sticky bar whose links jumped to that section. Native forms submitted to the individual document action routes, using POST with Laravel's PUT method field, CSRF and the native route ID. Projected forms used the historical action route, CSRF, PUT, association ID and projection version. Native availability came from document policy. Projected Pending exposed Receive and Decline, and projected Received or Returned exposed Forward and Close when the employee held the existing association. Native receive had no separate confirmation, native Decline, Forward and Close used browser confirmation, and projected actions other than Receive used a generic browser confirmation. The controller and workflow handled validation and redirects. Historical decline could return directly to the originating list.

## C. Files

| File | Purpose |
|---|---|
| `resources/views/documents/show.blade.php` | Removes the visible action card and passes the existing authorized action set to the bar. |
| `resources/views/documents/routing-action-bar.blade.php` | Orders status, secondary actions and primary actions alongside the contextual Back button. |
| `resources/views/documents/routing-action-dialog.blade.php` | Shared modal shell and action-specific content and integrity inputs. |
| `resources/views/documents/historical-actions.blade.php` | Removed the obsolete inline projected forms after their relocation. |
| `resources/views/documents/actions.blade.php` | Retains the list controls and routes its Forward link to the tracking modal. |
| `resources/views/documents/destination-fields.blade.php` | Reuses existing destination choices and filtering, with optional field-level errors and draft reset for the modal. |
| `resources/js/routing-actions.js`, `resources/js/app.js`, `resources/js/document-list.js` | Adds scoped dialog and submission behavior and removes obsolete tracking shortcuts. |
| `bootstrap/app.php` | Returns marked HTML modal validation failures to the same document with the corresponding action, errors and old input. |
| `tests/Feature/DocumentWorkflowTest.php`, `tests/Feature/LegacyRoutingContinuationTest.php`, `tests/Feature/DepartmentMasterDataTest.php` | Cover modal forms, action-specific recovery and existing department selection. |
| `docs/document-routing-action-ui-simplification.md` | Implementation report. |

## D. Action bar and dialogs

Decline is red outlined, Close is neutral outlined, and Receive and Forward are solid blue. The bar keeps the current status and places secondary actions before primary actions. It wraps on narrow screens and retains the existing safe-area spacing. Read-only documents keep a compact Back footer.

The dialog shows the actual tracking number and title. Receive has an explicit confirmation without an immediate action. Decline requires the existing reason. Forward uses the existing department-filtered recipient selector, optional title change and remarks. Close uses its existing optional native or required projected remarks and includes the closure warning. The selected dialog supplies the confirmation, so there is no second browser prompt. The existing icon and badge components are reused.

## E. Form and workflow preservation

Each tracking action has one form. Native and projected forms keep their distinct route names, PUT method, CSRF token and integrity fields. Available actions still come from the same policies and projected state conditions. Endpoints, recipient eligibility, input rules, state transitions, transaction behavior, audit entries and concurrent-action checks remain unchanged. Administrator archive and Migration Review action availability is unchanged. Document list actions outside the tracking page retain their previous behavior.

## F. Submission and recovery

Native dialog semantics provide focus trapping. Initial focus goes to the invalid field, first input or Cancel when appropriate. Escape, cancel and backdrop close before submission, clear abandoned drafts and return focus to the trigger. Valid submissions disable the confirmation and dismissal controls, show a spinner and loading label, and keep the required payload enabled. A repeated or closed-dialog submission is rejected in the browser. Browser restoration clears an interrupted submitting state. The server remains authoritative throughout.

Validation failures from marked HTML modal forms keep Laravel's input and message handling, with a named action error bag. The error action is determined from the existing route. The tracking page reopens that modal only if the action remains available, otherwise it displays the errors outside the modals. Old input is restored for the failed action only. JSON and unmarked form requests retain the usual handling. No failed state-changing request is retried automatically.

Both Back buttons retain the same validated originating URL. The modal and validation redirect carry that context. Successful actions retain their previous destinations, including historical decline returning to a valid originating list. Existing scroll restoration remains in the list JavaScript.

## G. Verification

| Area | Result | Evidence or limit |
|---|---|---|
| Single tracking action bar and authorized forms | PASS | Isolated HTTP tests checked available and unavailable actions, no visible legacy card, one form per action and the native versus projected payloads. |
| Native and projected routing integrity | PASS | Existing workflow suites covered successful actions, redirects, authorization and projected concurrency inputs. New tests covered historical decline returning to the filtered list. |
| Validation and old input | PASS | Isolated HTTP tests checked a missing decline reason, invalid forward recipient with preserved remarks, and stale projected version with preserved reason. The named error bag and matching modal marker were rendered. |
| Dialog and submission interaction | PASS | Chromium exercised Cancel, Escape, focus trapping and restoration, invalid required input, rapid repeated confirmation, dismissal blocking during submission and restored controls after a simulated persisted-page event. |
| Mobile and recipient controls | PASS | Chromium checked a 390px Forward dialog, no horizontal overflow, and department-driven recipient options. |
| Context and prior enhancements | PASS | HTTP tests checked return context after validation and successful actions. Native and migrated browser fixtures kept both Back links, the tracking overview and the list entry points. Existing list and tracking tests passed. |
| Live browser mutation and device-specific coverage | NOT TESTED | Chromium used isolated rendered fixtures and intercepted test submissions. The PHP suite executed mutations against isolated fixtures. Physical touch keyboards, Safari, Firefox and real network failures were outside the browser run. |
| Other action types | NOT APPLICABLE | The tracking detail exposes the existing Receive, Decline, Forward and Close actions only. |

The complete isolated suite passed with **165 tests and 1,528 assertions** using `php artisan test --compact`. The frontend build (`npm.cmd run build`), targeted `php vendor/bin/pint --test`, and `git diff --check` passed. Chromium used compiled assets and HTML exported from isolated native and projected Laravel fixtures.

## H. Preservation and Git

No schema, migration, live document, historical record, routing rule, authorization policy, legacy claim, association, reconstruction, status transition or audit behavior changed. The action dialogs depend on JavaScript and the browser's native dialog support. The application already uses both for its workspace interface.

Branch `docroute-v2` tracks `origin/docroute-v2`. The working tree contained previous uncommitted list and tracking enhancements before implementation. Those changes were preserved, and the files listed above now include the scoped routing UI changes. No commit or push was performed.

Suggested commit message: `Simplify document routing actions with unified action bar and modals`
