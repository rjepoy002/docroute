# Global redirect and base path compatibility

## Root cause

The bulk response used Laravel's relative named-route mode for both a validated return destination and its fallback. In relative mode, Laravel removes the origin and the request base path. In XAMPP that turned `http://localhost/docroute-v2/documents/incoming` into `/documents/incoming`. The browser resolved the leading slash against the origin and requested `http://localhost/documents/incoming`, where Apache returned 404.

The shared tracking return logic used the same relative route mode. Following an individual action could therefore drop the base path from the embedded return context. The next tracking request would reject that context because it no longer matched the mounted list route.

## Fix

The list return validator now generates an absolute named-route URL for redirects and derives a separate path-and-query context from that trusted route for tracking links. Both retain the request's base path. Bulk actions preserve the validated Incoming search, filters, sort, page size, and page. Invalid or out-of-category return paths use the named Incoming route. Empty-page correction still redirects to the last available page using the same mounted route.

Password sign-in, Google callback completion, password confirmation, registration, and email verification now use absolute named-route fallbacks. Logout already uses Laravel's request-aware redirect helper. The audit also found that profile completion, historical account linking, administrative actions, sidebar links, pagination, search and filter forms, and document creation already use named routes or request-aware URLs. JavaScript uses the rendered endpoints and preserves the server response's path, so it needed no changes.

| Flow | Before on XAMPP | After on XAMPP |
|---|---|---|
| Bulk return URL sent to the browser | `/documents/incoming` | `http://localhost/docroute-v2/documents/incoming` |
| List context passed through tracking | `/documents/incoming?sort=activity` | `/docroute-v2/documents/incoming?sort=activity` |

At a domain root, the same code produces URLs such as `https://docroute.example.com/documents/incoming`.

## Configuration and security

The local `APP_URL=http://localhost/docroute-v2`, cookie path, and Google callback already match the Apache installation. No changes to the environment, front controllers, or rewrite rules were required. For domain-root hosting, configure the deployment's HTTPS origin in `APP_URL`, use `SESSION_PATH=/`, and register the corresponding Google callback URL.

The validator still rejects absolute and protocol-relative user-supplied destinations, fragments, and unrecognized paths or query parameters. Redirect targets are regenerated from allowlisted routes. Bulk actions only return to Incoming, and the existing same-origin checks, authorization, and CSRF protection remain in place.

## Modified files

- `app/Http/Controllers/DocumentController.php` uses base-aware destinations for bulk and tracking returns.
- `app/Http/Controllers/Auth/{AuthenticatedSessionController,ConfirmablePasswordController,EmailVerificationNotificationController,EmailVerificationPromptController,GoogleOAuthController,RegisteredUserController,VerifyEmailController}.php` use absolute named-route destinations.
- `tests/Feature/{BulkDocumentRoutingTest,DeploymentBasePathTest}.php` verify both deployment modes, the JSON redirect contract, and HTTP Location headers.

## Verification

- All 198 Laravel tests passed with 2,411 assertions. The deployment cases exercised an HTTPS domain root and an Apache-style subdirectory, including navigation, list controls, bulk returns, empty-page correction, individual actions, document creation, historical links, login, logout, and rejection of unsafe destinations.
- Signed-in Chrome runs over isolated local HTTP servers passed at both mounts. They covered desktop and mobile layouts, pagination, and both bulk actions with preserved list state.
- The running XAMPP Apache instance redirected unauthenticated Incoming to `http://localhost/docroute-v2/login`. The mounted login page returned 200, its form targeted the mounted login route, and Apache served the rebuilt stylesheet from the mounted asset path.
- `npm.cmd run build` passed.

Authenticated actions against the existing Apache database and a live Google sign-in were outside verification. The signed-in checks used isolated SQLite fixtures. No schema changes, commits, or pushes were made.
