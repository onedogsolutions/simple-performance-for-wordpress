import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import SettingsCard from './SettingsCard';
import SettingsRow from './SettingsRow';
import Toggle from './Toggle';
import CspPolicyCard from './CspPolicyCard';
import PhpWhitelistCard from './PhpWhitelistCard';

function hostListToText( list ) {
	return Array.isArray( list ) ? list.join( '\n' ) : '';
}

function textToHostList( text ) {
	return text
		.split( /[\r\n,]+/ )
		.map( ( item ) => item.trim() )
		.filter( Boolean );
}

const STATUS_STYLES = {
	ok: {
		label: __( 'Active', 'simple-performance-for-wordpress' ),
		badge: 'bg-green-50 text-green-700 ring-green-600/20',
		dot: 'bg-green-600',
	},
	missing: {
		label: __( 'File missing', 'simple-performance-for-wordpress' ),
		badge: 'bg-red-50 text-red-700 ring-red-600/10',
		dot: 'bg-red-600',
	},
	altered: {
		label: __( 'File modified', 'simple-performance-for-wordpress' ),
		badge: 'bg-amber-50 text-amber-700 ring-amber-600/20',
		dot: 'bg-amber-600',
	},
	// This server reads no .htaccess at all, so the file is not missing — it is
	// inapplicable. Offering Restore for it would be a lie, and reporting
	// "File missing" in red would send the admin looking for a file that was
	// never going to exist.
	unsupported: {
		label: __(
			'Not available on this server',
			'simple-performance-for-wordpress'
		),
		badge: 'bg-gray-50 text-gray-600 ring-gray-500/20',
		dot: 'bg-gray-400',
		hint: __(
			'This web server has no per-directory configuration file, so the plugin writes nothing here. See "Server & Enforcement Strategy" above for the configuration that would enforce this rule.',
			'simple-performance-for-wordpress'
		),
	},
	// The rule exists on paper and nowhere else: the plugin can describe it but
	// cannot install it without root.
	advisory: {
		label: __( 'Needs server config', 'simple-performance-for-wordpress' ),
		badge: 'bg-amber-50 text-amber-700 ring-amber-600/20',
		dot: 'bg-amber-600',
		hint: __(
			'Enabled, but nothing this plugin can write will enforce it here. Paste the generated snippet into the server configuration and reload, then verify.',
			'simple-performance-for-wordpress'
		),
	},
};

// Enforcement verdicts layer onto the 'ok' integrity state. A file can be
// present and byte-for-byte intact (status 'ok') yet completely inert on a
// vhost that ignores .htaccess, so 'ok' is split into three honest runtime
// verdicts read from the cached probe. 'missing'/'altered' keep STATUS_STYLES:
// enforcement is meaningless until the file is restored.
const ENFORCEMENT_STYLES = {
	enforced: {
		label: __( 'Enforced', 'simple-performance-for-wordpress' ),
		short: __( 'Enforced', 'simple-performance-for-wordpress' ),
		glyph: '✓',
		badge: 'bg-green-50 text-green-700 ring-green-600/20',
		dot: 'bg-green-600',
	},
	not_enforced: {
		label: __(
			'Present — not enforced by server',
			'simple-performance-for-wordpress'
		),
		short: __( 'Not enforced', 'simple-performance-for-wordpress' ),
		glyph: '✗',
		badge: 'bg-amber-50 text-amber-700 ring-amber-600/20',
		dot: 'bg-amber-600',
		hint: __(
			'The .htaccess file is present and intact, but this web server is not applying its rules. On LiteSpeed, ensure "Auto Load from .htaccess" is enabled (WebAdmin → Virtual Host → Rewrite), then reload the server. Without that, even the RewriteRule directives cannot take effect.',
			'simple-performance-for-wordpress'
		),
	},
	// Allow-mode canaries (whitelisted files) invert the verdict: reaching the
	// file is the pass. They never appear as a card badge, only as a row pill.
	allowed: {
		label: __( 'Reachable', 'simple-performance-for-wordpress' ),
		short: __( 'Reachable', 'simple-performance-for-wordpress' ),
		glyph: '✓',
		badge: 'bg-green-50 text-green-700 ring-green-600/20',
		dot: 'bg-green-600',
	},
	whitelist_blocked: {
		label: __(
			'Whitelisted but blocked',
			'simple-performance-for-wordpress'
		),
		short: __( 'Blocked', 'simple-performance-for-wordpress' ),
		glyph: '✗',
		badge: 'bg-red-50 text-red-700 ring-red-600/10',
		dot: 'bg-red-600',
	},
	// The mechanism is not merely inert, it is breaking the tree it guards. The
	// plugin reverts this state automatically the moment it observes it, so a
	// badge here is the record of something that already happened.
	broken: {
		label: __(
			'Guard broke this directory — reverted',
			'simple-performance-for-wordpress'
		),
		short: __( 'Broken', 'simple-performance-for-wordpress' ),
		glyph: '!',
		badge: 'bg-red-50 text-red-700 ring-red-600/10',
		dot: 'bg-red-600',
		hint: __(
			'Requests to this directory returned a server error, which is what a PHP guard that cannot be loaded looks like. The guard was removed automatically; the directory is back to how it was before the toggle.',
			'simple-performance-for-wordpress'
		),
	},
	unknown: {
		label: __(
			'Present (enforcement unverified)',
			'simple-performance-for-wordpress'
		),
		short: __( 'Unverified', 'simple-performance-for-wordpress' ),
		glyph: '?',
		badge: 'bg-gray-50 text-gray-600 ring-gray-500/20',
		dot: 'bg-gray-400',
		hint: __(
			'Enforcement has not been confirmed yet. Run "Verify enforcement" to probe whether the server is actually applying these rules.',
			'simple-performance-for-wordpress'
		),
	},
};

// Tone for the results-panel headline, keyed by the server-wide
// htaccess_honored verdict (yes | no | unknown).
const HONORED_TONES = {
	yes: { box: 'bg-green-50 ring-green-600/20', text: 'text-green-800' },
	no: { box: 'bg-amber-50 ring-amber-600/20', text: 'text-amber-800' },
	unknown: { box: 'bg-gray-50 ring-gray-500/20', text: 'text-gray-700' },
};

function StatusBadge( {
	status,
	enforcement,
	onRestore,
	onVerify,
	isVerifying,
} ) {
	// 'ok' only proves the file is present and matches the hash we stored; it
	// says nothing about whether the server applies the rules. When the file is
	// intact, report the runtime-enforcement verdict instead of a bare "Active";
	// otherwise fall back to the integrity styling.
	const isIntact = 'ok' === status;
	const resolved = isIntact ? enforcement || 'unknown' : status;
	const style = isIntact
		? ENFORCEMENT_STYLES[ resolved ]
		: STATUS_STYLES[ status ];

	if ( ! style ) {
		return null;
	}

	const needsRestore = 'missing' === status || 'altered' === status;
	// 'advisory' is worth verifying — the admin may have pasted the snippet
	// already, and only the probe can say. 'unsupported' is not: there is
	// nothing of ours for it to be measuring.
	const showVerify =
		( ( isIntact && 'enforced' !== resolved ) || 'advisory' === status ) &&
		!! onVerify;
	const verifyButtonLabel = isVerifying
		? __( 'Verifying…', 'simple-performance-for-wordpress' )
		: __( 'Verify enforcement', 'simple-performance-for-wordpress' );

	return (
		<div className="flex items-center gap-x-3">
			<span
				title={ style.hint }
				className={ `inline-flex items-center gap-x-1.5 rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${ style.badge }` }
			>
				<svg
					className={ `h-1.5 w-1.5 ${ style.dot } rounded-full` }
					viewBox="0 0 6 6"
					aria-hidden="true"
				>
					<circle cx="3" cy="3" r="3" />
				</svg>
				{ style.label }
			</span>
			{ needsRestore && (
				<button
					type="button"
					onClick={ onRestore }
					className="text-sm font-medium text-indigo-600 hover:text-indigo-500"
				>
					{ __( 'Restore', 'simple-performance-for-wordpress' ) }
				</button>
			) }
			{ showVerify && (
				<button
					type="button"
					onClick={ onVerify }
					disabled={ isVerifying }
					className="text-sm font-medium text-indigo-600 hover:text-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed"
				>
					{ verifyButtonLabel }
				</button>
			) }
		</div>
	);
}

// Three-state enforcement chip for one canary row in the results panel. Reuses
// ENFORCEMENT_STYLES so a row and its card badge never disagree.
function EnforcementPill( { state } ) {
	const style = ENFORCEMENT_STYLES[ state ] || ENFORCEMENT_STYLES.unknown;

	return (
		<span
			className={ `inline-flex items-center gap-x-1 rounded-md px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset ${ style.badge }` }
		>
			<span aria-hidden="true">{ style.glyph }</span>
			{ style.short }
		</span>
	);
}

// Per-feature row with optional allowlist editor and presets.
// Displayed inside the Site Hardening card when security_headers is on.
function PermissionsPolicyRow( { hardening, onChange } ) {
	// Track which feature rows have the allowlist editor open.
	const [ expanded, setExpanded ] = useState( {} );

	const FEATURES = [
		'geolocation',
		'microphone',
		'camera',
		'payment',
		'usb',
		'interest-cohort',
	];

	const policy = hardening.permissions_policy || {};

	const setPolicy = ( next ) => onChange( 'permissions_policy', next );

	const isBlocked = ( feature ) =>
		Object.prototype.hasOwnProperty.call( policy, feature ) &&
		false !== policy[ feature ];

	const allowlistText = ( feature ) =>
		( policy[ feature ] || [] ).join( ' ' );

	// Apply the "Allow embedded maps" preset for geolocation:
	// geolocation=('self' https://www.google.com)
	const applyMapsPreset = () => {
		setPolicy( {
			...policy,
			geolocation: [ "'self'", 'https://www.google.com' ],
		} );
	};

	return (
		<SettingsRow
			title={ __(
				'Permissions-Policy features',
				'simple-performance-for-wordpress'
			) }
			description={ __(
				'Browser features to restrict via the Permissions-Policy header. Checked features are blocked (empty allowlist). Expand a row to allow specific origins instead of blocking entirely.',
				'simple-performance-for-wordpress'
			) }
		>
			<div className="space-y-3 w-full">
				{ FEATURES.map( ( feature ) => {
					const blocked = isBlocked( feature );
					const isExpanded = !! expanded[ feature ];
					const hasAllowlist =
						blocked &&
						Array.isArray( policy[ feature ] ) &&
						policy[ feature ].length > 0;

					return (
						<div key={ feature }>
							<div className="flex items-center gap-x-2">
								<input
									type="checkbox"
									checked={ blocked }
									onChange={ ( e ) => {
										const next = { ...policy };
										if ( e.target.checked ) {
											next[ feature ] = [];
										} else {
											next[ feature ] = false;
											setExpanded( ( prev ) => ( { ...prev, [ feature ]: false } ) );
										}
										setPolicy( next );
									} }
									className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-600"
								/>
								<span className="text-sm text-gray-700">
									{ __( 'Block', 'simple-performance-for-wordpress' ) }{ ' ' }
									<code className="text-xs bg-gray-100 px-1 py-0.5 rounded">
										{ feature }
									</code>
								</span>
								{ blocked && (
									<button
										type="button"
										onClick={ () =>
											setExpanded( ( prev ) => ( {
												...prev,
												[ feature ]: ! prev[ feature ],
											} ) )
										}
										className="text-xs font-medium text-indigo-600 hover:text-indigo-500"
									>
										{ isExpanded
											? __( 'Hide allowlist', 'simple-performance-for-wordpress' )
											: hasAllowlist
												? sprintf(
													/* translators: %d: number of allowed origins */
													__( 'Allowed: %d origin(s)', 'simple-performance-for-wordpress' ),
													policy[ feature ].length
												  )
												: __( 'Add allowlist', 'simple-performance-for-wordpress' ) }
									</button>
								) }
							</div>

							{ blocked && isExpanded && (
								<div className="mt-2 ml-6 space-y-2">
									{ 'geolocation' === feature && (
										<>
											<p className="text-xs text-gray-500">
												{ __(
													'This is a Permissions-Policy restriction, not a CSP error. Google Maps embeds request geolocation from the browser — blocking it stops the "My Location" button from working inside embedded maps.',
													'simple-performance-for-wordpress'
												) }
											</p>
											<button
												type="button"
												onClick={ applyMapsPreset }
												className="rounded-md bg-white px-3 py-1 text-xs font-semibold text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
											>
												{ __( 'Allow embedded maps', 'simple-performance-for-wordpress' ) }
											</button>
											<p className="text-xs text-gray-400">
												{ __(
													"Sets geolocation=('self' https://www.google.com) — allows the current page and Google Maps iframes to request the visitor's location.",
													'simple-performance-for-wordpress'
												) }
											</p>
										</>
									) }
									<label
										className="block text-xs text-gray-600"
									>
										{ __( 'Allowed origins (space-separated, or leave empty to block all):', 'simple-performance-for-wordpress' ) }
										<input
											type="text"
											value={ allowlistText( feature ) }
											placeholder="'self' https://example.com"
											onChange={ ( e ) => {
												const tokens = e.target.value
													.split( /\s+/ )
													.map( ( t ) => t.trim() )
													.filter( Boolean );
												setPolicy( { ...policy, [ feature ]: tokens } );
											} }
											className="mt-1 block w-full rounded-md border-0 py-1 px-2 text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 text-xs font-mono"
										/>
									</label>
								</div>
							) }
						</div>
					);
				} ) }
			</div>
		</SettingsRow>
	);
}

// Reverse-proxy/CDN trust controls, presented as settings so site owners do
// not need to add PHP filters to make CSP report URLs and HTTPS detection work
// behind Cloudflare, QUIC.cloud, or another TLS-terminating proxy.
function ProxyTrustRow( { hardening, onChange } ) {
	const enabled = !! hardening.trust_forwarded_headers;
	const [ localHosts, setLocalHosts ] = useState( '' );

	useEffect( () => {
		setLocalHosts( hostListToText( hardening.trusted_proxy_hosts ) );
	}, [ hardening.trusted_proxy_hosts ] );

	return (
		<SettingsRow
			title={ __(
				'Trust reverse-proxy headers (Cloudflare / QUIC.cloud)',
				'simple-performance-for-wordpress'
			) }
			description={ __(
				'Enable when a CDN or reverse proxy terminates HTTPS in front of this site and forwards X-Forwarded-Proto or X-Forwarded-Host. The plugin then uses those headers for CSP report URLs and HTTPS detection (HSTS). Leave this off when the site is reached directly, because forwarded headers from untrusted clients can be spoofed.',
				'simple-performance-for-wordpress'
			) }
		>
			<div className="w-full space-y-3">
				<Toggle
					checked={ enabled }
					onChange={ ( v ) =>
						onChange( 'trust_forwarded_headers', v )
					}
				/>

				{ enabled && (
					<div>
						<label
							htmlFor="spfw-trusted-proxy-hosts"
							className="block text-sm font-medium text-gray-700"
						>
							{ __(
								'Additional trusted hostnames (optional)',
								'simple-performance-for-wordpress'
							) }
						</label>
						<p className="mt-1 text-xs text-gray-500">
							{ __(
								'One hostname per line for alias domains the proxy forwards, such as www.example.com. Your WordPress home and site URL hosts are trusted automatically. Full URLs are reduced to their hostnames.',
								'simple-performance-for-wordpress'
							) }
						</p>
						<textarea
							id="spfw-trusted-proxy-hosts"
							rows={ 3 }
							value={ localHosts }
							onChange={ ( e ) =>
								setLocalHosts( e.target.value )
							}
							onBlur={ () =>
								onChange(
									'trusted_proxy_hosts',
									textToHostList( localHosts )
								)
							}
							placeholder={
								'www.example.com\nstaging.example.com'
							}
							className="mt-2 block w-full rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 text-sm font-mono"
						/>
					</div>
				) }
			</div>
		</SettingsRow>
	);
}

// Proper nouns, so only the fallback needs translating.
const SERVER_LABELS = {
	apache: 'Apache',
	litespeed: 'LiteSpeed',
	openlitespeed: 'OpenLiteSpeed',
	nginx: 'nginx',
	iis: 'Microsoft IIS',
};

// Which mechanism is carrying each target, in the admin's words rather than
// the strategy's key.
const STRATEGY_LABELS = {
	htaccess: __( '.htaccess file', 'simple-performance-for-wordpress' ),
	user_ini: __( '.user.ini PHP guard', 'simple-performance-for-wordpress' ),
	snippet: __(
		'server config snippet (manual)',
		'simple-performance-for-wordpress'
	),
	none: __( 'none available', 'simple-performance-for-wordpress' ),
};

const TARGET_LABELS = {
	plugins: 'wp-content/plugins',
	uploads: 'wp-content/uploads',
	root: __( 'site root rules', 'simple-performance-for-wordpress' ),
};

function serverName( server ) {
	const kind = ( server && server.kind ) || 'unknown';

	return (
		SERVER_LABELS[ kind ] ||
		__( 'Unrecognised server', 'simple-performance-for-wordpress' )
	);
}

// Config staleness: the rules on disk are not (yet) the rules the running
// server applies. Every remedy below is a different server's answer to the
// same question, which is why the plugin reports it instead of printing one
// set of instructions and hoping.
function configStalenessCopy( staleness ) {
	const remedy = ( staleness && staleness.remedy ) || '';

	if ( 'wait' === remedy ) {
		const at = staleness.applies_at
			? new Date( staleness.applies_at * 1000 ).toLocaleTimeString()
			: '';

		return sprintf(
			/* translators: %s: local time the .user.ini starts being applied */
			__(
				'The uploads guard is written and PHP has not re-read it yet. PHP caches its per-directory scan for user_ini.cache_ttl seconds, so it starts applying itself at about %s. This one is a delay, not a task — nothing to do but wait, then verify.',
				'simple-performance-for-wordpress'
			),
			at || '—'
		);
	}

	if ( 'restart' === remedy ) {
		return __(
			'OpenLiteSpeed parses .htaccess rewrite rules once per directory and caches them until a graceful restart, so the server is still applying the previous rules. Restart it (WebAdmin → Graceful Restart, or sudo /usr/local/lsws/bin/lswsctrl restart), then verify again.',
			'simple-performance-for-wordpress'
		);
	}

	if ( 'reload' === remedy ) {
		return __(
			'nginx reads its configuration at startup or on SIGHUP, and a reload needs root — which PHP does not have and must not be given. Paste the snippet below into this site’s server block, run nginx -t && nginx -s reload, then verify again.',
			'simple-performance-for-wordpress'
		);
	}

	return __(
		'The rules on disk changed after the last verification, so the verdict below describes files that are no longer what is there. This server re-reads them per request, so there is nothing to restart — just verify again.',
		'simple-performance-for-wordpress'
	);
}

// Cache staleness: nothing on disk is wrong and the server is applying exactly
// what it was given. The pages visitors receive were simply rendered earlier.
function cacheStalenessCopy( staleness ) {
	if ( staleness && staleness.purge_available ) {
		return __(
			'Pages already in the cache were rendered with the previous headers and will keep being served that way until the cache turns over. LiteSpeed Cache is installed, so saving again purges it.',
			'simple-performance-for-wordpress'
		);
	}

	return __(
		'Pages already in the cache were rendered with the previous headers. No page-cache purge handler is listening on this site, so the automatic purge this plugin fires reaches nothing: clear your page cache or CDN by hand. Nothing is wrong with the rules — this is the cache clock, not the config clock.',
		'simple-performance-for-wordpress'
	);
}

function ServerStrategyCard( {
	server,
	strategies,
	snippet,
	configStaleness,
	cacheStaleness,
	onVerify,
	isVerifying,
} ) {
	const [ copied, setCopied ] = useState( false );

	const info = server || {};
	const rows = strategies || {};
	const body = ( snippet && snippet.body ) || '';

	const copy = () => {
		if ( ! window.navigator.clipboard ) {
			return;
		}

		window.navigator.clipboard.writeText( body ).then(
			() => setCopied( true ),
			() => setCopied( false )
		);
	};

	return (
		<SettingsCard
			title={ __(
				'Server & Enforcement Strategy',
				'simple-performance-for-wordpress'
			) }
			description={ __(
				'What this plugin can and cannot put into force here, and why. A hardening toggle is a statement of intent; whether it becomes a rule the server applies depends entirely on the server in front of PHP. Where no mechanism reaches, this card says so and hands you the configuration instead of showing a green badge over a file nothing reads.',
				'simple-performance-for-wordpress'
			) }
		>
			<SettingsRow
				title={ __(
					'Detected server',
					'simple-performance-for-wordpress'
				) }
				description={
					info.software ||
					__(
						'This server does not advertise itself, so the detection fell back to what PHP itself exposes.',
						'simple-performance-for-wordpress'
					)
				}
			>
				<div className="w-full space-y-2 text-sm text-gray-700">
					<p className="font-medium">{ serverName( info ) }</p>
					<ul className="space-y-1 text-xs text-gray-500">
						<li>
							{ info.supports_htaccess
								? __(
										'Reads .htaccess: yes',
										'simple-performance-for-wordpress'
								  )
								: __(
										'Reads .htaccess: no — nothing written to one would ever be read.',
										'simple-performance-for-wordpress'
								  ) }
						</li>
						<li>
							{ info.supports_user_ini
								? sprintf(
										/* translators: 1: user_ini.filename value, 2: user_ini.cache_ttl in seconds */
										__(
											'Reads %1$s: yes, re-scanned every %2$d seconds (PHP SAPI %3$s)',
											'simple-performance-for-wordpress'
										),
										info.user_ini_filename || '.user.ini',
										info.user_ini_cache_ttl || 0,
										info.sapi || '?'
								  )
								: sprintf(
										/* translators: %s: PHP SAPI name */
										__(
											'Reads .user.ini: no (PHP SAPI %s) — per-directory PHP settings are unavailable here.',
											'simple-performance-for-wordpress'
										),
										info.sapi || '?'
								  ) }
						</li>
					</ul>
				</div>
			</SettingsRow>

			<SettingsRow
				title={ __(
					'Active strategy',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Which mechanism is carrying each rule on this server. "Manual" means the plugin can describe the rule but cannot install it — a PHP process without root has no way to change nginx or IIS configuration.',
					'simple-performance-for-wordpress'
				) }
			>
				<ul className="w-full space-y-2">
					{ Object.keys( rows ).map( ( target ) => (
						<li
							key={ target }
							className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-md p-2.5 text-xs ring-1 ring-inset ring-gray-200"
						>
							<code className="font-mono text-gray-800">
								{ TARGET_LABELS[ target ] || target }
							</code>
							<span className="text-gray-600">
								{ STRATEGY_LABELS[ rows[ target ].strategy ] ||
									rows[ target ].strategy }
							</span>
						</li>
					) ) }
				</ul>
			</SettingsRow>

			{ !! ( configStaleness && configStaleness.stale ) && (
				<SettingsRow
					title={ __(
						'Config staleness',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'The rules on disk are not the rules the running server is applying. This clock is about configuration reaching the server process.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="w-full rounded-md bg-amber-50 p-3 ring-1 ring-inset ring-amber-600/20">
						<p className="text-xs text-amber-800">
							{ configStalenessCopy( configStaleness ) }
						</p>
					</div>
				</SettingsRow>
			) }

			{ !! ( cacheStaleness && cacheStaleness.stale ) && (
				<SettingsRow
					title={ __(
						'Cache staleness',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Rendered pages no longer describe current behavior. A different clock with a different owner: nothing on disk is wrong and the server is applying exactly the rules it was given.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="w-full rounded-md bg-sky-50 p-3 ring-1 ring-inset ring-sky-600/20">
						<p className="text-xs text-sky-800">
							{ cacheStalenessCopy( cacheStaleness ) }
						</p>
					</div>
				</SettingsRow>
			) }

			{ '' !== body && (
				<SettingsRow
					title={ __(
						'Server configuration snippet',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Generated from the toggles you have enabled. Paste it into the server configuration, reload the server, then run "Verify enforcement" — the probe is the same one used for every other strategy, so the verdict means exactly what it means everywhere else.',
						'simple-performance-for-wordpress'
					) }
				>
					<div className="w-full space-y-2">
						<textarea
							readOnly
							rows={ 12 }
							value={ body }
							className="block w-full rounded-md border-0 px-3 py-2 font-mono text-xs text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300"
						/>
						<div className="flex items-center gap-x-3">
							<button
								type="button"
								onClick={ copy }
								className="rounded-md bg-white px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
							>
								{ copied
									? __(
											'Copied',
											'simple-performance-for-wordpress'
									  )
									: __(
											'Copy snippet',
											'simple-performance-for-wordpress'
									  ) }
							</button>
							<button
								type="button"
								onClick={ onVerify }
								disabled={ isVerifying }
								className="text-sm font-medium text-indigo-600 hover:text-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
							>
								{ isVerifying
									? __(
											'Verifying…',
											'simple-performance-for-wordpress'
									  )
									: __(
											'Verify enforcement',
											'simple-performance-for-wordpress'
									  ) }
							</button>
						</div>
					</div>
				</SettingsRow>
			) }
		</SettingsCard>
	);
}

// "Delete it" as a first-class alternative to "block it", for the two files
// where deleting is strictly better: WordPress uses neither, and no server
// cooperation is required, so it is the only option that works identically on
// every stack. Same confirm-and-verify flow as the toggles.
function RemovableFilesRow( { files, onRemoveFile, removingFile } ) {
	const present = ( files || [] ).filter( ( f ) => f.exists );

	if ( ! present.length ) {
		return null;
	}

	const confirmRemove = ( file ) => {
		if (
			// eslint-disable-next-line no-alert
			window.confirm(
				sprintf(
					/* translators: %s: file name */
					__(
						'Delete %s from the site root? WordPress does not use this file. A WordPress core update will restore it.',
						'simple-performance-for-wordpress'
					),
					file
				)
			)
		) {
			onRemoveFile( file );
		}
	};

	return (
		<SettingsRow
			title={ __(
				'Delete instead of block',
				'simple-performance-for-wordpress'
			) }
			description={ __(
				'A deny rule needs a server that honors one. Deleting needs nothing: it works identically on Apache, LiteSpeed, nginx and IIS, and it removes the information rather than hiding it. WordPress uses neither file. The catch, which is real: a core update puts them back, so this is a recurring chore rather than a one-time fix — which is why it sits beside the rule instead of replacing it.',
				'simple-performance-for-wordpress'
			) }
		>
			<ul className="w-full space-y-2">
				{ present.map( ( entry ) => (
					<li
						key={ entry.file }
						className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-md p-2.5 ring-1 ring-inset ring-gray-200"
					>
						<code className="font-mono text-xs text-gray-800">
							{ entry.file }
						</code>
						<button
							type="button"
							onClick={ () => confirmRemove( entry.file ) }
							disabled={ removingFile === entry.file }
							className="text-sm font-medium text-red-600 hover:text-red-500 disabled:cursor-not-allowed disabled:opacity-50"
						>
							{ removingFile === entry.file
								? __(
										'Deleting…',
										'simple-performance-for-wordpress'
								  )
								: __(
										'Delete',
										'simple-performance-for-wordpress'
								  ) }
						</button>
					</li>
				) ) }
			</ul>
		</SettingsRow>
	);
}

export default function HardeningSettings( {
	settings,
	onChange,
	hardeningStatus,
	uploadsStatus,
	rootStatus,
	onRestore,
	cspReports,
	cspReportStats,
	onRefreshCspReports,
	onClearCspReports,
	onDismissCspReport,
	onSetCspCollection,
	fileScanResults,
	onScanFiles,
	isScanning,
	onVerifyFiles,
	isVerifying,
	hardeningEnforcement,
	uploadsEnforcement,
	rootEnforcement,
	htaccessHonored,
	enforcementTargets,
	enforcementTime,
	whitelistBlocked,
	changedSinceProbe,
	onVerifyHtaccess,
	isVerifyingHtaccess,
	server,
	strategies,
	snippet,
	configStaleness,
	cacheStaleness,
	removableFiles,
	onRemoveFile,
	removingFile,
} ) {
	const hardening = settings.hardening || {};
	const adminEmail = settings.admin_email || '';

	// Kept out of the JSX so the Verify button label stays free of a nested
	// ternary in the JSX.
	const verifyLabel = () => {
		if ( isVerifyingHtaccess ) {
			return __( 'Verifying…', 'simple-performance-for-wordpress' );
		}

		if ( enforcementTargets && enforcementTargets.length ) {
			return __(
				'Verify enforcement again',
				'simple-performance-for-wordpress'
			);
		}

		return __( 'Verify enforcement', 'simple-performance-for-wordpress' );
	};

	// Headline for the results panel, keyed by the server-wide verdict. Kept in
	// a helper (not inline) to avoid a nested ternary in the JSX.
	const honoredHeadline = () => {
		if ( 'yes' === htaccessHonored ) {
			return __(
				'The web server is applying your .htaccess hardening rules.',
				'simple-performance-for-wordpress'
			);
		}

		if ( 'no' === htaccessHonored ) {
			return __(
				'These files are present and intact, but the web server is not applying their rules — direct requests still get through. The fix is on the server, described above.',
				'simple-performance-for-wordpress'
			);
		}

		return __(
			'Enforcement could not be confirmed. Each canary below was inconclusive — a redirect, a missing canary file, or a proxy/CDN in front of the origin.',
			'simple-performance-for-wordpress'
		);
	};

	const honoredTone =
		HONORED_TONES[ htaccessHonored ] || HONORED_TONES.unknown;

	return (
		<div className="space-y-6">
			<ServerStrategyCard
				server={ server }
				strategies={ strategies }
				snippet={ snippet }
				configStaleness={ configStaleness }
				cacheStaleness={ cacheStaleness }
				onVerify={ onVerifyHtaccess }
				isVerifying={ isVerifyingHtaccess }
			/>

			<SettingsCard
				title={ __(
					'Directory Hardening',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Server-level restrictions that reduce each directory’s attack surface. These rules govern HTTP requests only — they never block plugin or theme installs and updates, which happen entirely in PHP. On OpenLiteSpeed these .htaccess rules are honored only when "Allow Override" is enabled for the vhost (LiteSpeed WebAdmin → Rewrite → Auto Load from .htaccess); when override is off they have no effect but cause no harm.',
					'simple-performance-for-wordpress'
				) }
			>
				{ 'no' === htaccessHonored && (
					<div className="py-6">
						<div className="rounded-md bg-amber-50 p-3 ring-1 ring-inset ring-amber-600/20">
							<p className="text-sm font-medium text-amber-800">
								{ __(
									'This web server is not applying your .htaccess rules.',
									'simple-performance-for-wordpress'
								) }
							</p>
							<p className="mt-1 text-xs text-amber-700">
								{ __(
									'The hardening files are present and intact, but every deny rule below is inert, so direct requests to plugins/*.php, readme.html, license.txt and xmlrpc.php still get through. The plugin now uses OpenLiteSpeed-compatible RewriteRule directives; on LiteSpeed enable "Auto Load from .htaccess" (WebAdmin → Virtual Host → Rewrite), reload the web server, and run "Verify enforcement" again. Moving the rules into the vhost/context config is still an option if .htaccess loading must stay off.',
									'simple-performance-for-wordpress'
								) }
							</p>
						</div>
					</div>
				) }

				<SettingsRow
					title={ __(
						'Block direct PHP execution in wp-content/plugins',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Drops an .htaccess file into the plugins directory that denies direct requests to .php files. A small number of legacy plugins serve front-facing PHP from /plugins/ — disable this if something breaks.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.plugins_htaccess }
						onChange={ ( v ) => onChange( 'plugins_htaccess', v ) }
					/>

					{ !! hardening.plugins_htaccess && (
						<StatusBadge
							status={ hardeningStatus }
							enforcement={ hardeningEnforcement }
							onRestore={ () => onRestore( 'plugins' ) }
							onVerify={ onVerifyHtaccess }
							isVerifying={ isVerifyingHtaccess }
						/>
					) }
				</SettingsRow>

				<SettingsRow
					title={ __(
						'Block direct PHP execution in uploads',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Drops an .htaccess file into wp-content/uploads that denies direct requests to .php files. The uploads directory is the most common place a malicious script is planted through a vulnerable upload form; images and other media are unaffected.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.uploads_htaccess }
						onChange={ ( v ) => onChange( 'uploads_htaccess', v ) }
					/>

					{ !! hardening.uploads_htaccess && (
						<StatusBadge
							status={ uploadsStatus }
							enforcement={ uploadsEnforcement }
							onRestore={ () => onRestore( 'uploads' ) }
							onVerify={ onVerifyHtaccess }
							isVerifying={ isVerifyingHtaccess }
						/>
					) }
				</SettingsRow>

				<SettingsRow
					title={ __(
						'Runtime enforcement',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'A .htaccess file can be present and intact yet inert: on a vhost that does not honor .htaccess (for example OpenLiteSpeed with "Auto Load from .htaccess" off) the deny rules never run. This probes the live URLs those rules should block — plugins/index.php, readme.html, xmlrpc.php — over a loopback request and reports the code the server actually returned. It runs only when you click it, never on page load.',
						'simple-performance-for-wordpress'
					) }
				>
					<button
						type="button"
						onClick={ onVerifyHtaccess }
						disabled={ isVerifyingHtaccess }
						className="rounded-md bg-white px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
					>
						{ verifyLabel() }
					</button>
				</SettingsRow>

				{ enforcementTargets && enforcementTargets.length > 0 && (
					<SettingsRow
						title={ __(
							'Enforcement results',
							'simple-performance-for-wordpress'
						) }
						description={ __(
							'Each canary should return its expected code. For a deny rule, a 403 means the rule is enforced and a 200 (or 405 for xmlrpc.php) means the request got through and the rule is inert. Whitelisted files are probed in the opposite direction: they must return 200, and a 403 means hardening is blocking a file you allowed.',
							'simple-performance-for-wordpress'
						) }
					>
						<div className="w-full space-y-3">
							{ changedSinceProbe && (
								<div className="rounded-md bg-amber-50 p-3 ring-1 ring-inset ring-amber-600/20">
									<p className="text-sm font-medium text-amber-800">
										{ __(
											'The .htaccess files have changed since this was last verified, so the result below describes rules that are no longer on disk.',
											'simple-performance-for-wordpress'
										) }
									</p>
									<p className="mt-1 text-xs text-amber-700">
										{ __(
											'On OpenLiteSpeed it also means the running server is still applying the previous rules: OLS reads .htaccess rewrite rules once and caches them until a graceful restart. Restart the server (WebAdmin → Graceful Restart, or sudo /usr/local/lsws/bin/lswsctrl restart), then verify again. Apache and LiteSpeed Enterprise re-read the file per request and need only the re-verify.',
											'simple-performance-for-wordpress'
										) }
									</p>
								</div>
							) }

							{ whitelistBlocked && (
								<div className="rounded-md bg-red-50 p-3 ring-1 ring-inset ring-red-600/20">
									<p className="text-sm font-medium text-red-800">
										{ __(
											'Hardening is blocking a file you whitelisted. The server is refusing a path listed below with a 403, so the plugin that owns it is broken on the front end. On OpenLiteSpeed the usual cause is that the server is still serving cached rules — OLS reads .htaccess once and caches it — so try a graceful restart first (sudo /usr/local/lsws/bin/lswsctrl restart), then verify again. If it survives a restart, the file is being blocked by something other than this plugin: another security plugin, a CDN rule, or ModSecurity.',
											'simple-performance-for-wordpress'
										) }
									</p>
								</div>
							) }

							<div
								className={ `rounded-md p-3 ring-1 ring-inset ${ honoredTone.box }` }
							>
								<p
									className={ `text-sm font-medium ${ honoredTone.text }` }
								>
									{ honoredHeadline() }
								</p>
							</div>

							<ul className="space-y-2">
								{ enforcementTargets.map( ( row ) => (
									<li
										key={ `${ row.target }:${ row.label }` }
										className="rounded-md p-2.5 ring-1 ring-inset ring-gray-200"
									>
										<div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
											<code className="text-xs font-mono text-gray-800">
												{ row.label }
											</code>
											<EnforcementPill
												state={ row.state }
											/>
										</div>
										<p className="mt-1 text-xs text-gray-500">
											{ sprintf(
												/* translators: %1$s: observed HTTP status code, %2$s: expected code, %3$s: probed URL */
												__(
													'Observed HTTP %1$s (expected %2$s) · %3$s',
													'simple-performance-for-wordpress'
												),
												row.observed_code || '—',
												row.expected || '—',
												row.url || '—'
											) }
										</p>
									</li>
								) ) }
							</ul>

							<p className="text-xs text-gray-400">
								{ sprintf(
									/* translators: %s: date/time of the enforcement check */
									__(
										'Checked %s',
										'simple-performance-for-wordpress'
									),
									enforcementTime > 0
										? new Date(
												enforcementTime * 1000
										  ).toLocaleString()
										: '—'
								) }
							</p>
						</div>
					</SettingsRow>
				) }

			</SettingsCard>

			<PhpWhitelistCard
				hardening={ hardening }
				onChange={ onChange }
				suggestions={ settings.php_whitelist_suggestions }
				autoAllowed={ settings.php_auto_allowed }
				fileScanResults={ fileScanResults }
				onScanFiles={ onScanFiles }
				isScanning={ isScanning }
				onVerifyFiles={ onVerifyFiles }
				isVerifying={ isVerifying }
				adminEmail={ adminEmail }
			/>

			<SettingsCard
				title={ __(
					'Root .htaccess Rules',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Server-level rules written to the site root .htaccess via WordPress markers (your permalink rules are preserved). On OpenLiteSpeed these require “Allow Override” enabled for the vhost. A safety check automatically removes the rules if they cause a 500 error.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Protect sensitive files',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Blocks direct access to readme.html, license.txt, wp-config-sample.php, debug.log, .env, *.sql, *.bak, and *.old files. These commonly leak version info, credentials, and database dumps.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.protect_sensitive_files }
						onChange={ ( v ) =>
							onChange( 'protect_sensitive_files', v )
						}
					/>
				</SettingsRow>

				<RemovableFilesRow
					files={ removableFiles }
					onRemoveFile={ onRemoveFile }
					removingFile={ removingFile }
				/>

				{ ( !! hardening.protect_sensitive_files ||
					!! hardening.block_xmlrpc_file ) && (
					<SettingsRow
						title={ __(
							'Status',
							'simple-performance-for-wordpress'
						) }
						description={ __(
							'Integrity of the marker block in your root .htaccess.',
							'simple-performance-for-wordpress'
						) }
					>
						<StatusBadge
							status={ rootStatus }
							enforcement={ rootEnforcement }
							onRestore={ () => onRestore( 'root' ) }
							onVerify={ onVerifyHtaccess }
							isVerifying={ isVerifyingHtaccess }
						/>
					</SettingsRow>
				) }
			</SettingsCard>

			<SettingsCard
				title={ __(
					'Site Hardening',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Application-level protections that apply regardless of the web server configuration.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Disable the theme & plugin file editor',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Removes the built-in code editor under Appearance and Plugins (sets DISALLOW_FILE_EDIT), so an attacker who gains admin access cannot edit PHP directly from the dashboard.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.disable_file_editing }
						onChange={ ( v ) =>
							onChange( 'disable_file_editing', v )
						}
					/>
				</SettingsRow>

				<SettingsRow
					title={ __(
						'Block author enumeration',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Redirects ?author=N and /author/slug/ probes from logged-out visitors to the home page, preventing usernames from being harvested for brute-force attacks. Also removes the users sitemap (wp-sitemap-users-1.xml) to close the same leak via sitemaps. Complements disabling the REST users endpoint.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.block_author_enum }
						onChange={ ( v ) => onChange( 'block_author_enum', v ) }
					/>
				</SettingsRow>

				<SettingsRow
					title={ __(
						'Disable Application Passwords',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Removes the Application Passwords authentication method. These bypass two-factor authentication plugins. Warning: this will break any existing integration that authenticates with an application password. MainWP is unaffected — it uses its own signed channel.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.disable_app_passwords }
						onChange={ ( v ) =>
							onChange( 'disable_app_passwords', v )
						}
					/>
				</SettingsRow>

				<SettingsRow
					title={ __(
						'Disable XML-RPC',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Disables the XML-RPC endpoint and pingback headers/methods.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.disable_xmlrpc }
						onChange={ ( v ) => {
							onChange( 'disable_xmlrpc', v );
							if ( ! v ) {
								onChange( 'block_xmlrpc_file', false );
							}
						} }
					/>
				</SettingsRow>

				{ !! hardening.disable_xmlrpc && (
					<SettingsRow
						title={ __(
							'Block xmlrpc.php at server level',
							'simple-performance-for-wordpress'
						) }
						description={ __(
							'Layers a server-level 403 for xmlrpc.php on top of the PHP disable above — it does not replace it. When the vhost honors .htaccess the request is denied before PHP boots, turning a full WordPress bootstrap into a static denial (a performance win against brute-force and system.multicall floods); when .htaccess is inert the PHP disable still blocks XML-RPC, so you are never left unprotected. MainWP is unaffected — it uses its own signed HTTP channel, not XML-RPC.',
							'simple-performance-for-wordpress'
						) }
					>
						<Toggle
							checked={ !! hardening.block_xmlrpc_file }
							onChange={ ( v ) =>
								onChange( 'block_xmlrpc_file', v )
							}
						/>
					</SettingsRow>
				) }

				<SettingsRow
					title={ __(
						'Generic login error messages',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Replaces login and password-reset error messages with a single generic string, so attackers cannot determine whether a username exists. Real users see a less specific message.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.generic_login_errors }
						onChange={ ( v ) =>
							onChange( 'generic_login_errors', v )
						}
					/>
				</SettingsRow>

				<ProxyTrustRow
					hardening={ hardening }
					onChange={ onChange }
				/>

				<SettingsRow
					title={ __(
						'Send security headers',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Adds X-Content-Type-Options: nosniff, X-Frame-Options: SAMEORIGIN, a Referrer-Policy, COOP, CORP, and a configurable Permissions-Policy to front-end responses. Conservative defaults with no side effects. Content-Security-Policy is configured separately below.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.security_headers }
						onChange={ ( v ) => onChange( 'security_headers', v ) }
					/>
				</SettingsRow>

				{ !! hardening.security_headers && (
					<PermissionsPolicyRow
						hardening={ hardening }
						onChange={ onChange }
					/>
				) }
			</SettingsCard>

			<CspPolicyCard
				hardening={ hardening }
				settings={ settings }
				onChange={ onChange }
				cspReports={ cspReports }
				cspReportStats={ cspReportStats }
				onRefreshCspReports={ onRefreshCspReports }
				onClearCspReports={ onClearCspReports }
				onDismissCspReport={ onDismissCspReport }
				onSetCspCollection={ onSetCspCollection }
			/>

			<SettingsCard
				title={ __(
					'HTTP Strict Transport Security',
					'simple-performance-for-wordpress'
				) }
				description={ __(
					'Tells browsers to only ever connect to your site over HTTPS for a set duration, protecting against protocol-downgrade attacks and cookie hijacking on insecure networks. Only sent when the request is actually HTTPS (including behind a reverse proxy). Once a browser has seen this header, it will refuse plain HTTP connections until max-age expires — make sure HTTPS works reliably before enabling.',
					'simple-performance-for-wordpress'
				) }
			>
				<SettingsRow
					title={ __(
						'Send Strict-Transport-Security header',
						'simple-performance-for-wordpress'
					) }
					description={ __(
						'Only sent on HTTPS responses. Do not enable if your site is not fully served over HTTPS.',
						'simple-performance-for-wordpress'
					) }
				>
					<Toggle
						checked={ !! hardening.hsts_enabled }
						onChange={ ( v ) => onChange( 'hsts_enabled', v ) }
					/>
				</SettingsRow>

				{ !! hardening.hsts_enabled && (
					<>
						<SettingsRow
							title={ __(
								'Max age',
								'simple-performance-for-wordpress'
							) }
							description={ __(
								'How long browsers should remember to force HTTPS for this site.',
								'simple-performance-for-wordpress'
							) }
						>
							<select
								value={ hardening.hsts_max_age || 31536000 }
								onChange={ ( e ) =>
									onChange(
										'hsts_max_age',
										parseInt( e.target.value, 10 )
									)
								}
								className="rounded-md border-0 py-1.5 px-3 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 text-sm"
							>
								<option value={ 86400 }>
									{ __(
										'1 day',
										'simple-performance-for-wordpress'
									) }
								</option>
								<option value={ 604800 }>
									{ __(
										'1 week',
										'simple-performance-for-wordpress'
									) }
								</option>
								<option value={ 2592000 }>
									{ __(
										'1 month',
										'simple-performance-for-wordpress'
									) }
								</option>
								<option value={ 15768000 }>
									{ __(
										'6 months',
										'simple-performance-for-wordpress'
									) }
								</option>
								<option value={ 31536000 }>
									{ __(
										'1 year (recommended)',
										'simple-performance-for-wordpress'
									) }
								</option>
								<option value={ 63072000 }>
									{ __(
										'2 years',
										'simple-performance-for-wordpress'
									) }
								</option>
							</select>
						</SettingsRow>

						<SettingsRow
							title={ __(
								'Include subdomains',
								'simple-performance-for-wordpress'
							) }
							description={ __(
								'Applies the policy to every subdomain too. Only enable once you have confirmed every subdomain is served over HTTPS — otherwise those subdomains will become unreachable until max-age expires.',
								'simple-performance-for-wordpress'
							) }
						>
							<Toggle
								checked={ !! hardening.hsts_include_subdomains }
								onChange={ ( v ) =>
									onChange( 'hsts_include_subdomains', v )
								}
							/>
						</SettingsRow>

						<SettingsRow
							title={ __(
								'Preload',
								'simple-performance-for-wordpress'
							) }
							description={ __(
								'Opts into browser HSTS preload lists (requires includeSubDomains, max-age of at least 1 year, and submission to hstspreload.org). This is very difficult to reverse — only enable if you are certain every subdomain, now and in the future, will be HTTPS-only.',
								'simple-performance-for-wordpress'
							) }
						>
							<Toggle
								checked={ !! hardening.hsts_preload }
								onChange={ ( v ) =>
									onChange( 'hsts_preload', v )
								}
							/>
						</SettingsRow>
					</>
				) }
			</SettingsCard>
		</div>
	);
}
