/* FILE: scrim.js
   PATH: network/wp-plugin/scrim/assets/scrim.js
   Scrim runtime, first cut. Lives in its own folder so it can
   move into a standalone Scrim plugin later.

   - Provider adapters (Scrim.providers): every adapter returns the same controller, so
     stages and cues work the same for any source: play(), pause(), mute(), unmute(),
     isMuted(), time(), seek(t), duration(), state(), on(ev, fn) with events 'ready',
     'playing', 'paused', 'ended', 'error', plus captions(on) and captionsShowing().
     youtube: the IFrame API. vimeo (1.29.0): Vimeo's Player.js. file (1.18.0): a Scrim video, a file the site plays in its own
     <video> element. Scrim.overlays[provider] says whether panes may sit on top of that
     provider's player: YouTube's terms forbid it (Required Minimum Functionality,
     "Overlays and frames"), and Vimeo's do too, so their stages are framed, with panes
     around the video.
   - Captions (Scrim.captions): the hero keeps captions readable. While they show, the
     video is framed so the caption area is never cropped, and anything marked
     data-scrim-guard (panes, controls) moves clear of it unless the creator chose
     data-cc-guard="allow". Visitors switch captions with the CC button; their choice is
     remembered. zone() and covered() are the hooks Scrim Studio uses to warn while
     placing panes.
   - Hero ([data-scrim-hero]): a full-bleed, muted, looping background video with a
     poster until it plays, sound + pause controls, and a stage ([data-scrim-stage]) for
     panes. It stays a still poster for reduced-motion and Save-Data visitors until they
     press play, pauses when scrolled away or the tab is hidden, and pauses while the
     page's own player dialog (data-scrim-yield-to) is open. */
(function () {
	'use strict';
	/* This file's folder, for files shipped beside it (vendor/hls.min.js). */
	var ASSETS = (function () { var c = document.currentScript; return c && c.src ? c.src.replace(/[^/]*(\?.*)?$/, '') : ''; })();

	var Scrim = window.Scrim = window.Scrim || {};
	Scrim.providers = Scrim.providers || {};

	function emitter() {
		var h = {};
		return {
			on: function (ev, fn) { (h[ev] = h[ev] || []).push(fn); },
			emit: function (ev, a) { (h[ev] || []).forEach(function (fn) { try { fn(a); } catch (e) { /* keep going */ } }); }
		};
	}

	/* ---------- YouTube adapter (IFrame Player API, privacy-enhanced host) ---------- */
	var ytReady = null;
	function loadYouTube() {
		if (ytReady) return ytReady;
		ytReady = new Promise(function (resolve, reject) {
			if (window.YT && window.YT.Player) { resolve(window.YT); return; }
			var prev = window.onYouTubeIframeAPIReady;
			window.onYouTubeIframeAPIReady = function () {
				if (typeof prev === 'function') { try { prev(); } catch (e) { /* ignore */ } }
				resolve(window.YT);
			};
			var s = document.createElement('script');
			s.src = 'https://www.youtube.com/iframe_api';
			s.async = true;
			s.onerror = function () { reject(new Error('YouTube API failed to load')); };
			document.head.appendChild(s);
		});
		return ytReady;
	}

	Scrim.loadYouTube = loadYouTube; /* Studio's video preview uses it too */

	Scrim.providers.youtube = {
		/* Background-style player: muted, no controls, loops. opts.player (1.14.0): a normal
		   player instead (controls, sound, keyboard, fullscreen, no loop), for the page's
		   video player dialog. */
		create: function (mount, id, opts) {
			opts = opts || {};
			var full = !!opts.player;
			var em = emitter(), player = null, ready = false, muted = !full, wantPlay = !!opts.autoplay, wantCC = opts.captions;
			var ctl = {
				on: em.on,
				play: function () { wantPlay = true; if (ready) player.playVideo(); },
				pause: function () { wantPlay = false; if (ready) player.pauseVideo(); },
				mute: function () { muted = true; if (ready) player.mute(); },
				unmute: function () { muted = false; if (ready) { player.unMute(); player.setVolume(100); } },
				isMuted: function () { return muted; },
				/* Captions: YouTube draws them inside its frame, so all we control is on/off. */
				captions: function (on) {
					wantCC = on;
					if (!ready) return;
					try {
						if (on) { player.loadModule('captions'); player.setOption('captions', 'track', { languageCode: opts.lang || 'en' }); }
						else { player.unloadModule('captions'); }
					} catch (e) { /* the video may have no captions */ }
				},
				captionsShowing: function () {
					/* After unloadModule YouTube still reports the old track, so trust our own off. */
					if (!ready || wantCC === false) return false;
					try { var t = player.getOption('captions', 'track'); return !!(t && t.languageCode); } catch (e) { return false; }
				},
				destroy: function () { wantPlay = false; try { if (player) player.destroy(); } catch (e) { /* gone */ } player = null; ready = false; },
				time: function () { return ready ? player.getCurrentTime() || 0 : 0; },
				seek: function (t) { if (ready) player.seekTo(Math.max(0, t), true); },
				duration: function () { return ready ? player.getDuration() || 0 : 0; },
				/* 'loading' | 'playing' | 'paused' | 'ended' | 'buffering' | 'cued' | 'unstarted' */
				state: function () {
					if (!ready) return 'loading';
					return ({ '-1': 'unstarted', 0: 'ended', 1: 'playing', 2: 'paused', 3: 'buffering', 5: 'cued' })[player.getPlayerState()] || 'unstarted';
				}
			};
			loadYouTube().then(function (YT) {
				var el = document.createElement('div');
				mount.appendChild(el);
				player = new YT.Player(el, {
					host: 'https://www.youtube-nocookie.com',
					videoId: id,
					playerVars: {
						autoplay: wantPlay ? 1 : 0, mute: full ? 0 : 1, controls: full ? 1 : 0, disablekb: full ? 0 : 1, fs: full ? 1 : 0, rel: 0,
						playsinline: 1, iv_load_policy: 3, cc_load_policy: opts.captions === true ? 1 : 0,
						cc_lang_pref: opts.lang || 'en', modestbranding: 1,
						origin: window.location.origin
					},
					events: {
						onReady: function () {
							ready = true;
							var f = player.getIframe();
							if (full) {
								f.title = opts.title || 'YouTube video';
								f.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
								f.setAttribute('allowfullscreen', '');
							} else {
								f.setAttribute('tabindex', '-1');
								f.setAttribute('aria-hidden', 'true');
								f.title = opts.title || 'Background video';
								player.mute();
							}
							if (wantCC === false) ctl.captions(false);
							if (wantPlay) player.playVideo();
							em.emit('ready');
						},
						onStateChange: function (e) {
							if (e.data === YT.PlayerState.PLAYING) {
								/* The captions module loads with playback, so an "off" has to be re-applied. */
								if (wantCC === false) { try { player.unloadModule('captions'); } catch (x) { /* none */ } }
								em.emit('playing');
							}
							else if (e.data === YT.PlayerState.PAUSED) em.emit('paused');
							else if (e.data === YT.PlayerState.ENDED) {
								em.emit('ended');
								if (!full && opts.loop !== false && wantPlay) { player.seekTo(0, true); player.playVideo(); }
							}
						},
						onError: function (e) { em.emit('error', e && e.data); }
					}
				});
			}, function (err) { em.emit('error', err); });
			return ctl;
		}
	};

	/* ---------- Vimeo adapter (1.29.0: provider interface, Vimeo first) ----------
	   Vimeo's Player.js. Its calls answer with promises, so the clock is kept from its
	   timeupdate events (time() must answer at once, for the panes). Vimeo, like YouTube,
	   forbids anything over its player (Scrim.overlays.vimeo is false): its panes are framed.
	   A background player asks for no controls; Vimeo honors that only on its paid plans,
	   so on a free account's video the controls may show. dnt: no Vimeo tracking cookies. */
	var vimeoReady = null;
	function loadVimeo() {
		if (vimeoReady) return vimeoReady;
		vimeoReady = new Promise(function (resolve, reject) {
			if (window.Vimeo && window.Vimeo.Player) { resolve(window.Vimeo); return; }
			var s = document.createElement('script');
			s.src = 'https://player.vimeo.com/api/player.js';
			s.async = true;
			s.onload = function () { window.Vimeo && window.Vimeo.Player ? resolve(window.Vimeo) : reject(new Error('Vimeo API missing')); };
			s.onerror = function () { reject(new Error('Vimeo API failed to load')); };
			document.head.appendChild(s);
		});
		return vimeoReady;
	}
	Scrim.loadVimeo = loadVimeo;

	Scrim.providers.vimeo = {
		create: function (mount, id, opts) {
			opts = opts || {};
			var full = !!opts.player;
			var em = emitter(), player = null, ready = false, muted = !full, wantPlay = !!opts.autoplay, wantCC = opts.captions;
			var now = 0, dur = 0, st = 'loading', ccOn = false, gone = false, pending = false;
			function quiet(p) { if (p && p.catch) p.catch(function () { /* refused or gone */ }); }
			var ctl = {
				on: em.on,
				play: function () {
					wantPlay = true;
					/* One play at a time: a second play() while the first is starting leaves Vimeo
					   stuck at 0:00, and the hero calls play() on every
					   visibility change. */
					if (!ready || pending || st === 'playing' || st === 'buffering') return;
					pending = true;
					var p = player.play();
					var done = function () { pending = false; };
					setTimeout(done, 5000); /* never wait for good on a promise Vimeo doesn't answer */
					/* Autoplay with sound can be refused: fall back to muted, as a background video is. */
					if (p && p.then) p.then(done, function () { done(); if (!muted) { muted = true; quiet(player.setMuted(true)); ctl.play(); } });
					else done();
				},
				pause: function () { wantPlay = false; if (ready) quiet(player.pause()); },
				mute: function () { muted = true; if (ready) quiet(player.setMuted(true)); },
				unmute: function () { muted = false; if (ready) { quiet(player.setMuted(false)); quiet(player.setVolume(1)); } },
				isMuted: function () { return muted; },
				/* Captions: Vimeo draws them in its frame; on/off only, like YouTube. */
				captions: function (on) {
					wantCC = on;
					if (!ready) return;
					if (on === false) { ccOn = false; quiet(player.disableTextTrack()); return; }
					player.getTextTracks().then(function (tracks) {
						if (!tracks || !tracks.length) return;
						var lang = opts.lang || 'en';
						var t = tracks.filter(function (x) { return (x.language || '').toLowerCase().indexOf(lang) === 0; })[0] || tracks[0];
						return player.enableTextTrack(t.language, t.kind).then(function () { ccOn = true; });
					}).catch(function () { /* no captions */ });
				},
				captionsShowing: function () { return ready && wantCC !== false && ccOn; },
				destroy: function () { wantPlay = false; gone = true; try { if (player) quiet(player.destroy()); } catch (e) { /* gone */ } player = null; ready = false; },
				time: function () { return now; },
				seek: function (t) { now = Math.max(0, t); if (ready) quiet(player.setCurrentTime(now)); },
				duration: function () { return dur; },
				state: function () { return ready ? st : 'loading'; }
			};
			loadVimeo().then(function (V) {
				if (gone) return;
				var el = document.createElement('div');
				el.className = 'scrim-vimeo';
				mount.appendChild(el);
				var vo = {
					id: Number(id),
					/* Never autoplay here: autoplay plus the play() at ready leaves Vimeo stuck at 0:00.
					   ready starts it instead, once. */
					autoplay: false, muted: !full, loop: !full && opts.loop !== false,
					controls: full, keyboard: full, pip: full,
					playsinline: true, dnt: true, title: false, byline: false, portrait: false
				};
				if (wantCC === true) vo.texttrack = opts.lang || 'en'; /* only when asked: false would be sent as text */
				player = new V.Player(el, vo);
				player.ready().then(function () {
					if (gone) return;
					ready = true;
					var f = el.querySelector('iframe');
					if (f) {
						if (full) {
							f.title = opts.title || 'Vimeo video';
							f.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture; encrypted-media');
							f.setAttribute('allowfullscreen', '');
						} else {
							f.setAttribute('tabindex', '-1');
							f.setAttribute('aria-hidden', 'true');
							f.title = opts.title || 'Background video';
						}
					}
					quiet(player.getDuration().then(function (d) { dur = d || 0; }));
					if (muted) quiet(player.setMuted(true));
					if (wantCC === false) ctl.captions(false); else if (wantCC === true) ctl.captions(true);
					st = 'cued';
					if (wantPlay) ctl.play();
					em.emit('ready');
				}, function (err) { em.emit('error', err); });
				player.on('timeupdate', function (d) { now = d.seconds || 0; if (d.duration) dur = d.duration; });
				player.on('seeked', function (d) { now = d.seconds || 0; });
				player.on('bufferstart', function () { if (st === 'playing') st = 'buffering'; });
				player.on('bufferend', function () { if (st === 'buffering') st = 'playing'; });
				player.on('play', function () { st = 'playing'; });
				player.on('playing', function () { st = 'playing'; em.emit('playing'); });
				player.on('pause', function () { if (st !== 'ended') { st = 'paused'; em.emit('paused'); } });
				player.on('ended', function () { st = 'ended'; em.emit('ended'); });
				player.on('texttrackchange', function (d) { ccOn = !!(d && d.language); });
				player.on('error', function (e) { em.emit('error', e && e.name); });
			}, function (err) { em.emit('error', err); });
			return ctl;
		}
	};

	/* ---------- File adapter (1.18.0): a Scrim video in our own <video> ----------
	   id is the Scrim video's uid; opts.source (or the hero's data-src / data-poster) gives
	   the file. .m3u8 streams play natively in Safari and through hls.js elsewhere, which
	   loads (from this plugin) only when such a stream is used. */
	var hlsReady = null;
	function loadHls() {
		if (hlsReady) return hlsReady;
		hlsReady = new Promise(function (resolve, reject) {
			if (window.Hls) { resolve(window.Hls); return; }
			var s = document.createElement('script');
			s.src = ASSETS + 'vendor/hls.min.js'; // hls.js 1.5.17, Apache-2.0 (vendor/hls.js-LICENSE.txt)
			s.async = true;
			s.onload = function () { window.Hls ? resolve(window.Hls) : reject(new Error('hls.js missing')); };
			s.onerror = function () { reject(new Error('hls.js failed to load')); };
			document.head.appendChild(s);
		});
		return hlsReady;
	}
	Scrim.providers.file = {
		create: function (mount, id, opts) {
			opts = opts || {};
			var full = !!opts.player, src = opts.src || '', em = emitter(), wantPlay = !!opts.autoplay, ready = false;
			var v = document.createElement('video');
			v.className = 'scrim-file';
			v.playsInline = true;
			v.setAttribute('playsinline', '');
			v.preload = full ? 'auto' : 'metadata';
			v.muted = !full;
			v.loop = !full && opts.loop !== false;
			v.controls = full;
			if (opts.poster) v.poster = opts.poster;
			if (full) { v.setAttribute('title', opts.title || 'Video'); }
			else { v.setAttribute('aria-hidden', 'true'); v.tabIndex = -1; v.disablePictureInPicture = true; }
			if (opts.crossOrigin) v.crossOrigin = opts.crossOrigin;
			mount.appendChild(v);
			var hls = null;
			if (/\.m3u8(\?|$)/i.test(src) && !v.canPlayType('application/vnd.apple.mpegurl')) {
				loadHls().then(function (Hls) {
					if (!Hls.isSupported()) { em.emit('error', 'hls'); return; }
					hls = new Hls();
					hls.loadSource(src);
					hls.attachMedia(v);
				}, function (e) { em.emit('error', e); });
			} else {
				v.src = src;
			}
			v.addEventListener('loadedmetadata', function () {
				if (ready) return;
				ready = true;
				em.emit('ready');
				if (wantPlay) ctl.play();
			});
			v.addEventListener('playing', function () { em.emit('playing'); });
			v.addEventListener('pause', function () { if (!v.ended) em.emit('paused'); });
			v.addEventListener('ended', function () { em.emit('ended'); });
			v.addEventListener('error', function () { em.emit('error', v.error && v.error.code); });
			var ctl = {
				on: em.on,
				el: v,
				play: function () {
					wantPlay = true;
					var p = v.play();
					/* Autoplay with sound can be refused: fall back to muted, as a background video is. */
					if (p && p.catch) p.catch(function () { if (!v.muted) { v.muted = true; v.play().catch(function () { /* still refused */ }); } });
				},
				pause: function () { wantPlay = false; v.pause(); },
				mute: function () { v.muted = true; },
				unmute: function () { v.muted = false; v.volume = 1; },
				isMuted: function () { return v.muted; },
				/* Text tracks ride along in the <video>; on/off only, like YouTube. */
				captions: function (on) { Array.prototype.forEach.call(v.textTracks || [], function (t) { t.mode = on ? 'showing' : 'disabled'; }); },
				captionsShowing: function () { return Array.prototype.some.call(v.textTracks || [], function (t) { return t.mode === 'showing'; }); },
				destroy: function () { wantPlay = false; try { if (hls) hls.destroy(); v.pause(); v.removeAttribute('src'); v.load(); v.remove(); } catch (e) { /* gone */ } },
				time: function () { return v.currentTime || 0; },
				seek: function (t) { try { v.currentTime = Math.max(0, t); } catch (e) { /* not seekable yet */ } },
				duration: function () { return isFinite(v.duration) ? v.duration : 0; },
				state: function () {
					if (!ready) return 'loading';
					if (v.ended) return 'ended';
					if (v.paused) return v.currentTime > 0 ? 'paused' : 'cued';
					return v.readyState < 3 ? 'buffering' : 'playing';
				}
			};
			return ctl;
		}
	};

	/* Whether panes may sit on top of a provider's player (see the header). */
	Scrim.overlays = Scrim.overlays || { file: true, youtube: false, vimeo: false, rumble: false, dailymotion: false };
	Scrim.overlaysOk = function (provider) { return !!Scrim.overlays[provider || 'youtube']; };

	/* ---------- Captions: where they are and what covers them ---------- */
	/* Measured on YouTube's player (448 to 1680px wide): the caption window is
	   centered, 21-87% across for a full line and 87-98% down for two lines, growing upwards
	   with more lines; type is ~4.4% of the player's height. The zone below leaves room for
	   a third line and wider text. */
	var CC_ZONE = { left: 0.13, right: 0.87, top: 0.76, bottom: 1 };
	function rectOf(el) { var r = el.getBoundingClientRect(); return { left: r.left, top: r.top, right: r.right, bottom: r.bottom }; }
	function clip(a, b) {
		var r = { left: Math.max(a.left, b.left), top: Math.max(a.top, b.top), right: Math.min(a.right, b.right), bottom: Math.min(a.bottom, b.bottom) };
		return r.right > r.left && r.bottom > r.top ? r : null;
	}
	Scrim.captions = {
		/* The caption area of a hero in viewport pixels, or null when captions are off. */
		zone: function (hero, always) {
			if (!always && !hero.classList.contains('is-cc')) return null; /* always: Studio shows it with captions off too */
			var f = hero.querySelector('[data-scrim-player] iframe, [data-scrim-player] video'), frame = hero.querySelector('.scrim-hero-frame') || hero;
			if (!f) return null;
			var v = rectOf(f), w = v.right - v.left, h = v.bottom - v.top;
			return clip({ left: v.left + w * CC_ZONE.left, right: v.left + w * CC_ZONE.right, top: v.top + h * CC_ZONE.top, bottom: v.top + h * CC_ZONE.bottom }, rectOf(frame));
		},
		/* Elements (or a rect, for Studio's drag preview) that overlap the caption area. */
		covered: function (hero, rect) {
			var z = Scrim.captions.zone(hero);
			if (!z) return rect ? false : [];
			if (rect) return !!clip(z, rect);
			return Array.prototype.filter.call(hero.querySelectorAll('[data-scrim-guard]'), function (el) { return !!clip(z, rectOf(el)); });
		}
	};

	/* Move guarded elements up, clear of the caption zone (data-cc-guard="move"), or leave
	   them and flag the overlap for editors ("allow"). */
	function guard(hero) {
		var z = Scrim.captions.zone(hero), heroAllow = hero.getAttribute('data-cc-guard') === 'allow';
		var editor = hero.hasAttribute('data-scrim-editor'), top = hero.getBoundingClientRect().top;
		Array.prototype.forEach.call(hero.querySelectorAll('[data-scrim-guard]'), function (el) {
			var r = rectOf(el), cur = parseFloat(el.getAttribute('data-lift') || 0);
			var base = { left: r.left, right: r.right, top: r.top + cur, bottom: r.bottom + cur };
			var allow = el.hasAttribute('data-cc-guard') ? el.getAttribute('data-cc-guard') === 'allow' : heroAllow;
			var hit = !el.hidden && z && clip(z, base), lift = 0;
			if (hit && !allow) {
				var need = base.bottom - z.top + 12, room = Math.max(0, base.top - top - 12);
				lift = Math.min(need, room);
				hit = need > room; /* no room above: still covering */
			}
			el.setAttribute('data-lift', Math.round(lift));
			el.style.setProperty('--scrim-lift', Math.round(lift) + 'px');
			if (hit) el.setAttribute('data-cc-covered', ''); else el.removeAttribute('data-cc-covered');
			if (editor && (el.classList.contains('scrim-pane') || el.classList.contains('scrim-cue'))) {
				var tag = el.querySelector('.scrim-cc-warn');
				if (hit && !tag) {
					tag = document.createElement('span');
					tag.className = 'scrim-cc-warn';
					tag.textContent = 'Covers captions (only you see this)';
					el.appendChild(tag);
					if (window.console) console.warn('Scrim: a panel covers the hero captions', el);
				} else if (!hit && tag) { tag.remove(); }
			}
		});
	}

	Scrim.guard = guard;

	/* ---------- Hero ---------- */
	function track(name, params) {
		try { if (typeof window.gtag === 'function') window.gtag('event', name, params || {}); } catch (e) { /* never break the page */ }
	}

	Scrim.heroes = [];
	function initHero(hero) {
		var provider = Scrim.providers[hero.getAttribute('data-provider') || 'youtube'];
		var id = hero.getAttribute('data-video-id');
		var mount = hero.querySelector('[data-scrim-player]');
		var soundBtn = hero.querySelector('[data-scrim-sound]');
		var pauseBtn = hero.querySelector('[data-scrim-pause]');
		var ccBtn = hero.querySelector('[data-scrim-cc]');
		/* Captions: the creator's setting, unless this visitor chose with the CC button. */
		var ccMode = hero.getAttribute('data-captions') || 'on', ccPref = null;
		try { ccPref = window.localStorage.getItem('scrim-cc'); } catch (e) { /* private mode */ }
		var ccWant = ccPref === '1' ? true : ccPref === '0' ? false : ccMode === 'on' ? true : ccMode === 'off' ? false : null;
		if (!provider || !id || !mount) return;

		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var saveData = navigator.connection && navigator.connection.saveData;
		var auto = !reduce && !saveData;
		var ctl = null, userPaused = !auto, visible = true, yielded = false;
		var info = { video_id: id, video_title: (hero.getAttribute('data-title') || '').slice(0, 100), section: 'hero' };

		hero.classList.add('is-js');
		Scrim.heroes.push({ el: hero, player: function () { return ctl; }, ensure: function () { return ensure(); }, setPaused: function (p) { userPaused = !!p; apply(); } }); /* Studio drives the hero */
		if (!auto) hero.classList.add('is-still');

		function ensure() {
			if (ctl) return ctl;
			ctl = provider.create(mount, id, { autoplay: false, loop: true, title: hero.getAttribute('data-title'), captions: ccWant, lang: hero.getAttribute('data-lang') || 'en', src: hero.getAttribute('data-src') || '', poster: hero.getAttribute('data-poster') || '' });
			ctl.on('ready', watchCC);
			ctl.on('playing', function () { hero.classList.add('is-playing'); hero.classList.remove('is-still'); sync(); setTimeout(ccCheck, 600); });
			ctl.on('paused', function () { sync(); });
			ctl.on('error', function () { hero.classList.add('is-failed'); hero.classList.remove('is-playing'); sync(); });
			return ctl;
		}
		/* YouTube doesn't announce caption changes, so check now and then while playing. */
		var ccTimer = null;
		function ccCheck() {
			var on = !!(ctl && hero.classList.contains('is-playing') && ctl.captionsShowing && ctl.captionsShowing());
			if (on !== hero.classList.contains('is-cc')) {
				hero.classList.toggle('is-cc', on);
				requestAnimationFrame(function () { guard(hero); });
			}
			if (ccBtn) ccBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
		}
		function watchCC() { if (!ccTimer) ccTimer = setInterval(ccCheck, 1500); ccCheck(); }
		function shouldPlay() { return !userPaused && visible && !yielded && !document.hidden; }
		function apply() {
			if (shouldPlay()) ensure().play();
			else if (ctl) ctl.pause();
			sync();
		}
		function sync() {
			var on = !userPaused;
			if (pauseBtn) {
				pauseBtn.setAttribute('aria-pressed', on ? 'false' : 'true');
				pauseBtn.setAttribute('aria-label', on ? pauseBtn.getAttribute('data-label-pause') : pauseBtn.getAttribute('data-label-play'));
			}
			if (soundBtn) {
				var m = !ctl || ctl.isMuted();
				soundBtn.setAttribute('aria-pressed', m ? 'false' : 'true');
				soundBtn.setAttribute('aria-label', m ? soundBtn.getAttribute('data-label-on') : soundBtn.getAttribute('data-label-off'));
			}
		}

		if (pauseBtn) pauseBtn.addEventListener('click', function () {
			userPaused = !userPaused;
			track(userPaused ? 'hero_pause' : 'hero_play', info);
			apply();
		});
		if (soundBtn) soundBtn.addEventListener('click', function () {
			var c = ensure();
			if (c.isMuted()) { c.unmute(); userPaused = false; track('hero_sound_on', info); }
			else { c.mute(); track('hero_sound_off', info); }
			apply();
		});

		if (ccBtn) ccBtn.addEventListener('click', function () {
			var c = ensure(), on = ccBtn.getAttribute('aria-pressed') !== 'true';
			ccWant = on;
			try { window.localStorage.setItem('scrim-cc', on ? '1' : '0'); } catch (e) { /* private mode */ }
			c.captions(on);
			ccBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
			track(on ? 'hero_captions_on' : 'hero_captions_off', info);
			setTimeout(ccCheck, 700);
		});
		if ('ResizeObserver' in window) new ResizeObserver(function () { guard(hero); }).observe(hero);
		/* The band under a framed video (1.24.1): its height, so the two-column layout can size
		   the video to leave room for it and keep the whole hero pinned in its column. */
		var band = hero.querySelector('.scrim-stage');
		if (band && 'ResizeObserver' in window) new ResizeObserver(function () {
			hero.style.setProperty('--scrim-band-h', Math.ceil(band.getBoundingClientRect().height) + 'px');
		}).observe(band);

		/* Plays only while more than half of the hero is on screen: YouTube's terms require
		   it for scripted playback ("Autoplay and scripted playbacks"), and it suits any video. */
		if ('IntersectionObserver' in window) {
			new IntersectionObserver(function (es) {
				var e = es[es.length - 1];
				visible = e.isIntersecting && e.intersectionRatio > 0.5;
				apply();
			}, { threshold: [0, 0.5, 0.51, 1] }).observe(hero);
		}
		document.addEventListener('visibilitychange', apply);

		/* Pause while another player (the page's dialog) is open. */
		var other = document.querySelector(hero.getAttribute('data-scrim-yield-to') || '.cn-player');
		if (other && 'MutationObserver' in window) {
			new MutationObserver(function () { yielded = other.hasAttribute('open'); apply(); })
				.observe(other, { attributes: true, attributeFilter: ['open'] });
		}

		/* The top bar's height decides how much screen the hero gets. */
		var top = document.querySelector('.cn-top');
		function measure() { if (top) document.documentElement.style.setProperty('--cn-top-h', top.offsetHeight + 'px'); }
		measure();
		window.addEventListener('resize', measure);

		apply();
	}

	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-scrim-hero]'), initHero);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
})();
