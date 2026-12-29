<?php
/**
 * Regression tests for the security hardening patch set.
 *
 * Covers SSRF/URL validation in the font scanner, CSP origin handling,
 * MainWP capability and payload stripping, internal settings schema
 * validation, destructive cleaner guards, SQL identifier validation,
 * author enumeration detection, and .htaccess rewrite prefixes.
 *
 * @package Simple_Performance_For_WordPress
 */

use PHPUnit\Framework\TestCase;

require_once SPFW_PATH . 'includes/class-spfw-mainwp-child.php';
require_once SPFW_PATH . 'includes/modules/class-spfw-option-cleaner.php';
require_once SPFW_PATH . 'includes/modules/class-spfw-capability-cleaner.php';
require_once SPFW_PATH . 'includes/modules/class-spfw-module-database.php';

if ( ! defined( 'DB_NAME' ) ) {
	define( 'DB_NAME', 'spfw_test_db' );
}

if ( ! function_exists( 'get_role' ) ) {
	function get_role( $role_slug ) {
		global $spfw_test_role_objects;

		return isset( $spfw_test_role_objects[ $role_slug ] ) ? $spfw_test_role_objects[ $role_slug ] : null;
	}
}

/**
 * Minimal $wpdb stand-in for option-cleaner deletion checks.
 */
class SPFW_Test_Option_WPDB {

	public $prefix  = 'wp_';
	public $options = 'wp_options';
	public $queries = array();

	public function esc_like( $text ) {
		return str_replace( array( '_', '%' ), array( '\\_', '\\%' ), (string) $text );
	}

	public function prepare( $query, ...$args ) {
		$index = 0;

		return preg_replace_callback(
			'/%[sd]/',
			function ( $match ) use ( &$index, $args ) {
				$value = isset( $args[ $index ] ) ? $args[ $index ] : '';
				$index++;
				return (string) $value;
			},
			$query
		);
	}

	public function query( $sql ) {
		$this->queries[] = $sql;

		return 1;
	}
}

/**
 * Minimal $wpdb stand-in for database optimization checks.
 */
class SPFW_Test_DB_WPDB {

	public $prefix   = 'wp_';
	public $results  = array();
	public $queries  = array();
	public $prepared = array();

	public function esc_like( $text ) {
		return str_replace( array( '_', '%' ), array( '\\_', '\\%' ), (string) $text );
	}

	public function prepare( $query, ...$args ) {
		$this->prepared[] = array( $query, $args );

		$index = 0;

		return preg_replace_callback(
			'/%[sd]/',
			function ( $match ) use ( &$index, $args ) {
				$value = isset( $args[ $index ] ) ? $args[ $index ] : '';
				$index++;
				return (string) $value;
			},
			$query
		);
	}

	public function get_results( $sql, $output = null ) {
		return $this->results;
	}

	public function get_var( $sql ) {
		return 0;
	}

	public function query( $sql ) {
		$this->queries[] = $sql;

		return 1;
	}
}

/**
 * Minimal role object for capability-cleaner checks.
 */
class SPFW_Test_Capability_Role {

	public $caps    = array();
	public $removed = array();

	public function __construct( array $caps ) {
		$this->caps = $caps;
	}

	public function remove_cap( $cap ) {
		$this->removed[] = $cap;
		unset( $this->caps[ $cap ] );

		return true;
	}
}

/**
 * Security hardening regression suite.
 */
class Security_Hardening_Test extends TestCase {

	/**
	 * Reset option/transient/HTTP/filter/superglobal state and fixture files.
	 */
	protected function setUp(): void {
		parent::setUp();

		global $spfw_test_options, $spfw_test_transients, $spfw_test_cache;
		global $spfw_test_http, $spfw_test_http_calls, $spfw_test_filter_overrides;
		global $spfw_test_capabilities, $spfw_test_home_url, $spfw_test_site_url;
		global $spfw_test_page, $spfw_test_actions_fired, $spfw_test_styles;
		global $spfw_test_enqueued_styles, $spfw_test_role_objects, $wpdb, $wp_roles;

		$spfw_test_options         = array();
		$spfw_test_transients      = array();
		$spfw_test_cache           = array();
		$spfw_test_http            = array();
		$spfw_test_http_calls      = array();
		$spfw_test_filter_overrides = array();
		$spfw_test_capabilities    = array( 'manage_options' => true );
		$spfw_test_home_url        = 'http://example.com';
		$spfw_test_site_url        = null;
		$spfw_test_page            = '';
		$spfw_test_actions_fired   = array();
		$spfw_test_styles          = null;
		$spfw_test_enqueued_styles = array();
		$spfw_test_role_objects    = array();
		$wpdb                      = null;
		$wp_roles                  = null;

		$_SERVER['HTTP_HOST']    = 'example.com';
		$_SERVER['QUERY_STRING'] = '';
		unset( $_SERVER['HTTP_X_FORWARDED_HOST'], $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_X_FORWARDED_PORT'], $_GET['author'], $_GET['spfw_font_scan'] );

		$this->reset_settings_cache();
		$this->delete_tree( WP_CONTENT_DIR . '/plugins/acme' );
		$this->delete_tree( WP_CONTENT_DIR . '/uploads/ods-fonts' );
	}

	/**
	 * Clean up fixtures and superglobals.
	 */
	protected function tearDown(): void {
		global $spfw_test_filter_overrides, $wpdb, $wp_roles, $spfw_test_role_objects;

		$spfw_test_filter_overrides = array();
		$wpdb                       = null;
		$wp_roles                   = null;
		$spfw_test_role_objects     = array();

		unset( $_SERVER['HTTP_X_FORWARDED_HOST'], $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['HTTP_X_FORWARDED_PORT'], $_SERVER['HTTP_ORIGIN'], $_GET['author'], $_GET['spfw_font_scan'] );
		$_SERVER['QUERY_STRING'] = '';

		$this->delete_tree( WP_CONTENT_DIR . '/plugins/acme' );
		$this->delete_tree( WP_CONTENT_DIR . '/uploads/ods-fonts' );

		parent::tearDown();
	}

	/**
	 * Clear SPFW_Settings' static cache.
	 */
	private function reset_settings_cache() {
		$ref = new ReflectionProperty( 'SPFW_Settings', 'cache' );
		$ref->setAccessible( true );
		$ref->setValue( null, null );
	}

	/**
	 * Invoke a static method via reflection.
	 *
	 * @param string $class  Class name.
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function call_static( $class, $method, array $args = array() ) {
		$ref = new ReflectionMethod( $class, $method );
		$ref->setAccessible( true );

		return $ref->invokeArgs( null, $args );
	}

	/**
	 * Invoke an instance method via reflection.
	 *
	 * @param object $object Object.
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function call_instance( $object, $method, array $args = array() ) {
		$ref = new ReflectionMethod( get_class( $object ), $method );
		$ref->setAccessible( true );

		return $ref->invokeArgs( $object, $args );
	}

	/**
	 * Recursively delete a fixture directory.
	 *
	 * @param string $dir Directory.
	 */
	private function delete_tree( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		foreach ( scandir( $dir ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$path = $dir . '/' . $entry;

			if ( is_dir( $path ) ) {
				$this->delete_tree( $path );
			} else {
				unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}

		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Write a fixture file, creating parent directories.
	 *
	 * @param string $path     Absolute path.
	 * @param string $contents Contents.
	 */
	private function put_file( $path, $contents ) {
		wp_mkdir_p( dirname( $path ) );
		file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * A valid sha1-named font file.
	 *
	 * @param string $hex Hex character to repeat.
	 * @return string
	 */
	private function font_file( $hex = 'a' ) {
		return str_repeat( $hex, 40 ) . '.woff2';
	}

	// ---------------------------------------------------------------------
	// Finding 1: Google Fonts scanner URL validation / SSRF / download safety.
	// ---------------------------------------------------------------------

	/**
	 * Google Fonts CSS URLs must be the canonical host, not a substring match.
	 */
	public function test_google_fonts_css_url_validation() {
		$module = new SPFW_Module_Fonts();

		$cases = array(
			'https://fonts.googleapis.com/css2?family=Open+Sans' => true,
			'http://fonts.googleapis.com/css?family=Open+Sans'   => true,
			'//fonts.googleapis.com/css2?family=Open+Sans'       => true,
			'https://evil.example/fonts.googleapis.com/css2?x=1' => false,
			'https://fonts.googleapis.com@evil.example/css2'      => false,
			'https://fonts.googleapis.com.evil.example/css2'      => false,
			'https://fonts.googleapis.com:8443/css2'              => false,
			'https://fonts.googleapis.com/not-css'                => false,
			'https://fonts.googleapis.com/css2?family=Open+Sans#fragment' => true,
		);

		foreach ( $cases as $url => $expected ) {
			$this->assertSame(
				$expected,
				$this->call_instance( $module, 'is_google_css_url', array( $url ) ),
				$url
			);
		}
	}

	/**
	 * Google static font URLs must be https://fonts.gstatic.com with no ports
	 * or credentials.
	 */
	public function test_gstatic_font_url_validation() {
		$module = new SPFW_Module_Fonts();

		$cases = array(
			'https://fonts.gstatic.com/s/opensans/v1/a.woff2'       => true,
			'//fonts.gstatic.com/s/opensans/v1/a.woff2'             => true,
			'http://fonts.gstatic.com/s/opensans/v1/a.woff2'        => false,
			'https://evil.example/fonts.gstatic.com/s/a.woff2'      => false,
			'https://fonts.gstatic.com@evil.example/s/a.woff2'      => false,
			'https://fonts.gstatic.com:8443/s/a.woff2'              => false,
			'https://fonts.gstatic.com.evil.example/s/a.woff2'      => false,
		);

		foreach ( $cases as $url => $expected ) {
			$this->assertSame(
				$expected,
				$this->call_instance( $module, 'is_gstatic_font_url', array( $url ) ),
				$url
			);
		}
	}

	/**
	 * normalize_css_urls keeps only canonical Google Fonts stylesheet URLs and
	 * upgrades http/protocol-relative forms to https.
	 */
	public function test_normalize_css_urls_rejects_untrusted_hosts() {
		$module = new SPFW_Module_Fonts();

		$urls = array(
			'//fonts.googleapis.com/css2?family=Open+Sans',
			'http://fonts.googleapis.com/css?family=Roboto',
			'https://fonts.googleapis.com/css2?family=Lato',
			'https://evil.example/fonts.googleapis.com/css2?family=Evil',
			'https://fonts.googleapis.com@evil.example/css2?family=Evil',
			'https://fonts.googleapis.com/css2?family=Open+Sans',
		);

		$out = $this->call_instance( $module, 'normalize_css_urls', array( $urls ) );

		$this->assertSame(
			array(
				'https://fonts.googleapis.com/css2?family=Open+Sans',
				'https://fonts.googleapis.com/css?family=Roboto',
				'https://fonts.googleapis.com/css2?family=Lato',
			),
			array_values( $out )
		);
	}

	/**
	 * Inlined @font-face blocks only qualify when their URL is on the real
	 * gstatic host, not a URL whose path happens to contain that hostname.
	 */
	public function test_inlined_gstatic_faces_require_canonical_host() {
		$css = "@font-face{font-family:'Open Sans';src:url(https://fonts.gstatic.com/s/opensans/v1/abc.woff2) format('woff2');}\n"
			. "@font-face{font-family:'Evil';src:url(https://evil.example/fonts.gstatic.com/s/x.woff2) format('woff2');}\n"
			. "@font-face{font-family:'Evil2';src:url(https://fonts.gstatic.com@evil.example/s/y.woff2) format('woff2');}\n";

		$module = new SPFW_Module_Fonts();
		$faces  = $this->call_instance( $module, 'find_inlined_gstatic_faces', array( $css ) );

		$this->assertCount( 1, $faces );
		$this->assertSame( 'https://fonts.gstatic.com/s/opensans/v1/abc.woff2', reset( $faces )['src_url'] );
	}

	/**
	 * Enqueue capture ignores lookalike Google Fonts stylesheet URLs.
	 */
	public function test_capture_style_src_ignores_lookalike_urls() {
		$module = new SPFW_Module_Fonts();
		$module->capture_style_src( 'https://evil.example/fonts.googleapis.com/css2?family=Evil' );
		$module->capture_style_src( 'https://fonts.googleapis.com/css2?family=Open+Sans' );

		$prop = new ReflectionProperty( 'SPFW_Module_Fonts', 'captured_urls' );
		$prop->setAccessible( true );

		$this->assertSame(
			array( 'https://fonts.googleapis.com/css2?family=Open+Sans' ),
			$prop->getValue( $module )
		);
	}

	/**
	 * download_font rejects non-gstatic hosts before any request, rejects
	 * non-WOFF2 bodies, caps size, and fetches without external redirects.
	 */
	public function test_download_font_rejects_bad_hosts_magic_and_oversized_files() {
		global $spfw_test_http, $spfw_test_http_calls;
		$module = new SPFW_Module_Fonts();

		$spfw_test_http = array(
			'evil.example/fonts.gstatic.com/s/evil.woff2' => array( 'code' => 200, 'body' => 'wOF2evil' ),
		);

		$this->assertFalse( $this->call_instance( $module, 'download_font', array( 'https://evil.example/fonts.gstatic.com/s/evil.woff2' ) ) );
		$this->assertCount( 0, $spfw_test_http_calls, 'An untrusted host must be rejected before any HTTP request.' );

		$valid_url  = 'https://fonts.gstatic.com/s/opensans/v1/ok.woff2';
		$valid_body = 'wOF2testdata';
		$spfw_test_http = array(
			'fonts.gstatic.com/s/opensans/v1/ok.woff2' => array( 'code' => 200, 'body' => $valid_body ),
		);

		$filename = $this->call_instance( $module, 'download_font', array( $valid_url ) );

		$this->assertSame( sha1( $valid_url ) . '.woff2', $filename );
		$this->assertFileExists( WP_CONTENT_DIR . '/uploads/ods-fonts/' . $filename );
		$this->assertSame( $valid_body, file_get_contents( WP_CONTENT_DIR . '/uploads/ods-fonts/' . $filename ) );
		$this->assertSame( 0, $spfw_test_http_calls[0]['args']['redirection'] );
		$this->assertArrayNotHasKey( 'sslverify', $spfw_test_http_calls[0]['args'] );

		$spfw_test_http = array(
			'fonts.gstatic.com/s/opensans/v1/bad.woff2' => array( 'code' => 200, 'body' => 'not-a-woff2' ),
		);
		$this->assertFalse( $this->call_instance( $module, 'download_font', array( 'https://fonts.gstatic.com/s/opensans/v1/bad.woff2' ) ) );

		$spfw_test_http = array(
			'fonts.gstatic.com/s/opensans/v1/huge.woff2' => array(
				'code' => 200,
				'body' => 'wOF2' . str_repeat( 'x', SPFW_Module_Fonts::MAX_FONT_BYTES ),
			),
		);
		$this->assertFalse( $this->call_instance( $module, 'download_font', array( 'https://fonts.gstatic.com/s/opensans/v1/huge.woff2' ) ) );
	}

	/**
	 * fetch_url_body uses safe HTTP fetching without following external
	 * redirects.
	 */
	public function test_fetch_url_body_uses_safe_fetch_without_external_redirects() {
		global $spfw_test_http, $spfw_test_http_calls;

		$spfw_test_http = array(
			'fonts.googleapis.com/css2' => array( 'code' => 200, 'body' => '@font-face{}' ),
		);

		$module = new SPFW_Module_Fonts();
		$body   = $this->call_instance( $module, 'fetch_url_body', array( 'https://fonts.googleapis.com/css2?family=Open+Sans' ) );

		$this->assertSame( '@font-face{}', $body );
		$this->assertSame( 0, $spfw_test_http_calls[0]['args']['redirection'] );
	}

	/**
	 * Extra font-scan URLs must be same-origin http(s) URLs or root-relative
	 * paths; foreign hosts and non-http schemes are dropped.
	 */
	public function test_extra_scan_urls_stay_same_origin_http_only() {
		SPFW_Settings::update(
			array(
				'fonts' => array(
					'extra_scan_urls' => array(
						'/shop/',
						'https://example.com/products/',
						'https://evil.example/phish',
						'//evil.example/x',
						'javascript:alert(1)',
						'https://example.com@evil.example/x',
						'https:///no-host',
					),
				),
			)
		);

		$urls = SPFW_Settings::value( 'fonts', 'extra_scan_urls' );

		$this->assertContains( '/shop/', $urls );
		$this->assertContains( 'https://example.com/products/', $urls );
		$this->assertNotContains( 'https://evil.example/phish', $urls );
		$this->assertNotContains( '//evil.example/x', $urls );
		$this->assertNotContains( 'javascript:alert(1)', $urls );
		$this->assertNotContains( 'https://example.com@evil.example/x', $urls );
		$this->assertNotContains( 'https:///no-host', $urls );
	}

	// ---------------------------------------------------------------------
	// Finding 2: CSP origin handling.
	// ---------------------------------------------------------------------

	/**
	 * Spoofed forwarded headers and Host headers are ignored by default; the
	 * report URL falls back to the configured home host.
	 */
	public function test_request_origin_ignores_spoofed_headers_by_default() {
		$_SERVER['HTTP_HOST']              = 'evil.example';
		$_SERVER['HTTP_X_FORWARDED_HOST']  = 'evil.example';
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

		$origin = $this->call_static( 'SPFW_Module_Hardening', 'request_origin' );

		$this->assertSame( 'http', $origin['scheme'] );
		$this->assertSame( 'example.com', $origin['host'] );

		$url = SPFW_Module_Hardening::csp_report_url_public();

		$this->assertSame( 'http://example.com/wp-json/spfw/v1/csp-report', $url );
		$this->assertStringNotContainsString( 'evil.example', $url );
	}

	/**
	 * The admin setting enables forwarded-header trust and stores alias hosts
	 * without requiring a PHP filter. Invalid host entries are dropped, and a
	 * full URL is reduced to its hostname.
	 */
	public function test_trusted_proxy_settings_work_without_php_filters() {
		SPFW_Settings::update(
			array(
				'hardening' => array(
					'trust_forwarded_headers' => true,
					'trusted_proxy_hosts'     => array(
						'https://WWW.Example.com/path',
						'bad host',
						'evil.example:8080',
					),
				),
			)
		);

		$h = SPFW_Settings::group( 'hardening' );

		$this->assertTrue( $h['trust_forwarded_headers'] );
		$this->assertSame( array( 'www.example.com' ), $h['trusted_proxy_hosts'] );

		$_SERVER['HTTP_X_FORWARDED_HOST']  = 'www.example.com';
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

		$origin = $this->call_static( 'SPFW_Module_Hardening', 'request_origin' );

		$this->assertSame( 'https', $origin['scheme'] );
		$this->assertSame( 'www.example.com', $origin['host'] );
		$this->assertSame(
			'https://www.example.com/wp-json/spfw/v1/csp-report',
			SPFW_Module_Hardening::csp_report_url_public()
		);

		$_SERVER['HTTP_X_FORWARDED_HOST'] = 'evil.example';

		$origin = $this->call_static( 'SPFW_Module_Hardening', 'request_origin' );

		$this->assertSame( 'example.com', $origin['host'] );
	}

	/**
	 * With the trusted-proxy opt-in, valid forwarded hosts must still be on the
	 * trusted host list; an attacker host is rejected.
	 */
	public function test_request_origin_with_trusted_proxy_opt_in_validates_host() {
		global $spfw_test_filter_overrides;

		$spfw_test_filter_overrides['spfw_trust_forwarded_headers'] = true;
		$_SERVER['HTTP_X_FORWARDED_HOST']  = 'evil.example';
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

		$origin = $this->call_static( 'SPFW_Module_Hardening', 'request_origin' );

		$this->assertSame( 'https', $origin['scheme'] );
		$this->assertSame( 'example.com', $origin['host'] );

		$spfw_test_filter_overrides['spfw_trusted_proxy_hosts'] = array( 'cdn.example.com' );
		$_SERVER['HTTP_X_FORWARDED_HOST'] = 'cdn.example.com';

		$origin = $this->call_static( 'SPFW_Module_Hardening', 'request_origin' );

		$this->assertSame( 'cdn.example.com', $origin['host'] );
		$this->assertSame( 'https://cdn.example.com/wp-json/spfw/v1/csp-report', SPFW_Module_Hardening::csp_report_url_public() );
	}

	/**
	 * A CSP report URL cannot carry whitespace or a semicolon that would split
	 * or terminate the directive.
	 */
	public function test_ensure_connect_src_allows_rejects_unsafe_report_urls() {
		$policy = "default-src 'self'; connect-src 'self';";

		$result = $this->call_static(
			'SPFW_Module_Hardening',
			'ensure_connect_src_allows',
			array( $policy, "https://evil.example/x;script-src 'unsafe-eval'" )
		);

		$this->assertSame( $policy, $result );
	}

	// ---------------------------------------------------------------------
	// Finding 3: MainWP settings action capability and volatile keys.
	// ---------------------------------------------------------------------

	/**
	 * Both settings actions require manage_options, not just the file actions.
	 */
	public function test_mainwp_settings_actions_require_manage_options() {
		global $spfw_test_capabilities;
		$spfw_test_capabilities = array();

		$bridge = new SPFW_MainWP_Child();

		foreach ( array( 'get_settings', 'update_settings' ) as $action ) {
			$out = $bridge->handle( array(), array( 'spfw_action' => $action ) );
			$this->assertFalse( $out['spfw']['success'], $action );
			$this->assertSame( 'insufficient permissions', $out['spfw']['error'], $action );
		}
	}

	/**
	 * MainWP update_settings drops site-specific hashes, probe caches, monitor
	 * fields, and font discovery payloads even when they arrive well-shaped.
	 */
	public function test_mainwp_update_settings_strips_volatile_keys() {
		global $spfw_test_capabilities;
		$spfw_test_capabilities = array( 'manage_options' => true );

		$file = $this->font_file( 'd' );
		$css  = "@font-face{font-family:'Open Sans';font-weight:400;src:url(%%SPFW_FONTS_URL%%/{$file}) format('woff2');}\n";

		$payload = array(
			'version'   => '0.0.0',
			'hardening' => array(
				'file_monitor_email'  => 'alerts@example.com',
				'htaccess_hash'       => str_repeat( 'a', 40 ),
				'uploads_htaccess_hash' => str_repeat( 'b', 40 ),
				'user_ini_hash'       => str_repeat( 'c', 40 ),
				'htaccess_enforcement' => array(
					'htaccess_honored' => 'yes',
					'targets'          => array(),
					'checked'          => 123,
				),
				'output_changed'      => 999,
				'cache_purged'        => 999,
			),
			'fonts'     => array(
				'localize_google' => true,
				'discovered'      => array(
					'css'      => $css,
					'families' => array( 'Open Sans:400' ),
					'files'    => array( $file ),
					'hash'     => sha1( $css ),
				),
				'last_scan'       => 123,
				'needs_rescan'    => true,
				'rendered_for'    => '/old',
			),
		);

		$bridge = new SPFW_MainWP_Child();
		$out    = $bridge->handle(
			array(),
			array(
				'spfw_action' => 'update_settings',
				'settings'    => json_encode( $payload ),
			)
		);

		$this->assertTrue( $out['spfw']['success'] );

		$h = SPFW_Settings::group( 'hardening' );

		$this->assertSame( 'alerts@example.com', $h['file_monitor_email'] );
		$this->assertSame( '', $h['htaccess_hash'] );
		$this->assertSame( '', $h['uploads_htaccess_hash'] );
		$this->assertSame( '', $h['user_ini_hash'] );
		$this->assertSame( array(), $h['htaccess_enforcement'] );
		$this->assertSame( 0, $h['output_changed'] );
		$this->assertSame( 0, $h['cache_purged'] );

		$f = SPFW_Settings::group( 'fonts' );

		$this->assertTrue( $f['localize_google'] );
		$this->assertSame( array(), $f['discovered'] );
		$this->assertSame( 0, $f['last_scan'] );
		$this->assertFalse( $f['needs_rescan'] );
		$this->assertSame( '', $f['rendered_for'] );
	}

	// ---------------------------------------------------------------------
	// Finding 4: Internal settings schema validation.
	// ---------------------------------------------------------------------

	/**
	 * Valid tokenized discovered CSS survives sanitization; external URLs,
	 * @import, and markup do not.
	 */
	public function test_discovered_fonts_sanitization() {
		$file = $this->font_file( 'e' );
		$css  = "@font-face{font-family:'Open Sans';font-weight:400;src:url(%%SPFW_FONTS_URL%%/{$file}) format('woff2');}\n";

		SPFW_Settings::update(
			array(
				'fonts' => array(
					'discovered' => array(
						'css'      => $css,
						'families' => array( 'Open Sans:400' ),
						'files'    => array( $file ),
						'hash'     => sha1( $css ),
					),
				),
			)
		);

		$stored = SPFW_Settings::value( 'fonts', 'discovered' );

		$this->assertSame( $css, $stored['css'] );
		$this->assertSame( array( $file ), $stored['files'] );
		$this->assertSame( sha1( $css ), $stored['hash'] );

		SPFW_Settings::update(
			array(
				'fonts' => array(
					'discovered' => array(
						'css'      => "@font-face{font-family:'x';src:url(https://evil.example/leak.woff2);}",
						'families' => array( '<b>Evil</b>' ),
						'files'    => array( '../evil.woff2', $file, 'not-a-font.woff2' ),
						'hash'     => 'not-a-hash',
					),
				),
			)
		);

		$stored = SPFW_Settings::value( 'fonts', 'discovered' );

		$this->assertSame( '', $stored['css'], 'External CSS URLs must be rejected.' );
		$this->assertSame( array( $file ), $stored['files'], 'Only sha1-named woff2 files survive.' );
		$this->assertSame( '', $stored['hash'] );
		$this->assertSame( array( 'Evil' ), $stored['families'] );

		foreach (
			array(
				"@import url('https://evil.example/x.css');",
				"@font-face{font-family:'x';src:url(%%SPFW_FONTS_URL%%/a.woff2);}<!-- -->",
			) as $bad_css
		) {
			SPFW_Settings::update(
				array(
					'fonts' => array(
						'discovered' => array(
							'css'  => $bad_css,
							'hash' => sha1( $bad_css ),
						),
					),
				)
			);

			$this->assertSame( '', SPFW_Settings::value( 'fonts', 'discovered' )['css'] );
		}
	}

	/**
	 * Enforcement cache schema is validated: valid rows survive, unknown
	 * targets/states/URLs/hashes are dropped or coerced.
	 */
	public function test_htaccess_enforcement_sanitization() {
		$hash = str_repeat( 'a', 40 );

		SPFW_Settings::update(
			array(
				'hardening' => array(
					'htaccess_enforcement' => array(
						'htaccess_honored'  => 'yes',
						'whitelist_blocked' => false,
						'strategy_broken'   => false,
						'targets'           => array(
							array(
								'target'        => 'plugins',
								'label'         => 'wp-content/plugins/index.php',
								'url'           => 'http://example.com/wp-content/plugins/index.php',
								'observed_code' => 403,
								'expected'      => '403',
								'state'         => 'enforced',
							),
							array(
								'target'        => 'bad target;',
								'label'         => '<script>alert(1)</script>',
								'url'           => 'javascript:alert(1)',
								'observed_code' => '999',
								'expected'      => '<b>403</b>',
								'state'         => '<script>alert(1)</script>',
							),
						),
						'checked'         => 1700000000,
						'payload_hashes'  => array(
							'plugins' => $hash,
							'uploads' => 'bad-hash',
						),
					),
				),
			)
		);

		$stored = SPFW_Settings::value( 'hardening', 'htaccess_enforcement' );

		$this->assertSame( 'yes', $stored['htaccess_honored'] );
		$this->assertCount( 1, $stored['targets'] );

		$row = $stored['targets'][0];

		$this->assertSame( 'plugins', $row['target'] );
		$this->assertSame( 403, $row['observed_code'] );
		$this->assertSame( 'enforced', $row['state'] );
		$this->assertSame( 'http://example.com/wp-content/plugins/index.php', $row['url'] );
		$this->assertSame( $hash, $stored['payload_hashes']['plugins'] );
		$this->assertSame( '', $stored['payload_hashes']['uploads'] );

		SPFW_Settings::update(
			array(
				'hardening' => array(
					'htaccess_enforcement' => array(
						'htaccess_honored' => 'maybe',
						'targets'          => array(),
						'payload_hashes'   => array( 'plugins' => 'bad-hash' ),
					),
				),
			)
		);

		$stored = SPFW_Settings::value( 'hardening', 'htaccess_enforcement' );

		$this->assertSame( 'unknown', $stored['htaccess_honored'] );
		$this->assertSame( '', $stored['payload_hashes']['plugins'] );
	}

	// ---------------------------------------------------------------------
	// Finding 5: Cleaner guards.
	// ---------------------------------------------------------------------

	/**
	 * Option deletion refuses short prefixes, core options, this plugin's
	 * options, and installed-plugin prefixes; an orphan prefix still works.
	 */
	public function test_option_cleaner_refuses_protected_prefixes() {
		global $wpdb;

		$wpdb = new SPFW_Test_Option_WPDB();

		$deleted = SPFW_Option_Cleaner::delete_prefixes( array( 'wp', 'widget', 'spfw', 'oldopt' ) );

		$this->assertSame( 3, $deleted );
		$this->assertCount( 3, $wpdb->queries );

		foreach ( $wpdb->queries as $query ) {
			$this->assertStringContainsString( 'oldopt', $query );
		}

		$this->put_file( WP_CONTENT_DIR . '/plugins/acme/acme.php', "<?php\n/*\nPlugin Name: Acme\n*/\n" );

		$wpdb = new SPFW_Test_Option_WPDB();

		$this->assertSame( 0, SPFW_Option_Cleaner::delete_prefixes( array( 'acme' ) ) );
		$this->assertCount( 0, $wpdb->queries );
	}

	/**
	 * Capability deletion never strips core capabilities and skips prefixes
	 * owned by installed plugins.
	 */
	public function test_capability_cleaner_skips_core_and_owned_capabilities() {
		global $wp_roles, $spfw_test_role_objects;

		$caps               = array(
			'manage_options' => true,
			'edit_posts'     => true,
			'oldplugin_cap'  => true,
			'acme_cap'       => true,
		);
		$role               = new SPFW_Test_Capability_Role( $caps );
		$spfw_test_role_objects = array( 'administrator' => $role );
		$wp_roles           = (object) array(
			'roles' => array(
				'administrator' => array( 'capabilities' => $caps ),
			),
		);

		$removed = SPFW_Capability_Cleaner::delete_by_prefix( array( 'ed', 'manage', 'spfw', 'oldplugin' ) );

		$this->assertSame( 1, $removed );
		$this->assertSame( array( 'oldplugin_cap' ), $role->removed );
		$this->assertArrayHasKey( 'manage_options', $role->caps );
		$this->assertArrayHasKey( 'edit_posts', $role->caps );
		$this->assertArrayHasKey( 'acme_cap', $role->caps );

		// An installed plugin owns acme_* capabilities.
		$this->put_file( WP_CONTENT_DIR . '/plugins/acme/acme.php', "<?php\n/*\nPlugin Name: Acme\n*/\n" );

		$caps               = array( 'acme_cap' => true );
		$role               = new SPFW_Test_Capability_Role( $caps );
		$spfw_test_role_objects = array( 'administrator' => $role );
		$wp_roles           = (object) array(
			'roles' => array(
				'administrator' => array( 'capabilities' => $caps ),
			),
		);

		$this->assertSame( 0, SPFW_Capability_Cleaner::delete_by_prefix( array( 'acme' ) ) );
		$this->assertSame( array(), $role->removed );
	}

	// ---------------------------------------------------------------------
	// Finding 6: CSP report CORS headers.
	// ---------------------------------------------------------------------

	/**
	 * The public CSP report endpoint advertises a fixed wildcard origin and
	 * never reflects an attacker-controlled Origin header.
	 */
	public function test_csp_report_cors_headers_are_fixed_wildcard() {
		$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';

		$headers = $this->call_static( 'SPFW_Rest_Settings', 'cors_headers' );

		$this->assertContains( 'Access-Control-Allow-Origin: *', $headers );

		foreach ( $headers as $header ) {
			$this->assertStringNotContainsString( 'evil.example', $header );
		}
	}

	// ---------------------------------------------------------------------
	// Finding 7: Database table optimization.
	// ---------------------------------------------------------------------

	/**
	 * OPTIMIZE TABLE only runs on validated WordPress-prefixed identifiers, and
	 * the identifier is backtick-quoted.
	 */
	public function test_database_optimize_only_touches_prefixed_valid_tables() {
		global $wpdb;

		$wpdb          = new SPFW_Test_DB_WPDB();
		$wpdb->results = array(
			(object) array( 'table_name' => 'wp_options' ),
			(object) array( 'table_name' => '_wp_options' ),
			(object) array( 'table_name' => 'wp_evil` DROP TABLE wp_options;' ),
			(object) array( 'table_name' => 'other_table' ),
		);

		$module = new SPFW_Module_Database();
		$count  = $this->call_instance( $module, 'optimize_tables' );

		$this->assertSame( 1, $count );
		$this->assertSame( array( 'OPTIMIZE TABLE `wp_options`' ), $wpdb->queries );

		// The query scopes to the WordPress table prefix.
		$this->assertNotEmpty( $wpdb->prepared );
		$this->assertStringContainsString( 'table_name LIKE', $wpdb->prepared[0][0] );
		$this->assertStringContainsString( 'wp', (string) $wpdb->prepared[0][1][1] );
	}

	// ---------------------------------------------------------------------
	// Finding 8: Author enumeration, root .htaccess, TLS loopback.
	// ---------------------------------------------------------------------

	/**
	 * Author enumeration checks decoded and array-shaped author params as well
	 * as the raw query string.
	 */
	public function test_author_enumeration_probe_detection() {
		global $spfw_test_page;

		$this->assertFalse( SPFW_Module_Hardening::is_author_enumeration_probe() );

		$_GET['author'] = '1';
		$this->assertTrue( SPFW_Module_Hardening::is_author_enumeration_probe() );

		$_GET['author'] = array( '1' );
		$this->assertTrue( SPFW_Module_Hardening::is_author_enumeration_probe() );

		$_GET['author'] = 'admin';
		$this->assertFalse( SPFW_Module_Hardening::is_author_enumeration_probe() );

		unset( $_GET['author'] );
		$_SERVER['QUERY_STRING'] = 'foo=bar&author=1';
		$this->assertTrue( SPFW_Module_Hardening::is_author_enumeration_probe() );

		$_SERVER['QUERY_STRING'] = '';
		$spfw_test_page         = 'author';
		$this->assertTrue( SPFW_Module_Hardening::is_author_enumeration_probe() );
	}

	/**
	 * When WordPress lives in its own directory below the home root, the root
	 * .htaccess rewrite rules include that relative install prefix.
	 */
	public function test_root_htaccess_rewrite_prefix_for_own_directory_install() {
		global $spfw_test_home_url, $spfw_test_site_url, $spfw_test_options;

		$spfw_test_home_url                 = 'http://example.com';
		$spfw_test_site_url                 = 'http://example.com/wp';
		$spfw_test_options['spfw_settings'] = array(
			'version'   => '99.0.0',
			'hardening' => array( 'block_xmlrpc_file' => true ),
		);

		$this->reset_settings_cache();

		$payload = SPFW_Htaccess::payload( 'root' );

		$this->assertStringContainsString( 'RewriteRule ^/?wp\/xmlrpc\.php$ - [F,L]', $payload );
	}

	/**
	 * scan_script_hashes tries verified TLS first and retries without sslverify
	 * only after a WP_Error.
	 */
	public function test_scan_script_hashes_verifies_tls_then_retries_on_error() {
		global $spfw_test_http, $spfw_test_http_calls;

		$spfw_test_http = array(
			'example.com' => array(
				'code' => 200,
				'body' => '<script>var a = 1;</script>',
			),
		);

		$controller = new SPFW_Rest_Settings();
		$response   = $controller->scan_script_hashes();

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotEmpty( $spfw_test_http_calls );
		$this->assertArrayNotHasKey( 'sslverify', $spfw_test_http_calls[0]['args'] );
		$this->assertCount( 1, $spfw_test_http_calls );

		$spfw_test_http_calls = array();
		$spfw_test_http       = array(
			'example.com' => new WP_Error( 'tls', 'certificate failure' ),
		);

		$controller->scan_script_hashes();

		$this->assertCount( 2, $spfw_test_http_calls );
		$this->assertArrayNotHasKey( 'sslverify', $spfw_test_http_calls[0]['args'] );
		$this->assertFalse( $spfw_test_http_calls[1]['args']['sslverify'] );
	}
}
