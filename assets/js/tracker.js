/*!
 * LE Experiments — visitor tracking.
 * Runs only for visitors who consented (or when consent mode is "exempt") and
 * only for experiments the visitor has been given a combination for. Sends
 * small beacons; the server keeps one row per visitor per experiment.
 */
(function () {
	'use strict';

	var C = window.leXConfig;
	if (!C || !C.ok) {
		return;
	}

	var url = new URL(location.href);
	var lex = url.searchParams.get('lex') || '';
	var onPage = C.page === null ? null : C.exps[C.page];
	var started = Date.now();
	var visible = document.visibilityState === 'visible' ? Date.now() : 0;
	var engaged = 0;
	var ran = false;

	function device() {
		var w = window.innerWidth || document.documentElement.clientWidth;
		if (w < 768 || /Mobi|Android.*Mobile|iPhone/i.test(navigator.userAgent)) {
			return 'm';
		}
		return w <= 1024 && ('ontouchstart' in window) ? 't' : 'd';
	}

	function returning() {
		var first = +(C.ck('le_x_first') || 0);
		return first && (Date.now() / 1000 - first) > 1800 ? 1 : 0;
	}

	function send(e, type, extra) {
		var body = {
			e: e.id,
			c: C.combo(e),
			v: C.vid(),
			t: type,
			d: device(),
			s: C.ck('le_x_src') || 'direct',
			r: returning()
		};
		for (var k in extra || {}) {
			body[k] = extra[k];
		}
		var data = JSON.stringify(body);
		try {
			if (navigator.sendBeacon && navigator.sendBeacon(C.rest, new Blob([data], { type: 'application/json' }))) {
				return;
			}
		} catch (x) { /* fall through */ }
		try {
			fetch(C.rest, { method: 'POST', body: data, keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' } });
		} catch (x) { /* nothing else to try */ }
	}

	function run() {
		if (!C.ok()) {
			return;
		}

		// Experiments this visitor is in.
		var mine = C.exps.filter(function (e) {
			return !!C.combo(e);
		});
		if (!mine.length || ran) {
			return;
		}
		ran = true;

		var isTestPage = onPage && C.combo(onPage) && lex === onPage.id + ':' + C.combo(onPage);

		mine.forEach(function (e) {
			if (isTestPage && e === onPage) {
				send(e, 'view');
				tag(e);
			} else {
				send(e, 'pv');
			}
			if (e.goal.type === 'page' && e.goal.url && matchesPage(e.goal.url)) {
				send(e, 'goal', { g: 'page' });
			}
		});

		// Phone taps, button clicks.
		document.addEventListener('click', function (ev) {
			var t = ev.target && ev.target.closest ? ev.target : null;
			if (!t) {
				return;
			}
			var tel = t.closest('a[href^="tel:"]');
			mine.forEach(function (e) {
				if (tel) {
					send(e, 'tel');
					if (e.goal.type === 'tel') {
						send(e, 'goal', { g: 'tel' });
					}
				}
				if (e.goal.type === 'click' && e.goal.selector) {
					try {
						if (t.closest(e.goal.selector)) {
							send(e, 'goal', { g: 'click' });
						}
					} catch (x) { /* bad selector */ }
				}
			});
		}, true);

		// First interaction with any form on the page.
		var startedForm = false;
		document.addEventListener('focusin', function (ev) {
			if (startedForm || !ev.target || !ev.target.closest || !ev.target.closest('form')) {
				return;
			}
			startedForm = true;
			mine.forEach(function (e) {
				send(e, 'start');
			});
		});

		// Forms the server can't see (not Elementor Pro, CF7, Gravity or WPForms).
		document.addEventListener('submit', function (ev) {
			var f = ev.target;
			if (!f || !f.matches || f.matches('.elementor-form, .wpcf7-form, [id^="gform_"], .wpforms-form, .woocommerce-checkout, [role="search"], .search-form')) {
				return;
			}
			mine.forEach(function (e) {
				if (e.goal.type === 'form') {
					send(e, 'goal', { g: 'form' });
				}
			});
		}, true);

		if (!isTestPage) {
			return;
		}

		// Scrolled three-quarters of the test page.
		var scrolled = false;
		window.addEventListener('scroll', function () {
			if (scrolled) {
				return;
			}
			var doc = document.documentElement;
			var depth = (window.scrollY + window.innerHeight) / Math.max(doc.scrollHeight, 1);
			if (depth >= 0.75) {
				scrolled = true;
				send(onPage, 'scroll');
			}
		}, { passive: true });

		// Engaged time: only while the tab is visible.
		document.addEventListener('visibilitychange', function () {
			if (document.visibilityState === 'visible') {
				visible = Date.now();
			} else {
				if (visible) {
					engaged += Date.now() - visible;
					visible = 0;
				}
				flushTime();
			}
		});
		window.addEventListener('pagehide', flushTime);
	}

	var timeSent = 0;
	function flushTime() {
		if (!onPage) {
			return;
		}
		var total = engaged + (visible ? Date.now() - visible : 0);
		var secs = Math.round((total - timeSent) / 1000);
		if (secs >= 1) {
			timeSent = total;
			send(onPage, 'time', { g: Math.min(secs, 1800) });
		}
	}

	function matchesPage(goalUrl) {
		try {
			var g = new URL(goalUrl, location.origin);
			return g.pathname.replace(/\/$/, '') === location.pathname.replace(/\/$/, '');
		} catch (x) {
			return location.href.indexOf(goalUrl) > -1;
		}
	}

	// Hand the variant to Clarity and GA4 so recordings and reports can be split by it.
	function tag(e) {
		var combo = C.combo(e);
		var parts = combo.split('-');
		if (C.clarity) {
			window.clarity = window.clarity || function () {
				(window.clarity.q = window.clarity.q || []).push(arguments);
			};
			window.clarity('set', 'lex_' + e.id, combo);
			parts.forEach(function (p, i) {
				if (e.shape[i] > 1) {
					window.clarity('set', 'lex_' + e.id + '_' + (e.slots[i] || 'slot' + (i + 1)), String.fromCharCode(65 + (+p)));
				}
			});
		}
		if (C.ga4) {
			window.dataLayer = window.dataLayer || [];
			window.dataLayer.push({ event: 'experience_impression', exp_variant_string: 'LEX-' + e.id + '-' + combo });
			if (typeof window.gtag === 'function') {
				window.gtag('event', 'experience_impression', { exp_variant_string: 'LEX-' + e.id + '-' + combo });
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', run);
	} else {
		run();
	}
	// Visitors who consent on this page (and stay on it) start counting now.
	document.addEventListener('le-consent:change', function () {
		if (C.ok() && C.afterConsent !== 'reload') {
			run();
		}
	});
})();
