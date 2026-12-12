# Phase 2.1: bandwidth reservation dry-run model

The new standalone PHP class `BandwidthReservationBudget` models pending reservations in Kbps. It accepts only node identifiers already eligible for the authorized request; it does not grant authorization or modify existing XC_VM routing. It computes a conservative upload budget, uses current egress plus pending reservations, and rejects insufficient headroom, offline nodes, stale/future telemetry, high CPU and max-client exhaustion. It chooses the lowest projected utilization; an existing shared feed is a tie breaker.

Pending reservations are process-local, have an explicit TTL, and can be released. Repeated equivalent requests are idempotent. A retry can move to a healthy eligible node if its previous reservation is not usable. This is not cross-process coordination or a live failover implementation.

## Tests

```sh
php -l src/Domain/Cluster/BandwidthReservationBudget.php
php tools/iptv_capacity/test_bandwidth_reservation.php
python3 -m unittest discover -s tools/iptv_capacity -v
```

GitHub Actions: **[IPTV Phase 2 - bandwidth reservation dry-run tests, run 48918481068](https://github.com/shaikhrais/XC_VM/actions/runs/48918481068)** — PASSED. PHP 8.3.6 syntax checks, all 26 PHP checks and 17 Phase 1 Python regression tests succeeded. The standalone PHP test includes 26 checks, including 500 reservations across 3+1+1 Gbps links and rejecting a 501st 8 Mbps viewer with 20% headroom.

## Remaining integration gate

- Preserve existing license, authorization, geo/ISP and source entitlement rules.
- Replace the process-local ledger with a correctly serialized/atomic shared reservation mechanism using the existing cluster connection lifecycle. Test simultaneous admissions, retry, expiry and reconciliation.
- Reconcile pending bandwidth reservations with observed egress without double-counting or deleting reservations before the stream is accounted for.
- Integrate only after full XC_VM activated staging has passed. Local/CI-only scope currently allows isolated model tests, not actual dynamic playback routing.
- Roll back by restoring the phase checkpoint or reverting the feature commit; no existing XC_VM runtime file was modified.

Pending Phase 2 work includes automatic placement dry-run, controlled node failure/reconnect tests, central redundancy and rights verification. No production server or customer account is involved.
