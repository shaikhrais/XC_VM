# SPDX-License-Identifier: AGPL-3.0-only
from html.parser import HTMLParser
from pathlib import Path
import sys

class Parser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.text = []
    def handle_data(self, data):
        self.text.append(data)
    def handle_starttag(self, tag, attrs):
        assert tag not in {"script", "form", "iframe"}
        assert not any(k.startswith("on") for k, _ in attrs)

def check(path, required, forbidden=()):
    p = Parser()
    content = path.read_text()
    p.feed(content)
    text = " ".join(p.text)
    assert all(x in text for x in required), text
    assert all(x not in content for x in forbidden)
    return content

if __name__ == "__main__":
    folder = Path(sys.argv[1])
    c = check(folder / "customer-portal.html",
              ["IPTV Customer Portal", "demo-invoice", "CAD 15.00", "Playback quality question <test>", "in-progress"],
              ["private-other-invoice", "Private other ticket", "<test>"])
    assert "&lt;test&gt;" in c
    check(folder / "business-reports.html",
          ["IPTV Business Reports", "CAD 30.00", "CAD 23.00", "Operator support queue", "Private other ticket"])
    print("PASS: customer portal scope, HTML escaping and operator report preview")
