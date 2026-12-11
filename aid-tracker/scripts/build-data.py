#!/usr/bin/env python3
"""
FILE: build-data.py
PATH: aid-tracker/scripts/build-data.py

Builds the Aid Cuts Tracker's data file (wp-plugin/aid-cuts-tracker/data/tracker.json).

  python3 -I aid-tracker/scripts/build-data.py            # fetch + build
  python3 -I aid-tracker/scripts/build-data.py --offline  # rebuild from the cached raw pulls

Sources (all public, no keys):
  - USAspending.gov API: US foreign-aid obligations by place-of-performance country, per
    fiscal year, split into global health and humanitarian budget accounts (the split the
    Center for Global Development uses for its lives-lost estimates).
  - World Bank API: population (SP.POP.TOTL), for the per-person view.
  - i18n-iso-countries (jsDelivr): ISO alpha-3 -> numeric codes, to join the world map.
  - aid-tracker/data/estimates.json: the hand-checked projections and estimates.

Raw pulls are cached in aid-tracker/data/raw/ (gitignored) so a rebuild doesn't refetch.
Standard library only.
"""
import json
import os
import sys
import time
import urllib.request
from datetime import date, datetime, timezone

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
RAW = os.path.join(ROOT, "data", "raw")
OUT = os.path.join(ROOT, "wp-plugin", "aid-cuts-tracker", "data", "tracker.json")
ESTIMATES = os.path.join(ROOT, "data", "estimates.json")
OFFLINE = "--offline" in sys.argv
UA = "aid-cuts-tracker/1.0 (+https://deprogrammer.org)"

# Federal budget accounts (Treasury Account Symbols) behind US global health and
# humanitarian aid. USAspending files awards by the account that funded them.
ACCOUNTS = {
    "health": [
        ("019", "019-1031", "Global Health Programs, State (incl. PEPFAR)"),
        ("019", "019-1030", "Global HIV/AIDS Initiative, State"),
        ("072", "072-1095", "Global Health / Child Survival and Health Programs, USAID"),
    ],
    "humanitarian": [
        ("072", "072-1035", "International Disaster Assistance, USAID"),
        ("019", "019-1143", "Migration and Refugee Assistance, State"),
        ("011", "011-0040", "Emergency Refugee and Migration Assistance"),
        ("012", "012-2278", "Food for Peace Title II Grants"),
    ],
}
# Fiscal years: FY2024 is the last full year before the cuts (the baseline).
YEARS = {
    "fy2024": ("2023-10-01", "2024-09-30"),
    "fy2025": ("2024-10-01", "2025-09-30"),
    "fy2026": ("2025-10-01", "2026-09-30"),
}
# Money booked to high-income countries can't be placed on the map: it is mostly awards to
# US contractors and to agency headquarters (WHO, Gavi and the Global Fund in Geneva; WFP and
# FAO in Rome), plus refugee aid in Poland. The Lancet study excludes high-income countries
# too. These are reported separately. High-income = World Bank income level HIC.
HQ_CODES = {"USA"}
# USAspending uses a few non-ISO codes; fold them into the map's country.
CODE_FOLD = {"XGZ": "PSE", "XWB": "PSE", "XKS": "XKX"}


def fetch(url, body=None, tries=4):
    data = json.dumps(body).encode() if body is not None else None
    for i in range(tries):
        try:
            req = urllib.request.Request(url, data=data, headers={
                "User-Agent": UA, "Content-Type": "application/json", "Accept": "application/json"})
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r)
        except Exception as e:  # network blips and 5xx: back off and retry
            if i == tries - 1:
                raise
            print(f"  retry {i + 1} after {e}", file=sys.stderr)
            time.sleep(3 * (i + 1))


def cached(name, fn):
    path = os.path.join(RAW, name)
    # --offline reuses every cached pull; otherwise only the static- ones (population, ISO
    # codes, income levels) are reused, and --refetch refreshes those too.
    if os.path.exists(path) and (OFFLINE or (name.startswith("static-") and "--refetch" not in sys.argv)):
        with open(path) as f:
            return json.load(f)
    data = fn()
    os.makedirs(RAW, exist_ok=True)
    with open(path, "w") as f:
        json.dump(data, f)
    return data


def by_country(filters):
    """All pages of USAspending spending_by_category/country for these filters."""
    rows, page = [], 1
    while True:
        d = fetch("https://api.usaspending.gov/api/v2/search/spending_by_category/country/",
                  {"filters": filters, "limit": 100, "page": page})
        rows += d.get("results", [])
        if not d.get("page_metadata", {}).get("hasNext"):
            return rows
        page += 1


def main():
    est = json.load(open(ESTIMATES))
    pulled = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")

    # --- World Bank income levels: high-income countries go off the map ---------------
    def wbc():
        return fetch("https://api.worldbank.org/v2/country?format=json&per_page=400")
    for r in cached("static-worldbank-countries.json", wbc)[1]:
        if r.get("incomeLevel", {}).get("id") == "HIC":
            HQ_CODES.add(r["id"])

    # --- Funding by country -------------------------------------------------------
    funding = {}  # code -> {name, health:{fy}, humanitarian:{fy}}
    totals = {s: {y: 0.0 for y in YEARS} for s in ACCOUNTS}
    hq = {s: {y: 0.0 for y in YEARS} for s in ACCOUNTS}
    for sector, accts in ACCOUNTS.items():
        for fy, (start, end) in YEARS.items():
            def pull(accts=accts, start=start, end=end):
                return by_country({
                    "tas_codes": {"require": [[a, fa] for a, fa, _ in accts]},
                    "time_period": [{"start_date": start, "end_date": end}],
                })
            print(f"USAspending {sector} {fy}…", file=sys.stderr)
            rows = cached(f"usaspending-{sector}-{fy}.json", pull)
            for r in rows:
                code = CODE_FOLD.get(r["code"], r["code"])
                amt = float(r["amount"] or 0)
                if not code:
                    continue
                if code in HQ_CODES:
                    hq[sector][fy] += amt
                    continue
                c = funding.setdefault(code, {"name": r["name"].title(),
                                              "health": {y: 0.0 for y in YEARS},
                                              "humanitarian": {y: 0.0 for y in YEARS}})
                c[sector][fy] += amt
                totals[sector][fy] += amt

    # --- Population + ISO numeric ids ---------------------------------------------
    def wb():
        return fetch("https://api.worldbank.org/v2/country/all/indicator/SP.POP.TOTL"
                     "?date=2024&format=json&per_page=20000")
    pop_rows = cached("static-worldbank-pop-2024.json", wb)[1]
    pop = {r["countryiso3code"]: r["value"] for r in pop_rows if r.get("countryiso3code") and r.get("value")}
    codes = cached("static-iso-codes.json",
                   lambda: fetch("https://cdn.jsdelivr.net/npm/i18n-iso-countries@7.14.0/codes.json"))
    numeric = {row[1]: row[2] for row in codes}  # [alpha2, alpha3, numeric]
    numeric["XKX"] = "-99"  # Kosovo has no ISO numeric; world-atlas leaves it unnumbered

    # --- Implied deaths (CGD method) ----------------------------------------------
    cpl = next(e for e in est["estimates"] if e["id"] == "cgd-fy2025")["cost_per_life"]
    countries = []
    for code, c in funding.items():
        row = {"iso3": code, "id": numeric.get(code), "name": c["name"], "pop": pop.get(code)}
        for s in ACCOUNTS:
            row[s] = {y: round(v) for y, v in c[s].items()}
        # Only drops count; a country whose aid rose gets 0, not a negative.
        dh = max(0.0, c["health"]["fy2024"] - c["health"]["fy2025"])
        du = max(0.0, c["humanitarian"]["fy2024"] - c["humanitarian"]["fy2025"])
        row["cut"] = round(dh + du)
        row["cut_health"] = round(dh)
        row["cut_humanitarian"] = round(du)
        row["implied_deaths"] = round(dh / cpl["health"] + du / cpl["humanitarian"])
        countries.append(row)
    countries.sort(key=lambda r: -r["implied_deaths"])
    missing = [r["iso3"] for r in countries if not r["id"]]

    sum_deaths = sum(r["implied_deaths"] for r in countries)
    out = {
        "_about": "Generated by aid-tracker/scripts/build-data.py. Do not edit by hand.",
        "built": pulled,
        "estimates": est,
        "funding": {
            "source": "USAspending.gov, obligations by place-of-performance country",
            "source_url": "https://www.usaspending.gov/",
            "accounts": {s: [{"code": fa, "name": n} for _, fa, n in a] for s, a in ACCOUNTS.items()},
            "years": {y: {"start": a, "end": b} for y, (a, b) in YEARS.items()},
            "fy2026_partial": date.today().isoformat() < YEARS["fy2026"][1],
            "totals": {s: {y: round(v) for y, v in t.items()} for s, t in totals.items()},
            "hq": {s: {y: round(v) for y, v in t.items()} for s, t in hq.items()},
            "hq_note": "Money booked to high-income countries (mostly US contractors and agency headquarters such as WHO and the Global Fund in Geneva and WFP in Rome) can't be placed on a map, so it's left off it, as the Lancet study leaves out high-income countries.",
            "implied_deaths_total": sum_deaths,
            "method": "Implied deaths = drop in health obligations FY2024 to FY2025 / $%s + drop in humanitarian obligations / $%s (CGD's cost per life saved)." % (cpl["health"], cpl["humanitarian"]),
            "pulled": pulled,
        },
        "countries": countries,
    }
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    with open(OUT, "w") as f:
        json.dump(out, f, separators=(",", ":"))
    print(f"wrote {OUT}: {len(countries)} countries, implied deaths {sum_deaths:,}", file=sys.stderr)
    for s in ACCOUNTS:
        print(f"  {s}: " + ", ".join(f"{y} ${totals[s][y]/1e9:.2f}B (HQ ${hq[s][y]/1e9:.2f}B)" for y in YEARS), file=sys.stderr)
    if missing:
        print(f"  no map id for: {', '.join(missing)}", file=sys.stderr)
    print("  top 10:", ", ".join(f"{r['name']} {r['implied_deaths']:,}" for r in countries[:10]), file=sys.stderr)


if __name__ == "__main__":
    main()
