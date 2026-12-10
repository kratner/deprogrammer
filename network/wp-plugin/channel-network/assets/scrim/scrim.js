/* FILE: scrim.js
   PATH: network/wp-plugin/channel-network/assets/scrim/scrim.js
   Scrim runtime, first cut (kratner/planning #80, #81). Lives in its own folder so it can
   move into a standalone Scrim plugin later (#85).

   - Provider adapters (Scrim.providers): video is always an embed, never hosted. Every
     adapter returns the same controller, so stages and cues work the same for any
     service: play(), pause(), mute(), unmute(), isMuted(), time(), duration(), state(), on(ev, fn)
     with events 'ready', 'playing', 'paused', 'ended', 'error'. YouTube is the only
     adapter so far; Vimeo etc. plug in beside it.
   - Hero ([data-scrim-hero]): a full-bleed, muted, looping background video with a
     poster until it plays, sound + pause controls, and a stage ([data-scrim-stage]) for
     panes. It stays a still poster for reduced-motion and Save-Data visitors until they
     press play, pauses when scrolled away or the tab is hidden, and pauses while the
     page's own player dialog (data-scrim-yield-to) is open. */
(function () {
	'use strict';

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

	Scrim.providers.youtube = {
		/* Background-style player: muted, no controls, loops. */
		create: function (mount, id, opts) {
			opts = opts || {};
			var em = emitter(), player = null, ready = false, muted = true, wantPlay = !!opts.autoplay;
			var ctl = {
				on: em.on,
				play: function () { wantPlay = true; if (ready) player.playVideo(); },
				pause: function () { wantPlay = false; if (ready) player.pauseVideo(); },
				mute: function () { muted = true; if (ready) player.mute(); },
				unmute: function () { muted = false; if (ready) { player.unMute(); player.setVolume(100); } },
				isMuted: function () { return muted; },
				time: function () { return ready ? player.getCurrentTime() || 0 : 0; },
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
						autoplay: wantPlay ? 1 : 0, mute: 1, controls: 0, disablekb: 1, fs: 0, rel: 0,
						playsinline: 1, iv_load_policy: 3, cc_load_policy: 0, modestbranding: 1,
						origin: window.location.origin
					},
					events: {
						onReady: function () {
							ready = true;
							var f = player.getIframe();
							f.setAttribute('tabindex', '-1');
							f.setAttribute('aria-hidden', 'true');
							f.title = opts.title || 'Background video';
							player.mute();
							if (wantPlay) player.playVideo();
							em.emit('ready');
						},
						onStateChange: function (e) {
							if (e.data === YT.PlayerState.PLAYING) em.emit('playing');
							else if (e.data === YT.PlayerState.PAUSED) em.emit('paused');
							else if (e.data === YT.PlayerState.ENDED) {
								em.emit('ended');
								if (opts.loop !== false && wantPlay) { player.seekTo(0, true); player.playVideo(); }
							}
						},
						onError: function (e) { em.emit('error', e && e.data); }
					}
				});
			}, function (err) { em.emit('error', err); });
			return ctl;
		}
	};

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
		if (!provider || !id || !mount) return;

		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var saveData = navigator.connection && navigator.connection.saveData;
		var auto = !reduce && !saveData;
		var ctl = null, userPaused = !auto, visible = true, yielded = false;
		var info = { video_id: id, video_title: (hero.getAttribute('data-title') || '').slice(0, 100), section: 'hero' };

		hero.classList.add('is-js');
		Scrim.heroes.push({ el: hero, player: function () { return ctl; } });
		if (!auto) hero.classList.add('is-still');

		function ensure() {
			if (ctl) return ctl;
			ctl = provider.create(mount, id, { autoplay: false, loop: true, title: hero.getAttribute('data-title') });
			ctl.on('playing', function () { hero.classList.add('is-playing'); hero.classList.remove('is-still'); sync(); });
			ctl.on('paused', function () { sync(); });
			ctl.on('error', function () { hero.classList.add('is-failed'); hero.classList.remove('is-playing'); sync(); });
			return ctl;
		}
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

		if ('IntersectionObserver' in window) {
			new IntersectionObserver(function (es) {
				visible = es[es.length - 1].isIntersecting;
				apply();
			}, { threshold: 0.15 }).observe(hero);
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
