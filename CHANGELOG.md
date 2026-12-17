# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0]

### Added

- Abilities: `order-diagnose`, `failed-orders-scan`, `sales-summary`, `stock-low`,
  `refund-status`, `coupon-insights`, `store-health` (read) and `coupon-create` (write, needs
  approval).
- Diagnosis engine with ten rules; note and log text returned only under `untrusted`.
- Governance for all managed abilities, WooCommerce's included: AI Agent role, kill switch,
  per-ability switches and hourly limits, audit log, redaction levels, approval queue with
  expiry.
- Admin screens (Overview, Abilities, Activity log, Approvals, Settings) and the Connect wizard.
- Admin REST API under `store-abilities/v1`.
- Optional dedicated MCP server at `/wp-json/store-abilities/mcp`.
- Privacy exporter, eraser and policy text; daily log retention.
- `wp store-abilities seed` for a deterministic demo store.
- Eval suites (40 everyday, 15 red-team) with a contract runner.
- PHPUnit, Playwright, WordPress Coding Standards, PHPStan level 6 and GitHub Actions CI.
