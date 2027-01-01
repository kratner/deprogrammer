#!/usr/bin/env python3
"""
FILE: build-data.py
PATH: ice-detention/scripts/build-data.py

Builds the ICE Detention page's data from the hand-entered ice-detention/data/ice.json:
  wp-plugin/ice-detention/data/ice-data.json
Checks the figures against each other first and stops on any mismatch (monthly habeas counts
must add up to the fiscal-year totals, monthly deaths to the calendar-year totals).

  python3 -I ice-detention/scripts/build-data.py

Standard library only.
"""
import datetime as dt
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
BASE = os.path.dirname(HERE)
SRC = os.path.join(BASE, "data", "ice.json")
OUT = os.path.join(BASE, "wp-plugin", "ice-detention", "data", "ice-data.json")


def fail(msg):
    sys.exit("build-data: " + msg)


d = json.load(open(SRC, encoding="utf-8"))
hab, dea, det = d["habeas"], d["deaths"], d["detention"]

# ---- Checks ------------------------------------------------------------------
fy = {}
for ym, n in hab["monthly"].items():
    y, m = map(int, ym.split("-"))
    k = f"FY{y + 1 if m >= 10 else y}"
    fy[k] = fy.get(k, 0) + n
for k, n in fy.items():
    if k in hab["fiscal_years"] and hab["fiscal_years"][k] != n:
        fail(f"habeas {k}: months add to {n}, fiscal_years says {hab['fiscal_years'][k]}")
for y, months in dea["monthly"].items():
    if len(months) != 12:
        fail(f"deaths {y}: {len(months)} months")
    if sum(months) != dea["years"][y]:
        fail(f"deaths {y}: months add to {sum(months)}, years says {dea['years'][y]}")
pts = sorted(det["points"], key=lambda p: p["date"])
nc = det["no_conviction"]
if nc["of"] != pts[-1]["count"]:
    fail("no_conviction.of should equal the latest detention count")

# ---- Month rows, Jan 2024 to Dec 2026 ----------------------------------------
det_by_month = {}
for p in pts:
    det_by_month.setdefault(p["date"][:7], p)
months = []
for y in sorted(dea["monthly"]):
    for i, n in enumerate(dea["monthly"][y]):
        ym = f"{y}-{i + 1:02d}"
        months.append({
            "month": ym,
            "deaths": n,
            "habeas": hab["monthly"].get(ym),
            "detained": det_by_month.get(ym, {}).get("count"),
        })

# ---- Headline figures ---------------------------------------------------------
fys = hab["fiscal_years"]
peak_h = max(hab["monthly"].items(), key=lambda kv: kv[1])
peak_d = max(pts, key=lambda p: p["count"])
end24 = [p for p in pts if p["date"].startswith("2024")][-1]
last = pts[-1]

# Rough deaths per 100,000 people held: the year's deaths over the mean of that year's one-day counts.
rates = []
for y, n in sorted(dea["years"].items()):
    yp = [p["count"] for p in pts if p["date"].startswith(y)]
    if yp and y in dea["monthly"]:
        mean = sum(yp) / len(yp)
        rates.append({"year": y, "deaths": n, "mean_held": round(mean), "counts": len(yp), "per_100k": round(n / mean * 1e5, 1)})

headline = {
    "habeas_fy24": fys["FY2024"], "habeas_fy25": fys["FY2025"], "habeas_fy26": fys["FY2026"],
    "habeas_x_fy25": round(fys["FY2026"] / fys["FY2025"], 1),
    "habeas_x_fy24": round(fys["FY2026"] / fys["FY2024"]),
    "habeas_peak_month": peak_h[0], "habeas_peak": peak_h[1],
    "habeas_first_month": min(hab["monthly"]), "habeas_first": hab["monthly"][min(hab["monthly"])],
    "habeas_per_day_fy26": round(fys["FY2026"] / 365),
    "deaths_2024": dea["years"]["2024"], "deaths_2025": dea["years"]["2025"], "deaths_2026": dea["years"]["2026"],
    "deaths_2025_2026": dea["years"]["2025"] + dea["years"]["2026"],
    "deaths_2018_2024": sum(v for k, v in dea["years"].items() if "2018" <= k <= "2024"),
    "deaths_worst": max(n for ms in dea["monthly"].values() for n in ms),
    "held_end_2024": end24["count"], "held_end_2024_date": end24["date"],
    "held_peak": peak_d["count"], "held_peak_date": peak_d["date"],
    "held_latest": last["count"], "held_latest_date": last["date"],
    "held_x": round(last["count"] / end24["count"], 1),
    "no_conviction_pct": round(nc["count"] / nc["of"] * 100, 1),
}
if headline["habeas_fy26"] <= headline["held_peak"]:
    fail("the page says FY2026 petitions outnumber the peak one-day count; that's no longer true")

# ---- One chart: each series as a multiple of its 2024 level ------------------------
# Habeas: the FY2024 monthly average (435 / 12). Deaths: a trailing 6-month average over the
# 2024 monthly average (11 / 12). People held: each one-day count over the mean of 2024's counts.
base_h = fys["FY2024"] / 12
base_d = dea["years"]["2024"] / 12
held24 = [p["count"] for p in pts if p["date"].startswith("2024")]
base_p = sum(held24) / len(held24)
dm = [(m["month"], m["deaths"]) for m in months]
idx_h = [{"x": ym, "v": n, "i": round(n / base_h, 2)} for ym, n in sorted(hab["monthly"].items())]
idx_d = []
for k in range(5, len(dm)):
    avg = sum(n for _, n in dm[k - 5:k + 1]) / 6
    idx_d.append({"x": dm[k][0], "v": round(avg, 2), "i": round(avg / base_d, 2)})
idx_p = [{"x": p["date"], "v": p["count"], "i": round(p["count"] / base_p, 2)} for p in pts]
# Book-ins: each month over the calendar-2024 monthly average (ICE spreadsheets).
bk = d["bookins"]["monthly"]
bk24 = [v for k, v in bk.items() if k.startswith("2024")]
if len(bk24) != 12: fail("book-ins need all twelve months of 2024 for the base")
base_b = sum(bk24) / 12
idx_b = [{"x": ym, "v": n, "i": round(n / base_b, 2)} for ym, n in sorted(bk.items())]
index = {
    "base": {"habeas": round(base_h, 1), "deaths": round(base_d, 2), "held": round(base_p), "bookins": round(base_b)},
    "habeas": idx_h, "deaths": idx_d, "held": idx_p, "bookins": idx_b,
    "last": {"habeas": idx_h[-1]["i"], "deaths": idx_d[-1]["i"], "held": idx_p[-1]["i"], "bookins": idx_b[-1]["i"]},
}

out = {
    "built": dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
    "updated": d["updated"],
    "headline": headline,
    "rates": rates,
    "index": index,
    "months": months,
    "habeas": {k: hab[k] for k in ("label", "about", "source", "source_url", "data_url", "fiscal_years", "share_of_us_cases", "note")},
    "deaths": {k: dea[k] for k in ("label", "source", "source_url", "extra_url", "years", "years_note", "fiscal_years", "note")},
    "detention": {"label": det["label"], "source": det["source"], "source_url": det["source_url"], "points": pts, "note": det["note"]},
    "bookins": {k: d["bookins"][k] for k in ("label", "source", "source_url", "files", "note")},
    "events": d["events"],
    "context": d["context"],
}
os.makedirs(os.path.dirname(OUT), exist_ok=True)
with open(OUT, "w", encoding="utf-8") as f:
    json.dump(out, f, indent=1, ensure_ascii=False)
    f.write("\n")
print(json.dumps(headline, indent=1))
print(json.dumps(rates, indent=1))
print(json.dumps(index['last']), json.dumps(index['base']))
print(f"wrote {OUT}", file=sys.stderr)
