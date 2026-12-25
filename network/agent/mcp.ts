/* FILE: mcp.ts
 * PATH: network/agent/mcp.ts
 * Scrim's MCP server over stdio (four-ounces-agent kit), from the same tool list as the `scrim` CLI (tools.ts).
 * Register: claude mcp add scrim -s user -- node /path/to/network/agent/mcp.ts   (sites: ~/.config/scrim/targets.json) */
import { serveMcp } from './kit/mcp.ts';
import { buildTools } from './tools.ts';
import { SITES } from './sites.ts';

const { tools } = await buildTools();
await serveMcp({
  name: 'scrim', version: '2.0.0', tools,
  instructions: `Scrim overlays and the Channel Network on WordPress. Sites: ${SITES.join(', ')}. Every tool takes "site". Saves are validated server-side and return the cleaned document. Use scrim_pane_types for the pane schema; preview imports and syncs before applying.`,
});
