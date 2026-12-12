# IPTV capacity planning and simulation (Phase 1)

A standalone, offline Python 3 tool for capacity planning and repeatable simulations, using fictional channel and viewer IDs only. No dependencies, credentials, stream URLs or live traffic are required. This does not change XC_VM's runtime, attribution, licensing, playback routing, admission control or database.

## Run

From the repository root:

```sh
python3 -m unittest discover -s tools/iptv_capacity -v
python3 tools/iptv_capacity/planner.py --node Hamilton:3000 --node Toronto:1000 --node Cloud:1000 --subscribers 1000 --simultaneous-percent 30 --stream-mbps 8
```

Every node uses 80% of its configured upload by default. Override with `--usable-percent`. Input rates are decimal Mbps, not MB/s.

The model assumes one simultaneous stream for each active subscriber, independent upload links, an identical constant bitrate for a capacity calculation, and all authorized requested channels available to each eligible node. Egress is unicast per viewer; shared ingest does not reduce client egress. The in-memory simulator supports different bitrates and counts a common rendition once per serving node for illustrative upstream ingest.

Example for 1,000 subscribers, 8 Mbps streams, and 3 + 1 + 1 Gbps links:

| Concurrent viewers | Required egress | Normal result | Worst single-node outage |
|---|---:|---|---|
| 100 | 800 Mbps | Fits | Fits |
| 200 | 1,600 Mbps | Fits | Fits |
| 300 | 2,400 Mbps | Fits | 100 viewers short |
| 500 | 4,000 Mbps | Fits | 300 viewers short |
| 501 | 4,008 Mbps | Does not fit | 301 viewers short |

Safe normal capacity is 500 viewers, and worst-case remaining capacity after a single node outage is 200. These are arithmetic estimates and deterministic simulation results, not actual XC_VM throughput measurements.

## Safety and limitations

No external service is contacted. Simulation does not model concurrency races, ingest capacity, client reconnect latency, adaptive quality changes, source authorization, CPU/RAM limits, real traffic overhead, ISP terms or actual server failures. Do not use this simulator as a live admission controller. Exercise the real service in an isolated staging installation before any rollout.
