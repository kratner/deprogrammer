# Scrim CLI and MCP server

`scrim` (a command line) and an MCP server (for Claude Code, Claude Desktop or any stdio MCP host) for the Scrim
overlay platform and its video wall (the Channel Network). Both come from one tool list, built with the
four-ounces-agent kit (vendored in `kit/`), so they can't drift apart.

Every tool is a **WordPress ability** registered by the plugin (WordPress 6.9+ Abilities API), run through WP-CLI on
the site you pick. The same operations, schemas and permission check (`manage_options`) are shared by:

| Surface | How |
|---|---|
| CLI | `scrim list-panes` · `scrim pane 12 --site live` · `scrim wall status` (this folder) |
| MCP | one tool per ability (`scrim/list-panes` → `scrim_list_panes`), each with a `site` argument, plus `scrim_sync` |
| WP-CLI | `wp scrim ability list` · `wp scrim ability run <name> --input='<json>'` (or `--input=-` for stdin) |
| REST | `/wp-json/wp-abilities/v1/abilities` (application password of an administrator) |

Anything that changes data runs as the site's administrator (`user` in the site list).

## Install

Node 22.18 or later (it runs the `.ts` files directly; no build step).

```sh
cd network/agent && npm install && npm test         # 6 tests against a fake WP-CLI: no WordPress needed
ln -s "$PWD/../bin/scrim" ~/.local/bin/scrim         # Windows: put network\bin on PATH (scrim.cmd)
claude mcp add scrim -s user -- node "$PWD/mcp.ts"
```

## Sites

Put them in `~/.config/scrim/targets.json` (or point `SCRIM_TARGETS_FILE` at a file, or pass the JSON in
`SCRIM_TARGETS`). Each site runs WP-CLI its own way:

```json
{
  "local": { "cmd": ["docker","compose","--profile","cli","run","--rm","-T","cli"],
             "cwd": "/path/to/network/dev", "url": "http://localhost:8088/deprogrammer/", "user": "admin" },
  "live":  { "cmd": ["ssh","<host>","cd <wordpress root> &&","wp"], "remote": true,
             "url": "https://example.org/", "user": "<admin login>" }
}
```

`remote: true` quotes arguments for the remote shell. The first site is the default. `scrim sites` lists them.
A single site can also come from `SCRIM_WP_URL` (+ `SCRIM_WP_CMD`, `SCRIM_WP_USER`).

## Commands

The list comes from the plugin: `scrim help` shows every command with its options, read and write apart. The ability
list is read from the first site that answers and cached for a day in `~/.cache/scrim-agent/abilities.json`;
`scrim refresh` reads it again (after a plugin update adds an ability).

- **Overlays** (`scrim/*`): `pane-types`, `list-panes` (`panes`), `get-pane <id>` (`pane`), `save-pane`, `delete-pane`,
  `list-stages`, `get-stage` (by `--id` or `--video`), `save-stage`, `delete-stage`, `list-videos`, `get-video`,
  `save-video`, `delete-video`, `export`, `import`, `validate`, `tour-status`, `tour-reset`, `install-starter`.
- **Video wall** (`scrim-wall/*`, `scrim wall …`): `status`, `refresh-feeds`, `list-highlights` (`wall highlights`),
  `add-highlight`, `remove-highlight`, `move-highlight <video> up|down`, `list-lineup`, `add-channel`,
  `remove-channel`, `list-categories`, `get-settings`, `update-settings`, the showcase and library tools, and
  suggestions.
- **`sync <from> <to> [--video <id>] [--apply]`**: copies overlays (panes and stages) between sites, matched by
  permanent uid. Creates and updates, never deletes. Previews unless `--apply`.

Required ids and names are bare words (`scrim pane 12`). Object inputs (`--doc`, `--bundle`, `--library`) take JSON,
`@file.json`, or `-` for stdin: `scrim save-pane --doc @pane.json --status draft`. `--json` on any command prints the
raw result.

Saves are validated on the server (unknown fields dropped, values clamped) and return the cleaned document. Deletes
move to the trash. Sites on Scrim 1.31 or earlier name the wall's abilities `channel-network/*`; the tools ask for
that name when the new one isn't found.
