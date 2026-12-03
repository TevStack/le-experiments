# LE Experiments

In-house A/B and multivariate testing for Local Eyes client sites, replacing Nelio A/B Testing ($9–49 per site per month). Results stay in the site's own database, and there's no traffic cap.

## How it works

- **One page, swappable slots.** You pick the sections of a page to test (the slots) and build options for each one in the page builder. The plugin makes every combination. The rest of the page stays one page, so normal edits reach every visitor.
- **Options are saved sections.** In Elementor each option is a template, opened from the plugin with **Edit in Elementor**. An existing section's option starts as a copy of it. A new slot's option starts blank, and its option A is "off", meaning the section isn't shown.
- **Cache-safe.** Each combination has its own URL, `?lex=ID:COMBO` (for example `?lex=14:1-0-1`), so Pressable caches each one separately.
  - The clean URL is always the original page, and its canonical tag points there.
  - A small script at the top of `<head>` gives a consenting visitor a combination. It keeps that combination in a cookie and switches the URL with `location.replace` before the page paints. `gclid` and `utm_*` are kept.
- **Consent.** By default only visitors who accept LE Consent's *analytics* category are tested. Everyone else sees the original page and is only counted anonymously, as a page view, so the plugin can work out what share of visitors consented. When someone accepts on the page, they either switch into the test straight away or from their next page view (set in *Settings*).
- **Each slot is judged on its own, using every visitor.** That's what makes testing three slots together about as quick as one A/B test, rather than three.
- **Winner rules.** **Apply** unlocks only when all of these pass:
  - 28 days
  - 100 conversions in every option
  - a 95% chance the option beats the original

  All three can be changed in *Settings*. Applying writes the winner into the page through Elementor's document API. A revision is saved first, the slot's other templates are moved to the bin, and the other slots keep testing.
- **Edits during a test.**
  - Every save of a page under test is logged on its timeline, with the sections that changed. Those edits apply to every combination automatically.
  - Editing one of a slot's options, including the original section on the page, restarts that slot's count. The other slots keep counting.
  - Title, slug and SEO title/description changes (Yoast, Rank Math, AIOSEO) are logged too.

## What's measured

Each counted visitor gets one row per experiment holding:

- a random id
- the combination they saw
- device and traffic source
- new or returning
- page views and engaged time
- whether they scrolled three-quarters of the page, started a form or tapped a phone link
- whether and when they converted, and the conversion value

There are no names, IPs or form contents.

**Goals:**
- **Form submitted**, recorded on the server. Supports Elementor Pro forms (so LE Lead Capture too), Contact Form 7, Gravity Forms and WPForms. Other forms are caught in the browser.
- **Phone link tapped.**
- **Button clicked**, by CSS selector.
- **Page reached.**
- **WooCommerce order placed**, with its value.

**Results:**
- **Overview:**
  - extra conversions a month, and £ once you add a value per conversion
  - plain-English findings
  - every slot's uplift with its likely range (90%) and chance
  - a check for whether two slots work against each other
  - every combination's numbers
  - the timeline of edits
  - a map of the page showing where the slots are
- **Each slot:**
  - running conversion rate over time, with edits marked on the chart
  - chance by day, with lines at 95% and the minimum days
  - uplift range
  - visitors per day
  - funnel and secondary metrics: phone taps, form starts, completion, scroll, bounce, engaged time
  - device, source and new/returning segments
  - daily data
- **CSV export** of every counted visitor.

**Hand-offs:**
- Microsoft Clarity custom tags: `lex_ID` plus one per slot.
- A GA4 `experience_impression` event with `exp_variant_string = LEX-ID-COMBO`.

## Install on a client site

1. Upload the zip under *Plugins → Add New → Upload*, then activate it. LE Consent should already be active.
2. Go to *Experiments → Settings*. Add the Local Eyes office IP and the client's IP to the excluded list.
3. Go to *Experiments → New experiment*. Pick the page, tick the slots, build the options, choose the goal, run the traffic check and start.
4. Preview any combination with the links on step 6 or on the results page. Logged-in users are never counted.

## Plugin updates

These work the same way as LE Consent: Plugin Update Checker (bundled in `lib/`) pulls new versions from GitHub releases.

- Bump **both** the `Version:` header and `LE_X_VERSION` in `le-experiments.php`, then push to `main`. The release workflow builds `le-experiments.zip` and publishes a `vX.Y.Z` release.
- The repo is private. Add a read-only fine-grained token as the `LE_X_UPDATE_TOKEN` Actions secret, and the release zip carries it. Defining `LE_X_UPDATE_TOKEN` in `wp-config.php` also works.
- Different repo? Define `LE_X_UPDATE_REPO`.

## Testing on staging

`tools/simulate` sends real browser visitors to a staging site. It checks that they are split evenly, see the right sections and are tracked correctly, and it can backdate the results so the 28-day rule can be tested straight away. It needs testing mode switched on in the staging site (*Experiments → Settings → Testing mode*, 24 hours at a time, or `LE_X_TESTING` in `wp-config.php`), and works behind a staging password prompt. See `tools/simulate/README.md`. The tool isn't included in the plugin zip.

## For developers

**Page builders.** Builders are adapters (`LE_X_Builder`).
- Elementor ships first.
- Register another builder on `le_experiments_register_builders` with `LE_X_Builders::register( new My_Adapter() )`. It needs to provide:
  - an outline of the page's top-level sections
  - an option made from a section, or a blank one
  - rendering: swap or insert options for a request's combination
  - writing the winner back into the page
- Beaver Builder (saved rows) and Gutenberg (synced patterns) are next.

**Filters and actions:**
- `le_experiments_capability` (default `manage_options`)
- `le_experiments_client_ip`
- `le_experiments_update_repo`
- `le_experiments_purge_cache`: an action fired when a page starts or stops serving variants. Batcache is cleared automatically.

**Tables:** `{prefix}le_x_experiments`, `le_x_slots`, `le_x_options`, `le_x_visitors`, `le_x_log`.

**Statistics.**
- Two-proportion normal approximation for the chance an option beats the original.
- Log rate-ratio interval for the likely range.
- `LE_X_Stats::build()` takes plain arrays, so it can be tested without a database.

## Known limits (v0.1)

- Elementor only, for now.
- Slots and options can't be added or removed once a test has started. Option content can still be edited, which restarts that slot's count.
- One open experiment per page.
- The "form" goal counts any form on the site, including a newsletter sign-up. Choosing which form counts is planned.
- WhatConverts call attribution isn't in yet. Phone link taps stand in for calls.
- Requires PHP 7.4+ and WordPress 6.2+.
