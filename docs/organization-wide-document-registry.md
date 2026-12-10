# Organization-wide document registry

## Discovery and tracking

All Documents now lists native, historical and continued documents across PALECO for signed-in employees with active, verified accounts and completed profiles. Previously, employees saw only documents covered by their existing workspace authorization. The administrator list retains its existing organization-wide access.

The registry uses the approved metadata fields. It shows tracking numbers, title, sender and current holder, departments, priority, effective routing status, creation and last activity dates. Read-only tracking adds a timeline with sender, recipient, departments, routing status and timestamps. Archived events use the existing matched or manually resolved history. The view renders approved routing events and omits seen events, title-change events and unrecognized legacy log statuses. Missing historical names, departments or dates remain missing.

Unresolved routing projections, raw migration-review records without a validated state, and review-held current assignments remain visible only through the existing workspace or administrator rules. A resolved historical projection can appear in the registry even when its original import marker is still set to review. Unmatched archived logs and documents without a canonical DocRoute v2 row are outside the registry.

## Authorization

| Capability | Existing authorized workspace or administrator | Eligible employee outside that workspace |
| --- | --- | --- |
| Discover documents and see search totals | Existing access and expanded registry scope | Registry-eligible records only |
| Open tracking by list link, direct URL, or JSON-preferring request | Existing document detail access | Approved fields and routing timeline |
| View descriptions, document links, remarks and attachments | Existing document policy | Denied |
| Receive, Decline, Forward, Close, or use an administrative action | Existing assignment ownership, historical linkage, state and role checks | Denied |

DocumentPolicy has separate registry discovery and tracking abilities. The existing view policy still controls full details and attachment preview and download endpoints. Attachment links and storage paths are absent from read-only tracking. Direct file requests still verify document authorization and attachment ownership for every upload source, including scans and camera captures. Requests that ask for JSON receive the same authorization checks. The tracking endpoint renders the same filtered HTML view and exposes no document serialization.

Read-only tracking bypasses DocumentWorkflow::view. It reads an explicit set of document columns and a limited timeline, without loading descriptions, attachment records, raw audit values or archived remarks for display. It records no events and does not mark anyone's assignment seen. Authorized participants keep their existing view and action behavior. Historical account associations still determine operational access and projection ownership.

## Lists, navigation and historical records

The SQL registry scope is applied before search, filtering, ordering and pagination. Search matches the existing approved tracking number, title and author fields, including historical author and original tracking number. It does not match descriptions or routing remarks. Counts use the same authorized scope. Priority ranking and deterministic ID tie-breaking are unchanged. The page eager-loads its relationships and keeps the existing filtered pagination summary.

Native and continued historical rows share the canonical documents table. The unique legacy document identifier keeps continuation on one row, with current routing taking precedence over archived state. Legacy indicators remain. Incoming, Outgoing and Pending retain personal scopes and counters. The Incoming badge still measures only the viewer's unseen assignments. Historical Records remains absent from the sidebar and does not have a separate counter. Its list URL redirects to All Documents with validated filters, sorting and page state. Bookmarked tracking return links normalize to the registry breadcrumb. Route generation supports both mounted and domain-root URLs.

Bulk routing remains on Incoming and follows the existing per-document workflow, transaction and replay checks. Optional closing remarks, required Decline reasons and the shared recipient picker are unchanged. There were no schema changes or writes to the original legacy database.

## Files

| Area | Files |
| --- | --- |
| Discovery and tracking | app/Models/Document.php, app/Policies/DocumentPolicy.php, app/Http/Controllers/DocumentController.php, resources/views/documents/index.blade.php, resources/views/documents/list-table.blade.php, resources/views/documents/show.blade.php, resources/views/documents/tracking-overview.blade.php, resources/views/documents/tracking-event.blade.php |
| Regression coverage | tests/Feature/Auth/GoogleOnboardingTest.php, tests/Feature/DocumentAttachmentTest.php, tests/Feature/DocumentWorkflowTest.php, tests/Feature/LegacyRoutingContinuationTest.php, tests/Feature/DeploymentBasePathTest.php |
| Report | docs/organization-wide-document-registry.md |

## Verification and limitations

- Full Laravel suite passed on isolated SQLite fixtures with 207 tests and 2,641 assertions. Coverage includes cross-department and historical discovery, migration-review exclusions, registry read-only tracking, restricted data in HTML and JSON-preferring requests, direct attachment denial, individual routing authorization, seen-state isolation, personal queues, deduplication and mounted and root deployment links.
- Production assets rebuilt successfully with npm run build.
- Microsoft Edge passed at 1440 ? 900 and 390 ? 660 using synthetic fixtures. An unrelated employee opened read-only tracking from All Documents, returned through the filtered breadcrumb, and saw neither description nor routing controls.
- The approved sharing policy uses the existing migration-review and workspace restrictions. It adds no per-document confidentiality or publication controls. Historical display is limited to the information present in the archived or reconstructed record.
