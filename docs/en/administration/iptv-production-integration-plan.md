# Production integration roadmap (no live deployment)

Base CI candidate: `468a66024a2fef707560b875bd133b14948b92b9`. Preserve main and the validated release candidate. All work is on `development/production-integration`; no production deploy, payment activation, real customer data, or license bypass.

| Integration phase | Goal | Gate |
|---|---|---|
| I1 | Native read-only admin operations module | Native module loader/router/RBAC tests; actual upstream metric format; default-disabled flag; preserve public metrics auth |
| I2 | Production storage and customer scope | Disposable MariaDB transactions and migrations, scoped account mapping, idempotency, backup/rollback, no live gateway |
| I3 | Native routing observability and reservation lifecycle | Observe only initially; existing authorization, country/ISP, source rights, native routing remain authoritative; real Redis and contention tests; feature disabled |
| I4 | Licensed full staging and integration | Activated isolated MAIN/LBs, legitimate activation, authorized synthetic test channels; actual end-to-end auth, route/load/failover, DB and Redis HA, provider sandbox credentials |
| I5 | Preproduction release gate | Independent upstream/security review, actual WAN capacity, long soak, verified production-style recovery, access/rights/billing approval, deployment runbook; no deployment |

The prior validated extensions are not automatically connected to playback. The lowest-risk native reporting integration is developed first because it does not change video delivery. Actual production readiness cannot be asserted until the full activated cluster and provider sandbox tests are available.

## I1 native operations integration

The module in `extensions/iptv-operations_53550/` uses XC_VM's native MAIN module loader, router, existing `servers` permission, and layout renderer. It registers no route or navbar item by default. The operator must explicitly set `XCVM_IPTV_OPERATIONS_ENABLED=1` in the serving PHP process environment on an approved staging install. This variable is absent by default; settings and HTTP parameters cannot enable it. Disable it and reload the staging worker configuration to withdraw the opt-in route, or disable the module through native module management. Do not set the flag on a live system.

The route is `iptv_operations` in the existing admin panel. It accepts GET only and reads native aggregate server inventory and the native Prometheus renderer in-process after the permission check. It does not change the public /metrics endpoint or bearer-token requirements, nor disclose credentials, raw source URLs or customer IDs. Capacity needs explicitly configured guaranteed upload; missing capacity is marked incomplete. Watchdog timestamps are used for freshness; online status and aggregate connection/traffic semantics are made explicit. Origin and proxy connections can represent the same viewer, so totals are *reported node connections*, not unique subscribers. The report does not pretend to have historical data when only a current observation is available.

The optional module is maintained as a separate package outside the core source tree. CI packages it for explicit installation through the native module-management process on an authorized staging node; core builds do not bundle or automatically discover it. The existing root ownership audit and core privilege boundary remain unchanged. Any future activation must follow the vendor's module and license process.

## Required external staging inputs

To finish I4/I5, provide an approved isolated Linux MAIN and LB/proxy topology (or explicitly approve using a disposable staging provider), legitimate cluster activation, allowed synthetic sources, declared actual upload limits, and approved Stripe sandbox credentials. Do not put production credentials or actual customer data in GitHub. If inputs remain unavailable, work is limited to local/CI integration and release readiness stays false.

## I1 validation

[Run 48924058332](https://github.com/shaikhrais/XC_VM/actions/runs/48924058332): native PHPUnit 36 tests/89 assertions passed, 17 analytics + 18 operations + 23 defensive checks passed, and 19 offline Python tests passed (five real-Redis tests skipped in this particular suite). [Review module archive](https://github.com/shaikhrais/XC_VM/actions/runs/48924058332/artifacts/16594589470). No installation or live deployment.

## I2 and I3 validation

[I2 MariaDB run 48924607011](https://github.com/shaikhrais/XC_VM/actions/runs/48924607011): 20 MariaDB/native account scope checks, 16-process duplicate event test, and previous regressions passed. [I3 native routing run 48924926487](https://github.com/shaikhrais/XC_VM/actions/runs/48924926487): 15 actual native-routing/Redis staging checks, 9 native PHPUnit tests/49 assertions, and all 24 Python tests including real Redis passed. The native route remains authoritative; no live admission change.

## I4 compatibility correction

The first full candidate suite (run 48925153495) reported one failure in the existing root-path classification guard (6,351 tests, 61,560 assertions, 32 skipped). The candidate module was present in the core source tree, while optional modules are managed outside the root-owned core. We moved the optional module package outside `src/` and retained native loader integration tests. No root ownership or security assertion was relaxed. Full baseline and candidate compatibility tests must pass again before treating this correction as validated.
