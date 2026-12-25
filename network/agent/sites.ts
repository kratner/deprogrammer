/* FILE: sites.ts
 * PATH: network/agent/sites.ts
 *
 * The sites Scrim's CLI and MCP server act on, and how a WordPress ability is run on one: through WP-CLI
 * (`wp scrim ability run <name> --input=-`), so the CLI, MCP, REST and the admin share one implementation and one
 * permission check (manage_options).
 *
 * Sites come from, in order: SCRIM_TARGETS (JSON), the file named by SCRIM_TARGETS_FILE, ~/.config/scrim/targets.json,
 * or SCRIM_WP_URL (+ SCRIM_WP_CMD, SCRIM_WP_USER) for a single site. Nothing about any server lives in this file:
 *   {"local": {"cmd": ["docker","compose","--profile","cli","run","--rm","-T","cli"], "cwd": "/path/to/network/dev",
 *              "url": "http://localhost:8088/deprogrammer/", "user": "admin"},
 *    "live":  {"cmd": ["ssh","<host alias>","wp","--path=<wp root>"], "remote": true,
 *              "url": "https://example.org/", "user": "<admin login>"}}
 * The first site is the default. "remote": true quotes arguments for a remote shell.
 */
import { spawn } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';

export interface Target { cmd: string[]; cwd?: string; url: string; user?: string; remote?: boolean }

function readTargets(): { targets: Record<string, Target>; from: string } {
  const parse = (s: string, from: string) => {
    try { return { targets: JSON.parse(s) as Record<string, Target>, from }; }
    catch { throw new Error(`${from} is not valid JSON`); }
  };
  if (process.env.SCRIM_TARGETS) return parse(process.env.SCRIM_TARGETS, 'SCRIM_TARGETS');
  const file = process.env.SCRIM_TARGETS_FILE || join(homedir(), '.config', 'scrim', 'targets.json');
  if (existsSync(file)) return parse(readFileSync(file, 'utf8'), file);
  if (process.env.SCRIM_WP_URL) {
    return { from: 'SCRIM_WP_URL', targets: { default: {
      cmd: (process.env.SCRIM_WP_CMD || 'wp').split(' '), url: process.env.SCRIM_WP_URL, user: process.env.SCRIM_WP_USER || 'admin' } } };
  }
  return { targets: {}, from: 'none' };
}

export const { targets: TARGETS, from: TARGETS_FROM } = readTargets();
export const SITES = Object.keys(TARGETS);
const TIMEOUT = Number(process.env.SCRIM_TIMEOUT_MS) || 180000;

const q = (s: string) => `'${String(s).replace(/'/g, `'\\''`)}'`;

/** Runs WP-CLI on a site and returns its stdout; rejects with WP-CLI's "Error:" lines. */
export function wp(site: string, args: string[], stdin = ''): Promise<string> {
  const t = TARGETS[site];
  if (!t) {
    return Promise.reject(new Error(`Unknown site "${site}". Configured: ${SITES.join(', ') ||
      'none (put them in ~/.config/scrim/targets.json or SCRIM_TARGETS)'}`));
  }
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
      reject(new Error(msg || err.trim() || `exit ${code} on ${site}`));
    });
    p.stdin.end(stdin);
  });
}

/** Scrim 1.32.0 renamed the wall's abilities channel-network/* → scrim-wall/*; a site on the other side of the rename
    is asked for the other name. */
export const altName = (name: string) => name.startsWith('scrim-wall/') ? 'channel-network/' + name.slice(11)
  : name.startsWith('channel-network/') ? 'scrim-wall/' + name.slice(16) : null;

/** Runs one ability on a site. input null: the ability takes none. */
export async function runAbility(site: string, name: string, input: Record<string, unknown> | null): Promise<unknown> {
  const run = (n: string) => wp(site, ['scrim', 'ability', 'run', n, ...(input ? ['--input=-'] : [])], input ? JSON.stringify(input) : '');
  let out: string;
  try {
    out = await run(name);
  } catch (e) {
    const alt = altName(name);
    if (!alt || !/not found|doesn.t exist|no ability|unknown/i.test(String((e as Error).message))) throw e;
    out = await run(alt);
  }
  try { return JSON.parse(out); } catch { return out.trim(); }
}
