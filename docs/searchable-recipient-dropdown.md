# Searchable recipient dropdown

Create Document already had a searchable recipient picker with a separate hidden field for the employee ID. Individual Forward used a department-dependent native select. Bulk Forward used a search box followed by a native select. All three screens used the existing active department and employee directory.

## Implementation

- Extracted the Create Document picker into a Blade partial and JavaScript module shared by Create Document, individual Forward and bulk Forward. Each screen retains its existing department dropdown.
- The **Recipient employee** control accepts name searches and opens the department's recipient list on click. Arrow keys move through the options, Enter selects, and Escape or an outside click dismisses the list. Choosing an employee fills the input with the employee's name. Editing the name or changing departments clears the submitted ID.
- The option list scrolls in a native browser popover and opens above or below the input according to available viewport space. The list stays outside the modal's scroll clipping while keeping the control inside the modal. The shared control uses the existing search and chevron icons.
- Create Document still requires a chosen employee before its confirmation step. Both Forward confirmations stay disabled until an eligible employee is selected. The typed input has no form field name. Only the selected ID reaches the existing recipient validation and routing workflow.
- Server-side department and recipient validation, workflow authorization, native and historical forwarding, and existing audit behavior use the same code as before. No application schema changes were needed.

## Files

| Scope | Files |
| --- | --- |
| Shared picker | resources/views/documents/recipient-picker.blade.php, resources/js/recipient-picker.js |
| Create Document | resources/views/documents/create.blade.php, resources/js/document-create.js |
| Forward dialogs | resources/views/documents/destination-fields.blade.php, resources/views/documents/bulk-actions.blade.php, resources/js/routing-actions.js, resources/js/document-bulk-actions.js |
| Report | docs/searchable-recipient-dropdown.md |

## Verification

- The complete Laravel suite passed with 204 tests and 2,531 assertions, including native and historical forwarding, authorization, destination validation and deployment base paths.
- Production assets rebuilt successfully with npm run build.
- Microsoft Edge passed at 1440 ? 900 and 390 ? 660 using an isolated SQLite fixture. Verified the integrated search, department changes, disabled confirmation with unselected text, keyboard navigation, click-away dismissal, scrollable options and popup fit on all three screens. At 390 ? 660, Create Document, individual Forward and bulk Forward each completed against the fixture database.
- Browsers without the Popover API use a fixed-position popup. The fallback and physical mobile devices were outside the browser verification.
