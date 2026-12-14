# Aid Cuts Tracker

A page on deprogrammer.org that tracks the projected deaths from the 2025 US foreign-aid
cuts against independent estimates and counted deaths as they are published, from 2025 to
2030. Started 2026-12-10.

- **Projection:** Cavalcanti et al., *The Lancet* 2025; 406: 283-94
  ([PMC12274115](https://pmc.ncbi.nlm.nih.gov/articles/PMC12274115/)): 14,051,750 additional
  deaths by 2030 (8.5M-19.7M), 4,537,157 of them children under 5. The paper publishes only
  the 2030 totals, so the page draws them at an even pace from 1 Jan 2025.
- **Estimates so far:** Center for Global Development (FY2025), Boston University models
  (Nov 2025), Impact Counter (year one, frozen at 781,343).
- **Counted:** the Zambia NBER study (w36054), the first to count deaths rather than model them.
- **Map:** the drop in US global health and humanitarian aid obligations to each country,
  FY2024 to FY2025, from the USAspending.gov API, with implied deaths at CGD's cost per life
  saved ($3,457 health, $17,837 humanitarian). High-income countries are off the map, as in
  the Lancet study: their money is mostly agency headquarters (Geneva, Rome) and US contractors.

## Files

| Path | What it is |
|---|---|
| `data/estimates.json` | **The hand-checked figures.** Every number copied from its source, with the date it was read. Edit this to add a new estimate. |
| `scripts/build-data.py` | Pulls USAspending (by country and budget account), World Bank population and income levels, merges `estimates.json`, writes the plugin's `data/tracker.json`. Standard library only. |
| `scripts/check-sources.py` | Looks for new or changed figures (Impact Counter via headless Chrome, new papers citing the Lancet study via Europe PMC) and lists the sources to check by hand. Never edits anything. |
| `wp-plugin/aid-cuts-tracker/` | The WordPress plugin. Renders any page with post meta `_act_page = 1`. Works without JavaScript; `tracker.js` adds the timeline, live counter and map (d3 7.9.0, topojson-client 3.1.0, world-atlas 2.0.2 110m, all vendored). |
| `scripts/make-share-images.py` | Renders the share cards from `share-card.html` with the current figures. |
| `data/raw/` | Cached API pulls and the checker's state (gitignored). |

## Updating

1. `python3 -I aid-tracker/scripts/check-sources.py`. Read each flagged source; if it has a
   new figure, add it to `data/estimates.json` (`estimates` for modeled deaths to date,
   `observed` for counted deaths, `other_projections` for projections with a different
   scope) and set `updated`.
2. `python3 -I aid-tracker/scripts/build-data.py` refetches the funding data (USAspending
   updates monthly; FY2026 fills in through September 2026). `--offline` rebuilds from the
   cache.
3. When a headline figure changes, `python3 -I aid-tracker/scripts/make-share-images.py`
   redraws the share cards (`assets/share/og.png` 1200×630 for link previews, `ig.png`
   1080×1350 for Instagram) in headless Chrome from `scripts/share-card.html`.
4. Check the page locally, then deploy (below).

## Monthly refresh

`scripts/monthly-refresh.sh` runs on the 1st of each month at 09:00 on Keith's Mac
(LaunchAgent `live.keithratner.aidtracker`, plist in `scripts/`; runs on wake if the Mac was
asleep). It runs `check-sources.py` (report only), runs `build-data.py`, and when the funding
data changed (ignoring timestamps) uploads `tracker.json`, clears the site cache, checks the
page, and commits that file on master. It then sends the summary to Keith's phone. Log:
`data/raw/refresh-<date>.log`.

New estimates still go in by hand: the HQ recurring item "Review Aid Cuts Tracker sources"
(monthly, hq.keithratner.live) is steps 1 and 3 of "Updating" above, using that log.

Install or reinstall:
`cp aid-tracker/scripts/live.keithratner.aidtracker.plist ~/Library/LaunchAgents/ && launchctl bootstrap gui/$(id -u) ~/Library/LaunchAgents/live.keithratner.aidtracker.plist`.
Run now: `launchctl kickstart gui/$(id -u)/live.keithratner.aidtracker`.

## Local test

With the network's Docker site running (`network/dev/`):

```sh
docker cp aid-tracker/wp-plugin/aid-cuts-tracker/. channel-network-dev-wordpress-1:/var/www/html/wp-content/plugins/aid-cuts-tracker/
cd network/dev && docker compose --profile cli run --rm -T cli plugin activate aid-cuts-tracker --url=http://localhost:8088/deprogrammer/
docker compose --profile cli run --rm -T cli aid-tracker page --publish --url=http://localhost:8088/deprogrammer/
```

Then open http://localhost:8088/deprogrammer/aid-cuts/.

## Deploying

Same host as the network plugin (server details are in the private notes, not here): copy
`wp-plugin/aid-cuts-tracker/` to the multisite's `wp-content/plugins/`, activate it on
deprogrammer.org only, and run `wp aid-tracker page` (a draft; add `--publish` to publish).
A data-only update copies just `data/tracker.json` (plus `assets/share/` if the cards were redrawn).

## Sharing

Each page sends its own Open Graph and Twitter card tags (title, description, `og.png`) and
removes Yoast's, so link previews on Facebook, Bluesky, X and Substack show the card. The
share row (after the headline figures and again at the end) uses the phone's share sheet when
there is one, plus Copy link, Facebook, X, Bluesky, Substack (copies the link and opens Notes)
and Image for Instagram (shares or downloads `ig.png`, since Instagram has no web share link).
The Ko-fi link comes from the network plugin's `support_url` setting, falling back to
ko-fi.com/deprogrammer.

## With the Scrim theme (plugin 1.2.0, kratner/planning#110)

When deprogrammer.org runs the Scrim theme, this page's top bar takes the site's shared parts from it: the logo (Scrim settings, else Channel Network's), the site menu (with its submenus), the crumb (the page's section in that menu, e.g. "Data"), the accent colors (Site Editor palette), and the footer's Privacy link and "Made with Scrim" credit. The bar then runs full width like the video wall's and every other page's. The page keeps its Video wall, Tip and Share buttons. Under any other theme the filters (`scrim_site_menu`, `scrim_site_section`, `scrim_site_logo`, `scrim_site_brand`, `scrim_site_credit`, `scrim_site_privacy_url`) return nothing and the page looks as before, with its own crumb.
