# SPDX-License-Identifier: AGPL-3.0-only
"""Offline capacity planning for authorized IPTV streams. No live routing or I/O."""
from __future__ import annotations

import argparse
import json
from dataclasses import dataclass
from decimal import Decimal, InvalidOperation, ROUND_CEILING, ROUND_FLOOR


def number(value: object, label: str) -> Decimal:
    try:
        result = Decimal(str(value))
    except (InvalidOperation, ValueError) as exc:
        raise ValueError(f"{label} must be a finite number") from exc
    if not result.is_finite():
        raise ValueError(f"{label} must be a finite number")
    return result


def positive(value: object, label: str) -> Decimal:
    result = number(value, label)
    if result <= 0:
        raise ValueError(f"{label} must be positive")
    return result


def percentage(value: object, label: str, *, allow_zero: bool = True) -> Decimal:
    result = number(value, label)
    if result < 0 or result > 100 or (not allow_zero and result == 0):
        raise ValueError(f"{label} must be between 0 and 100" if allow_zero else f"{label} must be greater than 0 and at most 100")
    return result


@dataclass(frozen=True)
class Node:
    name: str
    upload_mbps: Decimal

    def __post_init__(self) -> None:
        if not isinstance(self.name, str) or not self.name.strip():
            raise ValueError("node name must not be empty")
        object.__setattr__(self, "upload_mbps", positive(self.upload_mbps, "upload Mbps"))


def capacity_plan(
    nodes: list[Node],
    subscribers: int,
    simultaneous_percent: object,
    stream_mbps: object,
    usable_percent: object = 80,
) -> dict:
    """Conservative per-node capacity, including loss of any single node.

    Assumes equal bitrate, one stream per active subscriber, independent
    upload links, and all requested channels available at every eligible node.
    This is planning arithmetic, not an admission controller or benchmark.
    """
    if not nodes or len({n.name for n in nodes}) != len(nodes):
        raise ValueError("provide at least one node and use unique node names")
    if type(subscribers) is not int or subscribers < 0:
        raise ValueError("subscribers must be a non-negative integer")
    simultaneous = percentage(simultaneous_percent, "simultaneous percent")
    usable = percentage(usable_percent, "usable percent", allow_zero=False)
    bitrate = positive(stream_mbps, "stream Mbps")
    active = int((Decimal(subscribers) * simultaneous / 100).to_integral_value(rounding=ROUND_CEILING))

    limits = []
    for n in nodes:
        safe_mbps = n.upload_mbps * usable / 100
        slots = int((safe_mbps / bitrate).to_integral_value(rounding=ROUND_FLOOR))
        limits.append({"name": n.name, "safe_upload_mbps": float(safe_mbps), "viewer_slots": slots})

    total = sum(n["viewer_slots"] for n in limits)
    outages = [
        {"lost_node": n["name"], "surviving_slots": total - n["viewer_slots"],
         "shortfall": max(0, active - (total - n["viewer_slots"]))}
        for n in limits
    ]
    guaranteed = min(o["surviving_slots"] for o in outages)
    return {
        "subscribers": subscribers,
        "expected_active_viewers": active,
        "stream_mbps": float(bitrate),
        "required_upload_mbps": float(Decimal(active) * bitrate),
        "usable_percent": float(usable),
        "nodes": limits,
        "normal_viewer_slots": total,
        "single_node_failure_slots": guaranteed,
        "normal_shortfall": max(0, active - total),
        "single_node_failure_shortfall": max(0, active - guaranteed),
        "normal_fits": active <= total,
        "single_node_failure_fits": active <= guaranteed,
        "outages": outages,
    }


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--node", action="append", required=True, metavar="NAME:UPLOAD_MBPS")
    parser.add_argument("--subscribers", type=int, required=True)
    parser.add_argument("--simultaneous-percent", required=True)
    parser.add_argument("--stream-mbps", required=True)
    parser.add_argument("--usable-percent", default="80")
    args = parser.parse_args()
    try:
        nodes = []
        for raw in args.node:
            name, separator, speed = raw.rpartition(":")
            if not separator:
                raise ValueError("each node must be NAME:UPLOAD_MBPS")
            nodes.append(Node(name.strip(), speed))
        result = capacity_plan(nodes, args.subscribers, args.simultaneous_percent,
                               args.stream_mbps, args.usable_percent)
    except ValueError as exc:
        parser.error(str(exc))
    print(json.dumps(result, indent=2, allow_nan=False))


if __name__ == "__main__":
    main()
