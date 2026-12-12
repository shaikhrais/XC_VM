# Phase 4.2–4.6: business management sandbox

This isolated development layer covers customer-scoped subscription and invoice summaries, synthetic signed payment/renewal/refund events, a transactional SQLite event journal, operator revenue and estimated contribution reports, and a customer-scoped support ticket workflow.

- The simulator uses integer minor currency units and a configured plan duration.
- Signed synthetic fixtures use a raw-body timestamp/v1 HMAC convention and reject stale, modified and live-mode events. The Stripe-shaped adapter normalizes only paid invoices and succeeded refunds with explicit server-controlled invoice/payment-intent bindings. No Stripe API requests, actual checkout or real webhooks are performed. Before integration, use the official provider SDK and actual sandbox credentials with a pinned API version.
- SQLite write transactions serialize duplicate deliveries. The event journal and global invoice/refund claim keys prevent double renewal, cross-subscription invoice reuse and double refunds. This is an isolated schema, not the live MariaDB schema; production migrations/transactions and recovery tests remain necessary.
- Portal methods require a trusted account ID from a future authenticated controller. Operator report and support queue require a trusted permission result. Neither is a public endpoint or a replacement for real RBAC.
- Refund accounting does not automatically revoke access. Actual refunds and entitlement decisions are not connected.
- Reporting separates currencies and labels net cash and estimated contribution; it is not accounting profit, tax reporting or an issued invoice.
- Support queues can be consumed by a future CRM integration. No messages are sent and no external CRM is connected.

## Reproduce

```sh
php tools/iptv_capacity/test_sandbox_subscription.php
php tools/iptv_capacity/test_sandbox_business.php
php tools/iptv_capacity/test_stripe_sandbox_adapter.php
mkdir -p /tmp/iptv-business-preview
php tools/iptv_capacity/render_business_previews.php /tmp/iptv-business-preview
python3 tools/iptv_capacity/test_business_previews.py /tmp/iptv-business-preview
```

CI exercises independent concurrent PHP processes against the same temporary SQLite database and generates two read-only responsive HTML previews using synthetic data.

References: [Stripe webhook management](https://docs.stripe.com/events/manage-webhook-endpoints), [invoice object](https://docs.stripe.com/api/invoices/object), [refund object](https://docs.stripe.com/api/refunds/object). Actual provider sandbox credentials, persistent XC_VM integration, customer authentication, webhook delivery tests, taxes, and review of business/access policy are still required before deployment. Keep local/CI-only scope.

## Verified CI

[Run 48921743320](https://github.com/shaikhrais/XC_VM/actions/runs/48921743320) passed all 18 subscription checks, 25 SQLite business store checks, 11 signed Stripe-shaped sandbox checks and both preview validations. Twelve independent processes delivered one event concurrently: one applied, eleven recognized it as duplicate. The prior offline policy and analytics regressions also passed.

[Download customer and operator preview ZIP](https://github.com/shaikhrais/XC_VM/actions/runs/48921743320/artifacts/16594041622), retained for 14 days. Reproducible source remains in the fork.
