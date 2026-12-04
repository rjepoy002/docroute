# Document tracking and summary UI enhancement

December 3, 2026

## Summary

Native and migrated workspace documents now share a compact tracking page with contextual Back buttons, a document overview, a separate description and link section, a chronological timeline, and a responsive action bar. Historical metadata remains available through a disclosure. Existing routing actions still run through their original endpoints, forms and authorization.

## Existing implementation

`documents.show` already served both native and migrated operational documents. The controller authorized the detail and its existing seen lifecycle through `DocumentWorkflow::view`, loaded the native events and projected holder, and merged reliably matched legacy logs in chronological order. Restricted administrator archive and Migration Review pages have their own routes. The workspace Back link already used a validated internal path and the list JavaScript already restored scroll on return. The tracking page used one large details card, a basic timeline, plain escaped descriptions, native and projected action forms, and the shared document badge. There was no workspace attachment uploader, link preview or browser fetch to carry forward.

## Presentation

- The tracking number and effective status appear beside the document title and Manila creation timestamp. Legacy appears as a source badge only on migrated records.
- The overview shows the original sender, activity, current or historical holder, and existing department and linked employee information. The collapsed historical section preserves the original tracking number, reference, original status and imported assignment-seen state. Archived department snapshots remain visually distinct from current employee departments.
- Descriptions are escaped plain text with preserved whitespace. Document links appear below them as compact cards labeled by known provider or actual hostname. No content is removed from the original description.
- The timeline retains the controller's existing order, event timestamps, original participant IDs and names, departments, actor, remarks, title changes and legacy references. Existing statuses reuse the document badge. On wide screens the history card stays in view, and long histories can scroll within it. Its positioning becomes static on narrower screens.
- Both outlined Back buttons use the same validated destination. The bottom bar stays sticky when actions are available, and otherwise displays a compact Back control. Bar shortcuts lead to the existing inputs and open the native Decline or Close disclosure as appropriate. The bar uses normal document flow and bottom safe-area padding. Desktop columns stack on narrow screens.

## Navigation and actions

The controller checks the return path against the six known workspace routes and applies the same query rules as the list to search, status, department, dates, sorting and page size. It verifies a positive page number and rejects unrecognized keys, external URLs, fragments and malformed paths. A direct or invalid origin falls back to All Documents with the generic Back to Documents label. Recognized origins show a category-specific label. Both buttons use the previous enhancement's scoped scroll restoration.

Native and projected forms carry the validated origin through their action URLs. Most successful actions continue to tracking with the origin attached. Historical decline retains its existing list redirect and uses the validated originating list when one exists. The controller re-runs the list's actual queue and page logic when the employee returns, so the document disappears from the previous queue if its state no longer qualifies.

CSRF, PUT methods, route IDs, association generation and projection version, required reasons and remarks, destination validation, and existing confirmation wording remain in place. Buttons offer duplicate-submit feedback, while the existing server workflow remains authoritative. No workflow, policy, audit event or reconstructed assignment logic was changed.

## External links

The presentation helper recognizes HTTP and HTTPS URLs in plain descriptions, validates the URL and host, rejects unsupported schemes and user credentials, trims common surrounding punctuation, and deduplicates identical links. Query strings and fragments are preserved in valid extracted links. Blade escapes the original description and URL attributes. Links open in a new tab with `noopener noreferrer`. The application performs no external fetch, preview, download or permission request.

Sentence-final punctuation can be ambiguous when it is also part of a URL. The helper uses a plain-text punctuation convention and always leaves the original description visible for copying.

## Files changed by this phase

| File | Purpose |
|---|---|
| `app/Http/Controllers/DocumentController.php` | Shares list validation with tracking origins, retains return context after actions, and supplies link presentation data. |
| `app/Support/DocumentDescriptionLinks.php` | Validates and deduplicates links detected in escaped descriptions. |
| `resources/views/documents/show.blade.php` | Header, description, desktop/mobile layout, action inputs and bottom bar. |
| `resources/views/documents/tracking-back.blade.php` | Shared contextual Back control. |
| `resources/views/documents/tracking-overview.blade.php` | Overview and collapsed historical metadata. |
| `resources/views/documents/tracking-timeline.blade.php` | Workspace audit timeline and responsive sticky behavior. |
| `resources/views/documents/actions.blade.php`, `historical-actions.blade.php`, `list-table.blade.php` | Carry list context into existing routing controls and connect the shortcuts. |
| `resources/views/components/docroute-icon.blade.php` | Back arrow icon. |
| `resources/js/document-list.js` | Extends existing scroll restoration to both Back controls and connects action disclosures. |
| `tests/Feature/DocumentWorkflowTest.php` | Regression assertions for safe links, return validation and action continuity. |
| `docs/document-tracking-summary-ui-enhancement.md` | Implementation and verification report. |

## Verification

| Area | Result | Evidence |
|---|---|---|
| Contextual Back, route validation, filters and pagination | PASS | Laravel HTTP tests verified filtered returns, rejected external and invalid destinations, and preserved the Pending origin after Receive. Chromium exercised native and legacy returns and scroll restoration. |
| Header, historical summary and metadata | PASS | Native and historical fixtures rendered through the shared view. Chromium expanded the initially collapsed legacy disclosure. Historical HTTP tests continued to check the imported unknown-seen state and read-only review behavior. |
| Description and links | PASS | Isolated HTTP tests checked original multiline text, deduplicated query and fragment URLs, escaped script text and excluded unsupported schemes. Chromium checked a long Drive URL, new-tab attributes and mobile fit. The test did not open the external destination. |
| Timeline and action bar | PASS | Isolated native and projected workflow tests passed. Chromium checked wide-desktop sticky history and action bar and opened the existing Decline disclosure from its shortcut. The rendered legacy timeline became static on mobile. |
| List regression | PASS | Chromium checks exercised category tabs, sticky list headers, native and legacy row navigation, filter focus and Escape, and responsive list cards. Laravel tests covered queue and seen-state behavior. |
| Browser mutation and cross-browser coverage | NOT TESTED | Browser runs used Laravel-rendered synthetic fixtures and built assets, with state-changing actions exercised through isolated HTTP tests. Safari, Firefox, physical touch devices and a live authenticated browser were outside this run. |
| Attachments and remote previews | NOT APPLICABLE | The workspace has no attachment uploader or preview flow in this feature. |

`php artisan test --compact` passed with **163 tests and 1,474 assertions** on isolated data. `npm.cmd run build`, targeted `php vendor/bin/pint --test` and `git diff --check` passed. Chromium ran against synthetic native and migrated pages rendered by isolated PHPUnit fixtures using the compiled assets.

## Preservation and Git

The changes use existing authorized document retrieval and timeline queries. The overview eager-loads the creator department. No schema, migration, production record, authentication policy, authorization policy, historical association, claiming rule or reconstruction service changed. No live document action was performed.

Branch `docroute-v2` tracks `origin/docroute-v2`. The previous list enhancement was uncommitted before this work. Its controller, JavaScript, component, templates, test and report changes were preserved. The working tree now contains both sets of changes. Nothing was committed or pushed.

Suggested commit message: `Enhance document tracking UI with summary cards, timeline and sticky actions`
