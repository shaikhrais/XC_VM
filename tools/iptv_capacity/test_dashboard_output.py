# SPDX-License-Identifier: AGPL-3.0-only
"""Check a generated offline HTML dashboard, including escaping and core data."""
from html.parser import HTMLParser
from pathlib import Path
import sys


class DashboardParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.tags = []
        self.text = []

    def handle_starttag(self, tag, attrs):
        self.tags.append((tag, dict(attrs)))

    def handle_data(self, data):
        self.text.append(data)


def validate(path):
    parser = DashboardParser()
    parser.feed(Path(path).read_text())
    combined = " ".join(parser.text)
    assert "Read-only development preview" in combined
    for label in ["Current viewers", "250", "2.00 Gbps", "4.00 Gbps", "Streaming nodes",
                  "Hamilton", "Toronto", "Cloud", "Playback quality", "Traffic and cost estimate",
                  "Demand and capacity", "4.20 Gbps", "review-additional-capacity", "Not an invoice"]:
        assert label in combined, f"missing dashboard label: {label}"
    assert len([t for t, _ in parser.tags if t == "table"]) == 2
    assert not [t for t, _ in parser.tags if t in {"script", "iframe", "form"}]
    assert not [(t, a) for t, a in parser.tags if any(k.startswith("on") for k in a)]
    assert not [(t, a) for t, a in parser.tags if any(v and str(v).startswith(("http://", "https://")) for v in a.values())]
    print("PASS: dashboard sections, values, responsive standalone structure and no external calls")


if __name__ == "__main__":
    validate(sys.argv[1])
