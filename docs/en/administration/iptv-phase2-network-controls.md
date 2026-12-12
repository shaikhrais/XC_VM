# Phase 2.2–2.6: isolated network controls and recovery tests

All features are **opt-in dry-run models** or test harnesses. No live XC_VM router, licence handling, database schema or existing endpoint has been altered.

| Component | Implemented behavior | Validation |
|---|---|---|
| Redis reservation | One atomic Lua operation for expiry, selection, reserve and release; real Redis server clock; no unsafe local fallback | Concurrent 600 requests, 50 identical retries, expiry, eligibility and simulated failover; PHP adapter test |
| Placement | Forecast projected ingress/egress, share existing feed, avoid unavailable/unauthorized nodes, offer advisory only | PHP tests for overload, source ingest requirements and ordered forecasts |
| Load balancing | Redis selects low projected utilization and accounts for 20% headroom | 500 accepted of 600 parallel requests across 3+1+1 Gbps; no extra reservations |
| Media failover | Kill one official fanout daemon; clients explicitly reconnect to two survivors | 200 simultaneous synthetic viewers, 120 affected, 80 unaffected, target 100/100 surviving node allocation |
| MAIN recovery | Review readiness using fencing, replica lag, backup restore, cluster identity, activation and approval | Advisory tests, no promotion |
| Channel rights | Approved record, time window, region and node intersection with existing account eligibility | Denial on absent, unapproved, expired, territory or feed mismatch |

## Run tests

The dedicated GitHub Actions workflow starts an isolated Redis server on loopback and separately runs three official fanout daemons using a pinned release and synthetic video. No actual customer account or persistent server is used. In the local workspace Unix sockets are restricted; use the CI results as the executed integration evidence.

```sh
php tools/iptv_capacity/test_bandwidth_reservation.php
php tools/iptv_capacity/test_phase2_operations.php
# Requires an isolated test Redis instance, never production:
IPTV_TEST_REDIS_PORT=16379 python3 -m unittest discover -s tools/iptv_capacity -v
IPTV_TEST_REDIS_PORT=16379 php tools/iptv_capacity/test_redis_adapter.php
```

The Redis ledger intentionally scans the test namespace hash; test workloads are bounded. A production implementation needs capacity-counter reconciliation, sorted expirations, snapshot freshness ownership, Redis HA, concurrency and outage testing at scale, and an explicit rollout flag. No module may bypass native authorization, stream source permissions or vendor activation. Automatic redistribution here means advisory placement plus explicit client reconnection in the test environment, not seamless live migration.

Full activated XC_VM MAIN/LB integration remains deferred under the operator's local/CI-only instruction. Central-server redundancy is only a readiness policy; actual replica/fencing/restore testing requires real infrastructure.

## Verified CI results

[GitHub Actions run 48919126788](https://github.com/shaikhrais/XC_VM/actions/runs/48919126788): both jobs PASSED.

- Real Redis concurrency: 500 of 600 parallel reservations accepted, exactly 300/100/100 by node; 50 concurrent identical retry requests produced one reservation.
- All 22 Python tests (17 prior regressions, 5 Redis tests), 26 PHP bandwidth checks, 23 PHP operations checks and real PHP Redis adapter test passed.
- Official fanout: 100/100, 300/300 and 500/500 media clients succeeded. Maximum aggregate client payload throughput was 3675.41 Mbps locally.
- Controlled node process loss: 120/120 affected clients reconnected, 80 unaffected clients stayed connected, surviving nodes each carried 100 viewers. A decoded sample showed moving video.
- Scope: three instances on one CI host, synthetic media, eight-second load windows and explicit reconnection. No physical network benchmark, licensed cluster integration, central promotion, or actual channel-rights administration was performed.
