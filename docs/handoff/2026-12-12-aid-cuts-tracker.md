# Handoff: Aid Cuts Tracker (deprogrammer.org/aid-cuts)

State on 2026-12-12, for a new Claude Code session that works only on the Aid Cuts Tracker.
This repo is public: server details, backups and undo commands are in the private notes, not here.

## Paste this as the first message

Open the session in `~/Projects/deprogrammer`. That loads the gitignored root `CLAUDE.md`, which pulls in
`network/private/CLAUDE.md`.

```
I'm working on the Aid Cuts Tracker page on deprogrammer.org (my personal Deprogrammer Project, separate
from my company work). Repo: ~/Projects/deprogrammer (github.com/kratner/deprogrammer, public).

Before doing anything:
1. Read docs/handoff/2026-12-12-aid-cuts-tracker.md (this state snapshot), then aid-tracker/README.md
   (sources, files, update, deploy).
2. Read the Aid Cuts Tracker sections of network/private/CLAUDE.md (search "Aid Cuts Tracker"): server
   access, deploy steps, backups, undo, the social posts. Gitignored; never into the public repo.
3. `git -C ~/Projects/planning pull`, then check the HQ "deprogrammer" project (hq_project) and the
   recurring "Review Aid Cuts Tracker sources" item (hq_recurring).
4. `git log --oneline -10 -- aid-tracker` and `git status`, and confirm the live plugin version
   (1.1.2 at handoff) before changing anything.

Ground rules: personal accounts only (never my work Google Workspace, inbox, gws CLI or work Google
Cloud project); scan staged files for server details and personal data before every public commit;
work on a branch, merge it yourself and push as kratner; test in the local Docker site first; ask me
before deploying anything visitors will notice and before any social post.

Today I want to: <what you want to work on>
```

## Where it stands

- **Live** at https://deprogrammer.org/aid-cuts/ since 2026-12-10: a WordPress page rendered by its own
  plugin, `aid-cuts-tracker` **1.1.2**, active on deprogrammer.org only. Linked as "Aid Cuts" in the site
  menu, and from the page's top bar back to the network video wall.
- **What it shows:** the Lancet projection (Cavalcanti et al. 2025: 14,051,750 extra deaths by 2030,
  4,537,157 of them children under 5) drawn as an even pace from 1 Jan 2025, with a live counter; model
  estimates so far (CGD, Boston University, Impact Counter, frozen at 781,343); counted deaths (Zambia,
  NBER w36054, 625 recorded); three further studies; and a red heat map of the drop in US health and
  humanitarian aid by country, FY2024 to FY2025 (USAspending), turned into implied deaths at CGD's cost per
  life saved. Works without JavaScript.
- **Data:** `aid-tracker/data/estimates.json` (hand-checked figures, `updated` 2026-12-10) plus
  `build-data.py` output. Last data refresh 2026-12-10.
- **Sharing:** own Open Graph card (`og.png`, wording "in USAID-supported provinces (Zambia)"), Instagram
  card (`ig.png`), share row and Ko-fi link.

## Version history

| Version | Date | What |
|---|---|---|
| 1.0 / 1.1.0 | 2026-12-10 | Page, timeline, map; share row, Ko-fi, social cards; published and added to the menu |
| (data) | 2026-12-10 | Three studies added (maternal deaths, HIV services, interviews); share-card wording fix |
| 1.1.1 | 2026-12-11 | "Video wall" pill in the top bar (icon only under 600px) |
| 1.1.2 | 2026-12-11 | Phone layout: estimates table as cards under 600px, footer links stack |

## Posted so far

All logged in Social Hub under the label **Aid Cuts Tracker**
(https://social.keithratner.live/activity?label=Aid%20Cuts%20Tracker), 6 accounts: Four Ounces Facebook
Page, personal Facebook, Bluesky, X, Threads and a Substack Note (2026-12-10/11). Links and undo steps are
in the private notes. Social Hub groups them on its Posts page as one "Posted directly" row.

## Running on its own

- **Monthly refresh:** LaunchAgent `live.keithratner.aidtracker` on Keith's Mac, 1st of each month at 09:00,
  runs `aid-tracker/scripts/monthly-refresh.sh`: source check (report only), funding data rebuild, and
  when the funding data changed it deploys `tracker.json`, clears the cache, checks the page and commits.
  It sends a summary to Keith's phone. First run: **2027-01-01**. Log: `aid-tracker/data/raw/refresh-<date>.log`.
- **Monthly by hand:** HQ recurring "Review Aid Cuts Tracker sources": read what `check-sources.py`
  flagged, add new figures to `estimates.json`, redraw the share cards if a headline number changed,
  deploy.

## Known limits and gotchas

- No registry of actual deaths exists; the page keeps model estimates and counted deaths apart on
  purpose. No source publishes per-country death projections, which is why the map uses funding drops.
- cgdev.org and foreignassistance.gov block automated fetches (Cloudflare); PMC full text is behind
  reCAPTCHA, Europe PMC works. Impact Counter is read by rendering its page in headless Chrome.
- Never name a template variable `$page` (WordPress global): it once showed another page's title.
- Facebook can cache a bad preview image; the fix (touch `og.png`, Sharing Debugger "Scrape Again") is
  in the private notes.
- Clearing the live cache: `wp cache flush` plus the LiteSpeed purge action (exact command in the private
  notes).

## Open items

Nothing is open or waiting on Keith in HQ for the tracker. Possible next steps, none requested yet:
- New estimates as they are published (the monthly review).
- FY2026 funding data as USAspending fills it in (through September 2026).
- A Deprogrammer or Four Ounces Bluesky account (posts so far went out from Keith's personal one).
