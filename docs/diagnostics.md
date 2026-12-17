# Order diagnostics

`store-abilities/order-diagnose` answers "why did order #1234 fail or get stuck?". It gathers
evidence about one order, builds a timeline, runs a set of rules and returns ranked causes.

## Evidence

`StoreAbilities\Diagnostics\Context` loads, once per call:

| Evidence | Ref format | Source |
| --- | --- | --- |
| Order notes | `note:{comment_id}` | `wc_get_order_notes()` |
| Gateway log lines that mention the order | `wc_log:{source} {date} #{entry}` (file handler) or `wc_log:{source} #{log_id}` (DB handler) | `LogReader`; sources per gateway, plus any source containing the gateway ID |
| Extra evidence rules ask for (failed jobs, fatal errors, emails) | `action:{id}`, `wc_log:fatal-errors …` | loaded lazily with `Context::remember()` |

The evidence window runs from 15 minutes before the order was created to at least two days later
(or an hour after its last change). A log line belongs to the order when it mentions the order ID
or number next to the word "order", the transaction ID, or the Stripe intent or charge ID.

Gateway log sources can be extended with the `store_abilities_gateway_log_sources` filter.

## Timeline and untrusted text

`Timeline` turns each note and log line into an event with a **fixed label** chosen by pattern
(for example `status: pending → failed`, `gateway log: webhook problem`). The raw text is never
used as a label. It is returned in `untrusted.evidence`, keyed by the event's `ref`, together with
the customer's checkout note in `untrusted.customer_note`. A prompt-injection attempt in an order
note therefore only ever reaches the model as quoted data.

## Rules

Each rule implements `StoreAbilities\Diagnostics\Rule` and returns a `Cause` (id, confidence,
explanation, evidence refs, suggested actions) or `null`.

| Cause ID | Confidence | Fires when |
| --- | --- | --- |
| `payment_declined:{code}` | high if unpaid | A note or gateway log contains a decline (`insufficient_funds`, `expired_card`, `do_not_honor`, `authentication_required`, …) |
| `webhook_blocked` | high | Gateway log shows the payment succeeded and a webhook delivery failed (4xx/5xx, invalid signature), and the order is not paid |
| `payment_not_confirmed` | medium | Payment succeeded per the gateway (log, note or `_stripe_charge_captured`) but the order is not paid, and no webhook error was logged |
| `webhook_errors` | low | The order was paid but webhook errors were logged for it |
| `hold_stock_timeout` | high | WooCommerce's "Unpaid order cancelled - time limit reached" note |
| `stock_unavailable` | high | A note says a product was out of stock or did not have enough units |
| `stock_released` | medium | Stock was reduced and later restored while the order is unpaid, cancelled or failed |
| `coupon_invalid` | medium / low | A note or log line reports a rejected coupon (medium), or a coupon on the order was deleted, expired before the order date, or over its usage limit (low) |
| `checkout_fatal_error` | high if unpaid | The `fatal-errors` log has entries within 10 minutes of the order being created; the plugin or theme folders in the trace are named as suspects |
| `background_job_failed` | medium / low | Action Scheduler actions whose arguments reference the order failed (medium) or are more than an hour overdue (low) |
| `status_mismatch` | medium | The last "status changed to X" note does not match the current status: the status was changed outside WooCommerce's normal flow (import tool, direct database edit) |
| `email_failed` | high / medium | A failed email whose subject mentions the order number was recorded (high), or a note reports an email error (medium) |
| `awaiting_payment` | low | Pending or failed with no other evidence. Dropped when anything more specific is found |

Causes are sorted by confidence. Suggested actions from all causes are merged, without duplicates,
and capped at eight.

### Adding a rule

```php
add_filter( 'store_abilities_diagnosis_rules', function ( array $rules ) {
	$rules[] = new My_Gateway_Timeout_Rule(); // implements StoreAbilities\Diagnostics\Rule
	return $rules;
} );
```

A rule that throws is skipped; it does not break the diagnosis.

Rules that find evidence outside notes and gateway logs call
`$context->attach( $ref, $ts, $label, $source, $raw_text )`. The label (fixed text written by the
rule) goes into the timeline and the raw text into `untrusted.evidence`.

`payment_not_confirmed` / `webhook_blocked` do not fire when the status history shows the order
reached Processing or Completed at some point: WooCommerce did confirm the payment then.

## Email failures

WordPress keeps no record of failed emails. `MailFailureRecorder` listens to `wp_mail_failed`
and writes one WooCommerce log entry per failure, source `store-abilities-mail`:

```
Email failed: Could not instantiate mail function. | Subject: [Shop]: Your order #1234 has been received! | To: a***@g***.com
```

Recipients and any email addresses in the subject or error are masked before they are written.
The `email_failed` rule matches entries whose subject mentions the order number. Only failures
that happen after the plugin is activated are recorded.
