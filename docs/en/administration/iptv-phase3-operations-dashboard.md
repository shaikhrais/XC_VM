# Phase 3.2: operational reports and dashboard export

The read-only extension consumes locally provided aggregated data. It does not connect to live XC_VM, publish an admin endpoint, scrape with credentials, or change production.

- XC_VM Prometheus adapter: recognizes only the configured node IDs and expected server metrics, converts bytes/sec to decimal Kbps, rejects duplicate/non-finite metrics, reports incomplete metrics as missing.
- Demand forecast: nearest-rank p95 of same-UTC-hour daily maxima, only after at least three distinct historical days. A sample data forecast is a planning estimate, not a promise.
- Cost estimator: integrates aligned payload rates over observed intervals and excludes gaps beyond the configured interval. Uses operator-supplied currency and price/GB, not provider billing.
- QoE: aggregate playback-start failures and buffering ratios, with minimum start count before alerts.
- Retention: bounded, deduplicated aggregate observations; unknown fields are not retained.
- Provisioning: recommendation only; infrastructure must be approved separately.
- Dashboard: local, responsive HTML export with metrics, data coverage, node table, capacity, history, forecast, QoE and cost. No external resources, interactive server actions or customer identities.

## Test and preview

```sh
php tools/iptv_capacity/test_operations_insights.php
php tools/iptv_capacity/render_admin_dashboard.php tools/iptv_capacity/fixtures/operations_dashboard_demo.json > dashboard.html
python3 tools/iptv_capacity/test_dashboard_output.py dashboard.html
```

The CI workflow uploads the generated synthetic-data preview as an artifact. The fixture is illustrative; no pricing or actual demand claim is made. A production metrics ingestion service, retention storage, dashboard authorization, visualization usability testing, and real QoE sources remain required before live use.

## Verified CI

[Run 48920883368](https://github.com/shaikhrais/XC_VM/actions/runs/48920883368) passed all 18 operational insights checks, dashboard export validation, 17 analytics checks, 26 bandwidth checks, 23 operations policy checks and 17 offline Python regressions. The 5 Redis tests were skipped here; they passed in the Phase 2 Redis job.

[Download the synthetic-data dashboard ZIP](https://github.com/shaikhrais/XC_VM/actions/runs/48920883368/artifacts/16592229757). Generated preview artifact retained for 14 days. Source and fixture remain in GitHub to reproduce it.
