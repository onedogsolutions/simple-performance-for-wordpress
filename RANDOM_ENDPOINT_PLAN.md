# Plan — Disable the WordPress 7.2 Random API endpoint out of the box

**Target release:** 2.25.0 · **Module:** `SPFW_Module_RestApi` (Module 2) · **Effort:** ~½ day including live QA

> ## ⚠️ Step 0 outcome (2026-12-08) — the premise was wrong; read this before implementing from this file
>
> Step 0 was "read the real route off a WordPress 7.2 install before writing any
> matching code". Doing that **falsified the premise**: WordPress 7.2 ships no random
> REST route at all.
>
> Verified against `wordpress-7.2-no-content.zip` (`wp_version = '7.2'`):
>
> - `grep -rni random wp-includes/rest-api/` → no matches. No file in the package is
>   named for it. No `wp/v2/random` string anywhere in `wp-includes`, including
>   `blocks/` and `js/dist/`.
> - What 7.2 actually shipped is a **front-end redirect**: a `random` public query
>   variable (`class-wp.php`), rewrite rules under a `random` base
>   (`class-wp-rewrite.php::random_rewrite_rules()`), main-query selection (`query.php`,
>   `class-wp-query.php::is_random`), and `wp_random_content_redirect()` —
>   `nocache_headers()`, `X-Robots-Tag: noindex, follow`, `wp_redirect( $permalink, 302 )`.
>   `/random/`, `/random/category/news/`, `/random/author/name/` and `?random` on any
>   archive all select a post; only `randomable` post types qualify (`post` yes,
>   `page`/`attachment` no).
> - Core's kill switch: **`wp_enable_random_content_redirect`** (default true).
>   `WP::handle_random()` checks it before attaching any query filter, and
>   `WP_Rewrite::random_rewrite_rules()` returns no rules while it is false — so one
>   filter covers redirects, the selection query, and rule generation.
> - Cost model, from core's own code: up to 50 IDs sampled across the whole post-ID
>   range (max ID cached 10 minutes) plus the archive query those IDs came from, with a
>   cached "pool" fallback. Core excludes search from the feature for this reason.
>
> **What shipped instead of the design below:** `core.disable_random_content` (default
> **true**) on the **Core** tab, "Cron & Search" card — not a `restapi.*` key, and not a
> `rest_endpoints` matcher. Sections 2, 3 (D2–D5), 4.2, 4.3 and 5.1/5.4 below are
> **superseded**: they describe matching a REST route that does not exist, and
> implementing them would have shipped a toggle that matches nothing on any WordPress
> version while the feature that costs the queries stayed on.
>
> The parts that survived: D1 (default on for existing installs too, no migration — the
> merge in `SPFW_Settings::get()` does it), "prefer core's own kill-switch if one exists"
> (one did), the `!== false` UI rule for default-on keys, and the LiteSpeed cache
> question as the thing live QA exists to answer.
>
> Implementation, tests and the live QA are recorded as Step 20 in `STATE.md`. The QA ran
> on test.onedog.solutions (WordPress 7.2, PHP 8.3.37, LiteSpeed) on 2026-12-08 against a
> real 2.24.0 → 2.25.0 upgrade: the 302 fired before and 200s after with no settings write,
> the opt-out restored it, and one claim carried over from the design below — that stale
> `/random/` rewrite rules are harmless — was falsified and corrected. They are not: each
> archive keeps the `/random/` URL as its own canonical until permalinks are re-saved.

---

## 1. Goal

WordPress 7.2 registers a public REST endpoint that returns a random published post to
any caller. Add a first-class toggle in the plugin's **REST API** tab that turns that
endpoint off, and make the disabled state the **out-of-the-box default** — a site that
installs or updates to 2.25.0 does not serve the endpoint to anonymous visitors until an
admin says otherwise.

Why it belongs to this plugin, in the plugin's own terms:

- The response is by definition uncacheable, so on the target stack (OpenLiteSpeed +
  LiteSpeed Cache) every hit is a PHP + MySQL round trip. `ORDER BY RAND()`-style
  selection on a large `wp_posts` table is one of the cheapest ways to take a site down,
  and the endpoint is anonymously reachable — that is an amplification vector, not a
  feature most sites asked for.
- It adds an enumerable route to `/wp-json/`, which is exactly the surface Module 2
  already exists to shrink.
- It is a scraping convenience (walk a site's whole content archive without a sitemap).

The mechanism already exists: `disabled_namespaces` unregisters routes for anonymous
visitors (404, not 403) and honours `whitelist_routes`. What is missing is a **route-level
target with its own default-on switch and its own line in the UI** — a namespace prefix
cannot express "all of `wp/v2` except this one route", and burying the line in the
advanced textarea is not a default a user can see.

## 2. Step 0 — Discover the real route shape before writing any matching code

**Do not skip this and do not guess in code.** The endpoint's exact route, methods and
whether core ships its own kill-switch must be read off a real WordPress 7.2 install.
Neither of this repo's verification environments can answer it today: the connected
staging site (`staging.maddogproducts.com`) reports **WordPress 7.1.5**, and web research
from this build environment is unavailable. So Step 0 is: update the QA site
(`test.onedog.solutions`, where every recent release has been QA'd) to 7.2 and run, in order:

1. `wp core version` → must report 7.2.x.
2. Route discovery, every registered route containing the word:
   `wp eval 'foreach ( array_keys( rest_get_server()->get_routes() ) as $r ) { if ( false !== stripos( $r, "random" ) ) { echo $r, "\n"; } }'`
3. Methods and permission callback per route (from the anonymous index, to see what a
   scanner actually sees):
   `curl -s https://test.onedog.solutions/wp-json/ | tr ',' '\n' | grep -i random`
4. Core source, for the route registration **and** any filter core exposes to turn it off:
   `grep -rn "register_rest_route( 'wp/v2'" wp-includes/rest-api/ | grep -i random`
   `grep -rni "random" wp-includes/rest-api/ | grep -v "wp_rand\|random_(int|bytes|uuid)"`
5. Who consumes it — this decides Decision D2:
   `grep -rn "random" wp-includes/blocks/ wp-includes/js/dist/ | grep -i "rest\|wp/v2"`

Record the answers in STATE.md's decisions log: **exact route strings, HTTP methods,
whether core has an enable/disable filter, and whether any core block or editor script
requests the route from the front end.**

If core ships a native kill-switch (a `pre_`/enable filter on the registration), use it as
the primary mechanism and keep the unregistration below as the fallback for sites where a
plugin re-registers the route. Everything downstream of Step 0 is written to be
route-shape-agnostic, so a surprise route is a one-line constant edit, not a redesign.

## 3. Decisions

- **D1 — Default on for existing installs too, not just new ones.** `SPFW_Settings::get()`
  merges stored settings over `defaults()`, so a brand-new key with no migration takes its
  default everywhere. `disable_random_endpoint => true` therefore disables the endpoint on
  update as well as on install — which is what "out of the box" asks for. No migration
  block is needed (and none should be added; adding one to set it `false` for installs
  older than 2.25.0 is the alternative if we decide to be conservative). The changelog
  entry must say plainly that anonymous requests to the endpoint now 404.
- **D2 — Anonymous-only, following the module's existing exemption model.** Route removal
  stays behind `user_is_exempt()` (logged in + `edit_posts`), so an admin's browser and the
  settings screen never lose the route, and the threat that matters (anonymous
  enumeration/scraper load) is closed. This matches `disabled_namespaces` exactly, and the
  UI copy must say so rather than promise "disabled for everyone". **Contingency:** if Step
  0 shows a core block or front-end script fetching the route for logged-out visitors,
  flip the default to `false` for that release, ship the toggle opt-in, and note why — a
  default that visibly breaks a shipped core feature is a support queue, not a win.
- **D3 — Match on route segments, not a regex list.** Core route keys carry regex
  placeholders (`/wp/v2/posts/(?P<id>[\d]+)`), so an anchored pattern list needs maintaining
  every time core changes shape. Match structurally instead: strip the placeholder part,
  split on `/`, and treat the route as "the random endpoint" when **the namespace starts
  with `wp/`** and one path segment equals a known random marker (`random`,
  `random-post`, `random-posts`, `randomize`). Core-owned namespaces only — a lottery or
  giveaway plugin's `lottery/v1/random` must never be touched. Marker list stays filterable
  (`spfw_random_endpoint_markers`) so a future core rename is fixable without a release.
- **D4 — 404, not 403.** Reuse the module's existing `rest_no_route` response so a
  disabled route is indistinguishable from one that never existed. No new status code, no
  new error text.
- **D5 — `whitelist_routes` keeps overriding.** A site that deliberately wants the
  endpoint adds `wp/v2/random` to the existing whitelist textarea; no second whitelist.

**Trap to avoid:** do not reuse `route_in_list()` for the random match. That helper
*returns true for `spfw/v1` by design* (its own-namespace exemption), so using it as a
"does this route match" predicate would report every route as a match-or-whitelist in a way
that happens to work today and would break on contact. Add a separate
`route_is_random_endpoint()` predicate that never matches `spfw/v1`.

## 4. Implementation

### 4.1 `includes/class-spfw-settings.php`

`defaults()` → `restapi` group, alongside `require_auth`:

```php
'restapi'     => array(
	'require_auth'             => false,
	// WP 7.2's random-post endpoint is uncacheable and anonymously reachable;
	// off by default, see RANDOM_ENDPOINT_PLAN.md (D1).
	'disable_random_endpoint'  => true,
	'disabled_namespaces'      => array( … unchanged … ),
	'whitelist_routes'         => array( … unchanged … ),
),
```

`sanitize()` (next to line ~655):

```php
$clean['restapi']['disable_random_endpoint'] = self::to_bool(
	$restapi, 'disable_random_endpoint', $defaults['restapi']['disable_random_endpoint']
);
```

That is the whole settings change: no migration, no new option, no `uninstall.php` work.

### 4.2 `includes/modules/class-spfw-module-restapi.php`

```php
const RANDOM_ROUTE_MARKERS = array( 'random', 'random-post', 'random-posts', 'randomize' );
```

`register()` — attach the new case, and extend the auth-gate condition so the belt-and-
suspenders 404 covers the random route too (a route registered after the `rest_endpoints`
filter ran must still be refused):

```php
$random = ! empty( $r['disable_random_endpoint'] );

if ( ! empty( $r['disabled_namespaces'] ) ) {
	add_filter( 'rest_endpoints', array( $this, 'unregister_disabled_namespaces' ) );
}
if ( $random ) {
	add_filter( 'rest_endpoints', array( $this, 'unregister_random_routes' ) );
}
if ( ! empty( $r['require_auth'] ) || ! empty( $r['disabled_namespaces'] ) || $random ) {
	add_filter( 'rest_authentication_errors', array( $this, 'authenticate_request' ) );
}
```

New `unregister_random_routes( $endpoints )`: return unchanged when
`user_is_exempt()` (D2), else `unset()` every route for which
`route_is_random_endpoint( $route )` is true **and** the route is not in
`whitelist_routes` (D5).

New predicate, structural per D3:

```php
private function route_is_random_endpoint( $route ) {
	$route = ltrim( $route, '/' );

	if ( 0 !== strpos( $route, 'wp/' ) ) {
		return false; // core namespaces only
	}

	$path    = rtrim( preg_replace( '#\(.*$#', '', $route ), '/' );
	$markers = apply_filters( 'spfw_random_endpoint_markers', self::RANDOM_ROUTE_MARKERS );

	foreach ( array_slice( explode( '/', $path ), 1 ) as $segment ) {
		if ( in_array( strtolower( $segment ), $markers, true ) ) {
			return true;
		}
	}

	return false;
}
```

`authenticate_request()` — after the existing whitelist early-return and next to the
disabled-namespace 404, add the same-shaped 404 when `disable_random_endpoint` is on and
`route_is_random_endpoint( $route )` and `! user_is_exempt()`.

Keep the module's zero-cost property honest: for non-REST requests nothing runs. On a REST
request the gate now always runs one settings read (statically cached) plus a segment
compare; say so in the docblock rather than leaving the old "zero overhead" claim
unqualified.

### 4.3 `src/components/RestApiSettings.jsx`

One `SettingsRow` directly after "Require authentication", before the "Disable namespaces"
block:

```jsx
<SettingsRow
	title={ __( 'Disable random post endpoint', 'simple-performance-for-wordpress' ) }
	description={ __(
		'WordPress 7.2 added a public endpoint that hands out a random post to any ' +
		'caller. Its response can never be cached and it is a cheap target for ' +
		'scrapers and load attacks, so it is disabled out of the box. Logged-in ' +
		'users who can edit content keep access; to restore it for everyone, turn ' +
		'this off or add its route to the whitelist below.',
		'simple-performance-for-wordpress'
	) }
>
	<Toggle
		checked={ restapi.disable_random_endpoint !== false }
		onChange={ ( v ) => onChange( 'disable_random_endpoint', v ) }
	/>
</SettingsRow>
```

`!== false` (not `!!`) so the switch reads **on** for a stored settings payload written by
an older version that never carried the key — the same "absent means the new default"
semantics PHP applies. No change to `src/lib/settings-merge.js`: `restapi` is already a
persisted group and the diff is per-key.

### 4.4 Presets

Leave `get_presets()` alone unless D2 flips: with the default on, adding
`disable_random_endpoint => true` to Aggressive/Locked Down is a no-delta line that only
misleads later ("this preset is what turns it on").

## 5. Verification

### 5.1 PHPUnit — new `tests/Random_Endpoint_Test.php`

Model on `tests/Command_Palette_Test.php` (plain `TestCase`, bootstrap stubs).
`WP_Error` and `is_wp_error()` already exist in `tests/bootstrap.php`; expect to add stubs
for `apply_filters` usage on a filtered list (already present) and for
`$GLOBALS['wp']->query_vars['rest_route']` in the auth-gate tests.

1. `sanitize()` with an empty `restapi` input yields `disable_random_endpoint === true` —
   pins "off out of the box" (D1) so a later default flip has to break a test.
2. `sanitize()` honours an explicit `false`.
3. Predicate matches `wp/v2/random`, `wp/v2/random/(?P<id>[\d]+)`, `wp/v2/posts/random`,
   `wp-block-editor/v1/random`.
4. Predicate does **not** match `wp/v2/posts`, `wp/v2/users`, `spfw/v1/settings`,
   `lottery/v1/random`, `wp/v2/randomness` (segment equality, not substring — the case a
   naive `strpos` gets wrong).
5. `unregister_random_routes()` drops the route from a fake route table and leaves
   neighbours alone.
6. `whitelist_routes = array( 'wp/v2/random' )` keeps the route (D5).
7. An exempt user (`is_user_logged_in` + `edit_posts`) keeps the route (D2).
8. `authenticate_request()` returns a `WP_Error` with `rest_no_route` / status 404 for the
   random route and `null`/`true` for `wp/v2/posts`.
9. Toggle off ⇒ `register()` attaches neither filter for the random case.

### 5.2 Jest (optional, small)

`RestApiSettings` is not in the render smoke suite because it fetches on mount; if it is
added, `jest.mock( '@wordpress/api-fetch', … )` and assert the toggle mounts and calls
`onChange( 'disable_random_endpoint', false )` when clicked off, plus that a settings
payload **without** the key renders the toggle on (the `!== false` contract).

### 5.3 Static

`composer lint` on the touched files at the recorded baseline, `php -l`,
`npm run lint:js` on the touched component, `npm run build`, `php tools/make-pot.php`
(new strings).

### 5.4 Live QA on `test.onedog.solutions` (WP 7.2 + LiteSpeed), in order

1. **Default state, no interaction:** update to 2.25.0, save nothing. Anonymous
   `curl -i .../wp-json/<random route>` → 404; the route is absent from
   `curl -s .../wp-json/` index output.
2. **Neighbours untouched:** `wp/v2/posts`, the site's search/page routes and any
   whitelisted CF7/WooCommerce route still 200 anonymously.
3. **Admin exemption:** logged in as an editor/admin, the route still returns a post — and
   it still does after LiteSpeed has served a few anonymous 404s for that URL. **This is
   the interesting cache question:** confirm the anonymous 404 is not cached into the
   logged-in context (LiteSpeed's cookie-based custom cache should keep them apart; if it
   does leak, that is a real finding and D2 has to be revisited).
4. **Toggle off:** switch it off, save, purge, anonymous request serves a post again.
5. **Whitelist path:** toggle on + `wp/v2/random` in the whitelist → 200 anonymously.
6. **Interaction with `require_auth`:** with both on, anonymous gets the plugin's 401 (the
   auth gate runs first) — expected, and worth one line in the docs so it is not read as a
   bug.
7. **No PHP notice / Query Monitor error** on a REST request with the toggle on, and no
   change to the settings screen's other REST calls (`spfw/v1` still reachable with
   everything locked down — the always-exempt invariant).

## 6. Release choreography

1. Branch off `main`, implement Steps 0 → 4.2 → 4.3 → 5.
2. Version bump to **2.25.0** in all five places that carry it: plugin header `Version:`,
   `SPFW_VERSION`, `package.json`, `readme.txt` `Stable tag:`, changelog heading.
3. `readme.txt`: new bullet in the REST API feature list ("Disable the WordPress 7.2
   random post endpoint — on by default"), and a `= 2.25.0 =` changelog entry that states
   the behaviour change for existing installs (D1) in user words.
4. While in `readme.txt`: `Tested up to:` still reads **7.0** while 7.2 is current and
   7.1.5 is what our staging actually runs. Bump it to 7.2 as part of this release — it is
   the release whose whole subject is a 7.2 feature, so there is no better place to pay
   that debt.
5. `npm run build`, `php tools/make-pot.php`, `php tools/make-zip.php`; verify the ZIP file
   count/size is in the 31-file family and contains `build/`.
6. STATE.md per its Update protocol: new step row in Progress + `### Step 20 — Random API
   endpoint off by default (2.25.0)` with the Step 0 findings, Overall status, Last
   updated, Next action, and the decisions log. Commit STATE.md **in the same commit** as
   the code.
7. This plan file is dev-only: it is listed in `.distignore` so it cannot ride in a ZIP.

## 7. Risks and rollback

- **A front-end feature quietly depends on the endpoint** (theme or core block). Mitigated
  by Step 0 item 5 and QA item 3/4; the escape hatch is one toggle click, and the changelog
  names it.
- **404 cached into the logged-in context on LiteSpeed.** Explicit QA item 3; if real, the
  fix is scoping the removal to non-authenticated requests at the cache layer or shipping
  default-off — decided by evidence, not by prediction.
- **Route shape is not what we guessed.** Structural matching plus a filterable marker list
  means a new route needs a constant edit, not a rewrite; QA item 1 catches it before
  release because it runs against real 7.2 core.
- **Rollback:** the toggle itself is the rollback for the behaviour; reverting the release
  is three file reverts plus a stored-key no-op (an unknown key is dropped by `sanitize()`,
  so no cleanup is required).

## 8. Out of scope

- Disabling the endpoint by firewall/`.htaccess` rule (Module 3). It stays a PHP-layer
  concern so it behaves identically on nginx, OLS and Apache — the Step 18 lesson.
- LiteSpeed cache rule injection for "uncacheable REST routes" generally.
- Randomising anything (post order, `?orderby=rand`), and `?orderby=rand` abuse in
  `WP_Query` — separate problem, separate toggle if we ever want it.
- WordPress's `?random=…` query-arg variants **unless** Step 0 proves core shipped one; in
  that case add a `rest_pre_dispatch` guard returning the same 404, with its own test.
