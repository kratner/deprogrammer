/* FILE: tools.ts
 * PATH: network/agent/tools.ts
 *
 * Scrim's tool list for the four-ounces-agent kit: one tool per WordPress ability the plugin registers
 * (`wp scrim ability list`), plus `sync` (copy overlays between sites) and `sites`. The kit builds the `scrim` CLI and
 * the MCP server from this one list, so they match each other and the plugin.
 *
 * The ability list (names, schemas, read-only flags) is fetched from the first site that answers and cached for a day
 * in ~/.cache/scrim-agent/abilities.json (SCRIM_AGENT_HOME moves it), so a command doesn't wait on WP-CLI twice.
 * `scrim refresh` fetches it again. MCP and CLI tool names are the same as before the kit:
 *   scrim/list-panes      → MCP scrim_list_panes,          CLI `scrim list-panes` (alias `scrim panes`)
 *   scrim-wall/status     → MCP channel_network_status,    CLI `scrim wall status`
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join } from 'node:path';
import { z } from 'zod';
import { tool, type Tool } from './kit/tool.ts';
import { runAbility, SITES, TARGETS, TARGETS_FROM, wp } from './sites.ts';

export interface Ability {
  name: string; label: string; description: string;
  input_schema?: { type?: string; properties?: Record<string, any>; required?: string[] } | null;
  readonly?: boolean; destructive?: boolean; idempotent?: boolean;
}
interface Cache { fetched: string; site: string; abilities: Ability[] }

export const HOME = process.env.SCRIM_AGENT_HOME || join(homedir(), '.cache', 'scrim-agent');
const CACHE = join(HOME, 'abilities.json');
const TTL = 24 * 3600 * 1000;

const readCache = (): Cache | null => { try { return JSON.parse(readFileSync(CACHE, 'utf8')); } catch { return null; } };

/** The plugin's abilities: from the cache when it is under a day old, else from the first site that answers (a stale
    cache is still used when no site answers). */
export async function loadAbilities(refresh = false): Promise<Cache> {
  const cached = readCache();
  if (cached && !refresh && Date.now() - Date.parse(cached.fetched) < TTL) return cached;
  if (!SITES.length) throw new Error('No sites configured: put them in ~/.config/scrim/targets.json or SCRIM_TARGETS (see network/agent/README.md).');
  const errors: string[] = [];
  for (const site of SITES) {
    try {
      const abilities = JSON.parse(await wp(site, ['scrim', 'ability', 'list', '--format=json'])) as Ability[];
      const fresh = { fetched: new Date().toISOString(), site, abilities };
      mkdirSync(dirname(CACHE), { recursive: true });
      writeFileSync(CACHE, JSON.stringify(fresh, null, 1));
      return fresh;
    } catch (e) { errors.push(`${site}: ${(e as Error).message}`); }
  }
  if (cached) return cached;
  throw new Error(`Couldn't read the ability list from any site.\n${errors.join('\n')}`);
}

/* ---- names ---- */

/** MCP name, unchanged from the pre-kit server: scrim/list-panes → scrim_list_panes, scrim-wall/x → channel_network_x. */
export const mcpToolName = (ability: string) => ability.replace(/^scrim-wall\//, 'channel-network/').replace(/[/-]/g, '_');
/** CLI name: scrim/list-panes → list-panes; scrim-wall/status (or channel-network/status) → wall.status ("wall status"). */
export const cliName = (ability: string) => {
  const [ns, slug] = ability.split('/');
  return ns === 'scrim' ? slug : `wall.${slug}`;
};
/** list-panes also answers to "panes", get-pane to "pane", wall.list-highlights to "wall highlights". */
const aliasesFor = (name: string) => {
  const m = /^(wall\.)?(list|get)-(.+)$/.exec(name);
  return m ? [`${m[1] ?? ''}${m[3]}`] : [];
};

/* ---- schemas ---- */

/** A JSON Schema property as a zod field. Number enums become a number with the values checked (the CLI hands numbers
    over as numbers); anything zod can't read is taken as is. */
function field(p: any, required: boolean): z.ZodType {
  let s: z.ZodType;
  if ((p?.type === 'integer' || p?.type === 'number') && Array.isArray(p.enum)) {
    const allowed: number[] = p.enum;
    const base = p.type === 'integer' ? z.number().int() : z.number();
    s = base.refine((v) => allowed.includes(v), { message: `must be one of ${allowed.join(', ')}` })
      .describe(`${p.description ? p.description + ' ' : ''}(${allowed.join(' or ')})`);
  } else {
    try { s = z.fromJSONSchema(p) as z.ZodType; } catch { s = z.any().describe(p?.description ?? ''); }
  }
  if (p?.default !== undefined) return s;   // fromJSONSchema keeps the default, which already makes it optional
  return required ? s : s.optional();
}

const kind = (p: any) => p?.type === 'integer' ? 'number' : p?.type;

/** The object fields of an ability's input (doc, bundle, library…): the CLI reads these from a file or stdin. */
export const objectFields = (a: Ability) =>
  Object.entries(a.input_schema?.properties ?? {}).filter(([, p]) => kind(p) === 'object').map(([k]) => k);

const siteField = () => SITES.length
  ? z.enum(SITES as [string, ...string[]]).default(SITES[0]).describe(`Which site to act on (default ${SITES[0]}).`)
  : z.string().describe('Which site to act on.');

/* ---- CLI output ---- */

const pick = (o: any, keys: string[]) => keys.map((k) => o?.[k]).find((v) => v !== undefined && v !== null && v !== '');

/** Rows of objects as one line each (id, title, status); anything else as JSON. */
export function asText(data: unknown): string {
  const rows = Array.isArray(data) ? data
    : data && typeof data === 'object' && Object.values(data).length === 1 && Array.isArray(Object.values(data)[0])
      ? Object.values(data)[0] as unknown[] : null;
  if (!rows || !rows.length || rows.some((r) => !r || typeof r !== 'object' || Array.isArray(r))) return JSON.stringify(data, null, 2);
  return rows.map((r: any) => {
    const id = pick(r, ['id', 'video', 'channel', 'uid', 'slug', 'name', 'type']);
    const title = pick(r, ['title', 'label', 'name', 'channel_title', 'note']);
    const extra = [pick(r, ['status']), pick(r, ['video', 'category', 'kind'])].filter((v) => v !== undefined && v !== id && v !== title);
    return [id, title === id ? undefined : title, ...extra].filter((v) => v !== undefined && typeof v !== 'object').join('  ·  ');
  }).join('\n');
}

/* ---- the tools ---- */

export function abilityTool(a: Ability): Tool {
  const schema = a.input_schema && a.input_schema.type === 'object' ? a.input_schema : null;
  const props = schema?.properties ?? {};
  const req = new Set(schema?.required ?? []);
  const input: Record<string, z.ZodType> = { site: siteField() };
  for (const [k, p] of Object.entries(props)) if (k !== 'site') input[k] = field(p, req.has(k));
  const name = cliName(a.name);
  return tool({
    name, title: a.label, readOnly: !!a.readonly,
    description: `${a.label}. ${a.description}${a.destructive ? ' (Destructive.)' : ''} [WordPress ability ${a.name}]`,
    input: input as z.ZodRawShape,
    mcp: mcpToolName(a.name),
    aliases: aliasesFor(name),
    positional: Object.entries(props).filter(([k, p]) => req.has(k) && ['string', 'number', 'array'].includes(kind(p))).map(([k]) => k),
    run: async ({ site, ...rest }: any) => runAbility(site ?? SITES[0], a.name, schema ? rest : null),
    text: asText,
  });
}

const syncTool = () => {
  const site = SITES.length ? z.enum(SITES as [string, ...string[]]) : z.string();
  return tool({
    name: 'sync', title: 'Sync overlays between sites', readOnly: false, mcp: 'scrim_sync', positional: ['from', 'to'],
    description: 'Copy Scrim overlays (panes and stages) from one site to another: exports a bundle from "from" and imports it into "to", matched by permanent uid. Creates and updates, never deletes. Previews only unless apply is true.',
    input: {
      from: site.describe('Site to copy from.'),
      to: site.describe('Site to copy into.'),
      video: z.string().regex(/^[A-Za-z0-9_-]{6,20}$/).optional().describe('Only this YouTube video\'s stage and the panes it uses.'),
      apply: z.boolean().default(false).describe('false (default) previews; true writes.'),
    },
    run: async ({ from, to, video, apply }) => {
      if (from === to) throw new Error('"from" and "to" must be different sites.');
      const bundle: any = await runAbility(from, 'scrim/export', video ? { video } : {});
      const result = await runAbility(to, 'scrim/import', { bundle, dry_run: !apply });
      return { mode: apply ? 'applied' : 'preview (pass apply=true, or --apply, to write)', from, to,
        panes: bundle?.panes?.length ?? 0, stages: bundle?.stages?.length ?? 0, result };
    },
  });
};

const sitesTool = () => tool({
  name: 'sites', title: 'Configured sites', readOnly: true, mcp: false,
  description: `The sites this CLI can act on (from ${TARGETS_FROM}); the first is the default.`,
  input: {},
  run: async () => SITES.map((s, i) => ({ site: s, url: TARGETS[s].url, user: TARGETS[s].user ?? 'admin', default: i === 0 })),
  text: (rows: any[]) => rows.length ? rows.map((r) => `${r.site}${r.default ? ' (default)' : ''}  ${r.url}`).join('\n')
    : 'No sites configured: put them in ~/.config/scrim/targets.json or SCRIM_TARGETS.',
});

/** Every tool: the abilities, then sync (when there are two sites or more) and sites. */
export async function buildTools(refresh = false): Promise<{ tools: Tool[]; abilities: Ability[] }> {
  const { abilities } = await loadAbilities(refresh);
  const tools = abilities.map(abilityTool);
  if (SITES.length > 1) tools.push(syncTool());
  tools.push(sitesTool());
  return { tools, abilities };
}
