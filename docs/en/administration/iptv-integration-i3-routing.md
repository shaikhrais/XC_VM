# I3 — native routing shadow and staged reservation adapter

Only two native playback selection call sites are changed, with guarded shadow observation after an existing native winner has been selected. No change to native stream eligibility, geographic/ISP policy, subscriber authorization, forced server selection, token issuance, proxy assignment or return value. Shadow remains disabled by default.

An explicitly enabled staging process (`XCVM_IPTV_ROUTING_SHADOW=1`) samples native-selected routes; the default sample is 1%, configurable by an operator with `XCVM_IPTV_ROUTING_SHADOW_SAMPLE` (1–100). The observer uses only a native existing Redis connection, records aggregate role and capacity-class counters in an isolated time-bucket namespace with a 24-hour TTL, and never stores subscriber/stream identifiers, media URLs, IPs or credentials. Redis failure cannot change the chosen route. Guaranteed upload, native watchdog byte rates and timestamps are used; the selected stream's native kbit/s bitrate is used when known. Proxy-only selection has no bitrate context and does not invent it.

The staging reservation bridge is separate (`XCVM_IPTV_RESERVATION_STAGING=1`, off by default), and only accepts a server already selected and eligible in the trusted native context; it cannot select another server or grant access. Confirmed handoff releases the test reservation; unconfirmed state keeps it until expiration. It is not connected to live token admission or production accounting.

CI calls the existing native origin and proxy selectors against fixture caches, compares return values with shadow off/on, verifies aggregate counters and expiry using real disposable Redis, and tests the selected-node reservation bridge. It also reruns the existing native route and Redis contention suites. Full authenticated cluster token lifecycle, atomic production reconciliation, actual multi-host reconnect, and routing performance under real load remain I4 gates. No live change or deployment.

## Verified CI

[Run 48924926487](https://github.com/shaikhrais/XC_VM/actions/runs/48924926487): 15 native routing and real Redis staging checks, 9 native PHPUnit tests/49 assertions, all 24 Python tests (including Redis tests) and the PHP Redis adapter passed.
