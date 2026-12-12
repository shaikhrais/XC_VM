# SPDX-License-Identifier: AGPL-3.0-only
"""Deterministic, in-memory capacity simulation; never serves or fetches media."""
from dataclasses import dataclass
from decimal import Decimal

from planner import Node, percentage, positive


@dataclass(frozen=True)
class Viewer:
    session_id: str
    feed_id: str
    bitrate_mbps: Decimal

    def __post_init__(self):
        if not self.session_id or not self.feed_id:
            raise ValueError("session and feed identifiers must not be empty")
        object.__setattr__(self, "bitrate_mbps", positive(self.bitrate_mbps, "bitrate"))


class Simulation:
    """Separate viewer egress from shared upstream feed ingest.

    A feed ID identifies an identical rendition: all viewers of that ID must
    have the same bitrate. Authorizations and real source availability are
    outside this simulation. A node failure requires a new allocation.
    """

    def __init__(self, nodes: list[Node], usable_percent=80):
        if not nodes or len({node.name for node in nodes}) != len(nodes):
            raise ValueError("nodes must be non-empty and unique")
        ratio = percentage(usable_percent, "usable percent", allow_zero=False) / 100
        self.limits = {n.name: n.upload_mbps * ratio for n in nodes}
        self.sessions = {n.name: {} for n in nodes}
        self.offline = set()

    def outgoing(self, name):
        return sum((v.bitrate_mbps for v in self.sessions[name].values()), Decimal(0))

    def incoming(self, name):
        feeds = {v.feed_id: v.bitrate_mbps for v in self.sessions[name].values()}
        return sum(feeds.values(), Decimal(0))

    def add(self, viewer: Viewer):
        for name, sessions in self.sessions.items():
            for current in sessions.values():
                if current.session_id == viewer.session_id:
                    if current == viewer:
                        return name
                    raise ValueError("session identifier already in use")
                if current.feed_id == viewer.feed_id and current.bitrate_mbps != viewer.bitrate_mbps:
                    raise ValueError("feed identifier must identify a consistent rendition")
        eligible = [name for name, limit in self.limits.items()
                    if name not in self.offline and self.outgoing(name) + viewer.bitrate_mbps <= limit]
        if not eligible:
            return None

        def rank(name):
            # Prefer an existing ingest when possible, then lower egress load.
            already_has_feed = any(v.feed_id == viewer.feed_id for v in self.sessions[name].values())
            return not already_has_feed, self.outgoing(name) / self.limits[name], name

        selected = min(eligible, key=rank)
        self.sessions[selected][viewer.session_id] = viewer
        return selected

    def remove(self, session_id):
        for sessions in self.sessions.values():
            if session_id in sessions:
                del sessions[session_id]
                return True
        return False

    def fail(self, name):
        if name not in self.limits:
            raise ValueError("unknown node")
        self.offline.add(name)
        displaced = list(self.sessions[name].values())
        self.sessions[name].clear()
        return [viewer for viewer in displaced if self.add(viewer) is None]
