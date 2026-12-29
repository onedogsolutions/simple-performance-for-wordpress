=== Simple Performance for WordPress ===
Contributors: One Dog Solutions
Tags: performance, security, rest-api, litespeed, fonts
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 2.26.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

An ultra-lightweight performance, REST API hardening, and self-hosted-fonts toolkit built for OpenLiteSpeed and LiteSpeed Cache.

== Description ==

Simple Performance for WordPress consolidates highest-value performance, REST API, and security hardening features into one focused plugin — with no overlapping bloat and no heavy database footprint. It's purpose-built for OpenLiteSpeed running LiteSpeed Cache, but every feature works on any host.

= Core Performance Toggles =
* Disable emojis, embeds, and Dashicons (for logged-out visitors)
* Disable XML-RPC, RSD, and Windows Live Writer manifest links
* Hide the WordPress version, remove the shortlink and REST API header links
* Disable RSS feeds (with optional homepage redirect) or just remove the feed links
* Disable self pingbacks
* Remove query strings (?ver=) from static assets
* Disable Google Maps embeds and the front-end password strength meter
* Disable comments site-wide and remove the comment author URL field
* Limit post revisions and set the autosave interval
* Control the WordPress Heartbeat API (disable, or allow only in the editor) and its frequency
* Add a blank favicon to stop /favicon.ico 404s
* Disable jQuery Migrate on the frontend
* Disable the WordPress core XML sitemap (wp-sitemap.xml)
* Remove the max-image-preview:large directive from the robots meta tag
* Disable block editor frontend CSS (wp-block-library, global-styles) with smart mode for mixed sites
* Streamline the dashboard by removing bloated widgets (eliminates the blocking outbound HTTP request to wordpress.org)
* Disable the admin Command Palette (Ctrl/Cmd+K) and its block-editor scripts on classic admin screens (WordPress 6.9+); the post and site editors keep it
* Preload localized font files for faster text rendering
* Disable WP-Cron (for sites with a real system cron) and tune the cron lock timeout
* Control the Speculative Loading API (prefetch/prerender) — disable or run in conservative mode
* Disable public site search (redirect to homepage or return 404)
* Disable the WordPress 7.2 random-content redirects (`/random/` → a random post). On by default: that redirect can never be cached and each hit costs a database query
* Disable scaled image generation and selectively skip intermediate image sizes

= WooCommerce Optimizations (shown when WooCommerce is active) =
* Disable AJAX cart fragments off the cart/checkout — the biggest single store speed win
* Load WooCommerce scripts and styles only on store pages
* Remove the Status dashboard widget, legacy widgets, and the Marketing hub
* Disable the WooCommerce password strength meter

= Advanced REST API Controls =
* Optionally require authentication for the entire REST API
* Fully unregister specific namespaces (e.g. /wp/v2/users, /wp/v2/themes) to stop user enumeration and automated scanning — matched routes return 404, not 403, so there's no signal the endpoint ever existed
* A whitelist keeps essential integrations (Contact Form 7, WooCommerce, etc.) working even with the above restrictions on
* The plugin's own settings API is always exempt automatically, so you can never lock yourself out of the settings screen

= Security Hardening =
* Drops a deny-PHP .htaccess into /wp-content/plugins/ and (optionally) /wp-content/uploads/ to block direct execution of PHP files (covers .php, .phtml, .php5, .php7, .phps, .phar, .inc) where none should run
* Verifies each file's integrity on every admin page load and flags it if it's missing or has been altered, with a one-click restore — and never overwrites or deletes a pre-existing, unrecognized .htaccess
* Root .htaccess rules: block direct access to sensitive files (readme.html, debug.log, .env, *.sql, *.bak) and deny xmlrpc.php at the server level — written via WordPress markers so permalink rules are preserved, with an automatic safety rollback if the rules cause a 500
* Disable the built-in theme/plugin file editor (DISALLOW_FILE_EDIT) so a compromised admin account can't edit PHP from the dashboard
* Block author enumeration — redirects anonymous ?author=N and /author/slug/ probes so usernames can't be harvested for brute-force attacks, and removes the users sitemap to close the same leak
* Disable Application Passwords (which bypass two-factor authentication)
* Generic login error messages (prevents username existence disclosure)
* Send conservative security response headers (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, COOP, CORP, X-Permitted-Cross-Domain-Policies, configurable Permissions-Policy); these work regardless of your web server's .htaccess handling
* Add a Content-Security-Policy header with a visual policy builder — toggle the allowed sources per directive (scripts, styles, images, fonts, …) and watch the policy string build itself, or switch to Advanced mode to edit the raw policy and add your own directives
* See exactly what a policy blocks: whenever CSP is active, blocked resources are collected and shown as warnings next to the directive that blocked them, with a one-click "Allow" to add the source — clear every violation in Report-Only before you enforce, and keep catching real breakage after. Can skip logged-in users so the block editor and admin bar keep working
* Add an HTTP Strict Transport Security (HSTS) header with a configurable max-age, includeSubDomains, and preload — only sent on HTTPS responses, including behind a reverse proxy that terminates TLS at the edge (e.g. QUIC.cloud)
* A dashboard toggle for sites behind Cloudflare, QUIC.cloud, or another reverse proxy to trust forwarded headers, with an optional list of alias hostnames, so CSP report URLs and HTTPS detection work without editing PHP code

= Google Fonts Localizer & Discovery =
* Scans a representative sample of your pages for Google Fonts references and downloads the .woff2 files to your own server
* Rewrites the page to serve fonts locally instead of from fonts.googleapis.com / fonts.gstatic.com
* Falls back gracefully to the original Google-hosted fonts if a local copy isn't available yet, so a scan issue never breaks font rendering

= Built for OpenLiteSpeed + LiteSpeed Cache =
* A single autoloaded settings option keeps the database footprint to one row
* Settings changes that affect the rendered page automatically trigger a LiteSpeed Cache purge
* Clear in-plugin guidance on OpenLiteSpeed's "Allow Override" requirement for .htaccess rules to take effect

= Modern Admin, No jQuery =
The settings screen is a small React application (built on WordPress's own bundled `@wordpress/element`, so no separate React dependency and no jQuery) served from a single REST endpoint.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/simple-performance-for-wordpress` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin.
3. Navigate to **Settings → Simple Performance** to configure Core, REST API, Hardening, Fonts, and (when WooCommerce is active) WooCommerce.

All hardening options are opt-in (off by default) — enable the ones that suit your site.

== Frequently Asked Questions ==

= Does this work on hosts other than OpenLiteSpeed? =
Yes. Every feature works on any WordPress host. The directory-hardening `.htaccess` rule and the LiteSpeed Cache purge integration are the only two features with OpenLiteSpeed/LiteSpeed-specific behavior, and both degrade gracefully elsewhere.

= I enabled the plugins-directory hardening but it doesn't seem to do anything =
On OpenLiteSpeed, `.htaccess` rules are only honored when "Allow Override" is enabled for your site in the LiteSpeed WebAdmin console (Rewrite → Auto Load from .htaccess). If it's off, the file is written but has no effect — it's fail-safe, never fail-open.

= I enabled directory hardening and now my site returns 500 errors =
On Apache (not OpenLiteSpeed), the `Require all denied` directive inside the `.htaccess` file requires `AllowOverride AuthConfig` (or `AllowOverride All`) in the virtual-host configuration. If your host has not granted that override, Apache refuses to parse the directive and returns a 500 for every request under the protected directory. Fix: ask your host to add `AllowOverride AuthConfig` (or `All`) to the `<Directory>` block for your site, or disable the hardening toggle via the database (`wp_options` → `spfw_settings` → set `plugins_htaccess` / `uploads_htaccess` to `false`). OpenLiteSpeed is unaffected — it uses its own override mechanism and does not enforce Apache's `AllowOverride` semantics.

= Will disabling REST API namespaces break other plugins? =
The whitelist is checked before any restriction, so add any route prefix your other plugins rely on (a few common ones, like WooCommerce and Contact Form 7, are pre-seeded). The plugin's own settings API is always exempt, so you can never lock yourself out of this settings screen.

= What happens if a font scan fails or finds nothing? =
Nothing changes. The "self-host Google Fonts" feature only takes effect once a scan successfully discovers and downloads at least one font; until then (or if a scan fails), your site keeps loading fonts exactly as it did before.

= Does this require Node.js or a build step to use? =
No — the compiled admin interface ships in the plugin ZIP. Node.js and npm are only needed if you're developing the plugin itself from source.

== Changelog ==

= 2.26.0 =
* Added: a "Trust reverse-proxy headers (Cloudflare / QUIC.cloud)" toggle under Hardening, with an optional alias-hostname list. Sites behind a CDN or reverse proxy can enable forwarded-header trust in the dashboard instead of adding PHP filters, keeping CSP violation report URLs and HTTPS/HSTS detection accurate. The setting is off by default.
* Security: Google Fonts scanning now validates Google Fonts and gstatic URLs by exact hostname and HTTPS scheme, uses safe remote requests without external redirects, and rejects downloaded files that are not valid WOFF2 fonts or exceed 5 MB, closing SSRF and arbitrary file write paths.
* Security: CSP origin handling ignores spoofed Host and X-Forwarded headers unless trusted-proxy headers are enabled, validates configured hosts, rejects unsafe characters in report URLs, and uses a fixed wildcard CORS header on the public CSP report endpoint.
* Security: MainWP settings actions now require the manage_options capability and strip site-specific hashes, probe caches, and scan payloads from incoming updates.
* Security: settings sanitization validates discovered font CSS and files plus cached .htaccess enforcement results; option and capability cleaners refuse short or protected prefixes and never strip core capabilities; OPTIMIZE TABLE only runs on validated WordPress-prefixed tables; root .htaccess rewrite rules work on subdirectory and own-directory installs; author-enumeration blocking also handles URL-encoded and array-shaped author parameters; script-hash scanning verifies TLS before falling back.

= 2.25.0 =
* Added: "Disable random content redirects" on the Core tab, **on by default**. WordPress 7.2 answers `/random/` — and `?random` on the home page or any archive — by running the main query and sending a 302 redirect to a randomly selected post. The response can never be cached, because core sends no-cache headers with the redirect, so on LiteSpeed every request is a full PHP and database round trip that the page cache is obliged to miss — and a redirect that did get cached would hand every visitor the same "random" post. Choosing the post is not free either: core samples up to 50 IDs across the whole post ID range and then runs the archive query those IDs came from, which is the same cost that makes it exclude search. The toggle uses WordPress' own `wp_enable_random_content_redirect` switch, so switching it off restores core's behavior exactly. No effect on WordPress 7.1 and older, which have no such feature. Switching it on stops the redirect immediately; on a site whose database already holds `/random/` rewrite rules, that address keeps showing the page it used to redirect from until permalinks are re-saved under Settings → Permalinks, after which it returns 404.
* Changed: because the toggle is on by default, updating to 2.25.0 closes `/random/` on existing sites as well as new ones. Nothing else about a site's behavior changes, and one click on the Core tab brings the feature back.

= 2.24.0 =
* Changed: the CSP policy builder's two all-in-one pre-fill buttons — "Pre-fill common third-party origins" and "Pre-fill payment provider origins" — are replaced by one provider picker. Google Analytics / Tag Manager, Google Maps, Microsoft Clarity, Meta Pixel, LinkedIn Insight, Pinterest, ad conversion tracking, Stripe, PayPal, reCAPTCHA and Google Fonts are each ticked individually, so a Stripe-only shop no longer receives PayPal's hosts, and a site with a pixel but no ad campaigns no longer receives DoubleClick and Google Ads hosts it never contacts. The panel reports how many origins the selection adds, and warns before you save when the selection would go past the per-directive source limit.
* Added: Pinterest Tag origins (`s.pinimg.com`, `ct.pinterest.com`) to the CSP pre-fill list.
* Added: the missing-origin gap check now covers analytics, ad conversion and font providers, not just payments and reCAPTCHA. Once a policy already allows one host belonging to a provider, the card names the other directives that provider needs — the gap that only shows up when a visitor reaches the step that requests it. Providers whose hosts are shared with another provider (Google Maps and reCAPTCHA both use `www.google.com`) are detected by their own distinctive hosts instead, so a map-only site is not told to finish setting up a captcha it does not run.
* Changed: Microsoft Clarity's six letter-prefixed telemetry hosts are consolidated into `https://*.clarity.ms`, which frees token headroom for the providers a site actually uses.
* Changed: reCAPTCHA is now selectable in the pre-fill panel. It was previously only reachable through the gap warning.
* Fixed: the violation log no longer re-lists hosts that the policy already allows through a wildcard with a scheme, such as `https://*.stripe.com` or `https://*.clarity.ms`. Those entries were reported as new and offered for allowing a second time, so a policy using a wildcard could never produce a clean log.

= 2.23.0 =
* Fixed: violation collection could not detect anything when the policy permitted a whole scheme. The recommended policy carries `https:` in script-src, connect-src, frame-src, img-src, style-src and font-src, which allows Stripe, analytics, font hosts and your own assets by construction — so no browser ever had a violation to report, and the log stayed empty however long the window ran. Collection windows now send a narrowed **discovery probe** in the report-only header instead: scheme sources, the bare `*` and the `unsafe-inline`/`unsafe-eval` keywords are stripped for the duration of the window, so every third-party request a page makes is reported. Your saved policy is never rewritten, and when CSP is enforcing the enforcing header is sent byte-for-byte unchanged with the probe riding alongside it as a second report-only header. Both headers are shown separately in the admin, labelled with which one the browser evaluates. Turn it off with the new "Discover what pages load" toggle.
* Fixed: reports that did arrive could be discarded. A bare `https:` scheme source was treated as covering every https origin, so any origin already permitted by a scheme token could never enter the log. Only a named host, a keyword, a wildcard or a `default-src` fallback counts as already allowed now — an origin the policy names is still not re-listed after you Allow it.
* Fixed: the collection window lapsed silently, and an empty violation log renders identically whether the policy is clean or nothing was ever collected. Switching CSP on in Report-Only mode now opens a 24-hour collection window automatically (an already-open window is left alone), and a warning notice appears whenever Report-Only is on and collection is off. The violations panel now says so directly instead of rendering nothing.
* Added: a "for 7 days" collection window option.

= 2.22.0 =
* Added: Disable Command Palette (admin) core toggle. Since WordPress 6.9 every admin screen loads the Ctrl/Cmd+K Command Palette and roughly 40 block-editor scripts whether or not the palette is ever opened. The toggle removes it from classic admin screens (Settings, Dashboard, list tables, and so on), speeding up every wp-admin page. The post editor and site editor keep the palette. Opt-in; enabled by the Aggressive and Locked Down presets.

= 2.21.1 =
* Added: when the site syncs with a MainWP Dashboard running the companion extension (1.6.2 or later), the file integrity monitor runs its scan and sends the review state and one fingerprint per plugin with the sync, all from a single pass over the files. It is the same scan the twice-daily schedule runs, alerts included, and a scan stored in the last five minutes is reused instead of repeated (`spfw_mainwp_sync_scan_interval` filter). Nothing is scanned when the file monitor is off.
* Fixed: a Mark as verified that was refused because the files changed since the review no longer rewrites the stored scan. The files are still re-hashed before anything is accepted; the result is only stored once the check passes.

= 2.21.0 =
* Added: the MainWP bridge can now review the file integrity monitor from the companion dashboard extension: read what is waiting for review, run a scan, and Mark as verified (recorded as "from the MainWP dashboard").
* Added: cross-site comparison. The dashboard can fingerprint each plugin's files and compare the same version across every managed site, so the one site whose copy differs stands out. Only a fingerprint per plugin is sent; full file hashes are sent only for a plugin the dashboard is drilling into.
* Added: consensus verification. When at least two other managed sites run byte-identical copies of a plugin version, an administrator on the dashboard can verify a site's pending copy against them (recorded as "matched the same version on other managed sites"). Each site recomputes its own fingerprint and refuses if its files no longer match. File-monitor bridge actions require an administrator connection.
* Changed: the bridge's settings read now includes the root .htaccess status and the file monitor's review state.

= 2.20.1 =
* Changed: the minimum supported PHP version is now 8.1, up from 8.0. No functional change from 2.20.0 — the plugin's committed dependency lock has required 8.1 since PHPUnit 10 landed, so "Requires PHP: 8.0" was a claim nothing verified. WordPress will not offer this update to a site still on PHP 8.0; such a site keeps 2.20.0. PHP 8.0 reached end of security support in November 2023.

= 2.20.0 =
* Changed: the file integrity monitor now keeps a verified baseline. It only moves when something actually verifies the files: the update package WordPress downloaded, wordpress.org's published checksums, or an administrator clicking Mark as verified (which records who and when). Changes nothing has verified stay listed on the Hardening tab until someone reviews them.
* Added: every plugin update installed through WordPress' updater — including premium plugins, auto-updates, MainWP and WP-CLI — is checked against the package that was downloaded. Matching files are accepted silently; files that differ from the package trigger an immediate alert.
* Added: updates copied in outside the updater are checked against wordpress.org's published checksums for free plugins. The request names only the plugin and version, like WordPress' own update checks, and can be turned off with the `spfw_file_monitor_wporg_checksums` filter.
* Changed: a plugin whose version changed but whose files nothing could verify (for example a premium plugin uploaded by SFTP) is no longer silent. It sends one short "update could not be verified" email per version, separate from integrity alerts, and waits on the Hardening tab. Editing a plugin's files and changing its version number no longer hides the change.
* Added: Mark as verified on the Hardening tab, for everything listed at once or one plugin at a time. It only accepts exactly what the review showed; if the files changed since, it asks you to scan again.
* Fixed: Scan now no longer accepts what it finds as the new baseline, so clicking it can no longer make a tampered file look known-good.
* Changed: each change is emailed once instead of on every twice-daily scan while it waits for review.

= 2.19.0 =
* Fixed: WordPress auto-updates (and any other single-plugin update) no longer trigger a file integrity alert hours later. A single update reports the plugin under a different key than a bulk update, which the monitor did not read, so the file baseline was never rebuilt and the next twice-daily scan emailed the update as an unexplained change.
* Added: the monitor now records each plugin's version with its file baseline and recognizes an update by the version change, however it was applied — auto-update, MainWP, WP-CLI, SFTP, or a git deploy. Files that change in a plugin whose version did not move are still reported; that is the tamper signal.
* Added: plugin installs (including "replace with uploaded") and deletions update the baseline immediately, so they no longer show up as new or removed files at the next scan.
* Fixed: the first scan after enabling the monitor only records a baseline instead of reporting every file on the site as new.
* Changed: inert "Silence is golden" `index.php` stubs that plugins drop into uploads folders no longer trigger the immediate uploads alert.
* Changed: alert emails no longer label every file "[NOT ON WHITELIST]". The PHP whitelist controls which files may be requested over HTTP; it never had anything to do with whether a file changed.
* Fixed: the "a directory hardening file has been modified" notice no longer fires when another plugin or your host adds its own rules to `wp-content/uploads/.htaccess` or `wp-content/plugins/.htaccess`. Integrity is now checked on this plugin's own marked block; an edit inside that block is still reported. Restore and settings changes now replace only that block and keep the other tool's rules, instead of overwriting the whole file.

= 2.18.0 =
* Fixed: the "a directory hardening file is missing or has been modified" admin notice (and the uploads PHP-guard revert notice) now shows to Administrator accounts only. It renders on every admin screen and names absolute server paths, but nothing in it is actionable for anyone without the `manage_options` capability the linked Restore action requires — editors, shop managers, and other dashboard users no longer see it.
* Added: that notice can now be dismissed. When another security plugin or your host keeps its own rules in one of these files, the report is accurate — the file genuinely differs from ours — so instead of re-appearing on every admin page load, it now stays dismissed for the same set of affected files until the set changes or a few days pass, and the notice says another tool may legitimately manage the file. The default snooze window (three days) is filterable via `spfw_hardening_notice_snooze`.

= 2.17.0 =
* Fixed: the file integrity monitor no longer sends repeated alerts about files that never actually changed on the server. The scan baseline (a sha256 map of every monitored PHP file) lived inside the plugin's single shared settings option, so every settings write from any feature was a whole-option read-modify-write; two overlapping requests could resurrect a stale baseline, and the next scan re-reported the same diff — including transient mid-deploy files that no longer existed. The baseline now lives in its own dedicated option, out of that race entirely, and the shared option drops from megabytes back to a few kilobytes.
* Fixed: the root `.htaccess` no longer gets rewritten on every admin request. Since WordPress 5.3, `insert_with_markers()` injects instruction comment lines inside the marker block that the plugin's own payload generator never emits, so the integrity check saw a permanent mismatch and re-synced the file on each page load (a green "re-synced" notice every time, plus a self-check loopback and enforcement probe storm). The extractor now strips those injected comments, and a stale stored hash whose file still matches the current payload self-heals silently instead of reporting a false "modified".
* Changed: the "a directory hardening file is missing or has been modified" admin notice now names every affected file and its state (missing or modified), so you can verify the report on the server instead of taking it on faith. The link to the Hardening tab is unchanged.

= 2.16.0 =
* Changed: the file integrity monitor is now directory-aware, cutting false-positive email alerts during legitimate bulk and background plugin updates without loosening security monitoring.
* Added: `wp-content/uploads` is treated as Strict Mode. Legitimate plugins and themes rarely place executable PHP there, so any new, modified, or removed PHP file is emailed immediately, with no delay.
* Changed: `wp-content/plugins` is treated as Smart Mode. It is expected to churn during updates, so changes there are queued for a 15-minute debounce window instead of being emailed on sight, and are only sent if nothing cleared them in the meantime.
* Added: the monitor now hooks `upgrader_process_complete`. When WordPress finishes a legitimate plugin update, the sha256 file baseline for that plugin's directory is rebuilt on the spot so the next scan sees no diff, and any queued alert for that plugin is discarded before it can be sent.
* Changed: queued (plugins) alerts use a separate one-per-hour rate limit from immediate (uploads) alerts, so an uploads alert firing first can no longer suppress a plugins alert coming out of the debounce window moments later.
* Fixed: disabling the file integrity monitor now also cancels any in-flight debounce, so a queued alert and its one-off dispatch event no longer outlive the toggle that armed them.

= 2.15.0 =
* Fixed: on nginx the plugin wrote `.htaccess` files nothing reads, behind a UI that said the directory was protected. nginx has no per-directory configuration file and never will — honoring one would cost a filesystem walk on every request — so the file was inert and the badge was a false claim. The plugin now detects the web server (Apache, LiteSpeed, OpenLiteSpeed, nginx, IIS) and writes only what that server actually honors.
* Added: a "Server & Enforcement Strategy" card on the Hardening tab, reporting what is in front of PHP, whether it reads `.htaccess`, whether it reads `.user.ini` (and under what filename and cache TTL, read from the live PHP configuration rather than assumed), and which mechanism is carrying each rule.
* Added: on nginx and IIS, a generated server-configuration snippet for the toggles you have enabled — including the note that nginx matches regex `location` blocks in source order, so a deny rule pasted after the PHP handler never runs. The same enforcement probe verifies the result, so the verdict means exactly what it means on every other server.
* Added: on any FastCGI stack without `.htaccess`, direct PHP execution in `wp-content/uploads` is blocked with a `.user.ini` and an `auto_prepend_file` guard. Unlike a rewrite rule, this needs no root and no server reload: it applies itself once PHP's per-directory cache expires. Scoped to uploads deliberately — that directory has no legitimate PHP entry point, so the mechanism cannot take the front end down with it.
* Added: the guard is verified rather than trusted. The generated code is parse-checked before it reaches disk, the `.user.ini` is only written once the guard exists and is readable, and a server error from the guarded directory — the signature of a prepend that cannot load — reverts the guard automatically instead of being filed away as inconclusive.
* Changed: "changed since last verified" is now split into two separate reports, because they have different remedies and different owners. *Config staleness* means the rules on disk are not yet the rules the server is running: immediate on Apache, a graceful restart on OpenLiteSpeed, a root-only reload on nginx, a self-expiring TTL for `.user.ini`. *Cache staleness* means already-rendered pages still carry the previous headers, which is a purge, and the card says so plainly when no purge handler is listening and the automatic purge reaches nothing.
* Added: "Delete instead of block" for `readme.html` and `license.txt`. A deny rule needs a server that honors one; deleting needs nothing and works identically everywhere. Confirm-and-verify like the toggles — the file is re-requested afterwards and the result reports the code it actually answers with. A WordPress core update restores both files, and the UI says so.
* Changed: an enabled rule on a server with no mechanism for it now reads "Not available on this server" or "Needs server config" instead of "File missing" with a Restore button for a file that was never going to exist.
* Fixed: uninstalling now removes the uploads `.user.ini` and its guard (hash-verified, as with every other file this plugin authors), so a deleted plugin can never leave PHP pointed at a guard that is no longer there.

= 2.14.0 =
* Fixed: font discovery was blind to any font it had already localized. While "Self-host Google Fonts" was on, the plugin dequeued the Google Fonts stylesheets during its own scan, so the scan could not see them — freezing the font set at whatever the first scan caught and leaving admins to toggle the feature off, purge, and rescan just to discover anything new. The scan's loopback request now leaves the original Google stylesheets in place, so rescanning works with self-hosting enabled and picks up families and weights added since the last scan.
* Fixed: localized Google Fonts were blocked by CORS after a site moved domain (for example a production site cloned to staging). Font URLs were frozen into the stored stylesheet at scan time, so the clone kept requesting fonts from the original host; browsers fetch CSS-referenced fonts in CORS mode and discard cross-origin responses that carry no `Access-Control-Allow-Origin` header, which shows in the console as "blocked by CORS policy" plus a misleading `ERR_FAILED 200 (OK)`.
* Changed: the generated stylesheet now uses root-relative font URLs when uploads are on the site's own host, so changing domain, switching to HTTPS, or adding/removing `www` can no longer strand the font URLs on the old origin. Font preload tags use the same base, so they cannot point somewhere the stylesheet does not.
* Added: `uploads/ods-fonts/.htaccess` sends `Access-Control-Allow-Origin` for font files, so setups that legitimately serve uploads cross-origin work too. Guarded by `<IfModule mod_headers.c>`.
* Added: `fonts.css` now regenerates by itself when the site's URL changes, instead of only when the file is missing.
* Fixed: regenerating the localized stylesheet now also purges LiteSpeed's generated CSS — QUIC.cloud Unique CSS and Critical CSS, and the combined CSS/JS cache — not just the page cache. Those are separate purge targets, and a Unique CSS file built from an older stylesheet would keep serving its font URLs to the browser no matter how many times the stylesheet itself was rebuilt.
* Added: "Scan details" on the Fonts tab reports what each stage of a font scan actually saw — which pages were fetched and how large they were, how many Google stylesheets came from the page render, the page HTML, linked stylesheets, inlined @font-face blocks and your manual declarations, how many faces each Google stylesheet yielded, and how many font files downloaded or failed. A scan that finds fewer fonts than expected now says where they were lost instead of only reporting the total.
* Changed: the scan outcome message carries the key counts inline, so a scan that finds nothing says why on its own line without expanding anything. The report is stored and shown after a page reload, and a scan that fails outright records its diagnostics too — previously that path returned a bare error and discarded every count that explained it.
* Added: the scan report distinguishes manual declarations that are *stored* from those actually *used*, and lists the stored ones — so "no manual fonts" no longer conflates a setting that never saved with a family name Google does not recognize.
* Added: the Fonts tab shows where fonts are being served from, and warns when that is a different host than the site.
* Fixed: an existing install is corrected on upgrade — no re-scan needed.

= 2.13.0 =
* Fixed: The default Content-Security-Policy blocked reCAPTCHA, and with it any password reset or checkout behind one. The default had no `frame-src` at all — so embedded content fell back to `default-src 'self'` and the captcha's iframe was refused — and `connect-src 'self'`, which refused the token call the widget makes. The visitor was told only that an anti-spam token was missing, with no way around it. The default now carries `frame-src 'self' https:` and `connect-src 'self' https:`, which still closes the holes the policy exists to close (`object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'self'`) while letting third-party HTTPS endpoints work. Existing policies are not rewritten: the builder now warns when yours has either hole and offers a one-click fix.
* Fixed: Report-Only mode collected almost nothing, so an empty violation log was routinely mistaken for a clean policy. Three separate reasons, all addressed. The policy was withheld from logged-in users, so the admin testing the site was the only visitor the test could not see; while a collection window is open, administrators are now sent the policy too. The reporting header is set by PHP, which never runs for a full-page cache hit, so a window only saw whatever the cache happened to regenerate; pages carrying a reporting policy are now kept out of the page cache for the length of the window. And a page that loads cleanly produces no report, so silence from a page nobody visited looked identical to silence from a page that passed; the card now tracks which page types a window actually reached.
* Fixed: Inline-script hashes could never match. The scanner hashed the script's text after trimming it, but a browser hashes the text exactly as it appears between the tags — so every hash was wrong, and turning on script-src tightening blocked every inline script on the site while the scan reported a healthy count. The scan also now covers the shop, cart, checkout, account and product templates rather than three pages, and skips JSON-LD and other non-executable script types (that check was silently dead).
* Changed: `'strict-dynamic'` is now its own opt-in rather than a rider on script-src tightening. Browsers that support it ignore `https:` and every host in `script-src`, so enabling hashing used to discard the allowlist you had just built from the violation log and refuse any `<script src>` written straight into your HTML. Hashing alone now leaves the allowlist alone.
* Added: Third-party origin checks that do not wait for a report. The builder knows the origins Stripe, PayPal and reCAPTCHA need across every directive — not just `connect-src` — and flags the ones your policy is missing, because nothing reports those until a visitor reaches the payment step or opens a captcha-protected form.
* Added: Leaving Report-Only now asks for confirmation, showing how many violations were recorded, how many page types the window covered, whether your own browsing was included, and which directives browsers ignore in Report-Only and are about to start applying. A short collection window opens automatically when you enforce, so a policy that does break something records what it broke instead of going silent at exactly the wrong moment.
* Added: Violation entries now show which page they were reported from.

= 2.12.3 =
* Fixed: "Disable embeds" deregistered the `wp-embed` script instead of dequeuing it, so any enqueued script declaring it as a dependency was silently dropped along with it. Same defect as the dashicons fix in 2.12.2, with a much smaller blast radius — few scripts depend on `wp-embed` and nothing was reported broken by it — but the script is now dequeued, which stops it being printed without taking anything else down.

= 2.12.2 =
* Fixed: Logged-out visitors lost any stylesheet that depends on dashicons. "Disable dashicons" deregistered the handle instead of dequeuing it, and WordPress silently skips every enqueued stylesheet whose dependency is missing — so the saving took unrelated CSS with it. Because the removal only applied to logged-out visitors, the site rendered correctly for the logged-in admin looking at it and broken for every customer. On a WooCommerce product page it stripped the add-on and variation-swatch CSS, leaving bare unstyled selects that could not be completed, so no order could be placed. The stylesheet is now dequeued: it is still not printed when nothing needs it, and it is printed when something enqueued genuinely depends on it.

= 2.12.1 =
* Fixed: The uploads directory reported "Present (enforcement unverified)" on most sites. The check only ran when `wp-content/uploads/index.php` happened to exist, and WordPress does not reliably create it — so the one directory where a malicious script is most likely to land was never actually verified. The check now requests a path that should not exist: a deny rule fires on the URL before any file-existence check, so 403 proves the rule is working and 404 proves it is not, with nothing needed on disk.

= 2.12.0 =
* Added: Auto-allow for known plugin endpoints. A PHP file that a well-known plugin serves directly over HTTP — currently LiteSpeed Cache's `guest.vary.php` — is now permitted by the very first .htaccess the plugin writes, when that file is actually installed. Previously you had to enable hardening, discover the resulting 403, and whitelist the file by hand. On OpenLiteSpeed that cost two server restarts with a broken front end in between, because OLS reads .htaccess rewrite rules once at startup and caches them until a graceful restart. A new "Auto-allow known plugin endpoints" toggle turns this off for a total deny, and the Hardening tab lists exactly which paths are being allowed automatically.
* Added: The Hardening tab now reports when the .htaccess files have changed since enforcement was last verified, so a cached "Enforced" badge can no longer describe rules that are no longer on disk. On OpenLiteSpeed the same notice names the graceful restart the change is waiting on, with the command.
* Changed: The "whitelisted but blocked" error now leads with the OpenLiteSpeed cached-rules explanation and the restart command, since that is the most common cause.
* Fixed: Writing an .htaccess whose content is already byte-for-byte correct no longer rewrites the file. Any rewrite desynchronizes a running OpenLiteSpeed from disk until the next graceful restart, and the whitelist-change check that triggered it was order-sensitive, so merely reordering the list caused one.
* Fixed: Two tests set a subdirectory-install home URL without restoring it, so every test defined after them silently ran against a /blog install.

= 2.11.0 =
* Fixed: LiteSpeed Cache Guest Mode returned 403 with directory hardening on. The PHP execution whitelist only exempted a file at the rewrite layer, and mod_rewrite runs before authorization — so on Apache and LiteSpeed Enterprise the `<FilesMatch>` deny still refused the file, and the whitelist worked only on OpenLiteSpeed, which ignores `<FilesMatch>`. Whitelisted files are now re-granted with a `<Files>` section emitted after the deny block, where it takes precedence. Existing installs are reconciled automatically on upgrade.
* Added: `plugins/litespeed-cache/guest.vary.php` to the whitelist pre-fill list, plus a warning on the Hardening tab when a plugin that serves PHP directly from wp-content is installed but not whitelisted, with a one-click add.
* Fixed: The default Content-Security-Policy blocked LiteSpeed Cache's "Load JS Delayed". That feature re-executes inline scripts through blob URLs, and `blob:` is a scheme `https:` does not cover, so every delayed script was refused — taking jQuery with it and breaking the front end. `script-src` now allows `blob:`, and installs already using the policy builder have it added on upgrade.
* Added: The .htaccess enforcement check now probes whitelisted files in the opposite direction and reports a distinct error when hardening is blocking a file you allowed. It previously only verified that deny rules deny, so a site 403-ing a whitelisted file reported as fully healthy.
* Changed: Whitelist paths are restricted to characters that cannot alter the generated .htaccess directives.

= 2.10.0 =
* Added: OpenLiteSpeed-compatible mod_rewrite fallbacks for directory hardening. The root .htaccess block now includes RewriteRule denials for sensitive files (readme.html, license.txt, debug.log, .env, *.sql, *.bak, etc.) and xmlrpc.php, and the plugins/uploads deny-PHP .htaccess files now block PHP-family extensions via RewriteRule. Existing Apache <FilesMatch>/<Files> directives are preserved so Apache and older LiteSpeed installations continue to work.
* Fixed: The PHP execution whitelist now uses an allow-then-deny RewriteRule chain that actually denies non-whitelisted files on OpenLiteSpeed; the previous chain relied on <FilesMatch> to do the denial, which was inert on OpenLiteSpeed.
* Added: Automatic one-time reconciliation on upgrade so existing installs receive the new .htaccess payloads without a manual Restore.

= 2.9.0 =
* Removed: Upgrade compatibility check and leftover cleanup. The probe and cleanup action have been removed from the Hardening tab, along with the `POST /spfw/v1/settings/upgrade-check` and `POST /spfw/v1/settings/upgrade-cleanup` endpoints.

= 2.8.1 =
* Maintenance release. No functional changes from 2.8.0 — the version is bumped so installs carrying a pre-release 2.8.0 package are offered the final build, which includes the Hardening tab render fix.

= 2.8.0 =
* Fixed: "Disable scripts & styles on non-store pages" broke Add to Cart on any page WooCommerce does not consider a store page. The toggle dequeued `wc-add-to-cart` along with its `jquery-blockui` and `js-cookie` dependencies, so a product grid rendered by a page builder, a `[products]` shortcode in a post, or a WooCommerce block on the front page lost its Add to Cart handler and the button silently did nothing. The Add to Cart handler chain is now never dequeued; the toggle still drops the WooCommerce stylesheets, `woocommerce.min.js` and the cart-fragments request, which is where its savings actually come from.
* Fixed: The same toggle dequeued `wc-add-to-cart` while leaving `wc-add-to-cart-variation` enqueued, so variable products ran a script whose dependency and `wc_add_to_cart_params` data object had both been removed.
* Added: Store-content detection. A page embedding a WooCommerce block or one of WooCommerce's shortcodes now counts as a store page, so it keeps the store stylesheets instead of rendering its products unstyled. A new `spfw_is_woo_page` filter covers page-builder layouts that render products through their own shortcodes.
* Fixed: The Content-Security-Policy card's "Actual emitted header" panel showed a bare policy string with no header name, so there was no way to tell a report-only policy from an enforcing one. It now shows the real header name with a Report-only / Enforcing badge, notes when logged-in users are excluded from the header, and always renders.
* Fixed: `frame-ancestors` is no longer sent in report-only policies. Browsers ignore it there and log a console error on every page load, which reads like a broken policy. It is restored automatically when the policy enforces; `X-Frame-Options: SAMEORIGIN` from the security-headers toggle covers clickjacking in the meantime.
* Added: Unsaved-changes tracking on the settings screen. A banner marks unsaved edits and navigating away warns, so a toggled-but-unsaved switch can no longer disagree with what the site is actually sending.
* Changed: The descriptions for "Disable scripts & styles on non-store pages" and "Disable cart fragments" now state their real trade-offs instead of recommending the first for page-builder sites.
* Fixed: A cached page generated while logged in could carry no Content-Security-Policy and then be served to logged-out visitors for the rest of the cache TTL, silently switching the policy off for the people it protects. Front-end pages viewed while logged in are now marked uncacheable whenever "Do not apply to logged-in users" is on.
* Fixed: A violation-collection window that expired on its own left cached pages still advertising report-uri, so browsers kept POSTing to an endpoint that had closed and was answering 403. The deadline now schedules a real event that closes the window and purges the page cache.
* Fixed: Source lists longer than 15 entries were silently truncated when saved. An ordinary WooCommerce install running Analytics, Tag Manager and Clarity reaches 15 connect-src origins on its own, at which point every further origin — including the payment origins whose absence breaks checkout — was dropped without warning. The cap is now 30, and the builder warns when a directive reaches it instead of truncating silently.
* Added: connect-src gap check for payment providers. When a policy already allows Stripe or PayPal to load but is missing the connect-src origins their checkout scripts call, the CSP card says so before you enforce, with a one-click fix. Nothing reports that gap on its own until a customer reaches the payment step, so an empty violation list was not evidence that checkout would survive enforcing.
* Added: "Pre-fill payment provider origins" button, covering Stripe and PayPal across script-src, frame-src, connect-src and img-src.
* Fixed: Actions that run a scan or probe — Start collecting, Scan fonts, Scan files, Verify enforcement, and Restore hardening file — discarded any settings edits you had made but not yet saved, because each returns the full settings object and it was applied wholesale. Pending edits are now preserved across those actions.

= 2.7.0 =
* Added: Runtime .htaccess enforcement verification on the Directory Hardening tab. A loopback probe checks whether the server is actually applying the file-protection rules (plugins/index.php, readme.html/license.txt, xmlrpc.php, and uploads/index.php when present) and reports a per-target Enforced / Not enforced / Unverified verdict plus an overall "does this vhost honor .htaccess" headline. Exposed as POST /spfw/v1/settings/verify-htaccess, with a "Verify enforcement" button and results panel. Enforcement is cached, so it is read without probing on every page load; one automatic read rides the existing post-write root self-check.
* Added: Status badges now distinguish integrity from enforcement. An intact .htaccess that the server ignores reads "Present — not enforced by server" (amber, with the LiteSpeed "Auto Load from .htaccess" fix) instead of a misleading green "Active"; an unverified file reads "Present (enforcement unverified)". A card-level banner appears when the vhost is not honoring .htaccess at all.
* Added: Self-healing reconciliation of authored .htaccess drift. When a file or block SPFW wrote no longer matches what the current toggles require (for example a root block missing its xmlrpc section after an upgrade), it is silently re-synced — but only content SPFW authored is ever rewritten; foreign edits remain flagged as altered with a Restore button.
* Fixed: The root .htaccess card's Restore button rewrote the plugins file instead of the root block. Restore now targets the correct file and re-arms the root self-check.
* Fixed: Settings import now re-derives the root .htaccess block when a root toggle is enabled, matching the plugins/uploads behavior.
* Changed: The PHP XML-RPC disable now always runs when "Disable XML-RPC" is on. The server-level xmlrpc.php block layers on top as a performance optimization (denying the request before WordPress boots) rather than replacing the PHP protection, so XML-RPC is never left unprotected when .htaccess is inert.

= 2.6.0 =
* Added: Upgrade compatibility check on the Hardening tab. Replays the exact filesystem operations the WordPress upgrader performs — creating a scratch directory, moving it across parents into wp-content/upgrade-temp-backup, and listing the moved contents — against wp-content/upgrade, wp-content/upgrade-temp-backup and wp-content/plugins. Reports a per-directory Write/Move/Read verdict alongside the directory owner and the PHP user, so a failed plugin install or update can be attributed to a real cause instead of to the directory-hardening rules. Exposed as POST /spfw/v1/settings/upgrade-check. (Removed in 2.9.0.)
* Added: "Clear leftovers and re-check" action (POST /spfw/v1/settings/upgrade-cleanup). Removes orphaned entries stranded in wp-content/upgrade and wp-content/upgrade-temp-backup by an interrupted update run, then re-probes so the repaired state is visible in one round trip. Refuses to run while a .maintenance file is present. (Removed in 2.9.0.)
* Changed: The root .htaccess self-check no longer fires during plugin, theme or core update and upload requests. It previously issued a 10-second blocking loopback request on admin_init, competing for the PHP execution budget with long bulk-update runs. The pending flag is preserved rather than consumed, so the check still runs on the next ordinary admin request and the lockout safety net is unchanged.
* Changed: Directory Hardening copy now states that these rules govern HTTP requests only and never block plugin or theme installs and updates, which happen entirely in PHP.

= 2.5.0 =
* Changed: File integrity scan results are collapsed by default. The results panel now shows a change-count summary with a "Show file list" button to expand the full added/modified/removed list, since a first scan reports every tracked PHP file and the list could be very long. The list collapses again automatically when a new scan runs.

= 2.4.0 =
* Added: PHP execution whitelist for directory hardening. When the plugins/ or uploads/ .htaccess deny rules are active, specific wp-content-relative paths (e.g. plugins/shortpixel-ai/shortpixel-ai.php) can be allowed through via RewriteRule allow-then-deny directives. Chip-based add/remove UI with a "Pre-fill common plugin paths" convenience action, mirroring the CSP builder UX. Whitelist paths are sanitized against traversal, restricted to plugins/ and uploads/ prefixes, and capped at 50 entries (20 per .htaccess file).
* Added: File integrity monitor. Optional twice-daily WP-Cron scan of wp-content/plugins and wp-content/uploads for new, modified, or removed PHP files (sha256 snapshot comparison). Sends a consolidated email alert listing all changes, flagging entries not on the whitelist; rate-limited to one alert per hour. Alert recipient falls back to the site admin email.
* Added: "Scan now" on-demand file scan (POST /spfw/v1/settings/scan-files) with a results panel showing added/modified/removed files, highlighting non-whitelisted entries.
* Added: Hardening .htaccess files are automatically rewritten when the PHP whitelist changes while a directory-hardening toggle is enabled.
* Changed: Settings export/import now excludes file-monitor snapshot and last-scan timestamp (site-specific volatile data).
* Changed: "Locked Down" preset now enables the file integrity monitor.

= 2.3.0 =
* Fixed: CSP violation reports for legitimate third-party origins (Microsoft Clarity, Google Maps, Google Analytics, Facebook Pixel) were silently dropped because `origin_already_allowed()` used only exact-match. It now recognises scheme-sources (`https:`, `wss:`), normalises host tokens with and without a scheme, handles wildcard subdomain tokens (`*.example.com`), and falls back to `default-src` when the violated directive has no explicit tokens.
* Fixed: The `report-uri` CORS headers were missing, so browsers on CDN-rewritten origins could not POST reports. The endpoint now reflects the request `Origin` and responds to OPTIONS preflight requests.
* Fixed: `ensure_connect_src_allows()` now also injects the report endpoint into `connect-src` when the endpoint uses a non-default port, preventing the report request itself from being blocked.
* Added: Admin diagnostics panel in the Violation Reports section — shows the configured `report-uri`, last-report age, sampling percentage, and a "Test endpoint" button that POSTs a synthetic report and reports success or failure.
* Added: "Actual emitted header" display that shows the real server-sent policy (including `report-uri`) when it differs from the builder preview.
* Added: Configurable `Max new violations per minute` selector (5–60) so tracker-heavy sites do not lose legitimate reports to the rate limiter.
* Added: Dropped-report count warning — displayed when the rate limiter discarded reports during the current window.
* Added: "Not collecting" dismissible notice when CSP is enabled but no collection window is open.
* Added: "Allow all reported origins" bulk action with confirmation modal.
* Added: "Pre-fill common third-party origins" button that appends known-safe Google Maps, Analytics, Tag Manager, Clarity, and Facebook Pixel origins across `connect-src`, `script-src`, `img-src`, `frame-src`, and `font-src`.
* Added: Per-feature allowlist builder for Permissions-Policy. Each checked feature now shows an "Add allowlist" link that expands a text field for space-separated allowed origins, and a "Allow embedded maps" preset for `geolocation` that sets `geolocation=('self' https://www.google.com)` so Google Maps embeds can request the visitor's location.
* Added: Explanatory note for the `geolocation` feature clarifying this is a Permissions-Policy restriction (not a CSP error) and why Google Maps embeds need it allowed.
* Changed: `CSP_REPORTS_MAX` raised from 50 to 100.
* Changed: Default new-violations rate limit raised from 5 to 10 per minute.
* Added: PHPUnit tests for `origin_already_allowed()` — scheme-source coverage, host-token normalisation, wildcard subdomains, and `default-src` fallback.

= 2.2.0 =
* Added: Database cleanup and optimization tool. Scan and clean post revisions, auto-drafts, trashed posts, spam comments, trashed comments, expired transients, all transients, and fragmented tables. Optional WP-Cron scheduling (daily, weekly, or monthly). All cleanup targets are individually toggleable, with a scan-before-clean workflow and per-target deletion counts.

= 2.1.0 =
* Changed: CSP violation collection now runs in a time-boxed window instead of permanently. Previously `report-uri` was attached to every front-end response for as long as CSP was enabled, so every visitor's browser POSTed a violation report on every page view — an uncacheable full WordPress page load each time. On a busy site that made the report endpoint the single most-requested URL on the site. Open a window from the Hardening tab when you want to collect, work through the list, and it closes itself.
* Added: sample rate for violation collection (100% / 25% / 10% / 1% of page views), so a high-traffic site can find the same broken resources at a fraction of the requests.
* Added: the violation report endpoint is now fully closed (403, no work done) unless a collection window is open, and repeat sightings of a violation already in the log coalesce instead of writing to the database on every request.
* Fixed: concurrent violation reports no longer lose counts. The log was read-modify-written with no locking, so under real traffic most increments were discarded — a 150-request burst recorded 70.
* Security: the violation log can no longer be flooded out by anonymous requests. New origins are rate-limited, and eviction now drops the least-reported entry rather than the least recently seen, so a burst of invented origins cannot push out the real violations you need to act on.
* Security: "Allow" now asks for confirmation and shows the exact policy token it will add. Violation reports arrive unauthenticated from visitors' browsers, so the origins listed are not trusted input — only allow origins you recognise.
* Fixed: clicking "Allow" removes the violation from the outstanding list instead of leaving it there, and once the policy is saved, stale reports for an already-allowed origin no longer re-add it.
* Fixed: the report endpoint's body limit was raised from 8 KB to 32 KB — batched Reporting API payloads above the old limit were being discarded whole.

= 2.0.3 =
* Fixed: generic login error messages no longer return a plain string from the `wp_login_errors` filter, which could cause a fatal error on customized login pages such as Divi + LoginPress.

= 2.0.2 =
* Changed: XML-RPC disable moved to the Hardening tab. The default behavior uses PHP filters (`xmlrpc_enabled`, pingback methods, and `X-Pingback` header); an optional "Block xmlrpc.php at server level" toggle switches the block to the root `.htaccess` instead.
* Fixed: Permissions-Policy features no longer revert after saving when unchecked.

= 2.0.1 =
* Fixed: infinite recursion (stack exhaustion / 500) on any site upgrading from a pre-1.14.0 version. The 1.14.0 payload migration called SPFW_Settings::group() before the static cache was populated, re-entering get() in an unbounded loop. The cache is now seeded before the migration fires.
* Added: PHPUnit regression test covering the migration recursion path (runs in CI on PHP 7.4, 8.2, 8.3).
* Note: the deny-PHP and root .htaccess payloads emit `Require all denied`, which requires `AllowOverride AuthConfig` (or `All`) in the Apache vhost. On hosts where that is not granted, Apache returns 500 for requests under the protected directory. OpenLiteSpeed is unaffected (honors .htaccess via its own override mechanism). See the FAQ for details.

= 2.0.0 =
* Added: CSP script-src tightening via hash sources — scan your site's inline scripts and replace 'unsafe-inline' with sha256 hashes plus 'strict-dynamic'. This provides real XSS protection while remaining compatible with full-page caching (hashes are stable across cache hits, unlike nonces).
* Added: script hash scanner — crawls your homepage, most recent post, and most recent page to collect sha256 digests of all inline scripts. Re-scan after any plugin or theme change.
* Important: 'strict-dynamic' changes how browsers interpret script-src — https: and host allowlists are ignored once it's present. Trust propagates from hashed scripts only. Any inline script that varies per request (timestamps, personalization blobs) will always violate and cannot be hashed.
* Recommendation: keep CSP in Report-Only mode until the violation log is clean, then switch to enforcing. This is an advanced feature with a standing re-scan obligation after every plugin/theme update.

= 1.16.0 =
* Added: CI pipeline — GitHub Actions workflow running PHP lint (7.4–8.3), PHPCS with WordPress Coding Standards, and the admin UI build on every push/PR.
* Added: composer.json with PHPCS, WPCS, and PHPCompatibility dev dependencies; phpcs.xml.dist configured for the plugin's text domain and prefix.
* Added: settings export/import — download a portable JSON profile (volatile keys like integrity hashes and font scan cache are stripped) and import it on another site. Import re-derives .htaccess hashes locally so a foreign export never corrupts status detection.
* Added: configuration presets — three one-click starting points (Balanced, Aggressive, Locked Down) with a confirmation step showing what will change. Applying a preset runs through the normal settings path so all sanitization, LSCache purging, and .htaccess sync fire unchanged.

= 1.15.0 =
* Added: additional security headers — Cross-Origin-Opener-Policy: same-origin, Cross-Origin-Resource-Policy: same-origin, and X-Permitted-Cross-Domain-Policies: none are now sent alongside the existing headers when "Send security headers" is enabled.
* Added: configurable Permissions-Policy — the feature allowlist (geolocation, microphone, camera, payment, usb, interest-cohort) is now editable in the UI; blocked features are sent with an empty allowlist.
* Added: security headers in wp-admin — nosniff and Referrer-Policy are now sent on admin pages too (never CSP or HSTS from this path).
* Added: WP-Cron control — disable the virtual cron spawner (DISABLE_WP_CRON) for sites with a real system cron, and tune WP_CRON_LOCK_TIMEOUT to prevent overlapping cron runs.
* Added: Speculation Rules control — disable WordPress's speculative loading (prefetch/prerender) entirely or run in conservative mode (prefetch only, moderate eagerness, no prerender).
* Added: disable site search — blocks public ?s= queries on the frontend (redirect to homepage or return 404). Useful for sites where search is unused and the query is an abuse vector.
* Added: image size generation control — disable the -scaled copy of large images (big_image_size_threshold) and selectively skip intermediate sizes (1536×1536, 2048×2048, medium_large) to save disk space and upload time.

= 1.14.0 =
* Changed: the deny-PHP .htaccess payload now uses FilesMatch with a PCRE pattern covering .php, .php5, .php7, .phtml, .phps, .phar, and .inc — the extensions a dropper uses once .php is blocked. Existing installs are silently migrated (legacy hash detection) with no false "file modified" alarm.
* Added: root .htaccess rules — protect sensitive files (readme.html, license.txt, debug.log, .env, *.sql, *.bak, *.old) and block xmlrpc.php at the server level. Written via WordPress markers (insert_with_markers) so permalink rules are never disturbed. Includes an automatic safety rollback: if the rules cause a 500, they are removed on the next admin page load.
* Changed: SPFW_Htaccess refactored to a targets map with two ownership modes (own_file for plugins/uploads, marker_block for the site root). Integrity checks for the root target hash only the extracted marker block, so a permalink save never trips the altered notice.

= 1.13.0 =
* Added: Disable block editor frontend CSS (wp-block-library, global-styles, classic-theme-styles) — removes ~30–60 KB of render-blocking CSS on classic/page-builder themes. Includes a smart mode (on by default) that skips removal on pages using blocks.
* Added: Streamline dashboard — removes the Events & News, Quick Draft, Activity, Site Health, and At a Glance widgets, eliminating the blocking outbound HTTP request to wordpress.org on every dashboard load.
* Added: Disable Application Passwords — removes the authentication method that bypasses two-factor plugins. MainWP is unaffected (uses its own signed channel).
* Added: Generic login error messages — replaces login/password-reset errors with a single generic string so attackers cannot determine whether a username exists.
* Fixed: author enumeration via sitemaps — when block_author_enum is on, the users sitemap provider (wp-sitemap-users-1.xml) is now removed so it no longer re-leaks author nicenames.
* Added: font preloading — localized .woff2 files now emit <link rel="preload"> tags (up to 4, weight 400 first) so the browser discovers them without first parsing fonts.css.

= 1.12.0 =
* Added: MainWP child-side bridge (`SPFW_MainWP_Child`) so the companion "MainWP for Simple Performance for WordPress" dashboard extension can read and update plugin settings over MainWP's signed channel.

= 1.11.2 =
* Fixed: textarea fields (Manual font weights, Extra pages to scan, Whitelist routes) no longer allow only one line of input. Newlines are now preserved while typing; the list is parsed and saved on blur.

= 1.11.1 =
* Fixed: plugin ZIP now packages files inside a `simple-performance-for-wordpress/` root directory so WordPress correctly detects the existing installation and offers to overwrite on upload.

= 1.11.0 =
* Fixed: CSP violation reports (blocked script discovery) never arriving when the site is behind a QUIC.cloud or Cloudflare CDN. The report-uri now rewrites its scheme and host from the CDN's forwarded headers (X-Forwarded-Proto, X-Forwarded-Host), so it always matches the origin the browser sees — previously it used the origin server's URL, which the browser silently dropped as mixed-content or unreachable.
* Fixed: the report endpoint now sends explicit no-store cache headers, preventing CDNs and page-cache plugins from caching the 204/403 response and silently swallowing subsequent violation reports.
* Added: when a CDN rewrites the report endpoint to a different origin, that origin is automatically injected into the policy's connect-src directive so the browser doesn't block the report POST itself.
* Added: a CDN diagnostic hint in the CSP card when no violations have been collected in enforce mode, explaining common CDN pitfalls (missing forwarded headers, cached REST endpoint) and clarifying that ERR_BLOCKED_BY_ORB errors are not CSP violations.

= 1.10.0 =
* Removed: Beaver Builder settings-based font discovery (was causing fewer fonts to be discovered).

= 1.9.0 =
* Added: a "Workers (Web / Service / Shared Workers)" row to the CSP policy builder (`worker-src`), so scripts that spin up a worker from a `blob:` URL — a common pattern in map, chart, PDF, and analytics libraries — can be allowed like any other directive instead of only being fixable via the raw-policy editor. The recommended default policy now includes `worker-src 'self' blob:`.
* Added: `blob:` as a preset chip on the Scripts and Styles rows.
* Fixed: violations reported against the granular `script-src-elem` / `script-src-attr` / `style-src-elem` / `style-src-attr` effective directives were shown under "Other violations (directives not in the builder)" with no way to resolve them, even though allowing the source on the parent `script-src` / `style-src` directive is exactly what the browser's fallback behavior requires. These now group under, and can be Allowed from, their parent directive's row.

= 1.8.0 =
* New: Disable WordPress core XML sitemaps (absorbs the "Disable WP Sitemaps" plugin).
* New: Remove the robots max-image-preview:large directive (absorbs the "Disable WP Robots" plugin).

= 1.7.1 =
* Fixed: localized Google Fonts could render bolder than specified — e.g. body copy or footer links coming out at weight 700 when 400 was set, with computed styles still showing 400. Root cause: Google serves many families (including Roboto Condensed) as variable fonts, where every requested weight shares one .woff2 file; the localizer deduplicated discovered @font-face blocks by that shared file URL, so only the heaviest weight's block survived into the generated stylesheet. Blocks are now deduplicated by their full content instead, so every discovered weight and style is kept.
* If you previously ran a font scan, a notice will prompt you to re-scan after updating — this regenerates the local stylesheet with the fix applied. Existing localized fonts keep working in the meantime; nothing is removed automatically.

= 1.7.0 =
* Fixed: font discovery missed weights that a CDN/optimizer hid from the page. On OpenLiteSpeed + QUIC.cloud the scan could see only some weights (e.g. Roboto Condensed 700) while the site actually rendered another (400), so the missing weight fell back to a system font. The loopback scan now sends no-cache headers alongside the existing cache-buster so it gets a fresh, un-optimized render.
* Added: multi-page discovery. The scan now covers your homepage plus your most recent post and page — and any extra URLs you list — so a weight enqueued only on inner templates is discovered too.
* Added: manual font-weight declarations. When a proxy blinds automatic discovery, declare families and weights (e.g. "Roboto Condensed:400,700") and the exact weights are downloaded straight from Google, regardless of what the front end exposes.
* Added: CDN-inlined @font-face blocks pointing at fonts.gstatic.com are now localized directly, even when the original Google stylesheet <link> has been stripped from the page.

= 1.6.1 =
* Fixed: CSP violation reports could fail to appear during testing. The policy emitted both report-uri and the newer report-to; when both are present Chrome ignores report-uri and uses the Reporting API, which batches reports and delays them by up to a minute. Now emits report-uri only, so violations are reported immediately.
* Changed: CSP violations are now collected whenever the policy is active, in enforce mode too (not only Report-Only) — so a resource blocked on your live site still shows up as a warning. The report endpoint is still fully closed whenever CSP is disabled.
* Fixed: the "Allow" button now inserts the correct token for scheme blocks — a blocked data: or blob: script (which browsers report as bare "data"/"blob") adds data:/blob: rather than an invalid bare word.
* Changed: data: added to the default script-src, since LiteSpeed/QUIC.cloud JS optimization commonly serves inline scripts as data: URIs — the recommended policy no longer blocks them out of the box.

= 1.6.0 =
* Added: a visual Content-Security-Policy builder. Instead of one raw text box, each directive (script-src, style-src, img-src, …) now has toggle chips for its common sources plus an "additional hosts" field, and the policy string builds itself live. An Advanced switch still exposes the raw editor for custom directives.
* Added: CSP violation reporting. While in Report-Only mode the policy carries a report endpoint, and blocked resources are collected and shown as amber warnings next to the exact directive that blocked them — each with a one-click "Allow" that adds the source. This closes the test-and-refine loop before you enforce.
* Violation collection is part of Report-Only mode: the public report endpoint accepts data only while Report-Only is on, and closes automatically the moment you switch to enforcing.
* Existing installs with a hand-edited CSP keep it untouched — they open in Advanced (raw) mode so nothing changes until you choose the builder.

= 1.5.0 =
* Added: HTTP Strict Transport Security (HSTS) header — the last of the standard security headers a scanner checks for. Configurable max-age (1 day to 2 years, defaulting to 1 year), plus optional includeSubDomains and preload toggles.
* HSTS is only ever sent on an HTTPS request. Detection works behind a reverse proxy that terminates TLS at the edge (checks X-Forwarded-Proto / X-Forwarded-SSL / X-Forwarded-Port in addition to is_ssl()), so the header is sent correctly whether or not the site sits behind QUIC.cloud or a similar proxy.
* Off by default, like every other hardening toggle — enabling it tells browsers to refuse plain HTTP for the configured duration, so confirm HTTPS works reliably first.

= 1.4.0 =
* Added: Content-Security-Policy header (the one remaining security header). Ships a recommended WordPress-friendly default policy that you can edit or replace entirely.
* Because CSP can break front-end rendering, it includes safety controls: a Report-Only mode (on by default) that logs violations in the browser console without blocking anything so you can test first, and an option (on by default) to skip the header for logged-in users so the block editor, customizer, and admin bar are never affected.

= 1.3.0 =
* Fixed the plugins-directory hardening toggle not taking effect: enabling it silently reverted and never wrote the .htaccess, caused by a settings-cache issue when the file-writing hook re-saved during the same request. The toggle now writes and removes the file reliably.
* The Hardening restore action now reports a real error when the server can't write the file (e.g. no direct filesystem access) instead of showing a false success.
* Added: block direct PHP execution in the uploads directory (a second, independent deny-PHP .htaccess with its own status/restore).
* Added: disable the theme/plugin file editor (DISALLOW_FILE_EDIT).
* Added: block author enumeration (anonymous ?author=N and /author/slug/ probes redirect to the home page).
* Added: send conservative security headers (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy). All new hardening options are opt-in.

= 1.2.1 =
* Fixed the self-hosted Google Fonts scan reliably finding no fonts. Discovery now captures the fonts your theme and plugins actually enqueue while your homepage renders, instead of only pattern-matching the page HTML, so it detects fonts loaded over any protocol, via either Google Fonts API version, or imported inside a stylesheet.
* Hardened the scan: it now retries loopback requests that fail TLS verification, follows same-origin stylesheets for imported fonts, and clearly distinguishes "could not load your homepage" from "no Google Fonts found" (the latter no longer discards a previous successful scan).
* The Fonts screen now shows a font/file count, a "no fonts detected" state, and the scan result message.

= 1.1.1 =
* Fixed textarea newline/onChange state handling and styled namespaces list using Toggle component.
* Bumped version to 1.1.1 to trigger automatic migration checks.

= 1.1.0 =
* Added performance quick toggles: hide WP version, remove shortlink and REST API header links, remove feed links, disable self pingbacks, disable Google Maps, disable the front-end password strength meter, disable comments, remove comment author URLs, add a blank favicon, limit post revisions, and set the autosave interval.
* Reworked the Heartbeat controls (disable everywhere / allow only in the editor, plus a separate frequency).
* Added a WooCommerce tab (shown only when WooCommerce is active): disable cart fragments, load scripts/styles only on store pages, disable the status widget, legacy widgets, Marketing hub, and password strength meter.
* Reorganized the admin screens into floating meta-box cards to match the companion Google Security plugin.

= 1.0.0 =
* Initial release: core performance toggles, REST API controls, directory-level security hardening, and a Google Fonts localizer, with a React-based settings screen backed by a single REST endpoint.
