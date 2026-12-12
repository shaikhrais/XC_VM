# IPTV extension — final CI release validation report

## Release decision

**CI candidate only. Not approved for production deployment.** The operator selected local/CI-only development. All new functionality is in isolated source additions and test/preview entry points; no actual XC_VM playback route, customer endpoint, license mechanism or live payment service has been replaced. The original upstream main remains at `46673dad5d1352cd0ccb42de13f805848677a20c`.

## Scope and repository

- Fork: [shaikhrais/XC_VM](https://github.com/shaikhrais/XC_VM)
- Upstream: Vateron-Media/XC_VM
- Development: `development/phase-5`
- Tested extension commit: `9ef9701491bcf30c5c868e1840a69870b1528a4b`
- Initial Phase 5 run: [48922086318](https://github.com/shaikhrais/XC_VM/actions/runs/48922086318)
- Final hardened CI run: [48922939280](https://github.com/shaikhrais/XC_VM/actions/runs/48922939280)
- Lockfile review branch/run: [audit/phase-5-lockfiles](https://github.com/shaikhrais/XC_VM/tree/audit/phase-5-lockfiles), [48923088461](https://github.com/shaikhrais/XC_VM/actions/runs/48923088461). The audited lockfiles are unchanged from upstream.
- Media component: official XC_VM Fanout v0.17.0 Linux amd64, checksum verified against the pinned release.

## Phase completion evidence (isolated development scope)

| Phase | Validated deliverables | Evidence |
|---|---|---|
| 1 | Capacity model, 17 offline checks, official local fanout media tests | [Run 48918096465](https://github.com/shaikhrais/XC_VM/actions/runs/48918096465) |
| 2 | Atomic Redis reservation model, load balancing, placement, rights and MAIN recovery advisories; real standalone node process loss/reconnect | [Run 48919126788](https://github.com/shaikhrais/XC_VM/actions/runs/48919126788) |
| 3 | Aggregate metrics adapter, analytics, peak history, forecast, QoE, cost, retention, read-only dashboard export | [Analytics](https://github.com/shaikhrais/XC_VM/actions/runs/48919507230), [Operations](https://github.com/shaikhrais/XC_VM/actions/runs/48920883368) |
| 4 | Signed synthetic payment/renewal/refund fixtures, SQLite event journal, customer scope, operator reports and support queue, two HTML previews | [Run 48921743320](https://github.com/shaikhrais/XC_VM/actions/runs/48921743320) |
| 5 | Consolidated regression, defensive input hardening, backup/recovery, Redis outage/restart, source rollback, extended standalone load | [Run 48922939280](https://github.com/shaikhrais/XC_VM/actions/runs/48922939280) |

## Capacity assumptions

Example network: independent 3 + 1 + 1 Gbps upload links, 80% safe usable bandwidth, constant 8 Mbps per viewer.

| Node | Nominal upload | Safe egress | 8 Mbps sessions |
|---|---:|---:|---:|
| Hamilton | 3 Gbps | 2.4 Gbps | 300 |
| Toronto | 1 Gbps | 0.8 Gbps | 100 |
| Cloud | 1 Gbps | 0.8 Gbps | 100 |
| Total | 5 Gbps | 4 Gbps | 500 |

Worst case loss of the 3 Gbps node leaves 200 safe viewer slots. A 1,000-subscriber service targeting 300 concurrent Full HD viewers would therefore be 100 viewer slots short during that outage. Shared ingest saves upstream bytes but does not reduce unicast viewer egress. These are planning figures, not WAN measurements.

## Final test matrix

| Concurrent clients | Window | Successful | Failed | Aggregate payload | Min client rate | Max daemon RSS | Max avg daemon CPU |
|---:|---:|---:|---:|---:|---:|---:|---:|
| 100 | 30 s | 100 | 0 | 658.91 Mbps | 6.454 Mbps | 49.25 MiB | 4.16% |
| 300 | 30 s | 300 | 0 | 1987.92 Mbps | 6.621 Mbps | 71.16 MiB | 10.01% |
| 500 | 30 s | 500 | 0 | 3370.91 Mbps | 6.734 Mbps | 79.33 MiB | 17.08% |
| 500 | 60 s | 500 | 0 | 3213.23 Mbps | 6.391 Mbps | 79.32 MiB | 16.45% |

All media stages used synthetic video and actual standalone daemon processes on one GitHub-hosted runner, with private Unix sockets. Resource values are sampled daemon RSS and average CPU percentage of one logical core, not whole-system utilization. Aggregate payload rates are not physical WAN speeds, latency, sustained 8 Mbps encoding guarantees or a long-duration soak.

## Failover and recovery

Controlled loss of the Hamilton-labeled standalone process began with 120/40/40 active clients. All 120 affected client connections dropped as expected, all 120 explicitly reconnected, and the other 80 stayed connected. Final surviving allocations were 100/100, with zero lost reconnections and a decoded moving-video sample. Automatic XC_VM routing and geographically separated failover were not tested.

- Real disposable Redis: 600 concurrent reservation attempts; 500 accepted within the example 300/100/100 node limits, 100 rejected. Fifty equivalent retry requests collapsed to one pending reservation.
- Redis dependency outage: the CI-owned service was deliberately stopped; a reservation failed closed. A fresh isolated Redis instance was then started and successfully accepted new reservations. This is not Redis HA or production state recovery.
- SQLite snapshot: checksum, restore to a separate temporary file, integrity check, prior subscription/invoice/ticket data, and restored duplicate-event protection passed. Eight recovery checks. This is not an XC_VM MariaDB/cluster backup restore.
- Source rollback: a detached worktree at the preceding validated checkpoint was checked out and the subscription test rerun; main remained untouched.

## Defensive security and dependency review

- 23 defensive boundary checks passed: bounded inputs, eligibility, signed sandbox event timestamp and allowlist validation, account/operator scope and event replay protection.
- Structural check: 65 added files, including 13 extension runtime source files and eight CI workflows, reviewed; zero findings **within this ruleset**. Existing upstream files were not modified. This is not a vulnerability scanner or an independent penetration test.
- Public lockfile advisory review: Composer runtime lockfile returned 0 reported advisories and 0 abandoned packages; npm E2E test lockfile returned 0 reported vulnerabilities. This covers those lockfiles only, not all binaries, OS packages, vendored assets, or the closed-source `xcvm_core`.
- Defensive improvements: bounded reservation and analytics inputs, consistent multi-query SQLite snapshots, future settlement rejection, and per-run ownership verification before stopping disposable Redis.
- Existing license and activation requirements remain intact; no bypass or changes to public routing, authentication, or operational credentials.

## Tests and artifacts

- Final consolidated PHP checks: 169 checks across reservation, operations, analytics, business, recovery and defensive security. 24 Python tests ran including actual Redis tests. Separate adapter, rollback and live-media steps also passed, as recorded in CI.
- [Admin network dashboard preview](https://github.com/shaikhrais/XC_VM/actions/runs/48920883368/artifacts/16592229757)
- [Customer and operator business preview](https://github.com/shaikhrais/XC_VM/actions/runs/48921743320/artifacts/16594041622)
- [Lockfile audit summary](https://github.com/shaikhrais/XC_VM/actions/runs/48923088461/artifacts/16593433101)
- [Final security and CI-readiness artifact](https://github.com/shaikhrais/XC_VM/actions/runs/48922939280/artifacts/16594641979)
- [Final extended media results artifact](https://github.com/shaikhrais/XC_VM/actions/runs/48922939280/artifacts/16594518211)

Artifacts are time-limited; the versioned source, reports, and CI evidence remain available in the fork.

## Rollback checkpoints

| Checkpoint | Purpose |
|---|---|
| `rollback/phase-1-baseline` | Original upstream fork |
| `rollback/phase-1-live-media-validated` | Standalone media baseline |
| `rollback/phase-2-ci-validated` | Redis and node-loss test baseline |
| `rollback/phase-3-ci-validated` | Analytics and dashboard baseline |
| `rollback/phase-4-ci-validated` | Sandbox business validation baseline |
| `rollback/phase-5-initial-validated` | First 30-second release validation |
| `rollback/phase-5-ci-validated` | Final validated CI candidate and release report |

Rollback means inspect or check out the appropriate checkpoint separately, not force-reset a shared branch. Git rollback does not recover an actual service database. No production restore or deployment has been performed.

## Remaining production release gates

1. Provision licensed activated XC_VM MAIN and independent LB/proxy test hosts; validate authorized source rights and existing authentication, subscriptions and connection limits.
2. Wire reservation lifecycle, metrics, admin and customer controllers into upstream application with appropriate transactional storage, permissions and secure configuration.
3. Test actual WAN capacity, client routing/reconnect, multi-host failure, Redis HA, database failure and recovery; perform extended soak under representative mixed traffic.
4. Validate official payment-provider SDK and authorized sandbox account, taxes, refunds, real customer entitlement policy and privacy requirements; do not enable live payments.
5. Review upstream and proprietary components, dependency and OS advisories, secure deployment and access controls; complete production backup and recovery drill and independent security assessment.
6. Review operational costs and obtain explicit production release approval.

**Conclusion:** passing CI is evidence for the isolated extension and synthetic workloads. It is not certification of a complete integrated IPTV service; production readiness remains false.
