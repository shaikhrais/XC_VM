# SPDX-License-Identifier: AGPL-3.0-only
"""Concurrent Redis atomicity tests using a private, loopback-only Redis instance."""
import concurrent.futures
import json
import os
from pathlib import Path
import subprocess
import time
import unittest
import uuid

PORT = os.environ.get("IPTV_TEST_REDIS_PORT", "16379")
SCRIPT = Path(__file__).resolve().parents[2] / "src/Domain/Cluster/bandwidth_reservation.lua"


def cli(*args):
    return subprocess.check_output(["redis-cli", "-h", "127.0.0.1", "-p", PORT, "--raw", *args],
                                   text=True, timeout=15).strip()


def node(name, mbps, **overrides):
    data = dict(id=name, uploadKbps=mbps*1000, egressKbps=0, online=True,
                observedAt=int(cli("TIME").splitlines()[0]), cpuPercent=10,
                connections=0, maxConnections=1000, feeds=[])
    data.update(overrides)
    return data


@unittest.skipUnless(os.environ.get("IPTV_TEST_REDIS_PORT"), "isolated Redis CI test not configured")
class RedisBudgetTests(unittest.TestCase):
    def setUp(self):
        self.key = "xcvm:dryrun:bandwidth:{" + uuid.uuid4().hex + "}"

    def tearDown(self):
        cli("DEL", self.key)

    def invoke(self, op, payload):
        raw = cli("--eval", str(SCRIPT), self.key, ",", op, json.dumps(payload))
        return json.loads(raw)

    def reserve(self, session, nodes, **kwargs):
        p = dict(session=session, feed="synthetic-hd", kbps=8000, nodes=nodes,
                 eligible=[n["id"] for n in nodes], usablePercent=80,
                 maxAgeSeconds=120, cpuLimit=85, ttlSeconds=60)
        p.update(kwargs)
        return self.invoke("reserve", p)

    def test_atomic_600_requests(self):
        nodes = [node("Hamilton", 3000), node("Toronto", 1000), node("Cloud", 1000)]
        with concurrent.futures.ThreadPoolExecutor(max_workers=24) as pool:
            result = list(pool.map(lambda i: self.reserve(f"viewer-{i}", nodes), range(600)))
        self.assertEqual(sum(r is not None for r in result), 500)
        totals = self.invoke("summary", {})
        self.assertEqual(totals["Hamilton"], {"kbps": 2400000, "connections": 300})
        self.assertEqual(totals["Toronto"], {"kbps": 800000, "connections": 100})
        self.assertEqual(totals["Cloud"], {"kbps": 800000, "connections": 100})

    def test_concurrent_idempotency(self):
        nodes = [node("A", 1000)]
        with concurrent.futures.ThreadPoolExecutor(max_workers=16) as pool:
            values = list(pool.map(lambda _: self.reserve("same-session", nodes), range(50)))
        self.assertTrue(all(v == values[0] for v in values))
        self.assertEqual(self.invoke("summary", {})["A"]["connections"], 1)

    def test_release_and_expiry(self):
        nodes = [node("A", 1000)]
        self.assertIsNotNone(self.reserve("release", nodes))
        self.assertTrue(self.invoke("release", {"session": "release"}))
        self.assertFalse(self.invoke("release", {"session": "release"}))
        self.assertIsNotNone(self.reserve("short", nodes, ttlSeconds=1))
        time.sleep(1.2)
        self.assertEqual(self.invoke("summary", {}), {})

    def test_health_and_rights_eligibility(self):
        nodes = [node("A", 3000, online=False), node("B", 1000), node("C", 1000, cpuPercent=95)]
        self.assertEqual(self.reserve("s", nodes)["node"], "B")
        self.assertIsNone(self.reserve("blocked", nodes, eligible=["A", "C"]))
        self.assertIsNone(self.reserve("stale", [node("B", 1000, observedAt=0)]))

    def test_reconnect_releases_failed_node(self):
        nodes = [node("A", 1000, feeds=["synthetic-hd"]), node("B", 1000)]
        self.assertEqual(self.reserve("s", nodes)["node"], "A")
        nodes[0]["online"] = False
        self.assertEqual(self.reserve("s", nodes)["node"], "B")
        self.assertEqual(self.invoke("summary", {}), {"B": {"kbps":8000,"connections":1}})


if __name__ == "__main__":
    unittest.main()
