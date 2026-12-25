/* Scrim CLI + MCP tests, against a fake WP-CLI (fake-wp.mjs): no WordPress needed. */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { startMcp } from '../kit/testing.ts';

// fileURLToPath, not .pathname: on Windows .pathname is "/C:/...", which node can't open.
const AGENT = fileURLToPath(new URL('..', import.meta.url));
const FAKE = fileURLToPath(new URL('fake-wp.mjs', import.meta.url));
const home = mkdtempSync(join(tmpdir(), 'scrim-agent-'));
const LOG = join(home, 'wp.log');
const site = (name: string) => ({ cmd: [process.execPath, FAKE, name], url: `https://${name}.test/`, user: 'admin' });
const TARGETS = JSON.stringify({ one: site('one'), two: site('two'), old: site('old') });
const ENV = { SCRIM_AGENT_HOME: home, SCRIM_TARGETS: TARGETS, FAKE_WP_LOG: LOG };

function scrim(args: string[], env: Record<string, string> = {}, input?: string) {
  const r = spawnSync(process.execPath, ['--no-warnings', join(AGENT, 'cli.ts'), ...args],
    { env: { ...process.env, ...ENV, ...env }, input, encoding: 'utf8' });
  return { code: r.status, out: r.stdout.trim(), err: r.stderr.trim() };
}
const lastRun = () => { const l = readFileSync(LOG, 'utf8').trim().split('\n'); return JSON.parse(l[l.length - 1]); };

test('no sites: a clear error', () => {
  const r = scrim(['panes'], { SCRIM_TARGETS: '', SCRIM_TARGETS_FILE: join(home, 'none.json'), SCRIM_AGENT_HOME: join(home, 'empty') });
  assert.equal(r.code, 1);
  assert.match(r.err, /No sites configured/);
});

test('help, aliases, positional ids and --site', () => {
  const help = scrim(['help']).out;
  assert.match(help, /scrim get-pane <id>/);
  assert.match(help, /scrim wall move-highlight <video> <direction>/);
  assert.match(help, /scrim sync <from> <to>/);
  assert.ok(existsSync(join(home, 'abilities.json')), 'ability list cached');
  assert.equal(scrim(['panes']).out, '7  ·  Lower third  ·  publish\n8  ·  Neon  ·  draft');
  const one = scrim(['pane', '7', '--site', 'two', '--json']);
  assert.equal(JSON.parse(one.out).id, 7);
  assert.deepEqual(lastRun(), { site: 'two', name: 'scrim/get-pane', input: { id: 7 } });
  assert.match(scrim(['pane', 'x']).err, /--id: .*number/);
  assert.match(scrim(['pane', '7', '--site', 'nowhere']).err, /--site: .*one/);
  assert.equal(scrim(['sites']).out.split('\n')[0], 'one (default)  https://one.test/');
});

test('number enums, string enums, object inputs from a file and stdin', () => {
  scrim(['wall', 'update-settings', '--hero', '1', '--per-channel', '4']);
  assert.deepEqual(lastRun().input, { hero: 1, per_channel: 4 });
  assert.match(scrim(['wall', 'update-settings', '--hero', '2']).err, /one of 0, 1/);
  assert.match(scrim(['wall', 'move-highlight', 'abc123', 'sideways']).err, /--direction/);
  scrim(['wall', 'move-highlight', 'abc123', 'up']);
  assert.deepEqual(lastRun().input, { video: 'abc123', direction: 'up' });
  const f = join(home, 'pane.json'); writeFileSync(f, '{"type":"text","text":"hi"}');
  scrim(['save-pane', '--doc', `@${f}`, '--status', 'draft']);
  assert.deepEqual(lastRun().input, { doc: { type: 'text', text: 'hi' }, status: 'draft' });
  scrim(['save-pane', '--doc=-', '--id', '3'], {}, '{"type":"neon"}');
  assert.deepEqual(lastRun().input, { doc: { type: 'neon' }, id: 3 });
  assert.match(scrim(['save-pane']).err, /--doc: required/);
});

test('sync previews unless --apply; the old wall names still work', () => {
  const p = JSON.parse(scrim(['sync', 'one', 'two', '--json']).out);
  assert.equal(p.panes, 2); assert.equal(p.stages, 1);
  assert.deepEqual(lastRun(), { site: 'two', name: 'scrim/import', input: { bundle: { panes: [{ uid: 'a' }, { uid: 'b' }], stages: [{ uid: 'c' }] }, dry_run: true } });
  scrim(['sync', 'one', 'two', '--apply']);
  assert.equal(lastRun().input.dry_run, false);
  assert.match(scrim(['sync', 'one', 'one']).err, /must be different/);
  const s = JSON.parse(scrim(['wall', 'status', '--site', 'old']).out);
  assert.equal(s.name, 'channel-network/status');
});

test('a fresh cache is used when no site answers', () => {
  const broken = JSON.stringify({ one: { cmd: [process.execPath, '-e', 'process.exit(3)'], url: 'https://one.test/' } });
  const r = scrim(['help'], { SCRIM_TARGETS: broken });
  assert.equal(r.code, 0);
  assert.match(r.out, /scrim list-panes/);
  assert.match(scrim(['refresh'], { SCRIM_TARGETS: broken }).out, /9 abilities from one/);   // stale-or-fresh cache, no crash
});

test('MCP: same tools, pre-kit names, read-only marks, calls', async () => {
  const mcp = await startMcp(join(AGENT, 'mcp.ts'), ENV);
  try {
    const tools = await mcp.tools();
    const names = tools.map((t) => t.name).sort();
    assert.deepEqual(names, ['channel_network_move_highlight', 'channel_network_status', 'channel_network_update_settings',
      'scrim_delete_pane', 'scrim_export', 'scrim_get_pane', 'scrim_import', 'scrim_list_panes', 'scrim_save_pane', 'scrim_sync']);
    assert.equal(tools.find((t) => t.name === 'scrim_list_panes')!.readOnly, true);
    assert.equal(tools.find((t) => t.name === 'scrim_delete_pane')!.readOnly, false);
    const r = await mcp.call('scrim_get_pane', { id: 7, site: 'two' });
    assert.equal(r.isError, false); assert.equal(r.json.id, 7);
    const bad = await mcp.call('channel_network_update_settings', { hero: 5 });
    assert.equal(bad.isError, true);
    const list = (await mcp.client.listTools()).tools.find((t) => t.name === 'scrim_get_pane')!;
    assert.deepEqual((list.inputSchema as any).properties.site.enum, ['one', 'two', 'old']);
  } finally { await mcp.close(); }
});
