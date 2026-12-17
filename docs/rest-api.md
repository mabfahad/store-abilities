# Admin REST API

Namespace `store-abilities/v1`. Every route requires `manage_woocommerce`; the AI Agent user is
always refused (HTTP 403), even if someone grants it that capability. Browser requests use core's
cookie authentication with the `wp_rest` nonce.

The abilities themselves are **not** served here: agents use core's Abilities API routes
(`/wp-abilities/v1/abilities/{name}/run`) or the MCP Adapter.

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/overview` | Kill switch state, last call, today's counts vs yesterday, denials by reason, pending approvals, p95 latency (24 h), top abilities (7 days) |
| GET | `/abilities` | Every managed ability: source, type, destructive, enabled, rate limit, approval, calls in 7 days |
| POST | `/abilities` | `{ name, enabled?, rate_limit? }` |
| GET | `/activity` | Audit log. Params: `hours` (default 24), `status`, `ability`, `page`, `per_page` (≤ 1000). Totals in `X-WP-Total` / `X-WP-TotalPages` |
| GET | `/activity/{id}` | One row with full redacted input and result |
| GET | `/approvals` | `status`: `pending` (default), `approved`, `rejected`, `expired`, `all` |
| POST | `/approvals/{id}/approve` · `/reject` | `{ note? }`. Approve carries the request out |
| GET / POST | `/settings` | Redaction, retention, approval expiry, coupon guardrails. `paused` and per-ability values cannot be changed here |
| POST | `/pause` | `{ paused: bool }`: the global kill switch |
| GET | `/connect` | Agent user, its application passwords, whether application passwords and the MCP Adapter are available, the default and dedicated MCP endpoint URLs, first call since `since` (Unix time) |
| POST | `/connect/password` | `{ client }`: creates the agent user if needed and a new application password. The plain password is in the response once and never stored |
| DELETE | `/connect/password/{uuid}` | Revokes one of the agent's application passwords |
| POST | `/connect/test` | Runs `store-health` as the agent user and reports the result |

Application passwords are a WordPress core feature that is only available over HTTPS, or when
`WP_ENVIRONMENT_TYPE` is `local`. On a plain-HTTP development site add
`define( 'WP_ENVIRONMENT_TYPE', 'local' );` to `wp-config.php`.
