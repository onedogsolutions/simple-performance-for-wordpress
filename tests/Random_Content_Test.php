<?php
/**
 * Coverage for the WordPress 7.2 random-content redirect removal.
 *
 * WordPress 7.2 sends `/random/` — and `?random` on the home or any archive —
 * through the main query and 302s to a randomly selected published post. The
 * response is uncacheable (core sends `nocache_headers()` with the redirect), so
 * every hit is a PHP and MySQL round trip the page cache cannot serve, and
 * picking the post costs a fresh query. The plugin disables the feature through
 * core's own `wp_enable_random_content_redirect` filter, by default.
 *
 * Two contracts these pin down:
 *  - Default on. `disable_random_content` is one of the few defaults that is
 *    true, so a site that never opens the settings screen is covered, and a site
 *    upgrading from 2.24.x is covered too — `SPFW_Settings::get()` merges stored
 *    values over defaults, and the key is simply absent from an older payload.
 *    Flipping that default is a deliberate act, so these tests are meant to go
 *    red when it happens.
 *  - One filter, not two. `WP::handle_random()` checks the filter before it
 *    attaches any of its query filters, and `WP_Rewrite::random_rewrite_rules()`
 *    checks the same one, so emptying `random_rewrite_rules` as well would be
 *    redundant — and a redundant filter reads as a required one to whoever
 *    debugs this next.
 *
 * @package Simple_Performance_For_WordPress
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests for the random content redirect removal.
 */
class Random_Content_Test extends TestCase {

	/**
	 * Start from a fresh install: a stored payload carrying nothing but the
	 * version, no merged settings cached from an earlier test, and no recorded
	 * hooks.
	 */
	protected function setUp(): void {
		global $spfw_test_options, $spfw_test_filters, $spfw_test_hooks,
			$spfw_test_is_admin;

		$spfw_test_filters  = array();
		$spfw_test_hooks    = array();
		$spfw_test_is_admin = false;

		$spfw_test_options = array(
			'spfw_settings' => array( 'version' => SPFW_VERSION ),
		);

		$this->reset_settings_cache();
	}

	/**
	 * Drop the statically cached settings so this test reads what is stored now.
	 */
	private function reset_settings_cache() {
		// No setAccessible(): it has been a no-op since 8.1, the plugin's floor,
		// and is deprecated on newer PHP.
		$cache = new ReflectionProperty( 'SPFW_Settings', 'cache' );
		$cache->setValue( null, null );
	}

	/**
	 * Boot the Core module the way the loader does, with one setting overridden,
	 * and keep only the hooks that call attached.
	 *
	 * @param array $core Core-group overrides to save first.
	 */
	private function register_core_module( array $core = array() ) {
		global $spfw_test_filters;

		if ( $core ) {
			SPFW_Settings::update( array( 'core' => $core ) );
		}

		$spfw_test_filters = array();

		$module = new SPFW_Module_Core();
		$module->register();
	}

	/**
	 * Callbacks attached to a hook tag, in registration order.
	 *
	 * @param string $tag Hook name.
	 * @return array
	 */
	private function attached_filters( $tag ) {
		global $spfw_test_filters;

		$callbacks = array();

		foreach ( $spfw_test_filters as $filter ) {
			if ( $filter['tag'] === $tag ) {
				$callbacks[] = $filter['callback'];
			}
		}

		return $callbacks;
	}

	/**
	 * Out of the box the redirect is closed: nothing has to be enabled.
	 */
	public function test_random_content_is_disabled_by_default() {
		$this->assertTrue(
			SPFW_Settings::value( 'core', 'disable_random_content' ),
			'disable_random_content must default to true — the point is that a fresh install does not serve random redirects.'
		);
	}

	/**
	 * A payload written by an older version has no key for a feature that did not
	 * exist yet. Merging must yield the new default rather than false, or every
	 * existing install would reopen the redirect on upgrade while its settings
	 * screen showed it closed.
	 */
	public function test_existing_installs_inherit_the_new_default_on_upgrade() {
		global $spfw_test_options;

		$spfw_test_options['spfw_settings'] = array(
			'version' => SPFW_VERSION,
			'core'    => array(
				'disable_emojis'      => false,
				'disable_wp_sitemaps' => true,
			),
		);

		$this->reset_settings_cache();

		$core = SPFW_Settings::group( 'core' );

		$this->assertTrue( $core['disable_random_content'] );

		// The unrelated choices in that payload are still the site's own.
		$this->assertFalse( $core['disable_emojis'] );
		$this->assertTrue( $core['disable_wp_sitemaps'] );
	}

	/**
	 * An explicit opt-out is stored as false rather than dropped, so the settings
	 * screen can show the switch off after a save instead of flipping it back on.
	 */
	public function test_sanitize_keeps_an_explicit_opt_out() {
		$clean = SPFW_Settings::sanitize(
			array(
				'core' => array( 'disable_random_content' => false ),
			)
		);

		$this->assertFalse( $clean['core']['disable_random_content'] );

		$clean = SPFW_Settings::sanitize(
			array(
				'core' => array( 'disable_random_content' => true ),
			)
		);

		$this->assertTrue( $clean['core']['disable_random_content'] );
	}

	/**
	 * The default settings attach core's kill switch through register(), which is
	 * what the boot order actually calls — a method nobody calls would pass a
	 * settings test and still ship the feature enabled. Applying the recorded
	 * callback the way WordPress does must yield false: a truthy callback would
	 * leave the feature fully enabled behind a toggle reading "on".
	 */
	public function test_register_attaches_core_s_kill_switch() {
		$this->register_core_module();

		$callbacks = $this->attached_filters( 'wp_enable_random_content_redirect' );

		$this->assertCount( 1, $callbacks, 'exactly one filter on the core switch.' );
		$this->assertSame( '__return_false', $callbacks[0] );
		$this->assertFalse( (bool) call_user_func( $callbacks[0], true ) );
	}

	/**
	 * Random rule generation is gated on the same filter inside
	 * WP_Rewrite::random_rewrite_rules(), so the plugin must not add a second one.
	 */
	public function test_random_rewrite_rules_filter_is_not_duplicated() {
		$this->register_core_module();

		$this->assertSame(
			array(),
			$this->attached_filters( 'random_rewrite_rules' ),
			'core already returns no random rewrite rules while wp_enable_random_content_redirect is false.'
		);
	}

	/**
	 * Opting out attaches nothing, so the site keeps WordPress' own behavior and
	 * this plugin is not on the path at all.
	 */
	public function test_opting_out_attaches_no_filter() {
		$this->register_core_module( array( 'disable_random_content' => false ) );

		$this->assertSame(
			array(),
			$this->attached_filters( 'wp_enable_random_content_redirect' )
		);
	}
}
