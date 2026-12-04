# Paperless document creation and attachment foundation

## Status

Phase 1 is implemented and verified with isolated application tests and a synthetic Chrome fixture. Deployment to the operational database and verification on physical mobile devices are pending.

## Inspection findings

- `DocumentController` and `SendDocumentRequest` shared recipient eligibility with the forwarding workflow. Active departments and active employees or administrators were already filtered, and the workflow rechecked eligibility before assigning the document.
- `DocumentWorkflow` reserved a native tracking number before the transaction that created the document, first route, and audit events. This ordering intentionally preserves a reservation if the later transaction fails.
- The existing Blade layout, Tailwind styles, icon component, native dialogs, and Vite bundle provided the UI conventions. Native and migrated documents already shared an authorized details page and tracking timeline.
- The Laravel `local` disk points to `storage/app/private`. The public storage link points to a separate directory. The existing root Apache rewrite rules deny direct requests into `storage`.
- The configured application URL is `http://localhost/docroute-v2`. The XAMPP Apache configuration includes an SSL configuration file, but a trusted HTTPS deployment on an employee device was outside the test environment.

## Implementation

The Create Document form groups document information, optional attachments, and routing. Department and employee search filters narrow the available choices. Changing department clears the chosen employee. The confirmation dialog shows the routing summary and displays the attachment count when applicable. Confirmation sends a single multipart request. Recoverable validation and upload-limit errors leave the fields and selected files in the open form.

Users can add files in batches, review images or PDFs, and remove individual items before sending. The document details page displays an attachments section only when there are attachments. The same section provides preview and download links. Attachments stay on the document when it moves through routing.

### Database and failure handling

Migration `2026_12_04_000000_add_document_attachment_support` adds optional document type, a priority default of Normal, and a nullable creation token to the v2 documents table. The sender and token have a composite unique index. The new `document_attachments` table uses UUIDs, foreign keys to the v2 document and uploader, and a unique display order per document. It stores a filename, storage path, detected MIME type, byte size, source, order, and creation time.

Files are staged under `storage/app/private/document-attachments/<uuid>` with private visibility. The workflow commits attachment metadata in the existing document, assignment, and audit transaction. It removes staged files when storage or database work fails. A retry of the same form uses the same sender-scoped token and returns the original document if it already committed. Concurrent retries can consume an extra tracking-number reservation, consistent with reserving numbers before the transaction. A sudden process shutdown or a filesystem that refuses cleanup may require operational reconciliation.

The migration ran in isolated SQLite tests. Apply it to the target DocRoute v2 database before serving the updated code. This implementation run made no changes to operational documents or the legacy source database.

### Validation, authorization and configuration

- Server-side validation checks the upload and detects MIME from file contents. Supported types are PDF, JPEG, PNG, and WebP. A filename or a browser-supplied MIME value cannot establish the server MIME type.
- Counts and sizes are checked per document, and an expected file count catches incomplete browser submissions. The existing required title, active department, and active recipient in the selected department remain enforced.
- Preview and download run the existing document view policy on each request and look up the UUID through the authorized document’s attachment relationship. Responses stream privately with the stored MIME and send `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`. Preview requests do not mark a route seen. The feature exposes no endpoint to replace or delete sent attachments.

| Environment setting | Default |
| --- | --- |
| `DOCUMENT_ATTACHMENT_MAX_FILES` | 10 |
| `DOCUMENT_ATTACHMENT_MAX_FILE_KIB` | 10240 (10 MiB) |
| `DOCUMENT_ATTACHMENT_MAX_TOTAL_KIB` | 51200 (50 MiB) |

XAMPP PHP currently reports `upload_max_filesize=40M`, `post_max_size=40M`, and `max_file_uploads=20`. To use the full 50 MiB aggregate, set the active web PHP `post_max_size` above 50 MiB, for example `64M`, with room for multipart encoding. The current single-file and file-count values already cover the application defaults. No explicit Apache `LimitRequestBody` setting was found in the inspected configuration. Any upstream request limit must also cover the target size. No PHP, Apache, certificate, or environment file settings were changed.

### Camera

Take Photo requests video on demand with a rear-facing preference and no microphone. The live dialog provides a positioning guide and a camera switch when the device list offers another camera. Capture preserves aspect ratio, caps the longest edge at 2400 pixels, and encodes JPEG at quality 0.88. The user can accept or retake each page. Accepted live captures receive names such as `Document_Page_01.jpg`.

Capture, close, switching, initialization failure, and page exit release camera tracks. A stream that resolves after cancellation is immediately stopped. The native capture input remains available when browser live capture is blocked or the user declines permission. Live browser camera access needs a secure context such as trusted HTTPS or localhost. A phone visiting an HTTP LAN hostname or IP ordinarily needs the fallback.

Browser PDF rendering and the native device picker depend on platform support. A native picker may return HEIC on some devices. HEIC is outside the supported types, so select a JPEG or PNG if needed. A page refresh or opening a new form after session expiry requires reselecting local files. Type and priority are persisted metadata in this phase.

## Files

| Change | Paths |
| --- | --- |
| Created | `app/Http/Controllers/DocumentAttachmentController.php`, `app/Models/DocumentAttachment.php`, `config/document-attachments.php`, `database/migrations/2026_12_04_000000_add_document_attachment_support.php` |
| Created | `resources/js/document-attachments.js`, `resources/js/document-camera.js`, `resources/js/document-create.js`, `resources/views/documents/attachment-preview.blade.php`, `resources/views/documents/attachments.blade.php` |
| Created | `tests/Feature/DocumentAttachmentTest.php`, `docs/paperless-document-creation-phase1.md` |
| Modified | `app/Http/Controllers/DocumentController.php`, `app/Http/Requests/Documents/SendDocumentRequest.php`, `app/Models/Document.php`, `app/Services/DocumentWorkflow.php`, `routes/web.php` |
| Modified | `resources/css/app.css`, `resources/js/app.js`, `resources/views/components/docroute-icon.blade.php`, `resources/views/documents/create.blade.php`, `resources/views/documents/show.blade.php` |

## Verification

| Check | Result |
| --- | --- |
| Complete Laravel suite, in-memory SQLite | 174 passed, 1,692 assertions |
| Focused attachment coverage | 5 passed, 63 assertions. Covers mixed uploads, MIME spoofing, file and total size, count and incomplete uploads, retry, authorization and document scoping, forwarding, and storage and transaction failure cleanup. |
| Build and style | Vite production build, scoped Pint check, and Git whitespace check passed. |
| Headless Chrome with isolated Blade fixture | Checked 320 px layout, recipient reset, mixed attachment previews and removal, confirmation cancellation, repeated confirmation clicks, and retaining fields and files after a synthetic 422. |
| Simulated camera in Chrome | Checked no camera request before clicking, rear-facing preference, no audio, switch and track release, capture, retake, multiple pages, Escape cancellation, permission denial, and insecure-context fallback. |
| Physical devices | Pending. Native picker behavior, physical rear camera selection, document readability, permissions, and reliable stream release need an Android or iOS device on the staging HTTPS URL. |

## Manual staging checks

1. Apply the additive migration to the staging v2 database and deploy the rebuilt assets. Sign in as an existing test employee with a complete profile.
2. Send a document with no attachments. Repeat with only a description and the required title and routing fields. Check the confirmation summary and resulting document.
3. Add a PDF and several supported images across separate selections. Preview both formats, remove one file, then cancel confirmation and verify it sends nothing. Confirm again and check the files, order, and filenames on the document details page.
4. Receive and forward the document to another test employee. Verify that the new recipient can preview and download the same attachments and that an unrelated user receives a denial for both file URLs.
5. On a physical phone with a trusted HTTPS origin, open Take Photo. Capture, retake, accept two readable pages, try switching lenses, then cancel and verify the camera indicator turns off. Deny permission and try the native picker; repeat with live camera disabled on a test HTTP LAN origin.
6. Check a near-limit multipart upload on staging after PHP is configured. Verify an oversized request leaves form entries and selected files available for correction.

## Recommended next phase

Run a staging mobile pilot and measure photo readability, upload time, and storage growth. Use those results to define attachment retention and decide whether page organization or supplemental attachments should come next.

