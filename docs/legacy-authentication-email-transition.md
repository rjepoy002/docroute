# DocRoute v2 legacy authentication and email transition

**Verdict: PARTIAL.** The code and additive schema are deployed to the configured local `docroute_v2` database. Synthetic username login, credential migration, email ownership verification, email login, Google linking and revocation passed. No production employee was authorized or activated. The dedicated legacy reader is unconfigured locally, and the configured mailer is a log transport. The administrator-assisted ownership verification path is available after an employee has established an approved transitional sign-in.

## Original authentication and credential compatibility

The checked-out legacy `C:\xampp\htdocs\docroute\index.php` compares the submitted username and password directly to stored values in SQL. That checkout would fail to match the original plaintext input against the current bcrypt rows. The legacy refactor branch, including `actions/login.php` at commit `a15ac87`, detects recognized PHP hashes and calls `password_verify` on the submitted password verbatim. The historical migration utility in the same commit hashes the original stored password string with `password_hash` and applies no password preprocessing. Its README documents the hash upgrade. This inspection confirmed **94 bcrypt rows** and did not emit credential values.

The later handler contains a plaintext comparison and upgrade path for old installations. The v2 transition reads only recognized bcrypt credentials. Synthetic fixtures tested the verbatim procedure, including significant leading and trailing spaces. When Laravel uses bcrypt, the new hash retains bcrypt's 72-byte input behavior. The transitional login rejects NUL bytes and the unified request limits password input to 1,024 characters.

Neither inspected login handler enforces individual status or group eligibility. Elsewhere, the old application distinguishes Inactive from other statuses for administration and routing. V2 treats For Approval as requiring an explicit administrator decision. V2 also checks the source status and group flag on first credential read and rejects a username that matches more than one archive or live-source row.

## Eligibility and deployment state

| Local measure | Result |
|---|---:|
| Historical identity mappings retained | 94 |
| Individual records with Active or For Approval status | 76 |
| Individual candidates with a unique normalized username among all archived identities | 75 |
| Inactive individual identities held | 9 |
| Separate group identities held | 9 |
| Transitional sign-ins approved locally | 0 |
| Live legacy credentials migrated locally | 0 |
| Live email transitions completed locally | 0 |

Candidate counts are screening results. Each approval requires a signed-in administrator's current password, explicit confirmation, and independently checked eligibility evidence. Approval does not activate a never-migrated account. Successful first authentication verifies the source bcrypt value and activates the mapped historical account with a new Laravel hash. Revocation deactivates the placeholder, clears pending verification and remember credentials, and advances the session generation. Existing administrator and Google-linked credentials were preserved. No authorization was inferred from a legacy administrator flag.

The current population in scope consists of disabled reserved-domain placeholders. The transition will not overwrite the password or email of an existing real-email account. Native real-email login retains Laravel behavior. Legacy-era accounts already approved for direct email provisioning must have independently confirmed ownership, and linking or provisioning through Migration Review cannot bypass source inactivity or group restrictions. A mapped account with a locally unverified email cannot establish its first Google link through the transition.

## Implementation and database

- The unified sign-in form accepts email or username and retains password visibility, Forgot Password, Remember Me and CSRF. Login uses the existing generic credential error, identifier/IP throttling and session regeneration. Email-address syntax is checked using the same Laravel validator used at registration.
- The protected reader uses a dedicated connection with read-only transactions, separate database credentials and no fallback to the application database account. It looks up the original identity using the pinned username and ID, verifies recognized bcrypt, and releases the connection. Subsequent legacy sign-ins use the new Laravel hash and require no legacy connection. Local administrator revocation controls eligibility after credential migration.
- The additive migration adds `legacy_login_enabled`, `legacy_login_generation`, `legacy_credential_migrated_at`, and `email_migrated_at` to `legacy_identity_mappings`. The original username stays in the immutable user archive. `pending_transition_emails` stores each pending address, expiry and an optional SHA-256 digest of a random one-time code. It does not store the code itself.
- Profile Settings accepts an address after current-password proof inside the transaction. A pending address does not replace the authentication address. SMTP or another explicitly supported delivery transport can send a single-use code with a 30-minute expiry. In local log-mail mode no code is generated or sent. An administrator may confirm independently verified email ownership with the exact pending address, their own password and an audit evidence reference. Administrator-only requests created without mail expire after seven days.
- Ownership verification locks the mapping and account, checks the pending address and expiry, and relies on the unique users-email index as the final collision guard. It publishes the email and verification timestamp, turns off username login, updates mapping disposition, removes the pending record and appends an audit in one transaction. It preserves the account ID, current password and document ownership.
- The dashboard reminder opens Profile Settings for signed-in historical placeholders. It disappears after verification. Existing authorization and routing rules still apply, and sign-in alone cannot publish a route. The Users module exposes transition status filters, approvals, revocation and assisted verification. Audit records contain action, actor and evidence references without passwords or verification codes.

## Backup, recovery and verification

The protected destination backup was restored into isolated MariaDB on loopback port 33320 before applying the local schema. The file is `%LOCALAPPDATA%\DocRouteRecovery\legacy-20261202-095354\operational\auth-20261202-104232\docroute_v2.sql`. SHA-256 is `b8de6a5f3a53baa3caf2ab896d56946b9a8d6ebedc2e7f94c3b13b311ef62157`. Core-table checksums and identity mapping values matched the recovered copy. The isolated server was shut down after verification. For recovery, verify the dump hash and restore it into an empty isolated database before considering any live restoration.

| Check | Result |
|---|---|
| Laravel regression suite | **142 passed, 1,051 assertions**. Covers eligibility, failure and throttling, credential and session transition, pending and verified behavior, email uniqueness, stale-session revocation, password reset, Google linking and mapped ownership. |
| Isolated MariaDB concurrency | Actual SELECT-only reader verified a synthetic source record. Two simultaneous first sign-ins produced one credential migration audit. Two simultaneous valid email verifications for one address produced one winner. |
| Local schema and smoke checks | Migration and login, Users filters, protected account review and Migration Review rendering passed. Existing accounts, profile audits, native workflow data, operational ownership, archive rows and original source checksums matched the baseline. |
| Build | Vite production build, targeted Pint checks and Git whitespace checks passed. |

A live employee password, external Google OAuth exchange and external mail delivery were outside this verification.

## Remaining configuration

Configure the dedicated legacy host, port and reader credentials through the `LEGACY_AUTH_DB_*` environment variables in the deployment secret store. The reader needs only the `id`, `username`, `status`, `isgroup`, and `password` columns of `docrxzp_pal_db.dr_users` on the source server. Approve employees individually after authoritative evidence review. A duplicate username needs a separate identity resolution path.

For self-service verification, configure a real delivery transport and opt in with `LEGACY_AUTH_MAIL_ENABLED=true`. Keep administrator-assisted verification based on independently established ownership evidence when mail is unavailable.
