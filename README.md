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
| `integration` | Permissions and the kill switch, per-ability switches, rate limits, audit log, redaction of results, agent login block, coupon drafts and the approval queue, order diagnosis and untrusted text, the admin REST API. |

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
