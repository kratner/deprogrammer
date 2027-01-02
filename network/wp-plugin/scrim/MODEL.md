# Scrim overlay model (v1)

The overlay model from kratner/planning #81: what a pane and a cue are, where they're
stored, and how the page plays them. Scrim Studio (#82) edits these documents; the
starter overlays (#83) are documents of this kind.

Requirements (Keith, 2026-12-09):
- Overlays compose. Element panes are text, image, shape, animated SVG (neon) text,
  HTML5 animation and video. A compound pane holds other panes, including saved ones.
- Every pane has its own timeline. Its length is configurable, and it loops or plays once.
- A cue places a pane on a source video. The source video's length sets the main timeline.
- Videos are only ever embedded, never hosted: YouTube first, other embeddable services later.
  *Changed in 1.18.0 (Keith, 2026-12-12): YouTube does not allow overlays, so overlays now
  need a Scrim video, a file the site plays itself. YouTube stages are framed. See "Scrim
  videos and framed mode" below.*
- No new services: WordPress on the existing hosting, plus YouTube.

## Storage

Two post types, both with revisions. A post's content is its JSON document. Titles are
for people only.

| Post type      | Holds                                    | Lookup |
|----------------|------------------------------------------|--------|
| `scrim_pane`   | one reusable pane (often a compound)     | post id |
| `scrim_stage`  | the cues for one source video            | meta `_scrim_video` = `youtube:<id>` or `file:<uid>` |
| `scrim_source` | one Scrim video: a file the site plays (1.18.0) | meta `_scrim_uid` |

This needs no custom tables and nothing to migrate, and export/import comes free. Every
save runs `Scrim_Model::sanitize_pane()` or `sanitize_stage()` against
[types.json](types.json). Unknown types and fields are dropped, numbers are clamped,
colors and URLs are checked, and nesting is capped at 6 levels and 60 panes.

## Pane

```json
{
  "scrim": 1,
  "type": "group",
  "name": "Lower third",
  "aspect": 3.2,
  "glass": true,
  "length": 6,
  "loop": true,
  "props": {},
  "anim": [
    { "t": 0, "d": 0.8, "prop": "opacity", "from": 0, "to": 1, "ease": "out" }
  ],
  "children": [
    { "x": 4, "y": 10, "w": 60, "h": 45, "pane": { "type": "text", "props": { "text": "Hello" } } },
    { "x": 70, "y": 0, "w": 30, "h": 100, "ref": 123 }
  ]
}
```

- **Geometry:** a pane is a box with an `aspect` (width ÷ height). The cue sets its
  width. A child's `x, y, w, h` are percentages of its parent's box, so a pane designed
  once scales to any size. Text sizes are a percentage of the pane's height, using
  container query units.
- **`props`:** the type's fields, listed in `types.json`.
- **`anim`:** keyframes on the pane's own timeline, in seconds from the cue's start.
  Animated properties: opacity, x, y (% of the pane), scale, rotate (deg) and blur (px).
  When `loop` is on, the timeline wraps at `length`.
- **`ref`:** puts a saved `scrim_pane` inside this one. The server inlines references
  when it builds the page (cycles are cut) and keeps the id on the node, so Studio can
  link back to the source pane.
- **`html` type:** runs in a sandboxed iframe (`allow-scripts`, no same-origin). Saving
  one requires the `unfiltered_html` capability.
- **`video` type:** an embed through the provider adapter, either a poster or a muted
  playing mini player. An empty title or description is filled in with the video's own.

## Stage and cues

```json
{
  "scrim": 1,
  "video": { "provider": "youtube", "id": "zQgydA0UdIU" },
  "captions": "inherit",
  "info": { "place": "custom", "x": 4, "y": 52, "w": 40, "title": "", "show": true },
  "cues": [
    { "pane": 123, "at": 5, "dur": 20, "x": 4, "y": 8, "w": 34, "anchor": "tl",
      "enter": "flip", "exit": "fade", "play": "loop", "ccGuard": "inherit" }
  ]
}
```

- **Placement:** `x` and `y` are percentages of the stage's safe area: the hero minus its
  padding, the same area the info pane lines up with. `anchor` says which corner of the
  pane sits at that point.
- **Timing:** `at` is when the cue starts, in seconds of source video time. `dur` 0 means
  it shows until the end. Because cues follow the player's clock, seeking, pausing and
  looping keep them in sync.
- **`ccGuard`:** `move` lifts the pane clear of the captions, `allow` leaves it over them,
  and `inherit` uses the site setting. With `allow`, signed-in editors see a "Covers
  captions" tag. See the captions section in the 1.9.0 notes and #82.
- **`pane`:** either a saved pane's id or an inline pane.
- **`captions`** (stage): `inherit` uses the site setting; `on`, `viewer` (the viewer's
  YouTube choice) or `off` set captions for this video only. Studio's "Turn captions off
  for this video" sets `off`.
- **`info`** (stage, optional, plugin 1.13.0): the hero's built-in info card (kicker,
  title, note, Watch button). `show: false` hides it. `kicker`, `title`, `note` and
  `button` replace its text; blank keeps the default. `place: "custom"` puts it at `x`,
  `y` with width `w`, in the same coordinates as cues; `auto` (the default) leaves it at
  the bottom left. Stacked heroes (phones, portrait tablets) put it below the video. `templates/hero.php` applies
  it from the live stage (`CN_Page::hero_info()`), with or without cues.
- **`layouts`** (cue, optional, plugin 1.15.0): where the cue goes on other screens.
  `x`/`y`/`w` on the cue are the **desktop** layout (the base). `layouts.phone`,
  `layouts.tablet` and `layouts.wide` each hold either `{ "x", "y", "w" }` (an own position)
  or `{ "hide": true }`. Without an entry, tablet and wide use the desktop position and a
  phone puts the cue **below the video** (see Screens below).

### Screens (plugin 1.15.0)

Keith, 2026-12-11: on phones "Video on top, card below", and panes "Below the video".

| Layout | Viewport | Hero |
|---|---|---|
| phone | under 760 px wide | stacked: 16:9 video, then the pane band, the info card and controls |
| phone (landscape, 1.15.1) | 520 px tall or less, landscape, under 1280 px wide | video on the left at full height, uncovered; the info card, the pane band and the controls in a column on the right. The header is one row (mark, chips, buttons) |
| tablet | 760 to 1279 px | stacked when portrait (aspect ratio at most 1:1), otherwise like desktop |
| desktop | everything else | video fills the hero, cues over it (the base) |
| wide | 1440 px or wider and aspect ratio at least 1.5 | the two-column layout |

- A stacked hero never puts anything over the picture except cues given an own position
  on that layout (positions are then % of the video, not of the hero).
- The phone band (`.scrim-cues-flow`) shows one cue at a time, the one that started last.
- Keith, 2026-12-11: "mobile landscape needs a layout adjustment. Scrim covers up half of the video, top menu and link chips take up 2 lines". Studio has a Phone landscape 844 x 390 screen size; it uses the phone layout's placements. The video player does the same (band beside the video).
- `Scrim.layoutOf(window)` and `Scrim.placement(cue, layout)` are the shared rules, used by
  the runtime and by Studio.

## Runtime (assets/scrim-panes.js)

- `Scrim.types[type]` holds `render(node, el, ctx)` and an optional `tick(node, el, t)`.
  `Scrim.renderPane(node)` builds the DOM tree.
- `Scrim.stage(hero, doc, opts)` mounts each cue in `.scrim-cues`. While the video plays,
  it reads `ctl.time()` on each animation frame, shows and hides cues with their
  enter/exit transitions, and drives each pane's keyframes in local time.
- **Reduced motion and Save-Data:** cues whose window includes 0 s show still, with no
  keyframes, enter animations or embeds.
- **Without JavaScript:** only the server-rendered info pane shows.

## Scrim Studio (#82, plugin 1.12.0; 1.13.0; 1.14.0; 1.15.0; 1.16.0)

wp-admin → Channel Network → Scrim Studio (`includes/class-scrim-studio.php`,
`assets/studio.js|css`, `canvas.css`).

- **Library:** stages and panes, with live mini previews. Drag a pane onto a stage's video.
- **Pane Designer:** forms built from `types.json`; compound panes with new or saved parts
  (layers tree, reorder, drag and resize, "copy it in here" to stop following a saved
  pane); keyframes on the pane's own timeline; a "Used in" list.
- **Stage:** an iframe renders the host's real page around the hero (the
  `scrim_studio_canvas` action; for Channel Network, `CN_Page::studio_canvas`, the real
  page itself since 1.16.0) at a chosen screen size, so media queries and the two-column layout match what visitors get. Cues
  are dragged and resized there, and a timeline has a track per cue (move, trim, seek).
  The caption area is drawn; a cue over it gets a warning with three fixes: move clear,
  keep it here, or turn captions off for this video. "Preview as visitors see it" plays
  with the real transitions and caption guard.
- **Since 1.13.0:** the New stage dialog corrects a pasted link to its video id and shows
  a preview (playing video, title, channel, length, description) before anything is made;
  the header names the mode (Stage Editor, Pane Designer); a tool bar on the stage has
  Select (V), Preview (P), Add a pane and Info card. The info card is selected, dragged
  and resized like a cue, has its own lane and properties, and Delete hides it.
  Length and description come from the YouTube Data API (`video_meta` `duration`,
  `summary`); without an API key the preview player supplies the length and there is no
  description.
- **Since 1.14.0:**
  - **Home is the page as a wall** of videos, section by section in page order (host filter
    `scrim_studio_wall`; for Channel Network, `CN_Wall::sections()`). Cards with a scrim are
    lit up (green for live, amber for draft) and play a live preview of their panes: the
    real stage at 960x540, scaled to the card, on a clock that plays each cue's first
    seconds in turn, mounted only while on screen. All / Scrimmed / Unscrimmed filter.
    Clicking any card opens its stage, or a new one seeded for that video.
  - Sections marked `order` / `pin` are dragged into order and pinned through the host's
    abilities (`scrim_studio_wall_actions`: Channel Network's `channel-network/order-videos`,
    `pin-video`, `page-videos`). Sections marked `add` (Highlighted, Showcase; 1.30.4) take a
    new video by link through `add-video` (section, video, first), from "+ Add video" in the
    header or the row's own "+ Add" button. Highlighted: the curator's order, the first is the hero.
    Recently watched: only pinned videos keep a place (the `cn_watched_pins` option, with
    their card data), so they stay at the top after the viewing history updates; dropping a
    video among the pins pins it, dragging one below them unpins it.
  - The New stage dialog lists every video on the page, top down, each marked with its scrim.
  - **Starter panes** (`scrim/starter.json`, `Scrim_Starter`): eleven ready-made panes
    installed once; "Restore starter panes" in the Panes tab, `wp scrim starter --restore`
    or the `scrim/install-starter` ability bring back deleted ones.
- **Scrims in the video player (1.14.0).** Keith, 2026-12-11: visitors see scrims on the
  "Hero + the video player". A card whose video has a live stage opens in a YouTube API
  player (`Scrim.providers.youtube.create(mount, id, { player: true })`: controls, sound,
  fullscreen, no loop) with the stage over it on the player's clock. The stage comes from
  the public `GET /wp-json/scrim/v1/stage?id=` (published stages and panes only, 404
  otherwise); the page lists the scrimmed ids in `CN.scrim.videos` so only those fetch.
- **Since 1.15.0: one stage, four layouts.** A Phone / Tablet / Desktop / Widescreen switch
  over the canvas sets the screen size (each count shows the cues with their own placement
  there). The inspector's Position section works on the chosen layout: Desktop edits the
  base position; Phone offers Below the video / Over the video / Hidden; Tablet and
  Widescreen offer Same as desktop / Own position / Hidden. Dragging a cue on a non-desktop
  layout gives it its own position there. The timeline marks cues hidden on that layout.
  The phone band and the band in the video player follow the same rules.
- **Since 1.16.0: screen views, hover and drag guides.** Keith, 2026-12-11: "page preview
  should mirror the appearance of the actual page with separate previews for each
  supported resolution. Maybe we can scroll between extra wide, widescreen, hd/tv, tablet,
  and mobile views. Hover effect should be more apparent, with a pulsing glow effect on
  hover. Clicking and dragging should include guides to preview drop zones as objects are
  dragged to different positions."
  - The canvas is the real page: `CN_Page::studio_canvas` sends Studio's iframe to the
    network page with `?scrim_canvas=VIDEO&scrim_cc=…` (admins only, no admin bar, not
    cached), which renders the page as visitors see it with VIDEO in the hero. The old
    placeholder page remains for a site with no network page.
  - A strip of live previews, one per view: Extra wide 2560×1080, Widescreen 1920×1080,
    HD / TV 1280×720, Tablet 820×1180, Mobile 390×844, Mobile landscape 844×390. Scroll it
    sideways (it snaps), use the arrows or pick a tab; the view in the middle is the one
    edited, the others mirror the stage on the same clock. Views load when first scrolled
    into sight. Extra wide and Widescreen share the Widescreen layout.
  - Hover: a pulsing green glow and the pane's name on what a click selects (steady glow
    with reduced motion). Studio's marks are scaled by `--sst-z` (1 / canvas scale) so they
    stay readable on the scaled-down canvas.
  - Drag guides: the area (video, or the card's area), its center lines and where the item
    started; an edge or middle that lines up with the area, another pane or the top of the
    captions lights a magenta line (amber for captions) and snaps there; Alt skips
    snapping. The selection tag reads the position while dragging. Dragging a pane in
    from the list shows where it drops ("Drops here"), or the band it goes to on phones.
  - In Preview, the page's own controls work but links that leave the page do not.
- **Since 1.16.1: Home has no library column** (Keith, 2026-12-11, marked up in
  `docs/drawings/scrim-studio.tldraw`; he chose "Home only"). The wall runs full width and
  ends with a Panes section (live previews; open one, New pane, Restore starter panes).
  The Pane Designer keeps the column.
- **Since 1.17.0: the Stage Editor works in panels** (Keith, 2026-12-11: "remove the left
  column, make it a draggable resizable panel. Do the same for the right column items").
  Library, Selected pane, Video, Captions, Info card and Cues are panels
  (`assets/studio-panels.js`). Each sits in the left or right dock or floats over the
  stage. Drag a panel by its title: over a dock a line shows where it goes; elsewhere it
  floats and snaps to the stage's and other panels' edges. Double-click a title to float or
  dock it, drag the corner to resize, and use the fold and close buttons. "Panels ▾" lists
  every panel and resets the layout. Drag the line beside a dock to resize it; double-click
  it to reset. The layout is kept per browser (localStorage `sst-ws-stage`). At 900px and
  under nothing floats. Selecting a pane opens Selected pane; selecting the info card opens
  Info card. This follows the behavior of Team Hub's Preflight panels, rewritten for Scrim
  (no code shared).
- **Since 1.17.4: opening from Home, Escape, and stage zoom** (Keith, 2026-12-12). On Home a
  click only selects a card; the pencil (shown on hover, on the selected card, and always on
  touch screens), a double-click or Enter opens it. Escape closes what is in front, one thing
  per press: a dialog, the Panels menu, a text field, the selection, a pane opened from a
  stage (back to that stage), then the editor (back to Home, asking first about unsaved
  changes). The Stage Editor zooms the stage on its own, apart from the timeline: − / Fit / +
  in the tool bar, the keys + − 0, Ctrl/⌘ + scroll, trackpad pinch (Chrome and Firefox send
  it as Ctrl + wheel, Safari as gesture events) and two-finger pinch on a touch screen.
  Zoomed in, the view scrolls (two fingers); switching screens goes back to Fit. Pinch over
  the timeline zooms the timeline.
- **Since 1.17.3: moving between Home and the editors** (Keith, 2026-12-11: "how do we get
  out of the stage editor? it should be smooth to switch back and forth"). "‹ Home" in the
  header, the Scrim Studio name, and a Home button at the top of the Stage Editor's tool
  rail all go back to Home. Every switch is a browser history entry, so Back and Forward
  move between Home and the editors; a new, unsaved stage has its own address
  (`#video=ID`). Home comes back scrolled where it was. Leaving asks first only when
  something changed (a new stage nobody has touched leaves quietly).
- **Since 1.17.2: a Super ultrawide screen view** (Keith, 2026-12-11: "a wider layout to
  accommodate the triple-wide monitor size 5120x1440"): 5120 × 1440, 32:9 (Dual QHD), first
  in the Stage Editor's screen strip. It falls in the Widescreen overlay layout, like every
  screen 1440px+ and wider than 3:2, so cues need no new layout; the page already fills it
  (video left, lists right).
- **Since 1.17.1: named workspaces** (Keith, 2026-12-11: "enable saving the workspace and
  panel positions and states with named workspaces"). Panels ▾ → Workspaces: save the
  layout (docks, widths, floating places and sizes, folded and closed panels) under a name,
  load it, save changes to it (the menu marks a changed one), or delete it. Kept per user in
  the `scrim_studio_workspaces` user meta (POST `scrim/v1/studio/workspaces`), so they
  follow the user between computers; up to 30 per editor.
- **Since 1.17.1: Home wall drag and hover** (Keith, 2026-12-11). Cards glow with a pulse on
  hover. Dragging a card leaves the others in place and shows a glowing "Drops here"
  separator in the gap where it will land; the card moves on drop, and a drop outside its
  section changes nothing.
- **Since 1.17.0: no "Scrim panes" / "Scrim stages" admin menu items** (Keith, 2026-12-11:
  "may be unnecessary as we're building it all into scrim studio"). The post types stay
  (data, revisions, MCP); their list and Add screens redirect to Scrim Studio.
- Saves go through the `scrim/save-*` abilities over REST, so Studio, WP-CLI and MCP share
  one validator. Runtime hooks Studio uses: `Scrim.stage(hero, doc, { edit, clock })`,
  `entry.destroy()`, `Scrim.animate`, `Scrim.captions.zone(hero, true)`, the hero entry's
  `ensure()` and `setPaused()`, and the YouTube adapter's `seek(t)`.

## Scrim videos and framed mode (1.18.0)

Keith, 2026-12-12: "We need to be able to demonstrate the overlays functionality. We
cannot risk violating YouTubes T and C's." YouTube's Required Minimum Functionality says:
"You must not display overlays, frames, or other visual elements in front of any part of
a YouTube embedded player, including player controls". It also says the player must not
be cropped or changed, may autoplay only when more than half of it is visible, and must
be at least 200x200. Vimeo (API Addendum §3.4, Player Integrity) and Rumble have the same
kind of rule. So:

- **Framed mode.** `Scrim_Model::overlays_ok($provider)` (the filter
  `scrim_overlay_providers`, default `['file']`) and `Scrim.overlays` / `Scrim.framed(doc)`
  in the runtime decide it. On a stage for a provider that isn't allowed overlays, every
  cue goes to the flow band outside the player, and nothing is drawn over the player. A
  YouTube hero (`.scrim-hero.is-framed`) shows the whole player, not cropped or scaled,
  with the info card, band and controls below it. The hero autoplays only when more than
  half of it is visible.
- **Scrim videos** (`scrim_source`, type `source` in types.json). Each is either a
  `media` attachment (a `video/*` file in the Media Library) or an https `src`, plus an
  optional poster (`posterMedia` / `poster`), title, description, duration, `license`
  (own, public-domain, cc0, cc-by, cc-by-sa, pexels, other), `credit`, `creditUrl` and
  `sourceUrl`. Attachment ids are turned into URLs when the video is read
  (`Scrim_Model::source()`; REST `GET /scrim/v1/source?id=<uid>`). A stage for one has
  `video: { provider: "file", id: <uid> }`.
- The runtime's `Scrim.providers.file` is an HTML5 `<video>` with the same controller as
  the YouTube adapter. A muted, looping background video in the hero, with controls in
  the player dialog. hls.js loads only for `.m3u8` sources.
- Abilities `scrim/list-videos`, `get-video`, `save-video`, `delete-video`; WP-CLI
  `wp scrim video list|get|save|delete|add`.
- Sync: bundles carry `videos` (as file URLs, since attachment ids are per site). On
  import, a Scrim video that is already on the site is kept as it is, and one without an
  https URL is skipped.
- Studio: Scrim videos show their poster. A Scrim video's stage plays the file on the
  canvas. A YouTube stage's Video panel says it is framed.

Channel Network's **Showcase** (option `cn_showcase`, `CN_Showcase`) is the hand-placed
section above Recently watched, for Scrim videos (and YouTube videos). Settings: `hero_source`
`highlight` | `showcase` (which video the hero plays), and `credit_optin` (the footer's "Made
with Scrim · A Four Ounces project"; off until an admin ticks Settings → Footer credit. Before
1.33.5 it was `credit`, which is no longer read, so no earlier value can show it;
`Scrim_Wall_Settings::get( 'credit' )` still answers, for the Scrim theme).

## Guided tour (#105, 1.19.0)

`Scrim_Tour` (includes/class-scrim-tour.php, assets/tour.js + tour.css). Steps come
from the `scrim_tour_steps` filter: Scrim gives the welcome, the two Studio steps and the
close, and Channel Network adds Settings and queue steps (`CN_Admin::tour_steps`). A step
is `id`, `order`, `title`, `text`, `screen` (`any`, or `page` + optional `tab` /
`defaultTab`), `url` (where Next goes when the step is on another screen), `target` (CSS
selector; spotlighted, and none means a centered card) and an optional `link`. Settings
rows carry `data-scrim-tour="…"` to be pointed at.

- Launcher: a walking figure, not a question mark, since that is for help (#106). It's in
  the toolbar (front and back) and in Studio's header.
- First run: a notice on the dashboard and the plugin's screens until the tour is started
  or dismissed.
- Progress is per user, in user meta `scrim_tour`: `{ status: new | running | paused | done
  | dismissed, step }`. REST `GET/POST /scrim/v1/tour`, abilities `scrim/tour-status` and
  `scrim/tour-reset`, and `wp scrim tour status|reset [--user=]`.
- In the card: Next / Back, arrow keys, and a step list (jump to any step). Esc or × pauses
  the tour, and the launcher resumes it on the paused step's screen. "End the tour" sets it
  done.
- Text is all `__()` in PHP and goes to the script in the boot data (#104).

## Readable text (1.20.0)

Keith, 2026-12-13, on the demo: overlay text was "trimmed" at the top, bottom and right,
and Scrim should "help users avoid design errors such as these ... make it easy for users
to design attractive and readable displays".

- **Text fits its box.** A text pane's `size` is now its largest size. When the words don't
  fit at that size they wrap at spaces, then shrink until every line fits
  (`Scrim.fitText`, rerun on resize, show and web-font load). Text is never cut off: below
  10px it stops shrinking and shows in full past its box. `data-fit` on `.scrim-text` is how
  far it shrank.
- **Studio warns.** The selected cue shows "Text shrank to fit this pane" (shrunk below 75%)
  or "Some text is too small to read here" (about 12px on a real screen), with a
  "Make the pane bigger" button (25% wider, on the screen layout being edited).
- **Glass panes carry a dark tint** so light text reads over bright video (clouds, snow,
  sky). The backdrop blur alone did nothing inside a cue: the cue's animated wrapper is a
  backdrop root.
- **No drift in the band below the video.** x/y keyframes move a pane over the picture; in
  the phone/framed band they would push it off the screen, so they're off there.

## Not yet

Themes (#84).

## Studio editing fixes (1.21.0)

- Framed (YouTube) stages: the info card's width (`info.w`, with `place: "custom"`) now
  holds in the band below the video, on the site and in Studio. Panes in that band are laid
  out automatically: Studio no longer lets them be dragged or resized there.
- The page in each Studio preview scrolls like the real page; selecting something scrolls it
  (with its label and handle) into view, and "More below" marks content past the first screen.
  The preview keeps the screen's real size, because the page's layout depends on its height.
- Double-click a pane on a stage to open it in the Pane Designer; "Back to the stage" (or
  Escape) returns.
- Pane Designer: zebra edit border; parts that are invisible at the playhead show as ghosts;
  empty parts say what they need; the timeline lists every part with its keyframes; panes can
  be dragged in from the Panes list; pinch or Ctrl/⌘ + scroll zooms the preview.

## The engine as its own plugin (1.22.0, #98 step 1)

- Scrim is now the `scrim` plugin (`wp-plugin/scrim/`: `scrim.php`, `includes/`, `assets/`,
  `types.json`, `starter.json`, this file). It was the `scrim/` and `assets/scrim/` folders
  inside channel-network.
- Data names did not change: post types `scrim_pane`, `scrim_stage`, `scrim_source`, REST
  `scrim/v1`, abilities `scrim/*`, `wp scrim`, option and meta keys. A site that ran Scrim
  inside channel-network keeps its panes and stages once both plugins are active.
- Constants: `SCRIM_VERSION`, `SCRIM_DIR`, `SCRIM_URL`. Text domain `scrim` (shared with the
  theme for now; revisit in #104).
- Hosts: channel-network wires itself in on `plugins_loaded` (priority 5) when
  `class_exists( 'Scrim_Model' )`, through the existing filters, plus
  `scrim_cli_categories` (new: ability categories `wp scrim ability list` shows). Without
  Scrim, channel-network still serves the page with no hero, Showcase or overlays, and shows
  an admin notice.
- The Scrim theme shows an "Activate Scrim" notice while the plugin is inactive.
- Never activate Scrim next to a channel-network older than 1.22.0: both would declare the
  `Scrim_*` classes (fatal). Deploy order: send both, then activate Scrim.

## The video wall moves into the engine (1.23.0, #98 step 2)

- The whole wall is now in `wp-plugin/scrim/wall/` (`wall.php` boots it): the page template,
  cards, hero, Showcase, Highlighted, feeds, settings, suggestion queues, member accounts,
  the history view, wp-admin screens, `channel-network/*` abilities and `wp channel-network`.
- channel-network 1.23.0 is a thin host (`Requires Plugins: scrim`). It supplies
  Deprogrammer's data and brand through filters:
  `scrim_wall_data_dir` / `scrim_wall_data_url` (a folder with `channels.json`,
  `watched.json`, `history/`), `scrim_wall_name` ("Deprogramming"), and `scrim_wall_logo`
  (light, dark and mark images). Without a host the wall still runs: an empty lineup, the
  site name as the page's name, and that name as text in place of a logo.
- Keith, 2026-12-13: the engine keeps drawing the page with its own template (blocks placed
  by the theme come later), and stored names stay (`cn_*` options, `cn_suggestions`, REST
  `channel-network/v1`, `channel-network/*` abilities, `wp channel-network`). The moved code
  also kept its `CN_*` class and constant names (`CN_DIR`/`CN_URL` now point at `wall/`,
  `CN_VERSION` = `SCRIM_VERSION`); they get Scrim names, with a migration, before the theme
  ships publicly. Still Deprogrammer-specific in the engine: the accent color in
  `wall/assets/network.css` (becomes a theme/brand setting) and the `channel-network` text
  domain.
- Deploy: classes moved between the plugins, so `deploy.sh` stages both plugins and the
  theme on the server and swaps all folders in one command.

## Brand settings in the theme (Scrim 1.24.0 + theme 0.3.0, #98)

- The engine reads `scrim_wall_brand` (`accent`, `accent_dark`; hex) and prints the wall's
  accent as CSS variables after `network.css`: `--cn-accent`, `--cn-accent-soft` and
  `--cn-accent-ink` (white or near-black, whichever reads better on the accent), for light
  and dark mode, plus the hero/player overlay accent (`--scrim-accent`, `--scrim-glow`).
  No filter value means the Deprogrammer greens, unchanged.
- The Scrim theme adds Appearance → Customize → Brand (`inc/brand.php`): the wall's name,
  the two accent colors and three logos (light, dark, small mark). It hooks
  `scrim_wall_name`, `scrim_wall_brand` and `scrim_wall_logo` at priority 20, so a set value
  wins over a host plugin's (channel-network); an empty field leaves the host's value.
- What it doesn't change: colors saved inside panes and stages (a text pane's color is the
  pane's own and is edited in Studio), Studio's own interface green, and the page title next
  to the logo (that's the WordPress page's title).

## Framed hero stays pinned in two columns (1.24.1)

- Keith, 2026-12-13 (1919×921): with a YouTube (framed) hero in the two-column layout, the
  hero scrolled away with the page and left 2/3 of the screen empty beside the right column.
  "We should prevent this on all screen resolutions and layouts."
- Now the framed hero is pinned like a Scrim-video hero: sticky under the top bar (and the
  admin bar), exactly the screen's height. `scrim.js` measures the band under the video
  (`--scrim-band-h`, ResizeObserver), and the video's width is set so video + band fit:
  `min(100%, (100svh - top bar - band) × 16/9)`, never under 400px. A band too tall for that
  scrolls inside the hero column (`overflow-y: auto`), so the column is never empty.
- One-column layouts (under 1440px wide, or narrower than 3:2) are unchanged: the hero sits
  above the page there, so nothing is left beside it.

## scrim-library.json import and export (1.25.0, #98)

The wall's library as one portable file: categories, channels and highlighted videos.
Code: `wall/includes/class-cn-library.php` (format, export, import), `class-cn-library-admin.php`
(the wp-admin tab). Stored names stay `cn_*` until the rename step (Keith, 2026-12-13).

- **Format** `"format": "scrim-library", "version": 1`, with `categories[]` (`key`, `label`),
  `channels[]` (`provider`, `id` or `url`, `name`, `url`, `category`, `weight`, `network`, `also`)
  and `videos[]` (`provider`, `id` or `url`, `title`, `channel`, `channel_id`, `note`, `added`,
  `fresh_from`, `pinned`, `archived`). Full description in the class header.
- **Import adds and updates, never deletes.** Categories match on key; channels and videos on
  provider + id (a channel given by @handle URL matches the lineup's own URL first, else it is
  looked up on YouTube during the real import). Unchanged rows are counted, not written.
- **Where it lands:** categories and channels in the option `cn_library`, merged over the host's
  channels.json by the `cn_lineup` filter (priority 5, before wp-admin additions). A site with no
  host data gets its whole lineup from an import. Videos become Highlights, keeping their added
  time, pin and archive state; new ones go after the existing list in file order.
- **Only YouTube rows** import for now; other providers are reported as skipped.
- **Dry run first everywhere:** the ability defaults to `dry_run: true`; the CLI takes `--dry-run`;
  wp-admin uploads to a preview and applies only on Import (the upload waits in a per-user
  transient for an hour, so Import applies exactly what was previewed).
- **Entry points:** abilities `channel-network/library-export` and `channel-network/library-import`
  (so the scrim MCP has `channel_network_library_export` / `_import`),
  `wp channel-network library export [<file>]` / `import <file> [--dry-run] [--format=json]`,
  and Channel Network → Import / export in wp-admin.
- **Not in the file:** Scrim stages, panes and videos (scrim/export bundles), the watch history,
  settings and suggestions.
- **Undo an import:** `wp option delete cn_library` removes every imported category and channel
  (the host's lineup remains). Imported highlights are removed by hand in the Highlights tab.

## Intro text setting (1.26.0) and SVG brand logos (theme 0.3.1), #98

- **Intro text:** the paragraph under the hero is the wall page's own content, as before. It can
  now be edited in Channel Network → Settings → Intro text and through the settings abilities
  (`intro` in get-settings / update-settings), as plain text, one paragraph, up to 600 characters;
  empty = none. It is written to the page, never stored in `cn_settings`, and only when it changes.
  `wp channel-network create-page` now starts a new page with a generic line, not Deprogrammer's.
- **support_url** is settable through update-settings too (https only, as in wp-admin).
- **Theme 0.3.1:** brand logos may be SVG attachments (WordPress keeps no sizes for SVGs, so the
  file URL is used). WordPress still refuses SVG uploads in the Media Library by default, so
  SVG logos are added by script (`private/scripts/testbed-brand.php` for the test bed).
- The wall's top-bar title is the WordPress page's title; the brand name is what the wall calls
  itself in text ("Sign in to …", emails, `CN.name`).

## Category configurator (1.27.0, #98)

Code: `wall/includes/class-cn-categories.php` (logic), `class-cn-categories-admin.php` (the tab).

- **What it does:** add, rename, reorder and remove the wall's categories (the filter chips and
  each card's label), and move channels between them. wp-admin → Channel Network → Categories
  (category list with ↑/↓ order buttons, then every channel with a category menu), the abilities
  `channel-network/list-categories`, `save-categories`, `set-channel-category`, and
  `wp channel-network categories [list|add|rename|order|remove|move]`.
- **Stored in `cn_library`** (CN_Library::stored/store), never in the host's lineup file:
  - `categories`: only labels that differ from the host's, and categories the host doesn't have.
    Renaming back to the host's label removes the row.
  - `category_order`: chip order by key. Keys it doesn't list (a new host or imported category)
    come after, in their own order.
  - `removed_categories`: keys to hide. A removed key that still has channels is shown anyway, so
    a channel never loses its category. An import that adds the key back un-removes it.
  - A moved channel is a channel row with its new category (like an import's update).
- **Keys never change.** Channels, members' saved filters and `#category` links point at them;
  renaming changes the label only. A category added again after removal gets a new key.
- **Removing a category with channels** needs a destination (`moves`), else the save is refused.
- **Chips:** only categories with at least one channel get a filter chip (and a place in a
  member's default-filter menu). The suggest-a-channel form still lists every category.

## The site's look, menu and brand (1.28.0 with theme 0.4.0, #110)

Keith, 2026-12-14: with the Scrim theme on, "the rest of the site adopts the wall's look".

- **Site menu in the top bar:** the wall and its history view print `Scrim_Wall_Page::site_menu()`,
  the `scrim_wall_site_menu` filter's markup: the Scrim theme's menu component (theme
  `inc/menus.php`). Since 1.33.5 the wall prints only the markup, escaped with `wp_kses`
  (`Scrim_Kses::allowed()`): any `<style>`/`<script>` the theme sends with it is dropped, and the
  menu's layout (`network.css`, which also maps its colors `--sm-*` → `--cn-*`) and its
  close-on-outside-click/Escape script (`site-menu.js`) are the wall's own copies of the theme's.
  It folds into a menu button below 1400px. Other themes add nothing.
- **Which menu, and "varies by page"** (Keith, 2026-12-14: set the admin up so the test bed
  matches deprogrammer.org, then switch live and keep its layout). Nothing is set page by page:
  - Header menu: the Navigation menu picked on the Site menu block (Site Editor → header →
    block settings → Menu), else the menu the previous theme's header used (adopted on
    `after_switch_theme`, theme mod `scrim_adopted_menus`), else the newest Navigation menu.
  - Submenus are dropdowns in the bar and labeled groups in the menu-button panel.
  - Footer links: the menu picked on the Footer block, else the previous theme's footer links
    (a menu or links typed into its Navigation block), else Privacy and Support.
  - The bar's section ("/ Data"): the top-level menu item the page sits under; posts and post
    archives belong to the item that lists posts (the posts page, or a page with a Query Loop
    or Latest Posts). The theme shows it with the Section block; the apps read
    `scrim_site_section` for their crumb. The wall keeps its own title.
- **Wall settings** (Settings tab → Wall): Video wall page, Name, Logo, Logo for dark mode,
  Small logo for phones.
  - **Video wall page** is not stored as an option: saving moves the `_cn_network_page` marker
    (`CN_Page::set_page_id`) onto the chosen page and off every other; "None" removes it.
  - **Name** wins over the host's `scrim_wall_name`; empty = the host's, else the site title.
  - **Logos** (`CN_Plugin::logo`): a Logo set here replaces the host's whole set (its dark and
    mark fall back to it, never to the host's). With no Logo here, each slot is this setting,
    else the host's (`scrim_wall_logo`), else the Site Logo. The theme's header uses the same
    function, so the header and the wall always match.
- **Colors** come from the Site Editor palette (Accent, Accent (dark mode)) through the theme's
  `scrim_wall_brand` filter. The Customize → Brand section (theme 0.3.x) is gone; its values
  move once to the palette and these settings (theme `inc/upgrade.php`, `scrim_brand_moved`).

## Video providers, Vimeo first (1.29.0, #98)

- **One registry:** `includes/class-scrim-providers.php` (`Scrim_Providers`) knows each host: `youtube`, `vimeo`, `file` (a Scrim video). It parses links (every YouTube form; `vimeo.com/ID`, `/channels/x/ID`, `player.vimeo.com/video/ID`), names videos in storage, gives watch and embed URLs and pictures, and looks Vimeo videos up through its oEmbed (title, author, author page, picture, length; cached a day).
- **Keys:** a YouTube video is still its bare 11-character id, so no stored data changes. Any other host's video is `provider:id` (`vimeo:76979871`): highlight ids, card `data-video`, `window.CN.scrim.videos`, Studio's `#video=` and its canvas `video=`. A stage still stores `video.provider` and `video.id` apart, and its index meta stays `provider:id`.
- **Browser:** `Scrim.providers.vimeo` (Vimeo's Player.js) returns the same controller as `youtube` and `file`. Its clock comes from `timeupdate`, because `time()` must answer at once. It is created paused and started once: autoplay plus `play()` at ready, or two quick `play()` calls, leave Vimeo stuck at 0:00. Vimeo is framed like YouTube (Vimeo's API terms, §3.4 Player Integrity): panes go in the band, never on the player. A background player asks for no controls, which Vimeo honors only for videos on its paid plans.
- **Wall:** a highlight can be a Vimeo video (admin, CLI, abilities, member suggestions). It keeps `thumb` and `channel_url` from Vimeo, since neither can be derived from the id. Cards, the feature, the hero (framed) and the player dialog (`Open on Vimeo`) handle it, and a Vimeo stage plays in the dialog and the hero. The members' Save button is hidden on Vimeo cards for now.
- **Library:** `scrim-library.json` videos may be `"provider": "vimeo"` with an `id` or `url`, plus optional `thumb` and `channel_url` (looked up when missing). Export writes them the same way.
- **Studio:** New stage takes a Vimeo link (preview, length, "Open its stage"). The stage editor shows `Vimeo ↗`, the framed note and the Vimeo picture, and the canvas renders the Vimeo hero.
- **Not yet:** unlisted Vimeo videos (privacy hash), Vimeo in the Showcase, saving Vimeo videos for members, other hosts (Dailymotion, Rumble).

## Vimeo channels in the lineup (1.30.0, #98)

- **Ids:** a Vimeo person is `vimeo:<user>` (`vimeo:staff`), a Vimeo channel `vimeo:channels/<name>`. YouTube channels keep their `UC…` ids. `Scrim_Providers::channel_id()` reads them from links, `channel_url()` and `channel_feed()` give the page and the feed, and `CN_Lineup::valid_id()` accepts either kind.
- **Feeds:** `CN_Feeds` reads a Vimeo channel from its public RSS feed (`…/videos/rss`, about the last 10 uploads) whatever the source setting, since there's no key to use. Its videos are stored as `vimeo:<id>` with `thumb` and `duration`, are never Shorts, and the feed's picture becomes the channel's avatar (the YouTube channels.list call skips Vimeo ids). Fixtures: `vimeo_staff.xml`, `vimeo_channels_staffpicks.xml` (`:` and `/` become `_`).
- **Adding:** wp-admin's lineup form, `wp channel-network lineup-added add`, the `add-channel` ability and `scrim-library.json` take a vimeo.com person or channel link, or a link to one of its videos (its channel comes from Vimeo's oEmbed). A new channel is checked by reading its feed, which also gives its name. Library rows: `"provider": "vimeo"`, `"id": "staff"` or `"channels/staffpicks"`, or a `url`; export writes them the same way.
- **Page and Studio:** stream and The Latest cards carry the Vimeo picture and play in the dialog; Studio's automatic lists show the picture too. Categories, ordering and removing work as for YouTube channels.
- **Not yet:** visitor channel suggestions stay YouTube only; Vimeo showcases and groups aren't channels yet.

## Timeline fit, a timed info card and transitions (1.31.0, #110)

Keith, 2026-12-21: "The timeline needs to fit dynamically based on video length … drag start and end handles to adjust when it appears … fade panes in and out, with adjustable fade settings. Transitions should get their own context-aware panels."

- **Timeline zoom:** Fit (and the starting zoom) fits the whole video to the timeline's width, however long it is; it re-fits when the panel resizes while at Fit. The Zoom slider is logarithmic, from Fit up to 200 px a second. Ruler steps go up to 15 and 30 minutes and 1 hour. The Pane Designer's timeline works the same way on the pane's own length.
- **Dragging bars:** every bar has a start and an end handle. A bar that shows to the end of the video keeps its end handle; dragging it to the very end (within 0.05 s) sets "to the end" again (`dur` 0). A drag now keeps working when selecting the bar redraws the timeline (it used to need a second try on an unselected bar).
- **A timed info card:** `info.at` and `info.dur` (seconds, as for cues; both 0 or missing = always shown, as before) and `info.enter` / `info.exit` (`fade`, `flip`, `slide` or `none`, default `none`). The Info card row on the timeline is draggable and resizable; the Info card panel has a Timing section (start, length, "Start at playhead", "End at playhead"). On the page, `hero.php` renders a card that starts later with `is-timed-off` (hidden in place, `visibility: hidden`, so nothing around it moves), and `Scrim.stage` shows it in its window. `CN_Page::hero_stage()` keeps a stage with no cues when its card is timed (`CN_Page::info_timed()`).
- **Transition settings** (cue and `info`): `enterDur` / `exitDur` (seconds, 0 = the transition's own length) and `enterEase` / `exitEase` (`auto`, `out`, `in`, `inout`, `linear`). The runtime passes them to CSS as `--scrim-in-dur`, `--scrim-in-ease`, `--scrim-out-dur`, `--scrim-out-ease`; each rule falls back to the old values, so stages saved before 1.31.0 look the same. A pane is hidden after its Out has run (`outMs`).
- **`Scrim.transitions`** (scrim-panes.js) lists each transition with its label, own In and Out length and easing, and which settings it takes (`params`). Studio builds its Transitions panel from it, so a new transition is an entry there plus its CSS. `Scrim.fxTiming(c, way)` gives a cue's actual length and easing.
- **Transitions panel** (Studio, right dock, after Selected pane): for the selected cue or the Info card, an In and an Out section, each with the transition and, when the transition takes them, Length (slider plus number, with "Back to the fade's own (0.6 s)") and Easing. It says when Out can't run (shown to the end) and when the card isn't timed. Selected pane's Motion section now keeps only Play, with a one-line In/Out summary and a "Transitions…" button. The timeline draws each In and Out as a ramp at the bar's ends.
- **Out keyframes:** each Out now has its own keyframes (`scrim-cue-fade-out`, `-flip-out`, `-slide-out`). Out used to play the In's keyframes in reverse, so a pane that faded in and out kept the same animation name, the browser didn't restart it, and the pane vanished instead of fading out. That affected every cue with the same In and Out before 1.31.0.
- **Next:** more transitions (slide with a direction, zoom, wipe, blur).

## The tour starts only from its own buttons (1.31.1)

- `tour.js` started the tour on a click on anything with `data-scrim-tour`. Tour steps use the same attribute to mark their target, so a click anywhere in those Settings rows (Video wall page, Video source, API key, Member sign-in, Featured hero, Hero video, Footer credit…) opened the tour and was cancelled: the wall-page dropdown wouldn't open and those checkboxes couldn't be ticked (Keith, 2026-12-21). Only `start`, `dismiss`, `launch` and the toolbar's Guided tour link start it now.

## Settings menu, wall page search, logo thumbnails (1.31.2)

Keith, 2026-12-21.
- **Menu:** Channel Network's first submenu item is now "Settings" (was "Network & queues"); it holds every Channel Network setting.
- **Video wall page** is a searchable combobox instead of a dropdown of every page ("so it will scale when there are potentially hundreds of pages"). Opening it lists the first 20 pages by title, with "— None —"; typing searches through the REST API (`wp/v2/pages`, any status, 20 at a time, with "Showing 20 of N. Type to narrow it down."). Arrow keys, Enter and Esc work; "View it" follows the choice. It still posts `cn_settings[wall_page]`.
- **Logos:** each slot (Logo, Logo for dark mode, Small logo for phones) is a clickable thumbnail that opens the media library, with "Replace…" over it. With no image of its own, the slot shows what the wall uses instead (as saved) and says where it comes from ("In use now: the logo your Channel Network plugin supplies."). Remove goes back to that.
