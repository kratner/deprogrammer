#!/usr/bin/env node
// Every form or link the Scrim plugin sends to admin-post.php must have a handler: WordPress answers an
// action with no admin_post_<action> hook with an empty 400 page (Scrim 1.32.0-1.32.1: the rename moved
// the forms to scrim_wall_* but left the hooks on cn_*). Run: node scripts/check-admin-post.mjs
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', 'wp-plugin');
const files = [];
(function walk(d) {
  for (const f of readdirSync(d)) {
    const p = join(d, f);
    if (statSync(p).isDirectory()) { if (f !== 'vendor' && f !== 'node_modules' && f !== 'data') walk(p); }
    else if (p.endsWith('.php')) files.push(p);
  }
})(root);

const hooks = new Set();
const sent = [];
for (const f of files) {
  const s = readFileSync(f, 'utf8');
  for (const m of s.matchAll(/admin_post_(?:nopriv_)?([a-z0-9_]+)['"]/g)) hooks.add(m[1]);
  for (const m of s.matchAll(/name=\\?["']action\\?["'] value=\\?["']([a-z0-9_]+)\\?["']/g)) sent.push([m[1], f]);
  for (const m of s.matchAll(/['"]action['"]\s*=>\s*['"]([a-z0-9_]+)['"][^\n]*admin-post\.php/g)) sent.push([m[1], f]);
}
const missing = sent.filter(([a]) => !hooks.has(a));
for (const [a, f] of missing) console.log(`MISSING handler admin_post_${a}  (sent from ${f.slice(root.length + 1)})`);
console.log(`${sent.length} admin-post actions sent, ${hooks.size} handlers, ${missing.length} missing`);
process.exit(missing.length ? 1 : 0);
