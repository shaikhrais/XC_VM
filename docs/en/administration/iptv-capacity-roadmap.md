# Multi-server IPTV development roadmap

Target: 1,000 registered subscribers, with peak concurrency measured rather than assumed. Use only authorized channel feeds and preserve XC_VM's AGPL licensing, existing attribution and vendor activation requirements.

## Phase 1 — planning and isolated simulation

- [x] Preserve upstream baseline at commit 46673dad5d1352cd0ccb42de13f805848677a20c.
- [x] Plan usable upload and worst single-node outage capacity.
- [x] Simulate mixed bitrate, shared feed accounting, connection admission against a capacity budget, disconnects and node loss.
- [x] Execute local unit tests against synthetic data.
- [x] Prepare pinned, checksum-verified standalone fanout release and local media harness.
- [x] Execute real standalone fanout tests: 100, 300, 500 clients passed in GitHub Actions run 48918096465.
- [ ] Provision an isolated full XC_VM test environment (deferred: operator selected local/CI-only) with supported PHP, MariaDB, Redis and authorized fanout/cluster activation.
- [ ] Run baseline upstream test suite and capture results.
- [ ] Validate 100, 300 and 500 concurrent viewers using controlled, owned test media.

See `docs/en/administration/iptv-staging-live-testing.md` for the live-test gate and recorded blocker. The Python simulation is separate from the production application. See `tools/iptv_capacity/README.md`. The unchecked items are required before declaring Phase 1 integration complete.

## Phase 2 — network controls

- [x] Prepare isolated Redis, placement, recovery and channel-rights components, plus live media process-loss test; dedicated CI run 48919126788 passed.

- [x] Implement isolated PHP bandwidth-reservation dry-run model (26 PHP checks and 17 regression tests passed in CI; live integration remains gated).

- [x] Validate Redis atomic bandwidth reservations (600 concurrent attempts, 500 accepted; 50 duplicate retries collapse to one).
- [ ] Integrate bandwidth reservations with existing routing, cluster admission and connection tracking; prevent double counting and release on disconnect or expiry.
- [x] Advisory ingress/egress-aware stream placement, PHP tests passed.
- [ ] Automatic stream placement using existing Placement Advice, initially dry-run; respect authorization and source limits.
- [ ] Overload prevention, configurable thresholds, and health-based placement.
- [x] Standalone live fanout process-loss and explicit reconnect: 120/120 affected viewers reconnected and 80 remained uninterrupted.
- [ ] Full cluster reconnection and node-failure tests, including capacity shortfalls and recovery.
- [x] MAIN recovery readiness decision (advisory; no promotion), tests passed.
- [ ] Central server redundancy and validated backup restore.
- [x] Isolated channel redistribution rights eligibility policy, tests passed.
- [ ] Integrate channel authorization/redistribution entitlement checks.

Gate: unit tests, integration tests with controlled media, and rollback demonstration. Preserve existing player compatibility and licensing.

## Phase 3 — operations and quality

- [x] Prepare offline Prometheus adapter, forecasts, aggregate QoE/cost/retention and responsive dashboard export (18 checks and export validation passed, run 48920883368).

- [x] Implement the initial read-only network analytics report and CLI; 17 analytics checks and sample report CI passed (run 48919507230).

- [x] Offline historical utilization and same-hour demand forecasting model.
- [ ] Connect measured concurrency and validate forecasts with live history.
- [x] Offline aggregate per-node ingress/egress and estimated shared-feed efficiency report.
- [ ] Connect production metrics and channel quality sources.
- [x] Offline aggregate start-failure and buffering ratios with sample-size warning threshold.
- [ ] Ingest real privacy-preserving player QoE counters.
- [x] Offline network payload-cost estimate and capacity shortfall advisory.
- [ ] Validate actual infrastructure cost and approved provisioning.
- [x] Standalone responsive read-only operational dashboard export.
- [ ] Wire secure operator dashboard into existing XC_VM admin UI after full integration tests.

Gate: test alerts, false-positive handling, metric retention and dashboard correctness.

## Phase 4 — business management

- [x] Prepare persistent sandbox SQLite business store, signed provider-shaped fixtures, customer/admin preview and support queue; 54 business checks and preview validation passed in run 48921743320.

- [x] Prepare isolated synthetic subscription lifecycle and invoice/refund ledger; 18 checks passed in run 48921149553.

- [x] Sandbox customer subscription lifecycle and scoped portal read model/preview.
- [ ] Integrate real customer authentication and portal controllers.
- [x] Signed synthetic gateway fixtures, SQLite invoice event store, idempotent renewal and refund handling.
- [ ] Test actual provider sandbox account with approved credentials and SDK.
- [x] Sandbox cash/refund and estimated contribution reports.
- [ ] Connect actual billing and costs after integration.
- [x] Scoped sandbox support ticket/queue and operator preview.
- [ ] Connect real CRM and notification services after approval.

Gate: sandbox transaction tests, privacy and account permission checks; do not accept real payments until approved separately.

## Phase 5 — release validation

- [x] Prepare defensive security hardening and additional 60-second 500-client stage; follow-up CI passed (run 48922939280).

- [x] Prepare consolidated CI regression, Redis dependency outage, SQLite restore, source rollback test, 30-second standalone load and process telemetry; first release CI passed (run 48922086318).

- [x] CI-only standalone load tests: 100/300/500 for 30 seconds and 500 for 60 seconds, all passed.
- [ ] Full XC_VM multi-host load and soak testing with representative WAN.
- [x] Standalone node-loss reconnect, real disposable Redis outage/restart, SQLite backup and source checkpoint rollback all passed.
- [ ] Full activated cluster and production data recovery drill.
- [x] Sampled daemon CPU/RSS and loopback payload rates in CI (not WAN).
- [ ] Confirm actual WAN upload, host CPU/RAM and authorized source capacity.
- [x] Defensive extension boundary tests, structural review and public lockfile audit passed.
- [ ] Independent full upstream, proprietary core, production access and rights review.
- [x] Final CI release report, rollback checkpoints, and evidence manifest.
- [ ] Production operator runbook and approved release criteria.

No production deployment is authorized by development/test commits. Retain checkpoints before each phase and do not merge or deploy unvalidated runtime changes.
