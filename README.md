# Deprogrammer

The code behind [deprogrammer.org](https://deprogrammer.org), the Deprogrammer Project's site, and
**Scrim**, the free WordPress theme and plugin it runs on.

## Scrim

Scrim is a WordPress theme and plugin for video sites. Both are free, under the GPL, and in beta.

- **The plugin** ([`network/wp-plugin/scrim/`](network/wp-plugin/scrim/)) puts overlay panes over a
  video: panels, captions, lower thirds and info cards, each timed to the second, with their own
  position on phones. It builds a video wall from the channels you choose (a full-screen hero,
  Highlighted picks, The Latest, a Showcase and a monthly archive), takes suggestions from visitors,
  and plays videos from YouTube, Vimeo or your own files. You design the panes and arrange the wall in
  **Scrim Studio**, a visual editor in wp-admin. Every action also works from WP-CLI (`wp scrim`), the
  REST API and MCP clients. Requires WordPress 6.9 and PHP 8.1.
- **The theme** ([`network/wp-theme/scrim/`](network/wp-theme/scrim/)) is a block theme built on
  Twenty Twenty-Five: a full-width video hero, your logo, colors and fonts from the Site Editor, light
  and dark modes, and a fixed-backdrop Cover style. It works without the plugin. Requires WordPress 6.7
  and PHP 7.4.

The plugin works with any theme, and the theme without the plugin; install both for everything you see
on [deprogrammer.org/network](https://deprogrammer.org/network/).

**Download and install:** [fourounces.live/scrim](https://fourounces.live/scrim/) has the current zips
and the install steps. Every version is also on this repo's
[Releases](https://github.com/kratner/deprogrammer/releases) page. Both are in review for the
WordPress.org plugin and theme directories.

## What else is here

| Path | What it is |
|---|---|
| [`network/`](network/) | The Deprogramming network page (deprogrammer.org/network): the `channel-network` plugin, the scripts that keep the channel lineup, and a local test site in Docker. See [`network/README.md`](network/README.md). |
| [`aid-tracker/`](aid-tracker/) | The Aid Cuts Tracker, a data page on deprogrammer.org. |
| [`ai-progress/`](ai-progress/) | AI Progress to 2031, a data page on deprogrammer.org. |
| [`brand/`](brand/) | The Deprogrammer Project brand kit: brand book, design tokens, logos and component previews. See [`brand/README.md`](brand/README.md). |
| [`video/`](video/) | Promo videos for the YouTube channel [@deprogrammerproject](https://www.youtube.com/@deprogrammerproject). |
| `src/`, `public/` | The original 2023 React prototype (below). |

## Support

Questions or problems: [GitHub issues](https://github.com/kratner/deprogrammer/issues). Scrim is free;
if it helps you, [a coffee on Ko-fi](https://ko-fi.com/fourounces) keeps it that way.

Scrim and deprogrammer.org are [Four Ounces](https://fourounces.live) projects.

## The 2023 prototype

The repository started as a React + TypeScript prototype of the site
([2023.10.05.1735](https://kratner.github.io/deprogrammer)). To run it: clone the repository, then
`npm install` and `npm start`. Notes:
[Scss Variables in React Typescript Components](https://medium.com/@christian.tonye_16869/scss-variables-in-react-typescript-components-de19d7f96245).
