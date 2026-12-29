<?php
/**
 * REST API controller for the plugin's own settings.
 *
 * @package Simple_Performance_For_WordPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exposes GET/POST /spfw/v1/settings for the React admin app. Must load
 * unconditionally (REST requests are not admin context, so `rest_api_init`
 * never fires if this were only required inside an is_admin() branch).
 */
class SPFW_Rest_Settings {

	const NAMESPACE_ = 'spfw/v1';

	/**
	 * Register REST hooks.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the settings routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_,
			'/settings/restore-htaccess',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'restore_htaccess' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_,
			'/settings/scan-fonts',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'scan_fonts' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// CSP violation reports. The POST route is intentionally public —
		// browsers send violation reports unauthenticated — but its callback
		// stores nothing unless CSP is enabled, so the endpoint is effectively
		// closed whenever CSP is off. GET/DELETE are admin-only (view / clear
		// the collected log). OPTIONS is registered explicitly so CORS
		// preflights (which arrive when a CDN rewrites the report URI to a
		// different origin) are answered before WordPress can 404 them.
		register_rest_route(
			self::NAMESPACE_,
			'/csp-report',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'receive_csp_report' ),
					'permission_callback' => '__return_true',
				),
				array(
					// CORS preflight. The callback emits the right headers and
					// returns 204; the real payload arrives as a POST.
					'methods'             => 'OPTIONS',
					'callback'            => array( $this, 'receive_csp_report' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_csp_reports' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'clear_csp_reports' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'directive' => array(
							'type'     => 'string',
							'required' => false,
						),
						'origin'    => array(
							'type'     => 'string',
							'required' => false,
						),
					),
				),
			)
		);

		// Open / close the violation-collection window. A dedicated route
		// rather than a plain setting so the deadline is computed from server
		// time (the browser's clock may be minutes off, and a skewed deadline
		// either closes collection early or leaves it open too long).
		register_rest_route(
			self::NAMESPACE_,
			'/csp-report/collect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_csp_collection' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// Settings export / import (D2).
		register_rest_route(
			self::NAMESPACE_,
			'/settings/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_settings' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_,
			'/settings/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_settings' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// Configuration presets (D3).
		register_rest_route(
			self::NAMESPACE_,
			'/settings/presets',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_presets' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply_preset' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// CSP script hash scan (Phase E).
		register_rest_route(
			self::NAMESPACE_,
			'/settings/scan-script-hashes',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'scan_script_hashes' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// Database scan: count items matching each cleanup target.
		register_rest_route(
			self::NAMESPACE_,
			'/settings/database-scan',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'database_scan' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// Database optimize: run cleanup on the requested targets.
		register_rest_route(
			self::NAMESPACE_,
			'/settings/database-optimize',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'database_optimize' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// File integrity scan: on-demand scan of wp-content for PHP file
		// changes (added / modified / removed since last snapshot).
		register_rest_route(
			self::NAMESPACE_,
			'/settings/scan-files',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'scan_files' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// Mark as verified: accept the reviewed file changes for a scope into
		// the verified baseline. The signature proves the admin saw exactly
		// the set being accepted; a mismatch returns 409.
		register_rest_route(
			self::NAMESPACE_,
			'/settings/verify-files',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'verify_files' ),
				'permission_callback' => array( $this, 'check_permissions' ),
				'args'                => array(
					'signature' => array(
						'type'     => 'string',
						'required' => true,
					),
					'scope'     => array(
						'type'    => 'string',
						'default' => 'all',
					),
				),
			)
		);

		// .htaccess enforcement verification: probe whether the web server
		// actually applies the hardening rules (a file can be intact yet inert
		// on a vhost that does not honor .htaccess) and cache the verdict.
		register_rest_route(
			self::NAMESPACE_,
			'/settings/verify-htaccess',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'verify_htaccess' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// Delete a core-shipped file outright rather than blocking it. The only
		// option that needs no server cooperation, and therefore the only one
		// that works on a server this plugin cannot configure.
		register_rest_route(
			self::NAMESPACE_,
			'/settings/remove-file',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'remove_file' ),
				'permission_callback' => array( $this, 'check_permissions' ),
				'args'                => array(
					'file' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * POST callback: delete one core-shipped file and verify over HTTP that it
	 * is gone.
	 *
	 * The filename is checked against an allow-list inside
	 * SPFW_Module_Hardening::remove_file(), not merely sanitized here: a
	 * capability check plus a basename is not enough to make an arbitrary-path
	 * delete endpoint safe.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function remove_file( $request ) {
		$file = sanitize_file_name( (string) $request->get_param( 'file' ) );

		if ( ! SPFW_Module_Hardening::is_removable_file( $file ) ) {
			return new WP_REST_Response(
				array(
					'file'     => $file,
					'deleted'  => false,
					'verified' => false,
					'code'     => 0,
					'reason'   => 'not_removable',
				),
				400
			);
		}

		$result = SPFW_Module_Hardening::remove_file( $file );

		$response = $this->get_settings();
		$data     = $response->get_data();

		$data['removal'] = $result;
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Capability check shared by both routes.
	 *
	 * @return bool
	 */
	public function check_permissions() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET callback: current settings plus computed, read-only status
	 * fields the React app needs without a second round trip.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		$settings                             = SPFW_Settings::get();
		$settings['hardening_status']         = SPFW_Htaccess::status( 'plugins' );
		$settings['uploads_hardening_status'] = SPFW_Htaccess::status( 'uploads' );
		$settings['root_hardening_status']    = SPFW_Htaccess::status( 'root' );
		$settings['csp_default']              = SPFW_Module_Hardening::DEFAULT_CSP;
		$settings['csp_default_directives']   = SPFW_Module_Hardening::default_csp_directives();
		$settings['csp_reports']              = self::get_csp_reports();
		$settings['fonts_runtime']            = ( new SPFW_Module_Fonts() )->runtime_info();
		$settings['csp_report_stats']         = self::get_csp_report_stats();
		// Admin email for the file monitor placeholder (not stored in settings).
		$settings['admin_email']              = get_option( 'admin_email', '' );
		// The policy string as the front-end header will actually carry it
		// (including report-uri when collecting), so the admin can compare
		// directly against DevTools without guessing.
		$settings['csp_emitted_policy']       = SPFW_Module_Hardening::get_emitted_policy_preview();
		// The narrowed probe the browser evaluates for the duration of a window,
		// or '' when no probe is active. Shown separately from the saved policy
		// above so the admin can see both — the probe is what produces the log,
		// the saved policy is what enforces once the window closes.
		$settings['csp_discovery_policy'] = SPFW_Module_Hardening::get_discovery_policy_preview();
		$settings['csp_discovery_active'] = SPFW_Module_Hardening::discovery_active( SPFW_Settings::group( 'hardening' ) );
		// The header NAME that policy is sent under, and whether the visitor
		// population it reaches excludes logged-in users. Without both, the
		// admin cannot tell an enforcing policy from a report-only one, or
		// tell why they see no header in their own browser.
		$hardening_group                    = SPFW_Settings::group( 'hardening' );
		$settings['csp_emitted_header']     = SPFW_Module_Hardening::csp_header_name( $hardening_group );
		$settings['csp_excludes_logged_in'] = ! empty( $hardening_group['csp_exclude_logged_in'] );
		// Per-directive source-token cap, so the builder can warn as a directive
		// approaches it instead of the sanitizer silently truncating on save.
		$settings['csp_max_tokens'] = SPFW_Settings::CSP_MAX_TOKENS;
		// File monitor metadata for the Hardening tab UI. Read from the
		// dedicated snapshot option (never the shared settings option — see
		// SPFW_Module_Hardening::FILE_MONITOR_SNAPSHOT_OPTION) and injected
		// into both the top level and the hardening group, because the UI
		// reads the group copy while older code read the top level.
		$fm_state                                = self::file_monitor_state();
		$settings['file_monitor_last_scan']      = $fm_state['last_scan'];
		$settings['file_monitor_snapshot_count'] = $fm_state['snapshot_count'];

		if ( ! isset( $settings['hardening'] ) || ! is_array( $settings['hardening'] ) ) {
			$settings['hardening'] = array();
		}

		$settings['hardening']['file_monitor_last_scan']      = $fm_state['last_scan'];
		$settings['hardening']['file_monitor_snapshot_count'] = $fm_state['snapshot_count'];

		// What the last scan left for review, and who last verified, so the
		// tab shows outstanding changes without anyone running a scan.
		$settings['hardening']['file_monitor_pending']  = $fm_state['pending'];
		$settings['hardening']['file_monitor_verified'] = $fm_state['verified'];

		// Enforcement is a separate dimension from the integrity status() above:
		// status() proves a file is present and matches the hash we stored,
		// while these fields report whether the web server actually APPLIED the
		// rules, read from the cached probe (never re-probed on page load). A
		// file can be perfectly intact yet inert on a vhost that does not honor
		// .htaccess, which is the false-assurance case this now exposes.
		$enforcement = SPFW_Settings::value( 'hardening', 'htaccess_enforcement', array() );
		$enf         = self::derive_enforcement( $enforcement );

		$settings['hardening_enforcement']         = $enf['plugins'];
		$settings['uploads_hardening_enforcement'] = $enf['uploads'];
		$settings['root_hardening_enforcement']    = $enf['root'];
		$settings['htaccess_honored']              = $enf['honored'];
		$settings['htaccess_enforcement_time']     = isset( $enforcement['checked'] ) ? (int) $enforcement['checked'] : 0;
		$settings['htaccess_enforcement_targets']  = is_array( $enforcement ) && isset( $enforcement['targets'] ) ? $enforcement['targets'] : array();
		$settings['htaccess_whitelist_blocked']    = is_array( $enforcement ) && ! empty( $enforcement['whitelist_blocked'] );

		// Known direct-access PHP files that are installed but not whitelisted,
		// so the Hardening tab can warn before the admin discovers it as a 403
		// in the browser console.
		$settings['php_whitelist_suggestions'] = SPFW_Module_Hardening::whitelist_suggestions();

		// Known direct-access files the payload is allowing on its own, shown
		// so auto-allow is visible policy rather than a hidden hole.
		$settings['php_auto_allowed'] = SPFW_Htaccess::auto_allowed_paths();

		// True when the .htaccess files changed after the cached verdict above
		// was measured. On OpenLiteSpeed that also means the running server is
		// still applying the previous rules until a graceful restart. Retained
		// as the raw signal; config_staleness below is the interpreted form the
		// UI actually renders.
		$settings['htaccess_changed_since_probe'] = SPFW_Module_Hardening::htaccess_changed_since_probe();

		// What server is in front of PHP and what it honors. Everything else in
		// this block is downstream of it: which strategy owns each target, what
		// the snippet should say, and how long a config change takes to apply.
		$settings['server']               = SPFW_Server::info();
		$settings['hardening_strategies'] = SPFW_Hardening_Strategies::summary();
		$settings['hardening_snippet']    = SPFW_Hardening_Strategies::snippet();

		// The two staleness clocks, reported separately because they have
		// different remedies and different owners. Config staleness is rules on
		// disk versus rules the server is running; cache staleness is rendered
		// pages versus current behavior.
		$settings['config_staleness'] = SPFW_Module_Hardening::config_staleness();
		$settings['cache_staleness']  = SPFW_Module_Hardening::cache_staleness();

		// Core-shipped files that can be deleted outright instead of blocked —
		// the only option that works on a server this plugin cannot configure.
		$settings['removable_files'] = SPFW_Module_Hardening::removable_files();

		return new WP_REST_Response( $settings, 200 );
	}

	/**
	 * Derive per-card enforcement states from the cached probe result.
	 *
	 * The probe caches one shaped report (see
	 * SPFW_Module_Hardening::shape_enforcement_result()) keyed by canary
	 * target. The root card owns two canaries (sensitive_files and xmlrpc), so
	 * its verdict combines them the way the headline does. A canary that was not
	 * probed (its toggle is off, or the file is absent) contributes nothing, so
	 * that card reads 'unknown' rather than implying enforcement.
	 *
	 * @param array $enforcement Cached shaped report (may be empty).
	 * @return array{plugins:string,uploads:string,root:string,honored:string}
	 */
	private static function derive_enforcement( $enforcement ) {
		$states = array();

		if ( is_array( $enforcement ) && isset( $enforcement['targets'] ) && is_array( $enforcement['targets'] ) ) {
			foreach ( $enforcement['targets'] as $row ) {
				if ( is_array( $row ) && isset( $row['target'], $row['state'] ) ) {
					$states[ (string) $row['target'] ] = (string) $row['state'];
				}
			}
		}

		$honored = is_array( $enforcement ) && isset( $enforcement['htaccess_honored'] )
			? (string) $enforcement['htaccess_honored']
			: 'unknown';

		return array(
			'plugins' => isset( $states['plugins'] ) ? $states['plugins'] : 'unknown',
			'uploads' => self::combine_enforcement( $states, array( 'uploads', 'uploads_synthetic', 'uploads_user_ini' ) ),
			'root'    => self::combine_enforcement( $states, array( 'sensitive_files', 'xmlrpc' ) ),
			'honored' => $honored,
		);
	}

	/**
	 * Combine several canary states into one card verdict: any clear bypass
	 * wins, else any enforced, else unknown. Mirrors the headline derivation in
	 * shape_enforcement_result() so a card and the headline never disagree.
	 *
	 * @param array<string,string> $states Map of canary target => state.
	 * @param string[]             $keys   Canary targets belonging to one card.
	 * @return string 'enforced'|'not_enforced'|'broken'|'unknown'
	 */
	private static function combine_enforcement( $states, $keys ) {
		$any_enforced = false;

		foreach ( $keys as $key ) {
			if ( ! isset( $states[ $key ] ) ) {
				continue;
			}

			// A mechanism that is breaking the tree outranks everything else on
			// the card: it is neither enforcement nor a bypass, it is damage,
			// and it is the only state with an automatic remedy behind it.
			if ( 'broken' === $states[ $key ] ) {
				return 'broken';
			}

			if ( 'not_enforced' === $states[ $key ] ) {
				return 'not_enforced';
			}

			if ( 'enforced' === $states[ $key ] ) {
				$any_enforced = true;
			}
		}

		return $any_enforced ? 'enforced' : 'unknown';
	}

	/**
	 * POST callback: persist submitted settings (sanitized internally by
	 * SPFW_Settings::update(), which ignores unknown top-level keys such
	 * as the computed hardening_status echoed back by get_settings())
	 * and return the refreshed state.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function update_settings( $request ) {
		$params = $request->get_json_params();
		$before = SPFW_Settings::group( 'hardening' );

		SPFW_Settings::update( is_array( $params ) ? $params : array() );

		$this->maybe_open_enforcement_window( $before, SPFW_Settings::group( 'hardening' ) );
		$this->maybe_open_report_only_window( $before, SPFW_Settings::group( 'hardening' ) );

		// Many toggles alter cached front-end HTML (head links, favicon,
		// Google Maps, WooCommerce assets), so purge LiteSpeed Cache. Harmless
		// no-op when LSCache is not installed (no listeners on the action).
		do_action( 'litespeed_purge_all' );

		// Only stamp the cache clock when something was actually listening.
		// Firing an action into an empty room and recording it as a purge is
		// how a cache-stale site ends up reporting itself fresh — the exact
		// confusion the two clocks exist to prevent.
		if ( has_action( 'litespeed_purge_all' ) ) {
			SPFW_Module_Hardening::note_cache_purged();
		}

		return $this->get_settings();
	}

	/**
	 * How long a window stays open after the admin switches CSP to enforcing.
	 *
	 * Short on purpose. The point is not to run another survey — it is that the
	 * riskiest minutes in this feature's life are the ones just after a policy
	 * starts blocking things for real, and until now those minutes were the
	 * only ones with reporting switched off. A policy that breaks checkout went
	 * silent exactly when it started costing orders.
	 *
	 * @var int
	 */
	const CSP_ENFORCE_WINDOW = 2 * HOUR_IN_SECONDS;

	/**
	 * Open a short collection window when CSP goes from report-only to
	 * enforcing, so a policy that breaks something records what it broke.
	 *
	 * Never shortens or overwrites a window the admin already has open, and
	 * does nothing unless the transition actually happened on this save.
	 *
	 * @param array $before Hardening group before the save.
	 * @param array $after  Hardening group after the save.
	 */
	private function maybe_open_enforcement_window( array $before, array $after ) {
		$started_enforcing = ! empty( $before['csp_report_only'] ) && empty( $after['csp_report_only'] );

		if ( ! $started_enforcing || empty( $after['csp_enabled'] ) ) {
			return;
		}

		if ( SPFW_Module_Hardening::collection_open( $after ) ) {
			return;
		}

		$deadline = time() + self::CSP_ENFORCE_WINDOW;

		SPFW_Settings::update(
			array(
				'hardening' => array(
					'csp_collect_until' => $deadline,
				),
			)
		);

		wp_clear_scheduled_hook( SPFW_Module_Hardening::CSP_EXPIRE_CRON );
		wp_schedule_single_event( $deadline + MINUTE_IN_SECONDS, SPFW_Module_Hardening::CSP_EXPIRE_CRON );
	}

	/**
	 * How long a window stays open when report-only is switched on.
	 *
	 * A full day, not the seven the setting allows. Collection makes every
	 * response uncacheable for the length of the window (see csp_collect_nocache
	 * — a cache hit never runs PHP, so a cached copy can neither carry report-uri
	 * nor evaluate the sampling coin-flip per visitor), and that cost is the
	 * reason the window is time-boxed at all. A day is long enough to cover a
	 * working session of interactive paths — a login modal, a checkout step —
	 * and short enough that forgetting about it does not leave the site
	 * uncacheable.
	 *
	 * @var int
	 */
	const CSP_REPORT_ONLY_WINDOW = DAY_IN_SECONDS;

	/**
	 * Open a collection window when CSP is switched on in report-only mode.
	 *
	 * Report-only exists to be watched, and the most common way this feature
	 * appears to stop working is that the window was never opened (or lapsed):
	 * no window means no `report-uri`, which means the endpoint answers 403 and
	 * the log cannot fill — and an empty log is indistinguishable from a clean
	 * policy. Switching the builder on is the clearest possible signal that
	 * collection is wanted, so it starts one.
	 *
	 * Only on the transition, never on a later save: an admin who presses Stop
	 * collecting while staying in report-only must not have the window reopened
	 * behind their back on the next save. An already-open window is left alone
	 * rather than shortened.
	 *
	 * @param array $before Hardening group before the save.
	 * @param array $after  Hardening group after the save.
	 */
	private function maybe_open_report_only_window( array $before, array $after ) {
		if ( empty( $after['csp_enabled'] ) || empty( $after['csp_report_only'] ) ) {
			return;
		}

		$just_enabled   = empty( $before['csp_enabled'] );
		$just_reporting = empty( $before['csp_report_only'] );

		if ( ! $just_enabled && ! $just_reporting ) {
			return;
		}

		if ( SPFW_Module_Hardening::collection_open( $after ) ) {
			return;
		}

		$deadline = time() + self::CSP_REPORT_ONLY_WINDOW;

		SPFW_Settings::update(
			array(
				'hardening' => array(
					'csp_collect_until' => $deadline,
				),
			)
		);

		wp_clear_scheduled_hook( SPFW_Module_Hardening::CSP_EXPIRE_CRON );
		wp_schedule_single_event( $deadline + MINUTE_IN_SECONDS, SPFW_Module_Hardening::CSP_EXPIRE_CRON );
	}

	/**
	 * Resolve a requested restore target to one of the three known targets.
	 *
	 * Extracted from restore_htaccess() as a pure helper so the mapping can be
	 * unit-tested without touching the filesystem. Previously any non-'uploads'
	 * value was coerced to 'plugins', so the root card's Restore button
	 * silently rewrote the plugins file instead of the root marker block; the
	 * explicit mapping is the fix, and this pins it down.
	 *
	 * @param mixed $raw Requested target from the REST payload.
	 * @return string 'root', 'uploads', or 'plugins'.
	 */
	public static function resolve_restore_target( $raw ) {
		$req = is_scalar( $raw ) ? (string) $raw : '';

		if ( 'root' === $req ) {
			return 'root';
		}

		if ( 'uploads' === $req ) {
			return 'uploads';
		}

		return 'plugins';
	}

	/**
	 * POST callback: rewrite a hardening file (plugins, uploads, or root) and
	 * return the refreshed state (used by the Hardening tab's Restore
	 * button — no page reload needed). Surfaces a 500 when the write fails
	 * (e.g. the server has no direct filesystem write access) so the button
	 * shows an actionable error instead of a false success.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function restore_htaccess( $request ) {
		$params = $request->get_json_params();
		$target = self::resolve_restore_target( is_array( $params ) && isset( $params['target'] ) ? $params['target'] : '' );

		if ( ! SPFW_Htaccess::write( $target ) ) {
			return new WP_REST_Response(
				array(
					'message' => __( 'Could not write the hardening file. The web server may not have direct write access to this directory.', 'simple-performance-for-wordpress' ),
				),
				500
			);
		}

		// Re-arm the root safety self-check: a Restore rewrites the marker
		// block, and if the restored rules 500 this vhost the self-check rolls
		// them back automatically, exactly like a fresh enable.
		if ( 'root' === $target ) {
			update_option( 'spfw_root_htaccess_check', true );
		}

		return $this->get_settings();
	}

	/**
	 * POST callback: run the Google Fonts discovery/download scan and
	 * return the refreshed state plus a `scan_result` summary (families,
	 * file count, and a human-readable message) so the React tab can show a
	 * "no fonts found" state without a second round trip.
	 *
	 * @return WP_REST_Response
	 */
	public function scan_fonts() {
		$result = ( new SPFW_Module_Fonts() )->scan();

		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array( 'message' => $result->get_error_message() ), 500 );
		}

		$response                = $this->get_settings();
		$data                    = $response->get_data();
		$data['scan_result']     = $result;
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Transient key and limits for the collected violation log.
	 */
	const CSP_REPORTS_KEY = 'spfw_csp_reports';
	const CSP_REPORTS_MAX = 100;
	const CSP_REPORTS_TTL = 604800; // 7 days.

	/**
	 * Largest body we will parse. Generous enough for a batched Reporting API
	 * payload (the old 8 KB cap silently discarded whole batches), still
	 * bounded so the endpoint can't be used to make us parse megabytes.
	 */
	const CSP_BODY_MAX = 32768;

	/**
	 * Minimum seconds between persisted count updates. Repeat sightings of a
	 * violation we already know about are worth very little — the admin needs
	 * to know *that* it happens, not the exact number — so bumping a counter is
	 * not worth an option write per request. A newly-seen violation always
	 * writes immediately; everything else coalesces into this interval, which
	 * caps writes at ~12/minute regardless of how hard the endpoint is driven.
	 *
	 * Counts are therefore a lower bound ("recorded occurrences"), not an exact
	 * tally. They were never exact anyway: the previous unlocked
	 * read-modify-write lost over half its increments under concurrency.
	 */
	const CSP_WRITE_INTERVAL = 5;

	/**
	 * Default ceiling on how many *new* (directive, origin) pairs may enter the
	 * log per minute. The endpoint is unauthenticated by necessity — browsers
	 * cannot authenticate a violation report — so without this an anonymous
	 * flood of invented origins evicts the entire real log in one burst and
	 * replaces it with attacker-chosen entries. Admins on tracker-heavy sites
	 * may raise this via the `csp_rate_limit` setting (capped at 60).
	 */
	const CSP_NEW_PER_MINUTE_DEFAULT = 10;

	/**
	 * Object-cache key used to serialize read-modify-write of the log.
	 */
	const CSP_LOCK_KEY   = 'spfw_csp_lock';
	const CSP_LOCK_GROUP = 'spfw';

	/**
	 * Public POST callback: ingest a browser CSP violation report.
	 *
	 * Open only while CSP is enabled AND the admin has an explicit collection
	 * window open (see SPFW_Module_Hardening::collection_open()); otherwise it
	 * answers 403 before doing any work. Accepts both the legacy
	 * `application/csp-report` body and the modern Reporting API
	 * `application/reports+json` batch, caps the body size, dedupes into a
	 * bounded transient, and always answers 204 (browsers ignore the response).
	 *
	 * Everything here runs on unauthenticated input on a public endpoint, so it
	 * is deliberately cheap and bounded: no write at all outside the window, at
	 * most one write per CSP_WRITE_INTERVAL for repeat violations, and a
	 * per-minute ceiling on new entries.
	 *
	 * Sends explicit no-store headers so CDNs (QUIC.cloud, Cloudflare) and
	 * page-cache plugins never cache the 204/403 response — a cached 403 from
	 * a moment when collection was closed would silently swallow all subsequent
	 * reports until the CDN cache expires.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function receive_csp_report( $request ) {
		// Prevent CDN / page-cache from caching this endpoint's response.
		if ( ! headers_sent() ) {
			foreach ( self::cors_headers() as $header ) {
				header( $header );
			}
		}

		// Respond to CORS preflight immediately.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'OPTIONS' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			return new WP_REST_Response( null, 204 );
		}

		$h = SPFW_Settings::group( 'hardening' );

		// Fully closed unless CSP is on and a collection window is open. Bail
		// before touching the body so a closed endpoint costs nothing beyond
		// the settings read WordPress has already cached.
		if ( empty( $h['csp_enabled'] ) || ! SPFW_Module_Hardening::collection_open( $h ) ) {
			return new WP_REST_Response( null, 403 );
		}

		$body = $request->get_body();

		// Ignore anything implausible for a violation report rather than error.
		if ( ! is_string( $body ) || '' === $body || strlen( $body ) > self::CSP_BODY_MAX ) {
			return new WP_REST_Response( null, 204 );
		}

		$data = json_decode( $body, true );

		if ( is_array( $data ) ) {
			$violations = self::extract_violations( $data );

			if ( ! empty( $violations ) ) {
				self::store_violations( $violations, $h );
			}
		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Fixed response headers for the public CSP report endpoint.
	 *
	 * A literal wildcard is used instead of reflecting the request's Origin
	 * header: this unauthenticated endpoint returns no body and sends no
	 * credentials, so browsers need no origin-specific approval. Reflecting
	 * arbitrary Origin input into response headers is unsafe and unnecessary.
	 *
	 * @return string[]
	 */
	private static function cors_headers() {
		return array(
			'Cache-Control: no-store, no-cache, must-revalidate, max-age=0',
			'Pragma: no-cache',
			'X-Robots-Tag: noindex, noarchive',
			'Access-Control-Allow-Origin: *',
			'Access-Control-Allow-Methods: POST, OPTIONS',
			'Access-Control-Allow-Headers: Content-Type',
		);
	}

	/**
	 * POST callback: open or close the violation-collection window.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function set_csp_collection( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();

		$stop  = isset( $params['action'] ) && 'stop' === $params['action'];
		$hours = isset( $params['hours'] ) ? absint( $params['hours'] ) : 24;
		$hours = min( 168, max( 1, $hours ) );

		$deadline = $stop ? 0 : time() + ( $hours * HOUR_IN_SECONDS );

		SPFW_Settings::update(
			array(
				'hardening' => array(
					'csp_collect_until' => $deadline,
				),
			)
		);

		// Closing the window is an event, not just a timestamp going stale:
		// pages cached while it was open carry report-uri in their stored
		// headers and keep asking browsers to POST to an endpoint that has
		// since closed. Schedule the close so it purges the cache at the
		// deadline. The minute of slack keeps the event from firing on the
		// exact second the window is still nominally open.
		wp_clear_scheduled_hook( SPFW_Module_Hardening::CSP_EXPIRE_CRON );

		if ( $deadline > 0 ) {
			wp_schedule_single_event( $deadline + MINUTE_IN_SECONDS, SPFW_Module_Hardening::CSP_EXPIRE_CRON );
		}

		// The reporting directive lives in a response header, which full-page
		// caches store alongside the body — without a purge, cached pages would
		// keep advertising (or keep omitting) report-uri for the cache TTL.
		do_action( 'litespeed_purge_all' );

		return $this->get_settings();
	}

	/**
	 * Admin GET callback: the aggregated violation log.
	 *
	 * @return WP_REST_Response
	 */
	public function list_csp_reports() {
		return new WP_REST_Response(
			array(
				'csp_reports'      => self::get_csp_reports(),
				'csp_report_stats' => self::get_csp_report_stats(),
			),
			200
		);
	}

	/**
	 * Admin DELETE callback: clear the collected violation log, or drop a
	 * single entry when a directive/origin pair is supplied (used by the
	 * admin's "Allow" action, which has just written that origin into the
	 * policy and so no longer needs it listed as outstanding).
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function clear_csp_reports( $request ) {
		$directive = (string) $request->get_param( 'directive' );
		$origin    = (string) $request->get_param( 'origin' );

		if ( '' === $directive || '' === $origin ) {
			delete_transient( self::CSP_REPORTS_KEY );

			return new WP_REST_Response( array( 'csp_reports' => array() ), 200 );
		}

		$held  = self::acquire_lock();
		$store = self::read_store();

		unset( $store['items'][ $directive . '|' . $origin ] );

		self::write_store( $store );
		self::release_lock( $held );

		return new WP_REST_Response( array( 'csp_reports' => self::get_csp_reports() ), 200 );
	}

	/**
	 * Read the aggregated violation log, most frequent first.
	 *
	 * Ordered by count (then recency) rather than recency alone so the entries
	 * that matter most sit at the top, and so the order matches the eviction
	 * policy — what the admin sees first is what survives longest.
	 *
	 * @return array[]
	 */
	public static function get_csp_reports() {
		$items = array_values( self::read_store()['items'] );

		usort(
			$items,
			static function ( $a, $b ) {
				$a_count = isset( $a['count'] ) ? (int) $a['count'] : 0;
				$b_count = isset( $b['count'] ) ? (int) $b['count'] : 0;

				if ( $a_count !== $b_count ) {
					return $b_count <=> $a_count;
				}

				return ( isset( $b['last_seen'] ) ? $b['last_seen'] : 0 ) <=> ( isset( $a['last_seen'] ) ? $a['last_seen'] : 0 );
			}
		);

		return $items;
	}

	/**
	 * Collection state for the admin card: enough to tell "collection is off"
	 * from "collection is on but nothing is arriving" without guessing.
	 *
	 * Returns extra diagnostic fields so the admin can see exactly why reports
	 * may not be arriving (wrong report URI, sampling too low, log full, etc.).
	 *
	 * @return array
	 */
	public static function get_csp_report_stats() {
		$h     = SPFW_Settings::group( 'hardening' );
		$store = self::read_store();

		$recorded = 0;
		foreach ( $store['items'] as $entry ) {
			$recorded += isset( $entry['count'] ) ? (int) $entry['count'] : 0;
		}

		$last_write = (int) $store['meta']['last_write'];
		$now        = time();

		// Build the report_uri the same way add_csp_header() does so the admin
		// can compare it to the header value shown in DevTools.
		$report_uri = SPFW_Module_Hardening::collection_open( $h )
			? SPFW_Module_Hardening::csp_report_url_public()
			: '';

		return array(
			'collecting'      => SPFW_Module_Hardening::collection_open( $h ),
			'collect_until'   => isset( $h['csp_collect_until'] ) ? (int) $h['csp_collect_until'] : 0,
			'now'             => $now,
			'entries'         => count( $store['items'] ),
			'recorded'        => $recorded,
			'last_report'     => $last_write,
			'last_report_age' => $last_write > 0 ? max( 0, $now - $last_write ) : -1,
			'dropped'         => (int) $store['meta']['dropped'],
			'full'            => count( $store['items'] ) >= self::CSP_REPORTS_MAX,
			'report_uri'      => $report_uri,
			'sampling'        => isset( $h['csp_collect_sample'] ) ? (int) $h['csp_collect_sample'] : 100,
			'rate_limit'      => isset( $h['csp_rate_limit'] ) ? (int) $h['csp_rate_limit'] : self::CSP_NEW_PER_MINUTE_DEFAULT,
			// Whether the admin reading this screen is inside the population
			// the policy reaches. Without it, "no reports" is unreadable: it
			// could mean the policy is clean or that the only person testing it
			// was never sent a header.
			'admin_included'  => SPFW_Module_Hardening::admin_self_test_active( $h ),
			// Which page types this window has actually served a reporting
			// policy to. An empty log across 2 of 11 page types is a different
			// statement from an empty log across all 11, and only one of them
			// is evidence.
			'coverage'        => SPFW_Module_Hardening::collection_coverage(),
		);
	}

	/**
	 * Default metadata envelope stored alongside the violation entries.
	 *
	 * @return array
	 */
	private static function default_meta() {
		return array(
			'last_write' => 0,
			'minute'     => 0,
			'new_keys'   => 0,
			'dropped'    => 0,
		);
	}

	/**
	 * Read the violation log as a { items, meta } envelope.
	 *
	 * Transparently upgrades the pre-2.1.0 shape, which stored the entry map
	 * directly with no envelope. Entry keys are always "directive|origin", so a
	 * legacy map can never contain an 'items' key — the shape test is safe.
	 *
	 * @return array
	 */
	private static function read_store() {
		$raw = get_transient( self::CSP_REPORTS_KEY );

		if ( ! is_array( $raw ) ) {
			return array(
				'items' => array(),
				'meta'  => self::default_meta(),
			);
		}

		if ( ! isset( $raw['items'] ) || ! is_array( $raw['items'] ) ) {
			return array(
				'items' => $raw,
				'meta'  => self::default_meta(),
			);
		}

		return array(
			'items' => $raw['items'],
			'meta'  => isset( $raw['meta'] ) && is_array( $raw['meta'] )
				? array_merge( self::default_meta(), $raw['meta'] )
				: self::default_meta(),
		);
	}

	/**
	 * Persist the violation log envelope.
	 *
	 * @param array $store { items, meta } envelope.
	 */
	private static function write_store( array $store ) {
		$store['meta']['last_write'] = time();

		set_transient( self::CSP_REPORTS_KEY, $store, self::CSP_REPORTS_TTL );
	}

	/**
	 * Take a short lock around the log's read-modify-write.
	 *
	 * Without this, concurrent reports each read the same log, apply their own
	 * increment, and write it back — so all but one increment is discarded. A
	 * 150-request burst against the unlocked version recorded 70.
	 *
	 * wp_cache_add() is atomic against a persistent object cache (Redis /
	 * Memcached / LSMCD), which is what the busy sites this protects are
	 * running. With only the default in-memory cache there is nothing shared to
	 * contend on and this degrades to a no-op — no worse than before, and the
	 * write-coalescing above still bounds the damage. Never blocks the response
	 * for long: a handful of short spins, then proceed regardless.
	 *
	 * @return bool Whether the lock is held (and so must be released).
	 */
	private static function acquire_lock() {
		for ( $i = 0; $i < 5; $i++ ) {
			if ( wp_cache_add( self::CSP_LOCK_KEY, 1, self::CSP_LOCK_GROUP, 10 ) ) {
				return true;
			}

			usleep( 5000 );
		}

		return false;
	}

	/**
	 * Release the lock taken by acquire_lock().
	 *
	 * @param bool $held Whether the lock was actually acquired.
	 */
	private static function release_lock( $held ) {
		if ( $held ) {
			wp_cache_delete( self::CSP_LOCK_KEY, self::CSP_LOCK_GROUP );
		}
	}

	/**
	 * Normalize one or many CSP violation reports (legacy or Reporting API
	 * shape) into a flat list of {directive, blocked_uri, document_uri}.
	 *
	 * @param array $data Decoded JSON body.
	 * @return array[]
	 */
	private static function extract_violations( array $data ) {
		$out = array();

		// Legacy application/csp-report: { "csp-report": { ... } }.
		if ( isset( $data['csp-report'] ) && is_array( $data['csp-report'] ) ) {
			$r     = $data['csp-report'];
			$out[] = array(
				'directive'    => isset( $r['effective-directive'] ) ? $r['effective-directive'] : ( isset( $r['violated-directive'] ) ? $r['violated-directive'] : '' ),
				'blocked_uri'  => isset( $r['blocked-uri'] ) ? $r['blocked-uri'] : '',
				'document_uri' => isset( $r['document-uri'] ) ? $r['document-uri'] : '',
			);
		}

		// Modern application/reports+json: [ { "type":"csp-violation", "body": {...} }, ... ].
		if ( isset( $data[0] ) && is_array( $data[0] ) ) {
			foreach ( $data as $report ) {
				if ( ! is_array( $report ) ) {
					continue;
				}

				if ( isset( $report['type'] ) && 'csp-violation' !== $report['type'] ) {
					continue;
				}

				$b = isset( $report['body'] ) && is_array( $report['body'] ) ? $report['body'] : array();

				$out[] = array(
					'directive'    => isset( $b['effectiveDirective'] ) ? $b['effectiveDirective'] : ( isset( $b['effective-directive'] ) ? $b['effective-directive'] : '' ),
					'blocked_uri'  => isset( $b['blockedURL'] ) ? $b['blockedURL'] : ( isset( $b['blocked-uri'] ) ? $b['blocked-uri'] : '' ),
					'document_uri' => isset( $b['documentURL'] ) ? $b['documentURL'] : ( isset( $b['document-uri'] ) ? $b['document-uri'] : '' ),
				);
			}
		}

		return $out;
	}

	/**
	 * Merge violations into the bounded transient, deduping by
	 * (directive, blocked-origin) and bumping counts instead of appending.
	 *
	 * Runs under a lock (see acquire_lock()) and only persists when it has
	 * something worth persisting: a violation the admin has not seen before, or
	 * a repeat sighting once the coalescing interval has elapsed.
	 *
	 * @param array[] $violations Normalized violations.
	 * @param array   $h          Hardening settings group.
	 */
	private static function store_violations( array $violations, array $h ) {
		$held  = self::acquire_lock();
		$store = self::read_store();
		$items = $store['items'];
		$meta  = $store['meta'];

		$now    = time();
		$minute = (int) floor( $now / 60 );

		// New rate-limit bucket.
		if ( (int) $meta['minute'] !== $minute ) {
			$meta['minute']   = $minute;
			$meta['new_keys'] = 0;
		}

		$has_new = false;

		foreach ( $violations as $v ) {
			$directive = self::normalize_directive( $v['directive'] );

			if ( '' === $directive ) {
				continue;
			}

			$blocked = sanitize_text_field( (string) $v['blocked_uri'] );
			$blocked = '' === $blocked ? 'inline' : substr( $blocked, 0, 200 );
			$origin  = self::blocked_origin( $blocked );
			$key     = $directive . '|' . $origin;

			if ( isset( $items[ $key ] ) ) {
				$items[ $key ]['count']     = (int) $items[ $key ]['count'] + 1;
				$items[ $key ]['last_seen'] = $now;
				continue;
			}

			// Already permitted by the live policy: a stale report from a page
			// the visitor had cached (or from before the admin pressed Allow).
			// Re-listing it would put an entry the admin has already actioned
			// straight back into their outstanding list.
			if ( self::origin_already_allowed( $h, $directive, $origin ) ) {
				continue;
			}

			// Bound how fast unauthenticated input can introduce new entries,
			// so a flood of invented origins cannot evict the real log. The admin
			// may raise the ceiling for tracker-heavy sites via csp_rate_limit.
			$rate_limit = isset( $h['csp_rate_limit'] ) ? (int) $h['csp_rate_limit'] : self::CSP_NEW_PER_MINUTE_DEFAULT;
			if ( $meta['new_keys'] >= $rate_limit ) {
				++$meta['dropped'];
				continue;
			}

			if ( count( $items ) >= self::CSP_REPORTS_MAX ) {
				self::evict_one( $items );
			}

			$items[ $key ] = array(
				'directive'      => $directive,
				'blocked_uri'    => $blocked,
				'blocked_origin' => $origin,
				'document_uri'   => substr( sanitize_text_field( (string) $v['document_uri'] ), 0, 200 ),
				'count'          => 1,
				'first_seen'     => $now,
				'last_seen'      => $now,
			);

			++$meta['new_keys'];
			$has_new = true;
		}

		// Coalesce repeat sightings: a counter bump is not worth an option
		// write on every request from every visitor.
		if ( $has_new || ( $now - (int) $meta['last_write'] ) >= self::CSP_WRITE_INTERVAL ) {
			self::write_store(
				array(
					'items' => $items,
					'meta'  => $meta,
				)
			);
		}

		self::release_lock( $held );
	}

	/**
	 * Drop one entry to make room, choosing the least-reported one (oldest
	 * sighting breaks ties).
	 *
	 * Deliberately not "least recently seen": that let a burst of one-off
	 * reports push out the established, high-count violations the admin
	 * actually needs to act on — which is exactly what an anonymous flood of
	 * invented origins produces.
	 *
	 * @param array $items Entry map, modified in place.
	 */
	private static function evict_one( array &$items ) {
		$victim_key   = null;
		$victim_count = PHP_INT_MAX;
		$victim_seen  = PHP_INT_MAX;

		foreach ( $items as $k => $entry ) {
			$count = isset( $entry['count'] ) ? (int) $entry['count'] : 0;
			$seen  = isset( $entry['last_seen'] ) ? (int) $entry['last_seen'] : 0;

			if ( $count < $victim_count || ( $count === $victim_count && $seen < $victim_seen ) ) {
				$victim_key   = $k;
				$victim_count = $count;
				$victim_seen  = $seen;
			}
		}

		if ( null !== $victim_key ) {
			unset( $items[ $victim_key ] );
		}
	}

	/**
	 * Keyword blocked-uri values mapped to the CSP source token that permits
	 * them. Mirrors KEYWORD_TOKENS in CspPolicyCard.jsx — the admin's "Allow"
	 * writes the token, this reads it back.
	 *
	 * @var array<string,string>
	 */
	const KEYWORD_TOKENS = array(
		'inline'      => "'unsafe-inline'",
		'eval'        => "'unsafe-eval'",
		'data'        => 'data:',
		'blob'        => 'blob:',
		'filesystem'  => 'filesystem:',
		'mediastream' => 'mediastream:',
	);

	/**
	 * Whether the live policy already permits this origin for this directive.
	 *
	 * Builder mode only: in raw-policy mode there is no structured directive
	 * map to consult, and parsing the hand-written string on every report would
	 * put real work back on the public path we are trying to keep cheap.
	 *
	 * Checks are performed in this order:
	 *  1. Keyword token mapping (inline → 'unsafe-inline', etc.).
	 *  2. Exact match against stored tokens.
	 *  3. Host-token normalization — https://example.com stored token covers a
	 *     reported origin of https://example.com, and a bare example.com token
	 *     covers the same. Wildcard hosts cover their subdomains.
	 *  4. Fallback to default-src when the directive has no explicit tokens.
	 *
	 * Deliberately NOT a scheme-source check. A bare `https:` permits every
	 * origin on that scheme without naming one, so it is a pre-existing blanket
	 * default rather than something the admin decided — and treating it as an
	 * answer lets it silence the entire log: every report for an https origin
	 * under any directive holding `https:` was dropped as "already allowed",
	 * including hosts the policy had never heard of. That left the log empty for
	 * exactly the third-party origins — payment SDKs, analytics, fonts — the
	 * builder exists to discover. A genuine violation under a scheme source can
	 * only be a non-matching scheme (an http:// script on an https:// policy),
	 * which this check never suppressed anyway. What the suppression is for is a
	 * stale report from a page the visitor had cached before the admin pressed
	 * Allow — and Allow writes an exact host or a keyword, both of which still
	 * match.
	 *
	 * @param array  $h         Hardening settings group.
	 * @param string $directive Normalized directive name.
	 * @param string $origin    Blocked origin or keyword (scheme://host or bare word).
	 * @return bool
	 */
	private static function origin_already_allowed( array $h, $directive, $origin ) {
		if ( isset( $h['csp_mode'] ) && 'custom' === $h['csp_mode'] ) {
			return false;
		}

		$all_directives = isset( $h['csp_directives'] ) && is_array( $h['csp_directives'] ) ? $h['csp_directives'] : array();

		// Collect the token lists to check: the specific directive first, then
		// fall back to default-src if the directive has no explicit tokens.
		$candidates = array();

		if ( isset( $all_directives[ $directive ] ) && is_array( $all_directives[ $directive ] ) && ! empty( $all_directives[ $directive ] ) ) {
			$candidates[] = $all_directives[ $directive ];
		} elseif ( isset( $all_directives['default-src'] ) && is_array( $all_directives['default-src'] ) ) {
			// No explicit directive — browsers fall back to default-src.
			$candidates[] = $all_directives['default-src'];
		}

		if ( empty( $candidates ) ) {
			return false;
		}

		// Keyword mapping (inline, eval, data, blob, …).
		if ( isset( self::KEYWORD_TOKENS[ $origin ] ) ) {
			$keyword_token = self::KEYWORD_TOKENS[ $origin ];
			foreach ( $candidates as $tokens ) {
				if ( in_array( $keyword_token, $tokens, true ) ) {
					return true;
				}
			}
			return false;
		}

		// Determine the host from the reported origin so host tokens can be
		// compared. The scheme is deliberately not used: see the note above on
		// why a scheme-source must never suppress a report.
		$origin_parts = wp_parse_url( $origin );
		$origin_host  = isset( $origin_parts['host'] ) ? strtolower( $origin_parts['host'] ) : strtolower( $origin );

		foreach ( $candidates as $tokens ) {
			foreach ( $tokens as $token ) {
				$token = (string) $token;

				// Exact match.
				if ( $token === $origin ) {
					return true;
				}

				// Host-source normalization: both stored token and reported origin may
				// or may not include a scheme. Normalize both to bare host for
				// comparison.
				if ( '' !== $origin_host ) {
					$token_parts = wp_parse_url( $token );

					// Both wildcard shapes are in use: a bare '*.example.com' and
					// the scheme-prefixed 'https://*.example.com' the bundle
					// catalog ships. wp_parse_url() keeps the '*.' in the host for
					// the second shape, so the shape has to be recorded before the
					// prefix is stripped below — testing the raw token for a
					// leading '*.' missed every scheme-prefixed wildcard, and a
					// violation for a host the policy already allowed kept
					// offering to allow it again.
					$is_wildcard = 0 === strpos( $token, '*.' ) || false !== strpos( $token, '://*.' );
					$token_host  = isset( $token_parts['host'] ) ? strtolower( $token_parts['host'] ) : '';

					if ( '' === $token_host ) {
						// Token has no recognized URL structure — treat as a bare
						// host or wildcard pattern (strip leading *.).
						$token_host = strtolower( ltrim( $token, '*.' ) );
					}

					if ( '' !== $token_host ) {
						// Exact bare-host match.
						if ( $token_host === $origin_host ) {
							return true;
						}

						// Wildcard subdomain: *.example.com covers sub.example.com.
						if ( $is_wildcard ) {
							$wildcard_base = ltrim( $token_host, '*.' );
							if ( $origin_host === $wildcard_base ||
								substr( $origin_host, -( strlen( $wildcard_base ) + 1 ) ) === '.' . $wildcard_base ) {
								return true;
							}
						}
					}
				}
			}
		}

		return false;
	}

	/**
	 * Effective-directive fallback aliases: browsers report the most specific
	 * directive that actually blocked the resource (e.g. `script-src-elem` for
	 * an inline/external <script> tag), which falls back to the coarser
	 * directive the builder exposes as a row. Collapsed here so violations
	 * group under — and "Allow" writes to — the directive the policy actually
	 * emits, instead of being orphaned into the "other" bucket.
	 *
	 * @var array<string,string>
	 */
	const DIRECTIVE_ALIASES = array(
		'script-src-elem' => 'script-src',
		'script-src-attr' => 'script-src',
		'style-src-elem'  => 'style-src',
		'style-src-attr'  => 'style-src',
	);

	/**
	 * Reduce a reported directive to its bare name (browsers sometimes send
	 * "script-src https://x" as violated-directive), then collapse a granular
	 * effective-directive fallback (script-src-elem, etc.) to its base directive.
	 *
	 * @param string $directive Raw directive value.
	 * @return string
	 */
	private static function normalize_directive( $directive ) {
		$directive = strtolower( trim( (string) $directive ) );
		$directive = preg_split( '/\s+/', $directive )[0];

		if ( ! preg_match( '/^[a-z-]{1,40}$/', $directive ) ) {
			return '';
		}

		return isset( self::DIRECTIVE_ALIASES[ $directive ] ) ? self::DIRECTIVE_ALIASES[ $directive ] : $directive;
	}

	/**
	 * The origin (scheme://host) of a blocked URI, used as the dedup key and as
	 * the value the admin's "Allow" action adds to a directive. Keyword blocks
	 * ('inline', 'eval', 'data') have no host and are returned as-is.
	 *
	 * @param string $uri Blocked URI or keyword.
	 * @return string
	 */
	private static function blocked_origin( $uri ) {
		$uri   = (string) $uri;
		$parts = wp_parse_url( $uri );

		if ( ! empty( $parts['host'] ) ) {
			$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '';
			return $scheme . $parts['host'];
		}

		return substr( $uri, 0, 60 );
	}

	/**
	 * GET callback: export settings as a portable JSON payload. Strips
	 * volatile keys (integrity hashes, font scan cache, version) that are
	 * site-specific and would corrupt another install's state detection.
	 *
	 * @return WP_REST_Response
	 */
	public function export_settings() {
		$settings = SPFW_Settings::get();

		// Strip volatile / site-specific keys.
		unset( $settings['version'] );
		unset( $settings['hardening']['htaccess_hash'] );
		unset( $settings['hardening']['uploads_htaccess_hash'] );
		unset( $settings['hardening']['root_htaccess_hash'] );
		unset( $settings['hardening']['htaccess_enforcement'] );
		// The `.user.ini` strategy's hashes and clocks are as site-specific as
		// the .htaccess ones: importing them would hand another install the
		// integrity fingerprint of files it does not have, and a "written at"
		// timestamp for a write that never happened there.
		unset( $settings['hardening']['user_ini_hash'] );
		unset( $settings['hardening']['user_ini_guard_hash'] );
		unset( $settings['hardening']['user_ini_canary_hash'] );
		unset( $settings['hardening']['user_ini_written'] );
		unset( $settings['hardening']['output_changed'] );
		unset( $settings['hardening']['cache_purged'] );
		unset( $settings['hardening']['file_monitor_snapshot'] );
		unset( $settings['hardening']['file_monitor_last_scan'] );
		unset( $settings['hardening']['file_monitor_pending'] );
		unset( $settings['hardening']['file_monitor_verified'] );
		unset( $settings['fonts']['discovered'] );
		unset( $settings['fonts']['last_scan'] );
		unset( $settings['fonts']['needs_rescan'] );

		return new WP_REST_Response(
			array(
				'plugin'   => 'simple-performance-for-wordpress',
				'exported' => gmdate( 'c' ),
				'site'     => home_url( '/' ),
				'settings' => $settings,
			),
			200
		);
	}

	/**
	 * POST callback: import a settings payload. Runs the incoming settings
	 * through SPFW_Settings::sanitize() (which strips unknown keys and
	 * clamps values) and re-derives integrity hashes locally so a foreign
	 * export never corrupts this site's .htaccess status detection.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_settings( $request ) {
		$params = $request->get_json_params();

		if ( ! is_array( $params ) || empty( $params['settings'] ) || ! is_array( $params['settings'] ) ) {
			return new WP_Error(
				'spfw_invalid_import',
				__( 'Invalid import payload. Expected a JSON object with a "settings" key.', 'simple-performance-for-wordpress' ),
				array( 'status' => 400 )
			);
		}

		$incoming = $params['settings'];

		// Never import volatile keys — they are site-specific.
		unset( $incoming['version'] );
		unset( $incoming['hardening']['htaccess_hash'] );
		unset( $incoming['hardening']['uploads_htaccess_hash'] );
		unset( $incoming['hardening']['root_htaccess_hash'] );
		unset( $incoming['hardening']['htaccess_enforcement'] );
		unset( $incoming['hardening']['user_ini_hash'] );
		unset( $incoming['hardening']['user_ini_guard_hash'] );
		unset( $incoming['hardening']['user_ini_canary_hash'] );
		unset( $incoming['hardening']['user_ini_written'] );
		unset( $incoming['hardening']['output_changed'] );
		unset( $incoming['hardening']['cache_purged'] );
		unset( $incoming['hardening']['file_monitor_snapshot'] );
		unset( $incoming['hardening']['file_monitor_last_scan'] );
		unset( $incoming['hardening']['file_monitor_pending'] );
		unset( $incoming['hardening']['file_monitor_verified'] );
		unset( $incoming['fonts']['discovered'] );
		unset( $incoming['fonts']['last_scan'] );
		unset( $incoming['fonts']['needs_rescan'] );

		SPFW_Settings::update( $incoming );

		// Re-derive integrity hashes for any enabled target so the status
		// detection reflects this site's actual files. Routed through the
		// strategy layer because the exporting site and the importing site need
		// not run the same server: a configuration exported from Apache and
		// imported onto nginx should install what nginx can use, not the
		// .htaccess files the toggles were originally realised as.
		$h = SPFW_Settings::group( 'hardening' );

		if ( ! empty( $h['plugins_htaccess'] ) ) {
			SPFW_Hardening_Strategies::apply( 'plugins' );
		}

		if ( ! empty( $h['uploads_htaccess'] ) ) {
			SPFW_Hardening_Strategies::apply( 'uploads' );
		}

		// Root marker block: re-sync for parity when either root toggle is on.
		// The import stripped any foreign root hash, so rewrite the block to
		// match this site's toggles and re-arm the safety self-check.
		if ( ! empty( $h['protect_sensitive_files'] ) || ! empty( $h['block_xmlrpc_file'] ) ) {
			SPFW_Hardening_Strategies::apply( 'root' );
			update_option( 'spfw_root_htaccess_check', true );
		}

		do_action( 'litespeed_purge_all' );

		return $this->get_settings();
	}

	/**
	 * GET callback: list available configuration presets with a summary
	 * of what each one enables.
	 *
	 * @return WP_REST_Response
	 */
	public function list_presets() {
		return new WP_REST_Response(
			array(
				'presets' => SPFW_Settings::get_presets(),
			),
			200
		);
	}

	/**
	 * POST callback: apply a named configuration preset. Runs through the
	 * normal SPFW_Settings::update() path so all sanitization, LSCache
	 * purging, and .htaccess sync fire unchanged.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply_preset( $request ) {
		$params = $request->get_json_params();
		$name   = is_array( $params ) && isset( $params['preset'] ) ? sanitize_text_field( $params['preset'] ) : '';

		$presets = SPFW_Settings::get_presets();

		if ( ! isset( $presets[ $name ] ) ) {
			return new WP_Error(
				'spfw_invalid_preset',
				__( 'Unknown preset name.', 'simple-performance-for-wordpress' ),
				array( 'status' => 400 )
			);
		}

		SPFW_Settings::update( $presets[ $name ]['settings'] );

		do_action( 'litespeed_purge_all' );

		return $this->get_settings();
	}

	/**
	 * Script `type` values a browser actually executes. Anything else in a
	 * `<script>` tag is data the page reads back (JSON-LD for search engines,
	 * `text/template` for a JS templating library, `application/json` for a
	 * block editor payload) and is never subject to script-src, so hashing it
	 * only bloats the header.
	 *
	 * An absent or empty `type` means classic JavaScript, which is why '' is
	 * in the list.
	 *
	 * @var string[]
	 */
	const EXECUTABLE_SCRIPT_TYPES = array(
		'',
		'module',
		'text/javascript',
		'application/javascript',
		'text/ecmascript',
		'application/ecmascript',
		'text/jscript',
	);

	/**
	 * Ceiling on how many inline-script hashes may be collected.
	 *
	 * Every hash is 51 bytes in the header and the header is sent on every
	 * response. A theme that emits a per-post inline script would otherwise
	 * grow the policy without bound until a proxy rejects the response for
	 * oversized headers — a failure that looks nothing like its cause.
	 *
	 * @var int
	 */
	const CSP_MAX_HASHES = 64;

	/**
	 * Compute the CSP sha256 hashes of every executable inline script in an
	 * HTML document.
	 *
	 * The hash MUST be taken over the element's text content exactly as it
	 * appears between the tags. This function used to `trim()` the body first,
	 * which changes the digest for every script that is indented or starts on
	 * its own line — i.e. essentially all of them — so no hash ever matched
	 * and enabling script-src tightening blocked every inline script on the
	 * site. Nothing surfaced the mismatch: the policy looked plausible, the
	 * scan reported a healthy count, and the breakage appeared only in a
	 * visitor's browser.
	 *
	 * Extracted as a pure static so that behavior can be pinned by a test
	 * against a known digest instead of only by reading it.
	 *
	 * @param string $html Document markup.
	 * @return string[] Base64-encoded sha256 digests, de-duplicated, in order.
	 */
	public static function extract_script_hashes( $html ) {
		$hashes = array();

		// `src` is matched with a following `=` so that a `data-src` or an
		// attribute merely containing the letters stays in scope, while a real
		// external script (whose content is not what script-src hashes) is
		// excluded.
		if ( ! preg_match_all( '/<script\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/script>/is', (string) $html, $matches, PREG_SET_ORDER ) ) {
			return $hashes;
		}

		foreach ( $matches as $match ) {
			$attrs = isset( $match[1] ) ? $match[1] : '';
			$body  = isset( $match[2] ) ? $match[2] : '';

			// External script: its bytes are not what the hash covers.
			if ( preg_match( '/\bsrc\s*=/i', $attrs ) ) {
				continue;
			}

			// Nothing to execute.
			if ( ! preg_match( '/\S/', $body ) ) {
				continue;
			}

			if ( ! in_array( self::script_type( $attrs ), self::EXECUTABLE_SCRIPT_TYPES, true ) ) {
				continue;
			}

			$hash            = base64_encode( hash( 'sha256', $body, true ) );
			$hashes[ $hash ] = true;

			if ( count( $hashes ) >= self::CSP_MAX_HASHES ) {
				break;
			}
		}

		return array_keys( $hashes );
	}

	/**
	 * The lower-cased `type` attribute of a `<script>` tag, or '' when absent.
	 *
	 * @param string $attrs Raw attribute text between `<script` and `>`.
	 * @return string
	 */
	private static function script_type( $attrs ) {
		if ( ! preg_match( '/\btype\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', (string) $attrs, $m ) ) {
			return '';
		}

		foreach ( array( 1, 2, 3 ) as $group ) {
			if ( isset( $m[ $group ] ) && '' !== $m[ $group ] ) {
				return strtolower( trim( $m[ $group ] ) );
			}
		}

		return '';
	}

	/**
	 * POST callback: scan representative pages for inline scripts and compute
	 * sha256 hashes for CSP script-src tightening. Reuses the same URL sample
	 * as the font scanner (homepage + recent post + recent page).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function scan_script_hashes() {
		$urls   = $this->get_script_scan_urls();
		$hashes = array();
		$errors = array();

		foreach ( $urls as $url ) {
			$args = array(
				'timeout'     => 15,
				'headers'     => array(
					'Cache-Control' => 'no-cache, no-store, must-revalidate',
					'Pragma'        => 'no-cache',
				),
				'redirection' => 3,
			);

			// Try verified TLS first; only fall back once on a loopback TLS
			// failure with self-signed or mismatched certificates.
			$response = wp_remote_get( $url, $args );

			if ( is_wp_error( $response ) ) {
				$args['sslverify'] = false;
				$response          = wp_remote_get( $url, $args );
			}

			if ( is_wp_error( $response ) ) {
				$errors[] = $url . ': ' . $response->get_error_message();
				continue;
			}

			$code = wp_remote_retrieve_response_code( $response );

			if ( 200 !== $code ) {
				$errors[] = $url . ': HTTP ' . $code;
				continue;
			}

			$html = wp_remote_retrieve_body( $response );

			if ( empty( $html ) ) {
				continue;
			}

			$hashes = array_merge( $hashes, self::extract_script_hashes( $html ) );
		}

		$hashes = array_slice( array_values( array_unique( $hashes ) ), 0, self::CSP_MAX_HASHES );

		// Store the hashes.
		SPFW_Settings::update(
			array(
				'hardening' => array(
					'csp_script_hashes'  => $hashes,
					'csp_hash_last_scan' => time(),
				),
			)
		);

		return new WP_REST_Response(
			array(
				'hashes'     => $hashes,
				'count'      => count( $hashes ),
				'urls'       => $urls,
				'errors'     => $errors,
				'last_scan'  => time(),
			),
			200
		);
	}

	/**
	 * GET callback: scan the database and return counts for each
	 * cleanup target.
	 *
	 * @return WP_REST_Response
	 */
	public function database_scan() {
		$module = new SPFW_Module_Database();
		$counts = $module->scan();

		return new WP_REST_Response(
			array(
				'counts' => $counts,
			),
			200
		);
	}

	/**
	 * POST callback: run database cleanup on the requested targets and
	 * return per-target deletion counts.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function database_optimize( $request ) {
		$params  = $request->get_json_params();
		$targets = is_array( $params ) && isset( $params['targets'] ) && is_array( $params['targets'] )
			? $params['targets']
			: array();

		// Validate targets against the known whitelist.
		$targets = array_intersect( $targets, SPFW_Module_Database::TARGETS );

		if ( empty( $targets ) ) {
			return new WP_Error(
				'spfw_no_targets',
				__( 'No valid cleanup targets selected.', 'simple-performance-for-wordpress' ),
				array( 'status' => 400 )
			);
		}

		$module  = new SPFW_Module_Database();
		$results = $module->optimize( $targets );

		return new WP_REST_Response(
			array(
				'results' => $results,
				'labels'  => SPFW_Module_Database::get_target_labels(),
			),
			200
		);
	}

	/**
	 * Build the list of URLs to scan for inline scripts. Mirrors the font
	 * scanner's representative sample: homepage, most recent post, most
	 * recent page.
	 *
	 * @return string[]
	 */
	/**
	 * POST callback: run an on-demand file-integrity scan of wp-content and
	 * return the diff plus updated settings.
	 *
	 * @return WP_REST_Response
	 */
	public function scan_files() {
		$module  = new SPFW_Module_Hardening();
		$changes = $module->scan_wp_content();

		$response           = $this->get_settings();
		$data               = $response->get_data();
		$data['scan_result'] = $changes;
		$response->set_data( $data );

		return $response;
	}

	/**
	 * POST callback: Mark as verified for a scope ('all', 'uploads', or a
	 * plugin slug), then return the fresh scan plus updated settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify_files( $request ) {
		$scope = sanitize_text_field( (string) $request->get_param( 'scope' ) );
		$scope = '' !== $scope ? $scope : 'all';

		if ( 'all' !== $scope && 'uploads' !== $scope && ! preg_match( '/^[A-Za-z0-9._-]+$/', $scope ) ) {
			return new WP_Error( 'spfw_bad_scope', __( 'Unknown verification scope.', 'simple-performance-for-wordpress' ), array( 'status' => 400 ) );
		}

		$module = new SPFW_Module_Hardening();
		$result = $module->verify_files( (string) $request->get_param( 'signature' ), $scope, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$response            = $this->get_settings();
		$data                = $response->get_data();
		$data['scan_result'] = $result;
		$response->set_data( $data );

		return $response;
	}

	/**
	 * The file monitor's review state: last scan, baseline size, what is
	 * pending (with the per-scope signatures Mark as verified sends back), and
	 * the last verification. Shared by the REST settings response and the
	 * MainWP bridge so both report the same thing.
	 *
	 * @return array{last_scan:int,snapshot_count:int,pending:array,verified:array}
	 */
	public static function file_monitor_state() {
		$snapshot = SPFW_Module_Hardening::get_file_snapshot();

		return array(
			'last_scan'      => $snapshot['time'],
			'snapshot_count' => count( $snapshot['entries'] ),
			'pending'        => array(
				'unexplained' => $snapshot['pending']['unexplained'],
				'updates'     => $snapshot['pending']['updates'],
				'signatures'  => $snapshot['signatures'],
			),
			'verified'       => self::describe_verification( $snapshot['verified'] ),
		);
	}

	/**
	 * The last verification event, with a display name instead of a user ID.
	 *
	 * @param array $verified Stored {time, user_id, source}.
	 * @return array{time:int,source:string,user:string}
	 */
	private static function describe_verification( array $verified ) {
		$user = '';

		if ( ! empty( $verified['user_id'] ) && function_exists( 'get_userdata' ) ) {
			$data = get_userdata( (int) $verified['user_id'] );
			$user = $data ? (string) $data->display_name : '';
		}

		return array(
			'time'   => isset( $verified['time'] ) ? absint( $verified['time'] ) : 0,
			'source' => isset( $verified['source'] ) ? (string) $verified['source'] : '',
			'user'   => $user,
		);
	}

	/**
	 * URLs the inline-script scan visits.
	 *
	 * Deliberately wider than the font scanner's sample. Hashes are only safe
	 * to enforce if they cover every template that emits an inline script, and
	 * the templates that matter most are exactly the ones the three-URL sample
	 * missed: cart, checkout and account pages carry the most inline script on
	 * a commerce site, and are where a blocked script costs an order rather
	 * than a cosmetic glitch.
	 *
	 * Note the limit this does not remove: an inline script whose body varies
	 * per request (a nonce, a cart fragment, a timestamp) hashes differently
	 * every time, so its stored hash is stale the moment it is written. That is
	 * a property of hashing, not of the sample — which is why
	 * `csp_strict_dynamic` is opt-in and `script-src` keeps its host sources by
	 * default.
	 *
	 * @return string[]
	 */
	private function get_script_scan_urls() {
		$urls = $this->get_scan_urls();

		if ( function_exists( 'wc_get_page_permalink' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
				$url = wc_get_page_permalink( $page );

				if ( is_string( $url ) && '' !== $url ) {
					$urls[] = $url;
				}
			}

			$product = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);

			if ( ! empty( $product ) ) {
				$urls[] = get_permalink( $product[0] );
			}
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * POST callback: run the .htaccess enforcement probe and return the report
	 * alongside the refreshed settings. The probe is also cached in settings
	 * (see run_htaccess_enforcement_check()), so the refreshed get_settings()
	 * already carries the new verdict for the UI.
	 *
	 * @return WP_REST_Response
	 */
	public function verify_htaccess() {
		$module = new SPFW_Module_Hardening();
		$result = $module->run_htaccess_enforcement_check();

		$response                     = $this->get_settings();
		$data                         = $response->get_data();
		$data['htaccess_enforcement'] = $result;
		$response->set_data( $data );

		return $response;
	}

	private function get_scan_urls() {
		$urls = array( home_url( '/' ) );

		$recent_post = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( ! empty( $recent_post ) ) {
			$urls[] = get_permalink( $recent_post[0] );
		}

		$recent_page = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( ! empty( $recent_page ) ) {
			$urls[] = get_permalink( $recent_page[0] );
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}
}
