# Phase 5.1: CI-only release validation

The consolidated validation pipeline checks all isolated modules, a real disposable Redis instance, transactional SQLite backup and restore, the recorded rollback branch and a longer standalone fanout load test. It does not merge, deploy or publish any endpoint.

## CI gate

- Dependency outage: stop only the explicitly marked disposable CI Redis; verify the reservation adapter rejects admission rather than falling back to an unsafe process-local counter; restart a clean test instance and verify a new reservation.
- SQLite recovery: checksum a snapshot, change the source, restore into a separate temporary database, verify integrity and prior customer/invoice/ticket state plus duplicate-event protection.
- Source rollback: create a detached worktree at the recorded Phase 4 checkpoint and rerun a test. Verify the original upstream baseline on main is unchanged. No forced branch updates or destructive resets.
- Media: real pinned fanout on three processes with synthetic Full HD media, 100/300/500 viewers held for 30 seconds each, one controlled node loss and explicit reconnection. Sample per-process average CPU percentage of one logical core and peak sampled RSS. The test is loopback/Unix sockets on one hosted runner, not WAN or a long-duration soak.
- Readiness: validate the presence and pass flags of previously recorded CI evidence. This is an advisory evidence manifest, not a cryptographic attestation or permission to deploy.

## Production gates remain blocked

The operator chose local/CI-only. A production release requires a provisioned, licensed XC_VM test MAIN and actual load balancers, legitimate channel rights, WAN/latency and long soak tests, full routing/authentication and dependency integration, real authorized payment-provider sandbox testing, production database backup recovery, independent security and access review, and explicit release approval. Prior passing source-model and standalone tests cannot establish these properties.

CI artifacts contain synthetic test results only. Existing upstream files and licensing remain untouched.

## Security hardening and extended media run

The follow-up validation adds defensive input bounds, signature/event timestamp checks, transaction-consistent reads, a per-run disposable Redis ownership marker, 23 defensive boundary checks, an additive-source structural check, and a 60-second 500-client media stage. See [security review](iptv-phase5-security-review.md). No full upstream penetration test or CVE certification is claimed.

## Verified final CI

[Run 48922939280](https://github.com/shaikhrais/XC_VM/actions/runs/48922939280): both jobs passed, including 30-second 100/300/500-client stages, a 60-second 500-client stage, controlled node process loss and reconnect, dependency outage/restart, 8 SQLite recovery checks, rollback check, and security review. See [final release report](iptv-final-release-report.md) and [versioned CI evidence](iptv-phase5-ci-evidence.json). Production readiness remains false.
