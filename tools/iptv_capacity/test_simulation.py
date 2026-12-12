# SPDX-License-Identifier: AGPL-3.0-only
import unittest

from planner import Node
from simulation import Simulation, Viewer


class SimulationTests(unittest.TestCase):
    def test_shared_feed_ingest_not_egress(self):
        sim = Simulation([Node("A", 3000)])
        for i in range(100):
            self.assertEqual(sim.add(Viewer(str(i), "channel-1080p", 8)), "A")
        self.assertEqual(sim.incoming("A"), 8)
        self.assertEqual(sim.outgoing("A"), 800)

    def test_mixed_quality_and_capacity(self):
        sim = Simulation([Node("A", 50)])
        self.assertEqual(sim.add(Viewer("1", "channel-sd", 2)), "A")
        self.assertEqual(sim.add(Viewer("2", "channel-4k", 25)), "A")
        self.assertEqual(sim.add(Viewer("3", "channel-hd", 8)), "A")
        self.assertIsNone(sim.add(Viewer("4", "channel-hd", 8)))
        self.assertEqual(sim.outgoing("A"), 35)

    def test_duplicate_session_does_not_consume_capacity(self):
        sim = Simulation([Node("A", 100)])
        viewer = Viewer("1", "a", 8)
        sim.add(viewer)
        sim.add(viewer)
        self.assertEqual(sim.outgoing("A"), 8)
        with self.assertRaises(ValueError):
            sim.add(Viewer("1", "b", 8))

    def test_inconsistent_feed_rejected(self):
        sim = Simulation([Node("A", 100)])
        sim.add(Viewer("1", "a", 8))
        with self.assertRaises(ValueError):
            sim.add(Viewer("2", "a", 4))

    def test_disconnect_frees_capacity(self):
        sim = Simulation([Node("A", 10)])
        sim.add(Viewer("1", "a", 8))
        self.assertIsNone(sim.add(Viewer("2", "a", 8)))
        self.assertTrue(sim.remove("1"))
        self.assertEqual(sim.add(Viewer("2", "a", 8)), "A")

    def test_node_failure_reports_unserved_viewers(self):
        sim = Simulation([Node("Hamilton", 3000), Node("Toronto", 1000), Node("Cloud", 1000)])
        for i in range(300):
            self.assertIsNotNone(sim.add(Viewer(str(i), "sports", 8)))
        unserved = sim.fail("Hamilton")
        self.assertEqual(len(unserved), 100)
        self.assertEqual(sum(len(s) for s in sim.sessions.values()), 200)
        for name, limit in sim.limits.items():
            self.assertLessEqual(sim.outgoing(name), limit)

    def test_offline_node_not_selected(self):
        sim = Simulation([Node("A", 100), Node("B", 100)])
        sim.fail("A")
        self.assertEqual(sim.add(Viewer("1", "a", 8)), "B")

    def test_500_viewers_fit_not_501(self):
        sim = Simulation([Node("A", 3000), Node("B", 1000), Node("C", 1000)])
        for i in range(500):
            self.assertIsNotNone(sim.add(Viewer(str(i), "news", 8)))
        self.assertIsNone(sim.add(Viewer("500", "news", 8)))


if __name__ == "__main__":
    unittest.main()
