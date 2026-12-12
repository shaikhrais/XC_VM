# Phase 4.1: subscription lifecycle sandbox

An in-memory business-model sandbox manages synthetic subscription IDs, configured minor-unit prices and durations, invoice records, renewals, end-of-period cancellation and refunds. Exact duplicate event/invoice/refund retries are idempotent; conflicting IDs, incorrect amounts/currencies, over-refunds and live-mode events are rejected.

The model accepts **already verified synthetic events**, not raw Stripe webhooks, and never sends a payment, issues a refund, activates a real IPTV line, stores customer information or calls an external service. Refund accounting intentionally does not alter entitlement automatically; actual refund/access policy requires review. Month length is the chosen configured duration in the test fixture, not a promise of calendar-month billing.

```sh
php tools/iptv_capacity/test_sandbox_subscription.php
```

Future work: persisted transactional ledger with uniqueness constraints; sandbox gateway and authenticated webhook verification; secure customer portal; invoice and support workflows; approved real payment integration only after test and operator authorization.

## Verified CI

[Run 48921149553](https://github.com/shaikhrais/XC_VM/actions/runs/48921149553) passed all 18 subscription-model checks and offline regressions.
