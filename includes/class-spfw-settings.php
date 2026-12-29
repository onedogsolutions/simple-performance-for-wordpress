<?php
/**
 * Settings storage for Simple Performance for WordPress.
 *
 * @package Simple_Performance_For_WordPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns the single `spfw_settings` option.
 */
class SPFW_Settings {

	const OPTION_KEY = 'spfw_settings';

	/**
	 * Longest a CSP violation-collection window may stay open, in seconds.
	 *
	 * @var int
	 */
	const CSP_COLLECT_MAX = 604800; // 7 days.

	/**
	 * Statically cached, fully-merged settings array.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Canonical defaults / schema.
	 *
	 * @return array
	 */
	private static function defaults() {
		return array(
			'version'     => SPFW_VERSION,
			'core'        => array(
				'disable_emojis'         => true,
				'disable_embeds'         => true,
				'disable_dashicons'      => true,
				'remove_rsd'             => true,
				'remove_wlwmanifest'     => true,
				'hide_wp_version'        => true,
				'remove_shortlink'       => true,
				'remove_rest_api_links'  => false,
				'disable_feeds'          => false,
				'feed_redirect_home'     => true,
				'remove_feed_links'      => false,
				'disable_self_pingbacks' => true,
				'remove_query_strings'   => false,
				'disable_google_maps'    => false,
				'google_maps_exceptions' => array(),
				'disable_password_meter' => false,
				'disable_comments'       => false,
				'remove_comment_urls'    => false,
				'blank_favicon'          => false,
				'heartbeat_control'      => 'default',
				'heartbeat_frequency'    => 0,
				'post_revisions'         => 'default',
				'autosave_interval'      => 0,
				'disable_jquery_migrate' => true,
				'disable_wp_sitemaps'    => false,
				'remove_robots_max_image_preview' => false,
				// WordPress 7.2 routes /random/ (and ?random on any archive) to a
				// randomly chosen post. Uncacheable by design, so on by default
				// here: see the note in SPFW_Module_Core::register().
				'disable_random_content'          => true,
				'disable_block_css'      => false,
				'block_css_smart_mode'   => true,
				'streamline_dashboard'   => false,
				'disable_command_palette' => false,
				'disable_wp_cron'        => false,
				'cron_lock_timeout'      => 0,
				'speculation_rules'      => 'default',
				'disable_search'         => false,
				'search_redirect_home'   => true,
				'disable_scaled_images'  => false,
				'disabled_image_sizes'   => array(),
			),
			'restapi'     => array(
				'require_auth'        => false,
				'disabled_namespaces' => array( 'wp/v2/users', 'wp/v2/themes', 'wp/v2/comments', 'wp/v2/settings', 'wp/v2/taxonomies' ),
				'whitelist_routes'    => array( 'contact-form-7/v1', 'wc/v3', 'wc/store' ),
			),
			'hardening'   => array(
				'plugins_htaccess'      => false,
				'htaccess_hash'         => '',
				'uploads_htaccess'      => false,
				'uploads_htaccess_hash' => '',
				'disable_file_editing'  => false,
				'block_author_enum'     => false,
				'disable_app_passwords' => false,
				'generic_login_errors'  => false,
				'protect_sensitive_files' => false,
				'block_xmlrpc_file'     => false,
				'disable_xmlrpc'        => false,
				// Trust reverse-proxy headers (Cloudflare, QUIC.cloud, etc.) when
				// deciding the request's public origin for CSP report URLs and
				// HTTPS detection. Off by default because untrusted clients can
				// spoof X-Forwarded-* headers.
				'trust_forwarded_headers' => false,
				'trusted_proxy_hosts'     => array(),
				'root_htaccess_hash'    => '',
				// The `.user.ini` strategy's own integrity hashes: the ini that
				// names the guard, and the generated guard itself. Separate
				// from the .htaccess hashes above because a site can hold both
				// (one authored before a server migration, one after) and
				// turning the toggle off has to clean up whichever is there.
				'user_ini_hash'           => '',
				'user_ini_guard_hash'     => '',
				'user_ini_canary_hash'    => '',
				// When the `.user.ini` was last written. PHP caches the
				// per-directory ini scan for `user_ini.cache_ttl` seconds, so
				// this plus that TTL is when the rule starts being applied —
				// the config staleness clock for that strategy.
				'user_ini_written'        => 0,
				// The two staleness clocks, kept apart on purpose. `output_changed`
				// is when a setting that changes what a rendered page contains
				// last changed; `cache_purged` is when the page cache was last
				// cleared. Cache staleness is the gap between them, and it has a
				// different remedy and a different owner from config staleness
				// (rules on disk versus rules the server is running). Conflating
				// the two is what produced the Step 15 false lead.
				'output_changed'          => 0,
				'cache_purged'            => 0,
				// Runtime enforcement verification: the shaped probe result
				// (per-canary evidence rows + the server-wide htaccess_honored
				// verdict) cached here so get_settings() can report whether the
				// rules are actually applied by the web server without probing
				// on every load. Volatile / site-specific — stripped on export.
				'htaccess_enforcement'    => array(),
				'permissions_policy'    => array( 'geolocation' => array(), 'microphone' => array(), 'camera' => array(), 'payment' => array(), 'usb' => array(), 'interest-cohort' => array() ),
				'security_headers'      => false,
				'csp_enabled'             => false,
				'csp_report_only'         => true,
				'csp_exclude_logged_in'   => true,
				'csp_mode'                => 'builder',
				// Must stay identical to what SPFW_Module_Hardening::DEFAULT_CSP
				// parses to, including key order — Csp_Header_Emission_Test
				// asserts it. Two things both called "the default" that differ
				// is how `blob:` ended up in one and not the other.
				//
				// `frame-src` and `connect-src https:` are here because their
				// absence broke reCAPTCHA (and every other third-party iframe
				// or SDK) the moment an admin stopped report-only. See the
				// DEFAULT_CSP docblock.
				'csp_directives'          => array(
					'default-src'     => array( "'self'" ),
					'img-src'         => array( "'self'", 'data:', 'https:' ),
					'style-src'       => array( "'self'", "'unsafe-inline'", 'https:' ),
					'script-src'      => array( "'self'", "'unsafe-inline'", 'https:', 'data:', 'blob:' ),
					'font-src'        => array( "'self'", 'data:', 'https:' ),
					'connect-src'     => array( "'self'", 'https:' ),
					'media-src'       => array( "'self'" ),
					'worker-src'      => array( "'self'", 'blob:' ),
					'frame-src'       => array( "'self'", 'https:' ),
					'object-src'      => array( "'none'" ),
					'base-uri'        => array( "'self'" ),
					'frame-ancestors' => array( "'self'" ),
				),
				'csp_policy'              => '',
				'hsts_enabled'            => false,
				'hsts_max_age'            => 31536000,
				'hsts_include_subdomains' => false,
				'hsts_preload'            => false,
				'csp_script_hashes'       => array(),
				'csp_hash_last_scan'      => 0,
				'csp_tighten_script_src'  => false,
				// 'strict-dynamic' is a SEPARATE opt-in from hashing, because
				// it does something hashing does not: browsers that support it
				// ignore every host and scheme source in script-src. Bundling
				// the two meant that turning on "tighten script-src" silently
				// discarded the allowlist the admin had just spent the
				// violation log building, and blocked every <script src> in the
				// HTML that a hashed script had not itself loaded.
				'csp_strict_dynamic'      => false,
				// Violation collection is a time-boxed diagnostic window, not a
				// permanent behavior: `report-uri` is only emitted (and the
				// public report endpoint only open) while now < csp_collect_until.
				// 0 = closed. csp_collect_sample is the percentage of responses
				// that carry `report-uri` while the window is open, so a busy
				// site can collect a representative sample instead of one POST
				// per page view. csp_rate_limit caps new (directive, origin) pairs
				// per minute to prevent anonymous floods; range 5-60.
				'csp_collect_until'       => 0,
				'csp_collect_sample'      => 100,
				'csp_rate_limit'          => 10,
				// While a window is open, send the policy to logged-in
				// administrators too, overriding csp_exclude_logged_in for the
				// duration. Without this the admin testing report-only receives
				// no CSP header at all, so their own click-through of the login
				// modal and checkout — the only interaction-gated paths anyone
				// is going to exercise deliberately — reports nothing, and the
				// window closes on an empty log that reads as "clean".
				'csp_collect_admin'       => true,
				// While a window is open, mark responses that carry report-uri
				// uncacheable. The header is set from PHP on send_headers, which
				// does not run for a full-page cache hit, so without this the
				// reports a window collects are limited to whatever the cache
				// happened to regenerate — and the sampling coin-flip is stored
				// in the cache entry rather than evaluated per visitor.
				'csp_collect_nocache'     => true,
				// Discovery probe. A policy that permits a whole scheme (`https:`
				// in script-src, connect-src, frame-src) permits every third-party
				// origin by construction, so the browser has nothing to report and
				// the violation log stays empty however long the window runs —
				// which is indistinguishable from a clean policy. While a window
				// is open, the report-only header therefore carries a narrowed
				// probe (scheme sources and the unsafe keywords stripped, 'self'
				// kept) so every third-party request is reported and can be
				// allowed deliberately. It never rewrites the saved policy, and
				// under enforcement the real policy is sent unchanged alongside
				// it. See SPFW_Module_Hardening::discovery_policy().
				'csp_discovery_mode'      => true,
				// PHP execution whitelist: wp-content-relative paths that are
				// allowed to execute PHP even when directory hardening is on
				// (e.g. plugins/shortpixel-ai/shortpixel-ai.php). Used by the
				// .htaccess RewriteRule generator and the file monitor.
				'php_whitelist'           => array(),
				// Automatically allow the PHP files that well-known plugins
				// serve directly over HTTP (see
				// SPFW_Module_Hardening::KNOWN_DIRECT_ACCESS_PHP), when the
				// file is actually installed. On by default: without it,
				// enabling hardening on a LiteSpeed site breaks the front end
				// until the admin notices the 403 and whitelists the file by
				// hand — which on OpenLiteSpeed costs a second server restart.
				// Set false for a total deny that ignores the known list.
				'auto_allow_known_php'    => true,
				// File integrity monitor: periodic scan of wp-content for new,
				// modified, or removed PHP files. Sends a consolidated email
				// alert when changes are detected outside the whitelist. The
				// snapshot baseline and its scan timestamp live in their own
				// non-autoloaded option (see
				// SPFW_Module_Hardening::FILE_MONITOR_SNAPSHOT_OPTION), not in
				// this shared array: every writer of this option rewrites it
				// whole from a per-request cache, and overlapping requests used
				// to resurrect stale snapshots that the next scan re-reported as
				// phantom file changes.
				'file_monitor_enabled'    => false,
				'file_monitor_email'      => '',
			),
			'fonts'       => array(
				'localize_google'  => false,
				'discovered'       => array(),
				'last_scan'        => 0,
				'manual_families'  => array(),
				'extra_scan_urls'  => array(),
				'needs_rescan'     => false,
				// Outcome + per-stage counts of the most recent scan, kept so
				// the Fonts tab can show them after a page reload rather than
				// only in the scan's own response.
				'last_scan_report' => array(),
				// Base the on-disk fonts.css was last rendered against. A
				// mismatch against the current base means the site moved domain
				// and the file must be regenerated — see
				// SPFW_Module_Fonts::serve_local_fonts().
				'rendered_for'     => '',
			),
			'woocommerce' => array(
				'disable_cart_fragments' => false,
				'disable_scripts_styles' => false,
				'disable_status_widget'  => false,
				'disable_widgets'        => false,
				'disable_password_meter' => false,
				'disable_marketing_hub'  => false,
			),
			'database'    => array(
				'post_revisions'     => false,
				'post_auto_drafts'   => false,
				'trashed_posts'      => false,
				'spam_comments'      => false,
				'trashed_comments'   => false,
				'expired_transients' => false,
				'all_transients'     => false,
				'tables'             => false,
				'optimize_schedule'  => 'off',
			),
		);
	}

	/**
	 * Get the full, merged settings array. Issues at most one `get_option`
	 * call per request via a static cache.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();

		// Run migrations if upgrading from an older version (e.g. 1.0.0).
		// IMPORTANT: the 1.1.1, 1.6.0, and 1.7.1 migrations below call
		// update_option() directly and do NOT re-enter get(). If a future
		// migration needs to read settings, it must use the same
		// cache-before-migration ordering as the 1.14.0 block further down,
		// or the nested get() will recurse infinitely.
		$stored_ver = isset( $stored['version'] ) ? $stored['version'] : '1.0.0';
		if ( version_compare( $stored_ver, '1.1.1', '<' ) ) {
			self::run_migrations( $stored );
			// Re-fetch stored options after migration.
			$stored = get_option( self::OPTION_KEY, array() );
			$stored = is_array( $stored ) ? $stored : array();
		}

		// Migration to 1.6.0: the CSP builder replaced the single raw policy.
		// An install that already stored a custom policy should keep using it,
		// so pin csp_mode to 'custom' rather than silently switching them to the
		// (possibly different) structured default. Only runs when csp_mode is
		// still absent, so it never overrides a deliberate later choice.
		if ( version_compare( $stored_ver, '1.6.0', '<' )
			&& ! isset( $stored['hardening']['csp_mode'] )
			&& ! empty( $stored['hardening']['csp_policy'] ) ) {
			self::run_csp_mode_migration( $stored );
			$stored = get_option( self::OPTION_KEY, array() );
			$stored = is_array( $stored ) ? $stored : array();
		}

		// Migration to 1.7.1: prior versions deduped discovered @font-face
		// blocks by .woff2 URL, which collapsed variable-font families (e.g.
		// Roboto Condensed) down to their single heaviest requested weight.
		// An install that already has localized CSS on disk is flagged so the
		// admin UI can prompt a re-scan to pick up the fixed generator.
		if ( version_compare( $stored_ver, '1.7.1', '<' )
			&& ! empty( $stored['fonts']['discovered']['css'] ) ) {
			self::run_font_rescan_migration( $stored );
			$stored = get_option( self::OPTION_KEY, array() );
			$stored = is_array( $stored ) ? $stored : array();
		}

		// Migration to 2.0.2: the XML-RPC disable toggle moved from the Core
		// group to the Hardening group. Preserve the user's existing choice.
		if ( version_compare( $stored_ver, '2.0.2', '<' )
			&& isset( $stored['core']['disable_xmlrpc'] )
			&& ! isset( $stored['hardening']['disable_xmlrpc'] ) ) {
			$updated = $stored;
			if ( ! isset( $updated['hardening'] ) || ! is_array( $updated['hardening'] ) ) {
				$updated['hardening'] = array();
			}
			$updated['hardening']['disable_xmlrpc'] = (bool) $stored['core']['disable_xmlrpc'];
			unset( $updated['core']['disable_xmlrpc'] );

			$clean = self::sanitize( self::merge_recursive( self::defaults(), $updated ) );
			update_option( self::OPTION_KEY, $clean );

			$stored = get_option( self::OPTION_KEY, array() );
			$stored = is_array( $stored ) ? $stored : array();
		}

		// Migration to 2.11.0: DEFAULT_CSP gained `blob:` in script-src for
		// LiteSpeed's delayed-JS blob URLs. An install already in Builder mode
		// has its own stored csp_directives, which the new default cannot reach
		// — so append the source there too, or upgrading would leave the site's
		// delayed scripts blocked with no indication why. Only touches a
		// script-src that exists and is not 'none' (a deliberate lockdown).
		if ( version_compare( $stored_ver, '2.11.0', '<' )
			&& isset( $stored['hardening']['csp_directives']['script-src'] )
			&& is_array( $stored['hardening']['csp_directives']['script-src'] ) ) {
			$script_src = $stored['hardening']['csp_directives']['script-src'];

			if ( ! in_array( 'blob:', $script_src, true )
				&& ! in_array( "'none'", $script_src, true ) ) {
				$updated = $stored;
				$updated['hardening']['csp_directives']['script-src'][] = 'blob:';

				$clean = self::sanitize( self::merge_recursive( self::defaults(), $updated ) );
				update_option( self::OPTION_KEY, $clean );

				$stored = get_option( self::OPTION_KEY, array() );
				$stored = is_array( $stored ) ? $stored : array();
			}
		}

		// Migration to 2.14.0: prior versions froze an absolute, fully-qualified
		// font URL into the stored @font-face CSS at scan time. Cloning a site to
		// another domain (production → staging) therefore left every font URL
		// pointing at the original host, and browsers discard cross-origin fonts
		// served without Access-Control-Allow-Origin. Fold those URLs back to the
		// portable token so the next front-end request regenerates fonts.css for
		// whichever domain the site is actually on — no re-scan required.
		//
		// The gate is 2.14.0, not the 1.13.0 this fix originally carried on its
		// own branch. That branch forked before 2.x and was replayed here; left
		// at 1.13.0 the comparison is false for every install that will ever run
		// this code, so the migration would never fire — passing a fresh-install
		// test while healing nothing in the field.
		if ( version_compare( $stored_ver, '2.14.0', '<' )
			&& ! empty( $stored['fonts']['discovered']['css'] ) ) {
			self::run_font_portability_migration( $stored );
			$stored = get_option( self::OPTION_KEY, array() );
			$stored = is_array( $stored ) ? $stored : array();
		}

		// Populate the static cache BEFORE the 1.14.0 migration fires.
		// run_payload_migration() calls SPFW_Settings::group('hardening'),
		// which re-enters get(). If the cache is still null at that point,
		// the nested get() re-runs the full path (including the migration)
		// and recurses infinitely. Seeding the cache first lets the nested
		// call return immediately. If the migration rewrites a file, its
		// SPFW_Settings::update() call refreshes the cache with the new hash.
		self::$cache = self::merge_recursive( self::defaults(), $stored );

		// Migration to 1.14.0: the deny-PHP payload changed from <Files *.php>
		// to <FilesMatch> with a broader extension pattern. Silently rewrite
		// files we can prove we authored (legacy hash match) so existing
		// installs don't see a false "file has been modified" alarm.
		if ( version_compare( $stored_ver, '1.14.0', '<' ) ) {
			SPFW_Htaccess::run_payload_migration();
		}

		// Migration to 2.7.0: reconcile the .htaccess files we authored against
		// the payload the current toggles require, healing a drifted block once
		// on upgrade (see reconcile_htaccess_on_upgrade()). Runs after the cache
		// is seeded, per the ordering note above, so reconcile()'s nested reads
		// return immediately instead of recursing.
		if ( version_compare( $stored_ver, '2.7.0', '<' ) ) {
			self::reconcile_htaccess_on_upgrade();
		}

		// Migration to 2.10.0: the hardening payloads gained OpenLiteSpeed-
		// compatible mod_rewrite rules alongside the existing Apache authz
		// directives. Reconcile authored files so existing installs receive the
		// new rules without manual Restore. Runs after the cache is seeded for
		// the same recursion-avoidance reason as the 2.7.0 migration.
		if ( version_compare( $stored_ver, '2.10.0', '<' ) ) {
			self::reconcile_htaccess_on_upgrade();
		}

		// Migration to 2.11.0: the whitelist-aware deny-PHP payload gained
		// <Files> authz exemptions, without which a whitelisted file was still
		// 403'd by the <FilesMatch> deny on every server that honors it.
		// Reconcile so authored files pick up the fix without a manual Restore.
		if ( version_compare( $stored_ver, '2.11.0', '<' ) ) {
			self::reconcile_htaccess_on_upgrade();
		}

		// Migration to 2.12.0: the deny-PHP payload now auto-allows the known
		// direct-access plugin endpoints that are installed. Reconcile so a
		// site already running hardening picks the allowance up instead of
		// waiting for the next settings save. Writes nothing when the payload
		// is unchanged (no LiteSpeed installed, or already whitelisted by
		// hand), which matters on OpenLiteSpeed where any rewrite leaves the
		// running server out of step with disk until a graceful restart.
		if ( version_compare( $stored_ver, '2.12.0', '<' ) ) {
			self::reconcile_htaccess_on_upgrade();
		}

		// Migration to 2.17.0: copy the file-monitor snapshot out of this option
		// into its own non-autoloaded option BEFORE any sanitize() in this
		// request drops the now-unknown keys from the stored value. Runs on the
		// first settings load after the upgrade, which every later writer of
		// the shared option depends on: while the snapshot lived here, an
		// overlapping request could resurrect a stale baseline and the next
		// scan re-reported it as changes to files that no longer existed.
		//
		// The option name is a literal here — NOT
		// SPFW_Module_Hardening::FILE_MONITOR_SNAPSHOT_OPTION — and the write
		// goes straight to update_option() instead of that class's
		// save_file_snapshot(). get() runs during the core module's boot,
		// before the hardening module class exists, so touching the class here
		// fatals the entire site. Keep this string in sync with the constant;
		// the hardening accessor's lazy fallback covers the same copy-out for
		// a read that races ahead of this migration.
		if ( version_compare( $stored_ver, '2.17.0', '<' )
			&& isset( $stored['hardening']['file_monitor_snapshot'] )
			&& null === get_option( 'spfw_file_monitor_snapshot', null ) ) {
			update_option(
				'spfw_file_monitor_snapshot',
				array(
					'time'    => isset( $stored['hardening']['file_monitor_last_scan'] ) ? (int) $stored['hardening']['file_monitor_last_scan'] : 0,
					'entries' => is_array( $stored['hardening']['file_monitor_snapshot'] ) ? $stored['hardening']['file_monitor_snapshot'] : array(),
				),
				false
			);
		}

		return self::$cache;
	}

	/**
	 * Get one settings group.
	 *
	 * @param string $key One of core|restapi|hardening|fonts|woocommerce.
	 * @return array
	 */
	public static function group( $key ) {
		$settings = self::get();

		return isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? $settings[ $key ] : array();
	}

	/**
	 * Get a single value from a group.
	 *
	 * @param string $group    Group key.
	 * @param string $key      Value key within the group.
	 * @param mixed  $fallback Fallback if absent.
	 * @return mixed
	 */
	public static function value( $group, $key, $fallback = null ) {
		$grp = self::group( $group );

		return array_key_exists( $key, $grp ) ? $grp[ $key ] : $fallback;
	}

	/**
	 * Merge new (possibly partial) settings on top of the current stored
	 * settings, sanitize the result, persist it, and invalidate the cache.
	 *
	 * @param array $new Partial or full settings array, grouped like defaults().
	 * @return bool True on success.
	 */
	public static function update( array $new ) {
		$current = self::get();
		$merged  = self::merge_recursive( $current, $new );
		$clean   = self::sanitize( $merged );

		// Seed the static cache with the sanitized result *before*
		// update_option() fires its synchronous `update_option_{$option}`
		// hook. Listeners on that hook (notably SPFW_Module_Hardening, which
		// writes the .htaccess and then calls update() again to store its
		// hash) may re-enter update() before this method returns. If the
		// cache still held the pre-save state, that nested update would merge
		// its change onto stale values and silently revert the toggle we are
		// persisting here — the root cause of the hardening toggle not
		// sticking. Seeding the cache first keeps every re-entrant get()
		// consistent with what we are about to write.
		self::$cache = $clean;

		return update_option( self::OPTION_KEY, $clean );
	}

	/**
	 * Recursively merge $override on top of $base, one level of nested
	 * group arrays deep. Scalars and lists in $override replace those in
	 * $base outright; missing keys in $override fall back to $base.
	 *
	 * @param array $base     Base array (defaults or current settings).
	 * @param array $override Values to layer on top.
	 * @return array
	 */
	private static function merge_recursive( array $base, array $override ) {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && self::is_assoc( $value ) ) {
				$base[ $key ] = self::merge_recursive( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}

		return $base;
	}

	/**
	 * Whether an array is associative (a settings group) rather than a
	 * plain list (e.g. disabled_namespaces).
	 *
	 * @param array $arr Array to check.
	 * @return bool
	 */
	private static function is_assoc( array $arr ) {
		if ( array() === $arr ) {
			return false;
		}

		return array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
	}

	/**
	 * Sanitize a full settings array into the canonical shape.
	 *
	 * @param array $input Raw/merged settings array.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults = self::defaults();
		$clean    = $defaults;

		$core = isset( $input['core'] ) && is_array( $input['core'] ) ? $input['core'] : array();

		$core_bools = array(
			'disable_emojis',
			'disable_embeds',
			'disable_dashicons',
			'remove_rsd',
			'remove_wlwmanifest',
			'hide_wp_version',
			'remove_shortlink',
			'remove_rest_api_links',
			'disable_feeds',
			'feed_redirect_home',
			'remove_feed_links',
			'disable_self_pingbacks',
			'remove_query_strings',
			'disable_google_maps',
			'disable_password_meter',
			'disable_comments',
			'remove_comment_urls',
			'blank_favicon',
			'disable_jquery_migrate',
			'disable_wp_sitemaps',
			'remove_robots_max_image_preview',
			'disable_random_content',
			'disable_block_css',
			'block_css_smart_mode',
			'streamline_dashboard',
			'disable_command_palette',
			'disable_wp_cron',
			'disable_search',
			'search_redirect_home',
			'disable_scaled_images',
		);

		foreach ( $core_bools as $key ) {
			$clean['core'][ $key ] = self::to_bool( $core, $key, $defaults['core'][ $key ] );
		}

		// Heartbeat: control mode (default|disable|allow_posts) + optional
		// polling frequency, using two separate controls.
		$heartbeat_control                  = isset( $core['heartbeat_control'] ) ? $core['heartbeat_control'] : $defaults['core']['heartbeat_control'];
		$clean['core']['heartbeat_control'] = in_array( $heartbeat_control, array( 'default', 'disable', 'allow_posts' ), true )
			? $heartbeat_control
			: 'default';

		$frequency                            = isset( $core['heartbeat_frequency'] ) ? absint( $core['heartbeat_frequency'] ) : 0;
		$clean['core']['heartbeat_frequency'] = in_array( $frequency, array( 15, 30, 60, 120 ), true ) ? $frequency : 0;

		// Post revisions: 'default' (leave WP alone) | 'disable' | integer 1..30.
		$revisions = isset( $core['post_revisions'] ) ? $core['post_revisions'] : 'default';
		if ( 'disable' === $revisions ) {
			$clean['core']['post_revisions'] = 'disable';
		} elseif ( is_numeric( $revisions ) ) {
			$clean['core']['post_revisions'] = (string) max( 1, min( 30, absint( $revisions ) ) );
		} else {
			$clean['core']['post_revisions'] = 'default';
		}

		// Autosave interval in minutes: 0 = WordPress default, else 1..10.
		$autosave                            = isset( $core['autosave_interval'] ) ? absint( $core['autosave_interval'] ) : 0;
		$clean['core']['autosave_interval'] = ( 0 === $autosave ) ? 0 : max( 1, min( 10, $autosave ) );

		$clean['core']['google_maps_exceptions'] = self::sanitize_route_list(
			isset( $core['google_maps_exceptions'] ) ? $core['google_maps_exceptions'] : $defaults['core']['google_maps_exceptions']
		);

		// WP-Cron lock timeout: whitelist to safe values.
		$cron_lock                            = isset( $core['cron_lock_timeout'] ) ? absint( $core['cron_lock_timeout'] ) : 0;
		$clean['core']['cron_lock_timeout'] = in_array( $cron_lock, array( 0, 60, 120, 300 ), true ) ? $cron_lock : 0;

		// Speculation Rules: default|disable|conservative.
		$speculation                       = isset( $core['speculation_rules'] ) ? $core['speculation_rules'] : 'default';
		$clean['core']['speculation_rules'] = in_array( $speculation, array( 'default', 'disable', 'conservative' ), true ) ? $speculation : 'default';

		// Disabled image sizes: whitelist against known intermediate sizes.
		$clean['core']['disabled_image_sizes'] = self::sanitize_image_sizes(
			isset( $core['disabled_image_sizes'] ) ? $core['disabled_image_sizes'] : $defaults['core']['disabled_image_sizes']
		);

		$restapi = isset( $input['restapi'] ) && is_array( $input['restapi'] ) ? $input['restapi'] : array();

		$clean['restapi']['require_auth']        = self::to_bool( $restapi, 'require_auth', $defaults['restapi']['require_auth'] );
		$clean['restapi']['disabled_namespaces']  = self::sanitize_route_list(
			isset( $restapi['disabled_namespaces'] ) ? $restapi['disabled_namespaces'] : $defaults['restapi']['disabled_namespaces']
		);
		$clean['restapi']['whitelist_routes']     = self::sanitize_route_list(
			isset( $restapi['whitelist_routes'] ) ? $restapi['whitelist_routes'] : $defaults['restapi']['whitelist_routes']
		);

		$hardening = isset( $input['hardening'] ) && is_array( $input['hardening'] ) ? $input['hardening'] : array();

		$hardening_bools = array(
			'plugins_htaccess',
			'uploads_htaccess',
			'disable_file_editing',
			'disable_xmlrpc',
			'block_author_enum',
			'disable_app_passwords',
			'generic_login_errors',
			'protect_sensitive_files',
			'block_xmlrpc_file',
			'trust_forwarded_headers',
			'security_headers',
			'csp_enabled',
			'csp_report_only',
			'csp_exclude_logged_in',
			'hsts_enabled',
			'hsts_include_subdomains',
			'hsts_preload',
		);

		foreach ( $hardening_bools as $key ) {
			$clean['hardening'][ $key ] = self::to_bool( $hardening, $key, $defaults['hardening'][ $key ] );
		}

		$clean['hardening']['trusted_proxy_hosts'] = self::sanitize_trusted_hosts(
			isset( $hardening['trusted_proxy_hosts'] ) ? $hardening['trusted_proxy_hosts'] : $defaults['hardening']['trusted_proxy_hosts']
		);

		$hash                                = isset( $hardening['htaccess_hash'] ) ? sanitize_text_field( $hardening['htaccess_hash'] ) : '';
		$clean['hardening']['htaccess_hash'] = preg_match( '/^[a-f0-9]{40}$/', $hash ) ? $hash : '';

		$uploads_hash                                = isset( $hardening['uploads_htaccess_hash'] ) ? sanitize_text_field( $hardening['uploads_htaccess_hash'] ) : '';
		$clean['hardening']['uploads_htaccess_hash'] = preg_match( '/^[a-f0-9]{40}$/', $uploads_hash ) ? $uploads_hash : '';

		$root_hash                                = isset( $hardening['root_htaccess_hash'] ) ? sanitize_text_field( $hardening['root_htaccess_hash'] ) : '';
		$clean['hardening']['root_htaccess_hash'] = preg_match( '/^[a-f0-9]{40}$/', $root_hash ) ? $root_hash : '';

		foreach ( array( 'user_ini_hash', 'user_ini_guard_hash', 'user_ini_canary_hash' ) as $sha_key ) {
			$sha                            = isset( $hardening[ $sha_key ] ) ? sanitize_text_field( $hardening[ $sha_key ] ) : '';
			$clean['hardening'][ $sha_key ] = preg_match( '/^[a-f0-9]{40}$/', $sha ) ? $sha : '';
		}

		foreach ( array( 'user_ini_written', 'output_changed', 'cache_purged' ) as $stamp_key ) {
			$clean['hardening'][ $stamp_key ] = isset( $hardening[ $stamp_key ] ) ? absint( $hardening[ $stamp_key ] ) : 0;
		}

		// Enforcement probe cache: internal-only (populated by the verification
		// probe, never trusted through user-supplied input). Validate its shape
		// so malformed or spoofed probe data cannot reach the admin UI.
		$clean['hardening']['htaccess_enforcement'] = self::sanitize_htaccess_enforcement(
			isset( $hardening['htaccess_enforcement'] ) ? $hardening['htaccess_enforcement'] : array()
		);

		// Permissions-Policy: feature => allowlist map.
		$clean['hardening']['permissions_policy'] = self::sanitize_permissions_policy(
			isset( $hardening['permissions_policy'] ) ? $hardening['permissions_policy'] : $defaults['hardening']['permissions_policy']
		);

		// CSP policy: a single header value. Flatten any line breaks (the UI
		// uses a textarea for readability), collapse the runs of whitespace
		// they leave behind, strip control characters, and cap the length. Do
		// NOT run sanitize_text_field() here — it would strip the single quotes
		// around CSP keywords like 'self'/'unsafe-inline' that the policy needs.
		$csp_policy                        = isset( $hardening['csp_policy'] ) ? (string) $hardening['csp_policy'] : '';
		$csp_policy                        = preg_replace( '/[\r\n\t]+/', ' ', $csp_policy );
		$csp_policy                        = preg_replace( '/[\x00-\x1F\x7F]/', '', $csp_policy );
		$csp_policy                        = trim( preg_replace( '/ {2,}/', ' ', $csp_policy ) );
		$clean['hardening']['csp_policy']  = substr( $csp_policy, 0, 2000 );

		// CSP mode: builder (structured toggles) or custom (raw policy above).
		$csp_mode                       = isset( $hardening['csp_mode'] ) ? $hardening['csp_mode'] : $defaults['hardening']['csp_mode'];
		$clean['hardening']['csp_mode'] = in_array( $csp_mode, array( 'builder', 'custom' ), true ) ? $csp_mode : 'builder';

		// CSP directives: structured source of truth for builder mode. Whitelist
		// directive names, filter each source token to a safe charset (dropping
		// anything with ';', whitespace, or control chars so a token can never
		// inject a new directive), keep the single quotes CSP keywords need,
		// dedupe, and cap counts/length.
		$clean['hardening']['csp_directives'] = self::sanitize_csp_directives(
			isset( $hardening['csp_directives'] ) ? $hardening['csp_directives'] : $defaults['hardening']['csp_directives']
		);

		// HSTS max-age: whitelist to the durations offered in the UI.
		$hsts_max_age                       = isset( $hardening['hsts_max_age'] ) ? absint( $hardening['hsts_max_age'] ) : $defaults['hardening']['hsts_max_age'];
		$clean['hardening']['hsts_max_age'] = in_array( $hsts_max_age, array( 86400, 604800, 2592000, 15768000, 31536000, 63072000 ), true )
			? $hsts_max_age
			: $defaults['hardening']['hsts_max_age'];

		// CSP script hashes: array of base64-encoded sha256 digests.
		$raw_hashes = isset( $hardening['csp_script_hashes'] ) && is_array( $hardening['csp_script_hashes'] )
			? $hardening['csp_script_hashes']
			: array();
		$clean['hardening']['csp_script_hashes'] = array_values(
			array_filter(
				array_map(
					static function ( $h ) {
						$h = trim( (string) $h );
						// Must look like base64 (sha256 = 44 chars).
						return preg_match( '/^[A-Za-z0-9+\/=]{20,88}$/', $h ) ? $h : '';
					},
					$raw_hashes
				),
				static function ( $h ) {
					return '' !== $h;
				}
			)
		);

		$clean['hardening']['csp_hash_last_scan']     = isset( $hardening['csp_hash_last_scan'] ) ? absint( $hardening['csp_hash_last_scan'] ) : 0;
		$clean['hardening']['csp_tighten_script_src'] = self::to_bool( $hardening, 'csp_tighten_script_src', $defaults['hardening']['csp_tighten_script_src'] );
		$clean['hardening']['csp_strict_dynamic']     = self::to_bool( $hardening, 'csp_strict_dynamic', $defaults['hardening']['csp_strict_dynamic'] );

		// Violation collection window. Hard-capped so a stored (or imported)
		// value can never leave collection open indefinitely — the whole point
		// of the window is that it closes itself.
		$collect_until                           = isset( $hardening['csp_collect_until'] ) ? absint( $hardening['csp_collect_until'] ) : 0;
		$clean['hardening']['csp_collect_until'] = min( $collect_until, time() + self::CSP_COLLECT_MAX );

		$sample                                   = isset( $hardening['csp_collect_sample'] ) ? absint( $hardening['csp_collect_sample'] ) : $defaults['hardening']['csp_collect_sample'];
		$clean['hardening']['csp_collect_sample'] = min( 100, max( 1, $sample ) );

		// Per-minute ceiling on new (directive, origin) pairs entering the log.
		// Whitelist to 5–60 so it can't be set to 0 (fully blocking all reports)
		// or to an absurdly high value (defeating the flood-protection).
		$rate_limit                            = isset( $hardening['csp_rate_limit'] ) ? absint( $hardening['csp_rate_limit'] ) : $defaults['hardening']['csp_rate_limit'];
		$clean['hardening']['csp_rate_limit'] = min( 60, max( 5, $rate_limit ) );

		$clean['hardening']['csp_collect_admin']        = self::to_bool( $hardening, 'csp_collect_admin', $defaults['hardening']['csp_collect_admin'] );
		$clean['hardening']['csp_collect_nocache'] = self::to_bool( $hardening, 'csp_collect_nocache', $defaults['hardening']['csp_collect_nocache'] );
		$clean['hardening']['csp_discovery_mode']  = self::to_bool( $hardening, 'csp_discovery_mode', $defaults['hardening']['csp_discovery_mode'] );

		// PHP execution whitelist: paths within wp-content allowed to run PHP
		// even when directory hardening is active.
		$clean['hardening']['php_whitelist'] = self::sanitize_php_whitelist(
			isset( $hardening['php_whitelist'] ) ? $hardening['php_whitelist'] : $defaults['hardening']['php_whitelist']
		);

		$clean['hardening']['auto_allow_known_php'] = self::to_bool( $hardening, 'auto_allow_known_php', $defaults['hardening']['auto_allow_known_php'] );

		// File integrity monitor settings.
		$clean['hardening']['file_monitor_enabled'] = self::to_bool( $hardening, 'file_monitor_enabled', $defaults['hardening']['file_monitor_enabled'] );

		$monitor_email                               = isset( $hardening['file_monitor_email'] ) ? sanitize_email( $hardening['file_monitor_email'] ) : '';
		$clean['hardening']['file_monitor_email']    = is_email( $monitor_email ) ? $monitor_email : '';

		// The snapshot baseline and its scan timestamp are internal-only and
		// live in SPFW_Module_Hardening::FILE_MONITOR_SNAPSHOT_OPTION, not in
		// this shared option. Anything arriving here — a pre-2.17.0 stored
		// value merged over the defaults, an old client round-tripping it —
		// is dropped on the floor.

		$fonts = isset( $input['fonts'] ) && is_array( $input['fonts'] ) ? $input['fonts'] : array();

		$clean['fonts']['localize_google']  = self::to_bool( $fonts, 'localize_google', $defaults['fonts']['localize_google'] );
		$clean['fonts']['discovered']       = self::sanitize_discovered_fonts(
			isset( $fonts['discovered'] ) ? $fonts['discovered'] : array()
		);
		$clean['fonts']['last_scan']        = isset( $fonts['last_scan'] ) ? absint( $fonts['last_scan'] ) : 0;
		$clean['fonts']['manual_families']  = self::sanitize_font_families(
			isset( $fonts['manual_families'] ) ? $fonts['manual_families'] : $defaults['fonts']['manual_families']
		);
		$clean['fonts']['extra_scan_urls']  = self::sanitize_scan_urls(
			isset( $fonts['extra_scan_urls'] ) ? $fonts['extra_scan_urls'] : $defaults['fonts']['extra_scan_urls']
		);
		$clean['fonts']['needs_rescan']     = self::to_bool( $fonts, 'needs_rescan', $defaults['fonts']['needs_rescan'] );
		$clean['fonts']['last_scan_report'] = self::sanitize_scan_report(
			isset( $fonts['last_scan_report'] ) ? $fonts['last_scan_report'] : $defaults['fonts']['last_scan_report']
		);
		$clean['fonts']['rendered_for']     = isset( $fonts['rendered_for'] )
			? sanitize_text_field( $fonts['rendered_for'] )
			: $defaults['fonts']['rendered_for'];

		$woo = isset( $input['woocommerce'] ) && is_array( $input['woocommerce'] ) ? $input['woocommerce'] : array();

		foreach ( array_keys( $defaults['woocommerce'] ) as $key ) {
			$clean['woocommerce'][ $key ] = self::to_bool( $woo, $key, $defaults['woocommerce'][ $key ] );
		}

		$db = isset( $input['database'] ) && is_array( $input['database'] ) ? $input['database'] : array();

		$db_bools = array(
			'post_revisions',
			'post_auto_drafts',
			'trashed_posts',
			'spam_comments',
			'trashed_comments',
			'expired_transients',
			'all_transients',
			'tables',
		);

		foreach ( $db_bools as $key ) {
			$clean['database'][ $key ] = self::to_bool( $db, $key, $defaults['database'][ $key ] );
		}

		$db_schedule                          = isset( $db['optimize_schedule'] ) ? $db['optimize_schedule'] : $defaults['database']['optimize_schedule'];
		$clean['database']['optimize_schedule'] = in_array( $db_schedule, array( 'off', 'daily', 'weekly', 'monthly' ), true ) ? $db_schedule : 'off';

		$clean['version'] = SPFW_VERSION;

		return $clean;
	}

	/**
	 * Strict boolean cast of a group value with a fallback default.
	 *
	 * @param array  $group    Source group array.
	 * @param string $key      Key to read.
	 * @param bool   $fallback Fallback if the key is absent.
	 * @return bool
	 */
	private static function to_bool( array $group, $key, $fallback ) {
		if ( ! array_key_exists( $key, $group ) ) {
			return (bool) $fallback;
		}

		return (bool) $group[ $key ];
	}

	/**
	 * Directive names the builder is allowed to manage. Anything outside this
	 * list is dropped (custom/exotic directives belong in Advanced raw mode).
	 *
	 * @var string[]
	 */
	/**
	 * Maximum source tokens stored per CSP directive.
	 *
	 * A cap is needed so an imported or hand-edited policy cannot grow without
	 * bound, but 15 turned out to be below what a real commerce site needs: an
	 * ordinary WooCommerce install running Analytics, Tag Manager, Clarity and
	 * a payment provider reaches 15 `connect-src` origins on its own, at which
	 * point every further origin was silently dropped on save — including the
	 * payment origins whose absence breaks checkout. 30 leaves headroom for
	 * that install, and the builder now warns as a directive approaches it
	 * rather than truncating in silence.
	 *
	 * @var int
	 */
	const CSP_MAX_TOKENS = 30;

	const CSP_DIRECTIVES = array(
		'default-src',
		'script-src',
		'style-src',
		'img-src',
		'font-src',
		'connect-src',
		'media-src',
		'worker-src',
		'object-src',
		'frame-src',
		'frame-ancestors',
		'base-uri',
		'form-action',
	);

	/**
	 * Sanitize a structured CSP directive map. Whitelists directive names,
	 * filters each source token to a safe charset (rejecting anything with a
	 * ';', whitespace, or control character so a token can never inject a new
	 * directive), keeps the single quotes CSP keywords require, dedupes, and
	 * caps counts/length.
	 *
	 * @param mixed $raw Directive => list of source tokens.
	 * @return array<string,string[]>
	 */
	private static function sanitize_csp_directives( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$keywords = array( "'self'", "'none'", "'unsafe-inline'", "'unsafe-eval'", "'strict-dynamic'" );
		$clean    = array();

		foreach ( $raw as $directive => $tokens ) {
			$directive = strtolower( trim( (string) $directive ) );

			if ( ! in_array( $directive, self::CSP_DIRECTIVES, true ) || ! is_array( $tokens ) ) {
				continue;
			}

			$valid = array();

			foreach ( $tokens as $token ) {
				$token = trim( (string) $token );

				// Reject anything that could break out of the directive.
				if ( '' === $token || preg_match( '/[\s;,\x00-\x1F\x7F]/', $token ) ) {
					continue;
				}

				if ( in_array( $token, $keywords, true ) ) {
					$valid[] = $token;
					continue;
				}

				// Scheme sources (https:, data:, blob:, wss:, ...) and host
				// sources (example.com, *.example.com, https://example.com).
				if ( preg_match( '#^[A-Za-z][A-Za-z0-9+.-]*:$#', $token )
					|| preg_match( '#^(https?://)?(\*\.)?[A-Za-z0-9.-]+(:[0-9]+)?(/[A-Za-z0-9._~%/-]*)?$#', $token ) ) {
					$valid[] = $token;
				}
			}

			// Empty token-lists are preserved (not dropped): the builder shows a
			// fixed set of rows and always submits every one, so storing a
			// cleared directive as [] is what lets the deletion stick instead of
			// the default value resurrecting on the next merge. Emit-time
			// serialization skips empty directives.
			$clean[ $directive ] = array_slice( array_values( array_unique( $valid ) ), 0, self::CSP_MAX_TOKENS );
		}

		return $clean;
	}

	/**
	 * Sanitize a list of PHP file paths allowed to execute within wp-content.
	 * Paths are relative to WP_CONTENT_DIR (e.g. plugins/foo/bar.php).
	 * Rejects directory traversal, normalizes separators, restricts to the
	 * directories the hardening .htaccess actually protects, and caps the
	 * total to prevent an unbounded whitelist.
	 *
	 * @param mixed $raw Array or newline-separated string of paths.
	 * @return string[]
	 */
	private static function sanitize_php_whitelist( $raw ) {
		$items = is_array( $raw ) ? $raw : preg_split( '/[\r\n]+/', (string) $raw );
		$clean = array();

		foreach ( $items as $item ) {
			$item = trim( (string) $item );

			if ( '' === $item ) {
				continue;
			}

			// Normalize backslashes to forward slashes (Windows compatibility).
			$item = str_replace( '\\', '/', $item );

			// Strip any leading slash — paths are always relative to WP_CONTENT_DIR.
			$item = ltrim( $item, '/' );

			// Reject directory traversal attempts.
			if ( false !== strpos( $item, '..' ) ) {
				continue;
			}

			// Reject control characters and anything that looks like it could
			// break out of the intended path context.
			if ( preg_match( '/[\x00-\x1F\x7F;]/', $item ) ) {
				continue;
			}

			// Only allow paths under the directories the hardening .htaccess
			// actually protects. Anything else would have no effect.
			if ( 0 !== strpos( $item, 'plugins/' ) && 0 !== strpos( $item, 'uploads/' ) ) {
				continue;
			}

			// Must end with a PHP-executable extension that the .htaccess blocks.
			if ( ! preg_match( '/\.(php[0-9]*|phtml|phps|phar|inc)$/i', $item ) ) {
				continue;
			}

			// The path is interpolated into .htaccess directives (a RewriteCond
			// pattern and a <Files "..."> section), so restrict it to characters
			// that cannot terminate a quoted argument or otherwise change the
			// meaning of the generated file.
			if ( ! preg_match( '#^[A-Za-z0-9._/-]+$#', $item ) ) {
				continue;
			}

			$clean[] = $item;
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, 50 );
	}

	/**
	 * Sanitize a route/namespace list: trim, restrict characters, strip
	 * surrounding slashes, drop empties, de-duplicate.
	 *
	 * @param mixed $raw String (newline-separated) or array of route prefixes.
	 * @return string[]
	 */
	private static function sanitize_route_list( $raw ) {
		$items = is_array( $raw ) ? $raw : preg_split( '/[\r\n]+/', (string) $raw );
		$clean = array();

		foreach ( $items as $item ) {
			$item = trim( sanitize_text_field( $item ) );
			$item = trim( $item, '/' );

			if ( '' === $item ) {
				continue;
			}

			if ( ! preg_match( '/^[A-Za-z0-9\/_.-]+$/', $item ) ) {
				continue;
			}

			$clean[] = $item;
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Sanitize a list of manual Google Fonts declarations. Each entry is a
	 * `Family:weights` spec (e.g. `Roboto Condensed:400,700` or, with italics,
	 * `Roboto Condensed:400,400i,700`); a bare `Family` defaults to weight 400.
	 * These let an admin declare exactly which weights to localize when the
	 * automated homepage scan is blinded by proxy/CDN optimization — the reason
	 * a used weight (e.g. 400) can be missing while another (700) is found.
	 *
	 * The output is normalized to `Family:w1,w2,...` strings so the fonts module
	 * can build canonical `fonts.googleapis.com/css2` URLs from them.
	 *
	 * @param mixed $raw String (newline-separated) or array of specs.
	 * @return string[]
	 */
	private static function sanitize_font_families( $raw ) {
		$items = is_array( $raw ) ? $raw : preg_split( '/[\r\n]+/', (string) $raw );
		$clean = array();

		foreach ( $items as $item ) {
			$item = trim( (string) $item );

			if ( '' === $item ) {
				continue;
			}

			$parts  = explode( ':', $item, 2 );
			$family = trim( $parts[0] );

			// Family names are letters/numbers/spaces/hyphens (matches Google's
			// catalog); reject anything else so a spec can't smuggle URL syntax.
			if ( '' === $family || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9 \-]*$/', $family ) ) {
				continue;
			}

			$weights = array();

			if ( isset( $parts[1] ) ) {
				foreach ( preg_split( '/[,\s]+/', $parts[1] ) as $weight ) {
					$weight = trim( $weight );

					// 100–900, optional trailing `i` for the italic style.
					if ( preg_match( '/^([1-9]00)(i?)$/', $weight, $m ) ) {
						$weights[] = $m[1] . ( '' !== $m[2] ? 'i' : '' );
					}
				}
			}

			if ( empty( $weights ) ) {
				$weights = array( '400' );
			}

			$weights = array_values( array_unique( $weights ) );
			$clean[] = $family . ':' . implode( ',', $weights );
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, 30 );
	}

	/**
	 * Sanitize a list of extra page URLs to include in a font scan (beyond the
	 * homepage), so weights only enqueued on inner templates — a single post,
	 * a WooCommerce product, a custom page — are discovered too. Each entry may
	 * be a root-relative path (`/shop/`) or an absolute same-origin URL; foreign
	 * hosts are dropped and the list is capped.
	 *
	 * @param mixed $raw String (newline-separated) or array of URLs/paths.
	 * @return string[]
	 */
	private static function sanitize_scan_urls( $raw ) {
		$items = is_array( $raw ) ? $raw : preg_split( '/[\r\n]+/', (string) $raw );
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		$home  = is_string( $home ) ? strtolower( $home ) : '';
		$clean = array();

		foreach ( $items as $item ) {
			$item = trim( (string) $item );

			if ( '' === $item ) {
				continue;
			}

			// Keep root-relative paths as-is; validate absolute URLs are same-origin.
			if ( 0 === strpos( $item, '/' ) && 0 !== strpos( $item, '//' ) ) {
				$path = esc_url_raw( $item );

				if ( '' !== $path ) {
					$clean[] = $path;
				}

				continue;
			}

			$scheme = wp_parse_url( $item, PHP_URL_SCHEME );
			$scheme = is_string( $scheme ) ? strtolower( $scheme ) : '';

			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				continue;
			}

			$url = esc_url_raw( $item, array( 'http', 'https' ) );

			if ( '' === $url ) {
				continue;
			}

			$host = wp_parse_url( $url, PHP_URL_HOST );

			if ( '' === $home || ! is_string( $host ) || '' === $host || strtolower( $host ) !== $home ) {
				continue;
			}

			$clean[] = $url;
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, 10 );
	}

	/**
	 * Sanitize the persisted font-scan report.
	 *
	 * This is the one settings value whose content is partly derived from
	 * remote HTTP responses — the URLs a scan fetched, and the messages it got
	 * back when a fetch failed. It is also stored inside the `fonts` group,
	 * which the admin app round-trips on every Save, so it re-enters through
	 * sanitize() as untrusted input on each write. Walk the known keys and
	 * coerce each to its type rather than passing the array through whole:
	 * counts to integers, URLs through esc_url_raw(), free text through
	 * sanitize_text_field(), and anything unrecognized dropped.
	 *
	 * @param mixed $raw Stored or submitted report.
	 * @return array
	 */
	private static function sanitize_scan_report( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return array();
		}

		$diag_in = isset( $raw['diagnostics'] ) && is_array( $raw['diagnostics'] ) ? $raw['diagnostics'] : array();

		$diag = array();

		foreach ( array( 'captured', 'from_html', 'from_linked', 'inline_faces', 'faces', 'downloads_ok', 'downloads_ko' ) as $count_key ) {
			if ( isset( $diag_in[ $count_key ] ) ) {
				$diag[ $count_key ] = absint( $diag_in[ $count_key ] );
			}
		}

		if ( isset( $diag_in['targets'] ) && is_array( $diag_in['targets'] ) ) {
			$diag['targets'] = array();

			foreach ( array_slice( $diag_in['targets'], 0, 20 ) as $target ) {
				if ( ! is_array( $target ) ) {
					continue;
				}

				$diag['targets'][] = array(
					'url'   => isset( $target['url'] ) ? esc_url_raw( (string) $target['url'] ) : '',
					'ok'    => ! empty( $target['ok'] ),
					'bytes' => isset( $target['bytes'] ) ? absint( $target['bytes'] ) : 0,
				);
			}
		}

		if ( isset( $diag_in['css_urls'] ) && is_array( $diag_in['css_urls'] ) ) {
			$diag['css_urls'] = array();

			foreach ( array_slice( $diag_in['css_urls'], 0, 50 ) as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}

				$diag['css_urls'][] = array(
					'url'   => isset( $entry['url'] ) ? esc_url_raw( (string) $entry['url'] ) : '',
					'ok'    => ! empty( $entry['ok'] ),
					'faces' => isset( $entry['faces'] ) ? absint( $entry['faces'] ) : 0,
				);
			}
		}

		// What the admin typed (family specs, not URLs) versus the Google CSS
		// URLs actually built from them. The pair is the whole point of the
		// scan-report change, so both are kept.
		if ( isset( $diag_in['manual_declared'] ) && is_array( $diag_in['manual_declared'] ) ) {
			$diag['manual_declared'] = array_values(
				array_map( 'sanitize_text_field', array_slice( $diag_in['manual_declared'], 0, 50 ) )
			);
		}

		if ( isset( $diag_in['manual'] ) && is_array( $diag_in['manual'] ) ) {
			$diag['manual'] = array_values(
				array_filter( array_map( 'esc_url_raw', array_slice( $diag_in['manual'], 0, 50 ) ) )
			);
		}

		return array(
			'message'     => isset( $raw['message'] ) ? sanitize_text_field( $raw['message'] ) : '',
			'diagnostics' => $diag,
			'time'        => isset( $raw['time'] ) ? absint( $raw['time'] ) : 0,
		);
	}

	/**
	 * Sanitize a list of image sizes to disable. Whitelisted against known
	 * WordPress intermediate sizes so arbitrary strings can't be injected.
	 *
	 * @param mixed $raw Array of size names.
	 * @return string[]
	 */
	private static function sanitize_image_sizes( $raw ) {
		$allowed = array( '1536x1536', '2048x2048', 'medium_large' );
		$items   = is_array( $raw ) ? $raw : array();
		$clean   = array();

		foreach ( $items as $item ) {
			$item = trim( (string) $item );

			if ( in_array( $item, $allowed, true ) ) {
				$clean[] = $item;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Sanitize a list of additional hostnames trusted as this site's own
	 * host when interpreting Host / X-Forwarded-* headers. A pasted full URL is
	 * reduced to its hostname; invalid entries are dropped.
	 *
	 * @param mixed $raw Array or newline/comma-separated list of hostnames.
	 * @return string[]
	 */
	private static function sanitize_trusted_hosts( $raw ) {
		$items = is_array( $raw ) ? $raw : preg_split( '/[\r\n,]+/', (string) $raw );
		$clean = array();

		foreach ( $items as $item ) {
			$item = strtolower( trim( (string) $item ) );

			if ( '' === $item ) {
				continue;
			}

			if ( preg_match( '#^https?://#i', $item ) ) {
				$host = wp_parse_url( $item, PHP_URL_HOST );
				$item = is_string( $host ) ? strtolower( $host ) : '';
			}

			if ( '' === $item || strlen( $item ) > 253 ) {
				continue;
			}

			if ( ! preg_match( '/^(?:\[[0-9a-f:]+\]|[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*)$/', $item ) ) {
				continue;
			}

			$clean[] = $item;
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, 20 );
	}

	/**
	 * Sanitize the internal enforcement-probe cache into its known shape.
	 *
	 * @param mixed $raw Stored or submitted probe result.
	 * @return array
	 */
	private static function sanitize_htaccess_enforcement( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return array();
		}

		$clean          = array();
		$allowed_states = array( 'enforced', 'not_enforced', 'unknown', 'broken', 'allowed', 'whitelist_blocked' );

		if ( isset( $raw['htaccess_honored'] ) ) {
			$honored = strtolower( sanitize_text_field( (string) $raw['htaccess_honored'] ) );
			$clean['htaccess_honored'] = in_array( $honored, array( 'yes', 'no', 'unknown' ), true ) ? $honored : 'unknown';
		}

		$clean['whitelist_blocked'] = ! empty( $raw['whitelist_blocked'] );
		$clean['strategy_broken']   = ! empty( $raw['strategy_broken'] );

		$targets = array();

		if ( isset( $raw['targets'] ) && is_array( $raw['targets'] ) ) {
			foreach ( array_slice( $raw['targets'], 0, 50 ) as $row ) {
				if ( ! is_array( $row ) || ! isset( $row['target'] ) ) {
					continue;
				}

				$target = strtolower( sanitize_text_field( (string) $row['target'] ) );

				if ( ! preg_match( '/^[a-z0-9_-]+$/', $target ) ) {
					continue;
				}

				$state = isset( $row['state'] ) ? strtolower( sanitize_text_field( (string) $row['state'] ) ) : 'unknown';

				$targets[] = array(
					'target'        => $target,
					'label'         => isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '',
					'url'           => isset( $row['url'] ) ? esc_url_raw( (string) $row['url'], array( 'http', 'https' ) ) : '',
					'observed_code' => isset( $row['observed_code'] ) ? absint( $row['observed_code'] ) : 0,
					'expected'      => isset( $row['expected'] ) ? sanitize_text_field( (string) $row['expected'] ) : '',
					'state'         => in_array( $state, $allowed_states, true ) ? $state : 'unknown',
				);
			}
		}

		$clean['targets'] = $targets;

		if ( isset( $raw['checked'] ) ) {
			$clean['checked'] = absint( $raw['checked'] );
		}

		$hashes = array();

		if ( isset( $raw['payload_hashes'] ) && is_array( $raw['payload_hashes'] ) ) {
			foreach ( array( 'plugins', 'uploads', 'root', 'user_ini', 'user_ini_guard' ) as $target ) {
				if ( isset( $raw['payload_hashes'][ $target ] ) ) {
					$hash = sanitize_text_field( (string) $raw['payload_hashes'][ $target ] );

					$hashes[ $target ] = preg_match( '/^[a-f0-9]{40}$/', $hash ) ? $hash : '';
				}
			}
		}

		if ( ! empty( $hashes ) ) {
			$clean['payload_hashes'] = $hashes;
		}

		return $clean;
	}

	/**
	 * Validate the discovered-font payload stored for the Fonts module.
	 *
	 * The CSS is written verbatim to a frontend stylesheet, so every url()
	 * must point at a local/tokenized woff2 file. Files are restricted to the
	 * sha1 naming scheme download_font() produces.
	 *
	 * @param mixed $raw Stored or submitted discovered payload.
	 * @return array
	 */
	private static function sanitize_discovered_fonts( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return array();
		}

		$css = isset( $raw['css'] ) ? (string) $raw['css'] : '';

		if ( '' !== $css && ! self::is_safe_font_css( $css ) ) {
			$css = '';
		}

		$families = array();

		if ( isset( $raw['families'] ) && is_array( $raw['families'] ) ) {
			foreach ( array_slice( $raw['families'], 0, 100 ) as $family ) {
				$family = trim( sanitize_text_field( (string) $family ) );

				if ( '' !== $family ) {
					$families[] = $family;
				}
			}
		}

		$files = array();

		if ( isset( $raw['files'] ) && is_array( $raw['files'] ) ) {
			foreach ( array_slice( $raw['files'], 0, 100 ) as $file ) {
				$file = trim( (string) $file );

				if ( preg_match( '/^[a-f0-9]{40}\.woff2$/', $file ) ) {
					$files[] = $file;
				}
			}
		}

		$hash = isset( $raw['hash'] ) ? sanitize_text_field( (string) $raw['hash'] ) : '';

		if ( ! preg_match( '/^[a-f0-9]{40}$/', $hash ) ) {
			$hash = '' !== $css ? sha1( $css ) : '';
		}

		if ( '' === $css && empty( $families ) && empty( $files ) && '' === $hash ) {
			return array();
		}

		return array(
			'css'      => $css,
			'families' => array_values( array_unique( $families ) ),
			'files'    => array_values( array_unique( $files ) ),
			'hash'     => $hash,
		);
	}

	/**
	 * Whether a stored font stylesheet looks like our generated @font-face CSS
	 * and only references local/tokenized woff2 files.
	 *
	 * @param string $css Stylesheet text.
	 * @return bool
	 */
	private static function is_safe_font_css( $css ) {
		if ( '' === $css || strlen( $css ) > 500000 ) {
			return false;
		}

		if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $css ) ) {
			return false;
		}

		if ( false !== stripos( $css, '@import' ) || false !== strpos( $css, '<' ) ) {
			return false;
		}

		if ( substr_count( $css, '{' ) !== substr_count( $css, '}' ) ) {
			return false;
		}

		if ( ! preg_match( '/@font-face\s*\{/i', $css ) ) {
			return false;
		}

		if ( preg_match_all( '/url\(\s*([^)]+)\s*\)/i', $css, $matches ) ) {
			foreach ( $matches[1] as $raw_url ) {
				$url = trim( $raw_url, " \t\r\n\"'" );

				if ( '' === $url ) {
					return false;
				}

				if ( preg_match( '#^%%SPFW_FONTS_URL%%/[A-Za-z0-9._-]+\.woff2$#', $url ) ) {
					continue;
				}

				if ( false !== strpos( $url, '..' ) ) {
					return false;
				}

				if ( ! preg_match( '#^https?://[A-Za-z0-9.-]+(?::\d+)?(?:/[A-Za-z0-9._-]+)*/ods-fonts/[A-Za-z0-9._-]+\.woff2$#i', $url ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Sanitize a Permissions-Policy feature => allowlist map. Whitelists
	 * feature names, rejects any token containing ';', ',', whitespace, or
	 * control characters.
	 *
	 * @param mixed $raw Feature => list of allowlist tokens.
	 * @return array<string,string[]>
	 */
	private static function sanitize_permissions_policy( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$allowed_features = array(
			'geolocation', 'microphone', 'camera', 'payment', 'usb',
			'interest-cohort', 'accelerometer', 'ambient-light-sensor',
			'autoplay', 'battery', 'display-capture', 'document-domain',
			'encrypted-media', 'fullscreen', 'gamepad', 'gyroscope',
			'layout-animations', 'legacy-image-formats', 'magnetometer',
			'midi', 'oversized-images', 'picture-in-picture', 'publickey-credentials-get',
			'screen-wake-lock', 'sync-xhr', 'unoptimized-images',
			'unsized-media', 'vibrate', 'vr', 'web-share', 'xr-spatial-tracking',
		);

		$clean = array();

		foreach ( $raw as $feature => $tokens ) {
			$feature = strtolower( trim( (string) $feature ) );

			if ( false === $tokens ) {
				continue; // Explicitly removed by the UI.
			}

			if ( ! in_array( $feature, $allowed_features, true ) ) {
				continue;
			}

			if ( ! is_array( $tokens ) ) {
				$clean[ $feature ] = array();
				continue;
			}

			$valid = array();

			foreach ( $tokens as $token ) {
				$token = trim( (string) $token );

				if ( '' === $token || preg_match( '/[\s;,\x00-\x1F\x7F]/', $token ) ) {
					continue;
				}

				// Allow keyword tokens like 'self', 'none', and 'src', quoted
				// origins (Permissions-Policy syntax), and bare host origins.
				if ( preg_match( '#^(\x27[a-z-]+\x27|"?[A-Za-z0-9.*:/-]+"?)$#', $token ) ) {
					$valid[] = $token;
				}
			}

			$clean[ $feature ] = array_slice( array_values( array_unique( $valid ) ), 0, 10 );
		}

		return $clean;
	}

	/**
	 * Run upgrade migrations on settings.
	 *
	 * @param array $stored Currently stored settings.
	 */
	private static function run_migrations( array $stored ) {
		$updated = $stored;

		// Migration to 1.1.0: Append new default REST namespaces if upgrading from older version.
		if ( ! isset( $updated['restapi'] ) ) {
			$updated['restapi'] = array();
		}
		if ( ! isset( $updated['restapi']['disabled_namespaces'] ) ) {
			$updated['restapi']['disabled_namespaces'] = array( 'wp/v2/users', 'wp/v2/themes', 'wp/v2/comments', 'wp/v2/settings', 'wp/v2/taxonomies' );
		} else {
			$new_defaults = array( 'wp/v2/comments', 'wp/v2/settings', 'wp/v2/taxonomies' );
			foreach ( $new_defaults as $ns ) {
				if ( ! in_array( $ns, $updated['restapi']['disabled_namespaces'], true ) ) {
					$updated['restapi']['disabled_namespaces'][] = $ns;
				}
			}
		}

		$updated['version'] = '1.1.1';

		// Sanitize and update directly to avoid any potential loops.
		$clean = self::sanitize( self::merge_recursive( self::defaults(), $updated ) );
		update_option( self::OPTION_KEY, $clean );
	}

	/**
	 * Migration to 1.6.0: an install that already had a custom CSP policy
	 * string keeps it by switching to 'custom' mode, so the builder defaults
	 * never silently replace a hand-tuned policy.
	 *
	 * @param array $stored Currently stored settings.
	 */
	private static function run_csp_mode_migration( array $stored ) {
		$updated = $stored;

		if ( ! isset( $updated['hardening'] ) || ! is_array( $updated['hardening'] ) ) {
			$updated['hardening'] = array();
		}

		$updated['hardening']['csp_mode'] = 'custom';

		$clean = self::sanitize( self::merge_recursive( self::defaults(), $updated ) );
		update_option( self::OPTION_KEY, $clean );
	}

	/**
	 * Migration to 1.7.1: flag existing localized-font CSS as stale so the
	 * admin UI prompts a re-scan (see the version_compare() call site for
	 * why — the previous generator could collapse variable-font weights).
	 *
	 * @param array $stored Currently stored settings.
	 */
	private static function run_font_rescan_migration( array $stored ) {
		$updated = $stored;

		if ( ! isset( $updated['fonts'] ) || ! is_array( $updated['fonts'] ) ) {
			$updated['fonts'] = array();
		}

		$updated['fonts']['needs_rescan'] = true;

		$clean = self::sanitize( self::merge_recursive( self::defaults(), $updated ) );
		update_option( self::OPTION_KEY, $clean );
	}

	/**
	 * Migration to 2.14.0: rewrite absolute font URLs in the stored @font-face
	 * CSS to the portable `%%SPFW_FONTS_URL%%` token (see the version_compare()
	 * call site for why), and clear `rendered_for` so the next front-end request
	 * regenerates fonts.css against the current domain.
	 *
	 * The `discovered['hash']` is recomputed from the tokenized CSS. That is
	 * deliberate: the hash is the stylesheet's cache-busting version string, and
	 * changing it once here is what evicts a browser- or LiteSpeed-cached copy
	 * still holding the old absolute URLs. From this point on the hash describes
	 * the font set alone, so it stays stable across a domain move — which is the
	 * property that actually matters, and the one the tests pin.
	 *
	 * The token literal is duplicated from SPFW_Module_Fonts::FONTS_URL_TOKEN —
	 * settings load before the module files, so the constant is not available
	 * here.
	 *
	 * @param array $stored Currently stored settings.
	 */
	private static function run_font_portability_migration( array $stored ) {
		$updated = $stored;

		$css = (string) $updated['fonts']['discovered']['css'];
		$css = (string) preg_replace( '#https?://[^\s"\'()]+/ods-fonts/#i', '%%SPFW_FONTS_URL%%/', $css );

		$updated['fonts']['discovered']['css']  = $css;
		$updated['fonts']['discovered']['hash'] = sha1( $css );
		$updated['fonts']['rendered_for']       = '';

		$clean = self::sanitize( self::merge_recursive( self::defaults(), $updated ) );
		update_option( self::OPTION_KEY, $clean );
	}

	/**
	 * Migration to 2.7.0: reconcile the .htaccess files we authored against
	 * the payload the current toggles require. This heals a drifted block once
	 * on upgrade — notably a root marker block that lost its block_xmlrpc
	 * group, which the hash-only status() check is blind to and
	 * run_payload_migration() skips (it covers plugins/uploads only).
	 *
	 * Called after the static cache is seeded, so reconcile()'s nested
	 * SPFW_Settings reads return immediately instead of recursing. When
	 * reconcile() rewrites a file it bumps the stored version as a side effect;
	 * when there is no drift nothing is written, so the version is persisted
	 * here to guarantee this migration runs exactly once.
	 */
	private static function reconcile_htaccess_on_upgrade() {
		SPFW_Htaccess::reconcile();

		$stored = get_option( self::OPTION_KEY, array() );
		$ver    = is_array( $stored ) && isset( $stored['version'] ) ? $stored['version'] : '';

		if ( version_compare( $ver, SPFW_VERSION, '<' ) ) {
			self::$cache = self::sanitize( self::$cache );
			update_option( self::OPTION_KEY, self::$cache );
		}
	}

	/**
	 * Named configuration presets. Each preset is a partial settings array
	 * that is merged over defaults via the normal update() path, so all
	 * sanitization, LSCache purging, and .htaccess sync fire unchanged.
	 *
	 * @return array<string,array{label:string,description:string,settings:array}>
	 */
	public static function get_presets() {
		return array(
			'balanced'    => array(
				'label'       => __( 'Balanced', 'simple-performance-for-wordpress' ),
				'description' => __( 'Safe on any site. Removes head bloat, disables emojis/embeds, hides the WP version, and enables security headers.', 'simple-performance-for-wordpress' ),
				'settings'    => array(
					'core'      => array(
						'disable_emojis'         => true,
						'disable_embeds'         => true,
						'disable_dashicons'      => true,
						'remove_rsd'             => true,
						'remove_wlwmanifest'     => true,
						'hide_wp_version'        => true,
						'remove_shortlink'       => true,
						'disable_self_pingbacks' => true,
						'disable_jquery_migrate' => true,
						'streamline_dashboard'   => true,
					),
					'hardening' => array(
						'security_headers' => true,
					),
				),
			),
			'aggressive'  => array(
				'label'       => __( 'Aggressive', 'simple-performance-for-wordpress' ),
				'description' => __( 'For classic themes with no block editor and no public search. Adds block CSS removal, search disable, and image size control.', 'simple-performance-for-wordpress' ),
				'settings'    => array(
					'core'      => array(
						'disable_emojis'         => true,
						'disable_embeds'         => true,
						'disable_dashicons'      => true,
						'remove_rsd'             => true,
						'remove_wlwmanifest'     => true,
						'hide_wp_version'        => true,
						'remove_shortlink'       => true,
						'remove_rest_api_links'  => true,
						'disable_self_pingbacks' => true,
						'disable_jquery_migrate' => true,
						'disable_block_css'      => true,
						'block_css_smart_mode'   => false,
						'streamline_dashboard'   => true,
						'disable_command_palette' => true,
						'disable_search'         => true,
						'search_redirect_home'   => true,
						'disable_scaled_images'  => true,
						'disabled_image_sizes'   => array( '1536x1536', '2048x2048' ),
						'speculation_rules'      => 'conservative',
					),
					'hardening' => array(
						'security_headers' => true,
					),
				),
			),
			'locked_down' => array(
				'label'       => __( 'Locked Down', 'simple-performance-for-wordpress' ),
				'description' => __( 'Maximum hardening. Everything in Aggressive plus all directory hardening, app passwords off, author enumeration blocked, and generic login errors.', 'simple-performance-for-wordpress' ),
				'settings'    => array(
					'core'      => array(
						'disable_emojis'         => true,
						'disable_embeds'         => true,
						'disable_dashicons'      => true,
						'remove_rsd'             => true,
						'remove_wlwmanifest'     => true,
						'hide_wp_version'        => true,
						'remove_shortlink'       => true,
						'remove_rest_api_links'  => true,
						'disable_self_pingbacks' => true,
						'disable_jquery_migrate' => true,
						'disable_block_css'      => true,
						'block_css_smart_mode'   => false,
						'streamline_dashboard'   => true,
						'disable_command_palette' => true,
						'disable_search'         => true,
						'search_redirect_home'   => true,
						'disable_scaled_images'  => true,
						'disabled_image_sizes'   => array( '1536x1536', '2048x2048' ),
						'speculation_rules'      => 'disable',
					),
					'hardening' => array(
						'plugins_htaccess'        => true,
						'uploads_htaccess'        => true,
						'disable_file_editing'    => true,
						'block_author_enum'       => true,
						'disable_app_passwords'   => true,
						'generic_login_errors'    => true,
						'protect_sensitive_files' => true,
						'block_xmlrpc_file'       => true,
						'disable_xmlrpc'          => true,
						'security_headers'        => true,
						'file_monitor_enabled'    => true,
					),
				),
			),
		);
	}
}
