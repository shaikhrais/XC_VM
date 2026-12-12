# SPDX-License-Identifier: AGPL-3.0-only
"""Offline readiness report; does not promote or deploy any branch."""
import argparse
import json
from pathlib import Path

REQUIRED = {
    "phase1-github-live-media.json": lambda e: len(e["results"]) == 3 and all(r["pass"] for r in e["results"]),
    "phase2-network-controls.json": lambda e: e["conclusion"] == "success" and e["redis_accepted"] == 500 and
        any(x.get("failover", {}).get("pass") for x in e["live"]),
    "phase3-1-analytics.json": lambda e: e["conclusion"] == "success",
    "phase3-2-operations.json": lambda e: e["conclusion"] == "success" and e["dashboard_validation"] == "pass",
    "phase4-business.json": lambda e: e["conclusion"] == "success" and e["applied"] == 1 and e["duplicates"] == 11,
}
PRODUCTION_BLOCKERS = [
    "Activated multi-host XC_VM MAIN/LB integration, vendor licensing and rights approval",
    "Actual WAN capacity, extended soak, multi-region latency, and real client reconnect routing",
    "Live admin authentication, Redis reservation lifecycle reconciliation, database migrations and secure dashboard wiring",
    "Actual approved payment-provider sandbox account, verified SDK webhook integration, tax/refund and entitlement review",
    "Independent security/access review, production backup recovery, monitoring and operator release approval",
]


def gate(folder):
    results = []
    for name, validate in REQUIRED.items():
        try:
            raw = json.loads((folder / name).read_text())
            passed = bool(validate(raw))
            results.append({"evidence": name, "pass": passed, "run_id": raw.get("run_id")})
        except (OSError, ValueError, KeyError, TypeError):
            results.append({"evidence": name, "pass": False, "run_id": None})
    return {"previous_ci_evidence_pass": all(r["pass"] for r in results), "checks": results,
            "production_ready": False, "automatic_deployment": False, "production_blockers": PRODUCTION_BLOCKERS}


if __name__ == "__main__":
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("folder", type=Path)
    a = p.parse_args()
    result = gate(a.folder)
    print(json.dumps(result, indent=2))
    raise SystemExit(0 if result["previous_ci_evidence_pass"] else 1)
