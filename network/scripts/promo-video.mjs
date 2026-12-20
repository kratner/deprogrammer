// Scrim demo video for its Bright Hall pavilion: the live demo site (keithratner.live/scrim-demo), its hero playing
// the NASA public domain clip with Scrim panes coming and going over it, between a title card and an end card.
// Usage: node network/scripts/promo-video.mjs   ->  network/release/scrim-promo.mp4 (1280x720)
// Needs Google Chrome (the page's mp4 needs Chrome's codecs), ffmpeg, and Playwright (borrowed from four-ounces-brand).
// Copy the result to four-ounces-brand/site/bright-hall/media/scrim.mp4. Made 2026-12-20 (Keith: "add demo video to
// the Scrim pavilion"), in the same frame as MingClip's demo.
import { createRequire } from 'node:module';
import { readFileSync, mkdirSync, rmSync, readdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const home = os.homedir();
const require = createRequire(path.join(home, 'Projects', 'four-ounces-brand', 'package.json'));
const { chromium } = require('playwright');
const here = path.dirname(fileURLToPath(import.meta.url));
const outDir = path.join(here, '..', 'release');
const work = path.join(os.tmpdir(), 'scrim-promo');
rmSync(work, { recursive: true, force: true }); mkdirSync(work, { recursive: true }); mkdirSync(outDir, { recursive: true });

const URL = 'https://keithratner.live/scrim-demo/';
const W = 1280, H = 720;
const CLIP = 42;          // seconds of the hero: the headline, "250 miles up", "17,500 mph" and the source pane
const TITLE = 3.6, END = 4.4, FADE = 0.6;

// --- brand art: the Scrim icon and the Four Ounces mark (geometry from MingTab's FourOuncesMark.tsx) ---------------
const brand = path.join(home, 'Projects', 'four-ounces-brand');
const icon = readFileSync(path.join(brand, 'site', 'icons', 'scrim.svg'), 'utf8').replace(/<!--[\s\S]*?-->/g, '');
const iconAt = (s) => icon.replace('<svg ', `<svg width="${s}" height="${s}" `);
const ENSO_SRC = path.join(home, 'Projects', 'mingtab', 'src', 'app', 'FourOuncesMark.tsx');
const enso = existsSync(ENSO_SRC) ? readFileSync(ENSO_SRC, 'utf8').match(/const ENSO = '([^']+)'/)?.[1] : null;
const mark = enso ? `<svg viewBox="0 0 104 72" width="208" height="144"><g fill="none" stroke="#EDE8DE" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"><path d="M16 12 L4 44 H32 M26 26 V62"/><path d="M76 32 H98 L76 62 H98"/></g><g transform="translate(52 47) scale(0.43) translate(-50 -50)" fill="#C9A24A"><path d="${enso}"/></g></svg>` : '';
const font = (f) => 'data:font/woff2;base64,' + readFileSync(path.join(brand, 'fonts', f)).toString('base64');

const cardPage = (body) => `<!doctype html><meta charset="utf-8"><style>
@font-face{font-family:'Archivo Black';src:url(${font('ArchivoBlack-Regular.latin.woff2')}) format('woff2')}
@font-face{font-family:Inter;src:url(${font('Inter.latin.woff2')}) format('woff2');font-weight:100 900}
html,body{margin:0;width:${W}px;height:${H}px;background:#0E0D0B;color:#EDE8DE}
body{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px;text-align:center}
.row{display:flex;align-items:center;gap:20px}
.n{font:400 44px 'Archivo Black',sans-serif;letter-spacing:.04em}
.h{font:500 21px Inter,sans-serif;color:#9BD3A9}
.t{font:600 24px Inter,sans-serif;max-width:900px}
.s{font:400 16px Inter,sans-serif;color:#9A948A}
.g{color:#C9A24A}
</style>${body}`;

const browser = await chromium.launch({ channel: 'chrome', args: ['--autoplay-policy=no-user-gesture-required'] });

// --- cards ----------------------------------------------------------------------------------------------------
const cards = {
  title: `<div class="row">${iconAt(84)}<div class="n">SCRIM</div></div><div class="h">紗幕: a theater scrim</div>` +
    `<div class="t">Panels over the picture that come and go with the video</div>` +
    `<div class="s">A WordPress theme and plugin for video sites · free, GPL · beta</div>`,
  end: `<div class="row">${iconAt(68)}<div class="n" style="font-size:36px">SCRIM</div></div>` +
    `<div class="t g">fourounces.live/scrim</div><div class="s">Running live on deprogrammer.org/network</div>` +
    `<div style="margin-top:14px">${mark.replace('width="208" height="144"', 'width="146" height="101"')}</div>` +
    `<div class="s">A Four Ounces project · <span class="g">fourounces.live</span></div>`,
};
{
  const page = await browser.newPage({ viewport: { width: W, height: H } });
  for (const [k, body] of Object.entries(cards)) {
    await page.setContent(cardPage(body)); await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: path.join(work, `${k}.png`) });
  }
  await page.close();
}

// --- the live demo site, dark theme, from the top of the clip -------------------------------------------------
const recDir = path.join(work, 'rec');
const ctx = await browser.newContext({ viewport: { width: W, height: H }, colorScheme: 'dark', recordVideo: { dir: recDir, size: { width: W, height: H } } });
const page = await ctx.newPage();
const t0 = Date.now();
await page.goto(URL, { waitUntil: 'load' });
await page.waitForFunction(() => { const v = document.querySelector('video'); return v && v.readyState >= 3; }, null, { timeout: 60000 });
await page.waitForTimeout(1500);
await page.evaluate(() => { const v = document.querySelector('video'); v.currentTime = 0; return v.play(); });
const start = (Date.now() - t0) / 1000 + 0.3;
await page.waitForTimeout((CLIP + 1) * 1000);
await ctx.close();
await browser.close();
const webm = path.join(recDir, readdirSync(recDir).find((f) => f.endsWith('.webm')));

// --- assemble: title, the clip, end card, crossfades ----------------------------------------------------------
const out = path.join(outDir, 'scrim-promo.mp4');
const f = `[0:v]fps=30,format=yuv420p,setsar=1[a];[1:v]trim=start=${start.toFixed(2)}:duration=${CLIP},setpts=PTS-STARTPTS,fps=30,format=yuv420p,setsar=1[b];` +
  `[2:v]fps=30,format=yuv420p,setsar=1[c];` +
  `[a][b]xfade=transition=fade:duration=${FADE}:offset=${TITLE - FADE}[ab];` +
  `[ab][c]xfade=transition=fade:duration=${FADE}:offset=${TITLE + CLIP - 2 * FADE}[abc];` +
  `[abc]fade=in:st=0:d=0.5,fade=out:st=${TITLE + CLIP + END - 2 * FADE - 0.6}:d=0.6[v]`;
execFileSync('ffmpeg', ['-y', '-loglevel', 'error',
  '-loop', '1', '-t', String(TITLE), '-i', path.join(work, 'title.png'),
  '-i', webm,
  '-loop', '1', '-t', String(END), '-i', path.join(work, 'end.png'),
  '-filter_complex', f, '-map', '[v]', '-an', '-c:v', 'libx264', '-preset', 'slow', '-crf', '20', '-movflags', '+faststart', out], { stdio: 'inherit' });
console.log('wrote', out, `(${(TITLE + CLIP + END - 2 * FADE).toFixed(1)} s)`);
