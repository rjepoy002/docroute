# Document status display and visual decluttering

## A. Executive summary

Native and legacy tracking pages now show one current-status badge in the header, one title per timeline event, and an action footer containing only Back and authorized actions. The list badges retain their existing appearance and behavior.

## B. Pre-implementation findings

Native and legacy tracking use the same header, timeline and routing action bar. The header and document list already use the shared status badge. The timeline repeated several event titles through that component, and the footer repeated the current status. Timeline markers used a single blue treatment with different icons. The footer already used a sticky position, safe-area padding and native action dialogs. The previous list, tracking and routing-action reports describe these shared components.

## C. Files

| File | Purpose |
|---|---|
| `resources/views/documents/tracking-timeline.blade.php` | Removes duplicate badges and refines event styles, direction cues and references. |
| `resources/views/documents/routing-action-bar.blade.php` | Removes the footer status and compacts spacing while preserving action order. |
| `resources/views/documents/tracking-back.blade.php` | Adds a compact footer variant. The top Back button retains its existing sizing. |
| `resources/views/components/docroute-icon.blade.php` | Adds a right arrow using the existing decorative icon component. |
| `tests/Feature/DocumentWorkflowTest.php`, `tests/Feature/LegacyRoutingContinuationTest.php` | Verify scoped status placement, direction cues, list badges and repeated legacy events. |
| `docs/document-status-display-visual-decluttering.md` | Implementation report. |

## D. Status display

The existing effective-status badge remains in the tracking header and the Legacy source badge remains separate. Timeline titles show the event's own status or action. The footer has no status text or badge. All document list badges, including those in mobile cards, remain unchanged.

## E. Timeline refinements

Pending uses amber and a clock. Receipt uses blue and a check. Sends and forwards use indigo and an arrow. Decline uses red and an X, return uses orange and a back arrow, and closure uses green and a check. Created, Seen and unmapped events retain restrained slate treatments. Event titles remain visible so color is supplemental.

Small circular markers follow a neutral connector that stops at the final event. Send, forward and return events show a decorative arrow only when both parties are available. Legacy Declined rows also show direction because those rows record the return endpoints. Native Declined rows retain their original assignment parties without an arrow, and the separate Returned event shows the transfer. On narrow screens the parties stack and the arrow points down.

Legacy IDs and mixed-timeline source labels remain as muted text. Sender and receiver names and IDs, department details, timestamps including seconds, actors, remarks and title changes continue to come from existing event data. Event ordering and tie-breaking are unchanged. Repeated legitimate events remain visible.

## F. Sticky action bar

The footer retains left-aligned Back, secondary actions before primary actions, existing button styling, bottom sticky placement, safe-area spacing and modal triggers. Desktop controls use a 40px minimum height. Mobile controls retain a 44px minimum and the row wraps as needed. Read-only documents still show a compact Back-only footer.

## G. Preservation

No routing endpoints, controllers, workflows, policies, validation rules, modal forms or scripts were changed. Form payloads, authorization, historical reconstruction and associations, audit records, Back destinations and list state were preserved. No database schema, migration, operational record or historical record was changed. All application fixtures used isolated synthetic data.

## H. Verification

| Scenario | Result | Evidence |
|---|---|---|
| Native header, timeline and footer status placement | PASS | Scoped HTTP assertions and Chromium verified one header badge, one title per event and no footer badge. |
| Legacy status, repeated events and references | PASS | Synthetic HTTP fixture retained three Pending events and their original order, references and participant identifiers. Chromium independently checked repeated events. |
| Transfer and non-transfer layout | PASS | HTTP assertions checked arrows on sends and their absence on Created, Seen and Received. Chromium checked long party names and narrow widths. |
| List badges and contextual Back links | PASS | HTTP regression checked the original list badge and both internal Back links. |
| Action availability, dialogs and payloads | PASS | Existing HTTP regressions and isolated Chromium fixtures checked native and projected actions, focus trapping and return, Escape, loading and duplicate-submit protection, mobile Forward selection and historical origin. |
| Compact sticky footer and responsive presentation | PASS | Chromium checked a desktop bar at or below 60px, widths of 1366, 900, 390 and 320px, 44px mobile controls, and a Back-only read-only view with a long title. |
| Live browser actions and device-specific behavior | NOT TESTED | Browser checks used compiled assets and rendered synthetic fixtures. No live operational record was used. Safari, Firefox, physical touch devices and device-specific safe areas were outside this run. |

`php artisan test --compact` passed with **167 tests and 1,547 assertions**. `npm.cmd run build`, targeted `php vendor/bin/pint --test`, and `git diff --check` passed.

## I. Known limitations

Unmapped event labels use a neutral clock marker. Browser checks used synthetic desktop and mobile viewports in Chromium. Native-device touch and safe-area behavior was not independently verified.

## J. Git summary

Branch `docroute-v2` tracks `origin/docroute-v2`. The working tree already contained the uncommitted list, tracking and routing-action enhancements. Those changes were preserved. The files in section C contain this update. Nothing was committed or pushed.

Suggested commit message: `Declutter document status indicators and refine tracking timeline`
