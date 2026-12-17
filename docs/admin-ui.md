# Admin screens

**WooCommerce > AI Abilities** has five tabs and a Connect wizard. The menu item shows a badge
with the number of pending approvals. All data comes from the [admin REST API](rest-api.md).

## Overview

- Connection status: the last call, how long ago, from which client and as which user.
- **Pause all AI access**: the global kill switch. While paused, every managed ability call is
  refused with `store_abilities_paused`. The button turns into **Resume AI access**.
- Calls today (compared with yesterday), denials today by reason (rate-limited, disabled,
  paused, not allowed), pending approvals with the age of the oldest, and p95 latency over 24 h.
- Most used abilities over 7 days, with errors and a share bar.

## Abilities

Every managed ability, ours and WooCommerce's, with search and Source / Type filters.

| Column | Meaning |
| --- | --- |
| On | Switch the ability on or off. Destructive abilities start off. |
| Limit / hr | Calls per hour per user (0 = unlimited). Saved when the field loses focus. |
| Approval | `Required` for every write; `n/a` for reads. It cannot be turned off. |
| Calls (7d) | From the audit log. |

## Activity log

Every call, including denials, errors and approval holds. Filter by period (1 h, 24 h, 7 days,
30 days), status and ability; pages of 50. **Export CSV** downloads up to 1,000 rows for the
current filters. Click a row to see its full redacted input, result, client and duration.

## Approvals

Write requests wait here. Each card shows who asked and when, when it expires, the fields that
will be written, every guardrail check (green or red) and the agent's reason.

- **Approve & publish** (coupons) or **Approve & run** (held WooCommerce writes) carries the
  request out. An optional note is saved with the decision.
- **Edit draft** opens the draft coupon in the editor, to adjust it before approving.
- **Reject** closes the request and moves its draft to the trash.

Filter by pending (default), approved, rejected, expired or all. The tab badge and the menu badge
show the pending count.

## Settings

- **Redaction level**: strict, partial (default) or off. A warning is shown for off.
- **Keep the activity log for**: 1–365 days (default 30).
- **Requests expire after**: 1–168 hours (default 24).
- **Coupon guardrails**: maximum percentage, maximum fixed amount, latest expiry, maximum total
  uses, code prefix.

Per-ability switches and limits live on the Abilities tab; the kill switch on the Overview.

## Connect wizard

Opened from **Connect an AI client** on the Overview. Four steps:

1. **Agent user**: creates the `ai-agent` user with the AI Agent role (or reuses it).
2. **Password**: creates an application password for it, named after the client. The plain
   password is shown once and never stored by the plugin.
3. **Add to your client**: generates the config for Claude Desktop (`mcpServers` JSON), Claude
   Code (`claude mcp add …`), Cursor / VS Code, or a raw HTTP request (endpoint and Basic auth
   header). The stdio clients use the `@automattic/mcp-wordpress-remote` proxy through `npx`
   (Node.js 22+).
4. **Test**: polls every 5 seconds for the first call from the agent user, and offers **Run
   server-side test**, which runs `store-health` as the agent user to prove its permissions work.

The wizard warns when application passwords are unavailable (plain HTTP without
`WP_ENVIRONMENT_TYPE=local`) or the MCP Adapter plugin is not active. **Connected clients** lists
the agent's application passwords with when they were created and last used, and a one-click
**Revoke**.
