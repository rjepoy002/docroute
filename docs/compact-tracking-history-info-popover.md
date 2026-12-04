# Compact tracking history with info popovers

December 4, 2026

## Inspection and implementation

Native and migrated tracking events already shared one Blade partial inside the Manila date groups. Each event had permanent space for remarks and a separate Event details disclosure. No reusable workspace tooltip or popover was found. The update uses the existing Tailwind build, SVG component and JavaScript entry point. It adds no dependencies.

Each event retains its status, right-aligned time and recorded participants. One info icon beside the status replaces the remarks block and disclosure row. The icon is slightly darker when remarks exist. Date group gaps and status markers are smaller, and the original event order, repeated events and transfer arrows remain intact.

The shared floating panel contains escaped multiline remarks followed by the existing event metadata. Events without remarks omit that section and divider. Full Manila timestamps, sources, identifiers, parties, departments, actors and title changes retain their existing values. Native and legacy panel IDs have separate prefixes to avoid collisions in mixed histories.

Desktop hover opens a preview after 175 ms. Pointer movement into the panel keeps it available. Clicking pins a hover preview or toggles the panel. Touch taps and keyboard activation toggle it as well. Escape and outside interaction dismiss it. The trigger exposes its expanded state and receives focus when appropriate. The panel uses the browser top layer where supported, adjusts above or below its trigger and clamps to the viewport. Only the panel scrolls when its contents exceed the available space.

## Files

| File | Change |
|---|---|
| `resources/views/documents/tracking-event.blade.php` | Compact event row, info trigger and shared per-event panel. |
| `resources/views/documents/tracking-timeline.blade.php` | Tighter spacing between dates and events. |
| `resources/views/components/docroute-icon.blade.php` | Adds the info-circle SVG. |
| `resources/js/tracking-popovers.js`, `resources/js/app.js` | Connect positioning, hover, tap, keyboard and dismissal behavior through the existing asset entry point. |
| `tests/Feature/DocumentWorkflowTest.php`, `tests/Feature/LegacyRoutingContinuationTest.php` | Check existing event order, closed panels and per-event metadata. |
| `docs/compact-tracking-history-info-popover.md` | Implementation and verification report. |

## Measured timeline height

Chromium measured the same five-event synthetic legacy history, with repeated events and a long remark, before and after the change. The values below are the rendered height of the timeline section in CSS pixels with all details closed. Opening an info panel left the measured section height unchanged.

| Viewport width | Before | After | Reduction |
|---:|---:|---:|---:|
| 1366px | 1,176.50px | 632.25px | 544.25px |
| 390px | 1,065.75px | 547.25px | 518.50px |
| 320px | 1,259.50px | 624.25px | 635.25px |

## Verification and limits

- `php artisan test --compact` passed with **169 tests and 1,624 assertions**. The suite includes native and legacy histories, chronological ordering, escaped remarks and routing regressions.
- `npm.cmd run build`, targeted `php vendor/bin/pint --test`, and `git diff --check` passed.
- Chromium verified hover delay, pointer handoff, one panel at a time, click and touch activation, keyboard activation, Escape, outside dismissal, viewport fit, unchanged timeline height, original timestamps and absence of blank remarks.
- Physical devices, Safari, Firefox and operating-system clipboard integration were outside this run. Browser testing used compiled assets and isolated Laravel-rendered fixtures.

The preceding timeline changes were preserved. No routing, authorization, database schema, migration or historical record changed. Nothing was committed or pushed.
