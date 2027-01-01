# The Human Cost of Mass Detention

A data page on deprogrammer.org, in the same set as the Aid Cuts Tracker and AI Progress to 2031.
It tracks three things, January 2024 to December 2026, month by month: habeas corpus petitions
filed in federal court by people in immigration detention, deaths in ICE custody, and the number
of people ICE holds. Started 2027-01-01 (Keith: "deprogrammer.org article - could go under data",
then "standalone page like Aid Cuts, add a link under the Data top navigation menu item"). Title picked by Keith
2027-01-01 ("the title isn't quite right - this is about more than just detention"; chose "The Human Cost of Mass
Detention"), page address /mass-detention/. The plugin and its folder keep the name ice-detention.

- **Habeas petitions:** nature-of-suit 463 (Habeas Corpus - Alien Detainee), monthly from October
  2024, from the Federal Judicial Center's Integrated Database via
  [Settlement Insight](https://settlementinsight.com/research/lawsuits-against-federal-government-immigration-share)
  (its [monthly CSV](https://settlementinsight.com/data/studien/lawsuits-against-federal-government-immigration-share/us_defendant_cases_by_month.csv)).
  Fiscal years: 2024 435, 2025 2,315, 2026 80,415.
- **Deaths:** ICE's [Detainee Death Reporting](https://www.ice.gov/detain/detainee-death-reporting)
  list (to 29 Oct 2026), plus December 2026 from
  [Wikipedia's list](https://en.wikipedia.org/wiki/List_of_deaths_in_ICE_detention).
- **People held:** TRAC's one-day counts, each linked to the TRAC bulletin that reported it. We
  found no count after 11 July 2026.
- **Ours:** the rough death rate per 100,000 held (a year's deaths over the mean of that year's
  one-day counts).

## Files

| Path | What it is |
|---|---|
| `data/ice.json` | **The hand-entered figures**, each with its source. Edit this when new figures come out. |
| `scripts/build-data.py` | Checks the figures against each other (months add up to the yearly totals) and writes the plugin's `data/ice-data.json`: month rows, headline figures, death rates. Standard library only. |
| `scripts/share-card.html`, `scripts/make-share-images.py` | Render `assets/share/og.png` (1200×630) and `ig.png` (1080×1350) in headless Chrome from the built data. |
| `wp-plugin/ice-detention/` | The WordPress plugin. Renders any page with post meta `_icd_page = 1`. Works without JavaScript; `page.js` draws the three charts (plain SVG). `page.css` starts as a copy of the set's shared stylesheet. |

## Updating

1. Add figures to `data/ice.json` (new months of habeas filings, deaths, TRAC counts) and set `updated`.
2. `python3 -I ice-detention/scripts/build-data.py` (stops on any mismatch)
3. `python3 -I ice-detention/scripts/make-share-images.py`
4. Check locally, then deploy. A data-only update copies `data/ice-data.json` and `assets/share/`.
   Some page text is written around the current figures (for example "has stayed above 7,500
   since", "More petitions than people held"); re-read the page after a data update.

Open gaps: habeas months January to September 2024 (the FJC IDB has them, nature-of-suit 463);
ICE detention counts after July 2026.

## Local test

With the network's Docker site running (`network/dev/`):

```sh
docker cp ice-detention/wp-plugin/ice-detention/. channel-network-dev-wordpress-1:/var/www/html/wp-content/plugins/ice-detention/
cd network/dev && docker compose --profile cli run --rm -T cli plugin activate ice-detention --url=http://localhost:8088/deprogrammer/
docker compose --profile cli run --rm -T cli ice-detention page --publish --url=http://localhost:8088/deprogrammer/
```

Then open http://localhost:8088/deprogrammer/mass-detention/.

## Deploying

Same host as the other data plugins (server details are in the private notes, not here): copy
`wp-plugin/ice-detention/` to the multisite's `wp-content/plugins/`, activate it on
deprogrammer.org only, and run `wp ice-detention page` (page /mass-detention/, a draft; add `--publish` to publish).

## Sharing

Same as the other data pages: the page sends its own Open Graph and Twitter card tags and removes
Yoast's; GA4 `share` events carry `item_id: ice-detention`, and `kofi_click` events carry
`page: ice-detention`.

## One combined chart (1.1.0)

The page shows one chart instead of three. Each line is divided by its own 2024 level (petitions per month, deaths per month as a 6-month average, and the average one-day count of people held), drawn on a log scale so a 233x rise and a 1.7x rise both fit. `build-data.py` writes these as the `index` block of `ice-data.json`.

## Book-ins (1.2.0)

A fourth line: people booked into ICE detention each month, from ICE's own Detention Statistics spreadsheets (table "ICE Initial Book-Ins by Arresting Agency and Month", FY2024 to FY2026, linked in `data/ice.json`). Base: the calendar-2024 monthly average (23,490). September 2025 and July 2026 are partial in ICE's files and are left out, not estimated. To update: download the newest FY file from ice.gov/detain/detention-management, copy the Total row into `bookins.monthly`, run `build-data.py`.
