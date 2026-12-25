#!/usr/bin/env node
/* A stand-in for WP-CLI in the tests: `node fake-wp.mjs <site> scrim ability list|run …`. Logs each run to FAKE_WP_LOG.
   Site "old" knows the wall's abilities by their pre-1.32 names (channel-network/*). */
import { appendFileSync, readFileSync } from 'node:fs';
const [site, , , verb, name] = process.argv.slice(2);
const wall = site === 'old' ? 'channel-network' : 'scrim-wall';
const obj = (props, required = []) => ({ type: 'object', properties: props, required });
const ABILITIES = [
  { name: 'scrim/list-panes', label: 'List panes', description: 'Every saved pane.', readonly: true, input_schema: null },
  { name: 'scrim/get-pane', label: 'Get a pane', description: 'One pane.', readonly: true, input_schema: obj({ id: { type: 'integer', minimum: 1 } }, ['id']) },
  { name: 'scrim/save-pane', label: 'Save a pane', description: 'Creates or updates a pane.', readonly: false,
    input_schema: obj({ id: { type: 'integer' }, status: { type: 'string', enum: ['publish', 'draft'] }, doc: { type: 'object' } }, ['doc']) },
  { name: 'scrim/delete-pane', label: 'Delete a pane', description: 'Moves it to the trash.', readonly: false, destructive: true, input_schema: obj({ id: { type: 'integer' } }, ['id']) },
  { name: 'scrim/export', label: 'Export a bundle', description: 'Panes and stages.', readonly: true, input_schema: obj({ video: { type: 'string' } }) },
  { name: 'scrim/import', label: 'Import a bundle', description: 'By uid.', readonly: false, input_schema: obj({ bundle: { type: 'object' }, dry_run: { type: 'boolean', default: true } }, ['bundle']) },
  { name: `${wall}/status`, label: 'Network status', description: 'Lineup size.', readonly: true, input_schema: null },
  { name: `${wall}/move-highlight`, label: 'Move a highlight', description: 'Up or down.', readonly: false,
    input_schema: obj({ video: { type: 'string' }, direction: { type: 'string', enum: ['up', 'down'] } }, ['video', 'direction']) },
  { name: `${wall}/update-settings`, label: 'Update settings', description: 'Wall settings.', readonly: false,
    input_schema: obj({ hero: { type: 'integer', enum: [0, 1] }, per_channel: { type: 'integer' } }) },
];
if (verb === 'list') { console.log(JSON.stringify(ABILITIES)); process.exit(0); }
const input = process.argv.includes('--input=-') ? JSON.parse(readFileSync(0, 'utf8') || '{}') : null;
if (!ABILITIES.some((a) => a.name === name)) { console.error(`Error: Ability "${name}" not found.`); process.exit(1); }
if (process.env.FAKE_WP_LOG) appendFileSync(process.env.FAKE_WP_LOG, JSON.stringify({ site, name, input }) + '\n');
const out = {
  'scrim/list-panes': [{ id: 7, title: 'Lower third', status: 'publish' }, { id: 8, title: 'Neon', status: 'draft' }],
  'scrim/get-pane': { id: input?.id, title: 'Lower third', doc: { type: 'text' } },
  'scrim/save-pane': { id: input?.id ?? 9, doc: input?.doc },
  'scrim/delete-pane': { deleted: input?.id },
  'scrim/export': { panes: [{ uid: 'a' }, { uid: 'b' }], stages: [{ uid: 'c' }] },
  'scrim/import': { dry_run: input?.dry_run, created: 3 },
}[name] ?? { ok: true, site, name, input };
console.log(JSON.stringify(out));
