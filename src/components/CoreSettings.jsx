import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import SettingsCard from './SettingsCard';
import SettingsRow from './SettingsRow';
import Toggle from './Toggle';

const selectClass =
	'block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 text-sm sm:w-56';

const HEARTBEAT_CONTROL = [
	{
		value: 'default',
		label: __(
			'Default (WordPress behavior)',
			'simple-performance-for-wordpress'
		),
	},
	{
		value: 'disable',
		label: __( 'Disable everywhere', 'simple-performance-for-wordpress' ),
	},
	{
		value: 'allow_posts',
		label: __(
			'Only allow when editing posts/pages',
			'simple-performance-for-wordpress'
		),
	},
];

const HEARTBEAT_FREQUENCY = [
	{
		value: 0,
		label: __( 'Default', 'simple-performance-for-wordpress' ),
	},
	{
		value: 15,
		label: __( '15 seconds', 'simple-performance-for-wordpress' ),
	},
	{
		value: 30,
		label: __( '30 seconds', 'simple-performance-for-wordpress' ),
	},
	{
		value: 60,
		label: __( '60 seconds', 'simple-performance-for-wordpress' ),
	},
	{
		value: 120,
		label: __( '120 seconds', 'simple-performance-for-wordpress' ),
	},
];

const REVISION_OPTIONS = [
	{
		value: 'default',
		label: __( 'Default', 'simple-performance-for-wordpress' ),
	},
	{
		value: 'disable',
		label: __( 'Disable', 'simple-performance-for-wordpress' ),
	},
	...Array.from( { length: 30 }, ( _, i ) => ( {
		value: String( i + 1 ),
		label: String( i + 1 ),
	} ) ),
];

const AUTOSAVE_OPTIONS = [
	{
		value: 0,
		label: __( 'Default (1 minute)', 'simple-performance-for-wordpress' ),
	},
	{ value: 1, label: __( '1 minute', 'simple-performance-for-wordpress' ) },
	{ value: 2, label: __( '2 minutes', 'simple-performance-for-wordpress' ) },
	{ value: 3, label: __( '3 minutes', 'simple-performance-for-wordpress' ) },
	{ value: 4, label: __( '4 minutes', 'simple-performance-for-wordpress' ) },
	{ value: 5, label: __( '5 minutes', 'simple-performance-for-wordpress' ) },
];

const SPECULATION_OPTIONS = [
	{
		value: 'default',
		label: __(
			'Default (WordPress behavior)',
			'simple-performance-for-wordpress'
		),
	},
	{
		value: 'conservative',
		label: __(
			'Conservative (prefetch only, no prerender)',
			'simple-performance-for-wordpress'
		),
	},
	{
		value: 'disable',
		label: __( 'Disable entirely', 'simple-performance-for-wordpress' ),
	},
];

const CRON_LOCK_OPTIONS = [
	{
		value: 0,
		label: __( 'Default (60 seconds)', 'simple-performance-for-wordpress' ),
	},
	{ value: 60, label: __( '60 seconds', 'simple-performance-for-wordpress' ) },
	{
		value: 120,
		label: __( '120 seconds', 'simple-performance-for-wordpress' ),
	},
	{
		value: 300,
		label: __( '300 seconds (5 minutes)', 'simple-performance-for-wordpress' ),
	},
];

const IMAGE_SIZE_OPTIONS = [
	{
		value: '1536x1536',
		label: __( '1536×1536 (scaled)', 'simple-performance-for-wordpress' ),
	},
	{
		value: '2048x2048',
		label: __( '2048×2048 (scaled)', 'simple-performance-for-wordpress' ),
	},
	{
		value: 'medium_large',
		label: __(
			'medium_large (768px)',
			'simple-performance-for-wordpress'
		),
	},
];

export default function CoreSettings( { settings, onChange } ) {
	const core = settings.core || {};

	const [ searchQuery, setSearchQuery ] = useState( '' );
	const [ suggestions, setSuggestions ] = useState( [] );
	const [ isSearching, setIsSearching ] = useState( false );

	const selectedTokens = Array.isArray( core.google_maps_exceptions )
		? core.google_maps_exceptions
		: [];

	useEffect( () => {
		if ( ! searchQuery.trim() ) {
			setSuggestions( [] );
			return;
		}

		setIsSearching( true );
		const delayDebounce = setTimeout( () => {
			Promise.all( [
				apiFetch( {
					path: `/wp/v2/posts?search=${ encodeURIComponent(
						searchQuery
					) }&per_page=5`,
				} ).catch( () => [] ),
				apiFetch( {
					path: `/wp/v2/pages?search=${ encodeURIComponent(
						searchQuery
					) }&per_page=5`,
				} ).catch( () => [] ),
			] )
				.then( ( [ posts, pages ] ) => {
					const combined = [
						...posts.map( ( p ) => ( {
							id: p.id,
							title: p.title.rendered,
							slug: p.slug,
							type: 'post',
						} ) ),
						...pages.map( ( p ) => ( {
							id: p.id,
							title: p.title.rendered,
							slug: p.slug,
							type: 'page',
						} ) ),
					];
					const unique = [];
					const map = new Map();
					for ( const item of combined ) {
						if ( ! map.has( item.slug ) ) {
							map.set( item.slug, true );
							unique.push( item );
						}
					}
					setSuggestions( unique );
					setIsSearching( false );
				} )
				.catch( () => {
					setIsSearching( false );
				} );
		}, 300 );

		return () => clearTimeout( delayDebounce );
	}, [ searchQuery ] );

	const handleRemoveToken = ( token ) => {
		const next = selectedTokens.filter( ( t ) => t !== token );
		onChange( 'google_maps_exceptions', next );
	};

	const handleSelectSuggestion = ( item ) => {
		const tokenToAdd = item.slug || String( item.id );
		if ( ! selectedTokens.includes( tokenToAdd ) ) {
			const next = [ ...selectedTokens, tokenToAdd ];
			onChange( 'google_maps_exceptions', next );
		}
		setSearchQuery( '' );
		setSuggestions( [] );
	};

	const handleKeyDown = ( e ) => {
		if ( e.key === 'Enter' || e.key === ',' ) {
			e.preventDefault();
			const val = searchQuery.trim().toLowerCase();
			if ( val ) {
				const cleaned = val.replace( /[^a-z0-9_.-]/g, '' );
				if ( cleaned && ! selectedTokens.includes( cleaned ) ) {
					const next = [ ...selectedTokens, cleaned ];
					onChange( 'google_maps_exceptions', next );
				}
			}
			setSearchQuery( '' );
			setSuggestions( [] );
		}
	};

	const toggleRow = ( key, title, description ) => (
		<SettingsRow title={ title } description={ description }>
			<Toggle
				checked={ !! core[ key ] }
				onChange={ ( v ) => onChange( key, v ) }
			/>
		</SettingsRow>
	);

	// For toggles whose default is on. A settings payload written by an older
	// version has no key at all, and `!! undefined` would show the switch off
	// while the server applies the on-by-default behavior — `!== false` is the
	// same "absent means the new default" rule SPFW_Settings::get() applies.
	const toggleRowDefaultOn = ( key, title, description ) => (
		<SettingsRow title={ title } description={ description }>
			<Toggle
				checked={ core[ key ] !== false }
				onChange={ ( v ) => onChange( key, v ) }
			/>
		</SettingsRow>
	);

	return (
		<>
			<SettingsCard
				title={ __(
					'Head Cleanup',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Remove unused markup, scripts, and discovery links WordPress adds to your site header.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Disable block editor CSS',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Removes wp-block-library, global-styles, and classic-theme-styles from the frontend (~30–60 KB render-blocking CSS). For classic or page-builder themes. Global styles are site-wide and cannot be conditionally removed per-post.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="w-full space-y-3">
						<Toggle
							checked={ !! core.disable_block_css }
							onChange={ ( v ) =>
								onChange( 'disable_block_css', v )
							}
						/>

						{ !! core.disable_block_css && (
							<label
								htmlFor="spfw-block-css-smart-mode"
								className="flex items-center gap-x-2 text-sm text-gray-600"
							>
								<input
									id="spfw-block-css-smart-mode"
									type="checkbox"
									checked={
										!! core.block_css_smart_mode
									}
									onChange={ ( e ) =>
										onChange(
											'block_css_smart_mode',
											e.target.checked
										)
									}
									className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-600"
								/>
								{ __(
									'Smart mode: skip removal on pages that use blocks',
									'simple-performance-for-wordpress'
								) }
							</label>
						) }
					</div>
				</SettingsRow>
				{ toggleRow(
					'disable_emojis',
					__( 'Disable emojis', 'simple-performance-for-wordpress' ),
					__(
						'Removes emoji detection scripts, styles, and the s.w.org DNS-prefetch hint from the frontend and admin.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'disable_embeds',
					__( 'Disable embeds', 'simple-performance-for-wordpress' ),
					__(
						'Removes oEmbed discovery links and the wp-embed script.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'disable_dashicons',
					__(
						'Disable Dashicons for visitors',
						'simple-performance-for-wordpress'
					),
					__(
						'Stops loading the Dashicons stylesheet for logged-out visitors. A stylesheet that declares Dashicons as a dependency still gets it, so nothing else is dropped along with it.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'remove_rsd',
					__( 'Remove RSD link', 'simple-performance-for-wordpress' ),
					__(
						'Removes the Really Simple Discovery link from the site header.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'remove_wlwmanifest',
					__(
						'Remove Windows Live Writer manifest',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes the wlwmanifest link from the site header.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'remove_shortlink',
					__(
						'Remove shortlink',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes the shortlink tag from the header and HTTP headers.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'hide_wp_version',
					__(
						'Hide WordPress version',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes the generator meta tag and strips the WordPress version from core asset URLs.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'remove_rest_api_links',
					__(
						'Remove REST API header links',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes the REST API link tag and HTTP header. Does not disable the API — use the REST API tab for that.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'remove_robots_max_image_preview',
					__(
						'Remove robots max-image-preview',
						'simple-performance-for-wordpress'
					),
					__(
						'Strip the default max-image-preview:large directive WordPress adds to the robots meta tag.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'disable_wp_sitemaps',
					__(
						'Disable WP sitemaps',
						'simple-performance-for-wordpress'
					),
					__(
						'Disable the WordPress core XML sitemap (wp-sitemap.xml). Leave off if you rely on it; enable if your SEO plugin generates its own.',
						'simple-performance-for-wordpress'
					)
				) }
			</SettingsCard>

			<SettingsCard
				title={ __(
					'Feeds & Pingbacks',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Control RSS feeds, feed discovery links, XML-RPC, and self-pingbacks.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Disable RSS feeds',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Blocks all feed URLs (post, comment, category, etc.).',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! core.disable_feeds }
						onChange={ ( v ) => onChange( 'disable_feeds', v ) }
					/>
					{ !! core.disable_feeds && (
						<label
							htmlFor="spfw-feed-redirect-home"
							className="flex items-center gap-x-2 text-sm text-gray-600"
						>
							<input
								id="spfw-feed-redirect-home"
								type="checkbox"
								checked={ !! core.feed_redirect_home }
								onChange={ ( e ) =>
									onChange(
										'feed_redirect_home',
										e.target.checked
									)
								}
								className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-600"
							/>
							{ __(
								'Redirect feed requests to the homepage (otherwise shows a 403)',
								'simple-performance-for-wordpress'
							) }
						</label>
					) }
				</SettingsRow>
				{ toggleRow(
					'remove_feed_links',
					__(
						'Remove feed links',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes feed discovery links from the header without blocking the feed URLs themselves.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'disable_self_pingbacks',
					__(
						'Disable self pingbacks',
						'simple-performance-for-wordpress'
					),
					__(
						'Stops the site from sending pingbacks to itself when you link to your own posts.',
						'simple-performance-for-wordpress'
					)
				) }
			</SettingsCard>

			<SettingsCard
				title={ __(
					'Scripts & Assets',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Trim script dependencies, third-party embeds, and the WordPress Heartbeat API.',
					'simple-performance-for-wordpress'
				) }
			>
				{ toggleRow(
					'disable_jquery_migrate',
					__(
						'Disable jQuery Migrate',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes jquery-migrate from jQuery’s dependencies on the frontend.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'remove_query_strings',
					__(
						'Remove query strings from static assets',
						'simple-performance-for-wordpress'
					),
					__(
						'Strips ?ver= from enqueued scripts and styles. Low value under LiteSpeed Cache, which already caches by full URL — kept for completeness.',
						'simple-performance-for-wordpress'
					)
				) }
				<SettingsRow
					title={ __(
						'Disable Google Maps',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Strips Google Maps scripts and embedded map iframes from the frontend HTML. May not catch maps rendered entirely by JavaScript.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="w-full space-y-3">
						<Toggle
							checked={ !! core.disable_google_maps }
							onChange={ ( v ) =>
								onChange( 'disable_google_maps', v )
							}
						/>

						{ !! core.disable_google_maps && (
							<div className="space-y-1.5 sm:max-w-md">
								<label
									htmlFor="spfw-google-maps-exceptions"
									className="block text-xs text-gray-600 font-medium"
								>
									{ __(
										'Page exceptions (auto-populated as you type)',
										'simple-performance-for-wordpress'
									) }
								</label>
								<div className="relative">
									<div className="flex flex-wrap gap-2 p-1.5 min-h-[38px] rounded-md border border-gray-300 shadow-sm focus-within:ring-2 focus-within:ring-indigo-600 focus-within:border-indigo-600 bg-white">
										{ selectedTokens.map( ( token ) => (
											<span
												key={ token }
												className="inline-flex items-center gap-x-1 rounded bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-700 ring-1 ring-inset ring-indigo-600/20"
											>
												{ token }
												<button
													type="button"
													onClick={ () =>
														handleRemoveToken(
															token
														)
													}
													className="group h-3.5 w-3.5 rounded-sm hover:bg-indigo-200/50 flex items-center justify-center text-indigo-600 hover:text-indigo-900"
												>
													<span className="text-[10px] font-bold leading-none">
														×
													</span>
												</button>
											</span>
										) ) }
										<input
											id="spfw-google-maps-exceptions"
											type="text"
											value={ searchQuery }
											onChange={ ( e ) =>
												setSearchQuery( e.target.value )
											}
											onKeyDown={ handleKeyDown }
											placeholder={
												selectedTokens.length === 0
													? __(
															'Type to search page…',
															'simple-performance-for-wordpress'
													  )
													: ''
											}
											className="flex-1 min-w-[120px] border-0 p-0 text-sm focus:ring-0 text-gray-900 focus:outline-none"
										/>
									</div>

									{ ( suggestions.length > 0 ||
										isSearching ) && (
										<ul className="absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-md bg-white py-1 text-base shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none sm:text-sm border border-gray-200">
											{ isSearching ? (
												<li className="relative cursor-default select-none py-2 px-3 text-gray-500 italic">
													{ __(
														'Searching…',
														'simple-performance-for-wordpress'
													) }
												</li>
											) : (
												suggestions.map( ( item ) => (
													<li
														key={ `${ item.type }-${ item.id }` }
														onClick={ () =>
															handleSelectSuggestion(
																item
															)
														}
														className="relative cursor-pointer select-none py-2 pl-3 pr-9 text-gray-900 hover:bg-indigo-600 hover:text-white transition-colors duration-150"
													>
														<div className="flex items-center justify-between">
															<span className="font-medium truncate">
																{ item.title }
															</span>
															<span className="ml-2 text-xs text-gray-400">{ `(${ item.type }: ${ item.slug })` }</span>
														</div>
													</li>
												) )
											) }
										</ul>
									) }
								</div>
								<p className="text-[11px] text-gray-500">
									{ __(
										'Google Maps will still load on these pages. Press Enter or comma to add a custom slug.',
										'simple-performance-for-wordpress'
									) }
								</p>
							</div>
						) }
					</div>
				</SettingsRow>
				{ toggleRow(
					'disable_password_meter',
					__(
						'Disable password strength meter',
						'simple-performance-for-wordpress'
					),
					__(
						'Dequeues the zxcvbn password-strength scripts on front-end forms (e.g. registration and account pages).',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'disable_command_palette',
					__(
						'Disable Command Palette (admin)',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes the Ctrl/Cmd+K Command Palette and its ~40 block-editor scripts from classic admin screens (WordPress 6.9+). The post editor and site editor keep the palette. Speeds up every other wp-admin page.',
						'simple-performance-for-wordpress'
					)
				) }

				<SettingsRow
					title={ __(
						'Heartbeat API',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Controls the WordPress Heartbeat API, which drives autosave, post locking, and admin notifications.',
						'simple-performance-for-wordpress'
					) }
				>
					<select
						value={ core.heartbeat_control || 'default' }
						onChange={ ( e ) =>
							onChange( 'heartbeat_control', e.target.value )
						}
						className={ selectClass }
					>
						{ HEARTBEAT_CONTROL.map( ( mode ) => (
							<option key={ mode.value } value={ mode.value }>
								{ mode.label }
							</option>
						) ) }
					</select>

					{ core.heartbeat_control !== 'disable' && (
						<div className="w-full sm:w-56">
							<label
								htmlFor="spfw-heartbeat-frequency"
								className="block text-xs text-gray-600 mb-1"
							>
								{ __(
									'Frequency',
									'simple-performance-for-wordpress'
								) }
							</label>
							<select
								id="spfw-heartbeat-frequency"
								value={ core.heartbeat_frequency || 0 }
								onChange={ ( e ) =>
									onChange(
										'heartbeat_frequency',
										parseInt( e.target.value, 10 )
									)
								}
								className={ selectClass }
							>
								{ HEARTBEAT_FREQUENCY.map( ( freq ) => (
									<option
										key={ freq.value }
										value={ freq.value }
									>
										{ freq.label }
									</option>
								) ) }
							</select>
						</div>
					) }
				</SettingsRow>
			</SettingsCard>

			<SettingsCard
				title={ __( 'Comments', 'simple-performance-for-wordpress' ) }
				description={ __(
					'Reduce comment-related bloat and spam surface.',
					'simple-performance-for-wordpress'
				) }
			>
				{ toggleRow(
					'disable_comments',
					__(
						'Disable comments',
						'simple-performance-for-wordpress'
					),
					__(
						'Turns off comments site-wide: closes comment/ping status, hides existing comments, and removes the Comments admin menu, toolbar item, and dashboard widget.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'remove_comment_urls',
					__(
						'Remove comment author URLs',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes the website field from the comment form to cut spam incentive.',
						'simple-performance-for-wordpress'
					)
				) }
			</SettingsCard>

			<SettingsCard
				title={ __(
					'Database & Misc',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Tune post revisions and autosave, silence favicon 404s, and streamline the dashboard.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Limit post revisions',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Caps how many revisions WordPress stores per post. Applies going forward; does not delete existing revisions.',
						'simple-performance-for-wordpress'
					) }
				>
					<select
						value={ core.post_revisions || 'default' }
						onChange={ ( e ) =>
							onChange( 'post_revisions', e.target.value )
						}
						className={ selectClass }
					>
						{ REVISION_OPTIONS.map( ( opt ) => (
							<option key={ opt.value } value={ opt.value }>
								{ opt.label }
							</option>
						) ) }
					</select>
				</SettingsRow>

				<SettingsRow
					title={ __(
						'Autosave interval',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'How often the editor autosaves a draft.',
						'simple-performance-for-wordpress'
					) }
				>
					<select
						value={ core.autosave_interval || 0 }
						onChange={ ( e ) =>
							onChange(
								'autosave_interval',
								parseInt( e.target.value, 10 )
							)
						}
						className={ selectClass }
					>
						{ AUTOSAVE_OPTIONS.map( ( opt ) => (
							<option key={ opt.value } value={ opt.value }>
								{ opt.label }
							</option>
						) ) }
					</select>
				</SettingsRow>

				{ toggleRow(
					'blank_favicon',
					__(
						'Add blank favicon',
						'simple-performance-for-wordpress'
					),
					__(
						'Outputs an empty favicon link to stop /favicon.ico 404s, unless a Site Icon is set.',
						'simple-performance-for-wordpress'
					)
				) }
				{ toggleRow(
					'streamline_dashboard',
					__(
						'Streamline dashboard',
						'simple-performance-for-wordpress'
					),
					__(
						'Removes the Events & News, Quick Draft, Activity, Site Health, and At a Glance widgets. Eliminates the blocking outbound HTTP request to wordpress.org on every dashboard load.',
						'simple-performance-for-wordpress'
					)
				) }
			</SettingsCard>

			<SettingsCard
				title={ __(
					'Cron & Search',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Control WP-Cron behavior, public site search, and random-content redirects.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Disable WP-Cron',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Stops WordPress from spawning virtual cron jobs on every page load. Use only if you have a real system cron (e.g. `wp cron event run --due-now` every minute) configured on the server.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="w-full space-y-3">
						<Toggle
							checked={ !! core.disable_wp_cron }
							onChange={ ( v ) =>
								onChange( 'disable_wp_cron', v )
							}
						/>

						{ !! core.disable_wp_cron && (
							<div className="w-full sm:w-56">
								<label
									htmlFor="spfw-cron-lock-timeout"
									className="block text-xs text-gray-600 mb-1"
								>
									{ __(
										'Cron lock timeout',
										'simple-performance-for-wordpress'
									) }
								</label>
								<select
									id="spfw-cron-lock-timeout"
									value={ core.cron_lock_timeout || 0 }
									onChange={ ( e ) =>
										onChange(
											'cron_lock_timeout',
											parseInt( e.target.value, 10 )
										)
									}
									className={ selectClass }
								>
									{ CRON_LOCK_OPTIONS.map( ( opt ) => (
										<option
											key={ opt.value }
											value={ opt.value }
										>
											{ opt.label }
										</option>
									) ) }
								</select>
							</div>
						) }
					</div>
				</SettingsRow>

				<SettingsRow
					title={ __(
						'Disable site search',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Blocks public ?s= search queries on the frontend. Useful for sites where search is not needed and the query is an abuse vector.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="w-full space-y-3">
						<Toggle
							checked={ !! core.disable_search }
							onChange={ ( v ) =>
								onChange( 'disable_search', v )
							}
						/>

						{ !! core.disable_search && (
							<label
								htmlFor="spfw-search-redirect-home"
								className="flex items-center gap-x-2 text-sm text-gray-600"
							>
								<input
									id="spfw-search-redirect-home"
									type="checkbox"
									checked={
										!! core.search_redirect_home
									}
									onChange={ ( e ) =>
										onChange(
											'search_redirect_home',
											e.target.checked
										)
									}
									className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-600"
								/>
								{ __(
									'Redirect search requests to the homepage (otherwise returns 404)',
									'simple-performance-for-wordpress'
								) }
							</label>
						) }
					</div>
				</SettingsRow>
				{ toggleRowDefaultOn(
					'disable_random_content',
					__(
						'Disable random content redirects',
						'simple-performance-for-wordpress'
					),
					__(
						'WordPress 7.2 redirects /random/ — and ?random on any archive — to a randomly chosen post. That response can never be cached, and picking the post runs a fresh database query on every hit, so it is switched off here by default. The redirect stops as soon as you save. The /random/ address itself keeps showing the page it replaced until permalinks are re-saved under Settings → Permalinks, then it returns 404. Turn this off to restore the feature. No effect on WordPress 7.1 and older.',
						'simple-performance-for-wordpress'
					)
				) }
			</SettingsCard>

			<SettingsCard
				title={ __(
					'Speculation Rules',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Control the WordPress Speculative Loading API (prefetch/prerender). Prerendering can waste bandwidth on high-traffic sites.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Speculation Rules mode',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'WordPress 6.5+ injects a speculation-rules JSON script that prefetches and prerenders likely next pages. Conservative mode keeps prefetch but removes prerender. Disable removes the script entirely.',
						'simple-performance-for-wordpress'
					) }
				>
					<select
						value={ core.speculation_rules || 'default' }
						onChange={ ( e ) =>
							onChange( 'speculation_rules', e.target.value )
						}
						className={ selectClass }
					>
						{ SPECULATION_OPTIONS.map( ( opt ) => (
							<option key={ opt.value } value={ opt.value }>
								{ opt.label }
							</option>
						) ) }
					</select>
				</SettingsRow>
			</SettingsCard>

			<SettingsCard
				title={ __(
					'Image Sizes',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Reduce disk usage and upload time by preventing generation of rarely-used intermediate image sizes.',
					'simple-performance-for-wordpress'
				) }
			>
				{ toggleRow(
					'disable_scaled_images',
					__(
						'Disable scaled image generation',
						'simple-performance-for-wordpress'
					),
					__(
						'Prevents WordPress from creating the -scaled copy of images larger than 2560px. Saves significant disk space for photography or portfolio sites.',
						'simple-performance-for-wordpress'
					)
				) }

				<SettingsRow
					title={ __(
						'Disable intermediate sizes',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Select sizes to skip generating on upload. Applies going forward only; existing files are not deleted.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="space-y-2">
						{ IMAGE_SIZE_OPTIONS.map( ( opt ) => {
							const disabledSizes = Array.isArray(
								core.disabled_image_sizes
							)
								? core.disabled_image_sizes
								: [];
							const isChecked = disabledSizes.includes(
								opt.value
							);

							return (
								<label
									key={ opt.value }
									className="flex items-center gap-x-2 text-sm text-gray-700"
								>
									<input
										type="checkbox"
										checked={ isChecked }
										onChange={ ( e ) => {
											const next = e.target.checked
												? [
														...disabledSizes,
														opt.value,
												  ]
												: disabledSizes.filter(
														( s ) =>
															s !== opt.value
												  );
											onChange(
												'disabled_image_sizes',
												next
											);
										} }
										className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-600"
									/>
									{ opt.label }
								</label>
							);
						} ) }
					</div>
				</SettingsRow>
			</SettingsCard>
		</>
	);
}
