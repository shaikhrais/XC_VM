# SPDX-License-Identifier: AGPL-3.0-only
import unittest

from planner import Node, capacity_plan


class CapacityPlanTests(unittest.TestCase):
    def setUp(self):
        self.nodes = [Node("Hamilton", 3000), Node("Toronto", 1000), Node("Cloud", 1000)]

    def test_single_three_gbps(self):
        r = capacity_plan([self.nodes[0]], 1000, 30, 8)
        self.assertEqual(r["expected_active_viewers"], 300)
        self.assertEqual(r["required_upload_mbps"], 2400)
        self.assertEqual(r["normal_viewer_slots"], 300)
        self.assertTrue(r["normal_fits"])
        self.assertFalse(r["single_node_failure_fits"])

    def test_three_nodes_500_viewers(self):
        r = capacity_plan(self.nodes, 1000, 50, 8)
        self.assertEqual(r["normal_viewer_slots"], 500)
        self.assertEqual(r["single_node_failure_slots"], 200)
        self.assertEqual(r["single_node_failure_shortfall"], 300)
        self.assertEqual([n["viewer_slots"] for n in r["nodes"]], [300, 100, 100])

    def test_200_viewers_survive_any_node_loss(self):
        r = capacity_plan(self.nodes, 1000, 20, 8)
        self.assertTrue(r["normal_fits"])
        self.assertTrue(r["single_node_failure_fits"])

    def test_300_viewers_need_extra_failover_capacity(self):
        r = capacity_plan(self.nodes, 1000, 30, 8)
        self.assertTrue(r["normal_fits"])
        self.assertEqual(r["single_node_failure_shortfall"], 100)

    def test_overload_is_reported(self):
        r = capacity_plan(self.nodes, 1000, 60, 8)
        self.assertFalse(r["normal_fits"])
        self.assertEqual(r["normal_shortfall"], 100)

    def test_rounding_is_conservative(self):
        r = capacity_plan([Node("A", 10), Node("B", 10)], 3, "33.34", 3)
        self.assertEqual(r["expected_active_viewers"], 2)
        self.assertEqual(r["normal_viewer_slots"], 4)
        self.assertEqual(r["single_node_failure_slots"], 2)

    def test_four_k_streams(self):
        r = capacity_plan(self.nodes, 1000, 10, 25)
        self.assertEqual(r["normal_viewer_slots"], 160)
        self.assertEqual(r["single_node_failure_slots"], 64)

    def test_zero_subscribers(self):
        r = capacity_plan(self.nodes, 0, 100, 8)
        self.assertTrue(r["single_node_failure_fits"])

    def test_invalid_inputs(self):
        for value in [0, -1, "NaN", "Infinity", "text"]:
            with self.subTest(value=value), self.assertRaises(ValueError):
                capacity_plan(self.nodes, 1000, 30, value)
        for value in [-1, 101, "NaN"]:
            with self.subTest(value=value), self.assertRaises(ValueError):
                capacity_plan(self.nodes, 1000, value, 8)
        with self.assertRaises(ValueError):
            capacity_plan(self.nodes, 1000, 30, 8, 0)
        with self.assertRaises(ValueError):
            capacity_plan([], 1000, 30, 8)
        with self.assertRaises(ValueError):
            capacity_plan([Node("A", 3), Node("A", 4)], 1000, 30, 8)
        with self.assertRaises(ValueError):
            capacity_plan(self.nodes, -1, 30, 8)
        with self.assertRaises(ValueError):
            Node("A", 0)


if __name__ == "__main__":
    unittest.main()
