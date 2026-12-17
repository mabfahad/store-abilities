# Architecture

Store Abilities sits between an MCP client (Claude Desktop, Claude Code, ChatGPT, Cursor)
and WooCommerce. It adds two things the platform does not ship:

1. **Task-shaped abilities** that answer a store owner's question in one call, with evidence.
2. **Governance** for every managed ability, ours and WooCommerce's own.

```
MCP client  (store owner asks in plain language; the model picks abilities)
     │  MCP  (STDIO → @automattic/mcp-wordpress-remote, or direct HTTP)
     ▼
WordPress MCP Adapter  (default server, or the optional `store-abilities` server)
     │  HTTPS + Application Password of a least-privilege "AI Agent" user
     ▼
┌──────────────────────── Store Abilities plugin ────────────────────────┐
│  Gate          Abilities       Redactor        Approvals      Audit log │
│  on/off,       8 task-shaped   masks PII,      draft-then-    every     │
│  role, rate    abilities       marks untrusted publish queue  call      │
└────────────────────────────────────────────────────────────────────────┘
     │  Abilities API (WordPress 6.9+)
     ▼
WooCommerce + WordPress  (CRUD classes, Analytics lookup tables, WC_Logger,
                          Action Scheduler, HPOS)
```

## Code layout

| Path | Responsibility |
| --- | --- |
| `store-abilities.php` | Plugin header, autoloader, bootstrap |
| `src/Plugin.php` | Wires components into WordPress |
| `src/Abilities/` | One class per ability, all extending `AbstractAbility` |
| `src/Diagnostics/` | Order timeline builder and the pluggable cause rules |
| `src/Governance/` | `Gate`, `RateLimiter`, `Redactor`, `ApprovalQueue`, `AuditLog` |
| `src/Mcp/` | Optional dedicated MCP server |
| `src/Admin/`, `src/Rest/` | Admin screen and its REST endpoints |
| `src/Cli/` | `wp store-abilities` commands (seed data for evals) |
| `assets/src/` | React admin app (`@wordpress/scripts`) |
| `tests/`, `evals/` | PHPUnit tests and LLM eval sets |

## Data model

Two custom tables, created on activation:

- `{prefix}sa_audit_log`: one row per ability call, including denials and errors.
- `{prefix}sa_approvals`: write requests waiting for a human decision.

Settings live in one non-autoloaded option, `store_abilities_settings`.

## Request lifecycle

1. The MCP Adapter calls `WP_Ability::execute()`.
2. Our permission wrapper asks the **Gate**: is the ability switched on, is the global kill switch
   off, is the user allowed, is the rate limit OK? Denials are written to the **audit log**.
3. The original permission callback runs.
4. Our execute wrapper either holds the call in the **approval queue** (writes) or runs it,
   times it, writes the audit log entry and passes the result through the **Redactor**.
5. Core validates the (redacted) output against the ability's output schema.

See `docs/adr/0001-wrap-callbacks-at-registration.md` for why governance wraps callbacks.
