# Preproduction staging runbook and release gates

**Do not deploy live.** This document is a review checklist, not a completed staging installation. The development branch includes the native admin module, separate MariaDB sandbox adapter and native-routing observation hooks. All feature switches default off.

## Isolated environment requirements

- Approved, disposable MAIN and at least two independent LB/proxy Linux hosts (vendor-supported version). Use a private management network, secure admin access and no public player/customer traffic.
- Vendor-verified XC_VM source/build and legitimate activation for multi-server/fanout. Preserve attribution and existing license checks. Do not disable or circumvent vendor controls.
- Separate MariaDB and Redis test instances or private test databases with least-privilege accounts. No production credentials or backups in GitHub. Keep payment test credentials in approved secrets storage, not source.
- Test media generated locally, with explicit authorization for any other source. Record declared upload/download, network path, CPU/RAM, available bandwidth and source limits.
- Baseline deployment and rollback snapshot independently tested before enabling an extension. Installation on live services is not authorized.

## Default-off settings

| Process environment key | Default | Staging use |
|---|---|---|
| XCVM_IPTV_OPERATIONS_ENABLED | absent/0 | Opt-in native admin read-only report |
| XCVM_IPTV_BILLING_MARIADB_SANDBOX | absent/0 | Separate sandbox database only |
| XCVM_IPTV_ROUTING_SHADOW | absent/0 | Sampled aggregate observations; native route unchanged |
| XCVM_IPTV_ROUTING_SHADOW_SAMPLE | 1 when enabled | Explicit 1–100% sample setting; no public input |
| XCVM_IPTV_RESERVATION_STAGING | absent/0 | Selected-node reservation test bridge; no active playback integration |

These are operator-owned PHP process settings, never HTTP parameters. Do not enable them on live servers. The customer read model and reservation bridge do not register a public route or change entitlement.

## Staging test sequence

1. Verify native installation, activation and full baseline tests. Capture system configuration, version, backup checksums, and restore rehearsal. Check existing admin permissions, player authentication, expiry and connection limits.
2. Enable the read-only operations module on staging only. Compare native aggregate counters, actual guaranteed link speeds and timestamps; verify admin/reseller/customer isolation and no public token disclosures.
3. Create a separate sandbox billing database, apply the reviewed additive schema, test least-privilege access, duplicate events and recovery. Use official provider SDK with approved sandbox credentials, actual provider test webhooks, idempotent invoice/payment intent binding, cancellation/refund/entitlement policy. Do not enable real payments.
4. Enable low-rate native routing shadow only on staging. Compare native result, selected server, projected budget and latency; verify it cannot alter the route when disabled or Redis is unavailable. Integrate actual token admission and authoritative accounting handoff only after this evidence and a rollback design; no unsafe fallback or authorization bypass.
5. Load test owned video at 100, 300 and 500 clients with representative mixed bitrate and channel distribution. Measure real WAN ingress/egress, player buffer/failure, CPU/RAM, reconnect time, capacity and node/link failures. Run a multi-hour soak, not merely loopback tests.
6. Exercise actual LB loss, MAIN recovery, data replication, Redis HA and MariaDB recovery on separate hosts. Verify native authentication and connection counts during network partitions, correct fencing, rollback behavior, no split brain and no data loss beyond approved recovery criteria.
7. Validate upstream/proprietary/security and package requirements, secure configuration and access, operational monitoring, rights, privacy, billing and backups. Independent operator approval required before any production rollout.

## Evidence and rollback

Retain actual CI and staging artifacts without secrets, test results, approved configuration, restoration logs and regression diffs. Check out a validated rollback branch separately; never force-reset a shared branch. Git checkpoints do not restore actual pools or customer database state.

I1–I3 have local/CI validation. Full activated MAIN/LB staging, provider sandbox, WAN and operational release checks are pending external infrastructure and approvals. The native compatibility CI matrix is a further regression guard, not a full running licensed panel.
