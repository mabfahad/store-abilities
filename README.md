# Store Abilities for WooCommerce

Store diagnostics, insights and AI-agent guardrails for WooCommerce, exposed through the
[WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/) and MCP.

Ask Claude, ChatGPT or any MCP client "Why did order #1234 fail?" or "What's running low?" and
get an answer backed by the order's notes, gateway logs and background jobs. The store owner
decides what the agent may see and do, and every write waits for their approval.

## Features

**Abilities** (`store-abilities/*`), summary-first and schema-typed. See [docs/abilities.md](docs/abilities.md).

| Ability | Type | Answers |
| --- | --- | --- |
| `order-diagnose` | read | Why an order failed, is stuck or was cancelled: ranked causes with evidence, a timeline and next steps. |
| `failed-orders-scan` | read | Failed and stuck orders over a period, grouped by cause, with the failure rate. |
| `sales-summary` | read | Net and gross sales, orders, AOV, refunds and top products, compared with the previous period. |
| `stock-low` | read | Low, out-of-stock and backordered products with days of cover. |
| `refund-status` | read | Refunds on an order and what is still refundable. |
| `coupon-insights` | read | A coupon's usage, restrictions, revenue influenced and why it might not apply. |
| `store-health` | read | Ten checks: HTTPS, versions, pending DB updates, HPOS sync, WP-Cron, Action Scheduler, webhooks, template overrides, fatal errors. |
| `coupon-create` | write | Drafts a coupon inside the owner's guardrails and queues it for approval. |

**Diagnosis**: ten rules (declined payments, blocked webhooks, unpaid timeouts, stock, coupons,
checkout fatals, failed background jobs, email failures, status mismatches). Text from notes and
logs is returned only in `untrusted`, never in summaries. See [docs/diagnostics.md](docs/diagnostics.md).

**Governance** for every managed ability, including WooCommerce's own: a least-privilege AI
Agent role that cannot log in, a kill switch, per-ability switches and hourly limits, an audit
log, redaction (strict / partial / off), and an approval queue for writes. See
[docs/governance.md](docs/governance.md).

**Admin** at WooCommerce > AI Abilities: overview, abilities, activity log with CSV export,
approvals, settings, and a Connect wizard that sets up Claude Desktop, Claude Code, Cursor or
any HTTP client. See [docs/admin-ui.md](docs/admin-ui.md).

**MCP**: works with the WordPress MCP Adapter's default server, and adds a dedicated
`store-abilities` server when the adapter is active. See [docs/mcp.md](docs/mcp.md).

## Requirements

- WordPress 6.9+ (Abilities API)
- WooCommerce 9.0+
- PHP 8.1+
- To connect AI clients: the [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter),
  and HTTPS (or `WP_ENVIRONMENT_TYPE=local`) for application passwords.

## Documentation

| Doc | |
| --- | --- |
| [architecture.md](docs/architecture.md) | How the pieces fit. |
| [abilities.md](docs/abilities.md) | Every ability's input, output and examples. |
| [diagnostics.md](docs/diagnostics.md) | Diagnosis rules and how to add one. |
| [governance.md](docs/governance.md) | Settings, call lifecycle, errors, audit, redaction, approvals, privacy. |
| [admin-ui.md](docs/admin-ui.md) | The admin screens. |
| [rest-api.md](docs/rest-api.md) | The admin REST API. |
| [mcp.md](docs/mcp.md) | Connecting MCP clients. |
| [seed.md](docs/seed.md) | Demo data. |
| [evals/README.md](evals/README.md) | Eval suites. |
| [adr/](docs/adr) | Architecture decisions. |

## License

GPL-2.0-or-later

## Development

```bash
composer install        # dev tools only: the plugin itself has no runtime dependencies
npm install
npm run build           # builds the admin app into build/
npm run start           # rebuilds on change
```

The admin screen lives at **WooCommerce > AI Abilities**.

### Tests

```bash
composer install
npx wp-env start                       # WordPress + WooCommerce in Docker
npx wp-env run tests-cli --env-cwd=wp-content/plugins/store-abilities vendor/bin/phpunit
```

Without wp-env, point the WordPress test library at a separate, empty database: copy
`vendor/wp-phpunit/wp-phpunit/wp-tests-config-sample.php`, fill in the database and `ABSPATH` of
a spare WordPress core download, then run
`WP_PHPUNIT__TESTS_CONFIG=/path/to/wp-tests-config.php WC_PLUGIN_FILE=/path/to/woocommerce.php vendor/bin/phpunit`.
The suite drops and recreates its tables on every run, so never use a site's own database.

| Suite | Covers |
| --- | --- |
| `unit` | Masking, redaction levels, periods, coupon guardrails, failure classification, rate limits. |
| `integration` | Permissions and the kill switch, per-ability switches, rate limits, audit log, redaction of results, agent login block, coupon drafts and the approval queue, order diagnosis and untrusted text, the admin REST API, uninstall. |

`composer lint` (WordPress Coding Standards) and `composer analyse` (PHPStan level 6) must pass too.

### End-to-end tests

```bash
npx wp-env start
npx playwright install chromium
npm run test:e2e
```

They log in to wp-env as `admin` / `password`. To run them against another site, set
`WP_BASE_URL` (a path such as `http://localhost/mysite` works) and `WP_USERNAME` /
`WP_PASSWORD`. The tests put back what they change: pause is resumed and the edited hourly
limit is restored.

### Continuous integration

`.github/workflows/ci.yml` runs on every push and pull request: PHP syntax on 8.1, WordPress
Coding Standards, PHPStan, the JS and style linters and the build; then, in wp-env, PHPUnit,
the eval contract checks on seeded data, and the Playwright suite.
