# Build State — Simple Performance for WordPress

**Single source of truth for build progress AND the step-by-step implementation
plan.** Every build session MUST update this file as its final action (see "Update
protocol" below). Read this first before starting any step. This file inlines the
condensed version of each build step so progress and plan travel together in one
top-level document. (The original full-detail per-step specs that once lived in
`docs/build-steps/` and the `IMPLEMENTATION_PLAN.md` blueprint were removed after
Phase 1 shipped — the condensed steps below plus the dated decisions log are now
the authoritative record.)

- **Branch:** `main` (2.26.0 — security hardening audit + reverse-proxy header UI setting); prior `main` (2.25.0 — WordPress 7.2 random-content redirects off by default); prior `main` (2.24.0 — CSP policy builder pre-fills providers one at a time, Pinterest added, gap check covers analytics); prior `main` (2.23.0 — CSP discovery probe: scheme-source suppression removed, report-only window auto-opens, lapsed collection noticed); prior `main` (2.22.0 — admin Command Palette removal toggle); prior `claude/sync-time-scan-531776` (2.21.1 — file-integrity scan at MainWP sync time; refused verifications write nothing); prior `main` (2.21.0 — MainWP bridge file-monitor actions + cross-site consensus verification); prior `main` (2.20.0 — verified file baseline: package/wordpress.org/manual verification); prior `main` (2.19.0 — update-aware file monitor + block-scoped .htaccess integrity); prior `main` (2.18.0 — hardening notice capability gate + dismiss/snooze); prior `main` (2.17.0 — file-integrity false-positive fix + actionable hardening notice); prior `main` (2.16.0 — smart file integrity alerts); prior `claude/quirky-hawking-33r1gr` (2.15.0 — Step 18, server abstraction / nginx); prior `claude/serene-meitner-bybf11` (2.14.0 — Step 19, font-loader carry-over); prior `claude/nifty-hypatia-0x78ub` (2.13.0 — Step 17, CSP collection blind spots); prior `claude/funny-lamport-589dr7` (2.12.2 logged-out dashicons dependency fix); prior `claude/modest-mayer-6rm967` (2.11.0 LiteSpeed compatibility); prior `main` (font-weight fix merged from
  `claude/plugin-font-weight-issues-2xfjms`; prior work on
  `claude/missing-security-headers-x8gyp9`,
  `claude/simple-performance-wordpress-plugin-6qbso2` / Step 10 on
  `claude/feature-parity-quick-toggles-sf64kt`)
- **Plugin version target:** 2.26.0
- **Last updated:** 2026-12-28
- **Overall status:** ✅ Security hardening audit + reverse-proxy header UI setting (2.26.0 — full codebase security audit patched SSRF in the Google Fonts scanner, untrusted Host/X-Forwarded-* handling in CSP report URLs and HTTPS detection, missing MainWP settings capability checks, unsanitized internal settings payloads, unguarded option/capability cleaner prefixes, unvalidated `OPTIMIZE TABLE` identifiers, subdirectory `.htaccess` rewrite prefixes, encoded/array author-enumeration bypasses, reflected CSP report CORS origins, and loopback TLS fallback; added `hardening.trust_forwarded_headers` + `hardening.trusted_proxy_hosts` with Hardening tab UI controls so Cloudflare/QUIC.cloud sites can opt in without PHP filters; 326 PHPUnit (1050 assertions, 22 new security tests), 55 Jest, build clean, `.pot` regenerated, 2.26.0 ZIP packaged); ✅ WordPress 7.2 random-content redirects off by default (2.25.0 — 7.2 sends `/random/`, and `?random` on the home page or any archive, through the main query and 302s to a randomly selected post. Core pairs that redirect with `nocache_headers()`, so on the target stack it is a page-cache miss plus a fresh query on every hit — and a redirect that did get cached would hand every visitor the same "random" post. New `core.disable_random_content`, default **on**, closes it through core's own `wp_enable_random_content_redirect` filter; one filter covers the redirect, the selection query and rule generation, because `WP_Rewrite::random_rewrite_rules()` is gated on that same filter, so no second filter is attached. The toggle sits on the **Core** tab rather than the requested REST API tab because 7.2 ships no REST route for this — verified against 7.2 core source, see the Step 0 entry in the decisions log. 303 PHPUnit (6 new in `tests/Random_Content_Test.php`), 54 Jest, phpcs at the HEAD baseline on touched files, build clean, .pot 639 → 641 entries; **live QA complete on test.onedog.solutions (WP 7.2, PHP 8.3.37, LiteSpeed) — the 302 fired before the update and 200s after with no settings write at all, so D1's merge path is observed rather than inferred; the opt-out brings the 302 and its `no-store`/`noindex` headers straight back; `wp rewrite flush` cleared 8 stale `/random/` rules and left the root .htaccess byte-identical; `Tested up to` now reads 7.2. Live QA also falsified one claim in the code comment — stale rules are not harmless, they serve each archive with the `/random/` URL as its own canonical until a flush, and the copy + changelog now say to re-save permalinks. The LiteSpeed cache branch stays unverified: no page cache is active on that site**); ✅ CSP provider-level pre-fill (2.24.0 — the builder's two all-in-one pre-fill buttons became one provider picker over a single catalog in `src/lib/csp-bundles.js`: Google Analytics / Tag Manager, Google Maps, Microsoft Clarity, Meta Pixel, LinkedIn Insight, Pinterest (new), ad conversion tracking (the DoubleClick / Google Ads / mgln / agkn hosts that used to ride along with the pixel), Stripe, PayPal, reCAPTCHA and Google Fonts are ticked individually, so a Stripe-only shop no longer receives PayPal's hosts and a site with no ad campaigns no longer receives attribution hosts. The same catalog feeds the missing-origin gap check, so a policy already allowing one Clarity or GA origin is warned about the other directives that provider needs; bundles whose hosts overlap (`www.google.com` is both the reCAPTCHA iframe and a Maps embed) declare a `signal` list of their own distinctive origins, so a map-only site is not accused of running a captcha it does not run. Applying a selection is still one explicit click, with an origin count and a warning when the choice would exceed `CSP_MAX_TOKENS`. 101 Jest (9 new across the bundle suite and the panel render test), CspPolicyCard lint 67 → 55 with zero errors on added lines, build clean, `.pot` 619 → 639 entries (the committed file was still 2.22.0-tagged); **live QA complete on test.onedog.solutions, where it caught one real defect — `origin_already_allowed()` recognised a wildcard only in its bare `*.host` form, so `https://*.stripe.com` and `https://*.clarity.ms` let a violation through for a host the policy already allowed; fixed and pinned by 2 new PHPUnit tests, 297 green**); ✅ CSP discovery probe (2.23.0 — CSP detection was structurally dead on every install running the recommended policy, found live on test.onedog.solutions and traced to three stacked faults. (1) The recommended policy carries `https:` in script-src, connect-src, frame-src, img-src, style-src and font-src — widened by `e57a635` to stop reCAPTCHA breakage — so Stripe, analytics, Google Fonts and the site's own assets are permitted by construction and the browser has nothing to report. (2) `origin_already_allowed()` treated a bare `https:` scheme source as covering every https origin, so even a report that arrived was discarded — verified by reflection: `js.stripe.com`, `googletagmanager.com`, `google-analytics.com`, the site's own host, `inline`, and a deliberate `evil.example.invalid` were all dropped for six directives. (3) The window lapsed silently (`csp_collect_until` 0, no `report-uri`, endpoint 403) and the violations panel rendered nothing when not collecting, so a dead log looked like a clean one. New `csp_discovery_mode` (default on) sends a narrowed probe — scheme sources, bare `*`, `unsafe-inline`, `unsafe-eval` stripped, `'self'`/hosts/wildcards/hashes kept, emptied directives emitted as `'none'` so `default-src` cannot cover them invisibly — in the report-only header while a window is open; under enforcement the enforcing header stays byte-identical and the probe rides alongside as a second report-only header, so `report-uri` appears once and a violation is never recorded twice. The saved policy is never rewritten. The scheme-source branch is gone (a blanket default is not an admin action, so a report under it is information); switching CSP on in Report-Only opens a 24-hour window automatically and a lapsed window now produces an admin notice and an explicit empty state in the panel; "for 7 days" added to the window control. 295 PHPUnit (6 new in `Csp_Header_Emission_Test`, 4 in `Csp_Collection_Test`, 2 flipped in `Csp_Report_Collection_Test`), build clean; **live QA complete on test.onedog.solutions**); ✅ Admin Command Palette removal (2.22.0 — new opt-in `core.disable_command_palette` toggle removes the Ctrl/Cmd+K Command Palette and its ~40 block-editor scripts from classic admin screens on WordPress 6.9+: `SPFW_Module_Core::remove_command_palette()` runs on `admin_init`, unhooks `wp_enqueue_command_palette_assets` (and the alternate `wp_enqueue_command_palette` name) from `admin_enqueue_scripts`, and attaches a `PHP_INT_MAX` dequeue fallback for `wp-core-commands`/`wp-commands`; block-editor screens (post/site editor, widgets, customize) are skipped because `wp-core-commands` is not an editor dependency; dequeue-not-deregister contract preserved; Aggressive/Locked Down presets enable it; new `tests/Command_Palette_Test.php` (9 tests) plus bootstrap stubs for `is_admin`/`remove_action`/`get_current_screen`; 285 PHPUnit, 47 Jest, build, .pot 616; **live QA complete on test.onedog.solutions**); ✅ Sync-time file scan (2.21.1 — MainWP Child's `mainwp_site_sync_others_data` filter runs the cron's scan (alerts included) when the dashboard extension 1.6.2+ flags the sync, and returns the review state plus per-plugin fingerprints from one pass over the disk; a scan under 5 min old is reused; nothing scanned with the monitor off; `verify_files()` re-hashes into an unpersisted plan and stores only on success, so a refusal leaves `spfw_file_monitor_snapshot` byte-identical; 276 PHPUnit, 47 Jest; **not deployed, live QA owed with extension 1.6.2**); ✅ MainWP file-monitor bridge + cross-site comparison (2.21.0 — the bridge gains `scan_files`, `verify_files` (source `mainwp`), `plugin_fingerprints`, `plugin_files` and `verify_consensus` (source `consensus`, refuses unless this site's own fingerprint and version match the majority's and ≥ 2 other sites agree), all `manage_options`-gated; `get_settings` adds `root_hardening_status` and `file_monitor`; REST and bridge share `SPFW_Rest_Settings::file_monitor_state()`; 268 PHPUnit, 47 Jest; **live QA owed with dashboard extension 1.6.0**); ✅ Minimum PHP raised to 8.1 (2.20.1 — PR #9 brought up to date with `main`: plugin header, `readme.txt`, `composer.json` `require.php`, `phpcs.xml.dist` `testVersion`, and both CI matrices now agree on 8.1; turns the long-red `PHPUnit Tests (8.0)` leg into an 8.1 leg; no plugin code changed); ✅ Verified file baseline (2.20.0 — the baseline only moves when something verifies the files: the update package WordPress unpacked (fingerprinted on `upgrader_source_selection`, compared on `upgrader_process_complete`; covers premium plugins), wordpress.org checksums, or an admin's Mark as verified (signature-checked, records user/time); Scan now no longer accepts; version-only changes are an "update could not be verified" email once per version; each change emailed once; new Review panel on the Hardening tab; 258 PHPUnit, 47 Jest; **live QA complete on test.onedog.solutions**); ✅ Update-aware file monitor + block-scoped `.htaccess` integrity (2.19.0 — the late "NOT ON WHITELIST" emails after plugin updates were a confirmed bug: a single `Plugin_Upgrader::upgrade()` (WordPress auto-updates, MainWP vulnerability fixes) passes `plugin` singular to `upgrader_process_complete` and the handler read only bulk `plugins`, so the baseline was never rebuilt and the next twice-daily scan emailed the update up to 12 h later; handler now reads all three shapes incl. installs via `plugin_info()`, `deleted_plugin` drops entries, and the snapshot records plugin versions so a scan attributes any version-changed plugin's files to an update however it was applied; first scan with no baseline is silent; inert uploads stubs ignored; whitelist label dropped from email. The uploads `.htaccess` "modified" notice is now judged on our own BEGIN/END block, so another tool's rules beside ours read `ok`, and write/Restore/remove touch only our block; 252 PHPUnit, 45 Jest, build, .pot 595, ZIP; **live QA complete on test.onedog.solutions; field confirmation owed on sanantoniopetsalive.org, whose actual `uploads/.htaccess` has not been seen**); ✅ Hardening notice admin-only + dismissible (2.18.0 — the "a directory hardening file is missing or has been modified" notice rendered on every admin screen to every authenticated wp-admin user (no capability gate) and could never be dismissed, so a genuine foreign rewrite of `uploads/.htaccess` by another security plugin or the host nagged on every page load, forever; `maybe_show_notice()` is now gated on `manage_options` like every other SPFW notice (the `spfw_user_ini_reverted` branch included, and it no longer consumes the one-shot flag on a non-admin request), and the notice gains a nonce-protected POST Dismiss (admin-post.php, no-JS) that snoozes the current offender-set signature in its own non-autoloaded `spfw_hardening_notice_snoozed` option — 3-day default, filterable — until the set changes or the window lapses; notice copy now says another tool may legitimately manage the file; 14 new tests in `tests/Hardening_Notice_Test.php`, bootstrap gained admin-post stubs, `uninstall.php` drops the option, 235 PHPUnit green, phpcs on touched files at HEAD baseline, .pot 594 entries, 2.18.0 ZIP built; **live QA owed on laseraesthetics.org — dismiss behavior, re-arm on offender change, and a non-admin role no longer seeing it**); ✅ File-integrity false-positive fix + actionable hardening notice (2.17.0 — two root causes found live on test.onedog.solutions: (1) since WP 5.3 `insert_with_markers()` injects instruction comment lines inside the root marker block that `payload_root()` never emits, so `needs_resync('root')` was permanently true and `reconcile()` rewrote the root `.htaccess` on every admin request — green "re-synced" notice spam, an OpenLiteSpeed rule desync, and a self-check loopback + enforcement-probe storm; the extractor now strips the injected comments and a stale stored hash whose file still equals the current payload self-heals; (2) the 14,762-entry file-monitor snapshot lived inside the monolithic 2.4 MB `spfw_settings` option, so every `SPFW_Settings::update()` from any writer was a whole-option read-modify-write off a per-request cache and overlapping requests resurrected a stale baseline — the next scan re-reported the same diff including transient mid-deploy files that no longer existed; the snapshot now lives in its own non-autoloaded `spfw_file_monitor_snapshot` option, out of that race, with a version-gated migration in `SPFW_Settings::get()` and a lazy fallback in the accessor. The hardening notice now names every affected file and its state instead of only linking to the tab. **Live QA complete on test.onedog.solutions — root resync loop dead (`needs_resync('root')` false, `.htaccess` unchanged across 7 requests), snapshot moved to its own non-autoloaded option, `spfw_settings` 2,383,937 → 6,744 bytes. The first deploy hit a load-order fatal (`SPFW_Settings::get()` referencing `SPFW_Module_Hardening` before it is required); fixed and now guarded by `tests/Boot_Order_Test.php`, which reproduces the real require order in a subprocess**); ✅ Smart file integrity alerts (2.16.0 — the file monitor is now directory-aware to cut false-positive emails during legitimate plugin updates: `uploads/` is Strict Mode and emails any PHP change immediately, `plugins/` is Smart Mode and queues changes for a 15-minute debounce window, `upgrader_process_complete` rebuilds the sha256 baseline for an updated plugin and clears its queued alert, and disabling the monitor cancels any in-flight debounce; **live QA still owed — needs a real WP install to observe a scan-during-update race and the cron dispatch**); ✅ Step 18 (2.15.0 — the hardening subsystem no longer assumes a server that reads `.htaccess`: `SPFW_Server` detects what is in front of PHP, a strategy interface routes each target to the mechanism that server honors, nginx gets a `.user.ini` PHP guard for uploads plus a generated vhost snippet for everything else, config staleness and cache staleness are reported as the two separate clocks they are, and deleting `readme.html`/`license.txt` is a first-class alternative to blocking them; **nginx live QA still owed — no nginx host exists in this build environment**); ✅ Step 19 (2.14.0 — the font loader is domain-portable, the scan can finally see the fonts it already localized, derived LiteSpeed CSS is purged alongside the page cache, and a scan reports what each stage found; **live QA still owed**); ✅ Step 17 (2.13.0 — the default policy no longer blocks reCAPTCHA, and a Report-Only window can actually collect: admins are inside the test, reporting responses bypass the page cache, page coverage is tracked, and enforcing is gated on the evidence); ✅ Step 16 (2.12.3 — `wp-embed` gets the same dequeue-not-deregister treatment); ✅ Step 15 (2.12.2 — logged-out visitors no longer lose stylesheets that depend on dashicons); ✅ Step 14 (2.12.0 — OpenLiteSpeed restart cost reduced to one restart, staleness now reported); ✅ Step 13 (2.11.0 LiteSpeed Cache compatibility — whitelist authz fix, `blob:` in the default CSP, whitelist allow-canaries); ✅ Phase 1 complete (9/9); ✅ Step 10 (quick-toggle
  parity + WooCommerce tab) implemented; ✅ Google Fonts discovery
  reliability fix (branch `claude/google-fonts-discovery-plan-tjsdwr`); ✅
  Upgrade-compatibility probe and leftover cleanup removed (2.9.0); ✅
  Hardening-toggle write bug fixed + hardening options expanded (branch
  `claude/toggle-htaccess-plan-fsl3p0`); ✅ Content-Security-Policy header added
  with safety/exclusion options (branch `claude/state-md-missing-header-pbhit2`);
  ✅ Strict-Transport-Security (HSTS) header added, proxy-aware (branch
  `claude/missing-security-headers-x8gyp9`); ✅ CSP visual policy builder +
  live violation-report warnings (branch `claude/missing-security-headers-x8gyp9`);
  ✅ Localized-fonts wrong-weight bug fixed (variable-font block-identity dedupe,
  1.7.1, branch `claude/plugin-font-weight-issues-2xfjms`); ✅ Disable WP
  Sitemaps + Remove robots max-image-preview Core toggles added (absorbs two
  single-hook standalone plugins, 1.8.0, branch
  `claude/wp-sitemaps-robots-toggles-eaoris`, merged to `main`); ✅ CSP policy
  builder coverage gaps fixed (`worker-src` row added, `script-src-elem`/
  `style-src-elem` effective directives collapsed to their base row, 1.9.0,
  branch `claude/policy-builder-coverage-gaps-3dwztj`, merged to `main`); ✅
  XML-RPC disable toggle moved from Core to Hardening tab (PHP-filter default
  plus optional server-level `.htaccess` block) and Permissions-Policy
  save-revert bug fixed (2.0.2); ✅ Generic login errors `wp_login_errors`
  filter fixed to return a `WP_Error` object instead of a string, preventing
  fatal errors on customized login pages such as Divi + LoginPress (2.0.3); ✅
  CSP violation collection reworked into a time-boxed window with sampling,
  write coalescing, locking, flood resistance, and an Allow-confirms-and-clears
  UI (2.1.0, branch `claude/plugin-report-errors-a6pq5k`); ✅
  Beaver Builder settings-based font discovery removed (was causing fewer fonts
  to be discovered, 1.10.0); ✅ CSP violation
  reporting fixed behind QUIC.cloud/Cloudflare CDN (proxy-aware report-uri,
  no-store cache headers on report endpoint, connect-src auto-injection,
  CDN diagnostic UI hint, 1.11.0); ✅ ZIP packaging fix (root directory
  wrapper for WordPress overwrite detection, 1.11.1); ✅ Textarea multiline
  input fix (local-state + blur-commit pattern, 1.11.2); ✅ MainWP child-side
  bridge added (companion dashboard extension support, 1.12.0); ✅ Phase A
  speed & hardening gap-closure (block editor CSS removal, dashboard
  streamlining, disable app passwords, generic login errors, sitemap
  author-leak fix, font preloading, 1.13.0); ✅ Phase B .htaccess
  subsystem rework (FilesMatch fix, root target with marker_block mode,
  legacy hash migration, self-check safety net, 1.14.0); ✅ Phase C
  headers & performance toggles (COOP/CORP/X-Permitted-Cross-Domain-Policies,
  configurable Permissions-Policy, admin security headers, WP-Cron control,
  Speculation Rules control, disable site search, image size generation
  control, 1.15.0); ✅ Phase D operational maturity (CI/phpcs, settings
  export/import, configuration presets, 1.16.0); ✅ Phase E CSP
  script-src tightening (hash sources, strict-dynamic, inline script
  scanner, 2.0.0); ✅ Migration recursion hotfix (cache-before-migration
  ordering, PHPUnit regression test, AllowOverride FAQ, 2.0.1); ✅ Option
  Cleaner & Ghost Capability Cleaner ported (orphaned wp_options scanner,
  ghost capability stripper, on-demand REST endpoints, dedicated React tab,
  simple-performance/v1 namespace); ✅ Database cleanup & optimization
  module (scan/optimize revisions, drafts, trashed content, spam, transients,
  table fragmentation, WP-Cron scheduling, 2.2.0); ✅ CSP reporting
  diagnostics & origin-allowlist normalization (report-uri CORS fix,
  connect-src port handling, diagnostics panel, emitted-policy preview,
  Permissions-Policy allowlists, 2.3.0); ✅ PHP execution whitelist +
  file integrity monitor (whitelist-aware .htaccess RewriteRule payloads,
  sha256 snapshot scanner, twice-daily cron, email alerts, on-demand scan
  endpoint, CSP-style whitelist UI card, 2.4.0); ✅ Scan results list
  collapsed by default behind a "Show file list" expand button (2.5.0); ✅
  Root `.htaccess` self-check deferred off update/upload requests (2.6.0); ✅ `.htaccess`
  enforcement honesty — runtime verification of whether the vhost actually
  applies the file-protection rules, three-state integrity+enforcement badges,
  self-healing `reconcile()` of authored root-block drift, root Restore +
  import mapping fixes, and always-on XML-RPC PHP fallback (2.7.0); ✅ WooCommerce
  Add to Cart fix — the "non-store pages" toggle no longer dequeues the Add to
  Cart handler chain, store content is detected in blocks/shortcodes, and a
  `spfw_is_woo_page` filter covers page-builder layouts — plus CSP admin
  honesty (emitted header labelled with its real name and an enforcing badge,
  `frame-ancestors` stripped from report-only policies, unsaved-changes
  tracking) (2.8.0); ✅ OpenLiteSpeed-compatible mod_rewrite fallbacks added
  to root and deny-PHP .htaccess payloads, whitelist allow-then-deny chain
  fixed, and automatic reconciliation on upgrade (2.10.0)

## Shared project facts (true for every step)

- **Plugin name:** Simple Performance for WordPress
- **Text domain / slug:** `simple-performance-for-wordpress`
- **Prefix:** `spfw_` (functions/options), `SPFW_` (constants/classes)
- **Author:** Ryan Waterbury — One Dog Solutions (https://onedog.solutions/)
- **License:** GPL-3.0-or-later · **Min WP:** 6.0 · **Min PHP:** 8.1 (raised from 8.0 in 2.20.1)
- **Target stack:** OpenLiteSpeed + LiteSpeed Cache
- **Single option key:** `spfw_settings` (autoloaded, one serialized array — the
  only DB footprint; schema in Step 2 below)
- **Standards:** WordPress Coding Standards; escape on output, sanitize on input,
  nonce + `manage_options` capability check on every write, `ABSPATH` guard at the
  top of every PHP file, no direct DB access, no new tables/post-meta/transients
  (except the optional font-scan working cache in Step 8)
- **Admin UI (as of Step 5):** a single React app (`@wordpress/element` — no
  jQuery, no separate React dependency) built with `@wordpress/scripts` +
  Tailwind v4, matching the sister plugin
  `onedogsolutions/google-security-for-wordpress`'s architecture exactly. One
  REST endpoint (`spfw/v1/settings`) is the only persistence path — no PHP form
  views, no `admin-post.php` handler. `build/` is gitignored, produced by
  `npm run build`; `package-lock.json` **is** committed (pins transitive
  dependency versions — see the Step 5 deviation entry below for why this
  matters).

## Progress

| Step | Deliverable | Status | Commit |
|------|-------------|--------|--------|
| — | Architecture blueprint (`IMPLEMENTATION_PLAN.md`) | ✅ Done | 5f938f7 |
| — | Per-step build specs (`docs/build-steps/`) | ✅ Done | 5f938f7 |
| 1 | Bootstrap file | ✅ Done | 96d41e3 |
| 2 | Settings layer (`SPFW_Settings`) | ✅ Done | 1859f2f |
| 3 | Core loader + module interface | ✅ Done | 169c712 |
| 4 | Module 1 — core toggles | ✅ Done | 793acd0 |
| 5 | Admin skeleton (React + Tailwind v4 + REST) | ✅ Done | 26fefd7 |
| 6 | Module 2 — REST API controls | ✅ Done | 22f3b40 |
| 7 | Module 3 — directory hardening | ✅ Done | 2326c84 |
| 8 | Module 4 — Google Fonts localizer | ✅ Done | a294f3b |
| 9 | Uninstall cleanup | ✅ Done | 92afbf5 |
| 10 | Quick-toggle parity + WooCommerce tab + card UI | ✅ Done | (this commit) |
| 11 | Option Cleaner & Ghost Capability Cleaner | ✅ Done | (this commit) |
| 12 | Database Cleanup & Optimization Module | ✅ Done | (this commit) |
| 13 | LiteSpeed compatibility: whitelist authz fix, `blob:` CSP, allow-canaries | ✅ Done | 7615267 |
| 14 | OpenLiteSpeed restart cost: auto-allow, staleness reporting, no-op writes | ✅ Done | 685112b |
| 15 | Dashicons dequeue-not-deregister (logged-out stylesheet loss) | ✅ Done | 99ff0a5 |
| 16 | `wp-embed` dequeue-not-deregister (same defect, smaller radius) | ✅ Done | bed0b06 |
| 17 | CSP collection blind spots + default-policy widget breakage | ✅ Done | e57a635 |
| 18 | Server abstraction: nginx support, two staleness clocks | ✅ Done | (this commit) |
| 19 | Font-loader carry-over: CORS portability, purge scope, scan diagnostics, scan blindness | ✅ Done | 3e2ef41 |
| 20 | WordPress 7.2 random-content redirects off by default (2.25.0) | ✅ Done | (this commit) |
| 21 | Security hardening audit + reverse-proxy header UI setting (2.26.0) | ✅ Done | (this commit) |

Status legend: ⬜ Not started · 🟡 In progress · ✅ Done · ⚠️ Blocked

## Next action

**2.26.0 is code-complete, tested, packaged, and released.** The security audit fixes and
the new reverse-proxy header setting are on `main`, the `2.26.0` ZIP is built from the
packaging script, and the GitHub release is published. Static verification: 326 PHPUnit
tests (1050 assertions), 55 Jest tests, and a clean admin build.

Live QA on a real Cloudflare/QUIC.cloud reverse-proxy site is still owed: confirm the
Hardening toggle produces the right CSP report URL and HSTS detection after upgrading
from 2.25.0, and confirm enabling forwarded-header trust preserves the prior behavior.
The LiteSpeed cache branch from Step 20 remains unverified as recorded there. Older gates
for Step 18 nginx live QA and Step 19 font-loader live QA are still open too.

**2.15.1 raised the minimum PHP to 8.1 and should turn CI green for the first
time in weeks.** Confirm that on the next `main` run: the `PHPUnit Tests (8.0)`
leg is gone and `8.1 / 8.2 / 8.3` all pass. If a leg still fails it is a real
failure now, not the lock-resolution error. Nothing else in 2.15.1 changed —
no plugin code was touched.

**Step 18 shipped as 2.15.0 — nginx live QA is the remaining gate, and it is
the whole point.** Every claim this step makes about nginx is reasoned from
documentation: there is no nginx host in this build environment, and per the
Step 14/15 pattern that means unconfirmed, not true. The static suite is green
(206 PHPUnit, 45 Jest, `npm run build`, `php -l`, phpcs and `lint:js` at their
recorded totals) and the `.user.ini` guard's *behavior* is executed for real in
CI — a subprocess runs it as `auto_prepend_file` and asserts it refuses a
planted script, admits a whitelisted one, and ignores a script outside the tree.
What CI cannot do is run it under a FastCGI SAPI behind nginx, which is exactly
where it is meant to live.

On a real nginx + PHP-FPM WordPress install, in order:

1. **Nothing is written that nothing reads.** Enable all three hardening
   toggles. Confirm no `.htaccess` appears in `wp-content/plugins/`,
   `wp-content/uploads/` or the site root, and that the plugins and root cards
   read "Not available on this server" / "Needs server config" rather than
   "File missing" with a Restore button.
2. **The guard takes effect on its own.** Confirm `uploads/.user.ini` and
   `uploads/.spfw-uploads-guard.php` exist. Immediately after enabling, request
   `uploads/spfw-user-ini-canary.php` — it should still return 200, because PHP
   has not re-read the directory yet. Wait out `user_ini.cache_ttl` (300s by
   default) and request it again: it must return 403. This is the claim the
   whole strategy rests on and it has never been observed.
3. **The deferred self-test fires.** Confirm the `spfw_user_ini_verify` cron
   event was scheduled at write time + TTL + 60s, and that when it runs the
   cached verdict flips to "Enforced" without anyone clicking Verify.
4. **The revert path works.** Break it deliberately — hand-edit the `.user.ini`
   to name a path that does not exist — then run Verify enforcement. The canary
   should 5xx, the probe should classify it `broken` rather than `unknown`, the
   `.user.ini` should be removed automatically, and an admin notice should say
   so. Confirm the uploads tree serves PHP again afterwards.
5. **The snippet is correct, not merely plausible.** Paste the generated nginx
   block into the vhost *above* the `location ~ \.php$` block, `nginx -t &&
   nginx -s reload`, then Verify. All the deny canaries should flip to 403 and
   any whitelisted file should stay 200. Then paste it *below* the PHP handler
   and confirm it does nothing — the snippet's own comment claims that ordering
   matters, and an unverified claim in generated config is worse than none.
6. **Static files.** `readme.html` and `license.txt` must 403 once the snippet
   is in, and 404 after using Delete instead. Confirm `/.user.ini` and
   `/wp-content/uploads/.user.ini` are refused by the snippet's rule.
7. **The two clocks say different things.** With the snippet in place but
   `nginx -s reload` not yet run, the card should report config staleness with
   the reload remedy. Change a CSP directive on a site with no purge listener
   and confirm the card reports cache staleness with `purge_manual` and does
   *not* report config staleness.

**Also owed: one OpenLiteSpeed regression pass.** The acceptance criterion is
that an OLS install behaves exactly as it did at 2.14.0 — `.htaccess` for all
three targets, no `.user.ini`, no snippet. `test_htaccess_servers_keep_the_htaccess_strategy_everywhere`
pins that in unit tests, but the live check is cheap and the field evidence is
all on that server.

**Step 19's live QA is still owed too** and is unaffected by this step.

### Step 19 context (2.14.0, retained)

**Step 19 shipped as 2.14.0 — live QA is the remaining gate.** The six
unmerged font-loader commits from `claude/cors-font-loader-errors-01cd2j` are
now on this branch, replayed rather than merged, per
`FONT_LOADER_MERGE_PLAN.md`. The static suite is green (161 PHPUnit, 42 Jest,
build, `php -l`, no new phpcs findings) but **nothing was run against a
WordPress install**, and the original branch never completed its live QA either.

Work `FONT_LOADER_MERGE_PLAN.md` §8.2 on a real site, in order. Two items are
not the original branch's and are new here:

1. On a site whose uploads host differs from the site host, confirm the
   `<link rel="preload">` hrefs in `<head>` match the font URLs in `fonts.css`,
   with no duplicate font fetches and no "preloaded but not used" warning.
2. Upgrade an install sitting at 2.13.0 with localized fonts and confirm the
   stored CSS is tokenized and `fonts.css` regenerates on the next front-end
   request, with no re-scan.

The highest-value check remains the one the original branch flagged and could
not run: the `litespeed_purge_all_ucss` / `_ccss` / `_cssjs` hook names have
never been confirmed against a live LSCache install. They fire via `do_action`,
so a wrong name is a silent no-op that looks exactly like success. Confirm the
UCSS file is actually rebuilt, not merely that nothing errored.

**One pre-existing break found while building this, not caused by it:**
`npm run lint:js` reports 265 prettier errors across seven components this
change does not touch. CI runs php-lint, phpcs (continue-on-error), phpunit and
build — not `lint:js` or `test:js` — which is how it drifted unnoticed. Worth
its own commit; this change leaves it at 264 and every file it adds or replaces
is lint-clean.

An earlier note here claimed CI's PHPUnit job was also broken. **It is not** —
see the 2026-09-14 correction in the decisions log. `composer install` and
`composer test` both succeed against the committed lock; the failure was local
to the build sandbox.

### Step 17 context (2.13.0, retained)

**Step 17 shipped as 2.13.0.** It closes the 2026-09-14 maddogproducts.com
report — a logged-out visitor could not complete a password reset because
reCAPTCHA never returned a token — and the larger problem behind it: the
violation log read clean throughout the report-only window because almost
nothing could reach it.

Two things remain open, both recorded under Step 17 and neither blocking the
release:

1. **The F2 field check.** Does LiteSpeed Cache / QUIC.cloud replay a PHP-set
   CSP header on a cache hit? `csp_collect_nocache` makes the answer irrelevant
   *during a collection window*, which is what the collector needed. Outside a
   window it still matters: if the header is not replayed, an enforcing policy
   is simply absent on cache hits and the protection is thinner than the UI
   implies. Check this before assuming otherwise.
2. **The 401 in the original report.** `recaptcha/enterprise/pat` returned 401,
   which is a server response rather than a CSP block. It may be a second,
   independent problem (site-key or domain mismatch) that 2.13.0 does not touch.
   Reproduce with the DevTools console unfiltered.

F8 is knowingly left as-is: `wp-login.php` carries no CSP because `send_headers`
does not fire there, so testing core login proves nothing about a front-end
login modal — which is the form that actually failed.

### Prior release context (2.12.0/2.11.0, retained)

2.11.0 is merged to `main` (PR #5, merge commit `1a60c6e`).

Step 14 answers the follow-up question from the field report: the 2.11.0 fix was
correct but inert on the reporting server until OpenLiteSpeed was restarted,
because OLS caches .htaccess rewrite rules from startup. That restart cannot be
avoided and the plugin must not attempt it. What 2.12.0 changes is how *often*
it is needed and whether the UI is honest while it is pending — see Step 14.

Gates: PHPUnit 99 tests / 218 assertions (11 new — auto-allow present/absent/
disabled/de-duplicated, no-op vs. real writes, and five staleness cases),
Jest 26/26, `npm run build` clean, `php -l` clean, PHPCS (88 errors / 161
warnings) and `lint:js` (266 problems) both at their pre-existing baselines,
`.pot` regenerated to 485 entries, version synchronized to 2.12.0.

**Validated on real hardware (2026-09-08, maddogproducts.com, OpenLiteSpeed
1.9.1).** The earlier caveat is discharged:
- `wp-content/plugins/index.php` → **403** (deny enforcing)
- `wp-content/plugins/litespeed-cache/guest.vary.php` → **200** (allowance
  working, nothing whitelisted by hand)
- `readme.html` → **403** (root block enforcing)

So the allow-then-deny RewriteCond/RewriteRule chain does work on OLS, and the
auto-allow puts the LiteSpeed endpoint through without admin intervention.

Two field observations worth keeping:
- The plugins `.htaccess` sat on disk with valid deny rules while
  `plugins/index.php` still returned 200; after toggling the blocks on and a
  graceful restart, the rules bit. Consistent with the OLS rule-caching thesis,
  though the toggle and the restart moved together so it is not a clean
  attribution.
- `autoLoadHtaccess 1` was set on the vhost the whole time. A site can have
  correct config, a correct `.htaccess`, and still enforce nothing, purely
  because the running server has not reloaded — which is exactly the gap the
  2.12.0 staleness banner reports.

**Uploads canary gap, found in the field and fixed in this step.** The Hardening
tab showed plugins "Enforced" but uploads "Present (enforcement unverified)",
because the uploads probe ran only when `wp-content/uploads/index.php` existed
and WordPress does not reliably create it. The probe now falls back to
requesting `SYNTHETIC_CANARY`, a path that should not exist: `[F]` fires on the
URL before any file-existence check, so 403 proves the rule ran and 404 proves
the request reached the filesystem — decisive, and needing nothing on disk. The
uploads card reads either canary via `combine_enforcement()`.

**CI was red on `main` for a pre-existing, unrelated reason — resolved in
2.15.1.** `PHPUnit Tests (8.0)` failed inside `composer install` because
`composer.lock` pins PHPUnit 10.5.64 whose `sebastian/*` deps require PHP >=
8.1, while the matrix ran 8.0 and the plugin header declared `Requires PHP:
8.0`. Two candidate fixes were written up on PR #5 and deliberately left for
the maintainer. The call was made on 2026-09-15: raise the floor to 8.1, which
is the third option and the only one that makes the declared minimum true
rather than working around it being false. See the 2026-09-15 decisions entry.

Longer-term, worth considering: `KNOWN_DIRECT_ACCESS_PHP` currently holds a
single entry. Other plugins with direct-access PHP endpoints (the ShortPixel /
Imagify / EWWW / UpdraftPlus paths already in the UI pre-fill list) are
candidates, but each needs verifying against the current vendor code before
being auto-allowed rather than merely suggested. Also still open: packaging is
a hand-run Python walk rather than a committed script, and
`csp_tighten_script_src` is expected to be unusable alongside LiteSpeed's JS
optimization (hash drift per cache entry) and has no UI warning saying so.

---

## Implementation steps

### Step 1 — Bootstrap file ✅
`simple-performance-for-wordpress.php`: plugin header (name/version/author/
license/text-domain, min WP 6.0 / PHP 8.0), `ABSPATH` guard, constants
`SPFW_VERSION`/`SPFW_FILE`/`SPFW_PATH`/`SPFW_URL`/`SPFW_BASENAME`, text-domain load
on `init`, require + boot `SPFW_Plugin` on `plugins_loaded`, activation/
deactivation hooks wired to `SPFW_Plugin::activate()`/`deactivate()`. Never deletes
options on deactivation (that's uninstall's job).

### Step 2 — Settings layer ✅
`includes/class-spfw-settings.php` → `SPFW_Settings`. Owns the single
`spfw_settings` option (schema below). `get()` is statically cached (1
`get_option()` per request, ever). `update()` deep-merges a partial/full array
against **current stored settings** (not just defaults), sanitizes, persists, and
invalidates the cache. `sanitize()` casts booleans strictly, clamps
`heartbeat_interval` to 15–300, whitelists `heartbeat_mode`, and filters route-list
entries to `[A-Za-z0-9/_.-]`.

**Canonical schema:**
```php
[
  'version' => SPFW_VERSION,
  'core' => [
    'disable_emojis' => true, 'disable_embeds' => true, 'disable_dashicons' => true,
    'remove_rsd' => true, 'remove_wlwmanifest' => true,
    'disable_feeds' => false, 'feed_redirect_home' => true,
    'remove_query_strings' => false,
    'heartbeat_mode' => 'modify', // default|modify|disable
    'heartbeat_interval' => 60,   // 15..300
    'disable_jquery_migrate' => true,
  ],
  'restapi' => [
    'require_auth' => false,
    'disabled_namespaces' => ['wp/v2/users', 'wp/v2/themes'],
    'whitelist_routes' => ['contact-form-7/v1', 'wc/v3', 'wc/store'],
  ],
  'hardening' => ['plugins_htaccess' => false, 'htaccess_hash' => '', 'disable_xmlrpc' => false, 'block_xmlrpc_file' => false],
  'fonts' => ['localize_google' => false, 'discovered' => [], 'last_scan' => 0],
]
```

### Step 3 — Core loader + module interface ✅
`includes/interface-spfw-module.php` → `SPFW_Module` (single method `register()`).
`includes/class-spfw-plugin.php` → `SPFW_Plugin` singleton: `boot()` requires
Settings + the interface, walks an explicit `MODULES` class⇒file map (each
`file_exists`-guarded so partial builds never fatal), instantiates + registers each
present module, and loads `admin/class-spfw-admin.php` only when `is_admin()`.
`activate()` seeds default settings if the option is absent (idempotent);
`deactivate()` is a no-op until Step 7 adds `.htaccess` teardown.

### Step 4 — Module 1: core performance toggles ✅
`includes/modules/class-spfw-module-core.php` → `SPFW_Module_Core`. `register()`
reads `SPFW_Settings::group('core')` and attaches, per toggle, only when true:
- **Emojis:** strip `print_emoji_detection_script`/`print_emoji_styles` (wp_head,
  admin), staticize-emoji filters, `wpemoji` TinyMCE plugin, s.w.org dns-prefetch.
- **Embeds:** remove oEmbed discovery/host-js/register-route hooks, deregister
  `wp-embed` script on `wp_footer`.
- **Dashicons:** deregister for logged-out visitors on `wp_enqueue_scripts` (100).
- **RSD / WLWManifest:** remove their `wp_head` actions.
- **Feeds:** remove feed-link head tags; redirect (301 home) or `wp_die` every
  `do_feed*` hook depending on `feed_redirect_home`.
- **Query strings:** strip `ver` from `script_loader_src`/`style_loader_src`
  (frontend only).
- **Heartbeat:** `modify` → filter `heartbeat_settings` interval (clamped
  15–300); `disable` → deregister the `heartbeat` script on `init`.
- **jQuery Migrate:** strip from `jquery`'s deps via `wp_default_scripts`
  (frontend only).
Verified via stubbed harness: defaults register exactly the expected hook set,
all-off attaches zero hooks, and every pure-logic helper (query-arg stripping,
pingback filtering, emoji dns-prefetch filtering, heartbeat interval override,
jQuery Migrate dep removal) behaves correctly in isolation.

### Step 5 — Admin skeleton (React + Tailwind v4 + REST) ✅
**Architecture pivot (2026-07-10):** the admin UI is a single React app —
`@wordpress/element` (vanilla JS/React, **no jQuery**), built with
`@wordpress/scripts` + Tailwind v4, matching the sister plugin
`onedogsolutions/google-security-for-wordpress` exactly (verified by cloning it:
`package.json`/`webpack.config.js`/`postcss.config.js` shape, `src/index.js`
mounting into a root div, `src/styles/index.css` with `@import "tailwindcss"`
scoped under an isolation class, tab components reading/writing state via
`@wordpress/api-fetch` against one REST endpoint, Tailwind conventions —
indigo-600 primary buttons, gray-900/500 text scale, toast notifications, `role`
tablist/tabpanel with arrow-key nav). **No PHP form views, no `admin-post.php`
save handler, no plain admin.js/admin.css** — those are superseded by this.
- **Build tooling** (repo root): `package.json` (`@wordpress/scripts`,
  `tailwindcss`^4, `@tailwindcss/postcss`^4, `postcss`, `autoprefixer`),
  `webpack.config.js` (extends `@wordpress/scripts` default), `postcss.config.js`
  (`@tailwindcss/postcss` + `autoprefixer`). `build/` gitignored — produced by
  `npm run build`, never committed (same as the sister plugin).
- `src/index.js` → mounts `<App />` into `#spfw-admin-root`.
- `src/components/App.jsx` → bootstraps from `window.spfwAdminData`
  (`{restUrl, nonce, settings}`), refreshes via `apiFetch({path:'/spfw/v1/settings'})`
  on mount, holds `settings`/`isSaving`/`toast` state, `handleChange(group,key,val)`,
  `handleSave` POSTs the full settings object and shows a toast. Tabs:
  `core` (ships now via `CoreSettings.jsx`), `restapi`/`hardening`/`fonts`
  (placeholder body until Steps 6–8 add their components).
- `src/components/SettingsTabs.jsx` → generic tablist/tabpanel, keyboard nav.
- `src/components/CoreSettings.jsx` → every Step 4 `core` setting; props
  `{settings, onChange}`.
- `includes/class-spfw-rest-settings.php` → `SPFW_Rest_Settings`. Registers
  `spfw/v1/settings` (`GET`→`SPFW_Settings::get()`, `POST`→
  `SPFW_Settings::update($request->get_json_params())`, both capped
  `manage_options`). **Loads unconditionally** (required + instantiated directly
  in `SPFW_Plugin::boot()`, not admin-gated, not in the toggleable `MODULES`
  list) — REST requests aren't admin context, so `rest_api_init` must fire on
  every request. `spfw/v1` is treated as always-whitelisted by Module 2 (Step 6)
  so the settings screen can never lock itself out.
- `admin/class-spfw-admin.php` → `SPFW_Admin`, loaded only in `is_admin()`.
  `add_options_page` under Settings → "Simple Performance" (slug
  `spfw-settings`, cap `manage_options`). `render_page()` outputs only the root
  div (`<div id="spfw-admin-root" class="spfw-admin-isolated">`) — no PHP form
  markup. `admin_enqueue_scripts` bails unless
  `$hook === 'settings_page_spfw-settings'`; reads `build/index.asset.php` for
  deps/version (falls back to `['wp-element','wp-api-fetch','wp-i18n']` +
  `SPFW_VERSION` if not yet built); enqueues `build/index.js`/`build/index.css`;
  `wp_localize_script`s `spfwAdminData` with `restUrl`, a `wp_rest` nonce, and
  the current `SPFW_Settings::get()` snapshot.

### Step 6 — Module 2: REST API controls ✅
`includes/modules/class-spfw-module-restapi.php` → `SPFW_Module_RestApi`. Reads
`SPFW_Settings::group('restapi')`.
- **A. Unregister disabled namespaces** via `rest_endpoints` filter (only if
  `disabled_namespaces` non-empty): drop any route matching a disabled prefix
  **unless** it's in `whitelist_routes` — removes it from the `/wp-json/` index
  entirely (strongest anti-enumeration measure).
- **B. `rest_authentication_errors` gate** (only if `require_auth` OR
  `disabled_namespaces` non-empty): whitelist routes always pass; else if
  `require_auth` and anonymous → `401`; else if route matches a disabled namespace
  and user lacks `manage_options` → **404** (`rest_no_route` — no signal the route
  exists, not 403).
- Helper `route_in_list($route, $list)`: prefix match, `"$item"` or `"$item/"`,
  **plus `spfw/v1` hardcoded always-whitelisted** (never let the plugin lock out
  its own settings API).
- `src/components/RestApiSettings.jsx` (React tab, props `{settings,onChange}`):
  require-auth toggle; disabled-namespaces from a live `/` index fetch
  (`apiFetch({path:'/'})`) as checkboxes + advanced textarea; whitelist textarea
  pre-seeded with CF7/WooCommerce placeholder examples.
- Zero overhead when both `require_auth` is false and `disabled_namespaces` is
  empty — don't touch the filters at all.

### Step 7 — Module 3: directory-level security hardening ✅
`includes/class-spfw-htaccess.php` → `SPFW_Htaccess` utility (shared file logic):
`path()`, `payload()` (the `<Files *.php> Require all denied </Files>` block, with
an `!mod_authz_core.c` fallback for older Apache), `write()` (via `WP_Filesystem`,
0644, stores `sha1(payload())` into `hardening.htaccess_hash`), `remove()` (only
deletes if `sha1_file()` matches the stored hash — never touches a foreign
`.htaccess`), `status()` → `ok|missing|altered|disabled`.

`includes/modules/class-spfw-module-hardening.php` → `SPFW_Module_Hardening`:
on `admin_init`, if `missing`/`altered`, show an `admin_notices` warning (native
WP notice, above the React root); toggling the setting on/off calls
`write()`/`remove()`; wire into `SPFW_Plugin::activate()`/`deactivate()`. Runtime
behaviors include application-password disable, generic login errors, security
headers, CSP/HSTS, author-enumeration blocking, and **XML-RPC disable** (`xmlrpc_enabled`
→ false plus pingback method/header stripping when the PHP-filter path is chosen,
or a root `.htaccess` block when server-level blocking is selected).
`SPFW_Rest_Settings::get_settings()` (Step 5) gains a computed read-only
`hardening_status` field, plus a `spfw/v1/settings/restore-htaccess` POST route
(cap `manage_options`) so the React Restore button needs no page reload.

`src/components/RestApiSettings.jsx` sibling
`src/components/HardeningSettings.jsx` (props `{settings, onChange,
hardeningStatus, onRestore}`): toggle with an explicit **OpenLiteSpeed note** —
OLS only honors `.htaccess` when "Allow Override" is enabled at the vhost level
(LiteSpeed WebAdmin → Rewrite → Auto Load from .htaccess); the write is fail-safe
(only adds restriction) if override is off. Also warn that rare legacy plugins
serve front-facing PHP from `/plugins/`. Status indicator + Restore button driven
by `hardeningStatus`.

### Step 8 — Module 4: Google Fonts localizer & discovery ✅
`includes/modules/class-spfw-module-fonts.php` → `SPFW_Module_Fonts`.
- **Discover** (triggered by `spfw/v1/settings/scan-fonts` POST route on
  `SPFW_Rest_Settings`, cap `manage_options` — not `admin-ajax.php`): fetch the
  homepage, regex-scan for `fonts.googleapis.com` references, fetch each Google
  CSS URL with a modern Chrome UA (so Google returns `.woff2`), parse `@font-face`
  blocks, download each unique `.woff2` via `wp_remote_get`/`WP_Filesystem` into
  `wp_upload_dir()['basedir'].'/ods-fonts/'`, rewrite `src: url()` to local URLs,
  persist `discovered = {css, families, files, hash}` + `last_scan` via
  `SPFW_Settings::update()`; the route returns the refreshed settings.
- **Serve** (frontend, only when `localize_google` on and `discovered['css']` set):
  on `wp_enqueue_scripts` (~99), dequeue any style whose **src** (not handle)
  contains `fonts.googleapis.com`, strip the gstatic/googleapis resource hints,
  enqueue the generated local stylesheet versioned by `discovered['hash']`.
  **Fallback:** no local CSS yet → leave the original Google enqueue untouched,
  never break rendering.
- `src/components/FontsSettings.jsx` (props `{settings, onChange, onScan}`):
  toggle + "Scan fonts now" button (`onScan()` → local `isScanning` state) +
  summary (families/files/last-scan, read from `settings.fonts.discovered`) +
  re-scan control.
- After a hash-changing scan, trigger `litespeed_purge_all` so LSCache picks up
  the rewrite; the `hash` in the stylesheet version busts OLS's static-file cache
  on re-scan without a manual purge.

### Step 9 — Uninstall cleanup ✅
`uninstall.php`: `defined('WP_UNINSTALL_PLUGIN') || exit;` guard (runs outside the
normal plugin load — don't assume plugin classes are loaded). Read
`hardening.htaccess_hash` from the stored option; delete the plugins-directory
`.htaccess` only if its `sha1_file()` matches (never a foreign file); recursively
delete `uploads/ods-fonts/` if present; `delete_option('spfw_settings')` (loop
`get_sites()` for multisite); every filesystem/DB action guarded by an existence
check so double-running uninstall is a no-op.

---

## Decisions & deviations log

Record here anything a later step needs to know: choices that differ from the spec,
handles/paths that turned out different in practice, WP/PHP quirks encountered, or
follow-ups deferred. Keep entries dated and terse.

- 2026-12-28 (security hardening audit + proxy-trust UI, → 2.26.0): audited the runtime
  codebase, React admin UI, and build dependencies. Patched SSRF and unvalidated download
  handling in `SPFW_Module_Fonts` (exact Google/Gstatic host and HTTPS validation,
  `wp_safe_remote_get` with redirects disabled for external requests, WOFF2 magic bytes,
  5 MB cap, same-origin scan URL validation); CSP origin handling (forwarded headers
  opt-in, strict Host validation, URL/semicolon stripping, fixed wildcard report CORS);
  MainWP bridge capability check and volatile-key stripping; settings schema validation
  for `htaccess_enforcement` and `fonts.discovered`; cleaner prefix/core guards;
  validated and quoted `OPTIMIZE TABLE` names scoped to `$wpdb->prefix`; per-directory
  `.htaccess` rewrite prefix; encoded/array author-enumeration detection; and verified-first
  TLS for script-hash scanning. The forwarded-header filter was replaced with admin
  settings `hardening.trust_forwarded_headers` and `hardening.trusted_proxy_hosts` plus a
  Site Hardening UI toggle and alias-host textarea, since non-code users cannot add PHP
  filters; developer filters remain overrides. Tests: new `Security_Hardening_Test.php`
  (22 tests), 326 PHPUnit / 1050 assertions, 55 Jest, build clean, `.pot` refreshed.
  Release 2.26.0 packaged and published.

- 2026-12-08 (random content, → 2.25.0): the request was "turn off the WordPress 7.2
  **Random API endpoint** in the REST API area", and `RANDOM_ENDPOINT_PLAN.md` was
  written for that — a route-level matcher over `rest_endpoints` and
  `rest_authentication_errors`. Step 0 of that plan was "read the real route off a
  WordPress 7.2 install before writing any matching code", and reading it falsified the
  premise: **7.2 ships no random REST route.** `wp-includes/rest-api/` in 7.2 has zero
  occurrences of "random", no file in the package is named for it, and nothing in
  `wp-includes/blocks/` or `js/dist/` requests one. What 7.2 shipped is a front-end
  redirect: a `random` public query var, rewrite rules under a `random` base, main-query
  selection, and a 302 from `wp_random_content_redirect()` behind `nocache_headers()`.
  The toggle therefore went on the Core tab next to Disable site search, not the REST
  API tab, and the route matcher was never written — it would have matched nothing on
  any version while the feature that costs the queries stayed on. Recorded so nobody
  re-adds a REST-side implementation from the plan file. Two things worth keeping from
  that plan and its verification: web research was unavailable from the build
  environment, so the download of `wordpress-7.2-no-content.zip` plus targeted greps was
  what settled the question (cheaper and more truthful than reasoning from a changelog),
  and the same "verify before matching" habit is what caught that
  `WP_Rewrite::random_rewrite_rules()` is already gated on
  `wp_enable_random_content_redirect` — a second filter on `random_rewrite_rules` looked
  defensive and was redundant.
- 2026-12-08 (live QA on 7.2, Step 20): three things only the running site told us.
  **(1) An updated plugin's code is not the running code for up to a minute.** The first
  probe after `wp plugin install --force` still showed the 302 and looked like a broken
  toggle; `opcache.validate_timestamps=1` with `opcache.revalidate_freq=60` on that
  lsphp83 box explains it, and the very next window was clean. Read the loaded
  `SPFW_VERSION` and `has_filter()` before believing any post-deploy HTTP probe — this is
  the same "disk is not what is running" class as the 2.12.0 OpenLiteSpeed restart story,
  one rung smaller. **(2) `SPFW_Settings::update()` merges into the stored option, so it
  cannot remove a key.** A test restore that unset `core.disable_random_content` and called
  `update()` silently came back with the old `false` still stored; removing a key needs a
  direct `update_option()`. Any future feature that has to *delete* a settings key, rather
  than change one, needs to know this. **(3) Stale `/random/` rules are not harmless.**
  The front-page case is benign (`/random/` serves the front page, canonical correctly
  points at `/`), but an archive rule serves the archive with the `/random/` URL as its own
  canonical — a self-canonical duplicate of every archive on the site until rules
  regenerate. The code comment claimed harmless; it now carries the measurement and the
  remedy, and the toggle's copy plus the changelog tell users to re-save Settings →
  Permalinks. The decision not to flush from a settings save is unchanged, and the flush
  that was run manually as QA left `.htaccess` byte-identical, so that decision rests on
  the file-monitor cost rather than on any fear of corrupting the file.

- 2026-11-20 (CSP provider-level pre-fill, → 2.24.0): the builder offered two
  all-or-nothing pre-fills — "Pre-fill common third-party origins" (a
  component-local `TRUSTED_TRACKER_ORIGINS` map) and "Pre-fill payment provider
  origins" (`THIRD_PARTY_BUNDLES`). A Stripe-only shop received PayPal's hosts, a
  Meta-pixel site received DoubleClick / Google Ads / agkn / mgln, and no list
  could be applied one provider at a time.

  **Decisions:** (1) One checkbox panel replaces both buttons, and the provider
  lists move into `src/lib/csp-bundles.js` as the single catalog, grouped
  analytics / advertising / payment / security / fonts, so the pre-fill and the
  gap check cannot drift apart. (2) Because the catalog is now the gap catalog,
  the missing-origin warning covers analytics and ad conversion too: once a
  policy allows one host belonging to a provider, the card names the others (a
  GA4 beacon to `analytics.google.com`, Clarity's telemetry, a Pinterest tag's
  `ct.pinterest.com`). (3) Shared hosts are excluded from detection —
  `www.google.com` is both the reCAPTCHA iframe and a Maps embed — so a bundle
  may declare `signal`, the origins that prove *that* provider is in use;
  Google Maps and reCAPTCHA do. (4) Nothing is written without a click, as
  before; the panel shows the origin count and warns when the selection would
  exceed `CSP_MAX_TOKENS` (30 per directive), because the save path drops the
  overflow silently. (5) Applying every provider yields 20 connect-src tokens,
  down from 28: Clarity's six letter-prefixed hosts collapse into
  `https://*.clarity.ms`.

  **Deviations:** Pinterest hosts (`s.pinimg.com`, `ct.pinterest.com`) come from
  the vendor's published CSP guidance surfaced by search rather than a fetched
  doc; the catalog header already says these lists are a starting point and the
  violation log stays authoritative. `tools/make-pot.php` takes the root and the
  output path as `$argv[1]`/`$argv[2]`; the committed `.pot` had not been
  regenerated since 2.22.0, so its diff carries that drift as well as the new
  labels.

  **Verified:** 101 Jest (`npm run test:js`), `npm run build` clean,
  `npx wp-scripts lint-js` on the four touched files — CspPolicyCard 67 → 55
  pre-existing prettier errors with zero on added lines, the other three clean.
  `.pot` 619 → 639 entries.

  **Live QA (test.onedog.solutions, WP 7.1.5 / PHP 8.3.37), 2.24.0 deployed
  over 2.23.0 over the Novamira connection:** the panel opens under the Policy
  builder header with the five group headings in order and eleven providers, all
  unchecked, `Add selected` disabled until something is ticked, and `Pinterest
  Tag` gaining `(already allowed)` once its hosts are in the policy. Ticking
  only Pinterest wrote `https://s.pinimg.com` to script-src and
  `https://ct.pinterest.com` + `https://s.pinimg.com` to img-src — nothing else
  — and the saved option matched. Ticking only Stripe wrote the six Stripe
  origins and **zero PayPal origins**, which is the complaint that started this.
  Highest directive count through the whole run: 8 of 30. No console errors.
  All 35 catalog tokens pass `sanitize_csp_directives()`, so nothing is dropped
  on save.

  **Defect found and fixed during the QA.**
  `SPFW_Rest_Settings::origin_already_allowed()` recognised a wildcard only when
  the raw token started with `*.`, but `wp_parse_url()` keeps the `*.` inside
  the host for the scheme-prefixed shape the catalog ships
  (`https://*.stripe.com`, `https://*.paypal.com`, `https://*.clarity.ms`). A
  violation for `q.stripe.com` or `l.clarity.ms` was reported as new and offered
  for allowing again, so the log could never go clean for the providers this
  release adds — and consolidating Clarity into a wildcard is what made it
  reachable. The flag is now derived from either shape. Verified live by
  reflection (Stripe, Clarity and nested `https://*.js.stripe.com` all suppress;
  `evilclarity.ms` and `notclarity.example.com` still report; the bare `https:`
  scheme source still does not suppress, per 2.23.0) and end-to-end through
  `store_violations()` — 2 of 3 reports dropped, only the genuinely foreign host
  stored. 2 new tests in `tests/Csp_Report_Collection_Test.php`, both proven to
  fail on the pre-fix condition; suite 297 PHPUnit / 909 assertions; phpcs on the
  touched file 22 → 19 findings with none on added lines.

  **Restored:** the site's CSP directives were put back byte-for-byte, the
  collection window left closed, and every sandbox artifact (both ZIPs and the
  2.23.0 backup) removed. The release ZIP (`31 files, 273 KB`, sha256
  `7e2ddbb5…`) is the artifact installed on the site: `build/index.js` and the
  `.pot` hash identically on disk and in the ZIP, and the installed
  `origin_already_allowed()` matches are the fixed ones. Note for later sessions:
  `update_option()` on `spfw_settings` reported success inside `execute-php`
  without the row changing; restoring needed a direct `$wpdb->update()` plus an
  options cache flush.

- 2026-11-13 (CSP discovery probe, → 2.23.0): "CSP detection stopped working"
  was three independent faults, all reproduced over the Novamira MCP on
  test.onedog.solutions before any code was changed.

  **Fault 1 — the policy permits every vendor by construction.** `HEAD /`
  served `content-security-policy-report-only` whose stored directives were
  the shipped defaults, including `script-src … https:`, `connect-src 'self'
  https:` and `frame-src 'self' https:`. A scheme source permits every host on
  that scheme, so Stripe, GA and first-party are all allowed and the browser
  generates no violation to report. Those `https:` tokens were widened in
  `e57a635` precisely to stop reCAPTCHA breaking, so safety and detection were
  mutually exclusive as implemented.

  **Fault 2 — arriving reports were discarded.** Reflection on
  `SPFW_Rest_Settings::origin_already_allowed()` proved it dropped
  `js.stripe.com`, `googletagmanager.com`, `google-analytics.com`, the site's
  own host, `inline` — and `evil.example.invalid` — for every directive
  carrying `https:`. The branch was therefore never filtering "already
  allowed", only ever "under a blanket default".

  **Fault 3 — the lapse was silent.** `hardening.csp_collect_until` was `0`,
  the emitted header carried no `report-uri`, `POST /spfw/v1/csp-report`
  answered 403, both transients were absent, and a logged-in admin received no
  CSP header at all. The panel rendered nothing when not collecting, so a dead
  log and a clean log were identical on screen.

  **Design (chosen over rewriting the saved policy).** A report-only window
  now carries a *discovery probe*: `discovery_policy()` strips scheme
  sources, bare `*`, `'unsafe-inline'` and `'unsafe-eval'`, keeps
  `'self'`/hosts/wildcards/hashes, and emits `'none'` for a directive it
  empties (letting it vanish would make `default-src` cover it invisibly).
  `discovery_active()` requires csp_enabled + the setting + an open window and
  stands down under `strict-dynamic`, because supporting browsers already
  ignore host and scheme sources there. Under enforcement the enforcing header
  is sent byte-identical and the probe rides alongside as
  `Content-Security-Policy-Report-Only` with `header(..., false)` — two
  policies on one response is legal and each is evaluated independently. Only
  the probe carries `report-uri` when discovery is active, so one block is not
  reported twice.

  **Scheme-source suppression is a blanket, not an action.** The branch was
  deleted unconditionally (no discovery gate — it fixes enforcing windows
  too). Exact host match, keyword mapping, host normalization, wildcards and
  the `default-src` fallback all remain, so an origin the admin chose is still
  not re-listed after Allow.

  **Silence removed.** `maybe_open_report_only_window()` mirrors the
  enforcement window on the `csp_enabled` false→true and enforcing→report-only
  transitions; `render_collection_notice()` warns whenever Report-Only is on
  and collection is off; the panel says "Collection is off, so this list cannot
  fill" instead of rendering nothing.

  **Deviation from the plan.** The plan called for
  `get_emitted_policy_preview()` to return the probe. It instead keeps its
  meaning (the saved policy, in the shape it enforces) and a separate
  `get_discovery_policy_preview()` / `csp_discovery_policy` field carries the
  probe: collapsing them would hide the saved policy from the admin for the
  whole window, break the UI's `enforcingNow` header-name detection, and fail
  `test_preview_strips_ignored_directives_in_report_only_mode`. One follow-on:
  `csp_emitted_policy` no longer appends `report-uri` while discovery is
  active, because report-uri now rides on the probe alone.

- 2026-11-12 (admin Command Palette removal, → 2.22.0): WordPress 6.9 hooks
  `wp_enqueue_command_palette_assets()` on `admin_enqueue_scripts`
  (default-filters.php), enqueueing `wp-commands` (script + style) and
  `wp-core-commands` (script + inline initializer) on every admin screen —
  ~40 block-editor scripts whether or not the Ctrl/Cmd+K palette is opened.

  **Removal.** New opt-in `core.disable_command_palette` (default false).
  `SPFW_Module_Core::register()` hooks `remove_command_palette()` on
  `admin_init` (fires after `set_current_screen()`), admin-only. The method
  unhooks the core callback (plus the alternate `wp_enqueue_command_palette`
  name as a no-op-safe rename guard) and attaches `dequeue_command_palette()`
  at `PHP_INT_MAX` as a fallback for plugins that enqueue the handles
  directly. Dequeue, never deregister — same contract as dashicons/wp-embed.

  **Editor gate.** Block-editor screens are skipped: `wp-commands` is a
  declared dependency of the editor packages, but `wp-core-commands` (the
  palette) is not, so removing the callback there would strip the editor's
  own palette. Gate is `$screen->is_block_editor()` plus a skip list
  (`site-editor`, `widgets`, `customize`, and the Gutenberg edit-site
  screens). No admin-bar removal needed — the toolbar trigger is rendered by
  `wp-core-commands` JS, so it disappears with the scripts. Frontend is
  untouched (6.9 hooks the palette only on `admin_enqueue_scripts`).

  **Tests.** `tests/Command_Palette_Test.php` (9): classic-screen removal +
  fallback priority, block-editor and skip-list screens kept, null screen
  proceeds, dequeue-not-deregister, register gating on toggle/admin, and
  settings default/coercion. Bootstrap gained controllable `is_admin()`,
  recording `remove_action()`, and a `get_current_screen()` stub. 285 PHPUnit
  green; 47 Jest; build; .pot 616.

  **Live QA (test.onedog.solutions, WP 7.1.4 / PHP 8.3.36).** 2.22.0 deployed
  via Novamira upload + `wp plugin install --force` (ZIP SHA-256 matched before
  install; disk `Version:` header and post-opcache `SPFW_VERSION` confirmed).
  Asserted against real `WP_Screen` objects and real `WP_Scripts`/`WP_Styles`
  queues: toggle off keeps all three handles enqueued; toggle on unhooks the
  core callback and dequeues `wp-core-commands` + the `wp-commands` style on
  `options-general` (the `wp-commands` script survives only as a declared
  dependency of other enqueued admin scripts — dequeue-not-deregister);
  `post-new` (block editor) and `site-editor` keep everything. Toggle left
  off; temporary app password removed. Host quirks: minted session tokens do
  not persist to usermeta here, so authenticated HTML fetches were impossible
  and assertions ran in-process; `wp_script_is( $h, 'queued' )` silently
  returns false — valid statuses are `enqueued`/`queue`.

  **Packaging.** `.distignore` gained `.claude`: its worktree copies (full
  plugin trees with their own node_modules) ballooned the release ZIP to
  96 MB / 53k files; excluded, the 2.22.0 ZIP is 31 files / 266 KB.

- 2026-10-18 (file-integrity scan at MainWP sync time, → 2.21.1): live QA
  of extension 1.6.1 found that a refused `verify_files` (stale signature)
  still rewrote `spfw_file_monitor_snapshot` (`time`, `signatures`; the
  baseline entries were untouched), because it ran `scan_wp_content()`
  before checking the signature. The maintainer also chose to move the scan
  to MainWP sync time instead of on demand from the dashboard.

  **Scan split.** `scan_wp_content( ?array $current )` is now
  `plan_scan()` (pure: classify, build the patch; the only write on the way
  is the wordpress.org checksum transient cache) + `store_file_state()` +
  `scan_result()`. Output unchanged. `verify_files()` builds the plan,
  checks the scope signature against `pending_signatures()` of the plan's
  pending set and fresh hashes, and returns `spfw_files_changed` with
  nothing written; on a match it stores the plan (so package/wporg
  auto-accepts land exactly as a plain scan would) and then calls
  `accept_into_baseline()` as before. The fresh re-hash stays, because
  `accept_into_baseline()` writes what is on disk at that moment.
  `verify_consensus()` already wrote nothing on refusal; it is now pinned
  by a test, and so is `spfw_bad_scope` at the bridge.

  **Sync.** MainWP Child 6.3 calls
  `apply_filters( 'mainwp_site_sync_others_data', $information, $othersData )`
  (class-mainwp-child-stats.php), where `$othersData` is what the
  dashboard's `mainwp_sync_others_data` filter added. The bridge answers
  only when `othersData['spfwFileMonitor']` is set, the caller has
  `manage_options` (the file actions' bar) and the monitor is on. Answer
  under `$information['spfwFileMonitor']`: `version`, `enabled`, `scanned`,
  `file_monitor` (`file_monitor_state()`), and when it scanned `plugins`
  (same shape as the `plugin_fingerprints` action) and `uploads_pending`.
  `SPFW_Module_Hardening::sync_scan()` hashes the disk once and feeds the
  same map to the scan, to alert routing (`route_file_changes()` takes the
  map instead of re-hashing) and to `plugin_fingerprints( $current )`,
  which now derives each plugin's relative hashes from it — a test asserts
  the result equals the per-plugin re-hash. It is the cron's scan
  (`scan_and_route()`, shared with `run_file_monitor_scan()`), so a change
  found at sync time is emailed once, as the cron would have. There was no
  scan cooldown to respect (the existing cooldowns are email rate limits),
  so `SYNC_SCAN_INTERVAL = 300` was added: a scan stored under 5 min ago is
  reused (`scanned: false`, no fingerprints, nothing written). Filter
  `spfw_mainwp_sync_scan_interval` (0 = scan every sync). Monitor off:
  `enabled: false` plus the stored state; nothing hashed. Any throwable
  becomes `error` in the answer and never breaks the rest of the sync.
  Older dashboards never set the flag, so nothing changes for them.

  **Cost.** On test.onedog.solutions (17,530 baseline entries) the
  `plugin_fingerprints` action alone took 3.7 s; a sync-time scan hashes
  plugins and uploads once and adds roughly that plus the uploads walk to
  each sync of that site. Not measured live yet.

  **Tests.** `tests/MainWP_Bridge_Test.php` +8: refused `verify_files`
  (stale signature for a plugin, `all`, `uploads`, unknown scope; bad scope;
  direct call) and every consensus refusal leave the option byte-identical
  (the verify test fails against the old code); verify after refusal and
  rescan succeeds and stores the edited hash; sync needs the flag and an
  admin; monitor off scans nothing; sync fingerprints equal the re-hash and
  include a root single-file plugin; a recent scan is reused, an aged one
  rescanned; sync alerts on an uploads shell once. 276 PHPUnit / 810
  assertions (7 pre-existing deprecations), 47 Jest. phpcs on touched files
  at HEAD counts (test file: +3 one-line keyed arrays, the file's existing
  style). No new translatable strings.

- 2026-10-18 (MainWP file-monitor bridge + cross-site comparison, → 2.21.0):
  closes the 2.20.0 open question. The bridge only carried settings, so the
  dashboard could not see or act on anything 2.19/2.20 added.

  **Bridge.** New `spfw_action`s, all behind `current_user_can(
  'manage_options' )` (the connected MainWP user is an admin; the settings
  actions stay ungated as before): `scan_files`, `verify_files` (same scope
  regex as REST; records source `mainwp`), `plugin_fingerprints`,
  `plugin_files`, `verify_consensus`. Non-settings results go under a new
  `data` key; a refusal carries `code` (e.g. `spfw_files_changed`) so the
  dashboard can tell a stale review from a failure. `get_settings` adds
  `root_hardening_status` and `file_monitor`, built by the new
  `SPFW_Rest_Settings::file_monitor_state()`, which REST `get_settings()` now
  uses too (output unchanged).

  **Fingerprint.** `plugin_fingerprint()` = sha256 over sorted
  `relpath:sha256` lines of the plugin's monitored files, paths relative to
  the plugin directory, so identical copies agree on every site. Only one
  fingerprint per plugin crosses the wire; `plugin_files` (full relative
  hashes) is for drill-down only. `plugin_relative_hashes()` refuses any slug
  outside `^[A-Za-z0-9._-]+$` or `.`/`..`, because it is reachable remotely.

  **Consensus.** `verify_consensus()` never trusts the dashboard's claim: it
  rereads the installed version and recomputes the fingerprint from disk, and
  accepts only on `hash_equals` + exact version + `agreeing >= 2`; anything
  else is 409 `spfw_files_changed` (400 `spfw_consensus_too_small` for the
  quorum). A majority shows copies match, not that they are clean, so the
  dashboard makes a person confirm it. `verify_files()` gained an optional
  `$source` (`manual` default, `mainwp`); the Review panel labels both new
  sources.

  **Tests.** New `tests/MainWP_Bridge_Test.php` (10 tests); bootstrap gained a
  `get_current_user_id()` stub. 268 PHPUnit / 729 assertions (7 pre-existing
  deprecations), 47 Jest, `npm run build`, `.pot` 614 entries, ZIP 31 files.
  phpcs: hardening and REST files at their HEAD counts; the bridge (rewritten,
  converted from 4-space to tab indentation) from 43 errors to 1 — the
  pre-existing `litespeed_purge_all` hook-prefix sniff.

- 2026-10-17 (minimum PHP raised to 8.1, → 2.20.1; written 2026-09-15 for 2.15.1 on PR #9, merged after 2.16.0–2.20.0 landed, so re-versioned as 2.20.1): the maintainer's call on
  the CI question this file has now recorded as deferred twice (2026-09-08 in
  this log, and again in the Step 17 context block). `PHPUnit Tests (8.0)` has
  been red on every `main` run for weeks because `composer.lock` pins PHPUnit
  10.5.64, whose `sebastian/*` dependencies require PHP >= 8.1. PR #5 offered
  two workarounds — `composer update` in the phpunit job, or dropping 8.0 from
  the matrix — and both were declined as policy changes. The chosen fix is the
  third option neither of them named: **the declared minimum was simply
  wrong.** A lock that cannot install on 8.0 is a project that does not support
  8.0, whatever the header says, so the header now says 8.1 and everything
  downstream follows.

  Changed together, because a version floor stated in one place and contradicted
  in another is how this drifted in the first place: the plugin header, the
  `readme.txt` header, `phpcs.xml.dist`'s `testVersion` (now `8.1-`), and both
  CI matrices (php-lint and phpunit are now `8.1, 8.2, 8.3` — 8.1 is kept in
  *both* precisely because it is the new minimum and a minimum nothing runs
  against is the defect being fixed). `composer.json` gained a real
  `require: { "php": ">=8.1" }`, so the constraint is enforced at resolution
  time and fails with a readable message rather than the twenty-one-problem
  lock dump the 8.0 leg was producing. The lock diff is exactly two entries:
  `content-hash` and a `platform` block recording the floor; no package version
  moved.

  **Corrects an earlier retraction in this log.** The 2026-09-14 entry retracted
  the claim that CI's PHPUnit job was broken, on the evidence that
  `composer install` and `composer test` both succeed against the committed
  lock. That evidence was real but the conclusion did not follow: they succeed
  on PHP 8.1+, which is what the build sandbox runs, and the failing leg is 8.0.
  The original claim was true and the retraction was wrong.

  Released as a patch on the then-current release (originally 2.15.1, now 2.20.1) rather than re-cutting it, following the 2.8.1
  precedent in this log: a 2.15.0 package had already been handed over for
  testing, and the same version number would not prompt an update on an install
  already holding it. Raising `Requires PHP` also has a real effect worth
  getting the number right for — WordPress withholds the update from sites
  below the floor, so a site still on PHP 8.0 keeps working the previous release rather than
  being offered something that cannot run.

  Historical entries in this file that mention PHP 8.0 (the Step 1 spec, the
  2026-09-08 CI diagnosis) are left as written: they were true when written and
  rewriting them would destroy the record of how the drift happened. Only the
  Shared-project-facts line, which is a statement of current truth, was updated.

- 2026-10-17 (verified file baseline, → 2.20.0): closes the 2.19.0 gap that
  trusted the Version header (edit a plugin + bump its version = silent) and a
  second one found while planning: Scan now (`scan_files()` →
  `scan_wp_content()`) saved whatever it found as the baseline, so one click
  made a queued tamper "known good".

  **Model.** `spfw_file_monitor_snapshot` gains `verified {time,user_id,source}`,
  `pending {unexplained, updates}`, `notified` (path => hash, or
  `update:slug` => version) and `signatures`; `entries` is now the verified
  baseline only. Older shapes read as a baseline with nothing pending.
  `scan_wp_content()` never moves the baseline for anything unverified (first
  scan excepted, source `initial`); `classify_changes()` sorts each plugin's
  changes into auto-verified (package manifest or wordpress.org), unverified
  update (version moved, nothing could check), or unexplained; uploads stubs
  are accepted, other uploads changes unexplained.

  **Package verification.** `capture_package_manifest()` on
  `upgrader_source_selection` (PHP_INT_MAX, so renaming filters run first)
  hashes the unpacked source keyed by its basename; `handle_upgrader_complete()`
  compares disk to it — equal → `accept_into_baseline( slug, 'package' )`,
  different → immediate alert. Bulk `hook_extra` carries `plugin` but no
  `type`, so plugin detection also accepts `plugin` or a `Plugin_Upgrader`.
  Replaces 2.19's `rebuild_baseline_for_plugin()`, which trusted disk.

  **wordpress.org.** `wporg_checksums()` → `plugin-checksums/{slug}/{version}.json`,
  5 s timeout, transient-cached (7 d hit / 1 d 404; transport errors not
  cached), off via `spfw_file_monitor_wporg_checksums`. All of a plugin's
  monitored files must match AND every monitored file the release lists must
  be present. Live: 4 checksummed files for classic-editor 1.6.5, verified.

  **Mark as verified.** `POST /spfw/v1/settings/verify-files {signature, scope}`
  (scope `all`, `uploads`, or a slug). `verify_files()` rescans and compares the
  scope signature (sha1 over type:path:current-hash lines) with `hash_equals`;
  mismatch → 409 `spfw_files_changed`. UI: `src/components/FileReviewPanel.jsx`
  replaces the old results list in `PhpWhitelistCard` (the "[not on
  whitelist]" labels are gone there too); per-plugin and "Mark all" with
  confirm; "Last verified" line. `get_settings()` injects
  `hardening.file_monitor_pending` / `file_monitor_verified`, stripped from
  export/import.

  **Email.** Unexplained: existing alert, but only paths not already in
  `notified` at their current hash; marked notified only when the email
  actually sent (a cooldown no longer swallows a change), and the debounced
  dispatch intersects with what is still pending. Unverified updates: new
  low-key email, once per slug+version.

  **Live QA (test.onedog.solutions).** Install + `upgrade()` → `package`, no
  mail; direct unzip of 1.6.5 → `wporg`, no mail; edit + bump to 1.6.6 → one
  "could not be verified" email, not re-sent on rescan, stale signature 409,
  per-plugin verify cleared it with `user_id` 1; same-version tamper → queued,
  Scan now twice still listed it, dispatch emailed once, not re-queued;
  Classic Editor restored clean at 1.7.0 (package-verified). Health 200/302/401/200.
  258 PHPUnit, 47 Jest, build, phpcs on touched PHP at or below HEAD, `.pot`
  610 entries.

  **Deviations.** `uninstall.php` does not delete the checksum transients:
  their keys are hashed, enumerating them needs direct DB access (against the
  project rule), and they expire within a week. Admin UI not inspected in a
  browser (no admin session in this environment); covered by render tests.
  A `lint-js --fix` run reformatted all of `src/` (the known prettier drift);
  reverted, the drift is still its own job.

- 2026-10-17 (update-aware file monitor + block-scoped .htaccess integrity,
  → 2.19.0): two field complaints — the uploads `.htaccess` "modified" notice
  on sanantoniopetsalive.org (SAPA) never stays fixed, and plugin updates
  produce "NOT ON WHITELIST" integrity emails 8+ hours later. Investigated live
  on test.onedog.solutions via the Novamira "One Dog Test" connection before
  any code was written.

  **Emails — root cause confirmed.** WP 7.1.3 core: `Plugin_Upgrader::upgrade()`
  fires `upgrader_process_complete` with `hook_extra = {plugin, type, action}`
  (singular); `bulk_upgrade()` passes `plugins` (array). `WP_Automatic_Updater`
  calls `upgrade()`. Reproduced: classic-editor 1.6.5 → 1.7.0 via `upgrade()`
  left the baseline stale and the next scan reported `classic-editor.php`
  modified; the same via `bulk_upgrade()` converged. MainWP Child's normal
  plugin updates use `bulk_upgrade` (fine) but its vulnerability checker calls
  `upgrade()`; `wp plugin install --force` and "replace with uploaded" fire
  `action=install` (also ignored). The 8+ h delay is the `twicedaily` scan
  surfacing a diff the hook should have absorbed, plus the debounce and the
  host's system cron (`DISABLE_WP_CRON` true on test). Fix:
  `handle_upgrader_complete()` reads `plugins`, `plugin`, or
  `$upgrader->plugin_info()` (installs); `deleted_plugin` rebaselines; root
  single-file plugins are keyed by file name instead of skipped. The structural
  fix is **version attribution**: the snapshot option gains
  `versions` (slug => Version header, via `get_plugins()`); `scan_wp_content()`
  returns `updated_plugins` and `route_file_changes()` drops changes in those
  plugins, so an update applied by SFTP/git/any tool that fires no hook is still
  recognized, while a change in a plugin whose version did not move is still
  queued (the tamper signal). A pre-2.19 snapshot has no versions and
  attributes nothing on its first scan — except this plugin's own directory,
  since updating to 2.19.0 is what produced that state and the hook ran 2.18
  code (found live: our own files were queued on the first scan after deploy).
  Also: the first scan with an empty baseline only records (it used to queue
  every file on the site); inert "Silence is golden" uploads stubs are ignored
  (token-level check); the email drops the `[NOT ON WHITELIST]` label (the
  whitelist governs HTTP execution, not integrity) and says why the change is
  unexplained.

  **Notice — real measurement, wrong unit.** `status()` compared the whole
  `uploads/`/`plugins/` file to our payload, so any tool adding rules beside
  ours read `altered` forever and Restore overwrote that tool's rules (a tug of
  war). No plugin on test writes the root uploads `.htaccess` (FluentCRM,
  Fluent Forms Pro, FluentBooking, PowerPack, MainWP write their own
  subfolders; WPvivid restore and MainWP clone can replace it wholesale), so
  SAPA's writer is something installed only there. Fix: `split_own_file()`
  extracts our marked block; `status()` judges it (stored hash or payload
  match, self-heal kept); `needs_resync()` compares only the block;
  `write_own_file()` replaces the block in place, or prepends it when absent so
  our deny comes first; `remove_own_file()` removes only our block and deletes
  the file only if nothing else remains. Existing stored hashes stay valid
  (sha1 of a file holding only our block == sha1 of the block). Whether foreign
  rules neutralize ours at runtime is the enforcement probe's job, unchanged.

  **Live QA (test.onedog.solutions, LiteSpeed, WP 7.1.3, PHP 8.3).** Deployed
  2.19.0 (front 200, wp-admin 302, REST 401, wp-cron 200). Install hook and
  `upgrade()` both rebaseline (zero diff, no mail); files swapped by direct
  unzip with a version change → `updated_plugins`, nothing queued; same-version
  edit → queued + dispatch armed (then cleared); uploads `.htaccess` with a
  foreign block appended → `ok`, no resync; our block edited → `altered`;
  wholesale replacement → `altered`, Restore kept the foreign block with ours
  first → `ok`; original bytes restored. Classic Editor left installed at a
  clean 1.7.0. 252 PHPUnit (+17), 45 Jest, build, phpcs on touched files at or
  below HEAD, `.pot` 595 entries.

  **Deliberately not done:** moving `*_htaccess_hash` out of `spfw_settings`
  (planned). With block-scoped checks and the existing self-heal, a lost hash
  update only surfaces if the same clobber also rolls back the whitelist —
  not worth a migration plus boot-order risk until it is seen in the field.

- 2026-10-16 (hardening notice admin-only + dismissible, → 2.18.0): the
  "a directory hardening file is missing or has been modified" notice rendered
  on `admin_notices` for every authenticated wp-admin user — no capability
  check, every screen — and a genuinely foreign modification of
  `uploads/.htaccess` (another security plugin or the host rewriting the file
  on its own schedule; the report is accurate, since the 2.17.0 self-heal
  deliberately covers only stale-hash-over-identical-content) re-appeared
  forever with no way to dismiss it. End users with dashboard access (editors,
  shop managers) were seeing a warning only an admin can act on, and the
  linked Restore action is `manage_options`-capped anyway.

  **Capability gate.** `maybe_show_notice()` returns unless
  `current_user_can( 'manage_options' )`, the same bar as the Fonts rescan
  notice. The gate sits above the `spfw_user_ini_reverted` branch so the
  error notice is admin-only too and a non-admin request no longer deletes
  the one-shot flag before any admin saw it.

  **Dismiss + snooze.** The offender set (target => missing|altered) gets a
  canonical sha1 signature (`offenders_signature()`, sorted `target:status`
  pairs). `render_notice()` appends a no-JS POST form to `admin-post.php`
  (`spfw_dismiss_hardening_notice`; the handler re-checks capability and
  nonce, then `wp_safe_redirect`s back — deliberately no `exit`, which would
  make the handler ununit-testable; `admin-post.php` ends the request at the
  action hook anyway). `store_dismiss_snooze()` persists
  `array('signature','until')` via `update_option(..., false)` to a dedicated
  non-autoloaded `spfw_hardening_notice_snoozed` option — deliberately not in
  `spfw_settings` (2.17.0's lost-update lesson) — with a
  `spfw_hardening_notice_snooze` filter on the 3-day default. A live signature
  match suppresses the notice; any change to the offender set (a new target, a
  missing↔altered flip, a restore) changes the signature and re-arms
  immediately. The offender collection moved into `collect_offenders()` so
  the notice path and the dismiss handler read the same source. `uninstall.php`
  deletes the option.

  **Tests.** New `tests/Hardening_Notice_Test.php` (14 tests): cap gate
  including the user_ini flag surviving a non-admin request, registration for
  admins, snooze suppress/lapse/re-arm-on-signature-change, empty-offender
  no-op, filterable window, handler cap/nonce bails (via a `wp_die` stub that
  throws `SPFW_Test_WP_Die_Exception`), redirect back + dashboard fallback,
  and the hint/dismiss markup. `tests/bootstrap.php` gained `admin_url`,
  `wp_verify_nonce`, `wp_nonce_field`, `wp_get_referer`, `wp_safe_redirect`,
  and `wp_die` stubs; the redundant `admin_url` stub moved out of
  `File_Monitor_Snapshot_Test.php`. 235 tests / 574 assertions green; phpcs on
  the touched files matches the HEAD baseline (one Yoda fix during
  development: `self::offenders_signature(...) === $snoozed['signature']`).
  `.pot` regenerated (594 entries). ZIP: 31 files, 248 KB.
  **Live QA owed on laseraesthetics.org** (dismiss → stays gone; foreign edit
  returns once with a new signature; an Editor no longer sees the notice).

- 2026-09-21 (file-integrity false-positive fix + actionable notice, → 2.17.0):
  the monitor was spamming alerts about files that never changed on the server,
  and the root `.htaccess` was rewritten on every admin request. Both were
  diagnosed live on test.onedog.solutions (SPFW 2.16.0, WP 7.1.1, LiteSpeed) via
  the Novamira `execute-php` diagnostic before any code was written. Two
  independent root causes, one amplifier.

  **Bug 1 — perpetual root resync loop (`class-spfw-htaccess.php`).** Since WP
  5.3 `insert_with_markers()` injects three instruction comment lines *inside*
  the marker block (`# The directives (lines) between "BEGIN …" and "END …"
  are / # dynamically generated… / # Any changes…`). `extract_marker_block()`
  returned them verbatim while `payload_root()` does not contain them, so
  `needs_resync('root')` was true forever even though `status('root')` read
  `ok` (the stored hash was sha1 of the *unstripped* block). Every admin request
  `reconcile()` rewrote the 22 KB root file (green "re-synced" notice each load,
  OpenLiteSpeed rule desync) and re-armed `spfw_root_htaccess_check`, so the next
  request ran a loopback self-check + enforcement probe whose result carries
  `checked => time()` and re-persisted the whole 2.4 MB option. Fix: a new
  `strip_marker_instructions()` removes the *leading* run of `#` comments only
  when line 1 matches `/^# .*"BEGIN <marker>".*"END <marker>"/` — marker names
  are never translated, so a localized instruction body still strips, and our own
  payloads (which never open with a comment) and foreign edits elsewhere in the
  block are untouched. Core's `extract_from_markers()` was verified live to also
  drop blank lines (22 vs 24), which our payload carries between rule groups, so
  it is *not* a drop-in. Plus a hash self-heal in both `status()` branches: when
  disk ≠ stored hash but disk == the current payload, persist the fresh hash and
  return `ok` instead of crying `altered` — this converges upgraded installs with
  no version-gated migration. A foreign edit (disk ≠ payload) stays `altered`.

  **Bug 2 — lost-update clobbering of the shared option.** The file-monitor
  snapshot (14,762 sha256 entries, `spfw_settings` = 2,383,937 bytes live) lived
  *inside* the monolithic `spfw_settings` option. Every `SPFW_Settings::update()`
  from any writer (twice-daily scan, probe cache, settings save, fonts, CSP) is a
  read-modify-write of the whole option off a per-request static cache, so
  overlapping requests let the later writer resurrect a stale snapshot; the next
  scan re-reported the same diff — including transient mid-deploy files that no
  longer existed ("false updates on files I can't see on the server"). The same
  clobbering rolled back `*_htaccess_hash`, making `status()` report `altered`
  for files perfect on disk (the warning notice). Fix: a dedicated non-autoloaded
  `spfw_file_monitor_snapshot` option shaped `array('time'=>int,'entries'=>array)`,
  with `SPFW_Module_Hardening::get_file_snapshot()`/`save_file_snapshot()`
  accessors; `scan_wp_content()` and `rebuild_baseline_for_plugin()` route through
  them; `file_monitor_snapshot`/`file_monitor_last_scan` were dropped from
  `SPFW_Settings::defaults()` and `sanitize()`. Migration is two-path: a
  version-gated copy-out in `SPFW_Settings::get()` (runs before any sanitize in
  the same request can drop the raw keys) and a lazy fallback in the accessor for
  a read that races ahead of it. `save_file_snapshot()` re-reads the option at
  write time (scans are the only writers), so no stale-merge window remains.
  REST `get_settings()` injects `file_monitor_last_scan`/`_snapshot_count` into
  both the top level and the hardening group (the UI reads the group copy), and
  `uninstall.php` deletes the new option. Effect: `spfw_settings` shrinks to a few
  KB and every remaining shared-option write becomes cheap.

  **Gap 3 — the notice named nothing.** `maybe_show_notice()` bailed at the first
  offender; it now collects every `missing`/`altered` target and `render_notice()`
  appends a `<ul>` naming each managed file path (resolved per owning strategy:
  `htaccess` → `SPFW_Htaccess::path()`, `user_ini` → ini + guard) with its state.
  The Hardening-tab link is unchanged.

  **Tests:** extended `tests/Htaccess_Enforcement_Test.php` (core-shaped block
  extracts to `rtrim(payload)` with blank lines intact; upgrade-shape stored hash
  self-heals and `needs_resync()` converges; own-file stale hash heals while a
  foreign edit stays `altered` and unhealed) and added
  `tests/File_Monitor_Snapshot_Test.php` (both migration paths copy out exactly
  once; the shared option drops the snapshot keys on save; scan persists to the
  dedicated option and converges; baseline rebuild keeps scan time; notice lists
  files). New `__()`/`esc_html__()` strings in the notice, so the `.pot` was
  regenerated.

  **Deploy incident → boot-order guard.** The first 2.17.0 build fataled the
  live site: the `get()` migration referenced
  `SPFW_Module_Hardening::FILE_MONITOR_SNAPSHOT_OPTION`, but `get()` runs during
  `SPFW_Module_Core::register()` before the hardening module is required (and
  `activate()`/`deactivate()` load no module class at all), so
  `Class "SPFW_Module_Hardening" not found` killed every web request — and
  Novamira's control channel boots the same WP, which locked out recovery.
  Fixed with the literal option name + `update_option()`. The whole suite still
  passed because `tests/bootstrap.php` requires every class up front, hiding the
  load order. Added `tests/Boot_Order_Test.php` to close that blind spot: a
  subprocess mirrors `boot()`'s require order (settings + hardening layer, no
  module class) and runs the migration; a token scan asserts
  `class-spfw-settings.php` holds no executable `SPFW_Module_*` reference; a
  negative control proves the subprocess surfaces an undefined-class fatal.
  `tests/bootstrap.php` now guards its class-load block behind
  `SPFW_TEST_NO_AUTOLOAD_CLASSES`. Teeth verified by reintroducing the bad
  reference — both guards failed on line 448.

  **Live QA complete (test.onedog.solutions, corrected build redeployed).**
  `needs_resync('root') === false`, `status('root') === ok`, root marker block
  24 lines (was 27), stored root hash `5afac1ba…` == sha1 of the stripped block,
  and root `.htaccess` mtime/sha1/bytes unchanged across 7 requests (loop dead).
  Snapshot migrated to the dedicated non-autoloaded `spfw_file_monitor_snapshot`
  (14,762 entries, autoload off); `spfw_settings` shrank 2,383,937 → 6,744 bytes,
  embedded snapshot keys gone, version bumped to 2.17.0. Front end 200, wp-admin
  302, REST settings 401 (not 500), wp-cron 200. `vendor/bin/phpunit` 222 green
  (544 assertions, 7 pre-existing deprecations), `npx jest` 45 green, `php -l`
  clean.

- 2026-09-15 (smart file integrity alerts implemented, → 2.16.0): the file
  monitor emitted a false-positive email whenever a twice-daily scan happened to
  catch a legitimate plugin update mid-write, and it had no way to distinguish
  that from a real intrusion. All logic lives in
  `class-spfw-module-hardening.php`.

  **Directory-aware strictness (Phase 1).** `run_file_monitor_scan()` no longer
  emails the raw diff; it routes through a new `route_file_changes()` that
  partitions on the snapshot path prefix `scan_wp_content()` already writes.
  `uploads/` is Strict Mode — emailed immediately via `maybe_send_file_alert()`,
  bypassing the queue, because legitimate code almost never drops PHP there.
  Everything else (`plugins/`) is Smart Mode — handed to `queue_pending_alerts()`.

  **Baseline rebuild on legitimate update (Phase 2).** `handle_upgrader_complete()`
  hooks `upgrader_process_complete` (10, 2), guards on `action=update` +
  `type=plugin`, and per updated plugin calls `rebuild_baseline_for_plugin()` —
  the real internal re-hasher. It drops the plugin's existing snapshot entries
  then re-hashes the directory with the *exact* same extension filter, sha256,
  and `plugins/{slug}/…` key shape `scan_wp_content()` uses, so the next scan
  sees zero diff. `dirname()` on a root-level single-file plugin (`hello.php`)
  yields `.`, which is guarded out. This is the primary false-positive fix: an
  update that completes before the next scan never registers at all.

  **Debounce queue (Phase 3).** `queue_pending_alerts()` merges into the
  `spfw_pending_file_alerts` transient and arms one
  `wp_schedule_single_event()` for `spfw_dispatch_queued_alerts` at +900s
  (`FILE_MONITOR_DEBOUNCE`), only if not already scheduled.
  `clear_pending_alerts_for_plugin()` (called from the upgrader hook) filters out
  that plugin's queued paths and, if the queue empties, deletes the transient and
  cancels the dispatch event. `dispatch_queued_alerts()` emails whatever survives
  the window. This only matters for the race where a scan runs *during* an
  update, before the hook fires.

  **Two rate-limit keys.** `maybe_send_file_alert()` gained an optional
  `$cooldown_key` (backward compatible). Strict/uploads uses the existing
  `spfw_file_monitor_cooldown`; the queued dispatch uses a new
  `spfw_file_monitor_dispatch_cooldown`, so an uploads alert firing first cannot
  suppress a plugins alert leaving the debounce window moments later.

  **Toggle hygiene.** `handle_settings_change()` now clears the dispatch cron and
  pending transient when the monitor flips off, so a queued alert never outlives
  the toggle that armed it. All new hooks register only inside the existing
  `file_monitor_enabled` block. The REST `scan_files` endpoint still calls
  `scan_wp_content()` directly and never emails — unchanged.

  **No new translatable strings** (comments only; the existing alert strings are
  reused), so the `.pot` regen only bumps `Project-Id-Version` and line refs.
  `php -l` clean; `npm run build` succeeds (webpack 5.108.4). Added `*.zip` to
  `.distignore` — a stale release ZIP in the root was being nested inside every
  freshly built one. **Live QA still owed:** needs a real WP install to observe a
  scan-during-update race, the upgrader baseline rebuild, and the cron dispatch
  actually firing after 15 minutes.

- 2026-09-15 (server abstraction implemented, → 2.15.0, Step 18): four things
  the design did not anticipate, all found while building it.

  **The synthetic canary is wrong for `.user.ini`, and would have looked like a
  bug in the guard.** The design says the enforcement probe is "the most
  portable thing in the subsystem" and should be the single source of truth for
  every strategy. It is — but the *canary* is not portable, and that distinction
  nearly cost a working feature. `uploads_synthetic` requests a `.php` path that
  does not exist, because a server-level deny rule fires on the URL before the
  filesystem is consulted, making 403-vs-404 decisive. `auto_prepend_file` is
  not a server-level rule: PHP only loads the prepend when the server hands it a
  script that exists. Request a missing one and PHP-FPM answers "File not found"
  without the guard ever running, so a perfectly working guard reports 404 →
  `not_enforced`, permanently. The fix is a real canary file the guard refuses.
  That also turned out to be the missing half of open question (b): with a file
  that exists, 500 becomes distinguishable from both 403 and 200, which is
  exactly the survival signal the probe was said to lack.

  **Scoping `.user.ini` to uploads dissolved most of question (b) rather than
  answering it.** The design treats "a wrong path fatals every PHP request in
  that tree" as a hazard to be mitigated with a self-test. It is — but only
  where the tree has legitimate PHP in it. In uploads it does not: refusing all
  PHP there is the entire goal, so the blast radius of a broken prepend is the
  set of requests that were to be refused anyway. `plugins/` is where the hazard
  is real, and the acceptance criterion had already scoped the mechanism to
  uploads. Reading the acceptance criterion as the answer to the open question
  turned a hard problem into a bounded one.

  **`has_action()` is what makes cache staleness honest.** The design frames
  cache staleness as "rendered pages differ from current behavior" with a purge
  as the remedy. The wrinkle is that this plugin already fires
  `litespeed_purge_all` after every settings save, so naively stamping a purge
  timestamp there would make every site report itself fresh — including the
  nginx FastCGI and CDN sites where that action reaches no listener at all and
  the stale pages keep being served. The clock is only closed when
  `has_action()` confirms someone was listening; otherwise the card says the
  purge is the admin's to perform. A silent no-op recorded as success is the
  same class of false assurance as an `.htaccess` nothing reads.

  **The guard's behavior is testable, and was worth making testable.** Every
  nginx claim in this step is documentation-derived, but the guard itself is
  plain PHP and can be run. A subprocess test executes it as
  `auto_prepend_file` against planted, whitelisted and outside-the-tree scripts.
  It needed one accommodation: the guard declines to act under CLI, because a
  `.user.ini` is never read there and WP-CLI must not be refused, so an
  `SPFW_GUARD_SELFTEST` env check opts back in. It can only make the guard
  stricter, never looser, and nothing reachable over HTTP can set it. Given the
  Step 14/15 pattern — treat the unobserved as unconfirmed — converting one
  documentation claim into an executed one was worth the small contrivance.

  Two smaller notes. The `.pot` had drifted: it was still stamped 2.13.0, so
  2.14.0's strings were never extracted; regenerating for 2.15.0 picks up both,
  which is why that diff is larger than this step's string count. And
  `tests/bootstrap.php` gained a filter-override registry, because the CLI test
  runner is definitionally not a FastCGI SAPI and `supports_user_ini()` could
  not otherwise be made true.

- 2026-09-14 (font-loader carry-over implemented, → 2.14.0, Step 19): replayed
  the six commits from `claude/cors-font-loader-errors-01cd2j` @ `d4b2b13` onto
  `main` per `FONT_LOADER_MERGE_PLAN.md`. No merge was run; the branch stays
  unmerged and is now superseded.
  **The plan's per-file sizing held.** `FontsSettings.jsx` and
  `class-spfw-module-fonts.php` came across wholesale; the other four files
  took one hunk each and every anchor was still where the plan said. All four
  hazards were real and all four were handled as specified: `preload_local_fonts()`
  now builds its href from `rendered_base()` and sits inside the `! $is_scan`
  guard, the migration is gated on `< 2.14.0`, and the failure-path refetch uses
  `mergeServerSettings`.
  **Three deviations from the plan, all small.** (1) The plan put the
  `fonts_runtime` rationale in an inline comment above the REST assignment; a
  comment there splits phpcs's alignment group and added two
  `MultipleStatementAlignment` warnings, so it moved into `runtime_info()`'s
  docblock instead. (2) `package.json`'s `version` was bumped to 2.14.0 — the
  plan's file list omitted it, but every release in this repo bumps it. (3) The
  plan asked for the jest addition only in `settings-merge.test.js`; four render
  smoke tests for `FontsSettings` were added to `renders.test.js` too, since the
  component was replaced wholesale and that file exists precisely because a
  build succeeding is not evidence the screen renders.
  **Verified (static only):** `php -l` clean; PHPUnit 136 → **161 tests / 352
  assertions**, all green, twice from a clean state; Jest 36 → **42**;
  `npm run build` and `lint:css` clean; phpcs 87/150 against `main`'s 88/149
  (`class-spfw-settings.php` unchanged at 24/66 despite ~140 new lines; the
  fonts module's one error became a warning — the purge loop's hook name is now
  dynamic). The H1 regression test was checked by reverting
  `preload_local_fonts()` to `fonts_url()` and confirming it fails.
  **A test-hygiene bug in the new suite, found and fixed:** the
  unwritable-uploads test puts a regular file where the fonts directory belongs.
  When that test failed mid-run the file survived, and every later test silently
  failed to write — a poisoned run that reads exactly like a code regression.
  `clear_fonts_dir()` now clears that case, so the suite cannot corrupt itself.
  **Not verified:** nothing was run against a WordPress install. The live QA in
  the plan's §8.2 is entirely outstanding and is recorded under Open questions.

- 2026-09-14 (release packaging is a committed script now, `tools/make-zip.php`):
  the 2026-09-08 entry below noted there was no packaging script — `.distignore`
  existed but nothing consumed it — and said it would be worth writing one if
  packaging recurred. It has, so it is written. `php tools/make-zip.php` applies
  `.distignore` with its two pattern kinds kept distinct (bare top-level names
  resolve against the plugin root only; globs match a basename at any depth —
  conflating them either drops a nested directory that belongs in the release or
  ships stray `.DS_Store` files), writes every entry under the
  `simple-performance-for-wordpress/` root wrapper that makes WordPress offer an
  overwrite rather than a second copy (the 1.11.1 fix), and takes the version
  from the plugin header so the filename cannot disagree with what WordPress
  reports once installed. It refuses to build when `build/index.js` or
  `build/index.asset.php` is missing: `build/` is gitignored but must ship, and
  a ZIP without it installs cleanly and then renders a blank settings screen.
  The 2.14.0 archive is 25 files / 205 KB, verified to carry `build/` and to
  omit `src`, `tests`, `tools`, `vendor`, `node_modules`, `STATE.md` and the
  plan files.

- 2026-09-14 (**correction: CI's PHPUnit job is NOT broken** — an earlier entry
  in this session said it was): while implementing Step 19, `composer install`
  failed with `fatal: reference is not a tree: 0e8c1d19…` for `phpunit/phpunit`
  10.5.64, and composer's own hint ("maybe the tag was recreated?") was taken at
  face value and written up here as a CI break on `main`. **That was wrong.**
  `git ls-remote --tags` shows `refs/tags/10.5.64^{}` still resolving to exactly
  `0e8c1d19cea35ad97d4887f363d07c78e30fbf06` — the tag was never recreated and
  the committed lock is correct. A clean `composer install` against the
  **unmodified** `composer.lock` succeeds, and `composer test` (what CI runs)
  passes 161 tests / 352 assertions.
  **Actual cause, local to the build sandbox:** this environment's egress policy
  blocks `api.github.com` (403), so every dist download fails with "Could not
  authenticate against github.com" and composer falls back to git source, which
  works. The one-off "not a tree" happened because two composer processes were
  racing the same cache — one `composer install` had been launched in the
  background and a second was run in the foreground before it finished — so the
  git fallback read a half-synced object store. Nothing was committed to fix it,
  because there is nothing to fix; the earlier lock churn (three unrelated
  transitive dev-dep bumps from `composer update phpunit/phpunit`) was correctly
  reverted and stays reverted.
  **Rule for the next session:** composer's "maybe the tag was recreated"
  is a guess, not a diagnosis. Check `git ls-remote --tags` against the locked
  reference before touching the lock, and never run two composer processes over
  one cache.

- 2026-09-14 (`npm run lint:js` has drifted on `main`, not caused by Step 19):
  it fails with 265 prettier errors across seven components
  (`CoreSettings`, `DatabaseSettings`, `HardeningSettings`, `OptionCleanerSettings`,
  `PhpWhitelistCard`, `App`, `CspPolicyCard`). Verified by stashing this change
  and re-running on a clean tree. CI runs php-lint, phpcs (continue-on-error),
  phpunit and build — not `lint:js` or `test:js` — which is how it went
  unnoticed. Step 19 leaves it at 264 (the replayed `FontsSettings.jsx` fixes
  one); every file Step 19 adds or replaces is lint-clean. Worth its own commit
  rather than being folded into a feature change.

- 2026-09-14 (font-loader carry-over planned, → Step 19, `FONT_LOADER_MERGE_PLAN.md`):
  the branch audit earlier the same day left
  `claude/cors-font-loader-errors-01cd2j` @ `d4b2b13` unmerged and called for a
  dedicated session. This is that session's plan; no code was written.
  **The audit's sizing was pessimistic in a useful direction and wrong in one
  detail.** Per-file divergence since the fork (`84ac510`) turns out to be
  minimal: `src/components/FontsSettings.jsx` is byte-identical to the fork
  point on `main`, and `includes/modules/class-spfw-module-fonts.php` differs by
  41 lines in one commit. The audit attributed the module's drift to the 1.7.1
  variable-font dedupe; that is wrong — 1.7.1 predates the fork and is on both
  sides. The real drift is `b96a499` adding `preload_local_fonts()`, and it is
  also the single most dangerous thing about this port (below). Six conflicting
  files, four of which take one hunk each with every anchor intact.
  **Four hazards found, all postdating the branch's fork, two silent:**
  (1) `preload_local_fonts()` builds hrefs from `fonts_url()` — absolute and
  fully-qualified — and `rel="preload" as="font"` is fetched in CORS mode, so a
  moved site would get a correctly root-relative `fonts.css` and `<head>`
  preloads still on the old origin: the reported bug, reintroduced through a
  path the fix never touches. Must use `rendered_base()`.
  (2) the portability migration gates on `version_compare( $stored_ver, '1.13.0', '<' )`;
  against a 2.13.0 install that is dead code, so the migration never runs and no
  existing site is healed — passing a fresh-install test while doing nothing in
  the field. Re-gate to 2.14.0.
  (3) `register()`: the branch stands `serve_local_fonts` and
  `remove_google_resource_hints` down during a scan loopback (the 1.15.0 fix);
  `main` added a third hook to that block, which belongs under the same guard.
  (4) the branch's failure-path refetch calls `setSettings()` with a raw server
  payload — the exact bug `src/lib/settings-merge.js` was added in 2.8.0 to
  prevent. Use `mergeServerSettings()`.
  A fifth is accepted knowingly: `last_scan_report`/`rendered_for` live inside
  the `fonts` group, which is in `PERSISTED_GROUPS`, so both ride every settings
  POST and join the dirty fingerprint. Traced through `pendingEdits()` nothing
  goes permanently dirty and the worst case is one redundant regeneration; the
  real gap is that `last_scan_report` is stored as a raw array partly derived
  from remote HTTP responses and needs deep sanitization, which phpcs in CI will
  want anyway.
  **Not verified here:** nothing was run against a live WordPress, and the
  branch's own live QA was never completed (its session could not reach the
  staging site). The plan carries four unverified field checks forward — notably
  that the `litespeed_purge_all_ucss`/`_ccss`/`_cssjs` hook names have never
  been confirmed against a live LSCache install, and a wrong name is a silent
  no-op indistinguishable from success — plus two new ones from hazards (1) and
  (2). Step 19 must not be marked ✅ on static tests alone.

- 2026-09-14 (branch audit): no open PRs exist on the repository — every session
  in this line has pushed a branch and merged it to `main` directly — so "are
  all PRs merged" answers itself and the real question is which *branches* carry
  unmerged commits. Two did. `claude/cors-font-loader-errors-01cd2j` is real
  work and is recorded under Open questions above.
  `claude/wordpress-speed-hardening-ae1kb6` @ `f18cd1e` (2026-08-01) is
  **superseded and slated for deletion — still present, see below**: one commit
  adding `SPEED_AND_HARDENING_PLAN.md`, a 658-line
  roadmap of 19 items across five phases (1.13.0 → 2.0.0). Every one of the 19
  has since shipped — checked by grepping `main` for each feature's marker
  (`disable_block_css`, `streamline_dashboard`, `disable_app_passwords`,
  `generic_login_errors`, `remove_users_sitemap_provider`, `preload_local_fonts`,
  `protect_sensitive_files`, `block_xmlrpc_file`, `security_headers`,
  `permissions_policy`, `add_admin_security_headers`, `disable_wp_cron`,
  `speculation_rules`, `disable_search`, `disable_scaled_images`,
  `csp_tighten_script_src`, `export_settings`, `import_settings`, plus
  `.github/workflows/ci.yml` and `phpcs.xml.dist`), all present. It merged
  cleanly, which is precisely why it was worth checking rather than merging:
  it would have added a plan for finished work plus a STATE.md paragraph
  asserting "No code from that plan has been implemented yet." The SHA is
  recorded here because a deleted branch's commits stay reachable by SHA — `git
  fetch origin f18cd1e` recovers it if the doc is ever wanted.
  **The deletion did not happen in this session.** `git push origin --delete`
  was refused with HTTP 403 (the agent proxy reported no relay failures, so this
  is the credential: it grants push but not ref deletion). The branch is still
  on the remote and a repo admin has to remove it — one click in the GitHub
  branches view, or `git push origin --delete
  claude/wordpress-speed-hardening-ae1kb6` from a normally-authenticated clone.
  Until then the audit finding stands but the cleanup does not.

- 2026-09-08 (logged-out visitors lost dependent stylesheets, → 2.12.2, branch
  `claude/funny-lamport-589dr7`): reported as "the file hardening breaks
  variations and checkout for logged-out users", with paired screenshots of the
  same product page in incognito and logged in. The hardening `.htaccess` files
  were not involved. The difference between the two screenshots is purely CSS:
  incognito rendered browser-default-width `<select>` controls and left the Font
  select visible next to the swatch images that are supposed to replace it, so a
  stylesheet was missing for anonymous visitors and present for the admin.
  **Root cause:** `SPFW_Module_Core::maybe_deregister_dashicons()` called
  `wp_deregister_style( 'dashicons' )`, gated on `! is_user_logged_in()`.
  Deregistering removes the handle from the registry, and
  `WP_Dependencies::all_deps()` then drops every enqueued item whose deps are
  not all registered — "item requires dependencies that don't exist" — silently,
  with no notice and no console error, taking anything that depends on those
  items with it. So the toggle's ~28 KB saving also removed whichever add-on /
  variation-swatch stylesheet declared `dashicons` as a dependency. Required
  add-on fields could not be completed, which is why the report reached us as a
  checkout failure rather than a styling one.
  **Why it was hard to see:** `disable_dashicons` defaults to **on**, and the
  removal applies only to logged-out visitors — so the site renders correctly
  for the admin looking at it and broken for every customer. It is also the
  ONLY code path in the plugin that removes a front-end asset for logged-out
  visitors and not for logged-in ones (`grep is_user_logged_in` over
  `includes/`: this, the CSP exclusion, and the REST auth gate), which is what
  made the attribution decisive rather than a guess.
  **Fix:** `wp_dequeue_style( 'dashicons' )`. It takes the same saving —
  nothing needs it, nothing prints it — and when a queued stylesheet does
  declare it as a dependency WordPress resolves and prints it, which is the
  correct outcome because that dependent needs it. The method is renamed
  `maybe_dequeue_dashicons()`; the old name is kept as a delegating alias so a
  site that unhooked it by name is not silently left on a dead callback.
  **Decisions:** (1) Dequeue rather than "deregister only when nothing depends
  on it": a dependency added after our priority-100 hook would defeat the
  scan, and dequeue gets the same answer with no scan. (2) The logged-out gate
  is kept — `wp_dequeue_style()` would strip the admin bar's icons for
  logged-in users, since the bar enqueues the handle directly. (3) The test
  bootstrap grew recording stubs for `add_action`, `wp_dequeue_style`,
  `wp_deregister_style` and `is_user_logged_in`, plus `remove_action` /
  `remove_filter` / `is_admin` no-ops so `SPFW_Module_Core::register()` can be
  called under test at all; `add_action` was previously an empty function, so
  no existing test depended on its return.
  **Not fixed here (same footgun, different blast radius):**
  `deregister_embed_script()` calls `wp_deregister_script( 'wp-embed' )` on
  `wp_footer` priority 1, before footer scripts print, so a footer script
  declaring `wp-embed` as a dependency would be dropped the same way. Left
  alone because it applies to logged-in and logged-out visitors alike and so
  cannot be the reported bug, and because almost nothing depends on `wp-embed`
  — but it is the same defect and should get the same treatment. **Done in
  Step 16 (2.12.3), at the user's request once 2.12.2 was field-verified.**
  **Verified in the field (2026-09-09):** confirmed fixed on the reporting site
  after a graceful OpenLiteSpeed restart and a full cache purge.
  **One false lead worth recording, because it cost a round trip and will
  recur.** Between installing the fix and the restart/purge, the product page
  threw `Uncaught (in promise) {code: 0, details: []}` from WooCommerce PayPal
  Payments' button script on page load, and Add to Cart stayed broken. It read
  like a second, separate bug — the page was even excluded from the page cache
  — and it survived a deactivate/reactivate. It was neither: it cleared with
  the restart and full purge and needed no code change. The lesson is the
  2.12.0 one arriving from the other direction: on OpenLiteSpeed a fix is not
  observable until the server has reloaded AND every stored copy of the page is
  gone, and a page-level cache exclusion does not imply the other caches (UCSS,
  CCSS, combined JS/CSS) are clear. Until both have happened, a leftover
  symptom is evidence of nothing. Diagnosis notes from that detour, kept only
  so the next session does not re-derive them: `code: 0` with an empty
  `details` is ppcp's non-PayPal-API branch (a plain PHP exception), and a
  WordPress REST error is never that shape — its `code` is always a string —
  which is what ruled the REST module out.

- 2026-09-08 (CI red on `main`, pre-existing): `PHPUnit Tests (8.0)` has been
  failing on every recent `main` run (`1a7fe32`, `fda55bb`, `3b70ace`,
  `ab48a33`, `e7be924`, `eb22647` — six for six). It is not a test failure:
  `composer install` aborts in resolution because `composer.lock` pins PHPUnit
  10.5.64 whose `sebastian/*` deps require PHP >= 8.1, while the matrix runs
  8.0 and the plugin header declares `Requires PHP: 8.0`. `composer.json`
  permits `^9.6 || ^10.5`, but `install` always honors the lock, so the `^9.6`
  alternative is never reached. Fail-fast then cancels the 8.2/8.3 legs, which
  makes the run look worse than it is. Two candidate fixes are written up on
  PR #5: `composer update` in the phpunit job (keeps 8.0 coverage, loses
  lockfile fidelity in CI), or dropping 8.0 from the phpunit matrix only (keeps
  the lock, narrows what `Requires PHP: 8.0` is actually verified against).
  Deliberately NOT applied here — it is a CI/dependency policy change, outside
  the 2.11.0 fix, and the maintainer's call. Note `phpcs` is
  `continue-on-error: true`, so it can never redden the run.

- 2026-09-08 (release packaging): there is no packaging script in the repo —
  `.distignore` exists but nothing consumes it, and `rsync` is absent from the
  build container, so the ZIP was assembled with a short Python walk that
  applies `.distignore` (top-level path prefixes plus basename globs at any
  depth) and writes every entry under a `simple-performance-for-wordpress/`
  root wrapper, which is what makes WordPress treat an upload as an overwrite
  of the existing plugin rather than a new one (the 1.11.1 fix). `npm run
  build` must run first: `build/` is gitignored but ships in the release. The
  2.11.0 archive is 25 files / 177 KB and correctly omits `src`, `tests`,
  `tools`, `vendor`, `node_modules`, `STATE.md`, and the composer/npm/webpack
  config files. Worth turning into a committed script if packaging recurs.

- 2026-09-08 (LiteSpeed compatibility, → 2.11.0): the 2.10.0 whitelist was
  never correct on Apache or LiteSpeed Enterprise, only on OpenLiteSpeed. The
  allow-then-deny RewriteRule chain is a *rewrite*-layer decision, and
  `[L]` ends only the rewrite pass — authorization runs afterwards and the
  `<FilesMatch> … Require all denied` block refused the file regardless. It
  looked correct because the one server we tested on (OLS) ignores
  `<FilesMatch>` entirely, so the rewrite chain was the only thing running.
  The fix relies on Apache merging `<Files>`/`<FilesMatch>` in source order,
  last match winning, so the grant is emitted *after* the deny.
  Considered and rejected: `<If "%{REQUEST_URI} =~ …">`, which would express
  the path directly instead of a basename, but requires `AllowOverride All`
  and 500s a vhost without it — the same constraint that keeps
  `Options -Indexes` out of these payloads. Path precision instead comes from
  the existing RewriteCond chain, which still answers the same basename at any
  other path with `[F,L]`.

- 2026-09-08 (allow-canaries, → 2.11.0): `shape_enforcement_result()` gained a
  per-canary `mode`. An allow-mode row deliberately moves neither
  `$any_enforced` nor `$any_bypassed`: a whitelisted file is reachable both
  when the rules work as intended *and* when the server ignores .htaccess
  entirely, so it carries no information about the vhost-level
  `htaccess_honored` verdict. It sets a separate `whitelist_blocked` flag
  instead. Note that all whitelist rows share the `whitelist` target key, so
  they carry a per-row `label` and the React list key had to become
  `target:label` — `derive_enforcement()` in the REST layer collapses them to
  one entry, which is harmless because no card reads that key.

- 2026-09-08 (whitelist charset, → 2.11.0): whitelist paths are interpolated
  into both a RewriteCond pattern and a `<Files "…">` argument, so a quote
  would produce an .htaccess that 500s the directory. The sanitizer now
  restricts them to `[A-Za-z0-9._/-]`, and `payload_deny_php_for_target()`
  re-checks independently — the sanitizer only runs on save, so values stored
  before this release would otherwise reach the payload unchecked.

- 2026-09-08 (env note): `vendor/bin/phpcs` ships with no `installed_paths`
  configured in a fresh clone, so it fails with "Referenced sniff WordPress
  does not exist" until you run
  `vendor/bin/phpcs --config-set installed_paths vendor/wp-coding-standards/wpcs,vendor/phpcompatibility/php-compatibility,vendor/phpcompatibility/phpcompatibility-paragonie,vendor/phpcompatibility/phpcompatibility-wp,vendor/phpcsstandards/phpcsutils,vendor/phpcsstandards/phpcsextra`.
  Not a code issue; recorded so the next session does not read it as a
  regression. Baselines to compare against: PHPCS 88 errors / 161 warnings,
  `lint:js` 266 problems.

- 2026-09-08 (2.8.1 version bump): released as 2.8.1 rather than re-cutting
  2.8.0, because a 2.8.0 package had already been handed over during the
  session — including one build carrying the Hardening-tab render crash. Same
  version number would not have prompted an update on an install already
  holding 2.8.0. **No code difference from the final 2.8.0 build**; the
  changelog entry says so rather than inventing a delta.

- 2026-09-08 (upgrade-compatibility removal, → 2.9.0): the probe + cleanup
  feature shipped in 2.6.0 was removed wholesale at the user's direction — it
  had done its job (the real cause was orphaned `upgrade-temp-backup` debris,
  not SPFW) and was no longer needed. Removed: `UPGRADE_DIRS`, the eleven probe/
  shape/cleanup methods in `SPFW_Module_Hardening`, the two REST routes and
  handlers, the `upgradeCheck`/`isCheckingUpgrade`/`isCleaningUpgrade` state and
  handlers in `App.jsx`, the card + results panel + `CheckPill` in
  `HardeningSettings.jsx`, and `tests/Upgrade_Compat_Check_Test.php`.
  **Decisions:** (1) historical changelog entries for 2.6.0 were kept and
  annotated "(Removed in 2.9.0.)" rather than rewritten, and the 2.6.0 decision
  log entry below was annotated likewise, so the record of *why* the probe
  existed survives its removal; (2) the 2.8.0 changelog line listing
  side-effect endpoints was edited to drop the two removed routes, since that
  line describes current behavior; (3) stale cross-references in comments
  (`mirrors run_upgrade_compat_check()` in the enforcement probe docblock, the
  `shape_upgrade_check_result()` mention in `Htaccess_Enforcement_Test.php`) were
  rewritten rather than left dangling; (4) `package.json` version was brought
  into line at 2.9.0 — it had been pinned at `1.0.0` and never tracked the
  plugin version, so this aligns it going forward; (5) `.pot` regenerated via
  `tools/make-pot.php` (475 entries, down from 497) so the removed strings no
  longer ship. **Verified:** `npm run build` clean; PHPUnit 71 tests / 155
  assertions (was 82 tests before the 11 removed upgrade-check tests); PHPCS and
  `lint:js` identical to their pre-existing baselines; repo-wide grep shows zero
  runtime references to the removed symbols; ZIP packaged per `.distignore`
  with the top-level `simple-performance-for-wordpress/` wrapper.

- 2026-09-08 (CSP cache coherence + a shipped render crash, → 2.8.0, same
  branch): the last two Part E items, plus a regression this session
  introduced and shipped.
  **The regression, first, because it matters most:** the connect-src commit
  placed `const gaps = connectSrcGaps( directives )` ABOVE `const directives =
  hardening.csp_directives || {}` in `CspPolicyCard.jsx`. Webpack compiles a
  temporal-dead-zone reference without complaint; it throws only at render, so
  `npm run build` succeeding proved nothing. The Hardening tab raised
  `ReferenceError: Cannot access 'directives' before initialization` and did
  not render. That went out in a ZIP and was merged to `main`. Fixed by
  reordering, and — since a green build is evidently not evidence the admin
  screen loads — `src/components/test/renders.test.js` now mounts each
  component. Verified the test actually catches it by running the suite against
  the shipped file: all five CspPolicyCard cases fail with that exact error and
  pass on the fix. **Lesson for future sessions: a webpack build is a syntax
  check, not a smoke test. Run `npm run test:js`.**
  Making that possible needed `jest.config.js`, mapping `@wordpress/element` to
  `react` (the former is a webpack external, not an installed package; the
  latter is a thin re-export and IS installed). `react`/`react-dom` were
  promoted from transitive to explicit devDependencies, since the test imports
  them directly and `import/no-extraneous-dependencies` is right to object.
  **Item 1 — `csp_exclude_logged_in` vs page caching.** The exclusion was
  decided at generation time and then cached with the response. Two directions,
  only one of which PHP can fix. The fixable one is the one that matters: a
  page generated for a logged-in user carries NO header, and if the cache
  stores it, that headerless copy is served to logged-out visitors for the rest
  of the TTL — the policy silently stops applying to exactly the people it
  protects, and nothing is reported because no header was sent. Such responses
  are now marked uncacheable (`DONOTCACHEPAGE` plus LiteSpeed's
  `litespeed_control_set_nocache`). The unfixable direction — a logged-out
  entry served to a logged-in user by a CDN not varying on the login cookie —
  cannot be addressed from PHP, because PHP never runs on a cache hit; that is
  stated in the method docblock and in the toggle's UI copy rather than
  pretended away. Cost: with logged-in page caching enabled, front-end pages
  are uncached for logged-in users while this toggle is on. Correctness over
  hit rate for a small population, and the copy says so.
  **Item 2 — window expiry.** `csp_collect_until` lapsing was previously just a
  timestamp going stale, so pages cached while it was open kept advertising
  `report-uri` and browsers kept POSTing to an endpoint answering 403 — the
  per-report uncacheable bootstrap the time-boxed window exists to prevent.
  `set_csp_collection()` now schedules `CSP_EXPIRE_CRON` for the deadline plus a
  minute; the handler zeroes the setting and purges. Registered unconditionally
  rather than behind `csp_enabled`, because a window outlives the toggle that
  opened it, and backed by an `admin_init` catch-up for installs where WP-Cron
  is unreliable (a single read of already-cached settings when idle).
  `deactivate()` clears it, along with the file-monitor scan, which had been
  left scheduled.
  **Deviations:** (i) `prevent_page_caching()` is not unit-tested — it defines
  a constant, so a second call in the same process is a no-op and the test
  would be order-dependent. Covered by reading, not by assertion. (ii) The
  three new third-party names (`DONOTCACHEPAGE`,
  `litespeed_control_set_nocache`, `litespeed_purge_all`) take `phpcs:ignore`
  with reasons, keeping the project total at its baseline. Note the
  inconsistency: pre-existing `litespeed_purge_all` calls in
  `class-spfw-rest-settings.php` and `class-spfw-module-fonts.php` are NOT
  ignored and sit inside the baseline count.
  **Verified:** 82 PHPUnit tests / 246 assertions (4 new); 26 JS tests across 3
  suites (6 new render smoke tests); phpcs unchanged at 97E/161W;
  CspPolicyCard.jsx lint total unchanged at 68 with zero errors on added lines;
  lint:css clean; build succeeds; `.pot` unchanged at 510 msgids, one string
  reworded.

- 2026-09-08 (connect-src gaps + silent token truncation, → 2.8.0, same
  branch): closing the Part E item flagged during the CSP work — `connect-src`
  is an explicit allowlist while `frame-src` carries the payment origins, so
  enforcing would break checkout.
  **The blocker found first:** `sanitize_csp_directives()` capped each directive
  at **15** tokens and truncated silently. The reporting site's live
  `connect-src` was at exactly 15 (`'self'` + 14 tracker origins), so any
  payment origin added to it would have been dropped on save and the "fix"
  would have done nothing, invisibly. Raised to `CSP_MAX_TOKENS = 30` (a named
  constant, no longer a magic number), and the builder now warns when a
  directive reaches the cap. Wildcard host sources already survived
  sanitization (`^(https?://)?(\*\.)?...`), which matters because the vendors'
  own guidance is written in wildcards and they are how a policy stays under
  the cap — pinned by a test so a future sanitizer tightening cannot silently
  break the vendor lists.
  **Decisions:** (1) The gap is detected structurally rather than waited for.
  The Allow flow writes a reported origin into the directive that reported it,
  which is correct but incomplete for an SDK that loads a frame first and calls
  its API only at the payment step — that second violation may never be
  reported on a site nobody test-buys from, so a clean violation log reads as
  "safe to enforce" when it is not. `connectSrcGaps()` checks the policy
  directly: if any of a provider's origins is already present anywhere (proof
  the site uses it) and its connect-src origins are not, the card says so, in
  amber while report-only and red while enforcing, with a one-click fix.
  (2) Provider lists live in `src/lib/csp-bundles.js`, pure and unit-tested,
  and are labelled in the UI as a starting point rather than a guarantee —
  integrations differ (PayPal Fastlane pulls in Braintree, Stripe address
  autocomplete pulls in Google Maps) and providers add hosts. The violation log
  stays authoritative. (3) Nothing is written to the stored policy without an
  explicit click: the gap fix and the new "Pre-fill payment provider origins"
  button are both admin actions, the latter behind a confirm like the existing
  tracker pre-fill.
  **Sourcing caveat:** `docs.stripe.com` is blocked by this environment's
  egress proxy, so the Stripe origins come from vendor guidance surfaced via
  web search rather than fetched from the docs directly; PayPal's wildcard
  recommendation was confirmed from its developer docs. Stripe's documented set
  is `js.stripe.com`/`*.js.stripe.com`/`hooks.stripe.com` (script/frame) and
  `api.stripe.com` (connect); `https://*.stripe.com` was added to connect-src
  to cover the telemetry hosts (`q.`, `errors.`) that appear in practice, and
  `m.stripe.network` for fraud detection, which no wildcard on `stripe.com`
  covers. Over-allowing a vendor's own origins is the safe direction of error
  here; under-allowing is what breaks checkout. **Worth re-verifying against
  Stripe's docs from an unblocked network before relying on it.**
  **Deviations:** (i) The plan said to extend the Allow action to offer
  connect-src alongside the reporting directive. The standalone gap check
  supersedes that and is strictly better — it fires whether or not a violation
  was ever reported, which is the whole failure mode. Allow is unchanged.
  (ii) `wp-scripts lint-js --fix <file>` ignores the path argument and
  reformats the default glob; it silently rewrote 8 unrelated component files
  and was reverted. **Do not use `--fix` in this repo** while the repo-wide
  prettier baseline is red — hand-format instead, or it buries the diff and
  rewrites the baseline CI runs `continue-on-error` against.
  **Still deferred:** `csp_exclude_logged_in` vs page caching, and purging when
  `csp_collect_until` expires on its own.
  **Verified:** 78 PHPUnit tests / 242 assertions (3 new); 20 JS tests across 2
  suites (12 new); phpcs full-project unchanged at 97E/161W; CspPolicyCard.jsx
  lint total unchanged at 68 with zero errors on added lines; new lib files
  lint clean; build succeeds; `.pot` 504 → 510, the 9 added strings and nothing
  else. Noted in passing (pre-existing, not fixed): `tools/make-pot.php` does
  not decode `\uXXXX` escapes, so the existing "visitors\u2019 browsers" msgid
  ships mangled; new strings use literal characters to avoid joining it.

- 2026-09-08 (unsaved-edit clobber on side-effect endpoints, → 2.8.0, same
  branch): follow-up to the dirty-tracking work above, fixing the pre-existing
  bug that work exposed. Seven endpoints persist something of their own and
  return the **full** settings payload — restore-htaccess, csp-report/collect,
  scan-fonts, scan-files, verify-htaccess — and
  `App.jsx` applied each one wholesale. Any edit the admin had made but not
  saved was discarded with no indication: toggle Report-Only, press "Start
  collecting", lose the toggle. Adding the dirty banner made this worse, not
  better — the banner would correctly go clean while the edit vanished.
  **Decisions:** (1) Two paths, not one. `commitSettings()` stays an
  authoritative replace for the four cases where the payload IS the new truth
  (initial load, Save, import, preset — the last two are destructive by
  intent and confirmed by the admin). The seven side-effect endpoints now go
  through `mergeServerSettings()`, which makes the payload the new saved
  baseline and layers pending edits back on top, leaving the form dirty.
  (2) Edits are diffed **per key**, not per group, so a payload that writes one
  key in `hardening` (a collection deadline) does not have to discard an
  unsaved edit to a different key in the same group. Values compare by
  `JSON.stringify` so `csp_directives` arrays/objects compare by value.
  (3) The helpers moved to `src/lib/settings-merge.js`, free of any WordPress
  or React import. That was forced rather than chosen: `@wordpress/element` is
  a webpack external (`wp.element`) and is not an installed package, so jest
  cannot resolve `App.jsx` and the helpers were untestable where they were.
  They are pure functions with nothing React-specific about them anyway.
  **Deviations:** the plan had no JS test layer; `@wordpress/scripts` already
  ships jest, so `npm run test:js` was added to `package.json` and
  `src/lib/test/settings-merge.test.js` covers the diff/merge behavior (8
  tests). No new dependency, no jest config file. `src/` is in `.distignore`,
  so none of it ships in the ZIP.
  **Verified:** 8 JS tests pass; 75 PHPUnit tests / 237 assertions unchanged;
  phpcs full-project total unchanged (97E/161W); the two new JS files lint
  clean and App.jsx has zero lint errors on added lines; `npm run build`
  succeeds.

- 2026-09-08 (WooCommerce Add to Cart breakage + CSP admin honesty, → 2.8.0,
  branch `claude/csp-generator-enforced-policy-7mriy7`): reported as "Report-Only
  is on but an enforced CSP is being emitted, and it is blocking Add to Cart".
  **The CSP half of the report was a misdiagnosis, and the plugin caused the
  misdiagnosis.** Live `curl -sI` on maddogproducts.com returned exactly one
  header, `content-security-policy-report-only`, freshly generated (no
  `x-litespeed-cache: hit`) — the emission logic was correct all along
  (`add_csp_header()` is the only CSP emitter; `security_headers` never emits
  one; nothing writes CSP into `.htaccess`). What made it look enforced:
  (a) the "Actual emitted header" panel printed a bare policy string with **no
  header name**, so report-only and enforcing are visually identical; (b) the
  panel only rendered when the emitted string differed from the built one, so it
  blinked in and out; (c) the settings screen is one form with a single Save and
  **no dirty tracking**, so a toggled-but-unsaved Report-Only switch disagrees
  with the server-derived panel directly beneath it; (d) `frame-ancestors 'self'`
  was emitted in report-only, where browsers ignore it and log a console error
  per page load — the error spam that anchored the whole diagnosis.
  **The real cause of the Add to Cart failure** was
  `SPFW_Module_WooCommerce::disable_scripts_styles()`: its dequeue list included
  `wc-add-to-cart` plus `jquery-blockui` and `js-cookie`, dropped on every page
  where `is_woocommerce() || is_cart() || is_checkout() || is_account_page()` is
  false. That is false for page-builder landing pages (the site runs Avada/Fusion),
  the front page, and posts using `[products]` — all of which render Add to Cart
  buttons. Confirmed on a live non-store page with JS combining off:
  `wc_add_to_cart_params` 0, `cart-fragments` 0, `blockUI` 0, `js.cookie` 0,
  `woocommerce` 11. The list was also internally inconsistent — it dropped
  `wc-add-to-cart` while leaving `wc-add-to-cart-variation` enqueued, so variable
  products ran a script with its dependency and data object both removed.
  **Decisions:** (1) The Add to Cart chain is now **never** dequeued by this
  toggle (`KEEP_SCRIPTS`), rather than trying to detect Add to Cart markup
  perfectly. No route conditional or content sniff can see a product grid a page
  builder renders through its own shortcode, so any heuristic that decides to
  drop the handler will eventually drop it on a page that needs it — and the
  failure is silent, with no console error. The handler is a few KB; the
  stylesheets and the cart-fragments request are where the savings are.
  (2) Content sniffing (`content_has_woo_markup()`, a pure static so it is
  unit-testable) and a `spfw_is_woo_page` filter were added anyway — they fix a
  second, quieter bug where a page with `[products]` kept its markup but lost
  WooCommerce's stylesheets and rendered unstyled.
  (3) `frame-ancestors`/`sandbox` are stripped from report-only headers via
  `REPORT_ONLY_IGNORED` + `remove_directives()`, and restored automatically when
  the policy enforces; `X-Frame-Options: SAMEORIGIN` covers clickjacking in the
  interim. Both `add_csp_header()` and `get_emitted_policy_preview()` apply the
  strip so the preview matches the wire byte for byte.
  (4) `csp_header_name()` is the single source for the header name, consumed by
  the header itself and by `get_settings()` (new `csp_emitted_header` and
  `csp_excludes_logged_in` fields) so the UI can never disagree with the wire.
  (5) `App.jsx` gained `savedSettings` + `commitSettings()` (every full-payload
  response advances both copies) and a `persistedFingerprint()` comparison over
  the six persisted groups only — the computed read-only fields (violation logs,
  scan results, probe state) change on their own schedule and would report the
  form as permanently unsaved. Unsaved state drives a footer banner, a
  `beforeunload` guard, and a line in the CSP panel.
  **Deviations:** (i) The plan proposed dequeuing `wc-add-to-cart-variation`
  alongside `wc-add-to-cart`; keeping the whole chain instead is strictly safer
  and makes the two lists trivially disjoint (asserted in the tests).
  (ii) The emitted-header panel was moved out of the builder-only branch to sit
  above "Violation reports", so Advanced/custom-mode users see the enforcing
  badge too — it was previously unreachable in custom mode.
  (iii) `tools/make-pot.php` takes `<root> <outfile>` as arguments; running it
  bare fatals. Noted here because the 2.7.0 entry does not say so.
  **Deferred (not this release):** `csp_exclude_logged_in` is decided at page
  generation and then cached with the response (`/shop/` returns
  `x-litespeed-cache-control: public,max-age=604800`), so the wrong visitor
  population can receive or miss the header; nothing purges when
  `csp_collect_until` expires on its own; and `connect-src` is an explicit
  allowlist missing `api.stripe.com`, `m.stripe.network` and `c.paypal.com`
  while `frame-src` carries the payment origins — that gap will break checkout
  on the day Report-Only is switched off, because the "Allow" flow only ever
  adds an origin to the directive that reported it.
  **Verified:** see the commit message for the test/lint/build results.

- 2026-09-08 (OpenLiteSpeed-compatible hardening payloads, → 2.10.0): the
  `.htaccess` payloads written by `SPFW_Htaccess` used only Apache authz
  directives (`<FilesMatch>`, `<Files>`, `Require all denied`,
  `Order allow,deny`, `Deny from all`). On OpenLiteSpeed these directives are
  ignored in `.htaccess` even when "Auto Load from .htaccess" is enabled; only
  `RewriteEngine`/`RewriteRule`/`RewriteCond` are honored. The root block, the
  blanket deny-PHP files, and the whitelist-aware deny-PHP files now emit
  `RewriteRule` denials first and keep the existing authz blocks as Apache
  fallbacks. The whitelist payload previously used a no-op `[L]` rule that
  relied on `<FilesMatch>` to perform the actual denial; it now uses an
  allow-then-deny chain (`RewriteCond` whitelist → `RewriteRule … [L]` →
  `RewriteRule … [F,L]`) so non-whitelisted PHP files are refused on OLS too.
  Subdirectory installs are handled by reusing `get_uri_base()` in the root
  `RewriteRule` patterns.
  **Decisions:** (1) Keep the authz directives; they remain effective on Apache
  and are harmless on OLS, and removing them would change behavior for the
  large Apache user base. (2) Add a one-time 2.10.0 reconciliation migration
  that calls `SPFW_Htaccess::reconcile()` so authored files are rewritten to
  the new payload automatically. (3) No new settings or toggles — this is a
  backward-compatible hardening improvement, not a user-facing choice.
  **Verified:** 77 PHPUnit tests / 172 assertions pass (6 new payload tests
  plus subdirectory-install coverage); `vendor/bin/phpcs` reports only the
  pre-existing baseline findings on the touched files (class-spfw-htaccess.php
  4E/0W, tests/Htaccess_Enforcement_Test.php 3E/1W, class-spfw-settings.php
  alignment warnings unchanged from HEAD); `npm run lint:js` reports the same
  pre-existing prettier/JSX-a11y errors in `src/components/HardeningSettings.jsx`
  with zero new errors on the changed string lines; `npm run build` succeeds;
  `.pot` regenerated to 475 entries with the two updated UI strings.

- 2026-09-07 (`.htaccess` enforcement honesty + root-block drift, → 2.7.0):
  two reports on the ott-dev LiteSpeed vhost. (a) Directory Hardening showed a
  green "Active" badge while `readme.html`/`license.txt` returned HTTP 200 and
  `wp-content/plugins/index.php` executed — the vhost has "Auto Load from
  .htaccess" effectively off, so the deny rules are inert, but
  `SPFW_Htaccess::status()` only checks *file present + sha1 == stored hash* and
  reported `ok`. (b) The root marker block had drifted (missing its
  `# group: block_xmlrpc` section) yet still read `ok`, because status compares
  disk to the *stored hash*, never to the payload the *current toggles* require
  (`payload_root()`); root was also excluded from `run_payload_migration()`, and
  the root card's Restore was mis-mapped to the plugins file. A latent gap was
  also closed: `register()` added the PHP `xmlrpc_enabled` filter only when
  `disable_xmlrpc && ! block_xmlrpc_file`, so with the server block inert,
  enabling it left XML-RPC protected by neither layer.
  **Governing constraint:** `readme.html`, `license.txt`, and
  `wp-content/plugins/*.php` are served directly by the web server (Apache/OLS
  `!-f` rewrite skip) — WordPress never bootstraps for those requests, so **no
  PHP hook can intercept them**; only `xmlrpc.php` bootstraps WP and is the one
  protection with a viable PHP path. The honest fix is therefore runtime
  detection + guidance, not a PHP fallback for the file rules.
  **Decisions:** (1) verify enforcement on demand and cache it — a loopback on
  every admin load repeats the cost 2.6.0 deliberately removed, and behind
  QUIC.cloud it risks false readings; one automatic read piggybacks the existing
  post-write root self-check (no new per-load loopback). (2) Enforcement is a
  *separate dimension* from `status()` — the integrity enum is consumed in three
  places (`get_settings`, `maybe_show_notice`, `class-spfw-mainwp-child.php`),
  so folding enforcement in would ripple the contract and conflate two concerns.
  (3) `reconcile()` silently self-heals only *authored* drift (on-disk sha1 ==
  stored hash but content differs from the freshly generated payload), matching
  `run_payload_migration()`'s philosophy — foreign edits are never clobbered
  (stay `altered` + Restore); it now includes root, which the migration skipped.
  (4) The XML-RPC PHP disable now runs whenever `disable_xmlrpc` is set, with
  the server block a performance optimization layered on top.
  **Deviations:** (i) the plan named two stored keys (`htaccess_enforcement`,
  `htaccess_enforcement_time`); only `htaccess_enforcement` is persisted — the
  timestamp lives in `htaccess_enforcement['checked']` and `get_settings()`
  derives `htaccess_enforcement_time` from it, because a 27-char stored key
  would exceed the hardening defaults array's longest key and re-anchor
  `WordPress.Arrays.MultipleStatementAlignment`, flagging ~22 unrelated entries
  (a PHPCS regression). (ii) The plan said to assert the Restore mapping "via a
  spy/stub on `SPFW_Htaccess::write`"; PHP cannot stub a static method and the
  real `write()` fatals on the unstubbed `WP_Filesystem`/`insert_with_markers`,
  so the mapping was extracted into a pure `resolve_restore_target()` static and
  unit-tested directly.
  **Verified:** 53 PHPUnit tests / 207 assertions pass (19 new in
  `tests/Htaccess_Enforcement_Test.php`; the 2 pre-existing CSP deprecations are
  unchanged); `vendor/bin/phpcs` reports byte-identical findings to the HEAD
  baseline on all four touched `includes/` files (htaccess 14E/0W, rest-settings
  5E/27W, settings 24E/65W, hardening 1E/14W); `npm run lint:css` clean;
  `npm run lint:js` has zero errors on the 343 added JSX lines (the repo-wide
  278-error prettier baseline is separately red and CI runs it
  `continue-on-error: true`); `npm run build` succeeds (webpack 5.108.4) and
  `build/index.js` contains the new strings; `.pot` regenerated 470→495 entries
  via `tools/make-pot.php` (exactly one msgid dropped — the old
  `block_xmlrpc_file` copy intentionally replaced in Part D); ZIP packaged as
  `simple-performance-for-wordpress-2.7.0.zip` (32 files, top-level wrapper,
  structure identical to 2.6.0, no dev artifacts).
  **Part E (live ott-dev vhost remediation) is approval-gated and was NOT
  executed** — this is a code-only change; it needs explicit go-ahead + host
  access (see Next action).

- 2026-09-07 (upgrade-compatibility probe, → 2.6.0, removed in 2.9.0): plugin
  installs/updates were reported failing with "Could not move the old version to
  the upgrade-temp-backup directory" (EventKoi) and "Filesystem error. A
  directory could not be read" (Novamira) while file-protection toggles were on,
  and the hardening `.htaccess` rules were blamed. **They were not the cause.**
  Both messages come from pure PHP `WP_Filesystem` calls inside
  `WP_Upgrader::move_to_temp_backup_dir()` and `WP_Upgrader::run()`;
  `.htaccess` governs HTTP requests only and cannot make `rename()` or
  `opendir()` fail. SPFW attaches no hooks to the upgrader.
  Live forensics confirmed ownership/permissions healthy (PHP user owns and can
  write every directory, `direct` filesystem method) and found the real cause:
  **5 orphaned leftovers stranded in `wp-content/upgrade-temp-backup/plugins/`**
  by an interrupted bulk-update run, which later runs then stumbled over.
  A contributing factor was also found and fixed —
  `maybe_run_root_self_check()` fired a 10-second blocking loopback
  `wp_remote_get()` on `admin_init` during update requests, stealing execution
  budget from already-long bulk-update runs.
  **Decisions:** (1) ship a diagnostic that replays the upgrader's exact
  operations rather than change the hardening payloads on a hunch;
  (2) the self-check now *defers without consuming* its pending flag on
  update/upload requests — deliberately **not** moved to cron, because a broken
  root `.htaccess` would also break the `wp-cron.php` loopback and defeat the
  500-error rollback safety net; (3) leftover debris is reported as
  `stale_total` and deliberately excluded from the `pass` verdict, since a
  directory can be fully writable and still hold orphans — conflating the two
  would make the report unreadable; (4) `shape_upgrade_check_result()` is pure
  (no filesystem, WordPress, or translation access) so the verdict logic is
  unit-testable without an install; (5) added a cleanup endpoint beyond the
  original plan scope, because forensics proved debris is the actual cause and
  a diagnostic with no remedy would be incomplete.
  **Removed in 2.9.0:** the probe, cleanup action, and their REST endpoints
  were removed from the plugin after the feature became unnecessary.
  **Verified:** 34 PHPUnit tests / 141 assertions pass (12 new);
  `vendor/bin/phpcs` reports byte-identical findings to the HEAD baseline
  (6 errors / 41 warnings) despite ~500 added PHP lines; `npm run lint:css`
  clean; `npm run build` succeeds (webpack 5.108.4); zero `lint-js` errors on
  the 354 added JSX lines (the repo's prettier baseline is separately red and
  CI runs it `continue-on-error: true`).

- 2026-09-07 (`.pot` regeneration without WP-CLI): `wp i18n make-pot` was
  unavailable and `languages/simple-performance-for-wordpress.pot` was badly
  stale — still generated at 2.0.0 (294 entries, `POT-Creation-Date:
  2026-07-31`), missing every string added in 2.1.0–2.6.0. Added
  `tools/make-pot.php`, a purpose-built extractor covering only the i18n
  functions this plugin actually calls (`__`, `_e`, `_n`, `esc_html__`,
  `esc_html_e` in PHP; `__` in JS). `tools/` is excluded via `.distignore`.
  **Verified** rather than trusted: 497/500 emitted `#: file:line` references
  resolve exactly onto their claimed string (the 3 exceptions are validator
  escaping artifacts on `"NEW FILES:\n"`-style literals, output is correct);
  only 4 prior msgids dropped, all confirmed as copy edited since 2.0.0 rather
  than extraction misses; no code fragments captured. Result: 470 entries from
  504 call sites.

- 2026-08-19 (scan results collapsed by default, → 2.5.0): the scan-results
  panel in `PhpWhitelistCard.jsx` listed every changed file inline, which is
  very long on a first scan (every tracked PHP file reports as "added").
  The list is now collapsed by default: the panel shows a count summary
  ("N new, N modified, N removed") with a "Show file list" / "Hide file
  list" toggle button, and a `useEffect` re-collapses it whenever a fresh
  scan result arrives. Frontend-only change.
  **Verified:** `npm run build` succeeds (webpack 5.108.4, no errors).

- 2026-08-19 (PHP execution whitelist + file integrity monitor, → 2.4.0):
  legitimate tools (ShortPixel and similar image optimizers/backup plugins)
  execute PHP from inside `wp-content/plugins/` and `wp-content/uploads/`,
  which the directory-hardening `.htaccess` blanket-deny breaks. Added a
  whitelist plus a file-integrity monitor to detect unexpected PHP files.
  **Backend:** `class-spfw-settings.php` — five new `hardening` keys
  (`php_whitelist`, `file_monitor_enabled`, `file_monitor_email`,
  `file_monitor_snapshot`, `file_monitor_last_scan`) with
  `sanitize_php_whitelist()` (traversal rejection, `plugins/`|`uploads/`
  prefix restriction, PHP-extension requirement, 50-entry cap); Locked Down
  preset now enables the monitor. `class-spfw-htaccess.php` —
  `payload_deny_php_for_target( $target )` filters the whitelist to the
  target directory (20-entry cap) and, when non-empty, emits
  `RewriteEngine On` + `RewriteCond %{REQUEST_URI}` allow-then-deny rules
  (`[OR]`-chained, last condition without `[OR]`) ahead of the FilesMatch
  deny block; URI prefix derived from `home_url()` path so subdirectory
  installs work; empty whitelist reproduces the exact prior blanket-deny
  payload (hash-stable). `class-spfw-module-hardening.php` —
  `scan_wp_content()` builds a `{relative_path: sha256}` map of
  plugins/ + uploads/ and diffs against the stored snapshot
  (added/modified/removed); `maybe_send_file_alert()` sends one
  consolidated `wp_mail()` grouped by change type with `[NOT ON WHITELIST]`
  flags, rate-limited to 1/hour via the `spfw_file_monitor_cooldown`
  transient; `run_file_monitor_scan()` is the twice-daily cron callback
  (`spfw_file_monitor_scan`); `handle_settings_change()` now rewrites both
  `.htaccess` targets when `php_whitelist` changes while enabled, and
  schedules/clears the cron when the monitor toggle flips.
  `class-spfw-rest-settings.php` — `POST /spfw/v1/settings/scan-files`
  endpoint; GET response gains `file_monitor_last_scan`,
  `file_monitor_snapshot_count`, and `admin_email`; export/import exclude
  the snapshot + last-scan keys as volatile. **Frontend:** new
  `PhpWhitelistCard.jsx` (chip add/remove UI mirroring the CSP builder,
  "Pre-fill common plugin paths" with confirm step, monitor toggle/email,
  scan status, "Scan now", results panel with amber highlighting for
  non-whitelisted entries) rendered between Directory Hardening and Root
  .htaccess Rules in `HardeningSettings.jsx`; `App.jsx` gains
  `handleScanFiles`. **Verified:** `php -l` clean on all four PHP files;
  `npm run build` succeeds (webpack 5.108.4, no errors).

- 2026-08-19 (retroactive — CSP reporting diagnostics, → 2.3.0): 2.3.0
  shipped without a STATE.md entry (commit 24fb734). It fixed
  `origin_already_allowed()` to recognise scheme-sources, normalise
  host tokens, handle wildcard subdomains, and fall back to `default-src`;
  added report-uri CORS headers + OPTIONS preflight; fixed
  `ensure_connect_src_allows()` for non-default ports; and added the admin
  diagnostics panel, emitted-policy preview, per-minute rate-limit selector,
  bulk "Allow all reported origins", "Pre-fill common third-party origins",
  and per-feature Permissions-Policy allowlists. Full detail lives in the
  readme.txt 2.3.0 changelog.

- 2026-08-14 (CSP violation collection rework, → 2.1.0, branch
  `claude/plugin-report-errors-a6pq5k`): user reported that on a
  high-traffic production site (maddogproducts.com, OpenLiteSpeed) the PHP
  analytics panel showed `/wp-json/spfw/v1/csp-report` as the **single most
  requested page on the site** (551 requests/24h, above every real product
  page) and flagged with status 500.
  **Investigation:** reproduced the endpoint on a clean WP 6.8 + PHP 8.4
  install (SQLite drop-in, plugin activated, CSP enabled). Every request
  shape tried — legacy `application/csp-report`, modern
  `application/reports+json`, malformed JSON, empty body, 20 KB body,
  invalid UTF-8, 600-deep nesting, `multipart/form-data`, chunked encoding,
  `X-HTTP-Method-Override`, `?_method=`, HEAD/PUT/GET/DELETE, CSP on and
  off — returned 204/403/400/401/404. **The 500 is not a payload-parsing
  fatal and was not reproducible from request shape**; the endpoint's design
  made it both likely under load and invisible (it swallows every error and
  always answers 204). Four defects were proven instead:
  1. **Design:** `add_csp_header()` attached `report-uri` to every front-end
     response permanently, in enforce mode too (the deliberate 1.6.0/1.11.0
     decision). Every visitor's browser therefore POSTed on every page view,
     forever — an uncacheable full WP bootstrap (~24 ms on a bare install,
     far more on a WooCommerce site) per report, for a log that saturates its
     50 deduped slots within seconds. After that, every request was pure cost.
  2. **Race (proven):** 150 concurrent identical reports recorded a count of
     **70**. `store_violations()` was an unlocked read-modify-write.
  3. **Store poisoning (proven, security):** 80 anonymous POSTs with invented
     origins evicted the entire real log and filled all 50 slots.
     `CspPolicyCard.jsx` renders each attacker-supplied `blocked_origin` with
     a one-click **Allow** that writes it straight into the live `script-src`
     — worse now that Phase E ships `strict-dynamic`.
  4. **Secondary:** the 8 KB body cap silently discarded batched Reporting API
     payloads; the 7-day TTL was reset on every write so the log never aged
     out; `set_transient` fired even when nothing changed.
  **Fixes (6 files):**
  - `class-spfw-settings.php`: new `csp_collect_until` (0 = closed) and
    `csp_collect_sample` (1–100, default 100) in the hardening group, plus
    `CSP_COLLECT_MAX` (7 days) — the sanitizer hard-caps the deadline so a
    stored or imported value can never leave collection open indefinitely.
  - `class-spfw-module-hardening.php`: new `collection_open()` (shared by the
    header and the endpoint so the two can never disagree) and
    `collection_sampled()`. `add_csp_header()` now attaches `report-uri` only
    while a window is open and only on the sampled share of responses.
  - `class-spfw-rest-settings.php`: endpoint returns 403 before touching the
    body unless CSP is on **and** a window is open; body cap 8 KB → 32 KB;
    `{ items, meta }` store envelope (legacy flat shape read transparently —
    entry keys always contain `|`, so the shape test is unambiguous);
    `wp_cache_add()` lock around the read-modify-write; write coalescing via
    `CSP_WRITE_INTERVAL` (5 s) so repeat sightings cost nothing (counts are
    now an explicit lower bound); `CSP_NEW_PER_MINUTE` (5) ceiling on new
    origins; `evict_one()` drops the **least-reported** entry rather than the
    least recently seen; `origin_already_allowed()` suppresses stale reports
    for origins the live policy already permits; new
    `POST /csp-report/collect` route (server computes the deadline, browser
    clock skew can't shorten or extend the window) that purges LSCache since
    the reporting directive lives in a cached response header; DELETE accepts
    an optional `directive`/`origin` pair to drop a single entry; new
    `csp_report_stats` on both GET routes.
  - `CspPolicyCard.jsx`: collection-window controls (start 1h/24h/3 days,
    stop, time remaining, sample select, live counts); polling only while a
    window is open; **Allow is now two-step** — it shows the exact token it
    will add, and on confirm adds the token, hides the row immediately, and
    DELETEs the entry server-side so a later poll can't resurrect it; explicit
    "reports are unauthenticated, only allow origins you recognise" notice.
  - `App.jsx` / `HardeningSettings.jsx`: `handleDismissCspReport` and
    `handleSetCspCollection` wired through.
  - `tests/`: bootstrap gained transient + object-cache stubs and the time
    constants; new `Csp_Report_Collection_Test.php` (11 cases) covering the
    window, the deadline cap and sample clamp, the new-origin rate limit,
    count-based eviction, already-allowed suppression (including keyword
    tokens), custom-mode fall-through, write coalescing, legacy store shape,
    and count ordering.
  **Verified:** 16/16 PHPUnit pass; `php -l` clean; PHPCS clean within all
  changed lines; `npm run build` succeeds; `wp-scripts lint-js` reports no
  issues inside changed lines (the three touched JSX files were already at 82
  pre-existing errors, now 72). End-to-end on the live test install: window
  closed ⇒ no `report-uri` and endpoint 403; window open ⇒ header carries
  `report-uri` and reports store; 30 distinct origins in one minute ⇒ capped
  at 5 new entries; 100 concurrent duplicates ⇒ 1 write; Allow ⇒ entry
  removed and, once saved, stale reports for it are not re-added; window
  elapses ⇒ header and endpoint close themselves; sample=10 ⇒ `report-uri`
  on 6/40 responses.
  **Outstanding:** `.pot` regeneration for the new UI strings; live QA on
  maddogproducts.com to confirm the endpoint drops off the top-requested list
  and the 500s stop. The 500's exact production mechanism remains unconfirmed
  — if it persists after the request volume drops to near zero, it is not
  this endpoint and needs server-side logs.

- 2026-07-10: Step 1 built exactly to spec. `plugins_loaded`/activation/deactivation
  callbacks use closures guarded by `class_exists`/`file_exists` checks since
  `SPFW_Plugin` (Step 3) doesn't exist yet — no fatals on this partial build.
- 2026-07-10: Step 2 built exactly to spec. `update()` deep-merges the incoming
  (possibly partial) array against the **current stored settings** (not just
  defaults) before sanitizing, so a save from one admin tab never clobbers another
  group's values. `merge_recursive()` distinguishes associative "group" arrays
  (deep-merged) from list arrays like `disabled_namespaces` (replaced wholesale on
  update, per the spec's "list values replace outright" intent). Verified all four
  acceptance criteria with a stubbed WP-function test harness (single `get_option`
  call across repeated `get()`, sanitize clamps/filters, update+get reflects new
  values, partial update preserves other keys) — harness was scratch-only, not
  committed.
- 2026-07-10: Step 3 built exactly to spec. `SPFW_Plugin::MODULES` is the explicit
  class => file map named in the spec; each entry is `file_exists`-guarded so
  partial builds (Steps 4/6/7/8 not yet present) boot cleanly with no fatal.
  Simplified Step 1's activation/deactivation hook registration to
  `array('SPFW_Plugin','activate')` / `array('SPFW_Plugin','deactivate')` directly
  (the class now always exists, so the earlier `class_exists` closure-guard is
  redundant) and made the `class-spfw-plugin.php` require unconditional. Verified
  with a stubbed harness: activation seeds `spfw_settings` idempotently, a
  frontend-context `boot()` never includes anything under `admin/`, and `boot()`
  with zero modules present does not fatal.
- 2026-07-10: Step 4 built exactly to spec. `handle_disabled_feed()` reads
  `feed_redirect_home` fresh from `SPFW_Settings::group('core')` at fire time
  rather than capturing it in a closure at `register()` time, since settings could
  change between requests but the option is only ever queried once per request via
  the Step 2 cache — no extra DB cost. Verified with a stubbed WP hook-registry
  harness: with schema defaults, exactly the expected hook set is attached (and
  `disable_feeds`/`remove_query_strings`, which default off, correctly attach
  nothing); with every toggle forced off, zero hooks are attached; every
  pure-logic helper (ver-stripping, pingback method/header filtering, emoji
  dns-prefetch filtering, heartbeat interval override, jQuery Migrate dependency
  removal) was exercised directly and behaves correctly. Harness was scratch-only,
  not committed.
- 2026-07-10: **Architecture pivot before Step 5** — the user required vanilla
  JS/no jQuery and asked for styling to match the sister plugin
  `onedogsolutions/google-security-for-wordpress`, built with React + Tailwind
  v4. Cloned that repo (added via `add_repo`, at `/workspace/google-security-for-wordpress`)
  to copy its actual architecture rather than guess: `@wordpress/element` (React
  bundled with WP core, so genuinely no separate React dep and no jQuery),
  `@wordpress/scripts` (wp-scripts) build, Tailwind v4 via `@tailwindcss/postcss`,
  one settings REST endpoint consumed via `@wordpress/api-fetch`, a
  `.{plugin}-admin-isolated` class scoping Tailwind's `@layer base` so wp-admin's
  unlayered styles can't clobber it (and vice versa), `build/` gitignored and
  produced by `npm run build`. Rewrote the already-in-progress Step 5 (which had
  started as plain PHP form views/admin-post.php before this correction) and
  updated `IMPLEMENTATION_PLAN.md` §1 plus `docs/build-steps/00,05,06,07,08` to
  reflect this for all remaining steps: Steps 6–8's "admin tab" deliverable is now
  a React component (`RestApiSettings.jsx`/`HardeningSettings.jsx`/
  `FontsSettings.jsx`) wired into `App.jsx`, not a `tab-*.php` view; Step 8's
  "Scan fonts" AJAX action became a `spfw/v1/settings/scan-fonts` REST route (and
  Step 7 similarly gained `spfw/v1/settings/restore-htaccess`) for consistency
  with the REST-driven persistence model — **these two routes are specified but
  not yet implemented; they land with Steps 7/8 respectively.**
  Added `includes/class-spfw-rest-settings.php` (`SPFW_Rest_Settings`): GET/POST
  `spfw/v1/settings`, both capped `manage_options`, POST sanitizing via the
  existing `SPFW_Settings::update()`. Loads **unconditionally** from
  `SPFW_Plugin::boot()` (required directly, not through the toggleable `MODULES`
  registry and not inside the `is_admin()` branch) because REST requests aren't
  admin context — verified with a stubbed harness that `rest_api_init` still
  fires and the route registers even when `is_admin()` returns false, and that
  `admin/` is still never loaded on that same request. Rewrote
  `admin/class-spfw-admin.php` to just register the menu, render a bare
  `#spfw-admin-root` mount div, and enqueue `build/index.js`/`build/index.css`
  (reading `build/index.asset.php` for deps/version, falling back to
  `['wp-element','wp-api-fetch','wp-i18n']`/`SPFW_VERSION` if the asset file
  doesn't exist yet, i.e. before the first `npm run build`) with
  `spfwAdminData` (`restUrl`, a `wp_rest` nonce, and the current
  `SPFW_Settings::get()` snapshot) localized onto it.
  Added `package.json`/`webpack.config.js`/`postcss.config.js` mirroring the
  sister plugin, plus `src/index.js`, `src/styles/index.css`
  (`.spfw-admin-isolated`-scoped), and components `App.jsx`, `SettingsTabs.jsx`
  (generic tablist/tabpanel with arrow-key nav, copied near-verbatim — it's
  settings-shape-agnostic), `Toggle.jsx` and `SettingsRow.jsx` (small shared
  pieces factored out for reuse by Steps 6–8's components — the toggle-switch
  and title/description/control row markup would otherwise be copy-pasted four
  times), and `CoreSettings.jsx` (every Step 4 `core` setting). `App.jsx` renders
  `restapi`/`hardening`/`fonts` as a placeholder "not available yet" body until
  each step's component exists.
  **Toolchain gotcha, fixed:** a fresh `npm install` (no inherited lockfile)
  resolved `typescript@7.0.2` transitively, which crashes
  `@typescript-eslint@6.21`'s internals (`ts-api-utils`) with `Cannot read
  properties of undefined (reading 'Intrinsic')` — confirmed by diffing against
  the sister plugin's `node_modules`, which resolves `typescript@6.0.3` only
  because its committed `package-lock.json` pins it. Fixed by adding an explicit
  `"typescript": "6.0.3"` devDependency pin in our `package.json` (matching the
  sister plugin's resolved version) so `npm run lint:js` doesn't crash for future
  contributors doing a clean install; `package-lock.json` is now committed for
  the same reason (unlike `node_modules/`/`build/`, which stay gitignored).
  Fixed 8 real `wp-scripts lint-js` findings (prettier formatting + two
  `jsx-a11y/label-has-associated-control` violations, resolved via explicit
  `htmlFor`/`id` pairs) — 6 were auto-fixed with `--fix`.
  **Verified:** `npm install && npm run build` succeeds, producing
  `build/index.js`/`index.css`/`index.asset.php`; `npm run lint:js` and
  `npm run lint:css` both clean; REST controller behavior confirmed with a
  stubbed harness (route registers with GET+POST, permission_callback rejects
  non-`manage_options`, GET returns the full settings snapshot, POST persists a
  partial update while preserving untouched keys).
- 2026-07-10: Step 6 built exactly to spec (per the React-pivot revision of
  `06-module-restapi.md`). `route_in_list()` hardcodes `spfw/v1` as
  always-exempt (equality or `spfw/v1/` prefix) ahead of checking the
  user-configured `whitelist_routes`, so the plugin's own settings API can never
  be locked out regardless of configuration — verified explicitly in the test
  harness by listing `spfw/v1/settings` as if it were itself a disabled
  namespace and confirming it's still kept. `RestApiSettings.jsx` fetches the
  live namespace list via `apiFetch({path:'/'})` (the WP-JSON index's
  `namespaces` array) on mount for the checkbox list, with a newline-separated
  textarea as the single source of truth for `disabled_namespaces` (checkboxes
  and textarea both read/write the same flat array — no separate state to
  reconcile). Two `jsx-a11y/label-has-associated-control` findings needed
  explicit `htmlFor`/`id` pairs (as in Step 5 — this project's eslint config
  doesn't accept label-nesting alone as valid association). **Verified** with a
  stubbed PHP harness covering every acceptance criterion: disabled namespaces
  are fully unregistered from `rest_endpoints` (not just gated) unless
  whitelisted; anonymous requests to a disabled namespace get 404
  (`rest_no_route`), never 403; a logged-in `manage_options` user is exempt from
  that 404; `require_auth` returns 401 for anonymous requests on unrestricted
  routes while whitelisted routes still pass; `spfw/v1` passes through
  untouched in every scenario; and with both `require_auth` off and
  `disabled_namespaces` empty, neither filter is attached at all (zero
  overhead). `npm run lint:js`/`lint:css` clean, `npm run build` succeeds.
  Harness was scratch-only, not committed.
- 2026-07-10: Step 7 built exactly to the React-pivot revision of
  `07-module-hardening.md`, with one deliberate simplification: rather than a
  separate nonce-protected `admin_post_spfw_restore_htaccess` GET-triggered
  handler (the spec's original phrasing, left over from before the REST pivot),
  the Restore action is **only** the REST route
  (`spfw/v1/settings/restore-htaccess`, `manage_options`-capped, added to
  `SPFW_Rest_Settings`) that the React button already calls — a GET request
  triggering a filesystem write is an anti-pattern anyway, and a second
  independent restore code path would just be duplicated logic with nothing
  gained. The native `admin_notices` warning (missing/altered) is kept as
  plain server-rendered HTML above the React root — it doesn't need JS to be
  visible — and just links to the Hardening tab rather than performing the
  restore itself.
  `SPFW_Module_Hardening` reacts to the toggle via
  `add_action('update_option_' . SPFW_Settings::OPTION_KEY, ..., 10, 2)`
  (comparing old vs new `hardening.plugins_htaccess`) rather than special-casing
  anything in the REST controller — this means **any** future code path that
  flips the toggle (REST, WP-CLI, direct `update_option`, etc.) gets the
  write/remove side effect for free. Note: `write()`/`remove()` themselves call
  `SPFW_Settings::update()` to persist/clear the hash, which re-triggers this
  same `update_option_*` hook once more — harmlessly, since old/new
  `plugins_htaccess` are now equal on that second pass and the handler no-ops;
  documented here rather than added complexity to prevent a one-level bounce
  that already self-terminates.
  `SPFW_Htaccess` (the shared file utility) is required **unconditionally** in
  `SPFW_Plugin::boot()` (not just when Module 3's file happens to exist),
  because `SPFW_Rest_Settings::get_settings()` (always loaded, Step 5) needs
  `SPFW_Htaccess::status()` for the `hardening_status` field it now returns.
  `SPFW_Plugin::activate()`/`deactivate()` (Step 3) now call
  `SPFW_Htaccess::write()`/`remove()`.
  **Verified** against a real (temp-directory) filesystem, not just mocks: the
  full lifecycle — disabled → toggle on writes file (`ok`) → manual edit
  detected as `altered` → Restore (`write()`) fixes it back to `ok` → deleting
  the file detected as `missing` → Restore recreates it → toggle off removes
  the file (`disabled`) — plus confirmation that a foreign/pre-existing
  `.htaccess` (hash never matches) is never touched by `remove()`. Also
  confirmed the REST controller's new `restore-htaccess` route registers and
  `GET /settings` includes `hardening_status`. `npm run lint:js`/`lint:css`
  clean, `npm run build` succeeds. Harnesses were scratch-only, not committed.
- 2026-07-10: Step 8 built exactly to the React-pivot revision of
  `08-module-fonts.md`, following the `restore-htaccess` REST pattern from
  Step 7 for `scan-fonts` (`SPFW_Rest_Settings::scan_fonts()` calls
  `(new SPFW_Module_Fonts())->scan()` directly — no defensive re-require, since
  by the time any REST callback fires, `SPFW_Plugin::boot()` has already run
  the full `MODULES` loop synchronously within the same `plugins_loaded`
  invocation, same reasoning already established for `SPFW_Htaccess` in Step 7).
  One meaningful deviation from the literal spec text: the static
  `ods-fonts/fonts.css` file is written **once, during `scan()`** rather than
  regenerated on every frontend request inside `wp_enqueue_scripts` — writing a
  file on every single page load would be wasteful I/O directly contradicting
  the plugin's "no heavy footprint" goal, and it's unnecessary since OLS/LSCache
  already hard-caches the static file per the spec's own LSCache note.
  `serve_local_fonts()` only falls back to a **self-heal** rewrite (via the
  cached `discovered.css` still held in the option) if the physical file has
  gone missing since the last scan (moved/deleted), and if that regeneration
  also fails, it returns immediately **before** dequeuing anything — this is
  what actually implements "if the local file/CSS is missing, do nothing" from
  the acceptance criteria, since a naive "dequeue first, enqueue second" order
  would risk leaving a page with no font styles at all if the enqueue step
  failed.
  Google stylesheets are matched by **registered `src` substring**, never by
  handle, exactly per the design constraint (themes use arbitrary handle
  names). `wp_resource_hints` filtering handles both string and
  `{href: ...}` array hint shapes and only touches `preconnect`/`dns-prefetch`
  relations.
  **Verified** with a stubbed harness that fakes `wp_remote_get` per URL
  pattern (homepage HTML → Google CSS → `.woff2` binary) and writes to a real
  temp uploads directory: `scan()` discovers both `@font-face` blocks from a
  two-weight Google Fonts response, downloads both `.woff2` files to disk,
  rewrites the CSS to local URLs with zero remaining `fonts.gstatic.com`
  references, and persists `discovered`/`last_scan`; enabling `localize_google`
  (with cached CSS present) attaches the serve hooks, zero hooks attach
  otherwise; `serve_local_fonts()` dequeues only the style whose **src**
  matches Google (leaving an unrelated enqueued style untouched) and enqueues
  the local stylesheet; the resource-hints filter strips Google entries only
  for `preconnect`/`dns-prefetch`; and — using a fake filesystem that can be
  told to simulate a write failure — a missing physical file that can't be
  regenerated is confirmed to leave both dequeue and enqueue untouched (the
  "never break rendering" fallback). `npm run lint:js`/`lint:css` clean,
  `npm run build` succeeds. Harness was scratch-only, not committed.

  **All four functional modules (Steps 4, 6, 7, 8) are now complete** — only
  Step 9 (uninstall cleanup) remains before the plugin is feature-complete
  per the original implementation plan.
- 2026-07-10: Step 9 built exactly to spec. `uninstall.php` is fully
  self-contained (per the spec's own guidance) — it inlines the hash-gated
  `.htaccess` removal and `ods-fonts/` deletion logic directly rather than
  requiring `SPFW_Htaccess`, since that class's `status()`/`write()` also read
  the *toggle* setting (which is irrelevant at uninstall — we only care whether
  the stored hash matches what's on disk, regardless of whether the toggle was
  left on or off) and pulling in `SPFW_Settings`'s static-cache machinery for a
  script that runs exactly once and exits would be pure overhead. A tiny local
  `spfw_uninstall_filesystem()` helper mirrors the same `WP_Filesystem` init
  pattern used in `SPFW_Htaccess`/`SPFW_Module_Fonts` (Steps 7/8) to avoid
  duplicating that boilerplate twice within the same file. Multisite is handled
  by looping `get_sites()`/`switch_to_blog()`/`restore_current_blog()` around
  the same per-site cleanup function — no network option exists in v1, so
  there's nothing to `delete_site_option`.
  **Verified** with a stubbed harness against a real temp filesystem: a normal
  run removes the authored `.htaccess`, the whole `ods-fonts/` directory
  (recursively), and the `spfw_settings` option; re-running cleanup with
  everything already absent produces no errors (idempotent); and a foreign or
  stale-hash `.htaccess` is confirmed untouched. `php -l` clean across every
  PHP file in the repo. Harness was scratch-only, not committed.

  **Phase 1 is now fully complete: all 9 steps built, verified, and pushed to
  `claude/simple-performance-wordpress-plugin-6qbso2`.** The plugin implements
  all four modules from `IMPLEMENTATION_PLAN.md` (core toggles, REST API
  controls, directory hardening, Google Fonts localizer) behind a single
  React + Tailwind v4 admin app talking to one REST settings endpoint, backed
  by the single autoloaded `spfw_settings` option. Not yet done (out of scope
  for these 9 steps): a `.pot` translation file, a `readme.txt`
  (WordPress.org-style), and end-to-end manual QA against a live OpenLiteSpeed
  + LiteSpeed Cache install (everything so far has been verified with stubbed
  PHP harnesses and a real `npm run build`/lint pipeline, not a running
  WordPress site).
- 2026-07-10 (post-Phase-1 follow-up): added WordPress.org submission
  readiness — `readme.txt` (standard `.org` format: headers, Description,
  Installation, FAQ, Changelog; short description 128 chars, under the
  150-char limit; 5 tags; `Stable tag: 1.0.0` matches the plugin header
  version), `languages/simple-performance-for-wordpress.pot` (generated for
  real via WP-CLI's `wp i18n make-pot` — downloaded the phar since it wasn't
  preinstalled — scanning **both** PHP and JSX sources, 77 unique strings with
  correct file:line references; confirmed by spot-checking entries attributed
  to `src/components/*.jsx`), a `Domain Path: /languages` header added to the
  main plugin file, and `.distignore` (excludes `node_modules/`, `src/`,
  `docs/`, `IMPLEMENTATION_PLAN.md`, `STATE.md`, `README.md`, and the npm/build
  config files from the release ZIP — none of that dev tooling belongs in a
  shipped plugin). **Still manual/outstanding before an actual `.org`
  submission:** run `npm install && npm run build` and zip per `.distignore`
  to produce the release artifact; the submission itself
  (wordpress.org/plugins/developers/add/) requires a human with a WP.org
  account; and optional SVN `/assets` graphics (banner/icon/screenshots)
  can't be produced without a live running install to actually screenshot.
  This work sits outside the original 9-step Phase 1 plan, so it isn't a row
  in the Progress table above — noted here for continuity only.
- 2026-07-10 (Step 10): Quick-toggle parity + WooCommerce tab,
  built on branch `claude/feature-parity-quick-toggles-sf64kt`. Per user
  direction: **no Change Login URL**; **Heartbeat and post options match
  the feature-parity spec** (replaced `heartbeat_mode`/`heartbeat_interval` with
  `heartbeat_control` [default|disable|allow_posts] + separate
  `heartbeat_frequency`; added `post_revisions` [default|disable|1–30] and
  `autosave_interval` [0=default|1–5 min]); **Google Maps included** as a
  `template_redirect` output-buffer scrub of external Maps scripts + map
  iframes. Autosave uses `define('AUTOSAVE_INTERVAL', …)` in
  `SPFW_Module_Core::register()` — safe because `plugins_loaded` (when the
  module registers) runs before `wp_functionality_constants()` defines the WP
  default, so our value wins via the `if (!defined())` guard. New WooCommerce
  module bails immediately unless `class_exists('WooCommerce')`, added to
  `SPFW_Plugin::MODULES`. `hide_wp_version`/`remove_shortlink`/
  `disable_self_pingbacks` default **on** (harmless cleanup, matching the
  plugin's existing opinionated defaults) — a slight deviation from the plan's
  "all new toggles default off" note, chosen for consistency with the existing
  aggressive Core defaults; all behavior-changing toggles (comments, maps,
  password meter, feeds, favicon, etc.) default off. Admin now localizes
  `woocommerceActive`; the WooCommerce React tab only mounts when true. REST
  save fires `litespeed_purge_all` (no-op without LSCache). Admin UI adopted
  the sister plugin's floating meta-box cards via a shared `SettingsCard`
  component (Core split into 5 cards; REST/Hardening/Fonts each wrapped in one).
  **Verified:** `php -l` clean; scratch PHP hook-registry/sanitize/helper
  harness green (default vs all-on wiring, sanitize whitelists+clamps,
  WooCommerce no-op-without-Woo, self-pingback/Maps-scrub/revisions/version-arg/
  comment-URL helpers); `npm run build` + `lint:js` + `lint:css` clean. Harness
  scratch-only, not committed. **Outstanding:** regenerate `.pot`; live QA.

- 2026-07-11 (REST tab fixes, branch `claude/toggles-404-routes-fix-zufbab`):
  two UI/behavior corrections to the REST API tab.
  **(1) Disable-namespaces layout** — the namespace toggles were a fixed
  `grid grid-cols-1 sm:grid-cols-2` crammed into `SettingsRow`'s right-hand
  control column, which handled poorly on sites with many registered routes.
  Pulled the "Disable namespaces" section out of `SettingsRow` into a
  full-width block inside the card: title/description on top, then the toggles
  flowing **underneath** as a flexbox grid (`flex flex-wrap gap-3`, each chip
  `grow basis-72`) so they wrap cleanly across the full card width regardless
  of route count. The advanced textarea stays beneath.
  **(2) 404 section only showed `users`** — `SPFW_Module_RestApi::unregister_disabled_namespaces()`
  (hooked on `rest_endpoints`) stripped every disabled namespace from the route
  table for **all** requests, including the admin loading the settings page.
  The React checklist is built from `apiFetch('/')`'s `data.namespaces`, so
  every currently-disabled namespace (defaults now disable users/themes/
  comments/settings/taxonomies) had already vanished from the index the admin
  fetched — gutting the checklist. Fix: added `user_is_exempt()`
  (`is_user_logged_in() && current_user_can('edit_posts')` — "can edit content")
  and early-return the endpoints untouched in `unregister_disabled_namespaces()`
  when exempt, so admins/editors always see the full index (restriction still
  applies to anonymous scanners). Also switched `authenticate_request()`'s 404
  branch from `manage_options` to the same `user_is_exempt()` helper so editors
  aren't inconsistently 404'd on routes the filter left registered for them.
  Updated the tab's description copy to match the behavior ("…for logged-out
  visitors… Logged-in users who can edit content are never restricted.").
  **Verified:** `php -l` clean; `npm run build` succeeds; `npm run lint:js`
  clean on the changed `RestApiSettings.jsx` (2 pre-existing
  `CoreSettings.jsx:476` a11y errors are untouched and out of scope);
  `npm run lint:css` clean.

- 2026-07-11 (Google Fonts discovery fix, branch
  `claude/google-fonts-discovery-plan-tjsdwr`): the fonts localizer reliably
  discovered **zero** fonts on real sites. Root cause: discovery was a single
  loopback fetch of the homepage HTML + a narrow regex
  (`#https://fonts\.googleapis\.com/css2?\?…#`) that only matched `https://`
  URLs with the query starting immediately — so protocol-relative
  (`//fonts.googleapis.com/…`), v1 `css?` used inside theme CSS, `@import`ed
  fonts, and any font not literally in the homepage markup were all missed, and
  a blocked/cached/redirected loopback returned no fonts at all.
  **Fix (in `class-spfw-module-fonts.php`):** discovery now captures fonts from
  WordPress's own style pipeline during an instrumented loopback render. `scan()`
  mints a one-time token (stored in the `spfw_font_scan_token` transient) and
  loads the homepage with that token + a cache-buster; `register()` — on the
  loopback request only, gated by `hash_equals()` against the transient and never
  in `is_admin()` — attaches a `style_loader_src` filter that records every
  `//fonts.googleapis.com/css` src into the `spfw_font_scan_urls` transient
  (flushed on `shutdown`), which `scan()` reads back. This catches enqueued
  Google Fonts regardless of protocol/version/handle — the primary reliability
  win. Two fallbacks union in alongside it: a **broadened** regex
  (`(?:https?:)?//…/css2?\?…`, entity-decoded) over the returned HTML, and
  **same-origin CSS following** (fetch up to `MAX_LINKED_CSS=10` linked
  stylesheets and scan them for `@import`ed Google Fonts). Loopback hardened
  (browser UA, `timeout` 20, `redirection` 5, `sslverify=>false` retry on
  `WP_Error`). `scan()` now distinguishes a real fetch failure (→ `WP_Error`
  with an actionable "server may block loopback" message) from "loaded fine, no
  fonts found" (→ soft result; **existing `discovered` is left intact** so a
  transient blip never wipes working fonts — only `last_scan` refreshes).
  `parse_font_faces()` hardened: dedupe by src URL, keep `font-style`
  (italic → `:400i` label suffix) and weight ranges (`font-weight: 100 900`).
  The `scan-fonts` REST route returns a `scan_result` summary
  (`{families, files, message}`); `FontsSettings.jsx` shows a family/file count,
  a "No Google Fonts detected" zero-state, and the scan message, and `App.jsx`
  toasts that message (info vs success). **No reference to any third-party
  plugin in code or docs.**
  **Verified:** `php -l` clean on both changed PHP files; `npm run build` +
  `lint:js` + `lint:css` clean on the changed files (2 pre-existing
  `CoreSettings.jsx:476` a11y errors untouched/out of scope). Two scratch PHP
  harnesses (reflection over private methods; not committed): (1) broadened URL
  matching for protocol-relative/v1/v2/entity-encoded, normalize→https+dedupe,
  parse dedupe+italic+weight-range, `capture_style_src` records Google-only, and
  the token gate (no token / valid token / wrong token / admin context) all
  behave correctly; (2) full `scan()` flow with mocked network+filesystem
  confirms success (captured + HTML union → families/files/CSS persisted),
  empty (soft result, `discovered` preserved, `last_scan` refreshed), and
  fetch-fail (`WP_Error`). **Live end-to-end QA against a real Google-Fonts
  theme still outstanding** (no running WP in this environment).

- 2026-07-11 (Hardening toggle write bug + expanded hardening options, branch
  `claude/toggle-htaccess-plan-fsl3p0`, version → 1.3.0):
  **Root cause of "the toggle does nothing / nothing written to .htaccess":**
  a re-entrancy / stale-static-cache defect in `SPFW_Settings::update()`. It
  called `update_option()` (which fires `update_option_{$option}`
  **synchronously**, before control returns) and only invalidated the static
  cache on the *next* line. The hardening module's `update_option_*` listener
  writes the .htaccess and then calls `SPFW_Settings::update()` again to store
  the file hash; that nested `update()` read the **still-stale** cache (holding
  the pre-save `plugins_htaccess = false`), merged the hash onto the old
  toggle value, and persisted `plugins_htaccess = false` — silently reverting
  the user's ON toggle and re-firing the hook so `remove()` ran. Net effect:
  DB ended false, REST echoed false, UI snapped the toggle back off, status
  `disabled`. The old Step 7 log note (this nested pass "harmlessly no-ops")
  was wrong precisely because of the stale cache. **Fix:** seed
  `self::$cache = $clean` **before** the `update_option()` call (and drop the
  trailing `self::$cache = null`), so every re-entrant `get()` during the hook
  is consistent with what's being written. Verified with a scratch harness
  that fires the real `update_option_*` hook: the fixed code persists the
  toggle + hash + on-disk file (`ok`); reverting to the old ordering makes the
  same harness fail exactly as reported (toggle → false, status not `ok`).
  Also hardened the failure path: `restore_htaccess` (REST) now returns a 500
  with an actionable message when the filesystem write fails (previously the
  boolean was ignored and the UI showed a false success), so hosts without
  direct `WP_Filesystem` write access get real feedback.
  **Expanded hardening (Hardening tab, per user request):**
  - `SPFW_Htaccess` generalized from a single hardcoded plugins target to a
    `plugins`/`uploads` target map (per-target path/toggle/hash). New
    **"Block PHP execution in uploads"** drops the same `<Files *.php>` deny
    file into `wp-content/uploads/` (uploads is the top malware landing spot).
  - New `SPFW_Module_Hardening` runtime toggles (no .htaccess, so
    OLS-override-independent): **Disable theme/plugin file editor**
    (`DISALLOW_FILE_EDIT` define, guarded so wp-config.php always wins);
    **Block author enumeration** (`template_redirect` priority 1 — before
    `redirect_canonical` can leak a username — redirects anonymous `?author=N`
    / `/author/slug/` to home); **Send security headers** (`send_headers`:
    `nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, a restrictive
    `Permissions-Policy`; deliberately no HSTS/CSP).
  - Schema: `hardening` gains `uploads_htaccess`, `uploads_htaccess_hash`,
    `disable_file_editing`, `block_author_enum`, `security_headers` (all
    default **false** — opt-in). No migration needed: `merge_recursive` fills
    the new keys from defaults for existing installs.
  - `activate()`/`deactivate()` and `uninstall.php` now handle both .htaccess
    targets (uninstall still hash-gated per target — never removes a foreign
    file). REST `get_settings` adds `uploads_hardening_status`;
    `restore-htaccess` accepts a `{target}` body param.
  - `HardeningSettings.jsx` restructured into two cards (Directory Hardening:
    plugins + uploads file toggles with per-file status/Restore; Site
    Hardening: the three runtime toggles). `App.jsx` restore handler takes a
    target.
  **Deliberate choice:** the .htaccess payload stays `<Files *.php>`-only — I
  did **not** add `Options -Indexes` (directory-browsing block), because
  `Options` in .htaccess requires `AllowOverride Options` and 500s an Apache
  vhost that lacks it; too risky for the uploads dir especially. Payload
  comment genericized to "this directory"; existing plugins files keep their
  stored hash and stay `ok` until the next write (no false `altered`).
  **Verified:** `php -l` clean on all changed PHP; `npm run build` +
  `lint:js` (changed files) + `lint:css` clean; scratch harness (16 checks:
  toggle-on persists, dual independent targets, altered-detect + restore,
  foreign-file protection, toggle-off removal) green, and proven to fail on the
  pre-fix ordering. **Outstanding:** live QA on a real OLS + WP install
  (confirm both .htaccess files land and are honored with Allow Override on;
  confirm the file editor disappears, `?author=1` redirects home, and the
  security headers appear in responses); regenerate `.pot` for the new strings.

- 2026-07-11 (release housekeeping): merged `claude/toggle-htaccess-plan-fsl3p0`
  into `main` (fast-forward — `main` previously held only the initial commit, so
  this brings the entire built plugin onto `main` for the first time). Deleted the
  historical `docs/build-steps/` per-step spec files (Phase 1 is shipped; the
  condensed steps + decisions log in this file are now the authoritative record)
  and pruned the matching stale `docs`/`IMPLEMENTATION_PLAN.md` entries from
  `.distignore`. Bumped `readme.txt` to `Stable tag: 1.3.0` with a 1.3.0 changelog
  entry and expanded its hardening section. Produced a test ZIP
  (`simple-performance-for-wordpress-1.3.0.zip`) from a fresh `npm run build`,
  packaged per `.distignore`.

- 2026-07-11 (Content-Security-Policy header, branch
  `claude/state-md-missing-header-pbhit2`, version → 1.4.0): added the last
  missing security header flagged by an external scan (all others —
  X-Content-Type-Options / X-Frame-Options / Referrer-Policy /
  Permissions-Policy / HSTS — already pass; only CSP was red). CSP is the one
  header that routinely breaks sites, so it is a **separate** opt-in toggle from
  the existing `security_headers` set, with safety/exclusion controls rather
  than a single always-on line.
  **Schema (`hardening` group, all safe defaults):** `csp_enabled` (false),
  `csp_report_only` (**true** — first enables `Content-Security-Policy-Report-Only`
  so violations are logged in the console without blocking; admin flips it off to
  enforce), `csp_exclude_logged_in` (**true** — skips the header for logged-in
  users so the block editor / customizer / admin bar, all heavy inline JS, never
  break), `csp_policy` ('' — the full policy string; empty ⇒ the shipped
  recommended default is used). Sanitizer for `csp_policy` deliberately does
  **not** use `sanitize_text_field()` (it would strip the `'self'`/`'unsafe-inline'`
  single quotes CSP requires) — instead it flattens line breaks (UI uses a
  textarea for readability), collapses whitespace, strips control chars, caps at
  2000 chars.
  **PHP (`SPFW_Module_Hardening`):** `DEFAULT_CSP` constant — a pragmatic
  WP-safe baseline (`default-src 'self'`; `'unsafe-inline'` + `https:` for
  style/script since WP/themes emit inline styles+scripts; `data:` images/fonts;
  `object-src 'none'`; `base-uri 'self'`; `frame-ancestors 'self'`). Registered
  on `send_headers` (never fires in wp-admin ⇒ dashboard auto-excluded), gated on
  `csp_enabled`, independent of the `security_headers` hook. `add_csp_header()`
  bails on `headers_sent()`, bails for logged-in users when
  `csp_exclude_logged_in`, picks the report-only vs enforcing header name by
  toggle, uses `csp_policy` or falls back to `DEFAULT_CSP`.
  **REST:** `get_settings()` now also returns read-only `csp_default`
  (= `SPFW_Module_Hardening::DEFAULT_CSP`) so the React "Load recommended
  policy" button and the textarea placeholder can show it without hardcoding the
  policy in JS. No new route (generic settings POST persists the new keys).
  **React (`HardeningSettings.jsx`):** new "Content-Security-Policy" card in the
  Hardening tab — master toggle; when on, reveals Report-Only toggle,
  do-not-apply-to-logged-in toggle, and an editable mono policy textarea
  (placeholder = recommended default) with a "Load recommended policy" button.
  Prominent copy: test in Report-Only until the console is clean before
  enforcing. Updated the `security_headers` row copy (no longer says CSP is
  omitted). **Verified:** `php -l` clean on the 3 changed PHP files;
  `npm run build` succeeds; `wp-scripts lint-js` clean on `HardeningSettings.jsx`;
  `npm run lint:css` clean. **Outstanding (unchanged):** live QA on a real
  OLS + WP install (confirm the CSP header appears on front-end responses, is
  absent in wp-admin and for logged-in users when excluded, and Report-Only vs
  enforce switch correctly); regenerate `.pot` for the new strings.

- 2026-07-13 (Strict-Transport-Security header, branch
  `claude/missing-security-headers-x8gyp9`, version → 1.5.0): an external
  Security Headers scan (securityheaders.com) flagged `hayeswindows.com` at
  grade B — Strict-Transport-Security was the only actually-missing header;
  the plugin had no code emitting it anywhere. (Content-Security-Policy was
  also flagged, but that's expected/by-design: the site had CSP enabled in
  Report-Only mode, which the scanner doesn't count as the enforced header —
  not a bug, just the deliberate default from the 1.4.0 CSP work.) Same gap
  applies whether or not the site sits behind a QUIC.cloud reverse proxy.
  **PHP (`SPFW_Module_Hardening`):** new `add_hsts_header()`, hooked on
  `send_headers` like CSP — a **separate opt-in toggle** (`hsts_enabled`),
  not folded into the existing `security_headers` toggle, because HSTS is
  sticky: once a browser sees it, it refuses plain HTTP for `max-age`
  regardless of later settings changes, so it deserves its own explicit
  consent exactly like CSP already does. Bails on `headers_sent()` and on a
  new `is_https_request()` check. **`is_https_request()` is the key fix for
  proxied sites:** LiteSpeed/QUIC.cloud (and most reverse proxies) terminate
  TLS at the edge, so `is_ssl()` alone sees only the plain-HTTP connection to
  the origin and would never fire HSTS on an HTTPS site sitting behind such a
  proxy. The helper additionally accepts `X-Forwarded-Proto: https`,
  `X-Forwarded-Ssl: on`, or `X-Forwarded-Port: 443` — standard reverse-proxy
  signals — so the header fires correctly with or without a proxy in front.
  Header value assembled from three settings: `hsts_max_age` (whitelisted to
  1 day/1 week/1 month/6 months/1 year/2 years, default 1 year — matches
  Security Headers' own recommended value),
  `hsts_include_subdomains` (adds `; includeSubDomains`), `hsts_preload`
  (adds `; preload`).
  **Schema (`hardening` group, all safe defaults):** `hsts_enabled` (false),
  `hsts_max_age` (31536000), `hsts_include_subdomains` (false), `hsts_preload`
  (false). Sanitizer whitelists `hsts_max_age` against the six UI-offered
  durations, falling back to the 1-year default for anything else. No new
  REST route — HSTS persists through the same generic settings POST as every
  other hardening toggle. No migration needed (new keys fill in via
  `merge_recursive`/`sanitize` fallbacks for existing installs, same pattern
  as every prior hardening addition).
  **React (`HardeningSettings.jsx`):** new "HTTP Strict Transport Security"
  card after the CSP card — master toggle with an explicit warning that HSTS
  forces HTTPS for the chosen duration; when on, reveals a max-age `<select>`,
  an "Include subdomains" toggle (with a warning to only enable once every
  subdomain is confirmed HTTPS-ready), and a "Preload" toggle (with a warning
  that hstspreload.org submission is very hard to reverse).
  **Verified:** `php -l` clean on all 3 changed PHP files; a scratch PHP
  harness (not committed) exercised the `hsts_max_age` whitelist/fallback
  logic, the `is_https_request()` proxy-header matrix (direct HTTPS, plain
  HTTP, `X-Forwarded-Proto: https`/`HTTPS`, `X-Forwarded-Ssl: on`,
  `X-Forwarded-Port: 443`, and a proxy explicitly forwarding `http` which
  must NOT trigger HSTS), and the assembled header string for all three
  toggle combinations — all passed. `npm install && npm run build` succeeds;
  `wp-scripts lint-js --fix` cleaned 6 prettier-only formatting findings on
  the new `<select>` options in `HardeningSettings.jsx` (no logic changes);
  `npm run lint:css` clean. **Outstanding:** live QA on a real HTTPS install
  (confirm the header appears on front-end HTTPS responses, is absent over
  plain HTTP, and correctly appears when simulating `X-Forwarded-Proto`
  behind a proxy); regenerate `.pot` for the new strings.

- 2026-07-14 (CSP visual builder + live violation warnings, branch
  `claude/missing-security-headers-x8gyp9`, version → 1.6.0): two-part feature
  on top of the 1.4.0 CSP header. **Part 1 — toggle builder.** The single raw
  `csp_policy` string is replaced (for new/default installs) by a structured
  `csp_directives` map edited via per-directive chips + an "additional hosts"
  field, with a live-generated preview. `csp_mode` ('builder'|'custom') picks
  the source: builder serializes `csp_directives`; custom (Advanced raw mode)
  keeps the existing textarea for arbitrary directives. New PHP in
  `SPFW_Module_Hardening`: `build_policy_from_directives()` (skips empty
  directives, collapses 'none'), `parse_policy_to_directives()`, and
  `default_csp_directives()` (derived by parsing `DEFAULT_CSP` so the string
  and the structured default can never drift — single source of truth, verified
  by a round-trip test). Sanitizer whitelists directive names
  (`SPFW_Settings::CSP_DIRECTIVES`) and per-token charset, **rejecting any token
  with whitespace/`;`/control chars** so a token can't inject a new directive,
  and **preserves empty token-lists** (does not drop them) because the builder
  submits a fixed row set — storing `[]` is what makes a cleared directive stick
  instead of the default resurrecting on the next `merge_recursive`. Migration
  to 1.6.0: an install that already had a non-empty `csp_policy` is pinned to
  `csp_mode='custom'` (its hand-tuned policy stays authoritative); everyone else
  defaults to the builder. **Part 2 — violation warnings, gated on Report-Only
  mode** (per user amendment: no separate collect toggle). `add_csp_header()`
  appends `report-uri` + `report-to` (with a `Reporting-Endpoints` header) **only
  when `csp_report_only` is on**. New REST routes on `SPFW_Rest_Settings`: a
  **public** `POST /spfw/v1/csp-report` whose callback is **closed (403, stores
  nothing) unless `csp_enabled && csp_report_only`** — the plugin's first
  intentionally public route; hardened with an 8 KB body cap, content-shape
  parsing for both legacy `application/csp-report` and modern
  `application/reports+json` batches, dedupe by (directive, blocked-origin) with
  count bumping, a 50-entry cap with least-recently-seen eviction, and a 7-day
  transient store (never the autoloaded option). Admin-only `GET`/`DELETE` view
  and clear the log. `get_settings()` now also returns `csp_default_directives`
  and `csp_reports`. **React:** extracted the CSP card into
  `src/components/CspPolicyCard.jsx` (chips per directive, live preview,
  Advanced raw toggle, per-directive amber warning boxes with one-click
  "Allow", an "Other violations" bucket, Refresh/Clear, and a 20s poll while
  Report-Only is on); `App.jsx` gained `handleRefreshCspReports`/
  `handleClearCspReports` (functional `setSettings` so polling never clobbers
  unsaved edits). Fixed a controlled-input trap where deriving the hosts field
  value from parsed tokens on every keystroke stripped the trailing space
  needed to type a second host — the field is now backed by local `hostText`
  state, cleared per-directive on the discrete actions (Allow, 'none', reset)
  that change hosts out-of-band. **Verified:** `php -l` clean on all changed
  PHP; two scratch harnesses (27 checks total, not committed) covering
  serializer/parser round-trip, sanitizer token-whitelist + injection rejection
  + empty-preservation, full `sanitize()` integration, the 1.6.0 migration,
  violation extraction (both report shapes), directive/origin normalization,
  and dedup/eviction storage — all green. `npm run build` +
  `wp-scripts lint-js` (changed files, incl. the new component) +
  `lint-style` clean. **Outstanding:** live QA on a real HTTPS install (confirm
  a blocked host in Report-Only surfaces on the right directive, "Allow" adds
  it, enforcing removes `report-uri` and closes `POST /csp-report`); regenerate
  `.pot` for the new strings.

- 2026-07-14 (CSP reporting reliability + enforce-mode collection, branch
  `claude/missing-security-headers-x8gyp9`, version → 1.6.1): shipped 1.6.0 to
  the user for QA; a console screenshot of onedog.solutions showed a wall of
  `script-src` violations blocking `data:text/javascript;base64,…` scripts
  (LiteSpeed/QUIC.cloud inlines JS as data: URIs) with **none** collected in the
  admin. Diagnosis: (1) the site was **enforcing** ("has been blocked", no
  "[Report Only]" prefix), and 1.6.0 only collected in Report-Only mode, so
  nothing was captured; (2) even in Report-Only, `add_csp_header()` emitted
  **both** `report-uri` and `report-to` — Chrome ignores `report-uri` when
  `report-to` is present and switches to the Reporting API, which batches/delays
  reports up to a minute, so they appeared to never arrive. **Fixes:**
  - `add_csp_header()` now emits **`report-uri` only** (removed `report-to` +
    `Reporting-Endpoints` + the `CSP_REPORT_GROUP` constant) for immediate,
    per-violation delivery — the reliability fix.
  - **Collect whenever CSP is enabled, enforce mode included** (user decision,
    reversing the earlier Report-Only-only gate): `add_csp_header()` appends
    `report-uri` in both modes, and `receive_csp_report()` is gated on
    `csp_enabled` alone (still fully closed 403 when CSP is off). So real
    production breakage after enforcing is still surfaced as warnings. Poll +
    UI copy updated to match (enforce-mode warnings flagged amber as "currently
    blocked on your live site").
  - `data:` added to the default `script-src` (in both `DEFAULT_CSP` and the
    `csp_directives` schema default) so LiteSpeed's data:-URI inline scripts
    aren't blocked out of the box on the plugin's own target platform. Marginal
    XSS tradeoff since `'unsafe-inline'` is already present.
  - React "Allow" now maps bare scheme blocks to real tokens
    (`data`→`data:`, `blob`→`blob:`, plus the existing `inline`→`'unsafe-inline'`
    / `eval`→`'unsafe-eval'`), since browsers report a blocked data: script as
    the bare word "data".
  **Verified:** `php -l` clean; scratch harness confirms the new default
  round-trips and `report-to`/`CSP_REPORT_GROUP` are gone; `npm run build` +
  `lint-js` (changed component) clean. **Note for user:** on their live site the
  instant un-break (no update needed) is to flip Report-Only back ON — it never
  blocks. **Outstanding:** live QA of the 1.6.1 build (confirm reports now land
  promptly in both modes and "Allow" of a data: block adds `data:`); regenerate
  `.pot`.

- 2026-07-15 (localized fonts render bold — root cause + plan, branch
  `claude/plugin-font-weight-issues-2xfjms`): user reported (with DevTools
  screenshots of onedog.solutions) that after font localization, footer
  newsletter links and blog archive/single-post body copy render at ~700
  while computed styles show `font-weight: 400`. **Root cause found and
  verified live against Google's API — this is NOT a discovery gap** (which
  is what 1.7.0/`e986f48` addressed): Google serves variable fonts for many
  families now, and for Roboto Condensed v31 both `css?…:300,400,700` (v1,
  what BB Theme enqueues) and `css2?…wght@300;400;700` return 21 `@font-face`
  blocks over only **7 unique `.woff2` URLs** (one shared file per
  unicode-range subset, blocks in ascending weight order). The module dedupes
  faces **by src URL** in three places (`parse_font_faces()`,
  `scan()`'s union, `find_inlined_gstatic_faces()`), so the last block per
  URL — always the heaviest weight — is the only one that survives into the
  generated `fonts.css`. The stylesheet ends up declaring the family at 700
  only; the browser uses that sole face for all weights (VF instanced at the
  700 descriptor), body text renders bold, computed style still reports 400.
  Wrote `FONT_WEIGHT_FIX_PLAN.md` (root, `.distignore`d) specifying the fix.

- 2026-07-15 (font-weight-collapse fix implemented, → 1.7.1, same branch):
  implemented `FONT_WEIGHT_FIX_PLAN.md` in full.
  **F1 — identity-keyed dedupe** (`class-spfw-module-fonts.php`):
  `parse_font_faces()` now keys each parsed face on `sha1()` of its
  whitespace-normalized block text (added as `$face['key']`) instead of
  `$face['src_url']`, so every distinct weight/style/unicode-range block
  survives even when several share one `.woff2` URL; byte-identical blocks
  seen twice (e.g. captured via both the enqueue pipeline and an HTML regex
  pass) still collapse to one. `scan()`'s per-CSS-URL union and
  `find_inlined_gstatic_faces()` both switched from keying on `src_url` to
  keying on `key`.
  **F2 — per-scan download memoization**: faces now legitimately share a
  `src_url` (up to 3 weights per file for a typical VF family), so `scan()`
  gained a `$downloaded[ $src_url ]` memo keyed by URL — each unique
  `.woff2` is fetched from `fonts.gstatic.com` exactly once per scan
  regardless of how many faces reference it; `$files`/`families` still
  report one row per face (correct — same file, different weight labels).
  **F3 — stale-install remediation**: `fonts.needs_rescan` (bool, default
  false) added to the schema (`class-spfw-settings.php` defaults +
  `sanitize()` via `to_bool()`). New migration
  `run_font_rescan_migration()` fires once, when
  `version_compare($stored_ver, '1.7.1', '<')` and
  `fonts.discovered.css` is non-empty — flips `needs_rescan` true without
  touching the existing (still-serving) CSS, so nothing breaks mid-upgrade.
  `SPFW_Module_Fonts::finish_scan()` now always sets `needs_rescan = false`
  (found or empty result) since any scan under the fixed generator
  supersedes the stale marker. Surfaced two ways, mirroring
  `SPFW_Module_Hardening`'s missing/altered pattern: a dismiss-by-fixing
  `admin_notices` warning (`maybe_show_rescan_notice()`/
  `render_rescan_notice()`, gated `manage_options`, linking to the Fonts
  tab — note the link's `tab=fonts`/`tab=hardening` query arg is decorative
  only, since `App.jsx` doesn't read a tab param from the URL; this matches
  the pre-existing Hardening notice's same limitation, not a new one) and an
  amber banner at the top of `FontsSettings.jsx`'s card when
  `fonts.needs_rescan` is true.
  **F4**: bumped to 1.7.1 (plugin header + `SPFW_VERSION` +
  `readme.txt` stable tag/changelog).
  **Verified:** three scratch PHP harnesses (reflection + mocked
  `wp_remote_get`/temp-dir filesystem/stubbed `get_option`, not committed),
  built against the *real* Google Fonts API responses captured live this
  date (21 blocks / 7 URLs for `Roboto Condensed:300,400,700` on both v1 and
  v2 endpoints): (1) parser — all 21 blocks survive (vs. 7 under the old
  URL-keyed dedupe, confirmed by deliberately reproducing the old logic
  inline and showing it collapses to weight-700-only), every shared URL
  keeps all 3 weights, duplicate-content union still dedupes correctly,
  static per-weight-URL families unaffected, `find_inlined_gstatic_faces()`
  keeps all 21; (2) full `scan()` flow — exactly 7 network fetches for 21
  faces (memoization), exactly 7 files on disk, generated CSS has 7 blocks
  each at weight 300/400/700 with zero remaining `gstatic.com` references,
  `needs_rescan` clears; (3) migration — fresh installs and never-scanned
  1.7.0 installs stay `false`; a 1.7.0 install with existing `discovered.css`
  flips to `true` and it's actually persisted (re-fetched with cache
  cleared); a 1.7.1 install that's already been rescanned is left alone.
  `php -l` clean on all 3 changed PHP files; `npm install && npm run build`
  succeeds; `wp-scripts lint-js` clean on `FontsSettings.jsx` (the 2
  pre-existing `CoreSettings.jsx:476` a11y errors are untouched/out of
  scope, confirmed by a full `src/` lint pass). **Outstanding:** live
  QA on onedog.solutions (re-scan, confirm the banner/notice clear, confirm
  all three weights present in the served `fonts.css`, purge LSCache, and
  visually confirm footer/blog copy renders at the correct weight); `.pot`
  regeneration remains outstanding project-wide (unchanged backlog item).

- 2026-07-15 (release housekeeping): merged `claude/plugin-font-weight-issues-2xfjms`
  into `main` (fast-forward — no divergence). Produced a test ZIP
  (`simple-performance-for-wordpress-1.7.1.zip`, gitignored, not committed) from a
  fresh `npm run build`, staged and packaged per `.distignore` (verified `build/`
  present, all excluded dev paths absent, `php -l` clean on every staged PHP file,
  version header confirmed 1.7.1) for the user to install and QA on a live
  WordPress site.

- 2026-07-20 (Disable WP Sitemaps + Remove robots max-image-preview, → 1.8.0,
  branch `claude/wp-sitemaps-robots-toggles-eaoris`, merged to `main`): folded
  two single-hook standalone plugins ("Disable WP Sitemaps" 1.8.9 and "Disable
  WP Robots" 2.4) into the Core module as two new toggles rather than new
  modules — both map directly onto the existing boolean-setting → conditional-
  hook pattern. **Schema** (`class-spfw-settings.php`): added
  `core.disable_wp_sitemaps` and `core.remove_robots_max_image_preview` to
  `defaults()` (both `false`) and to the `$core_bools` sanitize list. No
  migration needed — additive boolean defaults merge in on every `get()` via
  `merge_recursive()`, so existing installs pick them up as OFF with no
  behavior change. **Behavior** (`class-spfw-module-core.php`): in `register()`,
  `disable_wp_sitemaps` → `add_filter( 'wp_sitemaps_enabled', '__return_false' )`
  (disables core `wp-sitemap.xml`); `remove_robots_max_image_preview` →
  `remove_filter( 'wp_robots', 'wp_robots_max_image_preview_large' )` (drops the
  `max-image-preview:large` directive from the robots meta tag). The
  `remove_filter` runs at `plugins_loaded`/`register()` time, before `wp_robots`
  fires in `wp_head`, matching the source plugin. **UI**
  (`CoreSettings.jsx`): two `toggleRow()` entries appended to the **Head
  Cleanup** card (robots meta + sitemap are both head/discovery output); no
  wiring changes since `App.jsx` already routes Core toggles through
  `handleChange('core', …)`. **Versioning**: bumped to 1.8.0 (plugin header +
  `SPFW_VERSION` + `readme.txt` stable tag, feature list, and `= 1.8.0 =`
  changelog). Only the trivial, un-copyrightable hook calls were reimplemented;
  the source plugins' GPL headers/readmes and their `disable-wp-sitemaps` /
  `disable-wp-robots` text domains were not carried over (new strings use this
  plugin's `simple-performance-for-wordpress` domain). **Verified:** `php -l`
  clean on both changed PHP files; `npm install && npm run build` succeeds and
  the minified `build/index.js` contains both new setting keys.
  **Outstanding:** live WordPress QA (see Next action) — the two runtime
  behaviors were not exercised in the build environment; `.pot` regeneration
  remains the unchanged project-wide backlog item.

- 2026-07-20 (release housekeeping): merged
  `claude/wp-sitemaps-robots-toggles-eaoris` into `main` (fast-forward — no
  divergence). Produced a test ZIP (`simple-performance-for-wordpress-1.8.0.zip`,
  gitignored, not committed) from a fresh `npm run build`, staged and packaged
  per `.distignore` (verified `build/` present, dev paths absent, `php -l` clean
  on staged PHP, version header 1.8.0) for the user to install and QA on a live
  WordPress site.

- 2026-07-22 (CSP policy builder coverage gaps, → 1.9.0, branch
  `claude/policy-builder-coverage-gaps-3dwztj`, merged to `main`): landed two
  coverage-gap fixes to the CSP policy builder that were developed in parallel
  and originally tagged 1.8.0 on their branch; since `main` had already shipped
  1.8.0 for the sitemaps/robots toggles, the work was re-versioned to **1.9.0**
  on merge (plugin header + `SPFW_VERSION` + `readme.txt` stable tag and
  changelog). **worker-src:** added a "Workers (Web / Service / Shared Workers)"
  directive row to the builder (`CspPolicyCard.jsx`), added `worker-src`
  to the managed-directive allowlist and to the recommended default policy
  (`class-spfw-settings.php` — `'self' blob:`), and to `DEFAULT_CSP`
  (`class-spfw-module-hardening.php`); `blob:` added as a preset chip on the
  Scripts and Styles rows. **Effective-directive collapse:** violations reported
  against the granular `script-src-elem`/`script-src-attr`/`style-src-elem`/
  `style-src-attr` fallbacks are now folded to their base `script-src`/
  `style-src` directive via a new `DIRECTIVE_ALIASES` map in
  `class-spfw-rest-settings.php`, so they group under (and can be "Allow"-ed
  from) the row the policy actually emits instead of the "other" bucket.
  **Verified:** `php -l` clean on all changed PHP; `npm run build` succeeds.
  **Outstanding:** `.pot` regeneration remains the standing backlog item; live
  WordPress QA of the new worker-src row and violation grouping not exercised in
  the build environment.

- 2026-07-22 (Beaver Builder font discovery removed, 1.10.0): the Beaver
  Builder settings-based font discovery (added earlier the same day, salvaged
  from the obsolete `claude/branch-cleanup-state-ck3owq` branch) was removed
  because it was causing fewer fonts to be discovered overall. The methods
  `beaver_builder_css_urls()`, `find_font_fields()`, `flatten_settings()`,
  `google_specs_to_urls()`, `beaver_builder_google_catalog()`, and
  `family_is_google_font()` were deleted from `class-spfw-module-fonts.php`,
  along with the call site in `scan()`. Font discovery reverts to the
  rendered-page scan + manual declarations approach.
  **Verified:** `php -l` clean.

- 2026-07-22 (translation template regenerated, 1.10.0): cleared the
  long-standing `.pot` backlog item that every recent release entry had deferred.
  Ran `wp i18n make-pot . languages/simple-performance-for-wordpress.pot
  --slug=simple-performance-for-wordpress
  --domain=simple-performance-for-wordpress
  --exclude=node_modules,build,vendor,.git,tests` (WP-CLI 2.12.0, same generator
  as the prior file). Extracts all strings that had accumulated unextracted since
  the file was last generated at 1.0.0 — Step 10 (quick-toggle parity +
  WooCommerce), the font-weight and discovery fixes, the security-headers/HSTS/CSP
  work, the sitemaps/robots toggles, and the 1.9.0 `worker-src` row — growing the
  template from ~40 to **225 msgids** and bumping Project-Id-Version to 1.10.0.
  No `.po`/`.mo` locale files exist yet, so nothing downstream needed
  reconciling. **Verified:** WP-CLI reported success; the new
  `Workers (Web / Service / Shared Workers)` string is present. A fresh release
  ZIP (`simple-performance-for-wordpress-1.10.0.zip`) was built afterwards for
  live install/QA.

- 2026-07-22 (CSP CDN reporting fix, → 1.11.0): user reported that after placing
  oregontradeswomen.org behind QUIC.cloud CDN, the CSP Policy Builder's blocked
  script discovery (violation-report collection) stopped working — GTM scripts
  showed `ERR_BLOCKED_BY_ORB` in DevTools but no violations appeared in the admin.
  **Root cause:** `csp_report_url()` used `rest_url()` verbatim, which derives
  from `siteurl` — behind a CDN that terminates TLS at the edge, this produced an
  `http://` report-uri on an `https://` page (mixed-content → browser silently
  drops the POST) or pointed at the origin hostname instead of the public domain.
  The plugin already solved identical proxy-awareness for HSTS (`is_https_request()`)
  but never applied it here. **Fixes (4 files):**
  - `class-spfw-module-hardening.php`: extracted `request_origin()` (returns
    `{scheme, host}` from `X-Forwarded-Proto`/`X-Forwarded-Ssl`/
    `X-Forwarded-Port`/`X-Forwarded-Host`/`HTTP_HOST`, comma-separated first-entry
    handling, port-suffix stripping); refactored `is_https_request()` to delegate
    to it (DRY); rewrote `csp_report_url()` to rewrite the `rest_url()` output's
    scheme+host from `request_origin()`; added `ensure_connect_src_allows()` which
    injects the report origin into the policy's `connect-src` when it differs from
    `home_url()`'s origin (no-op when same-origin or when `'self'`/`https:` already
    present).
  - `class-spfw-rest-settings.php`: `receive_csp_report()` now emits
    `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`,
    `Pragma: no-cache`, and `X-Robots-Tag: noindex, noarchive` before any logic,
    so QUIC.cloud/LiteSpeed Cache never caches the 204/403 response.
  - `CspPolicyCard.jsx`: when no violations are collected and CSP is enforcing
    (not report-only), shows a CDN diagnostic hint explaining forwarded-header
    requirements, REST-endpoint caching pitfalls, and clarifying that
    `ERR_BLOCKED_BY_ORB`/`ERR_BLOCKED_BY_RESPONSE` are not CSP violations.
  - Version bumped to 1.11.0 (plugin header + `SPFW_VERSION` + `readme.txt`
    stable tag + changelog).
  **Verified:** `php -l` clean on all 3 changed PHP files; `npm run build`
  succeeds; `wp-scripts lint-js` clean on `CspPolicyCard.jsx`; `npm run lint:css`
  clean. **Outstanding:** live QA on a QUIC.cloud-proxied site (confirm reports
  arrive, report-uri carries public HTTPS origin, endpoint not cached); `.pot`
  regeneration for the new CDN-hint string.

- 2026-07-22 (textarea multiline input fix, → 1.11.2): user reported that none
  of the textarea fields in the admin UI allowed typing more than one line.
  **Root cause:** the controlled `<textarea>` components in `FontsSettings.jsx`
  (Manual font weights, Extra pages to scan) and `RestApiSettings.jsx`
  (Whitelist routes) ran `textToList()` → `listToText()` on every keystroke;
  `textToList()` calls `.filter(Boolean)` which strips the trailing empty string
  produced by pressing Enter, so the newline was immediately removed from the
  controlled value. The "Disable namespaces" textarea in `RestApiSettings.jsx`
  was already immune (it used local state + `onBlur` commit). **Fix (2 files):**
  - `FontsSettings.jsx`: added `localManualFamilies` and `localExtraUrls` state
    with `useEffect` sync from external settings; both textareas now update only
    local state on change and commit the parsed list on blur.
  - `RestApiSettings.jsx`: added `localWhitelistText` state with `useEffect`
    sync; the Whitelist routes textarea uses the same local-state + blur-commit
    pattern.
  Version bumped to 1.11.2 (plugin header + `SPFW_VERSION` + `readme.txt`
  stable tag + changelog).
  **Verified:** `npm run build` succeeds (webpack 5.108.4, no errors).

- 2026-07-31 (Phase B — .htaccess subsystem rework, → 1.14.0):
  B0: refactored `SPFW_Htaccess` from hardcoded if/else to a TARGETS map
  with two ownership modes (`own_file` for plugins/uploads, `marker_block`
  for site root via `insert_with_markers()`). Added `legacy_payload_hashes()`
  and `run_payload_migration()` so pre-1.14.0 installs are silently migrated
  without a false "file modified" alarm. B1: replaced `<Files *.php>` with
  `<FilesMatch "\.(?i:php[0-9]*|phtml|phps|phar|inc)$">` covering all
  dangerous extensions. B2: new root target with two composed toggles
  (`protect_sensitive_files`, `block_xmlrpc_file`), integrity = sha1 of the
  extracted marker block only. Self-check safety net fires on next admin
  load after a write and auto-removes the block on 500. New UI card in
  HardeningSettings.jsx. Version bumped to 1.14.0.

  **Verified:** `npm run build` succeeds (webpack 5.108.4, no errors).

- 2026-07-31 (Phase A — speed & hardening gap-closure, → 1.13.0):
  implemented six low-risk items from the gap-closure plan. A1: disable block
  editor frontend CSS (`core.disable_block_css` + `core.block_css_smart_mode`)
  in `class-spfw-module-core.php`. A2: streamline dashboard
  (`core.streamline_dashboard`) removes five widgets including the
  blocking outbound HTTP request. A3: disable Application Passwords
  (`hardening.disable_app_passwords`) in `class-spfw-module-hardening.php`.
  A4: generic login error messages (`hardening.generic_login_errors`).
  A5: sitemap author-leak fix — `wp_sitemaps_add_provider` filter removes
  the users provider when `block_author_enum` is on (no new toggle).
  A6: font preloading — unconditional `<link rel="preload">` for up to 4
  localized .woff2 files in `class-spfw-module-fonts.php`. React UI updated
  in CoreSettings.jsx and HardeningSettings.jsx. Version bumped to 1.13.0
  (plugin header + SPFW_VERSION + readme.txt stable tag + changelog). .pot
  regenerated.

  **Verified:** `npm run build` succeeds (webpack 5.108.4, no errors).

- 2026-07-23 (MainWP child-side bridge, → 1.12.0): added
  `includes/class-spfw-mainwp-child.php` — a lightweight bridge class
  (`SPFW_MainWP_Child`) that hooks `mainwp_child_extra_execution` to let the
  companion "MainWP for Simple Performance for WordPress" dashboard extension
  read (`get_settings`) and update (`update_settings`) plugin settings over
  MainWP's signed dashboard-to-child channel. The class is loaded and
  instantiated in the main plugin bootstrap file. Version bumped to 1.12.0
  (plugin header + `SPFW_VERSION` + `readme.txt` stable tag + changelog).

- 2026-08-16 (Option Cleaner & Ghost Capability Cleaner ported):
  ported the orphaned-options scanner and ghost-capability stripper from
  `beaver-builder-custom-admin` into Simple Performance. Created
  `includes/modules/class-spfw-option-cleaner.php` (`SPFW_Option_Cleaner` —
  auto-scan with prefix grouping, owned-prefix derivation from installed
  plugins, core safelist, transient cleanup on delete),
  `includes/modules/class-spfw-capability-cleaner.php`
  (`SPFW_Capability_Cleaner` — role scan, core-capability lookup map,
  prefix-based `remove_cap()` across all roles), and
  `includes/api/class-rest-option-cleaner.php` (`SPFW_Rest_Option_Cleaner`)
  registering four endpoints under `simple-performance/v1`:
  `GET /option-cleaner/scan`, `POST /option-cleaner/delete`,
  `GET /option-cleaner/capabilities`,
  `POST /option-cleaner/capabilities/delete`. All endpoints enforce
  `manage_options` capability; inputs sanitized via `sanitize_key`.
  The plugin's own `spfw` prefix is always protected from deletion.
  Both module files and the REST controller are loaded in
  `SPFW_Plugin::boot()` (on-demand — no runtime hooks). Added
  `src/components/OptionCleanerSettings.jsx` with auto-scan, manual-prefix
  search, ghost-capability scan, select-all/delete, and inline status
  feedback; registered as the "Option Cleaner" tab in `App.jsx`.
  **Verified:** `php -l` clean on all 4 PHP files.

### Step 12 — Database Cleanup & Optimization Module ✅
`includes/modules/class-spfw-module-database.php` (`SPFW_Module_Database`).
Eight cleanup targets: post revisions, auto-drafts, trashed posts, spam
comments, trashed comments, expired transients, all transients, table
optimization. Scan returns counts per target; optimize runs batched
(500 rows/iteration) cleanup using WordPress APIs (`wp_delete_post_revision`,
`wp_delete_post`, `wp_delete_comment`, `delete_transient`,
`delete_site_transient`, `OPTIMIZE TABLE`). Optional WP-Cron scheduling
(daily/weekly/monthly) registered via `cron_schedules` filter;
schedule changes clear and re-register the event. Deactivation clears the
cron hook. REST routes added to `SPFW_Rest_Settings`:
`GET /spfw/v1/settings/database-scan` and
`POST /spfw/v1/settings/database-optimize`. Settings group `database`
added to `SPFW_Settings` with boolean target toggles and whitelisted
schedule value. React UI (`DatabaseSettings.jsx`) renders inside the
Option Cleaner tab with scan counts, per-target checkboxes, optimize
button with result summary, and schedule dropdown.
**Verified:** `php -l` clean on all modified PHP files.

### Step 13 — LiteSpeed Cache compatibility: whitelist authz fix, blob: CSP, allow-canaries ✅
Field report (maddogproducts.com, 2026-09-08): after enabling the plugins and
uploads directory hardening, LiteSpeed Cache broke in two independent ways. Both
are plugin defects, not server misconfiguration.

**Defect 1 — the PHP whitelist does not work on any server that honors
`<FilesMatch>`.** `SPFW_Htaccess::payload_deny_php_for_target()` emits the
whitelist allow chain (`RewriteCond` → `RewriteRule … [L]`) and then appends the
blanket `<FilesMatch>…Require all denied` block unconditionally. mod_rewrite's
`[L]` does not exempt a file from authz, so on Apache and LiteSpeed Enterprise a
whitelisted file is still 403'd; it only appears to work on OpenLiteSpeed, which
ignores `<FilesMatch>`. Fix: when the whitelist is non-empty, emit a per-file
`<Files "basename">Require all granted</Files>` (plus the pre-2.4
`Order allow,deny` / `Allow from all` fallback) *after* the deny block — Apache
merges `<Files>`/`<FilesMatch>` in source order, so the later section wins.
`<Files>` matches basename only, but the existing `RewriteCond %{REQUEST_URI}`
chain still `[F,L]`s any other path, so the pair stays path-precise. Deliberately
not `<If>`: it requires `AllowOverride All`, the same 500 risk that keeps
`Options -Indexes` out of the payload.

**Defect 2 — `DEFAULT_CSP` omits `blob:` from `script-src`.** LiteSpeed's "Load
JS Delayed" re-executes inline scripts through `URL.createObjectURL(new Blob(…))`.
`blob:` is a distinct scheme that `https:` does not cover, so every delayed script
is refused, which is the real cause of the `jQuery is not defined` /
`wp is not defined` / `setDefaults` cascade in the field report. `worker-src`
already carries `blob:`; `script-src` must too.

**Defect 3 — the enforcement probe cannot see either failure.**
`probe_htaccess_enforcement()` only probes that denies deny. A site 403'ing a file
the admin explicitly whitelisted reports as fully healthy.

Deliverables:
- `includes/class-spfw-htaccess.php`: whitelist authz exemptions after the deny
  block (Defect 1).
- `includes/class-spfw-settings.php`: 2.11.0 `reconcile_htaccess_on_upgrade()`
  migration so authored files pick up the new payload without a manual Restore;
  one-time append of `blob:` to a stored `csp_directives['script-src']` so
  installs already in Builder mode are not left broken.
- `includes/modules/class-spfw-module-hardening.php`: `blob:` in `DEFAULT_CSP`
  (`default_csp_directives()` derives from it, so the builder follows);
  `KNOWN_DIRECT_ACCESS_PHP` map + `whitelist_suggestions()`; allow-mode canaries
  in `probe_htaccess_enforcement()` and a `whitelist_blocked` state in the pure
  `shape_enforcement_result()` (allow rows never move the `htaccess_honored`
  vhost verdict — an inert .htaccess would let them through too).
- `includes/class-spfw-rest-settings.php`: expose `php_whitelist_suggestions`.
- `src/components/PhpWhitelistCard.jsx`: LiteSpeed Guest Mode in the pre-fill
  list; a detected-but-not-whitelisted warning with one-click add. Detection is
  surfaced, never auto-applied — a whitelist that grows unseen is the wrong
  default for a hardening plugin.
- `src/components/HardeningSettings.jsx`: `allowed` / `whitelist_blocked` pills
  and a distinct headline; per-row React key made unique (whitelist rows share
  the `whitelist` target key).
- Tests: whitelist `<Files>` allow must follow the `<FilesMatch>` deny (the
  assertion whose absence let Defect 1 ship); `blob:` present in the emitted
  `script-src`; `whitelist_blocked` shaping.

Acceptance: `npm run build` clean, PHPUnit green, `php -l` clean, `.pot`
regenerated, version synchronized to 2.11.0.

### Step 14 — OpenLiteSpeed restart cost: auto-allow, staleness reporting, no-op writes ✅
Follow-up to Step 13, from the same site. The 2.11.0 fix was correct but did not
help that server, because **OpenLiteSpeed parses .htaccess rewrite rules once —
on first access to the directory after startup — and caches them until a
graceful restart.** Verified against several independent sources; there is no
`autoReload` setting, no mtime check, and no per-directory invalidation in
1.8.x. A forum thread tagged "Implemented" exists but could not be read (the
build environment's egress proxy blocks `forum.openlitespeed.org` and
`docs.openlitespeed.org`), and every other source says 1.8.3/1.8.4 shipped
without it — treat as unconfirmed.

Two consequences that shape this step:
- On OLS the `<Files>`/`<FilesMatch>`/`Require` half of the payload is ignored
  outright, so Step 13's authz grant fixes Apache and LiteSpeed Enterprise and
  does nothing there. On OLS only the RewriteCond/RewriteRule chain matters —
  and that is precisely what is cached.
- The restart itself cannot be avoided, and the plugin must never try: PHP runs
  unprivileged, restarting mid-request kills the request, and a WordPress
  plugin that can restart the web server is a liability. The reload-on-mtime
  cron some admins run belongs in ops config, not here.

So the goal is not to dodge the restart but to need it **once**, and to stop the
UI reporting green while the server is out of step. The old sequence was: enable
hardening → write → restart → front end breaks (guest.vary.php now 403s) →
notice → whitelist → write → restart. Two restarts, broken site in between.

Deliverables:
- `includes/class-spfw-htaccess.php`: `effective_whitelist()` = the admin's
  `php_whitelist` plus `auto_allowed_paths()` — the entries of
  `KNOWN_DIRECT_ACCESS_PHP` that actually exist on disk. The first payload
  written is therefore already correct on a LiteSpeed site: one restart, no
  broken window. Gated on file existence (a site without LiteSpeed gets a
  blanket deny) and on a new toggle.
- `includes/class-spfw-settings.php`: `hardening.auto_allow_known_php`
  (default true) so an admin who wants a total deny keeps that option; 2.12.0
  reconcile migration so existing installs pick the allowance up.
- `includes/class-spfw-htaccess.php`: `write_own_file()` and
  `write_marker_block()` return early when the content already matches byte for
  byte, refreshing only the stored hash. Every needless rewrite costs an OLS
  restart, and the caller's whitelist-change check is order-sensitive, so
  reordering the list used to trigger one.
- `includes/modules/class-spfw-module-hardening.php`:
  `current_htaccess_hashes()` fingerprints the files at probe time (stored as
  `payload_hashes` on the enforcement result) and `htaccess_changed_since_probe()`
  compares it to disk. Returns false when no probe has run or the stored result
  predates the fingerprint — an unknown is not a warning.
  `whitelist_suggestions()` now returns empty while auto-allow is on, since the
  payload already permits those files and warning would send the admin to fix a
  problem they do not have.
- UI: an "Auto-allow known plugin endpoints" toggle that also lists the paths
  being auto-allowed (visible policy, not a hidden hole); a "changed since last
  verified" banner naming the OLS restart and its command; and the
  whitelisted-but-blocked error now leads with the cached-rules explanation.
- `tests/bootstrap.php`: a minimal `WP_Filesystem` stub. The write path was
  previously untestable — `filesystem()` would try to require
  `wp-admin/includes/file.php` and fatal — which is why every payload test pins
  a high stored version to keep migrations from writing.

Also fixed a latent order-dependency the new tests exposed: two subdirectory-
install tests set `$spfw_test_home_url` and never restore it, so every test
defined after them ran against a `/blog` install. Now reset in `setUp()`.

Acceptance: PHPUnit 99/218, Jest 26/26, `npm run build` clean, `php -l` clean,
PHPCS and `lint:js` at baseline, `.pot` regenerated, version 2.12.0.

### Step 15 — Dashicons dequeue-not-deregister (logged-out stylesheet loss) ✅
Field report from the same site: with the plugin active, an anonymous visitor
got a WooCommerce product page whose add-on option fields rendered as bare
unstyled selects — the Font `<select>` the swatch UI replaces was still visible
— and the required fields could not be completed, so no order could be placed.
The same page rendered correctly when logged in. Reported as a hardening
problem; the `.htaccess` files are not involved.

`SPFW_Module_Core::maybe_deregister_dashicons()` called `wp_deregister_style()`
behind a `! is_user_logged_in()` gate. Deregistering removes the handle from
the registry, and `WP_Dependencies::all_deps()` then silently skips every
enqueued item whose dependencies are not all registered, plus anything
depending on those — so the toggle removed whichever add-on / variation-swatch
stylesheet declared `dashicons` as a dependency, for customers only. It is the
only place in the plugin that removes a front-end asset for logged-out visitors
and not for logged-in ones, which is what makes the attribution decisive.

Deliverables:
- `includes/modules/class-spfw-module-core.php`: `maybe_dequeue_dashicons()`
  uses `wp_dequeue_style()`. Same saving when nothing needs the handle; when a
  queued stylesheet declares it as a dependency WordPress resolves and prints
  it, which is the correct outcome. `maybe_deregister_dashicons()` is retained
  as a delegating alias so a site that unhooked it by name still works.
- `tests/bootstrap.php`: recording stubs for `add_action`, `wp_dequeue_style`,
  `wp_deregister_style`, `is_user_logged_in`, plus `remove_action` /
  `remove_filter` / `is_admin` no-ops, so `SPFW_Module_Core` can be loaded and
  `register()` called under test.
- `tests/Dashicons_Dequeue_Test.php`: dequeue-not-deregister when logged out,
  no removal when logged in, the legacy alias gets the fixed behavior, and
  `register()` attaches the new callback (so the behavioral tests cannot pass
  while the hook still points at the old one).
- UI copy and `readme.txt` say what the toggle now does.

Acceptance: PHPUnit 106 tests / 228 assertions (4 new; verified failing against
the old `wp_deregister_style()` call and passing after), Jest 26/26,
`npm run build` clean, `php -l` clean, PHPCS 88E/161W and `lint:js` 266 both
unchanged at their baselines, `.pot` regenerated (485 entries, one string
reworded), version synchronized to 2.12.2 across the plugin header,
`SPFW_VERSION`, `readme.txt` and `package.json`.

### Step 16 — `wp-embed` dequeue-not-deregister ✅
The follow-up Step 15 flagged and deferred. `deregister_embed_script()` called
`wp_deregister_script( 'wp-embed' )` on `wp_footer` priority 1 — ahead of
`wp_print_footer_scripts()` at 20, so a footer script declaring `wp-embed` as a
dependency was in range of the same silent drop.

Nothing was reported broken by it, and nothing could have been mistaken for the
2.12.2 bug: the removal is unconditional, so it hits logged-in and logged-out
visitors alike and cannot produce a logged-out-only failure. It is fixed
because it is the identical defect and dequeuing costs nothing, not because a
symptom forced it.

Deliverables:
- `includes/modules/class-spfw-module-core.php`: `dequeue_embed_script()` uses
  `wp_dequeue_script()`, with `deregister_embed_script()` retained as a
  delegating alias, mirroring the dashicons pair.
- `tests/bootstrap.php`: `wp_dequeue_script` / `wp_deregister_script` recording
  stubs alongside the style pair.
- `tests/Dashicons_Dequeue_Test.php` → `tests/Asset_Dequeue_Test.php`, renamed
  because it now pins the general contract for both handles rather than one.

Acceptance: PHPUnit 107 tests / 232 assertions (1 new, verified failing against
the old `wp_deregister_script()` call), Jest 26/26, `npm run build` clean,
`php -l` clean, PHPCS and `lint:js` at their baselines, `.pot` regenerated,
version synchronized to 2.12.3.

### Step 17 — CSP report-only collection is blind to the violations that matter ✅

**Field report (2026-09-14, maddogproducts.com).** A logged-out visitor opens the
Xoo Easy Login modal and selects "Lost your password?". reCAPTCHA Enterprise
never produces a token, the form answers *"Anti-spam verification token is
missing"*, and no password reset can be sent. The site had been run in CSP
Report-Only with a collection window and the violation log read clean. On other
sites the same shape: report-only collects nothing, enforcing breaks
JS-dependent features.

The collection tool is not lying about what it received. It is that almost
nothing can reach it, and that the default policy breaks exactly the widgets
that never generate a report. Eight findings, ordered by how much of the
symptom each explains.

#### F1 — The admin never receives the policy they are testing

`hardening.csp_exclude_logged_in` defaults to `true`, and `add_csp_header()`
returns before emitting anything for a logged-in user. So every page the admin
loads while "testing report-only" carries **no CSP header at all** — their
browser has nothing to violate and posts nothing. A 24-hour window can run to
completion while the one person actually driving the site contributes zero
reports. STATE.md already flagged this asymmetry under 2.12.2 ("an enforcing CSP
is applied to customers and never to the admin testing it"); this is that note
cashing out as a bug.

On its own this explains "the collection tool is not picking up scripts".

#### F2 — The only traffic that *can* report is served from the page cache

`add_csp_header()` hooks `send_headers`, which fires only when PHP renders the
response. On the target stack (OpenLiteSpeed + LiteSpeed Cache, often
QUIC.cloud in front) logged-out page views are cache hits, so whether a visitor
gets `Content-Security-Policy-Report-Only` and `report-uri` depends entirely on
what the stored cache entry captured when it was generated. Opening a window
purges (`set_csp_collection()` → `litespeed_purge_all`), but any page not
regenerated during the window reports nothing, and `collection_sampled()`'s
coin-flip is baked into the entry rather than evaluated per visitor — as its own
docblock says.

**Unverified and decisive:** whether LSCache/QUIC.cloud stores and replays a
PHP-set CSP header at all. If it does not, no cache hit can ever carry
`report-uri` and the collector is structurally inert on the stack this plugin
targets. Field check required before any of the work below is scoped (see
Verification).

#### F3 — The violations that break the site are interaction-gated

reCAPTCHA loads when the login/lost-password modal opens; its token call fires
only when the widget executes; Stripe and PayPal `connect-src` only at the
payment step. Passive browsing of home / a post / a page — which is what a
report-only window collects in practice — never reaches any of them. The
codebase already states this for payment bundles (`csp-bundles.js` header
comment, and the builder's own "nothing reports this until a customer reaches
the payment step" warning). The same reasoning covers every third-party widget,
and nothing generalizes it.

An empty log is therefore not evidence. Today the UI presents it as if it were.

#### F4 — The shipped default policy breaks reCAPTCHA by construction

Default `csp_directives` (`SPFW_Settings`, ~line 107):

- `connect-src` → `'self'` only.
- **no `frame-src` at all**, so it falls back to `default-src 'self'`.

Against the reported failure:

- the `https://www.google.com/recaptcha/...` iframe is blocked by the
  `default-src` fallback;
- reCAPTCHA Enterprise's token call to `https://www.google.com/recaptcha/
  enterprise/...` is blocked by `connect-src 'self'` — which *is* the
  "Anti-spam verification token is missing" failure;
- `script-src` keeps `https:` in the defaults, so `api.js` itself survives on
  stock settings. It stops surviving under F6.

Also: `SPFW_Module_Hardening::DEFAULT_CSP` (the string used when the directive
map is empty) and the default directive map disagree — the constant carries
`script-src … blob:` and `worker-src 'self' blob:`, the map omits `blob:` from
`script-src`. Two things both called "the default" that differ is its own
hazard.

#### F5 — The prefill lists omit reCAPTCHA

`TRUSTED_TRACKER_ORIGINS` lists `https://www.google.com` under `frame-src` but
gives it nothing under `script-src` or `connect-src`, and never mentions
`https://www.gstatic.com`. `THIRD_PARTY_BUNDLES` covers Stripe and PayPal only.
An admin who clicks "add trusted trackers" and enforces still has reCAPTCHA
broken — and the gap check (`connectSrcGaps`) only ever examines `connect-src`,
so it cannot report a missing `frame-src` or `script-src` either.

#### F6 — `csp_tighten_script_src` is unsafe as built

Three independent defects, any one of which blocks scripts:

a. **Hashes are computed over the wrong bytes.** `scan_script_hashes()` does
   `$body = trim( $body )` before `hash( 'sha256', $body, true )`. CSP hashes
   the element's exact text content; stripping the leading newline and indent
   changes the digest, so no hash ever matches and *every* inline script is
   blocked the moment tightening is enabled.

b. **`'strict-dynamic'` voids the host allowlist.** `inject_script_hashes()`
   appends it unconditionally and deliberately drops every host and scheme
   source. Supporting browsers then ignore `https:` and `'self'` in
   `script-src`, so any `<script src>` written into the HTML — reCAPTCHA's
   `api.js`, a theme-placed GTM snippet — is blocked unless a *hashed* script
   loaded it. The docblock notes the semantics; nothing in the UI warns that
   turning the toggle on discards the allowlist the admin just built.

c. **The scan sees three pages, server-side.** `get_scan_urls()` returns home +
   newest post + newest page, fetched over `wp_remote_get`. Per-template inline
   scripts (account, cart, checkout, product) are never hashed, and any inline
   script carrying a nonce, cart fragment or timestamp hashes differently on
   every request, so its stored hash is stale on arrival.

The JSON-LD/type skip in the same loop is dead code: it looks up the
already-trimmed `$body` in the untrimmed `$matches[1]` via `array_search()`,
which always fails, and then type-matches against `''`.

#### F7 — The policy tested is not the policy enforced

While a window is open, `ensure_connect_src_allows()` injects the report origin
into `connect-src`; when the window closes that source disappears.
`REPORT_ONLY_IGNORED` strips `frame-ancestors`/`sandbox` from the tested header
and restores them on enforce. So "report-only was clean" is evidence about a
policy that differs from the one that ships — and nothing diffs the two or gates
the switch. Turning off Report-Only is a plain toggle with no confirmation.

#### F8 — `wp-login.php` is outside the policy entirely

`send_headers` does not fire on `wp-login.php`, so the real lost-password page
never carries CSP and can never contribute a report — while the front-end modal
version of the same form (Xoo Easy Login, the one in the report) does. Not a
defect to fix, but it means testing the core login flow proves nothing about the
modal, and the admin has no way to know that.

#### Also noted

`document_uri` is stored on every violation entry and never rendered, so the
admin cannot tell which page produced a violation. Free diagnostic value already
paid for.

Ruled out while investigating: `restapi.require_auth` does **not** block the
report endpoint — `route_in_list()` hard-whitelists the plugin's own
`spfw/v1` namespace regardless of configuration.

---

### What shipped (2.13.0)

All three phases are implemented. The findings above are kept verbatim as the
record of why; this is what each one became.

**Phase 1 — the policy no longer breaks things (F4, F5, F6)**

- `SPFW_Rest_Settings::extract_script_hashes()` is a new pure static that hashes
  a script's **exact** text content. The old inline loop hashed `trim( $body )`,
  so no hash ever matched. Extracted specifically so the behavior could be
  pinned against a known digest rather than only read — and the two tests that
  pin it were verified failing against the old `trim()` before being kept.
  The scan also now covers the WooCommerce shop, cart, checkout, account and a
  product page (`get_script_scan_urls()`), skips non-executable script types
  through a check that actually runs (the old one looked a trimmed body up in
  an untrimmed match array and always failed), and caps the hash list at 64 so a
  per-post inline script cannot grow the header until a proxy rejects it.
- `'strict-dynamic'` is its own setting, `csp_strict_dynamic`, default off.
  `inject_script_hashes()` takes it as a parameter: without it, hashes are added
  and the host allowlist is left alone; with it, the sources it would void are
  dropped so the emitted header says what it means. Bundling the two is what
  made "tighten script-src" silently discard the allowlist the admin had just
  built from the violation log.
- `DEFAULT_CSP` and the default `csp_directives` map are now the same policy,
  asserted equal by test, and both carry `frame-src 'self' https:` and
  `connect-src 'self' https:`. The high-value holes stay closed —
  `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'self'`,
  `default-src 'self'` — and a test pins that too, so widening two directives
  cannot quietly become widening the policy.
- Saved policies are **not** rewritten. A migration that edits an admin's
  security policy without asking is the wrong move even when the policy is
  wrong. Instead `policyRisks()` detects both holes and the builder offers a
  one-click fix with the consequence spelled out.
- A reCAPTCHA bundle joins Stripe and PayPal, and `connectSrcGaps()` is now a
  view over a general `bundleGaps()` that checks **every** directive a provider
  declares. The connect-src-only check could not see the reported failure at
  all. `covered()` understands scheme sources and wildcard hosts, so a policy
  carrying `https:` is not nagged about origins it already allows.

**Phase 2 — a window that collects (F1, F2, F3)**

- `admin_self_test_active()`: while a window is open, an administrator is sent
  the policy despite `csp_exclude_logged_in`. Narrow by construction — window
  open, setting on, `manage_options` — so it cannot leak into normal operation,
  and a window closes itself. Their page views are also never sampled away: a
  sample rate bounds real traffic, and one admin clicking through the site is
  not a volume problem, it is the only traffic guaranteed to reach the pages
  that matter.
- Responses carrying `report-uri` are marked uncacheable (`csp_collect_nocache`,
  default on). Without it a window sees only what the cache regenerated, and the
  sampling coin-flip is decided once per cache entry rather than per visitor.
- Coverage tracking: `record_collection_coverage()` notes which page types a
  window actually reached, keyed to the window's deadline so a new window starts
  clean. At most one write per page type per window. The card renders it as a
  checklist, and says plainly that coverage cannot see interactions — opening a
  captcha-protected form or reaching the payment step requests scripts that
  merely viewing the page does not.
- The card states whether the admin reading it is inside the test population.

**Phase 3 — the switch is gated (F7)**

- Leaving Report-Only opens a confirmation showing violations recorded, page
  types covered, whether the admin's own browsing was included, and which
  directives browsers ignore in Report-Only and are about to start applying.
- `maybe_open_enforcement_window()` opens a 2-hour window on the
  report-only → enforcing transition, so a policy that breaks something records
  what it broke. Never shortens a window the admin already has open, and does
  nothing on any other save.
- Violation rows now render `document_uri`, which was stored all along and never
  shown.

**Not done, and why**

F8 stands: `send_headers` does not fire on `wp-login.php`, so core's login and
lost-password pages carry no CSP. Changing that means emitting the header from a
different hook with different semantics for a page the plugin otherwise does not
touch, which is a larger decision than this step. It is worth knowing that
testing core login proves nothing about a front-end login modal — which is the
form that actually failed in the field.

The F2 field check is still outstanding and is the one thing that could change
the shape of this work: whether LiteSpeed Cache/QUIC.cloud replays a PHP-set CSP
header on a cache hit at all. `csp_collect_nocache` makes the answer not matter
*during a window*, which is what the collector needs. It still matters outside
one: if the header is not replayed, then an enforcing policy is simply absent on
cache hits, and the protection is thinner than the UI implies. Check before
assuming otherwise.

### Verification still owed on real hardware

- With a window open, `curl -I` a logged-out URL that is a known cache hit and
  confirm `Content-Security-Policy-Report-Only` and `report-uri` are present —
  and separately, with no window open, whether the enforcing header survives a
  cache hit at all (the open question above).
- Reproduce the original failure with the DevTools console unfiltered. CSP
  blocks surface as "Refused to …" entries that the screenshot's Errors filter
  may have hidden, and the visible 401 on `recaptcha/enterprise/pat` is a server
  response rather than a CSP block — so it may be a second, independent problem
  (site-key or domain mismatch) that this release does not touch.
- After upgrading, confirm the lost-password flow completes for a logged-out
  visitor with the policy enforcing.

Acceptance: PHPUnit 136 tests / 282 assertions (29 new, in
`tests/Csp_Collection_Test.php`; the two inline-script hash tests verified
failing against the old `trim()` behavior, and the hook-ordering test verified
failing against `send_headers`), Jest 36/36 (10 new), `npm run build`
clean, `php -l` clean, PHPCS 88 errors (at baseline) / 149 warnings (12 below
baseline — an array realignment in `get_csp_report_stats()` cleared pre-existing
alignment warnings), `lint:js` 265 problems (1 below the 266 baseline), `.pot`
regenerated to 523 entries, version synchronized to 2.13.0 across the plugin
header, `SPFW_VERSION`, `readme.txt` and `package.json`.

Three bugs caught during the work, all now fixed and pinned:
`current_page_type()` returned the **integer** 404 because PHP coerces a
numeric-string array key; coverage was first recorded from `send_headers`, which
WP::main() runs BEFORE `query_posts()` and `handle_404()`, so no template
conditional was answerable and every page would have been filed as 'other' — a
checklist silently measuring nothing, now deferred to `template_redirect` and
pinned by a test; and a JS test asserted `*.stripe.com` covers
`m.stripe.network` — it does not, different domain, and the code was right.

### Step 18 — Server abstraction: nginx support and the two staleness clocks ✅
Design written 2026-09-14; implemented 2026-09-15 as 2.15.0 (see the
"implemented" subsection at the end of this step for what was built and what the
four open questions were resolved to). Prompted by the question the
2.12.2/2.12.3 work raised: the hardening subsystem assumes a server that reads
`.htaccess`, and on nginx that assumption is not merely weaker — it is absent.

**The three refresh clocks.** These are independent, and conflating any two of
them produces the kind of false lead recorded in the Step 15 log entry.

| | Apache | OpenLiteSpeed | nginx |
|---|---|---|---|
| Per-directory config | `.htaccess`, re-read per request | `.htaccess`, read once at startup per directory, then cached | none, by design |
| Rewrite-rule refresh | immediate | graceful restart | `nginx -s reload` (needs root) |
| Per-directory PHP settings | `.htaccess` (mod_php) or `.user.ini` (FPM) | `.user.ini` | `.user.ini` |
| `.user.ini` refresh | `user_ini.cache_ttl`, default 300s | same | same |
| Page-cache purge | plugin's own | LSCache, independent of config reload | FastCGI cache / plugin, independent |

The `.user.ini` row is the interesting one: it is not instant either, but it is
a **TTL, not a privileged action**. Five minutes and it applies itself. That is
a better operational story than the OLS restart and it is available on every
FPM stack, OpenLiteSpeed included.

**Why nginx cannot be served the current way.** nginx has no `.htaccess`
equivalent and will not get one — per-directory config was rejected
deliberately, because honoring it costs a `stat()` walk up the tree on every
request. Config is read at startup or on SIGHUP, and a reload needs root. PHP
runs unprivileged and must stay that way, so there is no version of "the plugin
writes a file and the rule takes effect." Today `SPFW_Htaccess::write()` fires
regardless of server, so an nginx site gets a file nothing reads and a UI
implying it is protected. The enforcement probe would already report the truth;
nothing asks it to.

**What is actually available, in descending order of honesty.**
1. *Generate the vhost snippet, then verify over HTTP.* We already own the hard
   half: `SYNTHETIC_CANARY` and the enforcement probe are entirely
   server-agnostic. That probe is the most portable thing in the subsystem and
   should become the single source of truth for every strategy below.
2. *`.user.ini` + `auto_prepend_file` — the real nginx analogue for blocking PHP
   execution.* `auto_prepend_file` is `PHP_INI_PERDIR`, so a `.user.ini` in
   `wp-content/uploads/` makes every PHP request in that tree run a guard that
   exits unless the caller is a legitimate entry point. Wordfence's "Extended
   Protection" is the precedent. Three constraints to design around: it covers
   PHP execution only and cannot touch static files; a wrong path in
   `auto_prepend_file` fatals **every** PHP request in that tree, so it needs a
   self-test before commit and a recovery path (we have one — `wp-content` is
   writable, so the file can be deleted); and it is FPM-only and inert when
   `user_ini.filename` has been disabled.
3. *For static files there is no PHP fallback at all.* `readme.html`,
   `license.txt`, `*.sql`, `*.bak`, `.env` are served by the web server without
   PHP ever running. The honest options are the snippet or removing the file —
   and for `readme.html` / `license.txt` specifically, deleting is strictly
   better than blocking, and works identically on every server.

Where prevention is unavailable, detection is what remains; the file-integrity
monitor already occupies that slot and should be surfaced as the fallback
rather than presented as an unrelated feature.

Deliverables, in the order they unblock each other:
- `SPFW_Server::detect()` returning apache | litespeed | openlitespeed | nginx |
  iis | unknown, from `$_SERVER['SERVER_SOFTWARE']`, `php_sapi_name()` (the
  `litespeed` SAPI) and `function_exists( 'apache_get_modules' )`. Plus
  `supports_user_ini()`, which must read the live `user_ini.filename` /
  `user_ini.cache_ttl` rather than assume defaults.
- A strategy interface behind the existing `SPFW_Htaccess` entry points:
  htaccess writer (Apache / LiteSpeed), `.user.ini` writer (any FPM stack),
  snippet generator (nginx, IIS, unknown). The probe stays shared and remains
  the verdict for all three, so "is it enforced" never depends on which
  strategy ran.
- Split the two staleness concepts in the UI. *Config staleness* (rules on disk
  differ from the rules the server is running) and *cache staleness* (rendered
  pages differ from current behavior) have different remedies and different
  owners. We report the first already; the PayPal red herring in the Step 15
  entry was purely the second wearing the first's clothes.
- Make "delete it" a first-class alternative to "block it" for the files where
  that is viable, with the same confirm-and-verify flow as the toggles.

Acceptance (when implemented): an nginx install writes no `.htaccess`, shows the
snippet plus an honest "not enforced" verdict from the probe, and blocks PHP in
uploads via `.user.ini` where the stack allows it; an OLS install behaves
exactly as it does today; the probe's verdict is byte-identical in shape across
all three.

**Implemented 2026-09-15 as 2.15.0.** What shipped, and how the four open
questions were resolved.

*The four questions.*

- **(a) Should OpenLiteSpeed prefer `.user.ini` over the rewrite rules it
  already has? No.** The step's own acceptance criterion settles it — "an OLS
  install behaves exactly as it does today" — and the reasoning holds up on its
  own terms: a 300-second TTL is operationally nicer than a graceful restart,
  but that is convenience, not coverage, and OLS is the one server this plugin
  has field evidence for. `.user.ini` also cannot touch static files, so on OLS
  it would be a second, narrower copy of a rule that already works. The
  `.user.ini` strategy is therefore only reachable where `.htaccess` is absent,
  and `test_htaccess_servers_keep_the_htaccess_strategy_everywhere` pins that.
- **(b) `auto_prepend_file` fatals the whole tree when its path is wrong; the
  probe verifies denial, not survival.** Resolved in four parts, in increasing
  order of how much they actually buy.
  1. *Scope.* The strategy applies to `uploads` only, never `plugins`. Uploads
     has no legitimate PHP entry point — refusing all of it is the goal — so a
     broken prepend there refuses requests that were to be refused anyway.
     `plugins/` is the opposite (LiteSpeed's `guest.vary.php` and friends), so
     on a server without `.htaccess` it gets the snippet instead. This is also
     what the acceptance criterion says: "blocks PHP in uploads via `.user.ini`".
  2. *Generation.* Whitelist paths are re-validated against the sanitizer's
     character class and emitted with `var_export()`; the generated source is
     parse-checked with `token_get_all( …, TOKEN_PARSE )` before it is written;
     the `.user.ini` is written only after the guard exists and is readable; the
     guard lives inside uploads rather than in the plugin directory, so deleting
     or renaming the plugin cannot dangle the path.
  3. *A canary that exists.* The `.htaccess` probe's synthetic canary is a
     `.php` path that is deliberately absent, which cannot work here: a deny
     rule fires on the URL before the filesystem is touched, but
     `auto_prepend_file` only runs when the server hands PHP a script that
     exists. Ask for a missing one and PHP-FPM answers "File not found" without
     loading the prepend, so a working guard would read as inert forever. The
     strategy therefore plants a real canary (`spfw-user-ini-canary.php`,
     fixed output, no input) and the reading becomes three-way: 403 refused,
     200 not guarding, 5xx broken.
  4. *Acting on it.* `ENFORCEMENT_CANARIES` gained an opt-in `broken` code list
     — only this canary declares one, so a 5xx elsewhere is still `unknown`,
     because on a deny rule a 500 really could be anything. `broken` reverts the
     `.user.ini` automatically and raises an admin notice, leaving the toggle on
     and falling back to the snippet. A one-off cron (`spfw_user_ini_verify`) at
     write time + `user_ini.cache_ttl` + 60s runs that probe, because probing
     any earlier cannot tell "not picked up yet" from "picked up and ignored".
  The guard's behavior is also executed for real in the test suite: a
  subprocess runs it as `auto_prepend_file` and asserts it refuses a planted
  script, admits a whitelisted one, ignores a script outside the tree, and
  refuses its own canary. That needed a documented `SPFW_GUARD_SELFTEST` env
  check, because the guard declines to act under CLI (a `.user.ini` is never
  read there and WP-CLI must not be refused). The hook can only make the guard
  stricter, never looser, and nothing reachable over HTTP can set it.
- **(c) The `.user.ini` is plain text under the docroot.** The generated nginx
  snippet denies `/\.user\.ini$`, and the guard file is a `.php` under uploads
  that the uploads deny rule already refuses.
- **(d) No nginx host exists here.** Unchanged and unchangeable in this
  environment. Everything nginx-specific stays unconfirmed; see Next action for
  the seven-step live QA that would confirm it.

*What was built.*

- `SPFW_Server` (`includes/class-spfw-server.php`): `detect()` →
  apache|litespeed|openlitespeed|nginx|iis|unknown, `supports_htaccess()`,
  `supports_user_ini()`, `user_ini_filename()`, `user_ini_cache_ttl()`,
  `config_refresh()`, `info()`. The ini values are read live, never assumed —
  a host that blanked `user_ini.filename` has switched the mechanism off.
  OpenLiteSpeed is only labelled as such when the server says so outright:
  both editions commonly advertise plain "LiteSpeed", they are treated
  identically for strategy purposes, and guessing would be worse than the
  honest shared label. Two filters (`spfw_server_kind`,
  `spfw_supports_user_ini`) exist because detection reads what the server says
  about itself, which a proxy or a container image can make wrong.
- `SPFW_Hardening_Strategy` + three implementations + `SPFW_Hardening_Strategies`
  as the resolver. Preference order htaccess → user_ini → snippet; first match
  owns the target. `SPFW_Strategy_Htaccess` is a thin adapter — nothing moved
  out of `SPFW_Htaccess`, deliberately, so the one server with field evidence
  behind it is byte-identical to before. `revert()` asks *every* strategy, not
  just the owner, because a site that changed servers can be holding a file the
  current owner knows nothing about.
- `SPFW_Htaccess::write()` is gated on `supports_htaccess()` at the writer
  rather than only at the strategy layer, so every caller is covered —
  activation hook, upgrade migration, settings import. `status()` gained
  `unsupported`; the snippet strategy reports `advisory`.
- Two staleness clocks, split. `config_staleness()` (rules on disk vs rules the
  server is running; remedy is verify / restart / reload / wait, per server) and
  `cache_staleness()` (rendered pages vs current behavior; remedy is a purge).
  The second has an honest wrinkle worth keeping: this plugin fires
  `litespeed_purge_all` after every save, which reaches nothing on a site whose
  cache is nginx FastCGI or a CDN, so `cache_purged` is only stamped when
  `has_action()` says someone was listening, and the card says `purge_manual`
  when nobody was.
- "Delete instead of block" for `readme.html` / `license.txt`: an allow-list
  (not a path sanitizer) behind `POST /settings/remove-file`, deleting via
  WP_Filesystem then re-requesting the URL and reporting the code it actually
  answers with. The UI states plainly that a core update restores both.
- Uninstall now removes the `.user.ini`, guard and canary, hash-gated. A
  dangling `auto_prepend_file` left by an uninstall would break every PHP
  request under uploads on a site that no longer has this plugin to explain why.

*Gates.* 206 PHPUnit / 476 assertions (was 161/352), 45 Jest (was 42),
`npm run build` clean, `php -l` clean, phpcs 87 errors / 150 warnings across 14
files (unchanged — the six new PHP files are clean), `lint:js` 264 (unchanged),
`.pot` regenerated at 588 entries.

### Step 19 — Font-loader carry-over from `claude/cors-font-loader-errors-01cd2j` ✅
Planned 2026-09-14 in `FONT_LOADER_MERGE_PLAN.md` (root, `.distignore`d); no code
written. Lands the six unmerged commits recorded under Open questions below, as a
**replay rather than a merge**, targeting 2.14.0.

**Four fixes, in the order the branch found them.**

| Src version | Fix |
|---|---|
| 1.13.0 | Localized fonts blocked by CORS after a domain change — `%%SPFW_FONTS_URL%%` token in stored CSS, root-relative URLs when uploads are same-host, self-healing `fonts.css` via a `rendered_for` comparison, `mod_headers`-guarded ACAO `.htaccess` in the fonts directory, upgrade migration, Fonts/CSP diagnostics |
| 1.13.1 | Regenerating `fonts.css` purges QUIC.cloud UCSS/CCSS and the CSS/JS combine cache, not just the page cache — the derived copy was the actual carrier on the reporting site |
| 1.14.0 / 1.14.1 | Per-stage scan diagnostics, persisted across reloads, counts inline on the outcome line, retained on the failure path |
| 1.15.0 | **Discovery was blind to any font it had already localized** — the scan's own loopback dequeued the very stylesheets it was scanning for, so a site's font set froze at whatever its first scan caught |

**Why the conflict list overstates the work.** The branch forked at `84ac510`
and `main` has advanced 48 commits, but measured per file:
`src/components/FontsSettings.jsx` is **byte-identical to the fork point** on
`main`, and `includes/modules/class-spfw-module-fonts.php` differs by **41 lines
in one commit** (`b96a499`, adding `preload_local_fonts()`). Both are taken
wholesale from `d4b2b13`. The remaining four files take one hunk each, and every
anchor still exists on `main` — the REST line at `:247`, the CSP hint string at
`:2068`, the `handleScanFonts()` failure path. The version-bearing files are not
merged at all: `main` wins, and one new 2.14.0 changelog entry is authored.

**Four integration hazards the branch cannot know about**, because they postdate
its fork. These, not the file shuffling, are the reason this needed a session:

1. **`preload_local_fonts()` bypasses the whole fix.** `main` added it after the
   fork. It builds hrefs from `fonts_url()` — absolute and fully-qualified — and
   `rel="preload" as="font"` is fetched in CORS mode. So a cloned site would get
   a correctly root-relative `fonts.css` and `<head>` preloads still pointing at
   the old origin, failing with the exact `blocked by CORS policy` +
   `ERR_FAILED 200 (OK)` signature of the original report, reintroduced through a
   path the fix does not touch. Must use `rendered_base()`.
2. **The migration's version gate is dead code.** The branch gates on
   `version_compare( $stored_ver, '1.13.0', '<' )`. Every install receiving this
   is already at 2.13.0, so ported verbatim the migration **never runs** and the
   "fixed on upgrade without a re-scan" property is silently lost — working in a
   fresh-install test and doing nothing in the field. Re-gate to 2.14.0.
3. **`register()` conflicts with the 1.15.0 fix.** The branch gates
   `serve_local_fonts` and `remove_google_resource_hints` on `! $is_scan`;
   `main` added a third hook to that same block. Put the preload inside the same
   guard so "during a scan this module does nothing to the page" stays checkable
   in one place.
4. **`App.jsx` uses `mergeServerSettings`, not `setSettings`.** The branch's
   failure-path refetch calls `setSettings()` with a raw server payload — exactly
   the bug `src/lib/settings-merge.js` was added in 2.8.0 to prevent. It would
   discard unsaved admin edits on a failed scan.

A fifth, accepted knowingly: `last_scan_report` and `rendered_for` sit inside
`fonts`, which is in `PERSISTED_GROUPS`, so both ride every settings POST and
join the dirty fingerprint. Traced through, `pendingEdits()` compares per key and
both move server→client together, so nothing goes permanently dirty; the costs
are payload size and, at worst, one redundant `fonts.css` regeneration when a
stale `rendered_for` is POSTed back. Not worth a read-only exclusion mechanism.
The genuine gap there is sanitization — `last_scan_report` is stored as a raw
array whose contents partly derive from remote HTTP responses, so it needs a
`sanitize_scan_report()` walking known keys. phpcs runs in CI and will want it.

**Tests.** `main` has CI and a jest suite the branch never had; its verification
was ad-hoc harnesses run once and discarded. The plan converts them into
`tests/Fonts_Portability_Test.php` (tokenize/render round trip, idempotence,
cross-host fallback, hash stability across a domain move, the regex leaving
`local()`/`unicode-range` alone, self-heal with all four purge hooks and
`litespeed_purge_all` last, unwritable-uploads fallback) plus regression tests
for hazards 1-3, and extends `settings-merge.test.js` for the fifth.

**What shipped (2.14.0).** All four fixes, plus the four hazards handled:

- `class-spfw-module-fonts.php` taken wholesale from `d4b2b13`, with `main`'s
  `preload_local_fonts()` re-applied **building its href from
  `rendered_base()`** (H1) and moved inside the `! $is_scan` guard (H3).
- `class-spfw-settings.php`: `fonts.last_scan_report` + `fonts.rendered_for`
  defaults and sanitize; `run_font_portability_migration()` gated on
  **`< 2.14.0`** (H2), placed after the 2.11.0 block in the pre-cache section;
  a new `sanitize_scan_report()` walks the report's known keys (counts to
  `absint()`, URLs through `esc_url_raw()`, text through
  `sanitize_text_field()`, unknown keys dropped) since its content is partly
  derived from remote HTTP responses and re-enters on every Save.
- `class-spfw-rest-settings.php`: one line exposing `fonts_runtime`. The
  rationale lives in `runtime_info()`'s docblock rather than inline, because a
  comment mid-block splits phpcs's alignment group and added two warnings.
- `FontsSettings.jsx` wholesale; `App.jsx`'s failure-path refetch using
  **`mergeServerSettings`** (H4); the CSP card's CDN hint extended to CORS.

**Verified here (static only).** `php -l` clean across the tree; **161 PHPUnit
tests / 352 assertions** green (was 136/282 — a new `Fonts_Portability_Test.php`
adds 25); **42 Jest tests** green (was 36); `npm run build` and `lint:css`
clean. phpcs: 87 errors / 150 warnings versus `main`'s 88 / 149 — the fonts
module's one error became a warning (the purge loop's dynamic hook name) and
`class-spfw-settings.php` is unchanged at 24/66 despite ~140 new lines.

The H1 regression test was checked by reverting `preload_local_fonts()` to
`fonts_url()` and confirming it fails — a test that cannot fail proves nothing.

**One thing found while building, recorded under Decisions:**
`npm run lint:js` is already broken on `main` (265 prettier errors across seven
files this change does not touch; CI does not run it). A claim that CI's PHPUnit
job was broken too was **wrong and has been retracted** — see the correction in
the decisions log.

**Acceptance is NOT fully met.** The static suite is green, but the live QA in
`FONT_LOADER_MERGE_PLAN.md` §8.2 is untouched: no assertion here was made
against a running WordPress. Step 19 is marked ✅ for the code, and the field
checks are carried in Open questions as owed.

### Step 20 — WordPress 7.2 random-content redirects off by default ✅ (2.25.0)

WordPress 7.2 (released 2026-12-08) added a random-content feature. It is **not** a
REST API endpoint — see the dated decisions-log entry; `wp-includes/rest-api/` in 7.2
contains no occurrence of "random" at all. What it actually is:

- A public `random` query variable plus rewrite rules under a `random` base, so
  `/random/`, `/random/category/news/`, `/random/author/name/` and `?random` on the
  home page or any archive are random-content requests (`WP::handle_random()`,
  `class-wp-query.php::is_random`, `query.php` in 7.2).
- The main query selects a published, password-free post of a `randomable` post type
  (`post` is randomable, `page`/`attachment` are not), and `wp_random_content_redirect()`
  answers with `nocache_headers()`, `X-Robots-Tag: noindex, follow`, and a **302** to the
  permalink.
- Cost: core samples up to 50 IDs across the whole post-ID range (max ID cached 10 min)
  and runs the archive query those IDs came from, with a cached "pool" fallback. It
  excludes search for exactly this reason.

**Why this plugin owns it:** the response is uncacheable by construction, so every hit
on the target stack is a PHP + MySQL request the page cache must miss; and a redirect
that *did* get cached serves every visitor the same "random" post. Both halves are the
plugin's thesis.

- `core.disable_random_content`, **default true** — a site that never opens the settings
  screen is covered, and because `SPFW_Settings::get()` merges stored values over
  defaults, an install upgrading from 2.24.x is covered too without a migration.
- Mechanism is core's own filter, `wp_enable_random_content_redirect` → `__return_false`,
  checked by `WP::handle_random()` before it attaches any query filter **and** by
  `WP_Rewrite::random_rewrite_rules()`, so one filter covers redirect, selection query and
  rule generation. Deliberately no second filter on `random_rewrite_rules` (redundant,
  and a redundant filter reads as a required one later).
- No `flush_rewrite_rules()` on save. Rules generated before activation stay in the
  stored option until something else flushes it; with the gate off they resolve to
  `?random=1`, which skips selection and redirect and serves the archive the site already
  serves. Flushing would rewrite the root `.htaccess` — the write the file monitor
  watches, and the 2.17.0 resync loop is why this plugin does not reach for it. Same
  trade already recorded for `disable_wp_sitemaps`.
- UI on the **Core** tab, "Cron & Search" card, beside Disable site search (7.2 excludes
  search from random for the same DB cost, so they are siblings in fact as well as in
  placement). New `toggleRowDefaultOn()` helper in `CoreSettings.jsx`: `core[key] !== false`
  rather than `!!`, so a settings payload written by 2.24.x shows the switch **on** —
  the same "absent means the new default" rule PHP applies. A `!!` there would have
  shipped a UI that contradicted the server on every existing site.
- Hooks are unknown to ≤ 7.1, where the block is inert; no version check needed.
- Tests: `tests/Random_Content_Test.php` (6) — default true, an older payload inherits it
  while keeping its own unrelated choices, sanitize preserves an explicit opt-out,
  `register()` attaches exactly one filter and the recorded callback yields false when
  applied the way WordPress does, no `random_rewrite_rules` filter, nothing attached when
  opted out. Bootstrap gained a `__return_false()` stub so the recorded callback can
  actually be applied. Suite: 303 PHPUnit, 54 Jest, `npm run build` clean, phpcs at the
  HEAD baseline (24 errors / 103 warnings in `class-spfw-settings.php` before and after),
  .pot 639 → 641 entries and `msgfmt -c` clean.
- **Live QA: done on test.onedog.solutions, WordPress 7.2 / PHP 8.3.37 / LiteSpeed,
  2026-12-08.** The site was a real upgrade path — 2.24.0 running, `spfw_settings` stored
  with 37 core keys and no `disable_random_content`. Before: `/random/`, `/?random` and
  `/2026/?random` all 302'd to `…/hello-world/` with `x-redirect-by: WordPress`,
  `cache-control: no-cache, must-revalidate, max-age=0, no-store, private` and
  `x-robots-tag: noindex, follow` — core's redirect, confirmed from its own headers. After
  installing 2.25.0 with no settings write at all: the stored option still had no key,
  `SPFW_Settings::value()` returned **true**, `has_filter( 'wp_enable_random_content_redirect' )`
  was set and `wp_is_random_content_redirect_enabled()` returned **false**, and all three
  URLs returned 200. D1 — default-on reaching existing installs through the merge, with no
  migration — is therefore observed, not inferred.
- Opt-out verified the same way: one settings write setting the key false brought the 302
  and its `no-store` / `noindex` headers straight back, and the write left the site's other
  core choices (`disable_wp_sitemaps`, `disable_emojis`, 35 others) untouched. Restored to
  the pre-test shape afterwards (key absent again, option byte-compared).
- **The stale-rule claim in the code comment was wrong and is corrected.** `/random/`
  serves the front page with its canonical correctly pointing at `/` — but
  `/random/category/uncategorized/` served the archive with **the /random/ URL as its own
  canonical**, so every archive keeps a self-canonical duplicate of itself until the rules
  regenerate. Not harmless. `wp rewrite flush` took that site from 8 stored random rules
  (of 310 total) to 0 (266 total), `/random/` then 404'd, and the root `.htaccess` came
  back byte-identical (1929 bytes; WordPress, WPvivid and Simple Performance blocks all
  intact), so the refusal to flush from a settings save stands on the file-monitor cost,
  not on a claim that flushing is unsafe. User-facing copy and the changelog now tell
  people to re-save Settings → Permalinks.
- Regression checks on 7.2 with the toggle on: front page, a date archive, a single post
  and a category archive all 200; `?random` on the front page 200; `spfw/v1/settings`
  still 401 anonymously (route alive); `robots.txt` 200; `/wp-sitemap.xml` 301s to
  SEOPress' `/sitemaps.xml`, which is this site's own pre-existing choice, not this step.
- **Still unverified, honestly:** the LiteSpeed cache question. This site has no page-cache
  layer active (no `x-litespeed-cache` header, LiteSpeed Cache plugin not installed), so
  whether a cached copy of the 302 is ever served could not be observed. Core's
  `no-store, private` on the redirect is what a compliant cache must honor; the toggle
  makes the question moot on the sites this plugin targets.

## Open questions / blockers

- **Live QA owed for 2.26.0.** Static suites and packaging are green, but the new
  reverse-proxy toggle has not been exercised on a real Cloudflare/QUIC.cloud site, and
  the security fixes have not been re-run against a live WordPress install after this
  release. Check CSP report URLs, HSTS detection, font scanning, and an upgrade from
  2.25.0 before treating the release as field-proven.

- **SAPA `uploads/.htaccess` never inspected (2.19.0).** The fix assumes the
  common case — another tool's rules beside ours. If SAPA's file shows our
  block itself edited or the whole file replaced, the notice is correct and
  the writer needs identifying. The `novamira-staging-sananton` connection
  fails with `DEPTH_ZERO_SELF_SIGNED_CERT`; get the file (and mtime/owner) from
  production or fix the staging cert, then confirm the notice clears on 2.19.0.

- **Cross-site comparison through MainWP — child side shipped in 2.21.0;
  live QA done on test.onedog.solutions 2026-10-18 (one real child plus
  synthetic dashboard-side sites; see the dashboard extension's STATE.md
  Phase 9). Still owed with three real children:** Needs dashboard extension 1.6.0 and at least three child
  sites on 2.21.0: plant a one-line edit on one site's copy and confirm it is
  the outlier with exactly that file in the diff; SFTP-copy a premium plugin to
  three sites and confirm consensus verify clears all three with source
  `consensus`; edit one between Compare and Verify and confirm that site
  refuses.

- **Live QA owed for the 2.14.0 font loader (Step 19).** The code is on this
  branch and the static suite is green, but **no assertion in it was made
  against a running WordPress**, and the originating branch never completed its
  live QA either (its session could not reach the staging site). Six checks, in
  `FONT_LOADER_MERGE_PLAN.md` §8.2:
  (a) the plan's §5.2 steps 1-8, running the two baseline `curl` checks *before*
  installing so the fix is measured against a confirmed before-state;
  (b) the ordering hazard — a site set to purge all on plugin change can requeue
  UCSS generation *before* the first front-end request regenerates `fonts.css`,
  rebuilding the derived file from the old stylesheet. Regenerate first (load one
  front-end page), then purge;
  (c) **the `litespeed_purge_all_ucss` / `_ccss` / `_cssjs` hook names have never
  been confirmed against a live LSCache install.** They fire via `do_action`, so a
  wrong name is a silent no-op — which looks exactly like success. Confirm the
  UCSS file is actually rebuilt, not merely that no error appears;
  (d) `uploads/ods-fonts/.htaccess` has never run on a real OpenLiteSpeed vhost.
  The `<IfModule mod_headers.c>` guard is there so a server without `mod_headers`
  ignores it rather than 500s;
  (e) on a site whose uploads host differs from the site host, confirm the
  `<link rel="preload">` hrefs match the font URLs in `fonts.css`, with no
  duplicate fetches and no "preloaded but not used";
  (f) upgrade an install at 2.13.0 with localized fonts and confirm the stored CSS
  is tokenized and `fonts.css` regenerates on the next front-end request.

- **Still unread on a live site: `manual_declared` vs `manual`.** Both of the
  scans that produced the 1.15.0 finding reported `0 from manual declarations`
  while the UI textarea held `Roboto Condensed:400,700` and
  `Open Sans:400,600,700`. A reflection harness proved
  `manual_css_urls()` → `parse_font_faces()` handles those specs correctly
  (44 faces → 17 files), so the URL builder is not at fault. The scan report now
  records what is *stored* separately from what could be *built*, which decides
  between a persistence bug and a spec-parsing bug. That distinction has never
  been read on a real scan — it is the first thing to look at on the next one.

- **`npm run lint:js` has drifted on `main`.** Not caused by Step 19; recorded
  in the decisions log for 2026-09-14. 265 prettier errors across seven
  components Step 19 does not touch, unnoticed because CI does not run `lint:js`
  or `test:js`. Wants its own commit. (The companion claim that CI's PHPUnit job
  was broken was investigated and **retracted** — the lock is correct and
  `composer test` passes; see the same log entry.)

- **Superseded branch: `claude/cors-font-loader-errors-01cd2j` @ `d4b2b13`.** Its
  six commits were replayed onto `main` as 2.14.0 on 2026-09-14 (Step 19); the
  branch itself was never merged and carries nothing that is not now on `main`.
  It can be deleted once 2.14.0 is merged — which needs a repo admin, the same
  HTTP 403 on ref deletion that blocked the other cleanup below.

- **Step 18 nginx behavior is unconfirmed on real hardware (was open question
  (d), and is the only one still open).** Questions (a), (b) and (c) were
  resolved during implementation and are written up under Step 18; (d) cannot
  be resolved here, because no nginx host exists in this build environment. The
  `.user.ini` guard's own logic IS executed in CI — a subprocess runs it as
  `auto_prepend_file` — but never under a FastCGI SAPI behind nginx, which is
  where it is meant to live. Per the Step 14/15 pattern, treat every
  nginx-specific claim as unconfirmed until the seven-step live QA in **Next
  action** has been run. The two checks that matter most, because nothing in
  the test suite can stand in for them: that a freshly written `.user.ini`
  actually starts being applied after `user_ini.cache_ttl` (the claim the whole
  strategy rests on), and that the generated snippet's ordering warning is
  true — that the same rules pasted below the `location ~ \.php$` block really
  do nothing. An unverified claim inside generated configuration is worse than
  no claim at all.

- **One OpenLiteSpeed regression pass owed for 2.15.0.** The acceptance
  criterion is that OLS behaves exactly as it did at 2.14.0: `.htaccess` for all
  three targets, no `.user.ini`, no snippet. Unit tests pin the strategy
  selection, but OLS is the server with the field evidence and the check is
  cheap.

---

## Update protocol (every build session, read this)

When you finish a step (or stop partway), before ending your turn you MUST:

1. Flip that step's **Status** in the Progress table (🟡 while working, ✅ when its
   acceptance criteria pass) and fill in the short commit hash. Also mark the
   matching `### Step N` heading above with ✅ (or leave unmarked/🟡 if paused).
2. Update **Overall status**, **Last updated** (today's date), and **Next action**.
3. Append any surprises to **Decisions & deviations log** and any unresolved items to
   **Open questions / blockers**.
4. Commit STATE.md **in the same commit** as the step's code so state never drifts
   from the tree, then push.

Do not mark a step ✅ unless its acceptance criteria (in the step's spec file, or the
condensed instructions above) are actually met. If you stop mid-step, leave it 🟡
and note exactly where you paused under Decisions & deviations so the next session
can resume cleanly.
