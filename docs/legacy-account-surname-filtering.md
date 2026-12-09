# Historical account surname filtering

December 7, 2026

**Status — implemented and verified by automated tests and a read-only check against the live v2 database.**

Profile Settings now loads up to six suggestions when an unlinked user selects **Link Account**. Administrators and regular users use the same endpoint. The picker shows full names, departments, and designations when available. It uses the saved profile name and returns the requested empty-state message when no accounts match.

The server folds case and collapses whitespace before matching. Exact surnames rank first. A partial surname match requires a contiguous sequence of whole surname components, with spaces and hyphens treated as component boundaries and at least three non-space characters in the shorter name. For example, `Rosario` matches `Del Rosario`, while `Rosariosa` does not. Within each surname tier, an exact first name ranks before a shared leading given name. Remaining ties follow the surname, first name, and legacy ID ordering.

Only mapped and unclaimed identities that match are sent to the browser or assigned selection tokens. After a successful profile save, the modal clears its suggestions and reloads them from the server the next time the picker opens. If a surname changes while an older picker remains open, submission returns the user to fresh suggestions. The claim still uses the existing transaction, reservations, and conflict notification. No schema, Google Sign-In, or routing changes were needed.

## Verification

- Google onboarding and profile picker feature tests passed with 17 tests and 335 assertions. Coverage includes normalized surname matching, first-name ranking, exact and partial matches, unrelated and claimed account exclusion, the no-match state, administrator linking, profile edits, stale selections, and immediate historical document and queue-count updates.
- The complete regression suite passed with 178 tests and 1,759 assertions.
- The Vite production build and `git diff --check` passed.
- A read-only check against the live v2 database rendered the administrator's picker fragment and found zero matches for the saved surname. The previously linked employee still bypassed the picker and retained 292 historical documents, with 245 incoming, 2 outgoing, 96 pending, and 0 unseen.
- Manual browser verification is pending. No live claim, commit, or push was performed.
