# SPDX-License-Identifier: AGPL-3.0-only
import json
import tempfile
from pathlib import Path
import unittest
from release_gate import gate

class ReleaseGateTests(unittest.TestCase):
    def test_missing_evidence_never_passes(self):
        with tempfile.TemporaryDirectory() as tmp:
            r=gate(Path(tmp))
            self.assertFalse(r["previous_ci_evidence_pass"])
            self.assertFalse(r["production_ready"])
            self.assertFalse(r["automatic_deployment"])

    def test_passing_ci_does_not_authorize_release(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            evidence={
              "phase1-github-live-media.json":{"results":[{"pass":True}]*3},
              "phase2-network-controls.json":{"conclusion":"success","redis_accepted":500,"live":[{"failover":{"pass":True}}]},
              "phase3-1-analytics.json":{"conclusion":"success"},
              "phase3-2-operations.json":{"conclusion":"success","dashboard_validation":"pass"},
              "phase4-business.json":{"conclusion":"success","applied":1,"duplicates":11},
            }
            for name, value in evidence.items():
                (folder/name).write_text(json.dumps(value))
            r=gate(folder)
            self.assertTrue(r["previous_ci_evidence_pass"])
            self.assertFalse(r["production_ready"])
            (folder/"phase4-business.json").write_text("{}")
            self.assertFalse(gate(folder)["previous_ci_evidence_pass"])
