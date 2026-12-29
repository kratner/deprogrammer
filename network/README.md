# Deprogramming network

The code behind **Deprogramming** (https://deprogrammer.org/network): one page that gathers the news and politics channels the curator actually watches, ranks their newest videos by those viewing habits, shows the videos the curator watched recently (with the full watch history, day by day, at `/network/history/`), and takes channel suggestions from visitors.

The page is a **Scrim** video wall. Scrim is a free WordPress plugin and theme for video sites (both in this folder): the plugin draws the wall and the overlay panes timed to the video, and the theme gives the rest of the site its look. A small second plugin, `channel-network`, hands Scrim Deprogrammer's own channel lineup, watch history and logo. Scrim's downloads and install steps: [fourounces.live/scrim](https://fourounces.live/scrim/).

## What's here

| Path | What it is |
|---|---|
| `wp-plugin/scrim/` | The Scrim plugin. Overlay panes and stages timed to the video, designed in Scrim Studio (wp-admin), for YouTube, Vimeo or your own files. Its `wall/` folder is the video wall: the page and its templates, YouTube feed fetching (RSS or YouTube Data API, cached, refreshed in the background), Highlighted picks, The Latest, the Showcase, the watch-history view, share links, visitor suggestions with a review queue, optional member accounts, settings and admin screens. Every action is a WordPress ability, so it also runs from WP-CLI (`wp scrim`, `wp scrim wall`), REST and MCP. WordPress 6.9+, PHP 8.1+. |
| `wp-theme/scrim/` | The Scrim theme: a block theme on Twenty Twenty-Five with a full-width video hero, your logo, colors and fonts from the Site Editor, light and dark modes, and the "Made with Scrim" footer credit. Works with or without the plugin. WordPress 6.7+, PHP 7.4+. |
| `wp-plugin/channel-network/` | Deprogrammer's content for the wall (since 1.23.0 it holds no wall code): `data/channels.json` (the public lineup), `data/watched.json` and `data/history/` (Recently watched and the full watch history), and the Deprogrammer logo, handed to Scrim through its `scrim_wall_*` filters. It also keeps `wp channel-network` working as a second name for `wp scrim wall`, on the sites where it's active. Needs Scrim active first. |
| `agent/`, `bin/scrim` | The `scrim` command line and an MCP server for Claude and other MCP hosts, both built from the plugin's abilities. See [`agent/README.md`](agent/README.md). |
| `scripts/channels.mjs` | Maintains the channel lineup: add/remove/exclude channels, weekly review reports, habit weights, the watched list, the watch-history archive (`history`), a YouTube-Music filter |
| `scripts/history-scrape.js` | Browser snippet that reads the curator's YouTube watch history (run in a signed-in browser session) |
| `scripts/build-plugin.mjs` | Copies the public part of the lineup (names, categories, relative 1-100 weights) into `channel-network`, and splits the watch-history archive into a small index plus one file per month |
| `scripts/history-save.mjs` | Saves a watch-history snapshot from a signed-in Chrome over its DevTools port (runs `history-scrape.js` in the tab when needed) |
| `scripts/check-admin-post.mjs` | Checks that every form and link the plugins send to `admin-post.php` has a handler |
| `scripts/promo-video.mjs` | Records the Scrim demo video (`release/scrim-promo.mp4`) from the live demo site |
| `dev/` | Local test site in Docker: WordPress multisite + MySQL, with `setup.sh` to rebuild it; `make-history.mjs` writes a synthetic archive (default 20,000 videos) for load-testing the history view |

The lineup, raw watch history, exclusions and deployment notes are personal and are not in this repository (`network/private/` is gitignored). `channel-network` ships only what the page shows.

## Running it locally

```sh
cd network
node scripts/build-plugin.mjs          # needs private/channels.json
docker compose -f dev/docker-compose.yml up -d
bash dev/setup.sh                      # http://localhost:8088/deprogrammer/network/
```

### The watch history view

`/network/history/` (in the Scrim plugin: `wall/includes/class-scrim-wall-history.php`, `wall/templates/history.php`, `wall/assets/history.js`) shows every network video in the archive, newest first, grouped by day, with a draggable date scrubber on the right edge (a handle on touch screens). It's built to stay fast as the archive grows by tens of thousands of videos:

- The page inlines only an index (days, per-category counts, channel table: ~16 KB for a year). From it, every day's position is computed before any video data loads, so the scrubber and scrollbar are exact from the first paint.
- Only rows near the viewport exist in the DOM (a few hundred nodes, whatever the archive size).
- Video data comes one month at a time (`data/history/YYYY-MM.json`, ~140 KB raw for a busy month), fetched when a day of that month comes into range. Months passed over during a drag aren't fetched, and new thumbnails wait until the drag or fling stops.
- `?d=YYYY-MM-DD` and `?cat=<category>` link to a date and filter; filters and resizing keep the day at the top in place.

Load test (`node dev/make-history.mjs && node scripts/build-plugin.mjs --history /tmp/history-20k.json`, then the local site with 4× CPU throttling): first paint 260 ms, no long tasks while loading or while scrubbing through a year, every scrubber jump drawn within two frames.

To run a wall like this on your own site, install the Scrim plugin (and, if you like, the theme) from [fourounces.live/scrim](https://fourounces.live/scrim/), activate it, pick your channels under Scrim in wp-admin, and add a YouTube Data API key in its settings (RSS works without one when YouTube's feeds are up). `channel-network` is only needed for Deprogrammer's own lineup: build it with `scripts/build-plugin.mjs`, copy it into `wp-content/plugins/` and activate it after Scrim.
