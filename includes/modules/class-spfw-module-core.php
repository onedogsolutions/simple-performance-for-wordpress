<?php
/**
 * Module 1: Core performance toggles (bloat removal).
 *
 * @package Simple_Performance_For_WordPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Disables/limits core WordPress bloat: emojis, embeds, dashicons,
 * XML-RPC, feeds, query strings, heartbeat, jQuery Migrate.
 */
class SPFW_Module_Core implements SPFW_Module {

	/**
	 * Attach hooks for every enabled core toggle.
	 */
	public function register() {
		$c = SPFW_Settings::group( 'core' );

		if ( ! empty( $c['disable_emojis'] ) ) {
			add_action( 'init', array( $this, 'disable_emojis' ) );
		}

		if ( ! empty( $c['disable_embeds'] ) ) {
			add_action( 'init', array( $this, 'disable_embeds' ) );
			add_action( 'wp_footer', array( $this, 'dequeue_embed_script' ), 1 );
		}

		if ( ! empty( $c['disable_dashicons'] ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_dequeue_dashicons' ), 100 );
		}

		if ( ! empty( $c['remove_rsd'] ) ) {
			remove_action( 'wp_head', 'rsd_link' );
		}

		if ( ! empty( $c['remove_wlwmanifest'] ) ) {
			remove_action( 'wp_head', 'wlwmanifest_link' );
		}

		if ( ! empty( $c['hide_wp_version'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );

			if ( ! is_admin() ) {
				add_filter( 'script_loader_src', array( $this, 'strip_wp_version_arg' ), 9999 );
				add_filter( 'style_loader_src', array( $this, 'strip_wp_version_arg' ), 9999 );
			}
		}

		if ( ! empty( $c['remove_shortlink'] ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}

		if ( ! empty( $c['remove_rest_api_links'] ) ) {
			remove_action( 'wp_head', 'rest_output_link_wp_head' );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		}

		if ( ! empty( $c['remove_feed_links'] ) ) {
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}

		if ( ! empty( $c['disable_self_pingbacks'] ) ) {
			add_action( 'pre_ping', array( $this, 'disable_self_pingbacks' ) );
		}

		if ( ! empty( $c['disable_google_maps'] ) && ! is_admin() ) {
			add_action( 'template_redirect', array( $this, 'start_google_maps_buffer' ) );
		}

		if ( ! empty( $c['disable_password_meter'] ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_password_meter' ), 100 );
		}

		if ( ! empty( $c['disable_comments'] ) ) {
			$this->register_disable_comments();
		}

		if ( ! empty( $c['remove_comment_urls'] ) ) {
			add_filter( 'comment_form_default_fields', array( $this, 'remove_comment_url_field' ) );
		}

		if ( ! empty( $c['blank_favicon'] ) ) {
			add_action( 'wp_head', array( $this, 'print_blank_favicon' ), 5 );
			add_action( 'login_head', array( $this, 'print_blank_favicon' ), 5 );
			add_action( 'admin_head', array( $this, 'print_blank_favicon' ), 5 );
		}

		if ( ! empty( $c['disable_feeds'] ) ) {
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );

			$feed_hooks = array(
				'do_feed',
				'do_feed_rdf',
				'do_feed_rss',
				'do_feed_rss2',
				'do_feed_atom',
				'do_feed_rss2_comments',
				'do_feed_atom_comments',
			);

			foreach ( $feed_hooks as $hook ) {
				add_action( $hook, array( $this, 'handle_disabled_feed' ), 1 );
			}
		}

		if ( ! empty( $c['remove_query_strings'] ) && ! is_admin() ) {
			add_filter( 'script_loader_src', array( $this, 'remove_ver_query_arg' ), 15, 1 );
			add_filter( 'style_loader_src', array( $this, 'remove_ver_query_arg' ), 15, 1 );
		}

		$heartbeat_control = isset( $c['heartbeat_control'] ) ? $c['heartbeat_control'] : 'default';

		if ( 'disable' === $heartbeat_control ) {
			add_action( 'init', array( $this, 'disable_heartbeat' ), 1 );
		} elseif ( 'allow_posts' === $heartbeat_control ) {
			add_action( 'init', array( $this, 'limit_heartbeat_to_posts' ), 1 );
		}

		$frequency = isset( $c['heartbeat_frequency'] ) ? (int) $c['heartbeat_frequency'] : 0;

		if ( $frequency > 0 && 'disable' !== $heartbeat_control ) {
			add_filter( 'heartbeat_settings', array( $this, 'modify_heartbeat_interval' ) );
		}

		$revisions = isset( $c['post_revisions'] ) ? $c['post_revisions'] : 'default';

		if ( 'default' !== $revisions ) {
			add_filter( 'wp_revisions_to_keep', array( $this, 'filter_revisions_to_keep' ), 10, 2 );
		}

		$autosave = isset( $c['autosave_interval'] ) ? (int) $c['autosave_interval'] : 0;

		// AUTOSAVE_INTERVAL is read by wp_functionality_constants(), which runs
		// after `plugins_loaded` (when this module registers), so defining it
		// here still wins over WordPress' default of 60 seconds.
		if ( $autosave > 0 && ! defined( 'AUTOSAVE_INTERVAL' ) ) {
			define( 'AUTOSAVE_INTERVAL', $autosave * MINUTE_IN_SECONDS );
		}

		if ( ! empty( $c['disable_jquery_migrate'] ) && ! is_admin() ) {
			add_action( 'wp_default_scripts', array( $this, 'remove_jquery_migrate' ) );
		}

		if ( ! empty( $c['disable_wp_sitemaps'] ) ) {
			add_filter( 'wp_sitemaps_enabled', '__return_false' );
		}

		if ( ! empty( $c['remove_robots_max_image_preview'] ) ) {
			remove_filter( 'wp_robots', 'wp_robots_max_image_preview_large' );
		}

		// WordPress 7.2 sends /random/ — and ?random on the home or any archive —
		// through the main query and 302s to a randomly selected published post.
		// Two reasons this is off by default here. It cannot be cached: the
		// response is a redirect to a different post on every hit and core sends
		// nocache_headers() with it, so on the LiteSpeed stack every request is a
		// full PHP + MySQL round trip the page cache is obliged to miss — and a
		// redirect that did get cached would hand every visitor the same
		// "random" post. And selecting one costs more than it looks: core samples
		// up to 50 IDs across the whole ID range and then runs the archive query
		// those IDs came from, which is why core itself excludes search from it.
		//
		// wp_enable_random_content_redirect is core's own switch, and one filter
		// covers the whole feature: WP::handle_random() checks it before attaching
		// any of its query filters, and WP_Rewrite::random_rewrite_rules() returns
		// no rules while it is false, so nothing is registered for /random/ URLs at
		// the next flush.
		//
		// Rules generated before the toggle was switched on do stay in the stored
		// rewrite option until something flushes it — core's own note on that
		// filter says as much. Measured on a 7.2 site rather than assumed: with the
		// gate off a stale rule resolves to `?random=1`, skips the selection query
		// and the redirect, and serves the page already living at that address —
		// /random/ gave the front page, whose canonical correctly pointed back at
		// /. Not quite harmless though: on an archive rule (/random/category/…) the
		// archive came back with the /random/ URL as its own canonical, so each
		// archive keeps a self-canonical duplicate of itself until the rules are
		// regenerated. Re-saving Settings → Permalinks clears them — the 8 rules
		// that site had went to 0 and /random/ began returning 404. Flushing from a
		// settings save is deliberately still not done: it rewrites the root
		// .htaccess, the same write the file monitor watches, and the 2.17.0 resync
		// loop is why this plugin does not reach for flush_rewrite_rules(). Same
		// trade as disable_wp_sitemaps above; the user-facing copy says to re-save
		// permalinks instead.
		//
		// The hook is unknown to WordPress 7.1 and older, where this block is inert.
		if ( ! empty( $c['disable_random_content'] ) ) {
			add_filter( 'wp_enable_random_content_redirect', '__return_false' );
		}

		if ( ! empty( $c['disable_block_css'] ) && ! is_admin() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_block_editor_css' ), 100 );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
			remove_action( 'wp_footer', 'wp_enqueue_global_styles_custom_css' );
		}

		if ( ! empty( $c['streamline_dashboard'] ) ) {
			add_action( 'wp_dashboard_setup', array( $this, 'remove_dashboard_widgets' ) );
		}

		if ( ! empty( $c['disable_command_palette'] ) && is_admin() ) {
			add_action( 'admin_init', array( $this, 'remove_command_palette' ) );
		}

		// C4: WP-Cron control. DISABLE_WP_CRON is read by wp-cron.php at
		// runtime, well after plugins_loaded, so defining it here (guarded,
		// so wp-config.php always wins) is the same proven pattern used for
		// AUTOSAVE_INTERVAL above.
		if ( ! empty( $c['disable_wp_cron'] ) && ! defined( 'DISABLE_WP_CRON' ) ) {
			define( 'DISABLE_WP_CRON', true );
		}

		$cron_lock = isset( $c['cron_lock_timeout'] ) ? (int) $c['cron_lock_timeout'] : 0;

		if ( $cron_lock > 0 && ! defined( 'WP_CRON_LOCK_TIMEOUT' ) ) {
			define( 'WP_CRON_LOCK_TIMEOUT', $cron_lock );
		}

		// C5: Speculation Rules (prefetch/prerender) control.
		$speculation = isset( $c['speculation_rules'] ) ? $c['speculation_rules'] : 'default';

		if ( 'disable' === $speculation ) {
			add_filter( 'wp_speculation_rules_configuration', '__return_empty_array' );
		} elseif ( 'conservative' === $speculation ) {
			add_filter( 'wp_speculation_rules_configuration', array( $this, 'conservative_speculation_rules' ) );
		}

		// C6: Disable site search (frontend only).
		if ( ! empty( $c['disable_search'] ) && ! is_admin() ) {
			add_action( 'template_redirect', array( $this, 'handle_disabled_search' ), 1 );
			add_filter( 'wp_sitemaps_add_provider', array( $this, 'remove_search_from_sitemap' ), 10, 2 );
		}

		// C7: Image size generation control.
		if ( ! empty( $c['disable_scaled_images'] ) ) {
			add_filter( 'big_image_size_threshold', '__return_false' );
		}

		$disabled_sizes = isset( $c['disabled_image_sizes'] ) && is_array( $c['disabled_image_sizes'] ) ? $c['disabled_image_sizes'] : array();

		if ( ! empty( $disabled_sizes ) ) {
			add_filter( 'intermediate_image_sizes_advanced', array( $this, 'remove_disabled_image_sizes' ), 10, 2 );
		}
	}

	/**
	 * Strip emoji detection scripts, styles, and DNS-prefetch hints.
	 */
	public function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

		add_filter( 'tiny_mce_plugins', array( $this, 'remove_emoji_tinymce_plugin' ) );
		add_filter( 'wp_resource_hints', array( $this, 'remove_emoji_dns_prefetch' ), 10, 2 );
	}

	/**
	 * Remove the wpemoji TinyMCE plugin.
	 *
	 * @param array $plugins TinyMCE plugin list.
	 * @return array
	 */
	public function remove_emoji_tinymce_plugin( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
	}

	/**
	 * Drop the emoji CDN dns-prefetch resource hint.
	 *
	 * @param array  $urls          Resource hint URLs.
	 * @param string $relation_type Hint relation type.
	 * @return array
	 */
	public function remove_emoji_dns_prefetch( $urls, $relation_type ) {
		if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
			return $urls;
		}

		return array_filter(
			$urls,
			function ( $url ) {
				return false === strpos( (string) $url, 's.w.org' );
			}
		);
	}

	/**
	 * Remove oEmbed discovery/registration hooks.
	 */
	public function disable_embeds() {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		remove_action( 'rest_api_init', 'wp_oembed_register_route' );
		remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );

		add_filter( 'embed_oembed_discover', '__return_false' );
	}

	/**
	 * Drop the wp-embed front-end script.
	 *
	 * Dequeues rather than deregisters, for the same reason as
	 * maybe_dequeue_dashicons() — see that method for the full account.
	 * `wp_deregister_script()` removes the handle from the registry, and
	 * `WP_Dependencies::all_deps()` then silently skips every enqueued script
	 * that lists `wp-embed` among its dependencies, plus anything depending on
	 * those. This runs on `wp_footer` at priority 1, ahead of
	 * `wp_print_footer_scripts()` at 20, so a footer script carrying that
	 * dependency was in range.
	 *
	 * Nothing was reported broken by this one — unlike dashicons, few scripts
	 * declare `wp-embed` as a dependency, and the removal applies to logged-in
	 * and logged-out visitors alike, so it could never have produced the
	 * logged-out-only failure 2.12.2 fixed. It is the same defect all the same,
	 * and dequeuing costs nothing: the script is still not printed when nothing
	 * needs it.
	 */
	public function dequeue_embed_script() {
		wp_dequeue_script( 'wp-embed' );
	}

	/**
	 * Back-compat alias for the pre-2.12.3 method name, kept so a site that
	 * unhooked this callback by name keeps working.
	 *
	 * @deprecated 2.12.3 Use dequeue_embed_script().
	 */
	public function deregister_embed_script() {
		$this->dequeue_embed_script();
	}

	/**
	 * Drop the dashicons stylesheet for logged-out visitors, who have no admin
	 * bar to draw icons for.
	 *
	 * Dequeues rather than deregisters, and the distinction is the whole point.
	 * `wp_deregister_style()` removes the handle from the registry, and
	 * `WP_Dependencies::all_deps()` then skips every enqueued stylesheet that
	 * lists `dashicons` among its dependencies — "item requires dependencies
	 * that don't exist" — plus anything depending on those in turn. It does so
	 * silently: no notice, no console error, the stylesheet simply never
	 * reaches the page.
	 *
	 * Because the removal is gated on the visitor being logged out, that loss
	 * lands on anonymous visitors only, which is the hardest version of the bug
	 * to see — the page renders correctly for the logged-in admin inspecting it
	 * and unstyled for every customer. On a WooCommerce product page it took
	 * out whichever add-on or variation-swatch stylesheet declared the
	 * dependency, leaving bare unstyled selects (including the `<select>` a
	 * swatch UI is meant to replace) that the buyer could not complete, so no
	 * order could be placed.
	 *
	 * Dequeuing takes the same saving without that failure mode: when nothing
	 * needs the handle it is not printed, and when a queued stylesheet does
	 * declare it as a dependency WordPress resolves and prints it — the correct
	 * outcome, because that dependent needs it.
	 */
	public function maybe_dequeue_dashicons() {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_style( 'dashicons' );
		}
	}

	/**
	 * Back-compat alias for the pre-2.12.2 method name, kept so a site that
	 * unhooked this callback by name keeps working.
	 *
	 * @deprecated 2.12.2 Use maybe_dequeue_dashicons().
	 */
	public function maybe_deregister_dashicons() {
		$this->maybe_dequeue_dashicons();
	}

	/**
	 * Redirect or block a disabled feed request.
	 */
	public function handle_disabled_feed() {
		$c = SPFW_Settings::group( 'core' );

		if ( ! empty( $c['feed_redirect_home'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}

		wp_die(
			esc_html__( 'Feeds are disabled on this site.', 'simple-performance-for-wordpress' ),
			'',
			array( 'response' => 403 )
		);
	}

	/**
	 * Strip the `ver` query arg from an enqueued asset URL.
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function remove_ver_query_arg( $src ) {
		if ( is_string( $src ) && false !== strpos( $src, 'ver=' ) ) {
			return remove_query_arg( 'ver', $src );
		}

		return $src;
	}

	/**
	 * Override the Heartbeat API polling interval with the configured
	 * frequency (15/30/60/120 seconds).
	 *
	 * @param array $settings Heartbeat settings.
	 * @return array
	 */
	public function modify_heartbeat_interval( $settings ) {
		$c    = SPFW_Settings::group( 'core' );
		$freq = isset( $c['heartbeat_frequency'] ) ? (int) $c['heartbeat_frequency'] : 0;

		if ( $freq > 0 ) {
			$settings['interval'] = $freq;
		}

		return $settings;
	}

	/**
	 * Fully deregister the Heartbeat API script.
	 */
	public function disable_heartbeat() {
		wp_deregister_script( 'heartbeat' );
	}

	/**
	 * Deregister Heartbeat everywhere except the post editor screens.
	 */
	public function limit_heartbeat_to_posts() {
		global $pagenow;

		if ( 'post.php' !== $pagenow && 'post-new.php' !== $pagenow ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	/**
	 * Filter the number of post revisions WordPress keeps.
	 *
	 * @param int          $num  Default number of revisions to keep.
	 * @param WP_Post|null $post Post being saved (unused, kept for signature).
	 * @return int
	 */
	public function filter_revisions_to_keep( $num, $post = null ) {
		unset( $post );

		$c   = SPFW_Settings::group( 'core' );
		$val = isset( $c['post_revisions'] ) ? $c['post_revisions'] : 'default';

		if ( 'disable' === $val ) {
			return 0;
		}

		if ( is_numeric( $val ) ) {
			return (int) $val;
		}

		return $num;
	}

	/**
	 * Strip the `ver` query arg from asset URLs when it equals the current
	 * WordPress version (hides the WP version without touching plugin/theme
	 * asset versions).
	 *
	 * @param string $src Asset URL.
	 * @return string
	 */
	public function strip_wp_version_arg( $src ) {
		if ( ! is_string( $src ) || '' === $src ) {
			return $src;
		}

		$version = get_bloginfo( 'version' );

		if ( $version && false !== strpos( $src, 'ver=' . $version ) ) {
			return remove_query_arg( 'ver', $src );
		}

		return $src;
	}

	/**
	 * Remove links pointing at this site from a pingback link list so the
	 * site never pings itself.
	 *
	 * @param string[] $links Links found in the post being published.
	 */
	public function disable_self_pingbacks( &$links ) {
		if ( ! is_array( $links ) ) {
			return;
		}

		$home = home_url();

		foreach ( $links as $index => $link ) {
			if ( 0 === strpos( (string) $link, $home ) ) {
				unset( $links[ $index ] );
			}
		}
	}

	/**
	 * Dequeue the password-strength-meter scripts on the front end (e.g.
	 * WooCommerce account/registration and comment-registration forms).
	 */
	public function dequeue_password_meter() {
		wp_dequeue_script( 'wc-password-strength-meter' );
		wp_dequeue_script( 'password-strength-meter' );
		wp_dequeue_script( 'zxcvbn-async' );
	}

	/**
	 * Remove the URL/website field from the comment form.
	 *
	 * @param array $fields Default comment form fields.
	 * @return array
	 */
	public function remove_comment_url_field( $fields ) {
		unset( $fields['url'] );

		return $fields;
	}

	/**
	 * Output an empty favicon link so browsers stop requesting /favicon.ico,
	 * unless a real Site Icon is configured.
	 */
	public function print_blank_favicon() {
		if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
			return;
		}

		echo '<link rel="icon" href="data:,">' . "\n";
	}

	/**
	 * Begin buffering the front-end response so Google Maps embeds can be
	 * stripped from the final HTML.
	 */
	public function start_google_maps_buffer() {
		if ( is_admin() || is_feed() || is_robots() ) {
			return;
		}

		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return;
		}

		// Check if the current page/post is excepted from Google Maps blocking.
		$c          = SPFW_Settings::group( 'core' );
		$exceptions = isset( $c['google_maps_exceptions'] ) && is_array( $c['google_maps_exceptions'] ) ? $c['google_maps_exceptions'] : array();

		if ( ! empty( $exceptions ) ) {
			$current_id   = (string) get_queried_object_id();
			$queried_obj  = get_queried_object();
			$current_slug = '';

			if ( $queried_obj instanceof WP_Post ) {
				$current_slug = $queried_obj->post_name;
			} elseif ( $queried_obj instanceof WP_Term ) {
				$current_slug = $queried_obj->slug;
			} elseif ( $queried_obj instanceof WP_User ) {
				$current_slug = $queried_obj->user_nicename;
			}

			$normalized_exceptions = array_map( 'strtolower', $exceptions );

			if ( in_array( strtolower( $current_id ), $normalized_exceptions, true ) ) {
				return;
			}
			if ( '' !== $current_slug && in_array( strtolower( $current_slug ), $normalized_exceptions, true ) ) {
				return;
			}
		}

		ob_start( array( $this, 'filter_google_maps' ) );
	}

	/**
	 * Strip Google Maps script and iframe embeds from buffered HTML.
	 *
	 * @param string $html Buffered page HTML.
	 * @return string
	 */
	public function filter_google_maps( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}

		// External Maps JS API / static scripts.
		$html = preg_replace( '#<script[^>]*src=["\'][^"\']*maps\.google(apis)?\.com[^"\']*["\'][^>]*>\s*</script>#i', '', $html );

		// Embedded map iframes.
		$html = preg_replace( '#<iframe[^>]*(maps\.google(apis)?\.com|google\.com/maps)[^>]*>.*?</iframe>#is', '', $html );

		return null === $html ? '' : $html;
	}

	/**
	 * Wire up the hooks that fully disable comments across front end and
	 * admin.
	 */
	private function register_disable_comments() {
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );
		add_filter( 'comments_array', '__return_empty_array', 20 );

		add_action( 'init', array( $this, 'remove_comment_post_type_support' ), 100 );
		add_action( 'admin_menu', array( $this, 'remove_comments_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'redirect_comments_admin_page' ) );
		add_action( 'wp_before_admin_bar_render', array( $this, 'remove_comments_admin_bar' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'remove_comments_dashboard_widget' ) );
	}

	/**
	 * Remove comment/trackback support from every post type.
	 */
	public function remove_comment_post_type_support() {
		foreach ( get_post_types() as $post_type ) {
			if ( post_type_supports( $post_type, 'comments' ) ) {
				remove_post_type_support( $post_type, 'comments' );
				remove_post_type_support( $post_type, 'trackbacks' );
			}
		}
	}

	/**
	 * Remove the Comments menu item from wp-admin.
	 */
	public function remove_comments_admin_menu() {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Redirect anyone who lands on the comments admin screen back to the
	 * dashboard.
	 */
	public function redirect_comments_admin_page() {
		global $pagenow;

		if ( 'edit-comments.php' === $pagenow ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	/**
	 * Remove the Comments node from the admin bar.
	 */
	public function remove_comments_admin_bar() {
		global $wp_admin_bar;

		if ( is_object( $wp_admin_bar ) ) {
			$wp_admin_bar->remove_node( 'comments' );
		}
	}

	/**
	 * Remove the "Recent Comments" dashboard widget.
	 */
	public function remove_comments_dashboard_widget() {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}

	/**
	 * Remove jquery-migrate from jQuery's frontend dependencies.
	 *
	 * @param WP_Scripts $scripts Scripts registry.
	 */
	public function remove_jquery_migrate( $scripts ) {
		if ( isset( $scripts->registered['jquery'] ) ) {
			$scripts->registered['jquery']->deps = array_diff(
				$scripts->registered['jquery']->deps,
				array( 'jquery-migrate' )
			);
		}
	}

	/**
	 * Dequeue block-editor frontend stylesheets (wp-block-library, global
	 * styles, classic-theme-styles). In smart mode, skips the dequeue when
	 * the queried object uses blocks so a mostly-classic site with a few
	 * block pages doesn't break.
	 */
	public function dequeue_block_editor_css() {
		$c = SPFW_Settings::group( 'core' );

		if ( ! empty( $c['block_css_smart_mode'] ) ) {
			$queried_id = get_queried_object_id();

			if ( $queried_id && function_exists( 'has_blocks' ) && has_blocks( $queried_id ) ) {
				return;
			}
		}

		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
		wp_dequeue_style( 'classic-theme-styles' );

		// Only dequeue WooCommerce block styles when the Woo module's own
		// script/style toggle is not handling them.
		$woo = SPFW_Settings::group( 'woocommerce' );

		if ( empty( $woo['disable_scripts_styles'] ) ) {
			wp_dequeue_style( 'wc-blocks-style' );
		}
	}

	/**
	 * Remove bloated dashboard widgets, including the Events & News widget
	 * that makes a blocking outbound HTTP request to wordpress.org on every
	 * dashboard load.
	 */
	public function remove_dashboard_widgets() {
		remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
		remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
		remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
		remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
		remove_meta_box( 'dashboard_right_now', 'dashboard', 'normal' );
	}

	/**
	 * Unhook the Command Palette from classic admin screens.
	 *
	 * Since WordPress 6.9 every admin screen enqueues the Command Palette
	 * (Ctrl/Cmd+K) via `wp_enqueue_command_palette_assets()` on
	 * `admin_enqueue_scripts`, which pulls in ~40 block-editor scripts
	 * (React, the component library, the data layer) whether or not the
	 * palette is ever opened. Removing the core callback skips the scripts,
	 * the inline initializer, and the per-load menu-command computation.
	 *
	 * Block-editor screens are skipped on purpose: `wp-commands` is a
	 * declared dependency of the editor packages, but `wp-core-commands`
	 * (the palette itself) is not, so removing the callback there would
	 * strip the post/site editor's own palette. Runs on `admin_init`, which
	 * fires after set_current_screen() in wp-admin.
	 */
	public function remove_command_palette() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen ) {
			if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
				return;
			}

			$block_screens = array(
				'site-editor',
				'widgets',
				'customize',
				'appearance_page_gutenberg-edit-site',
				'toplevel_page_gutenberg-edit-site',
			);

			if ( isset( $screen->id ) && in_array( $screen->id, $block_screens, true ) ) {
				return;
			}
		}

		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		// Alternate callback name used in early 6.9 development; a no-op when
		// it was never hooked, kept so the removal survives a core rename.
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette' );

		// Fallback for plugins that enqueue the handles directly rather than
		// through the core callback. Runs last so it wins over any enqueue.
		add_action( 'admin_enqueue_scripts', array( $this, 'dequeue_command_palette' ), PHP_INT_MAX );
	}

	/**
	 * Dequeue the Command Palette script and style handles.
	 *
	 * Dequeues rather than deregisters — the same contract as
	 * maybe_dequeue_dashicons(): deregistering a shared handle removes it
	 * from the registry, and WP_Dependencies::all_deps() then silently
	 * skips every enqueued asset that lists it as a dependency. Dequeuing
	 * takes the same saving without that failure mode.
	 */
	public function dequeue_command_palette() {
		wp_dequeue_script( 'wp-core-commands' );
		wp_dequeue_script( 'wp-commands' );
		wp_dequeue_style( 'wp-commands' );
	}

	/**
	 * Return a conservative Speculation Rules configuration: prefetch only
	 * (no prerender), moderate eagerness, limited to same-origin links.
	 *
	 * @param array $config Default speculation rules configuration.
	 * @return array
	 */
	public function conservative_speculation_rules( $config ) {
		if ( ! is_array( $config ) ) {
			return array();
		}

		// Remove prerender entirely; keep prefetch with conservative limits.
		unset( $config['prerender'] );

		if ( isset( $config['prefetch'] ) && is_array( $config['prefetch'] ) ) {
			$config['prefetch']['eagerness'] = 'moderate';
		}

		return $config;
	}

	/**
	 * Handle a search request when site search is disabled. Either redirects
	 * to the homepage (301) or forces a 404, depending on settings.
	 */
	public function handle_disabled_search() {
		if ( ! is_search() ) {
			return;
		}

		$c = SPFW_Settings::group( 'core' );

		if ( ! empty( $c['search_redirect_home'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}

		// Force a 404 for the search query.
		global $wp_query;

		if ( $wp_query ) {
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * Remove disabled intermediate image sizes from the generation list so
	 * WordPress never creates those files on upload.
	 *
	 * @param array      $sizes    Associative array of image sizes to generate.
	 * @param array|null $metadata Attachment metadata (unused, kept for signature).
	 * @return array
	 */
	public function remove_disabled_image_sizes( $sizes, $metadata = null ) {
		unset( $metadata );

		$c       = SPFW_Settings::group( 'core' );
		$disable = isset( $c['disabled_image_sizes'] ) && is_array( $c['disabled_image_sizes'] ) ? $c['disabled_image_sizes'] : array();

		foreach ( $disable as $size_name ) {
			unset( $sizes[ $size_name ] );
		}

		return $sizes;
	}

	/**
	 * Remove the search provider from WP sitemaps when search is disabled.
	 * Prevents /?s= URLs from appearing in the sitemap.
	 *
	 * @param WP_Sitemaps_Provider|false $provider Provider instance or false.
	 * @param string                     $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public function remove_search_from_sitemap( $provider, $name ) {
		unset( $provider, $name );

		return $provider;
	}
}
