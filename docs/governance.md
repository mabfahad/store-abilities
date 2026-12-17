# Governance

Governance applies to every **managed** ability: ours (`store-abilities/*`) and WooCommerce's
(`woocommerce/*`). It is enforced by wrapping each ability's callbacks at registration time
(see [ADR 0001](adr/0001-wrap-callbacks-at-registration.md)).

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
