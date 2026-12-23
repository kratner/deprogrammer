#!/usr/bin/env node
/* FILE: scrim-mcp.mjs
 * PATH: network/mcp/scrim-mcp.mjs
 *
 * MCP server (stdio, no dependencies) for Scrim and the Channel Network plugin.
 * Every tool is a WordPress ability (wp scrim ability list), run through WP-CLI
 * on the site you pick, so MCP, the CLI and REST all share one implementation and
 * one permission check (manage_options).
 *
 * Sites come from the environment; nothing about any server lives in this file:
 *   SCRIM_TARGETS='{"local": {"cmd": ["docker","compose","--profile","cli","run","--rm","-T","cli"],
 *                             "cwd": "/path/to/network/dev",
 *                             "url": "http://localhost:8088/deprogrammer/", "user": "admin"},
 *                   "live":  {"cmd": ["ssh","<host alias>","wp","--path=<wp root>"], "remote": true,
 *                             "url": "https://example.org/", "user": "<admin login>"}}'
 * The first site is the default. "remote": true quotes arguments for a remote shell.
 *
 * Tools: one per ability (scrim/list-panes -> scrim_list_panes), each with a "site"
 * argument, plus scrim_sync (copy overlays between sites; preview unless apply=true).
 */
import { spawn } from 'node:child_process';
import { createInterface } from 'node:readline';

const TARGETS = (() => {
  try { return JSON.parse(process.env.SCRIM_TARGETS || '{}'); } catch { return {}; }
})();
if (!Object.keys(TARGETS).length && process.env.SCRIM_WP_URL) {
  TARGETS.default = { cmd: (process.env.SCRIM_WP_CMD || 'wp').split(' '), url: process.env.SCRIM_WP_URL, user: process.env.SCRIM_WP_USER || 'admin' };
}
const SITES = Object.keys(TARGETS);
const TIMEOUT = 180000;

const q = (s) => `'${String(s).replace(/'/g, `'\\''`)}'`;

function wp(site, args, stdin = '') {
  const t = TARGETS[site];
  if (!t) return Promise.reject(new Error(`Unknown site "${site}". Configured: ${SITES.join(', ') || 'none (set SCRIM_TARGETS)'}`));
  const full = [...args, `--url=${t.url}`, `--user=${t.user || 'admin'}`];
  const argv = [...t.cmd.slice(1), ...(t.remote ? full.map(q) : full)];
  return new Promise((resolve, reject) => {
    const p = spawn(t.cmd[0], argv, { cwd: t.cwd || process.cwd(), stdio: ['pipe', 'pipe', 'pipe'] });
    let out = '', err = '';
    const timer = setTimeout(() => { p.kill('SIGKILL'); reject(new Error(`Timed out after ${TIMEOUT / 1000}s on ${site}`)); }, TIMEOUT);
    p.stdout.on('data', (d) => (out += d));
    p.stderr.on('data', (d) => (err += d));
    p.on('error', (e) => { clearTimeout(timer); reject(e); });
    p.on('close', (code) => {
      clearTimeout(timer);
      if (code === 0) return resolve(out);
      const msg = (out + '\n' + err).split('\n').filter((l) => /^Error:/.test(l)).map((l) => l.replace(/^Error:\s*/, '')).join(' ');
      reject(new Error(msg || err.trim() || `exit ${code}`));
    });
    p.stdin.end(stdin);
  });
}

// Scrim 1.32.0 renamed the wall's abilities channel-network/* → scrim-wall/*. Tool names stay
// channel_network_*, and a site still on 1.31.x is asked for the old name.
const altName = (name) => name.startsWith('scrim-wall/') ? 'channel-network/' + name.slice(11) : name.startsWith('channel-network/') ? 'scrim-wall/' + name.slice(16) : null;

async function runAbility(site, name, input) {
  const run = (n) => wp(site, ['scrim', 'ability', 'run', n, ...(input ? ['--input=-'] : [])], input ? JSON.stringify(input) : '');
  let out;
  try {
    out = await run(name);
  } catch (e) {
    const alt = altName(name);
    if (!alt || !/not found|doesn.t exist|no ability|unknown/i.test(String(e.message))) throw e;
    out = await run(alt);
  }
  return JSON.parse(out);
}

const toolName = (ability) => ability.replace(/^scrim-wall\//, 'channel-network/').replace(/[/-]/g, '_');
let abilities = null; // name -> ability row

async function loadAbilities() {
  if (abilities) return abilities;
  let lastErr;
  for (const site of SITES) {
    try {
      const rows = JSON.parse(await wp(site, ['scrim', 'ability', 'list', '--format=json']));
      abilities = Object.fromEntries(rows.map((r) => [toolName(r.name), r]));
      return abilities;
    } catch (e) { lastErr = e; }
  }
  throw lastErr || new Error('No sites configured: set SCRIM_TARGETS.');
}

const siteProp = () => ({ type: 'string', enum: SITES, default: SITES[0], description: `Which site to act on (default ${SITES[0]}).` });

async function listTools() {
  const ab = await loadAbilities();
  const tools = Object.entries(ab).map(([tn, a]) => {
    const s = a.input_schema && a.input_schema.type === 'object' ? a.input_schema : null;
    return {
      name: tn,
      description: `${a.label}. ${a.description} [WordPress ability ${a.name}]`,
      inputSchema: {
        type: 'object',
        properties: { site: siteProp(), ...(s ? s.properties || {} : {}) },
        required: s ? s.required || [] : [],
      },
      annotations: { title: a.label, readOnlyHint: a.readonly, destructiveHint: a.destructive, idempotentHint: a.idempotent, openWorldHint: false },
    };
  });
  if (SITES.length > 1) {
    tools.push({
      name: 'scrim_sync',
      description: 'Copy Scrim overlays (panes and stages) from one site to another: exports a bundle from "from" and imports it into "to", matched by permanent uid. Creates and updates, never deletes. Previews only unless apply is true.',
      inputSchema: {
        type: 'object',
        properties: {
          from: { type: 'string', enum: SITES, description: 'Site to copy from.' },
          to: { type: 'string', enum: SITES, description: 'Site to copy into.' },
          video: { type: 'string', pattern: '^[A-Za-z0-9_-]{6,20}$', description: 'Only this YouTube video\'s stage and the panes it uses.' },
          apply: { type: 'boolean', default: false, description: 'false (default) previews; true writes.' },
        },
        required: ['from', 'to'],
      },
      annotations: { title: 'Sync overlays between sites', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false },
    });
  }
  return tools;
}

async function callTool(name, args = {}) {
  if (name === 'scrim_sync') {
    if (args.from === args.to) throw new Error('"from" and "to" must be different sites.');
    const bundle = await runAbility(args.from, 'scrim/export', args.video ? { video: args.video } : {});
    const res = await runAbility(args.to, 'scrim/import', { bundle, dry_run: !args.apply });
    return { mode: args.apply ? 'applied' : 'preview (pass apply=true to write)', from: args.from, to: args.to, panes: bundle.panes?.length ?? 0, stages: bundle.stages?.length ?? 0, result: res };
  }
  const ab = (await loadAbilities())[name];
  if (!ab) throw new Error(`Unknown tool ${name}`);
  const { site = SITES[0], ...input } = args;
  return runAbility(site, ab.name, ab.input_schema ? input : null);
}

/* ---- JSON-RPC over stdio (newline-delimited) ---- */
const send = (msg) => process.stdout.write(JSON.stringify({ jsonrpc: '2.0', ...msg }) + '\n');

createInterface({ input: process.stdin }).on('line', async (line) => {
  if (!line.trim()) return;
  let m;
  try { m = JSON.parse(line); } catch { return send({ id: null, error: { code: -32700, message: 'Parse error' } }); }
  const { id, method, params } = m;
  if (id === undefined) return; // notification
  try {
    if (method === 'initialize') {
      return send({ id, result: { protocolVersion: params?.protocolVersion || '2025-06-18', capabilities: { tools: {} }, serverInfo: { name: 'scrim', version: '1.11.0' }, instructions: `Scrim overlays and the Channel Network on WordPress. Sites: ${SITES.join(', ')}. Every tool takes "site". Saves are validated server-side and return the cleaned document. Use scrim_pane_types for the pane schema; preview imports and syncs before applying.` } });
    }
    if (method === 'ping') return send({ id, result: {} });
    if (method === 'tools/list') return send({ id, result: { tools: await listTools() } });
    if (method === 'tools/call') {
      try {
        const out = await callTool(params.name, params.arguments || {});
        return send({ id, result: { content: [{ type: 'text', text: JSON.stringify(out, null, 2) }] } });
      } catch (e) {
        return send({ id, result: { content: [{ type: 'text', text: e.message }], isError: true } });
      }
    }
    send({ id, error: { code: -32601, message: `Method not found: ${method}` } });
  } catch (e) {
    send({ id, error: { code: -32603, message: e.message } });
  }
});
