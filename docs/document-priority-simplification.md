# Document priority simplification

## Findings

Create Document and the Priority filter both read their options from `DocumentPriority`. The create request and list controller validate priority against the same enum. Document badges use the model's effective priority, and the list query filters and sorts the existing `documents.priority` column before pagination.

A read-only check of the configured MySQL connection found zero native documents whose stored priority was Low, ignoring letter case and surrounding spaces.

## Behavior

- Create Document offers Normal, High, and Urgent in that order. Normal is the default, and a valid selection survives validation errors. The create endpoint rejects Low.
- The filter offers All priorities, Normal, High, and Urgent. Highest priority first uses Urgent, High, then Normal. Lowest priority first reverses that order. Latest activity remains the default list sort and breaks ties during priority sorting, followed by document ID.
- The reusable badge shows Normal in neutral gray, High in amber, and Urgent in red. Lists and Dashboard Recent Documents place the badge beside the tracking number, below the title.
- Stored Low values on native documents are treated as Normal for display, filtering, and sorting. The stored value is preserved. Historical records without a reliable priority remain unspecified, and unknown priorities sort after known priorities in both directions.
- The dashboard urgent count continues to use the current user's actionable Incoming queue. The Normal compatibility mapping does not contribute to that count.

## Files changed

- `app/Support/DocumentPriority.php` defines the supported options and the stored-value mapping.
- `app/Models/Document.php` applies that mapping to SQL filters and sorting.
- `resources/views/components/document-priority.blade.php` removes the Low badge style.
- `tests/Feature/DocumentWorkflowTest.php` verifies the supported options, rejection of Low input, and read compatibility with previously stored Low values.

The existing forms and validation rules pick up the enum changes. No migration, backfill, or record update was performed.

## Verification

- All 182 Laravel tests passed with 1,954 assertions using isolated SQLite fixtures. Coverage includes default and retained form selections, validation, per-priority badges, shared Normal ranking for native Low and Normal rows, filtering before pagination, unspecified historical records, and the dashboard urgent count.
- The production frontend asset build passed with `npm.cmd run build`.

For a manual check in a test workspace, send a document at each supported priority, then open Outgoing and Dashboard Recent Documents. Apply each priority filter and try both priority sorts. Use a fixture with a stored Low value to confirm it appears under Normal and retains Low in storage.
