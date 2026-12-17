# ADR 0001: Enforce governance by wrapping callbacks at registration

- Status: accepted
- Date: 2026-12-18

## Context

Governance (switches, rate limits, approvals, audit, redaction) has to apply to our abilities
**and** to abilities other plugins register, especially the `woocommerce/*` ones. The Abilities
API offers several extension points:

- `wp_register_ability_args` (filter, 6.9): change an ability's arguments before it is built.
- `wp_ability_permission_result`, `wp_pre_execute_ability`, `wp_ability_execute_result`
  (filters, 7.1).
- `wp_before_execute_ability` / `wp_after_execute_ability` (actions, 6.9).

`wp_after_execute_ability` only fires after a successful run, so denials and errors would be
missing from the audit log. The 7.1 filters are not available on 6.9, which we support.

## Decision

Hook `wp_register_ability_args` on `plugins_loaded` (before `wp_abilities_api_init`) and, for
every managed ability (`store-abilities/*` and `woocommerce/*`), replace:

- `permission_callback` with a closure that runs the Gate, then the original callback, and logs
  any denial;
- `execute_callback` with a closure that holds writes for approval, times the call, logs the
  result (including `WP_Error`) and redacts the output.

Since WordPress 7.2 an ability can declare `required_capabilities` instead of a permission
callback. Core checks those *before* the callback, so a missing capability would bypass our
wrapper and go unlogged. The wrapper therefore moves `required_capabilities` into its own check.

### Which check runs where

Core turns any permission failure into a generic `ability_invalid_permissions` error, so an agent
cannot tell "paused" or "retry in 40 seconds" from "not allowed". The REST `run` route also calls
`check_permissions()` twice (once in the route, once inside `execute()`). So:

- the **permission wrapper** only answers "may this user call it at all?" (agent capability or
  `manage_woocommerce`, the moved `required_capabilities`, the ability's own callback). It has no
  side effects besides logging a denial once per request;
- the **execute wrapper** checks the kill switch, the per-ability switch and the rate limit, takes
  the rate-limit token, and returns specific errors the agent can act on.

## Consequences

- One code path for every managed ability, on every supported WordPress version.
- Redacted output must still match the ability's `output_schema`: the Redactor only masks string
  values and never changes the shape.
- Abilities registered before our filter is attached are not governed. We attach on
  `plugins_loaded`, which runs before `wp_abilities_api_init`.

## Environment notes (development store)

- The development store runs WooCommerce 9.9.8, which predates the canonical `woocommerce/*`
  abilities (10.9). Governance of core abilities is implemented against the namespace and is
  exercised in tests with a stand-in ability.
- The MCP Adapter is optional rather than a `Requires Plugins` dependency, so the plugin can be
  activated and tested without it. Abilities carry `meta.mcp.public` so the adapter picks them up
  as soon as it is installed.
