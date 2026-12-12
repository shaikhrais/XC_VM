# Phase 3.1: read-only network analytics

The first analytics component calculates current aggregated viewer, ingress and egress counts, usable bandwidth, available headroom, per-node health, warning/critical budget alerts, historical peak and nearest-rank p95, and explicitly estimated shared-feed savings. It consumes only aggregate snapshots, with no customer identities or credentials.

Data freshness is explicit. Missing or stale metrics are not reported as zero; historical totals only use timestamps with a complete online-node sample set. Estimated unshared ingress must be supplied by the caller, and is not a measured cost saving.

```sh
php tools/iptv_capacity/test_network_analytics.php
php tools/iptv_capacity/network_analytics_cli.php tools/iptv_capacity/fixtures/network_analytics_demo.json
```

The fixture is synthetic (250 current viewers, 2 Gbps of egress, 4 Gbps safe budget). This module is not yet wired into the existing XC_VM admin panel. Next steps: secure read-only metrics adapter, measurement retention, operator dashboard, demand forecasting, quality-of-experience metrics, capacity/cost reporting and controlled provisioning. No production deployment.

## Verified CI

[Run 48919507230](https://github.com/shaikhrais/XC_VM/actions/runs/48919507230): all 17 analytics checks and sample report verification passed. Earlier PHP policy tests and 17 offline Python regression tests also passed; Redis tests were skipped in this job (passed in Phase 2).
