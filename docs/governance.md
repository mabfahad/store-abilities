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
