#!/usr/bin/env python3
"""
FILE: build-data.py
PATH: ai-progress/scripts/build-data.py

Builds the AI Progress page's data file from the hand-read figures in data/eci.json:
the fitted trend, four scenarios month by month to the horizon, the uncertainty band and
the milestone dates. Writes wp-plugin/ai-progress/data/progress.json. Standard library only.

  python3 -I ai-progress/scripts/build-data.py
"""
import json
import math
import os
from datetime import date, datetime, timezone

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
SRC = os.path.join(ROOT, "data", "eci.json")
OUT = os.path.join(ROOT, "wp-plugin", "ai-progress", "data", "progress.json")
MILESTONES = [200, 250, 300, 400, 500, 750, 1000, 1500]


def year(d):
    """Decimal year of an ISO date."""
    d = date.fromisoformat(d)
    start = date(d.year, 1, 1)
    return d.year + (d - start).days / (date(d.year + 1, 1, 1) - start).days


def jobs():
    """METR's task-size ladder, and the same growth carried forward at its two doubling rates."""
    j = json.load(open(os.path.join(ROOT, "data", "jobs.json"), encoding="utf-8"))
    last = j["measured"][-1]
    for p in j["projected"]:
        days = (date.fromisoformat(p["date"]) - date.fromisoformat(last["date"])).days
        p["minutes"] = [round(last["minutes"] * 2 ** (days / j["doubling_days"][k])) for k in ("long_run", "since_2023")]
        # The wording is written by hand, so stop if the numbers behind it move (160 hours = a work month).
        got = [m / 60 / 160 for m in p["minutes"]]
        want = p.pop("months")
        if any(abs(g - w) > max(0.5, w * 0.06) for g, w in zip(got, want)):
            raise SystemExit(f"jobs.json: {p['label']} is now {got[0]:.1f} to {got[1]:.1f} work months; reword it")
    # What-if: growth itself doubles every year from January 2027 (the "takes off" rule), and
    # a speed multiple for how much human work one day of AI work equals. 1,920 hours = a work year.
    k, start, x = j["takeoff"], year(last["date"]), year(j["takeoff"]["date"]) - 2027
    years = []
    for d in (j["doubling_days"]["long_run"], j["doubling_days"]["since_2023"]):
        rate = 365.25 / d
        doublings = rate * (2027 - start) + rate / math.log(2) * (2 ** x - 1)
        years.append(last["minutes"] * 2 ** doublings / 60 / 1920)
    k["computed_years"] = [round(v, 1) for v in years]
    day = 24 * k["speed"] / 1920
    if any(abs(g - w) > w * 0.06 for g, w in zip(years, k["years"])) or abs(day - k["day_years"]) > 0.6:
        raise SystemExit(f"jobs.json: take-off is now {years} work years, one AI day {day:.1f}; reword it")
    return j


def main():
    src = json.load(open(SRC, encoding="utf-8"))
    t = src["trend"]
    t0, v0, s1, s2 = year(t["break"]), t["value_at_break"], t["slope_before"], t["slope_after"]
    lo, hi = s1 * t["ratio_low"], s1 * t["ratio_high"]

    def trend(x):
        return v0 + (s1 if x < t0 else s2) * (x - t0)

    def hold(x, s=s2):
        return v0 + s * (x - t0)

    def fade(x):
        # Slope eases linearly from s2 to s1 through 2027, then stays at s1.
        a = hold(2027.0)
        if x <= 2027.0:
            return hold(x)
        if x <= 2028.0:
            u = x - 2027.0
            return a + s2 * u - (s2 - s1) * u * u / 2
        return a + s2 - (s2 - s1) / 2 + s1 * (x - 2028.0)

    b1, b2, b3 = year("2027-10-01"), year("2029-10-01"), year("2031-10-01")
    s3 = s2 * t["ratio"]
    s4 = s3 * t["ratio"]
    s5 = s4 * t["ratio"]

    def accelerate(x):
        if x <= b1:
            return hold(x)
        v1 = hold(b1)
        if x <= b2:
            return v1 + s3 * (x - b1)
        v2 = v1 + s3 * (b2 - b1)
        if x <= b3:
            return v2 + s4 * (x - b2)
        return v2 + s4 * (b3 - b2) + s5 * (x - b3)

    def takeoff(x):
        # Recursive self-improvement what-if: the slope doubles every year from 2027,
        # s2 * 2^(x - 2027), integrated.
        if x <= 2027.0:
            return hold(x)
        return hold(2027.0) + s2 / math.log(2) * (2 ** (x - 2027.0) - 1)

    models = sorted(src["models"], key=lambda m: m["date"])
    last = max(year(m["date"]) for m in models)
    hy, hm = map(int, src["horizon"].split("-"))
    ly, lm = date.fromisoformat(models[-1]["date"]).year, date.fromisoformat(models[-1]["date"]).month

    months = []
    y, m = ly, lm + 1
    if m > 12:
        y, m = y + 1, 1
    while (y, m) <= (hy, hm):
        x = y + (m - 1) / 12 + 1 / 24  # mid-month
        months.append({
            "month": f"{y}-{m:02d}", "t": round(x, 4),
            "fade": round(fade(x), 1), "hold": round(hold(x), 1),
            "hold_low": round(hold(x, lo), 1), "hold_high": round(hold(x, hi), 1),
            "accelerate": round(accelerate(x), 1),
            "takeoff": round(takeoff(x), 1),
        })
        m += 1
        if m > 12:
            y, m = y + 1, 1

    fns = {"fade": fade, "hold": hold, "accelerate": accelerate, "takeoff": takeoff}
    end = months[-1]["t"]

    def cross(fn, v):
        x = last
        while x <= end + 1e-9:
            if fn(x) >= v:
                yy = int(x)
                mm = min(12, int((x - yy) * 12) + 1)
                return f"{yy}-{mm:02d}"
            x += 1 / 240
        return None

    out = {
        "built": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "updated": src["updated"],
        "source": src["source"],
        "metric": src["metric"],
        "trend": dict(t, break_t=round(t0, 4), slope_low=round(lo, 1), slope_high=round(hi, 1),
                      now=round(trend(last), 1), now_date=models[-1]["date"]),
        "scenarios": {k: dict(v, end=round(fns[k](end), 1),
                              slopes=({"accelerate": [s2, round(s3, 1), round(s4, 1), round(s5, 1)]}.get(k)))
                      for k, v in src["scenarios"].items()},
        "accelerate_breaks": ["2027-10", "2029-10", "2031-10"],
        "models": [dict(m, t=round(year(m["date"]), 4)) for m in models],
        "months": months,
        "milestones": [{"value": v, **{k: cross(fn, v) for k, fn in fns.items()}} for v in MILESTONES],
    }
    out["scenarios"]["hold"]["end_low"] = months[-1]["hold_low"]
    out["scenarios"]["hold"]["end_high"] = months[-1]["hold_high"]
    out["jobs"] = jobs()
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    with open(OUT, "w", encoding="utf-8") as f:
        json.dump(out, f, indent=1, ensure_ascii=False)
        f.write("\n")
    s = out["scenarios"]
    print(f"wrote {OUT}: {len(months)} months; Dec end fade {s['fade']['end']}, hold {s['hold']['end']} "
          f"({s['hold']['end_low']}-{s['hold']['end_high']}), accelerate {s['accelerate']['end']}, takeoff {s['takeoff']['end']}")


if __name__ == "__main__":
    main()
