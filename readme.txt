=== Store Abilities for WooCommerce ===
Contributors: mabfahad
Tags: woocommerce, ai, mcp, diagnostics, abilities
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let AI agents diagnose orders, report sales and stock, and draft coupons, with your approval, through the WordPress Abilities API and MCP.

== Description ==

Ask Claude, ChatGPT or any MCP client questions like "Why did order #1234 fail?", "What's running low on stock?" or "How were sales last week?" and get an answer backed by your store's own data: order notes, payment gateway logs, background jobs and WooCommerce Analytics.

You stay in control of what the agent may see and do.

= What the agent can do =

* **Diagnose an order**: ranked likely causes with evidence (declined cards, blocked payment webhooks, unpaid orders cancelled by the hold-stock timer, stock problems, invalid coupons, checkout errors, failed background jobs, undelivered emails), a timeline and suggested next steps.
* **Scan failed orders** over a period, grouped by cause, with the failure rate.
* **Summarise sales**: net and gross sales, orders, average order value, refunds and best sellers, compared with the previous period.
* **List low stock** with days of cover.
* **Check refunds** on an order.
* **Explain a coupon**: usage, restrictions and why it may not apply.
* **Check store health**: ten checks including HTTPS, pending database updates, HPOS sync, WP-Cron, Action Scheduler and fatal errors.
* **Draft a coupon** within limits you set. It stays a draft until you approve it.

= What you control =

* A restricted **AI Agent** user and role that can read reports but cannot sign in to the dashboard or change anything directly.
* A **kill switch** that stops all AI access at once.
* Per-ability **on/off switches** and **hourly limits**, also for WooCommerce's own abilities.
* An **approval queue**: every change waits for you. Approve, edit the draft or reject.
* **Redaction** of customer emails, phone numbers, addresses and IPs before anything leaves your site.
* An **activity log** of every call, including refused ones, with CSV export.
* **Coupon guardrails**: maximum discount, expiry and usage.

Text from order notes and logs is passed to the agent as untrusted data and never mixed into summaries, which protects against instructions hidden in customer notes.

= Connecting an AI client =

Go to **WooCommerce > AI Abilities** and click **Connect an AI client**. The wizard creates the agent user and an application password and gives you ready-to-paste settings for Claude Desktop, Claude Code, Cursor or any HTTP client. Requires the [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin to `/wp-content/plugins/store-abilities` or install it from the Plugins screen, then activate it.
3. Install and activate the WordPress MCP Adapter plugin.
4. Go to **WooCommerce > AI Abilities** and follow **Connect an AI client**.

== Frequently Asked Questions ==

= Can the AI change my store without asking? =

No. The only write ability, coupon creation, makes a draft that does not work at checkout until you approve it. The agent user cannot approve its own requests, sign in to the dashboard or use WooCommerce's write abilities without approval.

= What customer data does the AI see? =

By default emails, phone numbers, street addresses and IP addresses are masked in every result. Strict mode also shortens names and masks postcodes. You can turn redaction off in Settings if your AI provider is allowed to process personal data.

= Does it work without HTTPS? =

Application passwords, which AI clients use to sign in, require HTTPS. On a local development site, set `WP_ENVIRONMENT_TYPE` to `local` in `wp-config.php`.

= How do I stop all AI access? =

Click **Pause all AI access** on the Overview tab. Every call is refused until you resume.

= What happens to my data when I delete the plugin? =

The activity log, approval queue, settings and the AI Agent role are removed, and unapproved draft coupons are moved to the trash. Published coupons and orders are kept. The agent user's passwords are revoked; the user is deleted unless it authored content you kept.

= Does it support HPOS? =

Yes. It is compatible with WooCommerce's High-Performance Order Storage and the legacy posts storage.

== Screenshots ==

1. Overview: connection status, calls, denials, pending approvals and latency.
2. Abilities: switch each ability on or off and set hourly limits.
3. Approvals: review an AI-drafted coupon against your guardrails.
4. Connect wizard: ready-made settings for your AI client.

== Changelog ==

= 0.1.0 =
* Eight abilities: order-diagnose, failed-orders-scan, sales-summary, stock-low, refund-status, coupon-insights, store-health and coupon-create.
* Diagnosis engine with ten rules and untrusted-text separation.
* Governance: AI Agent role, kill switch, per-ability switches and hourly limits, audit log, redaction and approval queue.
* Admin screens under WooCommerce > AI Abilities with a Connect wizard.
* Optional dedicated MCP server.
* Privacy exporter and eraser, log retention.
* WP-CLI: `wp store-abilities seed` for demo data.
