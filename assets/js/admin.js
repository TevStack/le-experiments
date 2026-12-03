/*!
 * LE Experiments admin: confirmations, wizard helpers, traffic check, £ impact.
 */
(function () {
	'use strict';

	var $ = function (sel, root) { return (root || document).querySelector(sel); };
	var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
	var fmt = function (n) { return Math.round(n).toLocaleString('en-GB'); };

	// Confirm before destructive or live-changing actions.
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('[data-lex-confirm]');
		if (a && !window.confirm(a.getAttribute('data-lex-confirm'))) {
			e.preventDefault();
		}
		var off = e.target.closest && e.target.closest('.lex-btn--disabled');
		if (off) {
			e.preventDefault();
		}
	});

	// Settings: copy the testing key.
	document.addEventListener('click', function (e) {
		var btn = e.target.closest && e.target.closest('[data-lex-copy]');
		if (!btn) {
			return;
		}
		var field = $('[data-lex-key]');
		field.select();
		var done = function () { btn.textContent = 'Copied'; };
		if (navigator.clipboard) {
			navigator.clipboard.writeText(field.value).then(done, function () { document.execCommand('copy'); done(); });
		} else {
			document.execCommand('copy');
			done();
		}
	});

	// Step 2: highlight picked sections and new slots, keep a count.
	var slots = $('[data-lex-slots]');
	if (slots) {
		var update = function () {
			var n = 0;
			$$('.lex-section', slots).forEach(function (row) {
				var on = $('input', row).checked;
				row.classList.toggle('is-on', on);
				n += on ? 1 : 0;
			});
			$$('[data-lex-gap]', slots).forEach(function (gap) {
				var on = $('input[type=checkbox]', gap).checked;
				gap.classList.toggle('is-on', on);
				n += on ? 1 : 0;
			});
			var out = $('[data-lex-slot-count]', slots);
			if (out) {
				out.textContent = n === 1 ? '1 slot selected' : n + ' slots selected';
			}
		};
		slots.addEventListener('change', update);
		update();
	}

	// Step 4: only show the field the chosen goal needs.
	var goalFields = $$('[data-lex-goal-field]');
	if (goalFields.length) {
		var showGoal = function () {
			var picked = $('input[name=goal_type]:checked');
			goalFields.forEach(function (f) {
				f.hidden = !picked || f.getAttribute('data-lex-goal-field') !== picked.value;
			});
		};
		document.addEventListener('change', function (e) {
			if (e.target.name === 'goal_type') {
				showGoal();
			}
		});
		showGoal();
	}

	// Step 5: traffic check.
	var traffic = $('[data-lex-traffic]');
	if (traffic) {
		var shape = [];
		try {
			shape = JSON.parse(traffic.getAttribute('data-shape')) || [];
		} catch (x) { /* none */ }
		var input = function (k) { return $('[data-lex-in="' + k + '"]', traffic); };
		var out = function (k, v) {
			var el = $('[data-lex-out="' + k + '"]', traffic);
			if (el) {
				el.textContent = v;
			}
		};
		var calc = function () {
			var cr = +input('cr').value / 100;
			var up = +input('up').value / 100;
			var tr = +input('tr').value;
			var cs = +input('cs').value / 100;
			out('cr', (cr * 100).toFixed(1) + '%');
			out('up', Math.round(up * 100) + '%');
			out('tr', fmt(tr));
			out('cs', Math.round(cs * 100) + '%');
			var p2 = Math.min(cr * (1 + up), 0.99);
			var z = 1.96 + 0.8416;
			var n = Math.ceil(z * z * (cr * (1 - cr) + p2 * (1 - p2)) / Math.pow(p2 - cr, 2));
			var week = Math.max(1, tr * cs);
			var per = (shape.length ? shape : [2]).map(function (k) { return Math.ceil(n * k / week); });
			var all = Math.max.apply(null, [4].concat(per));
			var seq = per.reduce(function (a, b) { return a + Math.max(4, b); }, 0);
			var slots = shape.length || 1;
			out('label', slots > 1 ? 'All ' + slots + ' slots at once' : 'Time to a reliable result');
			out('all', (all > 104 ? '104+' : all) + ' weeks');
			out('seq', slots > 1 ? 'One after another: ' + (seq > 104 ? '104+' : seq) + ' weeks' : '');
			out('need', fmt(n) + ' visitors per option · about ' + fmt(week) + ' counted a week');
			var v = $('[data-lex-out="verdict"]', traffic);
			v.className = all <= 8 ? 'is-good' : (all <= 16 ? 'is-warn' : 'is-bad');
			v.textContent = all <= 8
				? 'Worth testing. A result is likely within two months.'
				: (all <= 16 ? 'Borderline. Test a bolder change, or fewer slots.' : 'Too slow as set. Remove a slot, test a busier page, or look for a bigger change.');
		};
		traffic.addEventListener('input', calc);
		calc();
	}

	// Results overview: turn extra conversions into money, remembered per experiment.
	var impact = $('[data-lex-impact]');
	if (impact) {
		var extra = +impact.getAttribute('data-extra') || 0;
		var key = 'lex_value_' + impact.getAttribute('data-exp');
		var field = $('[data-lex-value]', impact);
		var money = function () {
			var v = parseFloat(field.value);
			var m = $('[data-lex-money]', impact);
			var y = $('[data-lex-money-year]', impact);
			if (v > 0) {
				m.textContent = '£' + fmt(extra * v) + ' a month';
				y.textContent = 'About £' + fmt(extra * v * 12) + ' a year if every leader holds.';
			}
			try {
				window.localStorage.setItem(key, field.value);
			} catch (x) { /* private mode */ }
		};
		try {
			field.value = window.localStorage.getItem(key) || '';
		} catch (x) { /* private mode */ }
		field.addEventListener('input', money);
		if (field.value) {
			money();
		}
	}
})();
