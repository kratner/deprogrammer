# Scrim MCP server

`scrim-mcp.mjs` gives an MCP client (Claude Code, Claude Desktop, any stdio MCP host) the
Scrim overlay platform and the Channel Network plugin. It has no dependencies: Node 18+.

Every tool is a **WordPress ability** registered by the plugin (WordPress 6.9+ Abilities API),
so the same operations, schemas and permission check (`manage_options`) are shared by:

| Surface | How |
|---|---|
| WP-CLI | `wp scrim ability list` · `wp scrim ability run <name> --input='<json>'` (or `--input=-` for stdin) · `wp scrim pane|stage list|get|save|delete` · `wp scrim export|import` |
| REST | `/wp-json/wp-abilities/v1/abilities` (application password of an administrator) |
| MCP | this server: one tool per ability (`scrim/list-panes` → `scrim_list_panes`), each with a `site` argument, plus `scrim_sync` |

Run anything that changes data as an administrator (`--user=<login>` on the CLI).

## Abilities

- **scrim/**: `pane-types`, `list-panes`, `get-pane`, `save-pane`, `delete-pane`, `list-stages`,
  `get-stage` (by id or YouTube id), `save-stage`, `delete-stage`, `export`, `import`, `validate`.
- **channel-network/**: `status`, `refresh-feeds`, `list-highlights`, `add-highlight`,
  `remove-highlight`, `move-highlight`, `list-suggestions`, `set-suggestion-status`,
  `list-lineup`, `add-channel`, `remove-channel`, `get-settings`, `update-settings`.

Saves are validated on the server (unknown fields dropped, values clamped) and return the
cleaned document. Deletes move to the trash. `scrim_sync` and `scrim/import` match documents
by permanent uid, create and update, never delete, and preview unless told to apply.

## Configure sites

Sites come from the `SCRIM_TARGETS` environment variable (JSON). Each runs WP-CLI its own way:

```json
{
  "local": { "cmd": ["docker","compose","--profile","cli","run","--rm","-T","cli"],
             "cwd": "/path/to/network/dev", "url": "http://localhost:8088/deprogrammer/", "user": "admin" },
  "live":  { "cmd": ["ssh","<host>","cd <wordpress root> &&","wp"], "remote": true,
             "url": "https://example.org/", "user": "<admin login>" }
}
```

`remote: true` quotes arguments for the remote shell. The first site is the default.
Keep the real file somewhere private and launch through a small wrapper:

```sh
claude mcp add --scope user scrim -- /path/to/your/wrapper.sh
```
