# Governance

Governance applies to every **managed** ability: ours (`store-abilities/*`) and WooCommerce's
(`woocommerce/*`). It is enforced by wrapping each ability's callbacks at registration time
(see [ADR 0001](adr/0001-wrap-callbacks-at-registration.md)).

## Call lifecycle

```
execute()
 ├─ permission wrapper ── Gate::check_access ── required_capabilities ── original permission_callback
 │                         (denials → audit log, once per request)
 └─ execute wrapper ───── Gate::check_runtime (paused? switched off? rate limit?)
                          RateLimiter::consume
                          original execute_callback (timed; exceptions become WP_Error)
                          AuditLog::record (ok / error)
                          Redactor::apply
```

Errors the agent can see:

| Code | HTTP | Meaning |
| --- | --- | --- |
| `store_abilities_paused` | 503 | The owner paused all AI access. |
| `store_abilities_disabled` | 403 | This ability is switched off. |
| `store_abilities_rate_limited` | 429 | Too many calls; `retry_after` seconds in the error data. |
| `ability_invalid_permissions` | 403 | Core's generic error when the user may not call the ability. |

### Who may call

A user needs the `sa_use_abilities` capability (the AI Agent role) or `manage_woocommerce`, plus
whatever the ability itself requires (for our read abilities: `view_woocommerce_reports`).

### Rate limits

A token bucket per user and ability: it holds `rate_limit` tokens and refills at `rate_limit`
per hour. `0` means unlimited. State is kept in a transient, so it uses the object cache when
one is installed.

## Audit log

Every governed call writes one row: `ok`, `error` (the ability returned a `WP_Error` or threw),
`denied` (with the reason), or `pending` (held for approval). Input is redacted before storage,
`result_summary` is the result's `summary` (or the error), `client_info` records the channel
(`mcp`, `rest`, `cli`, `php`) and user agent, and the client IP is stored only as an HMAC-SHA256
hash keyed with the site's auth salt.

Filters and actions: `store_abilities_audit_log_enabled`, `store_abilities_audit_logged`.

## Settings

All settings live in one option, `store_abilities_settings`, stored with `autoload = no`.

| Key | Default | Meaning |
| --- | --- | --- |
| `paused` | `false` | Global kill switch. When `true`, every managed ability is denied. |
| `abilities` | `{}` | Per-ability overrides: `{ "store-abilities/stock-low": { "enabled": true, "rate_limit": 60 } }` |
| `redaction` | `partial` | `strict`, `partial` or `off`. See the Redactor section. |
| `retention_days` | `30` | Audit log entries older than this are pruned (1–365). |
| `approval_expiry_hours` | `24` | Pending approvals expire after this (1–168). |
| `coupon` | see below | Guardrails for `coupon-create`. |

### Per-ability defaults

Defaults come from the ability's annotations, so abilities registered by other plugins get
sensible values without configuration:

| Kind | Enabled | Calls / hour / user | Approval |
| --- | --- | --- | --- |
| Read (`readonly: true`) | yes | 60 | no |
| Write | yes | 5 | **always** |
| Destructive write (`destructive` not `false`) | **no** | 5 | **always** |

Approval for writes cannot be turned off through settings.

### Coupon guardrails

| Key | Default |
| --- | --- |
| `max_percent` | 20 |
| `max_fixed` | 50 (store currency) |
| `max_expiry_days` | 60 |
| `max_usage_limit` | 500 |
| `code_prefix` | `AI-` |

## Tables

Created on activation, and upgraded automatically when `Installer::DB_VERSION` changes.

**`{prefix}sa_audit_log`**: `id`, `created_at` (UTC), `user_id`, `ability`, `source` (`ours` / `core`),
`status` (`ok` / `denied` / `error` / `pending`), `input_json` (redacted), `result_summary`,
`duration_ms`, `client_info`, `ip_hash`. Indexed on `created_at` and `(ability, created_at)`.

**`{prefix}sa_approvals`**: `id`, `created_at`, `expires_at`, `ability`, `requested_by`,
`payload_json`, `preview_json`, `object_type`, `object_id`, `status`
(`pending` / `approved` / `rejected` / `expired`), `decided_by`, `decided_at`, `note`.
`requested_by` is an addition to the plan, so the queue can show who asked.

## Redactor

`StoreAbilities\Governance\Redactor` masks personal data in every managed ability's output (ours
and WooCommerce's), and in the input stored in the audit log. It only changes string values and
keeps them strings, so redacted output still validates against the ability's output schema.

| Data | Matched by | `partial` (default) | `strict` |
| --- | --- | --- | --- |
| Email | keys containing `email`, any email in free text | `a***@g***.com` | same |
| Phone | keys `phone`, `mobile`, `tel`; `+`-prefixed numbers in free text | `***78` | same |
| Street address | keys `address`, `address_1`, `address_2`, `street`, … | `1***` | same |
| IP address | keys `ip`, `ip_address`, `customer_ip` | `192.168.x.x` | same |
| Names | `first_name`, `last_name`, `customer_name`, … | unchanged | `Alice S.` / `S.` |
| Postcode | keys containing `postcode` or `zip` | unchanged | `2***` |

`off` returns output unchanged. Input written to the audit log is always redacted at least at
`partial`. Card data is never read by any ability.

The `store_abilities_redacted_result` filter receives the redacted and the original result.

## AI Agent role and user

The agent connects as its own user, never as an administrator.

- Role `sa_ai_agent` ("AI Agent") with exactly three capabilities: `read`,
  `view_woocommerce_reports` and `sa_use_abilities`. It cannot edit posts, products or orders,
  or manage WooCommerce. Writes go through abilities, which hold them for approval.
- `AgentRole::ensure_user()` creates one user (`ai-agent`, email `ai-agent@agent.invalid`, random
  64-character password nobody knows) and marks it with the `_store_abilities_agent` user meta.
  The Connect wizard calls it and then creates an application password for that user.
- The agent user **cannot sign in with a username and password** (`wp_authenticate_user` returns
  an error) and cannot open wp-admin screens. It can only authenticate over REST with an
  application password.
- WordPress itself only offers application passwords over HTTPS, or on sites whose
  `WP_ENVIRONMENT_TYPE` is `local`.
- The role is created on activation and recreated on load if something removed it. Uninstall
  removes it.

## Retention and privacy

- **Daily maintenance** (`store_abilities_daily_maintenance`, Action Scheduler group
  `store-abilities`, 03:15 site time) deletes audit rows older than `retention_days`, in batches
  of 5,000. Other daily jobs hook into `store_abilities_maintenance`. Deactivation unschedules it.
- **Personal data export** (Tools > Export Personal Data): the user's audit rows (time, ability,
  status, redacted input, result, client).
- **Personal data erasure** (Tools > Erase Personal Data): deletes the user's audit rows and
  removes their user ID from approvals they requested or decided.
- A suggested paragraph is added to the privacy policy guide (Settings > Privacy).

## Approval queue

No write runs without a human decision.

- **Managed write abilities without their own flow** (for example `woocommerce/order-update-status`)
  are held by the Guard: the validated input is stored in `sa_approvals` and the agent receives
  `store_abilities_approval_pending` (HTTP 202) with the request ID, plus an instruction to tell
  the user and not retry. The audit log records the call as `pending`.
- **Approving** replays the stored input through the ability's original execute callback, as the
  approving user, and logs the result. A request can be decided once
  (`store_abilities_approval_closed` afterwards).
- **Our own write abilities** (`coupon-create`) set `meta.store_abilities.self_approval` and run a
  draft-then-publish flow instead: they create a draft, queue it, and register approve/discard
  handlers through `store_abilities_approval_handlers`.
- **Expiry**: requests expire after `approval_expiry_hours` (default 24). An hourly Action
  Scheduler job (`store_abilities_expire_approvals`) marks them `expired` and discards drafts;
  listing or deciding requests also expires overdue ones first.

Actions: `store_abilities_approval_created`, `store_abilities_approval_decided`.
