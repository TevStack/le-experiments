# LE Experiments traffic simulator

The simulator sends real browser visitors to a **staging** site and checks that LE Experiments splits, shows and counts them correctly. It's never needed on a live site, and it isn't included in the plugin zip.

## What it checks

| Check | What passes |
|---|---|
| Assignment | Visitors who accept cookies are switched to a `?lex=` URL that matches their cookie, and `gclid` is kept. Visitors who reject get the clean URL and no `le_x_` cookies. |
| Rendering | The page shows exactly the sections in that visitor's combination and none of the others. This is checked by Elementor element id. |
| Stickiness | A returning visitor gets the same combination again. |
| Even split | Every combination gets a fair share of visitors (within 3 standard deviations). |
| Tracking | The plugin's records match what the visitors did: visitors and conversions per combination, phone taps, form starts, devices and traffic sources. |
| Caching | It prints the cache headers for the clean URL and a `?lex=` URL, so you can confirm Pressable caches them separately. |

Each visitor gets a device (mobile or desktop) and a traffic source (Google Ads `gclid`, Google organic, social `fbclid` or direct). It then accepts or rejects the LE Consent banner, and may scroll, click into a form or tap the phone number. Some visitors convert, more often on any option you give a lift.

## Set-up (once)

1. **Staging site.** Use a copy of the client site with Elementor, Elementor Pro and LE Consent, and LE Experiments installed. Make sure search engines are blocked. **Turn off outgoing email** (for example with a mail-blocking plugin), because the simulator submits real forms.
2. **Testing mode.** In the staging site go to *Experiments → Settings → Testing mode*, tick "This is a staging or test site" and click **Turn on for 24 hours**. Copy the **testing key** it shows; the simulator asks for it. The test routes only answer requests that send this key, and testing mode switches itself off after 24 hours (or click "Turn off now"). wp-admin shows a warning while it's on. If you can edit `wp-config.php`, `define( 'LE_X_TESTING', 'a-random-key-of-20-plus-characters' );` does the same without the time limit.
3. **Staging password prompt.** If the staging site asks for a username and password before it loads (Basic Authentication, as on localeyesdevelopment.co.uk), have those to hand: the simulator's browsers need them too. This prompt is also why WordPress Application Passwords don't work there, so the simulator uses the testing key instead.
4. **Excluded IPs.** Make sure the machine running the simulator isn't on the plugin's excluded IP list. The simulator stops if it is.
5. **Install.** In Codespaces or anywhere with Node 18+:
   ```bash
   cd tools/simulate
   npm install
   npx playwright install --with-deps chromium
   ```

## Quickest way: a Codespace

Open a Codespace on this repo (**Code → Codespaces → Create codespace on main**). It installs the simulator and its browser by itself, which takes a few minutes the first time. Then in the terminal:

```bash
cd tools/simulate
./run.sh --visitors 30 --concurrency 2 --reset
```

The first time, it asks for the staging address, the staging password prompt's username and password (press Enter to skip if there isn't one) and the testing key, then the experiment id. It keeps the site details in `tools/simulate/.sim-site`, which is never committed, and asks for the experiment id each run. Any other option below can be added after `./run.sh`.

## Run it

Create and **start** an experiment on the staging page first. Its id is in the results page URL (`&id=4`).

**A/A check.** With no lifts, the plugin shouldn't find a winner:
```bash
node simulate.mjs --site https://staging.example.co.uk --exp 4 \
  --key "the-testing-key" --site-auth "staginguser:stagingpass" \
  --visitors 150 --reset
```

**Planted winner.** Header form B converts 40% better, so the results should find it:
```bash
node simulate.mjs --site https://staging.example.co.uk --exp 4 \
  --key "the-testing-key" --site-auth "staginguser:stagingpass" \
  --visitors 600 --base 0.1 --lift "Header form:B=1.4" --reset --backdate 30
```
`--backdate 30` spreads the recorded visitors over the last 30 days. That lets you check the 28-day rule, the charts and the Apply button straight away. Run it after the checks, because it rewrites dates.

**Settings to cover.** Repeat the run with LE Consent's *after consent* setting on "From their next page view", and with the consent mode on "Test everyone". The simulator adapts to both.

`--headed` lets you watch the browsers. `--help` lists every option (consent rate, device mix, traffic sources, how often people scroll, start forms and tap the phone).

## Reading the result

At the end the simulator prints:
- a table per combination of **what visitors did** against **what the plugin recorded**
- any problems, grouped and counted
- the cache headers
- a PASS/FAIL list

It exits with code 0 when everything passes, so it can run in CI later. The full report, including every visitor, is saved as `sim-report-<time>.json`.

**Common failures:**
- **"Banner not found":** LE Consent isn't active, or its banner is hidden on that page.
- **"Form submission did not get a successful response":** usually a captcha, a required field the simulator doesn't fill in, or failing mail. Switch the goal to a thank-you page, or turn off the captcha on staging.
- **Visitors recorded lower than sent:** check the excluded IPs and the "Don't count logged-in users" setting, and that nothing (security plugin, firewall) blocks `/wp-json/le-x/v1/e`.
- **Rendering problems on the `?lex=` URL only:** the page cache may be serving the clean page for `?lex=` URLs. Check the cache headers it prints.

Keep `--concurrency` low (the default is 4) on shared hosting, so the host's firewall doesn't treat the run as an attack.

## Afterwards

- In the experiment, end or delete it. A testing-mode reset clears recorded visitors too.
- Remove `LE_X_TESTING` from `wp-config.php`.
- Delete `tools/simulate/.sim-site` in the Codespace, which holds the saved key and staging password.
- Delete the simulated form entries and emails.
