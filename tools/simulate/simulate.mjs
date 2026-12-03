#!/usr/bin/env node
/**
 * LE Experiments traffic simulator — staging sites only.
 *
 * Sends real browser visitors (Chromium via Playwright) to a page with a
 * running experiment. Each one gets a device, a traffic source, accepts or
 * rejects cookies on the LE Consent banner, scrolls, starts forms, taps the
 * phone number and sometimes converts (more often on options you give a
 * lift to). Along the way it checks:
 *
 *   1. Assignment   consenting visitors are switched to a ?lex= URL whose
 *                   combination matches their cookie; everyone else sees the
 *                   clean URL with no LE Experiments cookies
 *   2. Rendering    the page shows exactly the sections that combination
 *                   should show, and none of the others
 *   3. Stickiness   returning visitors get the same combination again
 *   4. Split        combinations are shared out evenly
 *   5. Tracking     what the plugin recorded matches what the visitors did:
 *                   visitors and conversions per combination, devices,
 *                   sources, phone taps, form starts, scrolls
 *
 * Needs testing mode on in the staging site (Experiments → Settings → Testing
 * mode, 24 hours) and the testing key it shows.
 *
 * Usage:
 *   npm install && npx playwright install chromium
 *   node simulate.mjs --site https://staging.example.co.uk --exp 4 \
 *     --key "the-testing-key" --site-auth "staginguser:stagingpass" \
 *     --visitors 200 --lift "Header form:B=1.3,Proof bar:B=1.1" --reset
 *
 * Run with --help for every option.
 */

import { chromium, devices } from 'playwright';
import { writeFileSync } from 'node:fs';

/* ------------------------------------------------------------------ options */

const HELP = `
Options
  --site URL            Staging site root (required)
  --exp ID              Experiment id, from its results page URL (required)
  --key KEY             The testing key (Experiments → Settings → Testing mode on the staging site)
  --site-auth USER:PASS The staging server's own password prompt (Basic Authentication), if it has one
  --user / --app-pass   Instead of --key: a WordPress admin and Application Password
                        (only works when the server has no Basic Authentication)
  --visitors N          Visitors to send (default 120)
  --concurrency N       Browsers at once (default 4; keep it modest on shared hosting)
  --consent R           Share who accept cookies, 0–1 (default 0.7)
  --mobile R            Share on mobile, 0–1 (default 0.69)
  --sources LIST        Traffic mix (default ads=0.55,organic=0.25,direct=0.15,social=0.05)
  --base R              Conversion rate of the all-original page (default 0.08)
  --lift LIST           Make options convert better or worse, e.g. "Header form:B=1.3,CTA bar:B=0.9"
                        (slot by name or number from 1). Leave out for an A/A-style run.
  --returning R         Share of consenting visitors who come back for a second visit (default 0.1)
  --scroll R            Share who scroll to the bottom (default 0.45)
  --start R             Share who click into a form without sending it (default 0.15)
  --tel R               Share who tap the phone number (default 0.05)
  --reset               Clear the experiment's recorded visitors before starting
  --backdate DAYS       Afterwards, spread recorded visitors over the last DAYS days
                        (lets you check the 28-day rule and the charts straight away)
  --headed              Show the browsers
  --out FILE            Report file (default sim-report-<time>.json)
`;

function args(argv) {
	const o = {};
	for (let i = 2; i < argv.length; i++) {
		const a = argv[i];
		if (!a.startsWith('--')) continue;
		const key = a.slice(2);
		const next = argv[i + 1];
		if (next === undefined || next.startsWith('--')) {
			o[key] = true;
		} else {
			o[key] = next;
			i++;
		}
	}
	return o;
}

const A = args(process.argv);
if (A.help || !A.site || !A.exp || (!A.key && !(A.user && A['app-pass']))) {
	console.log(HELP);
	process.exit(A.help ? 0 : 1);
}

const SITE = (/^https?:\/\//i.test(String(A.site)) ? String(A.site) : `https://${A.site}`).replace(/\/+$/, '');
const EXP = Number(A.exp);
const SITE_AUTH = A['site-auth'] ? String(A['site-auth']) : '';
const SITE_CRED = SITE_AUTH ? { username: SITE_AUTH.split(':')[0], password: SITE_AUTH.split(':').slice(1).join(':') } : null;
const HEADERS = { 'Content-Type': 'application/json' };
if (A.key) HEADERS['X-LE-X-Test-Key'] = String(A.key);
if (SITE_AUTH) HEADERS.Authorization = 'Basic ' + Buffer.from(SITE_AUTH).toString('base64');
else if (A.user && A['app-pass']) HEADERS.Authorization = 'Basic ' + Buffer.from(`${A.user}:${String(A['app-pass']).replace(/\s+/g, '')}`).toString('base64');
const N = Number(A.visitors || 120);
const CONC = Math.max(1, Number(A.concurrency || 4));
const P = {
	consent: Number(A.consent ?? 0.7),
	mobile: Number(A.mobile ?? 0.69),
	base: Number(A.base ?? 0.08),
	returning: Number(A.returning ?? 0.1),
	scroll: Number(A.scroll ?? 0.45),
	start: Number(A.start ?? 0.15),
	tel: Number(A.tel ?? 0.05),
};
const SOURCES = parseWeights(A.sources || 'ads=0.55,organic=0.25,direct=0.15,social=0.05');

const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
const MOBILE_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

function parseWeights(s) {
	return s.split(',').map((p) => {
		const [k, v] = p.split('=');
		return [k.trim(), Number(v)];
	});
}

function pick(weights) {
	const total = weights.reduce((a, [, w]) => a + w, 0);
	let r = Math.random() * total;
	for (const [k, w] of weights) {
		if ((r -= w) <= 0) return k;
	}
	return weights[weights.length - 1][0];
}

const chance = (p) => Math.random() < p;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/* ------------------------------------------------------------------ API */

async function api(path, method = 'GET', body) {
	// The timestamp makes every read a new address, so a page cache in front
	// of the site can't hand back an old answer (Batcache did exactly that).
	const res = await fetch(`${SITE}/?rest_route=/le-x/v1/test/${EXP}${path}&_=${Date.now()}`, {
		method,
		headers: { ...HEADERS, 'Cache-Control': 'no-cache', Pragma: 'no-cache' },
		body: body ? JSON.stringify(body) : undefined,
	});
	const text = await res.text();
	if (!res.ok) {
		throw new Error(`${method} test${path} → ${res.status}: ${text.slice(0, 300)}\n` +
			(res.status === 401 && !SITE_AUTH ? 'The server asked for a password: add --site-auth USER:PASS for the staging password prompt.\n' : '') +
			'Check testing mode is on (Experiments → Settings → Testing mode; it switches off after 24 hours), the key matches, and the plugin is v0.1.3 or later.');
	}
	return JSON.parse(text);
}

/* ------------------------------------------------------------------ lifts */

function parseLift(info) {
	const lift = {}; // "slotIndex:optionIdx" → multiplier
	if (!A.lift) return lift;
	for (const part of String(A.lift).split(',')) {
		const m = part.trim().match(/^(.+):([A-Za-z])=([\d.]+)$/);
		if (!m) throw new Error(`Couldn't read --lift "${part}". Use "Slot name:B=1.3".`);
		const [, slotRef, letter, mult] = m;
		let si = /^\d+$/.test(slotRef) ? Number(slotRef) - 1 : info.slots.findIndex((s) => s.label.toLowerCase() === slotRef.trim().toLowerCase());
		if (si < 0 || !info.slots[si]) throw new Error(`No slot called "${slotRef}". Slots: ${info.slots.map((s) => s.label).join(', ')}`);
		lift[`${si}:${letter.toUpperCase().charCodeAt(0) - 65}`] = Number(mult);
	}
	return lift;
}

function rateFor(parts, lift) {
	let r = P.base;
	parts.forEach((p, i) => {
		r *= lift[`${i}:${p}`] || 1;
	});
	return Math.min(0.95, r);
}

/* ------------------------------------------------------------------ one visitor */

async function visit(n, browser, info, lift, state) {
	const device = chance(P.mobile) ? 'm' : 'd';
	const source = pick(SOURCES);
	const consent = chance(P.consent);
	const rec = { n, device, source, consent, combo: null, converted: false, tel: false, started: false, scrolled: false, returned: false, issues: [] };
	const issue = (msg) => rec.issues.push(msg);

	const context = await browser.newContext({
		...(device === 'm'
			? { ...devices['Pixel 7'], userAgent: MOBILE_UA }
			: { viewport: { width: 1366, height: 768 }, userAgent: DESKTOP_UA }),
		...(SITE_CRED ? { httpCredentials: SITE_CRED } : {}),
	});
	// Real visitors aren't automated browsers; the plugin ignores those.
	await context.addInitScript(() => {
		Object.defineProperty(Navigator.prototype, 'webdriver', { get: () => false });
	});
	const page = await context.newPage();
	page.on('pageerror', (e) => issue(`JS error on page: ${e.message}`));
	// Every tracking beacon, with the status the site answered.
	rec.beacons = {};
	const beaconSeen = (status) => {
		rec.beacons[status] = (rec.beacons[status] || 0) + 1;
	};
	page.on('response', (r) => {
		if (r.url().includes('/le-x/v1/e') || r.url().includes('le-x%2Fv1%2Fe')) {
			// While testing mode is on the plugin says what it did with each message.
			const what = r.headers()['x-le-x'];
			beaconSeen(what ? `${r.status()} ${what}` : String(r.status()));
		}
	});
	page.on('requestfailed', (r) => {
		if (r.url().includes('/le-x/v1/e') || r.url().includes('le-x%2Fv1%2Fe')) beaconSeen(`failed: ${r.failure()?.errorText || '?'}`);
	});

	let landing = new URL(info.url);
	let referer;
	if (source === 'ads') landing.searchParams.set('gclid', `sim-${n}-${Date.now()}`);
	if (source === 'social') landing.searchParams.set('fbclid', `sim-${n}`);
	if (source === 'organic') referer = 'https://www.google.com/';
	landing = landing.toString();

	try {
		const first = await page.goto(landing, { referer, waitUntil: 'load', timeout: 45000 });
		rec.status = first ? first.status() : null;

		// The host's bot check ("Checking your browser…") answers 403 with a
		// challenge page that reloads into the real one. Real browsers pass it
		// without noticing; give the simulated one time to do the same.
		const challenged = async () => /checking your browser|just a moment|verifying you are human/i.test(await page.title().catch(() => ''));
		if (await challenged()) {
			rec.challenged = true;
			const passed = await page
				.waitForFunction(() => !/checking your browser|just a moment|verifying you are human/i.test(document.title), null, { timeout: 30000 })
				.then(() => true)
				.catch(() => false);
			if (passed) {
				await page.waitForLoadState('load').catch(() => {});
			} else {
				rec.blocked = true;
				throw new Error('Stuck on the host\'s bot check ("Checking your browser…") for 30s');
			}
		} else if (first && first.status() >= 400) {
			issue(`The page answered ${first.status()} (${await page.title().catch(() => '')})`);
		}
		if (first && !rec.challenged && !state.cacheHeaders.clean && !new URL(page.url()).searchParams.get('lex')) {
			state.cacheHeaders.clean = cacheHeaders(first.headers());
		}

		// Cookie banner. Only a visible button counts: some themes print the
		// banner twice, or hide a copy for another screen size.
		const btn = page
			.locator(`#le-consent [data-lec-action="${consent ? 'accept' : 'reject'}"]`)
			.locator('visible=true')
			.first();
		try {
			await btn.waitFor({ state: 'visible', timeout: 12000 });
			await btn.click();
		} catch {
			if (info.consent.mode !== 'exempt') {
				const banners = await page.locator('#le-consent').count().catch(() => 0);
				issue(
					banners
						? 'LE Consent banner is on the page but its button never became visible'
						: `LE Consent banner not on the page (title: "${await page.title().catch(() => '')}")`
				);
			}
		}

		const counted = consent || info.consent.mode === 'exempt';
		if (counted) {
			if (info.consent.after_consent === 'reload' || info.consent.mode === 'exempt') {
				await page.waitForURL(/[?&]lex=/, { timeout: 10000 }).catch(() => issue('Accepted, but the page did not switch to a ?lex= URL'));
			} else {
				// "From the next page view": go round again.
				await page.goto(landing, { referer, waitUntil: 'load' });
				await page.waitForURL(/[?&]lex=/, { timeout: 10000 }).catch(() => issue('Second view did not switch to a ?lex= URL'));
			}
			await page.waitForLoadState('load');
		} else {
			await sleep(600);
		}

		// 1. Assignment.
		const url = new URL(page.url());
		const lex = url.searchParams.get('lex');
		const cookies = await context.cookies();
		const ck = Object.fromEntries(cookies.map((c) => [c.name, decodeURIComponent(c.value)]));
		const comboCookie = ck[`le_x_${EXP}`] || null;

		if (counted) {
			if (!lex) issue('No ?lex= in the URL after consenting');
			else if (!lex.startsWith(`${EXP}:`)) issue(`?lex= is for another experiment: ${lex}`);
			else if (lex.split(':')[1] !== comboCookie) issue(`URL combination ${lex} doesn't match the cookie ${comboCookie}`);
			if (source === 'ads' && !url.searchParams.get('gclid')) issue('gclid was lost in the switch');
			if (!/^[a-f0-9]{16}$/.test(ck.le_x_vid || '')) issue('No visitor id cookie');
			rec.combo = comboCookie;
			if (n <= 2 && !state.cacheHeaders.lex) {
				const r = await page.request.get(page.url());
				state.cacheHeaders.lex = cacheHeaders(r.headers());
			}
		} else {
			if (lex) issue(`Rejected cookies but was sent to ${lex}`);
			const ours = Object.keys(ck).filter((k) => k.startsWith('le_x_'));
			if (ours.length) issue(`Rejected cookies but got: ${ours.join(', ')}`);
		}

		// 2. Rendering. The plugin leaves a note at the end of the page (while
		// testing mode is on) saying what the server rendered.
		rec.server = await readDebug(page);
		const parts = rec.combo ? rec.combo.split('-').map(Number) : info.slots.map(() => 0);
		const before = rec.issues.length;
		for (const [i, slot] of info.slots.entries()) {
			if (slot.status !== 'testing') continue;
			for (const opt of slot.options) {
				const want = opt.idx === parts[i];
				for (const id of opt.ids) {
					const has = (await page.locator(`[data-id="${id}"]`).count()) > 0;
					if (want && !has) issue(`${slot.label}: option ${letter(opt.idx)} should show but section #${id} is missing`);
					if (!want && has) issue(`${slot.label}: option ${letter(opt.idx)} is showing but shouldn't (#${id})`);
				}
			}
		}

		if (rec.issues.length > before) {
			const d = rec.server;
			if (!d) issue('Server note: none on the page (testing mode off, or the page came from a cache made before 0.1.4)');
			else {
				const swaps = (d.render || []).flatMap((r) => r.swaps || [{ result: r.why }]);
				issue(
					`Server note: combo ${d.combo ?? 'none'}, Elementor filter ${d.filter}, element cache ${d.cache}, ` +
						`${swaps.map((x) => (x.slot ? `${x.slot}: ${x.result}` : x.result)).join('; ') || 'no swaps'}`
				);
			}
		}

		// Behaviour.
		if (chance(P.scroll)) {
			await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
			await sleep(400);
			rec.scrolled = true;
		}
		if (chance(P.start)) {
			const field = page.locator('form input[type=text], form input[type=email], form input[type=tel], form textarea').first();
			if (await field.count()) {
				await field.focus().catch(() => {});
				rec.started = true;
			}
		}
		if (chance(P.tel)) {
			if (await tapPhone(page)) rec.tel = true;
		}

		// Conversion, more likely for lifted options.
		if (chance(rateFor(parts, lift))) {
			const ok = await convert(page, info, issue);
			if (ok) {
				rec.converted = true;
				if (info.goal.type === 'form') rec.started = true;
				if (info.goal.type === 'tel') rec.tel = true;
			}
		}

		await sleep(800 + Math.random() * 1500);

		// 3. Stickiness: a returning visit should land on the same combination.
		if (counted && rec.combo && chance(P.returning)) {
			await page.goto(new URL(info.url).toString(), { waitUntil: 'load' });
			await page.waitForURL(/[?&]lex=/, { timeout: 10000 }).catch(() => {});
			const again = new URL(page.url()).searchParams.get('lex');
			if (again !== `${EXP}:${rec.combo}`) issue(`Returning visit got ${again}, first visit had ${EXP}:${rec.combo}`);
			rec.returned = true;
		}

		// Leaving the page sends engaged time.
		if (rec.issues.length && state.shots < 6) {
			state.shots++;
			await page.screenshot({ path: `sim-shot-${n}.png` }).catch(() => {});
			rec.shot = `sim-shot-${n}.png`;
		}
		await page.goto('about:blank').catch(() => {});
		await sleep(600);
	} catch (e) {
		issue(`Visit failed: ${e.message.split('\n')[0]}`);
	} finally {
		if (rec.issues.length && !rec.shot && state.shots < 6) {
			state.shots++;
			await page.screenshot({ path: `sim-shot-${n}.png`, fullPage: false }).catch(() => {});
			rec.shot = `sim-shot-${n}.png`;
		}
		await context.close();
	}
	return rec;
}

const letter = (i) => String.fromCharCode(65 + i);

async function readDebug(page) {
	const html = await page.content().catch(() => '');
	const m = html.match(/<!-- le-x-debug (\{.*?\}) -->/);
	if (!m) return null;
	try {
		return JSON.parse(m[1].replace(/- -/g, '--'));
	} catch {
		return null;
	}
}

function cacheHeaders(h) {
	return Object.fromEntries(Object.entries(h).filter(([k]) => /cache|age|batcache|nananana|x-ac|cf-/i.test(k)));
}

async function tapPhone(page) {
	const tel = page.locator('a[href^="tel:"]').first();
	if (!(await tel.count())) return false;
	// Count the tap without the browser trying to open a phone app.
	await page.evaluate(() => document.addEventListener('click', (e) => {
		if (e.target.closest && e.target.closest('a[href^="tel:"]')) e.preventDefault();
	}));
	await tel.scrollIntoViewIfNeeded().catch(() => {});
	await tel.click({ timeout: 5000 }).catch(() => {});
	await sleep(300);
	return true;
}

async function convert(page, info, issue) {
	const goal = info.goal;
	if (goal.type === 'tel') {
		return tapPhone(page);
	}
	if (goal.type === 'click') {
		const el = page.locator(goal.selector).first();
		if (!(await el.count())) {
			issue(`Goal button "${goal.selector}" not found`);
			return false;
		}
		await el.click({ timeout: 5000 }).catch(() => {});
		await sleep(400);
		return true;
	}
	if (goal.type === 'page') {
		await page.goto(goal.url, { waitUntil: 'load' });
		await sleep(600);
		return true;
	}
	if (goal.type === 'form') {
		const form = page.locator('form.elementor-form, form.wpcf7-form, form[id^="gform_"], form.wpforms-form, form').first();
		if (!(await form.count())) {
			issue('No form on the page to submit');
			return false;
		}
		const fill = async (sel, val) => {
			for (const f of await form.locator(sel).all()) {
				if (await f.isVisible().catch(() => false)) await f.fill(val).catch(() => {});
			}
		};
		await fill('input[type=text]', 'Simulated Visitor');
		await fill('input[type=email]', `sim+${Date.now()}@example.com`);
		await fill('input[type=tel]', '01234 567890');
		await fill('textarea', 'LE Experiments simulator test submission. Please ignore.');
		for (const c of await form.locator('input[type=checkbox][required]').all()) await c.check().catch(() => {});
		const sent = page.waitForResponse((r) => /admin-ajax\.php|wp-json|feedback|gf_/i.test(r.url()) && r.request().method() === 'POST', { timeout: 15000 }).catch(() => null);
		await form.locator('button[type=submit], input[type=submit]').first().click({ timeout: 5000 }).catch(() => {});
		const res = await sent;
		if (!res || !res.ok()) {
			issue('Form submission got no reply, or an error reply from the server');
			return false;
		}
		// Elementor (and others) can reply 200 while rejecting the form: read what it said.
		let body = null;
		try {
			body = await res.json();
		} catch { /* not JSON: CF7/Gravity reply differently */ }
		if (body && body.success === false) {
			const msg = body.data && (body.data.message || (body.data.errors && Object.values(body.data.errors).join(' / ')));
			issue(`The form plugin rejected the submission: ${msg || 'no reason given'}`);
			return false;
		}
		if (body && body.status && /validation_failed|spam|mail_failed|aborted/.test(body.status)) {
			issue(`Contact Form 7 rejected the submission: ${body.status}`);
			return false;
		}
		await sleep(800);
		return true;
	}
	issue(`Goal type "${goal.type}" isn't simulated`);
	return false;
}

/* ------------------------------------------------------------------ run */

async function main() {
	let info = await api('');
	console.log(`\nLE Experiments simulator · experiment #${EXP} · ${info.url}`);
	console.log(`Status ${info.status} · goal ${info.goal.type} · consent ${info.consent.mode}/${info.consent.after_consent} · ${info.slots.map((s) => `${s.label} (${s.options.length})`).join(', ')}`);
	if (info.status !== 'running') throw new Error('The experiment must be running. Start it first.');
	if (info.excluded.ip_listed) throw new Error(`This machine's IP (${info.excluded.your_ip}) is on the excluded list, so nothing would be counted.`);
	const lift = parseLift(info);

	if (A.reset) {
		await api('/reset', 'POST');
		console.log('Recorded visitors cleared.');
		info = await api('');
	}
	const before = summarise(info.recorded);

	const browser = await chromium.launch({ headless: !A.headed });
	const state = { cacheHeaders: {}, shots: 0 };
	const results = [];
	let next = 1;
	const started = Date.now();
	const worker = async () => {
		while (next <= N) {
			const n = next++;
			const r = await visit(n, browser, info, lift, state);
			results.push(r);
			const line = `  ${results.length}/${N} visitors · ${results.filter((x) => x.issues.length).length} with issues`;
			if (process.stdout.isTTY) process.stdout.write(`\r${line}   `);
			else if (results.length % 20 === 0 || results.length === N) console.log(line);
		}
	};
	await Promise.all(Array.from({ length: CONC }, worker));
	await browser.close();
	console.log(`\n  Done in ${Math.round((Date.now() - started) / 1000)}s. Waiting for the last beacons…`);
	await sleep(4000);

	const after = (await api('')).recorded;
	const report = compare(info, results, before, summarise(after), after, state);

	if (A.backdate) {
		const b = await api('/backdate', 'POST', { days: Number(A.backdate) });
		console.log(`\nSpread ${b.visitors} recorded visitors over the last ${b.days} days. Open the results page to see the charts.`);
	}

	const out = A.out || `sim-report-${new Date().toISOString().replace(/[:.]/g, '-')}.json`;
	writeFileSync(out, JSON.stringify({ options: { ...A, 'app-pass': A['app-pass'] && '***', key: A.key && '***', 'site-auth': A['site-auth'] && '***' }, report, visitors: results }, null, 2));
	console.log(`\nFull report: ${out}`);
	process.exit(report.pass ? 0 : 2);
}

function summarise(recorded) {
	const s = { combos: {}, devices: {}, sources: {}, uncounted: recorded.uncounted || 0 };
	for (const c of recorded.combos) {
		s.combos[c.combo] = { visitors: +c.visitors, conversions: +c.conversions, tel: +c.tel, form_started: +c.form_started, scrolled: +c.scrolled };
	}
	for (const d of recorded.devices) s.devices[d.k] = +d.n;
	for (const d of recorded.sources) s.sources[d.k] = +d.n;
	return s;
}

const delta = (after, before, key) => (after?.[key] || 0) - (before?.[key] || 0);

function compare(info, results, before, after, raw, state) {
	const checks = [];
	const check = (name, ok, detail) => checks.push({ check: name, result: ok ? 'PASS' : 'FAIL', detail });
	const counted = results.filter((r) => r.combo);
	const rejected = results.filter((r) => !r.consent && info.consent.mode !== 'exempt');

	// Per-visitor problems.
	const withIssues = results.filter((r) => r.issues.length);
	const tally = {};
	withIssues.forEach((r) => r.issues.forEach((i) => (tally[i.replace(/#\w+|\d{4,}|sim-\S+/g, '…')] = (tally[i.replace(/#\w+|\d{4,}|sim-\S+/g, '…')] || 0) + 1)));
	check('Assignment and rendering for every visitor', withIssues.length === 0, withIssues.length ? `${withIssues.length} visitors had problems (see below)` : `${results.length} visitors checked`);

	// Expected per combination.
	const exp = {};
	for (const r of counted) {
		exp[r.combo] = exp[r.combo] || { visitors: 0, conversions: 0, tel: 0, started: 0, scrolled: 0 };
		exp[r.combo].visitors++;
		exp[r.combo].conversions += r.converted ? 1 : 0;
		exp[r.combo].tel += r.tel ? 1 : 0;
		exp[r.combo].started += r.started ? 1 : 0;
		exp[r.combo].scrolled += r.scrolled ? 1 : 0;
	}
	const allCombos = [...new Set([...Object.keys(exp), ...Object.keys(after.combos)])].sort();
	const rows = allCombos.map((c) => {
		const e = exp[c] || { visitors: 0, conversions: 0, tel: 0, started: 0, scrolled: 0 };
		const a = after.combos[c];
		const b = before.combos[c];
		return {
			combination: c.split('-').map((p, i) => (info.slots[i]?.options.length > 1 ? `${info.slots[i].label} ${letter(+p)}` : null)).filter(Boolean).join(' · '),
			'visitors sent': e.visitors,
			'visitors recorded': delta(a, b, 'visitors'),
			'conversions made': e.conversions,
			'conversions recorded': delta(a, b, 'conversions'),
			'phone taps made': e.tel,
			'phone taps recorded': delta(a, b, 'tel'),
			'form starts made': e.started,
			'form starts recorded': delta(a, b, 'form_started'),
		};
	});
	console.log('\nPer combination: what the visitors did vs what the plugin recorded');
	console.table(rows);

	const vOk = rows.every((r) => r['visitors sent'] === r['visitors recorded']);
	check('Visitors recorded = consenting visitors sent', vOk, `${rows.reduce((a, r) => a + r['visitors recorded'], 0)} recorded / ${counted.length} sent`);
	const cOk = rows.every((r) => r['conversions made'] === r['conversions recorded']);
	check('Conversions recorded = conversions made', cOk, `${rows.reduce((a, r) => a + r['conversions recorded'], 0)} recorded / ${counted.filter((r) => r.converted).length} made`);
	const tOk = rows.every((r) => r['phone taps recorded'] >= r['phone taps made']);
	check('Phone taps recorded', tOk, `${rows.reduce((a, r) => a + r['phone taps recorded'], 0)} recorded / ${counted.filter((r) => r.tel).length} made`);
	const sOk = rows.every((r) => r['form starts recorded'] >= r['form starts made']);
	check('Form starts recorded', sOk, 'recorded can be higher: filling in the form counts as a start');

	// Rejected visitors leave no visitor rows, only anonymous page views.
	const uncounted = after.uncounted - before.uncounted;
	check('Visitors who rejected cookies were not counted', vOk, `${rejected.length} rejected · ${uncounted} anonymous page views recorded (every first view before consent counts here too)`);

	// Devices and sources.
	const devExp = { m: 0, d: 0 };
	const srcExp = {};
	counted.forEach((r) => {
		devExp[r.device]++;
		srcExp[r.source] = (srcExp[r.source] || 0) + 1;
	});
	const devRec = { m: (after.devices.m || 0) - (before.devices.m || 0), d: (after.devices.d || 0) - (before.devices.d || 0) + ((after.devices.t || 0) - (before.devices.t || 0)) };
	check('Devices recorded correctly', devRec.m === devExp.m && devRec.d === devExp.d, `mobile ${devRec.m}/${devExp.m}, desktop ${devRec.d}/${devExp.d}`);
	const srcLines = Object.keys(srcExp).map((k) => `${k} ${(after.sources[k] || 0) - (before.sources[k] || 0)}/${srcExp[k]}`);
	check('Traffic sources recorded correctly', Object.keys(srcExp).every((k) => (after.sources[k] || 0) - (before.sources[k] || 0) === srcExp[k]), srcLines.join(', '));

	// Even split: every combination within 3 standard deviations of its fair share.
	const combos = info.shape.reduce((a, n) => a * n, 1);
	const fair = counted.length / combos;
	const worst = Math.max(...rows.map((r) => Math.abs(r['visitors sent'] - fair) / Math.sqrt(Math.max(fair, 1))));
	check('Combinations shared out evenly', counted.length < combos * 5 || worst < 3, counted.length < combos * 5 ? `too few visitors to judge (${counted.length} across ${combos})` : `fair share ${fair.toFixed(1)} each, furthest off ${worst.toFixed(1)} sd`);

	// Returning visitors.
	const ret = results.filter((r) => r.returned);
	check('Returning visitors kept their combination', !ret.some((r) => r.issues.some((i) => i.startsWith('Returning'))), `${ret.length} returning visits checked`);

	if (Object.keys(tally).length) {
		console.log('\nProblems seen (count × problem):');
		Object.entries(tally).sort((a, b) => b[1] - a[1]).forEach(([k, v]) => console.log(`  ${String(v).padStart(4)} × ${k}`));
	}

	const ch = results.filter((r) => r.challenged).length;
	const blocked = results.filter((r) => r.blocked).length;
	if (ch) {
		console.log(`\nHost bot check ("Checking your browser…"): ${ch} of ${results.length} visitors were challenged, ${blocked} never got through.`);
		if (blocked) console.log('   Those visitors are lost before the plugin runs. Try --concurrency 1, or ask Pressable to relax bot protection on staging.');
	}

	const beacons = {};
	results.forEach((r) => Object.entries(r.beacons || {}).forEach(([k, v]) => (beacons[k] = (beacons[k] || 0) + v)));
	console.log('\nTracking messages sent by the browsers (what the site answered × count):');
	if (!Object.keys(beacons).length) console.log('   none seen at all');
	Object.entries(beacons)
		.sort((a, b) => b[1] - a[1])
		.forEach(([k, v]) => console.log(`  ${String(v).padStart(4)} × ${k}`));
	if (Object.keys(beacons).some((k) => !/^20[04]( recorded)?$/.test(k) && !k.startsWith('failed'))) {
		console.log('   "dropped: …" says why the plugin ignored a message. 401/403: staging password or firewall. 404: REST API blocked.');
	}
	if (Object.keys(beacons).some((k) => k === '204')) {
		console.log('   Plain 204s with no reason: testing mode is off, so the plugin is not saying what it did.');
	}

	const notes = results.filter((r) => r.issues.length && r.server).slice(0, 3);
	if (notes.length) {
		console.log('\nWhat the server said it rendered (first few visitors with problems):');
		notes.forEach((r) => console.log(`  #${r.n} ${r.combo || 'no combo'}:`, JSON.stringify(r.server)));
	}
	const shots = results.filter((r) => r.shot).map((r) => r.shot);
	if (shots.length) console.log(`\nScreenshots of visitors with problems: ${shots.join(', ')}`);

	console.log('\nCache headers (check the clean URL and the ?lex= URL are cached separately):');
	console.log('  clean:', JSON.stringify(state.cacheHeaders.clean || {}));
	console.log('  ?lex=:', JSON.stringify(state.cacheHeaders.lex || {}));

	console.log('\nChecks');
	console.table(checks);
	const pass = checks.every((c) => c.result === 'PASS');
	console.log(pass ? '\nAll checks passed.' : '\nSome checks failed. See above and the report file.');
	return { pass, checks, rows, problems: tally, beacons, cacheHeaders: state.cacheHeaders };
}

main().catch((e) => {
	console.error('\n' + e.message);
	process.exit(1);
});
