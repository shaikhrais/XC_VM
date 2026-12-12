# IPTV Phase 1: staging and live-test gate

This is a test-only setup; it must not be exposed publicly or connected to production customers. Use authorized content only.

## Reproducible standalone media test

The upstream XC_VM_Fanout v0.17.0 release has a documented local test mode. Test checkout: `1b00ee2ba0d812160326872c15247623d47c4705`. The official Linux amd64 binary SHA-256 is `f7a5b15e6b8bae8dc0177798bbae32107f8017af8c9cc1d010e2e3e853d22522`.

The test harness starts three independent daemon instances using private Unix sockets, an upstream moving test-video generator, and bounded local clients. It samples active connection counts and decodes one captured media sample at each load level. All temporary processes are stopped on exit. Its three nodes share one host, the source is about 6 Mbps video, and no physical WAN bandwidth is measured.

Run the GitHub Actions workflow **IPTV Phase 1 - standalone fanout media tests**, or run locally with a separately verified official binary and matching source checkout:

```sh
python3 -m unittest discover -s tools/iptv_capacity -v
python3 tools/iptv_capacity/live_fanout_test.py --fanout-binary /path/to/xc_fanout --upstream-checkout /path/to/XC_VM_Fanout --counts 100 300 500 --seconds 8 --output live-results.json
```

## Current validation evidence

- Offline unit tests: all 17 passed.
- Official v0.17.0 release downloaded and SHA-256 verified; version check passed.
- Local live run: BLOCKED. The execution host denied Unix socket creation with `PermissionError: [Errno 1] Operation not permitted`. No live viewer result was obtained.
- GitHub Actions [run 48918096465](https://github.com/shaikhrais/XC_VM/actions/runs/48918096465), job 150450083270: PASSED. All 17 offline unit tests also passed on the runner.
- Live data: 100/100, 300/300 and 500/500 viewers succeeded at 691.52, 2176.47 and 3734.24 Mbps summed client payload rates respectively. Each stage held viewers for 8 seconds; the active connection counts matched the requested allocation. One decoded sample per stage showed changing video frames. Zero failed sessions were reported.
- Full XC_VM cluster remains untested. Local/CI-only scope selected by the operator; no persistent server or real customer traffic.

## Full XC_VM staging (not yet provisioned)

A supported Linux test MAIN, MariaDB, Redis, PHP/NGINX, and two or more test LB hosts or isolated VMs with legitimate activation are required. Follow the official [MAIN/LB cluster guide](https://vateron-media.github.io/XC_VM/latest/administration/main-lb-cluster/) and [licensing documentation](https://vateron-media.github.io/XC_VM/latest/info/licensing-and-activation/). Do not bypass vendor activation, remove attribution, or use live customer accounts. Restrict the admin surface to authorized operators, create test-only subscriber accounts, and use synthetic or owned media.

Acceptance gate before Phase 2 runtime integration:

1. Record the installed version, baseline commit, server capacities and backup.
2. Verify authentication, subscription expiry, connection limits, and authorized channel assignment.
3. Run upstream tests and record failures separately from new tests.
4. At 100, 300 and 500 concurrent clients, measure real playback, per-node egress, CPU/RAM, connection counts and errors.
5. Exercise node loss and reconnect. Do not claim transparent migration of TCP sessions; verify each client reconnects.
6. At an 8 Mbps target and 3+1+1 Gbps links with 80% usable upload, the worst single-node outage permits only 200 viewers. At a 300-viewer peak at least 100 viewer slots are missing.
7. Verify the rollback and restore procedure; record results before integrating live Phase 2 changes.

The standalone media job cannot validate authentication, signed cluster enrolment, database/Redis behavior, production WAN capacity or a full three-location cluster.
