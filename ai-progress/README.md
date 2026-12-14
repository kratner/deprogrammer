# AI Progress to 2030

A data page on deprogrammer.org, in the same set as the Aid Cuts Tracker. It shows
Anthropic's capability index (AECI) for its models over time, read off the company's own
published chart, and carries the report's fitted trend forward month by month to December
2030 under three scenarios. Started 2026-12-13.

- **Source:** Anthropic report, Figure 2.1.1.A, "Anthropic Epoch Capabilities Index (AECI)
  scores of Claude models over time" (page 8 of a 49-page PDF), as shown in Matthew Berman's
  video [*Anthropic Is WAY Further Ahead Than We Thought*](https://www.youtube.com/watch?v=ykamGE8Eghg&t=612s) at 10:12.
  Scores and dates are read by eye (about ±1 point, ±2 weeks).
- **The report's fit:** 15.0 points a year, a breakpoint at October 2025, then 32.6 a year
  (2.17×, 95% range 1.74× to 2.67×).
- **Our scenarios:** *holds* (32.6 a year continues; band from the 95% range), *fades* (back
  to 15 a year through 2027), *accelerates* (the 2.17× jump again in Oct 2027 and Oct 2029).

## Files

| Path | What it is |
|---|---|
| `data/eci.json` | **The hand-read figures**: each model's score and date, the fitted trend, scenario wording, source. Edit this when Anthropic publishes new scores. |
| `scripts/build-data.py` | Computes the trend, the three scenarios month by month, the band and the milestone dates; writes the plugin's `data/progress.json`. Standard library only. |
| `scripts/make-share-images.py` | Renders `assets/share/og.png` (1200×630) and `ig.png` (1080×1350) from `scripts/share-card.html` in headless Chrome. |
| `wp-plugin/ai-progress/` | The WordPress plugin. Renders any page with post meta `_aip_page = 1`. Works without JavaScript; `page.js` draws the chart (plain SVG). `page.css` starts as a copy of the Aid Cuts Tracker's stylesheet so the pages match. |

## Updating

1. Add or correct models in `data/eci.json` and set `updated`.
2. `python3 -I ai-progress/scripts/build-data.py`
3. `python3 -I ai-progress/scripts/make-share-images.py`
4. Check locally, then deploy (below). A data-only update copies `data/progress.json` and `assets/share/`.

## Local test

With the network's Docker site running (`network/dev/`):

```sh
docker cp ai-progress/wp-plugin/ai-progress/. channel-network-dev-wordpress-1:/var/www/html/wp-content/plugins/ai-progress/
cd network/dev && docker compose --profile cli run --rm -T cli plugin activate ai-progress --url=http://localhost:8088/deprogrammer/
docker compose --profile cli run --rm -T cli ai-progress page --publish --url=http://localhost:8088/deprogrammer/
```

Then open http://localhost:8088/deprogrammer/ai-progress/.

## Deploying

Same host as the other plugins (server details are in the private notes, not here): copy
`wp-plugin/ai-progress/` to the multisite's `wp-content/plugins/`, activate it on
deprogrammer.org only, and run `wp ai-progress page` (a draft; add `--publish` to publish).

## Sharing

Same as the Aid Cuts Tracker: the page sends its own Open Graph and Twitter card tags and
removes Yoast's; the share row offers the phone's share sheet, Copy link, Facebook, X,
Bluesky, Substack and Image for Instagram. GA4 `share` events carry `item_id: ai-progress`,
and `kofi_click` events carry `page: ai-progress`.

## With the Scrim theme (plugin 1.1.0, kratner/planning#110)

When deprogrammer.org runs the Scrim theme, this page's top bar takes the site's shared parts from it: the logo (Scrim settings, else Channel Network's), the site menu (with its submenus), the crumb (the page's section in that menu, e.g. "Data"), the accent colors (Site Editor palette), and the footer's Privacy link and "Made with Scrim" credit. The bar then runs full width like the video wall's and every other page's. The page keeps its Video wall, Tip and Share buttons. Under any other theme the filters (`scrim_site_menu`, `scrim_site_section`, `scrim_site_logo`, `scrim_site_brand`, `scrim_site_credit`, `scrim_site_privacy_url`) return nothing and the page looks as before, with its own crumb.
