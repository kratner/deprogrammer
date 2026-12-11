#!/usr/bin/env python3
"""
FILE: check-sources.py
PATH: aid-tracker/scripts/check-sources.py

Looks for new or changed figures for the Aid Cuts Tracker and reports them for review.
It never edits estimates.json: a person checks each candidate against its source and
adds it by hand (see aid-tracker/README.md, "Updating").

  python3 -I aid-tracker/scripts/check-sources.py

Checks:
  1. Impact Counter dashboard: renders it in headless Chrome (the figures load by
     JavaScript), sums the death cards and compares with estimates.json.
  2. Europe PMC: papers citing the Lancet 2025 study (PMC12274115) that weren't there at
     the last check, with mortality/death/aid in the title shown first.
  3. Reminders for sources that can't be read automatically (bot checks): CGD, NBER.

State (which citing papers were already seen) is kept in data/raw/check-state.json.
"""
import html
import json
import os
import re
import subprocess
import sys
import urllib.parse
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
EST = json.load(open(os.path.join(ROOT, "data", "estimates.json")))
STATE_PATH = os.path.join(ROOT, "data", "raw", "check-state.json")
CHROME = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
UA = "aid-cuts-tracker/1.0 (+https://deprogrammer.org)"


def get_json(url):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=60) as r:
        return json.load(r)


def impact_counter():
    print("1. Impact Counter")
    if not os.path.exists(CHROME):
        print("   skipped: Google Chrome not found")
        return
    out = ""
    for _ in range(3):  # the cards load from a database after first paint; retry a slow render
        out = subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--virtual-time-budget=40000",
                              "--run-all-compositor-stages-before-draw",
                              "--dump-dom", "https://www.impactcounter.com/dashboard?view=cards"],
                             capture_output=True, text=True, timeout=180).stdout
        if "1-Year Impact" in out:
            break
    text = re.sub(r"<script.*?</script>|<style.*?</style>", "", out, flags=re.S)
    lines = [l.strip() for l in html.unescape(re.sub(r"<[^>]+>", "\n", text)).split("\n") if l.strip()]
    # The dashboard's own summary: "<n> Adult Deaths", "<n> Child Deaths".
    summary = {}
    for i, l in enumerate(lines[:-1]):
        if re.fullmatch(r"[\d,]+", l) and lines[i + 1] in ("Adult Deaths", "Child Deaths"):
            summary[lines[i + 1]] = int(l.replace(",", ""))
    # The per-cause cards come after the "Cards" toggle: "<label>" then "<n>".
    start = lines.index("Cards") if "Cards" in lines else 0
    cards = [(lines[i - 1], int(l.replace(",", ""))) for i, l in enumerate(lines) if i > start + 1
             and re.fullmatch(r"[\d,]+", l) and "deaths" in lines[i - 1].lower()]
    if not summary and not cards:
        print("   no figures found (page layout changed, or it didn't finish loading)")
        return
    known = next(e for e in EST["estimates"] if e["id"] == "impact-counter-1yr")
    for label, v in cards:
        print(f"   {v:>10,}  {label}")
    total = sum(summary.values()) if len(summary) == 2 else sum(v for _, v in cards)
    print(f"   dashboard summary: {summary}")
    flag = "no change" if total == known["total"] and summary.get("Child Deaths", known["under5"]) == known["under5"] \
        else f"CHANGED (estimates.json has {known['total']:,}, {known['under5']:,} children)"
    print(f"   total {total:,}: {flag}")
    if "frozen" not in out.lower():
        print("   note: the 'frozen at one year' notice is gone; the counter may be live again")


def citations():
    print("2. Papers citing the Lancet 2025 study")
    try:
        r = get_json("https://www.ebi.ac.uk/europepmc/webservices/rest/search?" +
                     urllib.parse.urlencode({"query": "PMCID:PMC12274115", "format": "json"}))
        pmid = r["resultList"]["result"][0]["pmid"]
        seen = {}
        if os.path.exists(STATE_PATH):
            seen = json.load(open(STATE_PATH)).get("citations", {})
        found, page = [], 1
        while True:
            c = get_json(f"https://www.ebi.ac.uk/europepmc/webservices/rest/MED/{pmid}/citations"
                         f"?format=json&pageSize=1000&page={page}")
            found += c.get("citationList", {}).get("citation", [])
            if len(found) >= c.get("hitCount", 0) or not c.get("citationList", {}).get("citation"):
                break
            page += 1
    except Exception as e:  # Europe PMC has short outages
        print(f"   skipped: Europe PMC unavailable ({e})")
        return
    new = [c for c in found if c.get("id") not in seen]
    key = re.compile(r"mortality|death|aid|USAID|PEPFAR|funding", re.I)
    new.sort(key=lambda c: (not key.search(c.get("title", "")), -(int(c.get("pubYear") or 0))))
    print(f"   {len(found)} citing papers, {len(new)} new since the last check (PMID {pmid})")
    for c in new[:25]:
        print(f"   - {c.get('pubYear')} {c.get('journalAbbreviation', '')}: {c.get('title', '')[:140]}"
              f"  https://europepmc.org/article/{c.get('source')}/{c.get('id')}")
    os.makedirs(os.path.dirname(STATE_PATH), exist_ok=True)
    seen.update({c.get("id"): c.get("title", "") for c in found})
    json.dump({"citations": seen}, open(STATE_PATH, "w"))


def reminders():
    print("3. Check by hand (bot checks block scripts)")
    for w in EST.get("watch", []):
        if w.get("how", "").startswith("manual"):
            print(f"   - {w['name']}: {w['url']}")
    print("   - Search: 'USAID cuts deaths' news since " + EST.get("updated", "?"))


if __name__ == "__main__":
    impact_counter()
    citations()
    reminders()
