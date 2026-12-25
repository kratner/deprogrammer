/* FILE: cli.ts
 * PATH: network/agent/cli.ts
 * The `scrim` command line (four-ounces-agent kit), from the same tool list as the MCP server (tools.ts).
 * Object inputs (--doc, --bundle, --library…) take JSON, a file as @path, or - for stdin. */
import { readFileSync } from 'node:fs';
import { runCli } from './kit/cli.ts';
import { buildTools, loadAbilities, objectFields } from './tools.ts';
import { SITES, TARGETS_FROM } from './sites.ts';

const argv = process.argv.slice(2);
let built;
try {
  built = await buildTools(argv[0] === 'refresh');
} catch (e) {
  console.error(`scrim: ${(e as Error).message}`);
  process.exit(1);
}

// --doc @pane.json / --doc=- : read an object input from a file or stdin.
const objects = new Set(built.abilities.flatMap(objectFields));
const load = (v: string) => (v === '-' ? readFileSync(0, 'utf8') : v.startsWith('@') ? readFileSync(v.slice(1), 'utf8') : v);
for (let i = 0; i < argv.length; i++) {
  const m = /^--([^=]+)(?:=(.*))?$/s.exec(argv[i]);
  if (!m || !objects.has(m[1].replace(/-/g, '_'))) continue;
  try {
    if (m[2] !== undefined) argv[i] = `--${m[1]}=${load(m[2])}`;
    else if (argv[i + 1] !== undefined) argv[i + 1] = load(argv[i + 1]);
  } catch (e) { console.error(`scrim: ${(e as Error).message}`); process.exit(1); }
}
process.argv = [...process.argv.slice(0, 2), ...argv];

await runCli({
  bin: 'scrim',
  tools: built.tools,
  intro: `scrim — Scrim overlays and the Channel Network (video wall) on WordPress, from the terminal.
Every command runs a WordPress ability through WP-CLI on a site: --site ${SITES.join('|') || '<site>'} (default ${SITES[0] ?? 'none'}; sites from ${TARGETS_FROM}).`,
  footer: `Object inputs (--doc, --bundle, --library…) take JSON, @file.json, or - for stdin.
Examples: scrim panes · scrim pane 12 --site live · scrim save-pane --doc @pane.json · scrim wall status · scrim sync local live --video dQw4w9WgXcQ`,
  commands: {
    refresh: {
      usage: 'scrim refresh',
      description: 'Reads the ability list from the sites again (it is cached for a day in ~/.cache/scrim-agent).',
      run: async () => { const c = await loadAbilities(); console.log(`${c.abilities.length} abilities from ${c.site} (${c.fetched})`); },
    },
  },
});
