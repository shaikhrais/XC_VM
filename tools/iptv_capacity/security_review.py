# SPDX-License-Identifier: AGPL-3.0-only
"""Defensive, structural verification of this fork's additive extension only.

Not a vulnerability scanner, attack harness, dependency CVE audit, or assessment
of the upstream/proprietary code. Does not make network requests.
"""
import argparse
import json
from pathlib import Path
import re
import subprocess

BASE = "46673dad5d1352cd0ccb42de13f805848677a20c"
ALLOWED = (".github/workflows/iptv-", "docs/en/administration/iptv-",
           "src/Domain/Billing/", "src/Domain/Cluster/", "src/Domain/Stream/", "tools/iptv_capacity/")


def review(root):
    lines = subprocess.check_output(["git", "diff", "--name-status", BASE, "HEAD"], cwd=root, text=True).splitlines()
    findings = []
    runtime = 0
    workflows = 0
    for line in lines:
        fields = line.split("\t")
        if len(fields) != 2 or fields[0] != "A" or not fields[1].startswith(ALLOWED):
            findings.append("Non-additive or unexpected source change")
            continue
        path = fields[1]
        if path.startswith("src/"):
            runtime += 1
            s = (root / path).read_text()
            if path.endswith(".php"):
                if "declare(strict_types=1);" not in s:
                    findings.append(f"{path}: strict typing missing")
                if re.search(r"\b(?:shell_exec|passthru|proc_open|popen|curl_init|fsockopen|stream_socket_client)\s*\(", s):
                    findings.append(f"{path}: unexpected process/network API")
                if re.search(r"\$_(?:GET|POST|REQUEST|COOKIE|FILES|SERVER)\b", s):
                    findings.append(f"{path}: direct HTTP-request input")
            if re.search(r"(?:sk_live_|rk_live_|-----BEGIN [A-Z ]*PRIVATE KEY-----|whsec_[A-Za-z0-9]{16,})", s):
                findings.append(f"{path}: potential embedded credential marker")
        elif path.startswith(".github/workflows/"):
            workflows += 1
            s = (root / path).read_text()
            if not re.search(r"permissions:\s*\n\s+contents:\s*read\s*(?:\n|$)", s):
                findings.append(f"{path}: no explicit read-only contents scope")
            if re.search(r"pull_request_target|\$\{\{\s*secrets\.", s):
                findings.append(f"{path}: unexpected privileged trigger or secret reference")
            for action in re.findall(r"\buses:\s*([^\s]+)", s):
                if not re.fullmatch(r"[A-Za-z0-9_-]+/[A-Za-z0-9_-]+@[a-f0-9]{40}", action):
                    findings.append(f"{path}: unpinned action reference")
    return {
        "passed": not findings,
        "baseline": BASE,
        "added_files_reviewed": len(lines),
        "runtime_extension_files_reviewed": runtime,
        "workflow_files_reviewed": workflows,
        "findings": findings,
        "scope": "additive-only source, strict inputs, no public routes or unexpected process/network APIs, no obvious embedded live credentials, pinned read-only CI",
        "not_covered": "full upstream, proprietary core, dependency CVEs, live endpoint penetration test or production authorization review",
    }


if __name__ == "__main__":
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--root", type=Path, default=Path.cwd())
    a = p.parse_args()
    r = review(a.root)
    print(json.dumps(r, indent=2))
    raise SystemExit(0 if r["passed"] else 1)
