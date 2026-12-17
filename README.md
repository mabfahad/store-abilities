# Store Abilities for WooCommerce

Store diagnostics, insights and AI-agent guardrails for WooCommerce, exposed through the
[WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/) and MCP.

> Work in progress. See the plan in `docs/` as it lands.

## Requirements

- WordPress 6.9+ (Abilities API)
- WooCommerce 9.0+
- PHP 8.1+

## License

GPL-2.0-or-later

## Development

```bash
composer install        # optional: Composer autoloader (a fallback autoloader is built in)
npm install
npm run build           # builds the admin app into build/
npm run start           # rebuilds on change
```

The admin screen lives at **WooCommerce > AI Abilities**.
