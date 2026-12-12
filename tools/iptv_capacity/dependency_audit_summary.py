# SPDX-License-Identifier: AGPL-3.0-only
"""Summarize package-manager lockfile audit outputs; do not install dependencies."""
import json
import sys
from pathlib import Path


def load(path):
    try:
        return json.loads(Path(path).read_text())
    except (OSError, ValueError):
        return None


def composer_summary(data, status):
    if not isinstance(data, dict) or "advisories" not in data:
        return {"state": "unavailable", "command_exit": status, "advisories": None, "abandoned": None}
    advisories = data["advisories"]
    if isinstance(advisories, dict):
        count = sum(len(v) for v in advisories.values() if isinstance(v, list))
    elif isinstance(advisories, list):
        count = len(advisories)
    else:
        return {"state": "unavailable", "command_exit": status, "advisories": None, "abandoned": None}
    abandoned = data.get("abandoned", {})
    abandoned_count = len(abandoned) if isinstance(abandoned, (list, dict)) else None
    return {"state": "findings" if count or abandoned_count else ("no_reported_findings" if status == 0 else "unavailable"),
            "command_exit": status, "advisories": count, "abandoned": abandoned_count}


def npm_summary(data, status):
    if not isinstance(data, dict) or "error" in data or not isinstance(data.get("metadata"), dict):
        return {"state": "unavailable", "command_exit": status, "vulnerabilities": None}
    metrics = data["metadata"].get("vulnerabilities")
    if not isinstance(metrics, dict) or not isinstance(metrics.get("total"), int):
        return {"state": "unavailable", "command_exit": status, "vulnerabilities": None}
    return {"state": "findings" if metrics["total"] else ("no_reported_findings" if status == 0 else "unavailable"),
            "command_exit": status, "vulnerabilities": {k: v for k, v in metrics.items() if k in ("info","low","moderate","high","critical","total") and isinstance(v,int)}}


if __name__ == "__main__":
    composer, npm = load(sys.argv[1]), load(sys.argv[2])
    result = {"composer_runtime_lockfile": composer_summary(composer, int(sys.argv[3])),
              "npm_e2e_test_lockfile": npm_summary(npm, int(sys.argv[4])),
              "scope": "public package registry lockfile advisory checks, no package installation or general upstream audit"}
    print(json.dumps(result, indent=2))
