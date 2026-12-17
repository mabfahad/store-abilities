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
