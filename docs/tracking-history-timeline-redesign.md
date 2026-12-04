# Tracking history and timeline redesign

December 4, 2026

## Inspection

Native and migrated documents already used the same Blade timeline. Native events arrive ordered by creation time and ID. Archived events arrive ordered by stored timestamp and ID. The controller merges legacy events before native events at equal timestamps using a stable timestamp sort. The prior view repeated the full date, time and source reference on each row and displayed sender and recipient in shaded labeled blocks. Tailwind and the DocRoute SVG icon component already supported the required presentation.

## Implementation

The shared history view groups the ordered stream by Asia/Manila calendar date. One date heading and subtle connector serve each group. The event partial displays its status and 12-hour time on the same row. Repeated routing events and the order of equal-time events are preserved. Historical timestamps use the existing Asia/Taipei source interpretation before conversion to Manila. Missing or malformed historical timestamps appear as Date unavailable without an invented time. Empty histories show a compact message.

| Event | Marker and color |
|---|---|
| Pending | Amber clock |
| Received | Blue check circle |
| Sent and Forwarded | Violet arrow circle |
| Declined | Red X circle |
| Returned | Orange back arrow |
| Closed | Green double check |
| Created | Slate file plus |
| Seen | Slate eye |
| Other recorded labels | Slate circle |

Transfer rows show the existing sender and recipient with a decorative arrow when both endpoints are known. Other rows preserve the available parties without implying a transfer. A confirmed receipt uses the original legacy receiver name, or the recorded native receiving actor or recipient. Unavailable names are left absent. Remarks retain their original text, spacing and capitalization, use escaped rendering, and appear only when present.

Each native disclosure starts closed and exposes available source, event ID, historical participant IDs, parties, departments, actor, full timestamp to the second, timezone and title changes. It uses previously loaded event data and existing archive name joins. No participant queries were added, and native participant IDs that were absent from event snapshots are omitted. Descriptions, list state, current status badges, the sidebar and authorized action controls remain in their existing views. The timeline wraps long text and uses page scrolling instead of a height-capped inner list.

## Files

- `app/Http/Controllers/DocumentController.php` handles malformed archived dates in the display stream without changing archive queries or persistence.
- `resources/views/documents/tracking-timeline.blade.php` renders the shared date groups and empty state.
- `resources/views/documents/tracking-event.blade.php` renders compact events and audit disclosures for both sources.
- `resources/views/components/docroute-icon.blade.php` adds the needed SVG variants.
- `tests/Feature/DocumentWorkflowTest.php` and `tests/Feature/LegacyRoutingContinuationTest.php` verify native presentation, repeat events, audit metadata and Manila date boundaries.

## Verification and limitations

| Check | Result |
|---|---|
| Native, migrated and mixed event histories | PASS. Isolated HTTP tests covered titles, receipt actors, repeated rows, existing actions and authorization. |
| Manila date boundaries, malformed dates and empty history | PASS. An isolated archive fixture included equal timestamps before midnight, a fresh Manila date, a zero date and a document without events. |
| Remarks, milestones and audit metadata | PASS. Tests checked escaped multiline remarks, absence of blank remarks, original references and full timestamps. |
| Responsive layout and keyboard disclosure | PASS. Chromium used rendered synthetic fixtures at desktop, tablet, 390px and 320px widths. Long text fit, details opened and closed with Enter, and recorded IDs stayed out of the collapsed view. |
| Browser and device variants | NOT TESTED. Safari, Firefox, physical-device touch behavior and live authenticated browsing were outside verification. |

`php artisan test --compact` passed with **169 tests and 1,620 assertions**. `npm.cmd run build`, targeted `php vendor/bin/pint --test`, and `git diff --check` passed. No database schema changes or migrations were made, and no operational or historical records were modified. Nothing was committed or pushed.
