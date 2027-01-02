=== Scrim ===
Contributors: rats1966
Tags: video, overlay, youtube, vimeo, video gallery
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.33.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Timed overlays for YouTube, Vimeo and self-hosted videos, built in a visual editor, plus a video wall page for the channels you follow.

== Description ==

Scrim puts panels, captions, lower thirds and info cards over a video, each timed to the
second, and lays them out for wide screens and phones. You build them in **Scrim Studio**,
a visual editor in wp-admin with a live preview of your page.

* **Panes and stages.** A pane is one overlay (text, a list, an image, a quote, a counter and
  more). A stage is a timeline of panes for one video. Each pane has a desktop position and
  an optional phone position; without one it sits in a band below the video on phones.
* **Scrim Studio.** Drag panes on the preview, set their in and out times on the timeline,
  and check them at common screen sizes, including 21:9 and 32:9 monitors.
* **Videos from YouTube, Vimeo or your own files** (MP4, WebM or HLS streams).
* **The video wall.** A page of videos from the channels you choose: a full-screen hero,
  Highlighted picks, The Latest, a Showcase of your overlays, and an archive by month.
  Visitors can suggest channels and videos; you review them in a queue.
* **Optional member accounts.** Visitors can sign in with Google or an emailed link to
  follow channels and save videos. Off until you turn it on.
* **Abilities for automation.** Every Scrim action is a WordPress ability (Abilities API),
  so it works from REST, WP-CLI (`wp scrim`, `wp scrim wall`) and MCP clients.

Scrim works with any theme. The free **Scrim** theme is designed around it.

== Installation ==

1. Install and activate Scrim from Plugins > Add New, or upload the zip.
2. Open **Scrim > Scrim Studio** in the admin menu. The guided tour walks through the
   first stage.
3. For the video wall, go to **Scrim > Settings**, pick the page that shows the
   wall, and add the channels it follows. A YouTube Data API key (optional) gives faster,
   fuller channel updates than the public RSS feeds.

== Frequently Asked Questions ==

= Do I need a YouTube API key? =

No. Without one, Scrim reads each channel's public RSS feed. A key (from the Google Cloud
console, YouTube Data API v3) adds channel names, avatars and more videos per refresh.

= Does Scrim add a credit link to my site? =

Only if you ask it to. **Scrim > Settings > Footer credit** adds "Made with Scrim" to the video
wall's footer. It is off by default.

= Where is my data stored? =

In your WordPress database: overlays as posts (scrim_pane, scrim_stage, scrim_source),
settings as options, and suggestions in a `scrim_wall_suggestions` table.

== External services ==

Scrim connects to the services below only for the features that need them.

**YouTube (Google).** Used when a stage, the hero or the video wall shows a YouTube video.

* Visitors' browsers load the YouTube player (`www.youtube.com/iframe_api`, `www.youtube-nocookie.com`)
  and thumbnails (`i.ytimg.com`, `yt3.ggpht.com`) when a page shows a YouTube video. YouTube
  receives the visitor's IP address and browser details, as with any embedded video.
* Your server fetches channels' public feeds (`www.youtube.com/feeds/videos.xml`) and video
  details (`www.youtube.com/oembed`) when the wall refreshes or you add a video. If you add an
  API key, it also calls the YouTube Data API (`www.googleapis.com/youtube/v3`) with that key
  and the channel or video ids. No visitor data is sent.
* Terms: https://www.youtube.com/t/terms and https://developers.google.com/youtube/terms/api-services-terms-of-service ·
  Privacy: https://policies.google.com/privacy

**Vimeo.** Used when a stage shows a Vimeo video.

* Visitors' browsers load the Vimeo player (`player.vimeo.com`, including `player.vimeo.com/api/player.js`).
  Vimeo receives the visitor's IP address and browser details.
* Your server fetches the video's title and thumbnail from `vimeo.com/api/oembed.json` when you add it.
* Terms: https://vimeo.com/terms · Privacy: https://vimeo.com/privacy

**Google Sign-In.** Used only when you turn on member accounts and a Google client ID is set.

* The wall page loads `accounts.google.com/gsi/client` for the sign-in button.
* When a visitor signs in, your server sends the sign-in token Google returned to
  `oauth2.googleapis.com/tokeninfo` to check it. Scrim stores the account's Google id and
  email address in the visitor's WordPress account.
* Terms: https://policies.google.com/terms · Privacy: https://policies.google.com/privacy

**Akismet (optional).** If the Akismet plugin is active, suggestions sent through the wall's
forms are checked with Akismet, under Akismet's own terms (https://akismet.com/tos/) and
privacy policy (https://automattic.com/privacy/).

Self-hosted HLS streams play with hls.js, which ships inside the plugin; no outside service is used.

== Source code ==

Scrim has no build step. Its JavaScript and CSS ship as written: every .js and .css file in the
plugin is its own readable source. The public repository, with the plugin's full history:
https://github.com/kratner/deprogrammer/tree/master/network/wp-plugin/scrim

The one minified file is a third-party library:

* **hls.js 1.5.17** (assets/vendor/hls.min.js, Apache License 2.0, assets/vendor/hls.js-LICENSE.txt),
  which plays self-hosted HLS streams in browsers without native HLS. It is the library's own
  release build, unchanged. Source: https://github.com/video-dev/hls.js/tree/v1.5.17
  (built with npm, as its README explains); the same file is published at
  https://cdn.jsdelivr.net/npm/hls.js@1.5.17/dist/hls.min.js

The bundled Inter font (assets/fonts/inter, SIL Open Font License 1.1) comes from
https://github.com/rsms/inter

== Privacy ==

The video wall stores what visitors choose to send: a suggestion's text, the optional email
address left with it, a hash of the sender's IP address and the browser name (for spam
checks). Members' follows and saved videos are stored in their user meta and are included in
WordPress's personal data export and erase tools.

== Screenshots ==

1. Scrim Studio: the page preview, the timeline and the pane list.
2. A stage on a phone, with panes in the band below the video.
3. The video wall with a full-screen hero.

== Changelog ==

= 1.33.5 =
* WordPress.org review fixes, round 3: the footer credit is now kept under a new setting that
  only the Settings → Footer credit checkbox turns on, so no credit setting saved by an earlier
  version (or carried over by an upgrade) can show it; everything Scrim prints from markup it
  builds is escaped with wp_kses where it's printed, and its JSON with the default escaping;
  the admin page's script is written out in full, its inline onclick handlers moved into it;
  the site menu the theme hands the wall is printed as markup only, with its layout and script
  now in the plugin; a Source code section in this readme.

= 1.33.4 =
* WordPress.org review fixes, round 2: the wall and history pages no longer open early
  connections to YouTube's image servers; upgrading from Channel Network always leaves the
  footer credit off; file names written by WP-CLI exports and the test mail log end in a random
  key kept per site; an uploaded library file is cleaned before it's kept for its preview.

= 1.33.3 =
* WordPress.org review fixes: the Settings page's CSS and JS are enqueued files instead of
  inline tags; form input is sanitized as it arrives; the contact email link is escaped.
* The footer credit shows only when you tick it in Settings. Upgrading from Channel Network no
  longer turns it on, and the tour's first-run notice stays on Scrim's own screens.
* WP-CLI exports are written only to wp-content/uploads/scrim/ (as <name>.json).

= 1.33.2 =
* The hero's info card has a Share button beside Watch, so the highlighted video at the top
  has a share link that stays put. For YouTube and Vimeo videos the card sits below the player,
  never on top of it.

= 1.33.1 =
* Fixed: a PHP 8.4 deprecation notice (an implicitly nullable parameter in the abilities
  registration).

= 1.33.0 =
* New: shareable video links. Every card on the video wall, and the video player, has a Share
  button (the share sheet on phones, a copied link on computers). The link opens the wall
  scrolled to that video, with a glowing ring that fades. If the video has since left the
  page, it plays in the player instead. Links to videos the site never showed do nothing.
* Shared links get their own link preview: the video's title and picture (through Yoast SEO
  when it is active).
* Scrim → Highlighted: a Copy link on each row.

= 1.32.2 =
* Fixed: the forms on the Scrim admin screens (Highlighted, suggestions, the lineup, Refresh now,
  categories, channels and the library import/export) stopped at an empty error page. 1.32.0 renamed
  what the forms send but not the handlers that receive it.

= 1.32.1 =
* The admin menu is now called Scrim (it was Channel Network).

= 1.32.0 =
* Ready for the WordPress.org plugin directory: the video wall's classes, options, hooks,
  REST routes (`scrim-wall/v1`) and abilities (`scrim-wall/*`) now use Scrim names. Existing
  sites keep their data: it is copied to the new names once, and the old rows stay in place.
* The footer credit is now off by default on new sites.
* New setting: the suggestion box's contact link (empty by default).
* The Inter font and hls.js are now bundled with the plugin instead of loaded from Google
  Fonts and jsDelivr.
* WP-CLI: `wp channel-network` is now `wp scrim wall`.
* Requires WordPress 6.9 (Abilities API).

= 1.31.2 =
* Settings: a searchable picker for the video wall page, and logo thumbnails.

== Upgrade Notice ==

= 1.33.5 =
More fixes from the WordPress.org review. The footer credit starts off: tick Settings → Footer credit again if you want it.

= 1.33.4 =
More fixes from the WordPress.org review. No new features.

= 1.33.3 =
Security and guideline fixes from the WordPress.org review. No new features.

= 1.33.2 =
Adds a Share button to the hero's info card.

= 1.33.1 =
Removes a PHP 8.4 deprecation notice. No other changes.

= 1.33.0 =
Adds shareable video links: Share buttons on the wall's cards and player, and a Copy link on each highlight.

= 1.32.2 =
Fixes the admin forms (Highlighted, suggestions, lineup, categories, library) that stopped at an empty error page in 1.32.0 and 1.32.1.

= 1.32.0 =
Renames the video wall's stored data to Scrim names. The upgrade copies it automatically and keeps the old rows.
