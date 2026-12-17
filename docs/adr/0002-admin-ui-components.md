# ADR 0002: Admin UI with @wordpress/components, without DataViews

- Status: accepted
- Date: 2026-12-18

## Context

The plan calls for a React admin built with `@wordpress/components`, `@wordpress/dataviews` and
`@wordpress/scripts`, so it looks native in wp-admin.

WordPress 7.2 registers `wp-components`, `wp-element`, `wp-api-fetch`, `wp-i18n` and `wp-url` as
shared scripts, but **not** `wp-dataviews`. Using DataViews would mean bundling it, and with it a
second copy of a large part of `@wordpress/components`, into the plugin.

## Decision

Build the five tabs with `@wordpress/components` (TabPanel, Card, ToggleControl, SelectControl,
Button, Modal, Notice) and wp-admin's own `widefat striped` tables. Every runtime dependency is a
WordPress-provided script, so the plugin bundle stays small (about 15 KB) and follows the admin
theme.

## Consequences

- Filtering and paging in the Activity log and Abilities screens are implemented in the app
  (filters are sent to the REST API; paging uses `X-WP-Total`).
- If a later WordPress version registers `wp-dataviews`, the tables can move to DataViews without
  bundling it; the REST API already returns flat rows that fit its data model.
