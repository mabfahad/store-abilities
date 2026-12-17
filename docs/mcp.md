# MCP

Store Abilities does not implement MCP itself. It registers abilities with the WordPress
Abilities API; the [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) serves them
to MCP clients.

## Default server

Every Store Abilities ability sets `meta.mcp.public = true` (and the core `meta.public`), so the
adapter's default server lists it:

```
https://your-store.example/wp-json/mcp/mcp-adapter-default-server
```

Agents use the adapter's three meta-tools there: discover abilities, get an ability's info,
execute an ability. The Connect wizard generates client config for this endpoint.

## Dedicated server

When the adapter is active, the plugin also creates a `store-abilities` server on
`mcp_adapter_init`:

```
https://your-store.example/wp-json/store-abilities/mcp
```

It lists our eight abilities directly as MCP tools, which saves the discover / get-info round
trips. The transport only accepts logged-in users who may use store abilities (the AI Agent role
or `manage_woocommerce`); governance applies exactly as on the default server.

Written against MCP Adapter **0.7.x**:
`create_server( id, namespace, route, name, description, version, transports, error_handler,
observability_handler, tools, resources, prompts, transport_permission_callback )`.

| Filter | Purpose |
| --- | --- |
| `store_abilities_mcp_server_enabled` | Return `false` to skip the dedicated server. |
| `store_abilities_mcp_server_tools` | Change which abilities are listed as tools. |
| `store_abilities_mcp_server_classes` | Swap the transport, error handler or observability classes if a later adapter version renames them. |

If `create_server()` returns an error it is written to the WooCommerce log, source
`store-abilities`.

## Connecting a client by hand

```json
{ "mcpServers": { "my-store": {
    "command": "npx",
    "args": [ "-y", "@automattic/mcp-wordpress-remote@latest" ],
    "env": {
      "WP_API_URL": "https://store.example/wp-json/mcp/mcp-adapter-default-server",
      "WP_API_USERNAME": "ai-agent",
      "WP_API_PASSWORD": "xxxx xxxx xxxx xxxx xxxx xxxx"
} } } }
```

Use `…/wp-json/store-abilities/mcp` as `WP_API_URL` for the dedicated server.
