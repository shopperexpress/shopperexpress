<?php
/**
 * Intice Nexus API Client
 *
 * Stateless HTTP client for the Intice Nexus vehicle API.
 * All responses are cached in WordPress transients.
 *
 * Usage:
 *   $client = \App\Components\Api\Intice_Api_Client::instance();
 *   $result = $client->get_vehicles( [ 'make' => 'Toyota', 'page' => 1 ] );
 *
 * @package Shopperexpress
 */

namespace App\Components\Api;

use App\Components\SOC\Modules\Api_Settings;

/**
 * Class Intice_Api_Client
 */
class Intice_Api_Client {

	const CACHE_TTL_VEHICLES = 10 * MINUTE_IN_SECONDS;
	const CACHE_TTL_VEHICLE  = 15 * MINUTE_IN_SECONDS;
	const CACHE_TTL_META     = 30 * MINUTE_IN_SECONDS;
	const CACHE_TTL_TEAM     = 30 * MINUTE_IN_SECONDS;
	const CACHE_PREFIX       = 'intice_api_';
	const CACHE_PREFIX_STALE = 'intice_stale_';
	const STALE_TTL          = 2 * HOUR_IN_SECONDS;

	/**
	 * "Last known good" copy of a vehicle list/count: written whenever a NON-empty result is
	 * stored, survives Flush/rebuild (not in the key registry on purpose) and is only dropped
	 * when an empty inventory has been confirmed. Last line of defence behind live + stale, so
	 * a Nexus outage or a half-finished import can never turn a real inventory into "0 units".
	 */
	const CACHE_PREFIX_LKG = 'intice_lkg_';
	const LKG_TTL          = 3 * DAY_IN_SECONDS;

	/**
	 * An empty vehicle list is only trusted once Nexus keeps returning it for this long
	 * (an import in progress, or a partial response, normally resolves well within this).
	 */
	const EMPTY_CONFIRM_SECONDS = 15 * MINUTE_IN_SECONDS;

	/**
	 * After a failed Nexus request, serve the last known good copy for this long instead of
	 * letting every visitor wait out another timeout.
	 */
	const FAILURE_BACKOFF = 60;

	/**
	 * Site-wide pause after Nexus answers 429 "Too Many Attempts": while it lasts, no GET
	 * request (visitor, cron regen or SOC build) reaches Nexus — every other list/VIN would
	 * just get another 429 and keep the rate-limit window from resetting. Retry-After is
	 * honoured when present, clamped to [RATE_LIMIT_MIN, RATE_LIMIT_MAX] seconds.
	 */
	const RATE_LIMIT_TRANSIENT = 'intice_rate_limited';
	const RATE_LIMIT_DEFAULT   = 60;
	const RATE_LIMIT_MIN       = 30;
	const RATE_LIMIT_MAX       = 600;

	/**
	 * Single-flight lock lifetime for a live (visitor-triggered) Nexus list fetch. A list is
	 * fetched page by page (see fetch_vehicle_list()), so this covers several TIMEOUT_LIVE
	 * pages; a crashed fetch can still only block the next one for this long.
	 */
	const FETCH_LOCK_TTL = 120;

	/**
	 * Vehicles per Nexus request when fetching a list (Nexus caps per_page at 100).
	 * mode=full is never used: Nexus builds it in one go, and a large "new" inventory
	 * (~860 vehicles ≈ 50 MB of JSON) fails there with a 500 or outlives our timeout,
	 * while a 100-vehicle page comes back in 3–7 s.
	 */
	const LIST_PAGE_SIZE = 100;

	/**
	 * Safety cap on pages per list (LIST_PAGE_SIZE × this = 20 000 vehicles), so a
	 * broken `last_page` can't turn one list fetch into an unbounded request loop.
	 */
	const LIST_MAX_PAGES = 200;

	/**
	 * Request timeout (seconds) for a live visitor request — kept short so a slow
	 * Nexus response doesn't hold up a page load. Applies per request (per list page).
	 */
	const TIMEOUT_LIVE = 15;

	/**
	 * Request timeout (seconds) for background/admin-initiated requests (WP-Cron
	 * regen, SOC "Build"/"Flush All") — nobody's page load is waiting on these, so
	 * it's safe to give Nexus more room. Applies per request (per list page).
	 */
	const TIMEOUT_BACKGROUND = 45;

	/**
	 * Option storing a registry of known cache keys (key => [group, expires_at]).
	 *
	 * Reading cache status via raw SQL against wp_options is blind whenever a
	 * persistent object cache (Redis/Memcached) is active, since transients then
	 * live in the object cache, not the options table. This registry is written
	 * in PHP at set-time and read back the same way regardless of storage backend,
	 * so status/flush stay correct on any hosting setup.
	 */
	const REGISTRY_OPTION = 'intice_api_cache_registry';

	/**
	 * Singleton instance.
	 *
	 * @var static|null
	 */
	private static ?self $instance = null;

	/**
	 * Set to true during background regen to bypass stale-cache fallback and force a fresh API fetch.
	 *
	 * @var bool
	 */
	private static bool $regenerating = false;

	/**
	 * Base API URL (without trailing slash, without /api/v1).
	 *
	 * @var string
	 */
	private string $base_url;

	/**
	 * API key for X-API-KEY header.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {
		$raw            = get_option( Api_Settings::OPTION_API_URL, '' );
		$this->base_url = rtrim( preg_replace( '#/api/v1$#', '', rtrim( $raw, '/' ) ), '/' );
		$this->api_key  = get_option( Api_Settings::OPTION_API_KEY, '' );
	}

	/**
	 * Return (or create) the singleton instance.
	 *
	 * @return static
	 */
	public static function instance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	// ─── Public API ───────────────────────────────────────────────────────────

	/**
	 * Get every vehicle matching the filters, as one list.
	 *
	 * Supported filters: make, model, trim, condition,
	 *   year_from, year_to, price_from, price_to, mileage_max,
	 *   sold, certified. (page/per_page/mode are ignored: the whole list is
	 *   always fetched, page by page — see fetch_vehicle_list().)
	 *
	 * @param array $filters Query parameters to forward to the API.
	 * @return array|WP_Error Decoded response array or WP_Error on failure.
	 */
	public function get_vehicles( array $filters = array() ) {
		// mode=full stays in the filters only as part of the cache key, which every
		// other list-cache reader derives the same way — it is not sent to Nexus.
		$filters['mode'] = 'full';

		$hash      = md5( serialize( $filters ) );
		$live_key  = self::CACHE_PREFIX . 'vehicles_' . $hash;
		$stale_key = self::CACHE_PREFIX_STALE . 'vehicles_' . $hash;
		$locked    = false;

		if ( ! self::$regenerating ) {
			if ( ! $this->is_cache_enabled() ) {
				return $this->fetch_vehicle_list( $filters, self::TIMEOUT_LIVE );
			}

			$cached = get_transient( $live_key );
			if ( false !== $cached ) {
				return $cached;
			}

			// Live copy expired: serve the stale one right away and refresh it in the
			// background, so a visitor's own request is never the one that has to hit
			// Nexus (and never the one that gets an error/empty answer from it).
			$stale = get_transient( $stale_key );
			if ( false !== $stale ) {
				self::schedule_vehicles_regen( $filters, $hash );

				return $stale;
			}

			// Neither live nor stale is left. Fall back to the last known good list when
			// Nexus just failed, or when another request is already fetching it
			// (single-flight) — only a cold cache with no history ever waits on Nexus.
			$last_good = $this->get_previous_list( $hash );

			if ( null !== $last_good && false !== get_transient( 'intice_fail_' . $hash ) ) {
				return $last_good;
			}

			$locked = self::acquire_lock( $hash );

			if ( ! $locked && null !== $last_good ) {
				return $last_good;
			}
		}

		$response = $this->fetch_vehicle_list( $filters, self::$regenerating ? self::TIMEOUT_BACKGROUND : self::TIMEOUT_LIVE );

		if ( $locked ) {
			self::release_lock( $hash );
		}

		if ( is_wp_error( $response ) ) {
			set_transient( 'intice_fail_' . $hash, 1, self::FAILURE_BACKOFF );
			self::log( sprintf( 'Intice vehicle list request failed (%s): %s — serving the last known list.', wp_json_encode( $filters ), $response->get_error_message() ) );

			$previous = $this->get_previous_list( $hash );
			$status   = (int) ( $response->get_error_data()['status'] ?? 0 );

			self::record_event(
				null !== $previous ? 'nexus_error' : 'cold_no_history',
				$filters['condition'] ?? 'all',
				( $status ? "HTTP {$status}: " : '' ) . $response->get_error_message(),
				null !== $previous
					? sprintf( /* translators: %d: vehicle count. */ __( 'Cached list (%d vehicles)', 'shopperexpress' ), count( $previous['data'] ) )
					: __( 'Nothing — 0 vehicles (not cached)', 'shopperexpress' )
			);

			return null !== $previous ? $previous : $response;
		}

		// Nexus answered 200 but with no vehicles while we hold a non-empty list: most
		// likely an import in progress or a partial response. Keep the good list, and
		// only accept the empty one once it has persisted (see reject_empty_list()).
		if ( $this->reject_empty_list( $filters, $response ) ) {
			set_transient( 'intice_fail_' . $hash, 1, self::FAILURE_BACKOFF );
			$previous = $this->get_previous_list( $hash );

			if ( null !== $previous ) {
				if ( self::$regenerating ) {
					return new \WP_Error(
						'intice_empty_suspicious',
						__( 'Nexus returned 0 vehicles while a non-empty inventory is cached; keeping the cached list until the empty result is confirmed.', 'shopperexpress' )
					);
				}

				// Brief live copy so the next visitors don't each re-ask Nexus.
				set_transient( $live_key, $previous, self::FAILURE_BACKOFF );

				return $previous;
			}
		}

		if ( self::$regenerating || $this->is_cache_enabled() ) {
			$this->store( $live_key, $stale_key, 'vehicles', self::CACHE_TTL_VEHICLES, $response );
			$this->remember_list( $hash, $response );
		}

		return $response;
	}

	/**
	 * Get a single vehicle by VIN.
	 *
	 * @param string $vin 17-character VIN.
	 * @return array|WP_Error Decoded response array or WP_Error on failure.
	 */
	public function get_vehicle( string $vin ) {
		$vin       = strtoupper( trim( $vin ) );
		$live_key  = self::CACHE_PREFIX . 'vehicle_' . $vin;
		$stale_key = self::CACHE_PREFIX_STALE . 'vehicle_' . $vin;
		// mode=full is required for Nexus to return images_primary/images_srp —
		// without it this endpoint omits those fields, which previously made
		// the Merchant Listing image unreliable on VDPs. (The list endpoint
		// returns them on every page without it — see fetch_vehicle_list().)
		$filters = array( 'mode' => 'full' );

		if ( ! self::$regenerating ) {
			if ( ! $this->is_cache_enabled() ) {
				return $this->request( 'GET', '/api/v1/vehicles/' . rawurlencode( $vin ), $filters, array(), self::TIMEOUT_LIVE );
			}

			$cached = get_transient( $live_key );
			if ( false !== $cached ) {
				return $cached;
			}

			$stale = get_transient( $stale_key );
			if ( false !== $stale ) {
				self::schedule_vdp_regen( $vin );

				return $stale;
			}
		}

		$response = $this->request( 'GET', '/api/v1/vehicles/' . rawurlencode( $vin ), $filters, array(), self::$regenerating ? self::TIMEOUT_BACKGROUND : self::TIMEOUT_LIVE );

		if ( is_wp_error( $response ) ) {
			// A 404 is Nexus authoritatively confirming the vehicle is gone — keep
			// serving the stale copy forever would turn a deleted vehicle into a
			// ghost VDP page until the stale entry's own ~2h TTL happens to lapse.
			// Any other error (timeout, 5xx, network) is treated as transient, so
			// still falls back to stale rather than taking down a working page.
			if ( 404 === (int) ( $response->get_error_data()['status'] ?? 0 ) ) {				delete_transient( $live_key );
				delete_transient( $stale_key );
				self::untrack_key( $live_key );
				self::untrack_key( $stale_key );

				return $response;
			}

			$stale = get_transient( $stale_key );

			return false !== $stale ? $stale : $response;
		}

		if ( self::$regenerating || $this->is_cache_enabled() ) {
			$this->store(
				$live_key,
				$stale_key,
				'vehicle',
				self::get_vdp_ttl(),
				$response,
				array( 'condition' => self::condition_of( (array) ( $response['data'] ?? array() ) ) )
			);
		}

		return $response;
	}

	/**
	 * Live TTL for per-VIN VDP cache entries — admin-configurable in SOC → API
	 * Settings (Api_Settings::OPTION_VDP_TTL), defaulting to CACHE_TTL_VEHICLE.
	 *
	 * @return int Seconds.
	 */
	public static function get_vdp_ttl(): int {
		$ttl = (int) get_option( Api_Settings::OPTION_VDP_TTL, self::CACHE_TTL_VEHICLE );

		return array_key_exists( $ttl, Api_Settings::get_vdp_ttl_options() ) ? $ttl : self::CACHE_TTL_VEHICLE;
	}

	/**
	 * Which VDP cache bucket ('new' or 'used') a vehicle belongs to.
	 *
	 * @param array $vehicle Nexus vehicle array.
	 * @return string 'new'|'used'
	 */
	public static function condition_of( array $vehicle ): string {
		return 'used' === strtolower( (string) ( $vehicle['condition'] ?? '' ) ) ? 'used' : 'new';
	}

	/**
	 * VINs from the already-cached vehicle list for a condition — reads the
	 * transient only (live, then stale), never hits Nexus. Lets SOC show
	 * "N of M cached" and the warm job pick its VINs without a network call.
	 *
	 * @param string $condition 'new'|'used'.
	 * @return string[] Uppercase VINs, empty when no list is cached.
	 */
	public static function get_cached_vins( string $condition ): array {
		// Same key derivation as get_vehicles()/commit_vehicles().
		$filters         = array( 'condition' => 'used' === $condition ? 'used' : 'new' );
		$filters['mode'] = 'full';
		$hash            = md5( serialize( $filters ) );

		$list = get_transient( self::CACHE_PREFIX . 'vehicles_' . $hash );
		if ( false === $list ) {
			$list = get_transient( self::CACHE_PREFIX_STALE . 'vehicles_' . $hash );
		}

		return self::extract_vins( is_array( $list ) ? $list : array() );
	}

	/**
	 * The still-valid (live, not stale) cached vehicle list for a condition, or
	 * null. Never hits Nexus.
	 *
	 * @param string $condition 'new'|'used'.
	 * @return array|null Full list response (`data`, `meta`, ...).
	 */
	public static function get_live_cached_list( string $condition ): ?array {
		$filters         = array( 'condition' => 'used' === $condition ? 'used' : 'new' );
		$filters['mode'] = 'full';

		$list = get_transient( self::CACHE_PREFIX . 'vehicles_' . md5( serialize( $filters ) ) );

		return is_array( $list ) ? $list : null;
	}

	/**
	 * Pull the VINs out of a Nexus vehicle-list response.
	 *
	 * @param array $response Response from get_vehicles()/fetch_vehicles_raw().
	 * @return string[]
	 */
	public static function extract_vins( array $response ): array {
		$vins = array();

		foreach ( (array) ( $response['data'] ?? array() ) as $vehicle ) {
			$vin = is_array( $vehicle ) ? strtoupper( trim( (string) ( $vehicle['vin'] ?? '' ) ) ) : '';

			if ( '' !== $vin ) {
				$vins[ $vin ] = $vin;
			}
		}

		return array_values( $vins );
	}

	/**
	 * Write per-VIN VDP cache entries straight from vehicle-list responses the
	 * caller already holds, so no extra Nexus requests are needed — a list item
	 * (mode=full) is the same object GET /vehicles/{vin} returns under `data`.
	 *
	 * VINs that were cached but are absent from the fresh lists (sold/deleted in
	 * Nexus) are purged, live + stale. The purge only runs when at least one
	 * vehicle was written, so an empty/failed list can never wipe the cache —
	 * unless $prune_when_empty is set, for callers that just got a successful
	 * (authoritative) response and want an empty inventory to clear the cache.
	 *
	 * @param array<string,array> $by_condition 'new'|'used' => list response.
	 * @param bool                $prune_when_empty Prune even when nothing was written.
	 * @return int Number of vehicles written.
	 */
	public function commit_vdp_from_lists( array $by_condition, bool $prune_when_empty = false ): int {
		$ttl      = self::get_vdp_ttl();
		$now      = time();
		$registry = self::get_registry();
		$keep     = array();
		$written  = 0;
		$scope    = array();

		foreach ( $by_condition as $condition => $response ) {
			if ( ! is_array( $response ) ) {
				continue;
			}

			$condition = 'used' === $condition ? 'used' : 'new';
			$scope[ $condition ] = true;

			foreach ( (array) ( $response['data'] ?? array() ) as $vehicle ) {
				$vin = is_array( $vehicle ) ? strtoupper( trim( (string) ( $vehicle['vin'] ?? '' ) ) ) : '';

				if ( '' === $vin ) {
					continue;
				}

				$payload = array( 'data' => $vehicle );
				if ( isset( $response['site'] ) ) {
					$payload = array( 'site' => $response['site'] ) + $payload;
				}

				$live_key  = self::CACHE_PREFIX . 'vehicle_' . $vin;
				$stale_key = self::CACHE_PREFIX_STALE . 'vehicle_' . $vin;

				set_transient( $live_key, $payload, $ttl );
				set_transient( $stale_key, $payload, self::STALE_TTL );

				$base = array(
					'group'      => 'vehicle',
					'fetched_at' => $now,
					'condition'  => $condition,
				);

				$registry[ $live_key ]  = array( 'expires_at' => $now + $ttl ) + $base;
				$registry[ $stale_key ] = array( 'expires_at' => $now + self::STALE_TTL ) + $base;

				$keep[ $live_key ]  = true;
				$keep[ $stale_key ] = true;
				++$written;
			}
		}

		if ( $written > 0 || ( $prune_when_empty && $scope ) ) {
			foreach ( $registry as $key => $meta ) {
				// Only prune the conditions whose full list was passed in — a
				// single-condition build must not touch the other condition's entries
				// (entries without a recorded condition are legacy: always prunable).
				$in_scope = ! isset( $meta['condition'] ) || isset( $scope[ $meta['condition'] ] );

				if ( 'vehicle' === ( $meta['group'] ?? '' ) && $in_scope && ! isset( $keep[ $key ] ) ) {
					delete_transient( $key );
					unset( $registry[ $key ] );
				}
			}
		}

		update_option( self::REGISTRY_OPTION, $registry, false );

		return $written;
	}

	/**
	 * Drop the live VDP copies for one condition (or all when null), keeping the
	 * stale-while-revalidate copies so pages keep rendering while they refill.
	 * Entries written before conditions were tracked match every condition.
	 *
	 * @param string|null $condition 'new'|'used'|null.
	 * @return int Live entries removed.
	 */
	public static function purge_vdp_live( ?string $condition = null ): int {
		$registry = self::get_registry();
		$removed  = 0;

		foreach ( $registry as $key => $meta ) {
			if ( 'vehicle' !== ( $meta['group'] ?? '' ) || 0 !== strpos( $key, self::CACHE_PREFIX ) ) {
				continue;
			}

			if ( null !== $condition && isset( $meta['condition'] ) && $meta['condition'] !== $condition ) {
				continue;
			}

			delete_transient( $key );
			unset( $registry[ $key ] );
			++$removed;
		}

		update_option( self::REGISTRY_OPTION, $registry, false );

		return $removed;
	}

	/**
	 * Targeted refresh of one VIN (Nexus webhook): drop its live copy and queue a
	 * background re-fetch. The stale copy keeps being served meanwhile, and a
	 * 404 on re-fetch purges it for good (see get_vehicle()).
	 *
	 * @param string $vin 17-character VIN.
	 * @return void
	 */
	public function refresh_vehicle( string $vin ): void {
		$vin      = strtoupper( trim( $vin ) );
		$live_key = self::CACHE_PREFIX . 'vehicle_' . $vin;

		delete_transient( $live_key );
		self::untrack_key( $live_key );
		self::schedule_vdp_regen( $vin );
	}

	/**
	 * Get filter metadata: makes, models, year range, price range, conditions.
	 *
	 * @return array|WP_Error Decoded response array or WP_Error on failure.
	 */
	public function get_meta() {
		$live_key  = self::CACHE_PREFIX . 'meta';
		$stale_key = self::CACHE_PREFIX_STALE . 'meta';

		if ( ! self::$regenerating ) {
			if ( ! $this->is_cache_enabled() ) {
				return $this->request( 'GET', '/api/v1/meta', array(), array(), self::TIMEOUT_LIVE );
			}

			$cached = get_transient( $live_key );
			if ( false !== $cached ) {
				return $cached;
			}

			$stale = get_transient( $stale_key );
			if ( false !== $stale ) {
				return $stale;
			}
		}

		$response = $this->request( 'GET', '/api/v1/meta', array(), array(), self::$regenerating ? self::TIMEOUT_BACKGROUND : self::TIMEOUT_LIVE );

		if ( is_wp_error( $response ) ) {
			$stale = get_transient( $stale_key );

			return false !== $stale ? $stale : $response;
		}

		if ( self::$regenerating || $this->is_cache_enabled() ) {
			$this->store( $live_key, $stale_key, 'meta', self::CACHE_TTL_META, $response );
		}

		return $response;
	}

	/**
	 * Get the site's team members (and category list) from Nexus.
	 *
	 * @return array|\WP_Error Decoded response array or WP_Error on failure.
	 */
	public function get_team_members() {
		$live_key  = self::CACHE_PREFIX . 'team';
		$stale_key = self::CACHE_PREFIX_STALE . 'team';

		if ( ! self::$regenerating ) {
			if ( ! $this->is_cache_enabled() ) {
				return $this->request( 'GET', '/api/v1/team-members', array(), array(), self::TIMEOUT_LIVE );
			}

			$cached = get_transient( $live_key );
			if ( false !== $cached ) {
				return $cached;
			}

			$stale = get_transient( $stale_key );
			if ( false !== $stale ) {
				return $stale;
			}
		}

		$response = $this->request( 'GET', '/api/v1/team-members', array(), array(), self::$regenerating ? self::TIMEOUT_BACKGROUND : self::TIMEOUT_LIVE );

		if ( is_wp_error( $response ) ) {
			$stale = get_transient( $stale_key );

			return false !== $stale ? $stale : $response;
		}

		if ( self::$regenerating || $this->is_cache_enabled() ) {
			$this->store( $live_key, $stale_key, 'team', self::CACHE_TTL_TEAM, $response );
		}

		return $response;
	}

	/**
	 * Get a matching-vehicle count only, without fetching full vehicle payloads.
	 *
	 * Same filters as get_vehicles() (make, model, trim, condition, year_from,
	 * year_to, ...), but requests per_page=1 and reads meta.total instead of
	 * forcing mode=full — used for homepage/menu inventory counts where only
	 * the number matters, not the vehicle data itself.
	 *
	 * @param array $filters Query parameters to forward to the API.
	 * @return int|\WP_Error Vehicle count or WP_Error on failure.
	 */
	public function get_vehicles_count( array $filters = array() ) {
		unset( $filters['mode'] );
		$filters['per_page'] = 1;

		$live_key  = self::CACHE_PREFIX . 'vehicles_count_' . md5( serialize( $filters ) );
		$stale_key = self::CACHE_PREFIX_STALE . 'vehicles_count_' . md5( serialize( $filters ) );

		if ( ! self::$regenerating ) {
			if ( ! $this->is_cache_enabled() ) {
				$response = $this->request( 'GET', '/api/v1/vehicles', $filters, array(), self::TIMEOUT_LIVE );

				return is_wp_error( $response ) ? $response : (int) ( $response['meta']['total'] ?? 0 );
			}

			$cached = get_transient( $live_key );
			if ( false !== $cached ) {
				return $cached;
			}

			$stale = get_transient( $stale_key );
			if ( false !== $stale ) {
				return $stale;
			}
		}

		$lkg_key  = $this->lkg_key( 'vehicles_count_' . md5( serialize( $filters ) ) );
		$response = $this->request( 'GET', '/api/v1/vehicles', $filters, array(), self::$regenerating ? self::TIMEOUT_BACKGROUND : self::TIMEOUT_LIVE );

		if ( is_wp_error( $response ) ) {
			$stale = get_transient( $stale_key );

			if ( false !== $stale ) {
				return $stale;
			}

			$last_good = get_transient( $lkg_key );

			return false !== $last_good ? (int) $last_good : $response;
		}

		$count = (int) ( $response['meta']['total'] ?? 0 );

		// A 0 right after a non-zero count is treated like an empty list: kept out of the
		// cache until it has persisted (see empty_needs_confirmation()).
		$stale      = get_transient( $stale_key );
		$last_good  = get_transient( $lkg_key );
		$previous   = is_int( $stale ) && $stale > 0 ? $stale : ( false !== $last_good && (int) $last_good > 0 ? (int) $last_good : 0 );

		if ( $this->empty_needs_confirmation( 'count_' . md5( serialize( $filters ) ), $count > 0, $previous > 0, (string) ( $filters['condition'] ?? 'all' ) ) ) {
			return $previous;
		}

		if ( self::$regenerating || $this->is_cache_enabled() ) {
			$this->store( $live_key, $stale_key, 'vehicles', self::CACHE_TTL_VEHICLES, $count );

			if ( $count > 0 ) {
				set_transient( $lkg_key, $count, self::LKG_TTL );
			} else {
				delete_transient( $lkg_key );
			}
		}

		return $count;
	}

	/**
	 * Flush live cache with stale-while-revalidate: copies current transients to a stale
	 * prefix (2h TTL) so existing data keeps being served while a background cron regenerates
	 * the fresh cache.
	 *
	 * @return int Number of live keys flushed.
	 */
	public function flush_cache(): int {
		return $this->flush_matching( null );
	}

	/**
	 * Flush a single cache group ('vehicles', 'vehicle', or 'meta') with the same
	 * stale-while-revalidate behavior as flush_cache() — existing data keeps being
	 * served from the stale copy while a background cron regenerates it.
	 *
	 * @param string $group
	 * @return int Number of live keys flushed.
	 */
	public function flush_group( string $group ): int {
		return $this->flush_matching( array( $group ) );
	}

	/**
	 * Hard-delete every live AND stale cache entry for a group — unlike
	 * flush_group()/flush_cache(), nothing is preserved as a stale fallback.
	 *
	 * Used for the 'vehicle' (VDP) group specifically: it's keyed per-VIN, so
	 * there's no way to "rebuild" it in bulk the way the other groups can — the
	 * only correct response to "something may have changed/been deleted in
	 * Nexus" is to force every VDP page to re-fetch on its next visit, rather
	 * than keep serving a stale copy of a vehicle that might no longer exist
	 * (see Intice_Rest::handle_rebuild_all()).
	 *
	 * @param string $group
	 * @return int Number of entries deleted (live + stale combined).
	 */
	public static function purge_group( string $group ): int {
		$registry = self::get_registry();
		$deleted  = 0;

		foreach ( $registry as $key => $meta ) {
			if ( ( $meta['group'] ?? '' ) !== $group ) {
				continue;
			}

			delete_transient( $key );
			self::untrack_key( $key );
			++$deleted;
		}

		return $deleted;
	}

	/**
	 * Hard-delete every live AND stale Team Members cache entry — unlike
	 * flush_group(), nothing is kept as a stale fallback, so a mismatched
	 * snapshot (e.g. a stale copy fetched under a since-changed API key,
	 * pointing at the wrong Nexus site) can never keep being served after an
	 * explicit flush. purge_group() matches by registry group regardless of
	 * key prefix — a prefix-restricted filter here previously skipped
	 * already-stale entries, so "Flush" silently no-op'd on exactly the case
	 * it needed to fix.
	 *
	 * Schedules its OWN dedicated regen cron (intice_team_cache_regen)
	 * instead of the generic intice_cache_regen one — that generic cron also
	 * force-refetches vehicles/meta, which would make every Team Members
	 * flush silently hit the vehicles endpoint too.
	 *
	 * @return int Number of entries deleted (live + stale combined).
	 */
	public function flush_team_cache(): int {
		$deleted = self::purge_group( 'team' );

		if ( ! wp_next_scheduled( 'intice_team_cache_regen' ) ) {
			wp_schedule_single_event( time(), 'intice_team_cache_regen' );
		}

		spawn_cron();

		return $deleted;
	}

	/**
	 * Regenerate the Team Members cache entry (called by WP cron after
	 * flush_team_cache()). Uses $regenerating to bypass stale fallback and
	 * force a fresh API call.
	 *
	 * @return void
	 */
	public function regen_team_cache(): void {
		self::$regenerating = true;

		$this->get_team_members();

		self::$regenerating = false;
	}

	/**
	 * Shared flush implementation: copies matching live transients to a stale
	 * prefix (2h TTL) before deleting them, then schedules a background regen.
	 *
	 * @param string[]|null $groups Restrict to these groups, or null for all.
	 * @return int Number of live keys flushed.
	 */
	private function flush_matching( ?array $groups ): int {
		// Use get_transient()/delete_transient() (via the key registry) rather than raw SQL
		// against wp_options, since a persistent object cache (Redis/Memcached) stores
		// transients outside the options table entirely — raw DELETEs would silently no-op.
		$registry = self::get_registry();
		$flushed  = 0;

		foreach ( $registry as $key => $meta ) {
			if ( 0 !== strpos( $key, self::CACHE_PREFIX ) ) {
				continue;
			}

			if ( null !== $groups && ! in_array( $meta['group'] ?? '', $groups, true ) ) {
				continue;
			}

			$value = get_transient( $key );

			if ( false !== $value ) {
				$stale_key = str_replace( self::CACHE_PREFIX, self::CACHE_PREFIX_STALE, $key );
				set_transient( $stale_key, $value, self::STALE_TTL );
				self::track_key( $stale_key, $meta['group'] ?? '', self::STALE_TTL, $meta['fetched_at'] ?? null );
			}

			delete_transient( $key );
			self::untrack_key( $key );
			++$flushed;
		}

		// Schedule immediate background regeneration.
		if ( ! wp_next_scheduled( 'intice_cache_regen' ) ) {
			wp_schedule_single_event( time(), 'intice_cache_regen' );
		}

		spawn_cron();

		return $flushed;
	}

	/**
	 * Regenerate the default cache entries (called by WP cron).
	 * Uses $regenerating flag to bypass stale fallback and force fresh API calls.
	 *
	 * @return void
	 */
	public function regen_cache(): void {
		self::$regenerating = true;

		$this->get_meta();
		$this->get_vehicles( array() );
		$this->get_vehicles( array( 'condition' => 'new' ) );
		$this->get_vehicles( array( 'condition' => 'used' ) );

		self::$regenerating = false;
	}

	/**
	 * Regenerate a single VIN's cache entry (called by WP cron).
	 * Uses $regenerating flag to bypass stale fallback and force a fresh API call.
	 *
	 * @param string $vin 17-character VIN.
	 * @return void
	 */
	public function regen_vehicle_cache( string $vin ): void {
		self::$regenerating = true;

		$this->get_vehicle( $vin );

		self::$regenerating = false;
	}

	/**
	 * Run $callback with the $regenerating bypass active, so any get_vehicles()/
	 * get_vehicle()/get_meta() calls it makes ignore a still-valid stale copy and
	 * force a real Nexus request instead. For callers (e.g. Intice_Rest's background
	 * SRP regen) that build a payload from this client but aren't themselves a method
	 * on this class, so can't toggle the private $regenerating flag directly.
	 *
	 * @param callable $callback Callback that calls into this client.
	 * @return mixed Whatever $callback returns.
	 */
	public static function force_fresh( callable $callback ) {
		self::$regenerating = true;

		try {
			return $callback();
		} finally {
			self::$regenerating = false;
		}
	}

	/**
	 * Write both the live and stale-fallback transients for a cache entry, and
	 * register both in the key registry. Shared by every get_*() method above
	 * and by the batch-rebuild commit methods below, so all writers agree on
	 * exactly one way a cache entry gets persisted.
	 *
	 * @param string $live_key
	 * @param string $stale_key
	 * @param string $group
	 * @param int    $ttl
	 * @param mixed  $value
	 * @return void
	 */
	private function store( string $live_key, string $stale_key, string $group, int $ttl, $value, array $extra = array() ): void {
		set_transient( $live_key, $value, $ttl );
		set_transient( $stale_key, $value, self::STALE_TTL );
		$fetched_at = time();

		self::track_key( $live_key, $group, $ttl, $fetched_at, $extra );
		self::track_key( $stale_key, $group, self::STALE_TTL, $fetched_at, $extra );
	}

	/**
	 * Fetch fresh vehicle list data straight from Nexus, bypassing the cache
	 * entirely (no read, no write) — used by the batch cache rebuilder, which
	 * must hold every group's fresh data in memory and only commit it to the
	 * cache once ALL groups have fetched successfully (see Intice_Rest::handle_rebuild_all()).
	 *
	 * @param array $filters Same filters as get_vehicles().
	 * @return array|\WP_Error
	 */
	public function fetch_vehicles_raw( array $filters ) {
		return $this->fetch_vehicle_list( $filters, self::TIMEOUT_BACKGROUND );
	}

	/**
	 * Fetch a whole vehicle list from Nexus page by page (LIST_PAGE_SIZE per request) and
	 * return it in the shape mode=full used to have: `site`, `data` (every vehicle) and
	 * `meta` (`mode: full`, `total`), so cache entries and their readers stay unchanged.
	 *
	 * Any failed page fails the whole list: a partial list must never be cached (or
	 * remembered as last known good) as if it were the inventory.
	 *
	 * @param array $filters Same filters as get_vehicles(); mode/page/per_page are replaced.
	 * @param int   $timeout Per-page request timeout, seconds.
	 * @return array|\WP_Error
	 */
	private function fetch_vehicle_list( array $filters, int $timeout ) {
		unset( $filters['mode'] );
		$filters['per_page'] = self::LIST_PAGE_SIZE;

		$vehicles  = array();
		$site      = null;
		$total     = 0;
		$last_page = 1;

		for ( $page = 1; $page <= $last_page; $page++ ) {
			// Give every page its own execution-time budget, so several slow but successful
			// pages in a row can't add up past max_execution_time halfway through the list.
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( $timeout + 30 );
			}

			$filters['page'] = $page;
			$response        = $this->request( 'GET', '/api/v1/vehicles', $filters, array(), $timeout );

			if ( is_wp_error( $response ) ) {
				return new \WP_Error(
					$response->get_error_code(),
					// Page 1 failing means nothing is known yet; later pages say how far it got.
					( 1 === $page ? '' : sprintf( 'Page %d/%d: ', $page, $last_page ) ) . $response->get_error_message(),
					$response->get_error_data()
				);
			}

			if ( 1 === $page ) {
				$site      = $response['site'] ?? null;
				$total     = (int) ( $response['meta']['total'] ?? 0 );
				$last_page = min( max( 1, (int) ( $response['meta']['last_page'] ?? 1 ) ), self::LIST_MAX_PAGES );
			}

			// Keyed by VIN: if inventory shifts between page requests, a vehicle pushed
			// onto the next page must not be listed twice.
			foreach ( (array) ( $response['data'] ?? array() ) as $vehicle ) {
				$vin = is_array( $vehicle ) ? strtoupper( trim( (string) ( $vehicle['vin'] ?? '' ) ) ) : '';

				if ( '' === $vin ) {
					$vehicles[] = $vehicle;
				} else {
					$vehicles[ $vin ] = $vehicle;
				}
			}
		}

		if ( count( $vehicles ) < $total ) {
			// Inventory changed mid-fetch, or Nexus's page order isn't stable for ties
			// (it sorts by price_sort/year only). The list is still the best we have.
			self::log( sprintf( 'Intice vehicle list (%s) came back with %d of %d vehicles across %d pages.', $filters['condition'] ?? 'all', count( $vehicles ), $total, $last_page ) );
		}

		return array(
			'site' => $site,
			'data' => array_values( $vehicles ),
			'meta' => array(
				'mode'  => 'full',
				'total' => count( $vehicles ),
				'pages' => $last_page,
			),
		);
	}

	/**
	 * Fetch fresh filter metadata straight from Nexus, bypassing the cache
	 * entirely — see fetch_vehicles_raw().
	 *
	 * @return array|\WP_Error
	 */
	public function fetch_meta_raw() {
		return $this->request( 'GET', '/api/v1/meta', array(), array(), self::TIMEOUT_BACKGROUND );
	}

	/**
	 * Commit a vehicle list response fetched via fetch_vehicles_raw() to the cache,
	 * using the exact same key derivation as get_vehicles() so a later normal
	 * request for the same filters hits this freshly-committed entry.
	 *
	 * @param array $filters Same filters passed to fetch_vehicles_raw().
	 * @param array $data    Response from fetch_vehicles_raw().
	 * @return void
	 */
	public function commit_vehicles( array $filters, array $data ): void {
		$filters['mode'] = 'full';

		$hash      = md5( serialize( $filters ) );
		$live_key  = self::CACHE_PREFIX . 'vehicles_' . $hash;
		$stale_key = self::CACHE_PREFIX_STALE . 'vehicles_' . $hash;

		$this->store( $live_key, $stale_key, 'vehicles', self::CACHE_TTL_VEHICLES, $data );
		$this->remember_list( $hash, $data );
	}

	/**
	 * Whether an empty vehicle list should be rejected rather than cached.
	 *
	 * Returns true when $response has no vehicles but a non-empty list is still held
	 * (stale or last known good) and the empty answer has not yet persisted for
	 * EMPTY_CONFIRM_SECONDS. Callers that write the cache (live fetch, batch rebuild,
	 * single-condition refresh) must keep the existing data when this returns true.
	 * A non-empty response resets the confirmation timer.
	 *
	 * @param array $filters  Same filters as get_vehicles()/fetch_vehicles_raw().
	 * @param mixed $response Decoded Nexus vehicle-list response.
	 * @return bool
	 */
	public function reject_empty_list( array $filters, $response ): bool {
		$filters['mode'] = 'full';
		$hash            = md5( serialize( $filters ) );

		return $this->empty_needs_confirmation(
			'vehicles_' . $hash,
			is_array( $response ) && ! empty( $response['data'] ),
			null !== $this->get_previous_list( $hash ),
			(string) ( $filters['condition'] ?? 'all' )
		);
	}

	/**
	 * Core of the "don't trust a sudden 0" rule, shared by lists and counts.
	 *
	 * @param string $id           Stable id of the thing being counted.
	 * @param bool   $has_data     Whether the fresh result is non-empty.
	 * @param bool   $has_previous Whether a non-empty previous result is available.
	 * @return bool True = reject the empty result for now.
	 */
	private function empty_needs_confirmation( string $id, bool $has_data, bool $has_previous, string $condition = 'all' ): bool {
		$key = 'intice_empty_since_' . $id;

		if ( $has_data ) {
			delete_transient( $key );

			return false;
		}

		if ( ! $has_previous ) {
			return false;
		}

		$since = (int) get_transient( $key );

		if ( ! $since ) {
			$since = time();
			set_transient( $key, $since, 6 * HOUR_IN_SECONDS );
		}

		if ( time() - $since >= self::EMPTY_CONFIRM_SECONDS ) {
			self::record_event(
				'empty_confirmed',
				$condition,
				sprintf( /* translators: %d: minutes. */ __( 'Nexus kept returning 0 vehicles for %d+ min — accepted as the real inventory.', 'shopperexpress' ), (int) ( ( time() - $since ) / MINUTE_IN_SECONDS ) ),
				__( '0 vehicles (real)', 'shopperexpress' )
			);

			return false;
		}

		self::log( sprintf( 'Intice returned an empty result (%s) while a non-empty one is cached — ignored; it will be accepted if it persists %d min.', $id, self::EMPTY_CONFIRM_SECONDS / MINUTE_IN_SECONDS ) );
		self::record_event(
			'empty_rejected',
			$condition,
			sprintf( /* translators: %d: minutes needed. */ __( 'Nexus answered 200 with 0 vehicles; it is accepted only if that persists for %d min (likely an import in progress).', 'shopperexpress' ), self::EMPTY_CONFIRM_SECONDS / MINUTE_IN_SECONDS ),
			__( 'Previous list', 'shopperexpress' )
		);

		return true;
	}

	/**
	 * Most recent non-empty list we still hold: the stale copy, else the last known good.
	 *
	 * @param string $hash md5 of the (mode=full) filters.
	 * @return array|null
	 */
	private function get_previous_list( string $hash ): ?array {
		foreach ( array( self::CACHE_PREFIX_STALE . 'vehicles_' . $hash, $this->lkg_key( 'vehicles_' . $hash ) ) as $key ) {
			$value = get_transient( $key );

			if ( is_array( $value ) && ! empty( $value['data'] ) ) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * Keep (non-empty) or drop (empty, i.e. confirmed) the last known good list.
	 *
	 * @param string $hash     md5 of the (mode=full) filters.
	 * @param array  $response Vehicle-list response that was just stored.
	 * @return void
	 */
	private function remember_list( string $hash, array $response ): void {
		$key = $this->lkg_key( 'vehicles_' . $hash );

		if ( ! empty( $response['data'] ) ) {
			set_transient( $key, $response, self::LKG_TTL );
		} else {
			delete_transient( $key );
		}
	}

	/**
	 * Last-known-good transient key. Scoped to the configured Nexus site + key, so
	 * switching the connection can never resurrect another site's inventory.
	 *
	 * @param string $suffix Key suffix.
	 * @return string
	 */
	private function lkg_key( string $suffix ): string {
		return self::CACHE_PREFIX_LKG . substr( md5( $this->base_url . '|' . $this->api_key ), 0, 8 ) . '_' . $suffix;
	}

	/**
	 * Take the single-flight lock for a live Nexus fetch. Atomic via add_option() (unique
	 * option_name); an expired lock left by a crashed request is taken over.
	 *
	 * @param string $name Lock name.
	 * @return bool True if this request now owns the lock.
	 */
	private static function acquire_lock( string $name ): bool {
		$key     = 'intice_lock_' . $name;
		$expires = (int) get_option( $key, 0 );

		if ( $expires > time() ) {
			return false;
		}

		if ( $expires ) {
			delete_option( $key );
		}

		return add_option( $key, time() + self::FETCH_LOCK_TTL, '', 'no' );
	}

	/**
	 * Release a lock taken with acquire_lock().
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	private static function release_lock( string $name ): void {
		delete_option( 'intice_lock_' . $name );
	}

	/**
	 * Write a cache-health line to the SOC log, at most once per 5 minutes per message
	 * so an outage can't flood it.
	 *
	 * @param string $message Log line.
	 * @return void
	 */
	private static function log( string $message ): void {
		$key = 'intice_log_' . md5( $message );

		if ( false !== get_transient( $key ) ) {
			return;
		}

		set_transient( $key, 1, 5 * MINUTE_IN_SECONDS );

		if ( class_exists( \App\Components\SOC\Support\SOC_Logger::class ) ) {
			\App\Components\SOC\Support\SOC_Logger::write( 'cache', $message );
		}
	}

	// ─── Inventory events (SOC → Overview → Inventory Health) ────────────────

	const EVENTS_OPTION = 'wps_inventory_events';
	const EVENTS_MAX    = 500;

	/**
	 * How long inventory events are kept — enough to answer "when and why did it show 0"
	 * for the past week. Older rows are dropped on every write and read.
	 */
	const EVENTS_RETENTION = 7 * DAY_IN_SECONDS;

	/**
	 * Repeats of the same event closer together than this are merged into one row
	 * (first seen → last seen, with a counter), so a long outage is one line, not hundreds.
	 */
	const EVENTS_MERGE_WINDOW = 15 * MINUTE_IN_SECONDS;

	/**
	 * Human-readable meaning of every event code: label + what a visitor sees.
	 *
	 * @return array<string,array{label:string,level:string}> level: 'fail' | 'warn' | 'info'.
	 */
	public static function event_codes(): array {
		return array(
			'nexus_error'          => array(
				'label' => __( 'Nexus request failed', 'shopperexpress' ),
				'level' => 'warn',
			),
			'empty_rejected'       => array(
				'label' => __( 'Empty Nexus answer ignored', 'shopperexpress' ),
				'level' => 'warn',
			),
			'empty_confirmed'      => array(
				'label' => __( 'Empty inventory confirmed', 'shopperexpress' ),
				'level' => 'info',
			),
			'cold_no_history'      => array(
				'label' => __( 'Nexus down, nothing cached', 'shopperexpress' ),
				'level' => 'fail',
			),
			'filters_excluded_all' => array(
				'label' => __( 'Intice Nexus filters excluded every vehicle', 'shopperexpress' ),
				'level' => 'fail',
			),
			'rebuild_aborted'      => array(
				'label' => __( 'Cache rebuild aborted', 'shopperexpress' ),
				'level' => 'warn',
			),
			'count_unavailable'    => array(
				'label' => __( 'Menu / slider count unavailable', 'shopperexpress' ),
				'level' => 'warn',
			),
			'count_dropped'        => array(
				'label' => __( 'Menu / slider count dropped to 0', 'shopperexpress' ),
				'level' => 'warn',
			),
		);
	}

	/**
	 * Record why inventory could be (or was) shown as 0 / stale. Kept for EVENTS_RETENTION
	 * (7 days, max EVENTS_MAX rows) in an option so SOC can show it without parsing text logs.
	 * A repeat of the same event within EVENTS_MERGE_WINDOW only extends that row (last seen +
	 * counter, moved to the top), and writes are skipped entirely within 60 s of the last
	 * repeat, so a persistent problem can't turn every page view into a DB write.
	 *
	 * @param string $code      One of event_codes().
	 * @param string $condition 'new' | 'used' | 'all'.
	 * @param string $detail    Short technical detail (error message, filter rules…).
	 * @param string $served    What visitors saw instead.
	 * @return void
	 */
	public static function record_event( string $code, string $condition, string $detail, string $served = '' ): void {
		$condition = '' === $condition ? 'all' : $condition;
		$detail    = mb_substr( $detail, 0, 300 );
		$now       = time();
		$events    = self::prune_events( get_option( self::EVENTS_OPTION, array() ), $now );

		foreach ( $events as $i => $row ) {
			if ( $now - (int) ( $row['last'] ?? 0 ) >= self::EVENTS_MERGE_WINDOW ) {
				// Newest-first by last seen: nothing further down can still be mergeable.
				break;
			}

			if ( ( $row['code'] ?? '' ) === $code && ( $row['condition'] ?? '' ) === $condition && ( $row['detail'] ?? '' ) === $detail ) {
				if ( $now - (int) $row['last'] < 60 ) {
					return;
				}

				$row['last']  = $now;
				$row['count'] = (int) ( $row['count'] ?? 1 ) + 1;
				unset( $events[ $i ] );
				array_unshift( $events, $row );
				update_option( self::EVENTS_OPTION, array_slice( array_values( $events ), 0, self::EVENTS_MAX ), false );

				return;
			}
		}

		array_unshift(
			$events,
			array(
				'time'      => $now,
				'last'      => $now,
				'count'     => 1,
				'code'      => $code,
				'condition' => $condition,
				'detail'    => $detail,
				'served'    => $served,
			)
		);

		update_option( self::EVENTS_OPTION, array_slice( $events, 0, self::EVENTS_MAX ), false );
	}

	/**
	 * Drop events older than EVENTS_RETENTION and normalise the stored value.
	 *
	 * @param mixed $events Raw option value.
	 * @param int   $now    Current Unix time.
	 * @return array<int,array<string,mixed>>
	 */
	private static function prune_events( $events, int $now ): array {
		if ( ! is_array( $events ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$events,
				static fn( $row ) => is_array( $row ) && $now - (int) ( $row['last'] ?? 0 ) < self::EVENTS_RETENTION
			)
		);
	}

	/**
	 * Inventory events from the last EVENTS_RETENTION, most recently seen first.
	 *
	 * @param int $limit Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_events( int $limit = self::EVENTS_MAX ): array {
		return array_slice( self::prune_events( get_option( self::EVENTS_OPTION, array() ), time() ), 0, $limit );
	}

	/**
	 * Empty the event buffer.
	 *
	 * @return void
	 */
	public static function clear_events(): void {
		delete_option( self::EVENTS_OPTION );
	}

	/**
	 * Read-only snapshot of what is cached for one condition — never contacts Nexus.
	 * Counts are null when that layer holds nothing.
	 *
	 * @param string $condition 'new' | 'used'.
	 * @return array{live:?int,stale:?int,last_good:?int,fetched_at:?int}
	 */
	public function get_cache_state( string $condition ): array {
		$filters         = array( 'condition' => 'used' === $condition ? 'used' : 'new' );
		$filters['mode'] = 'full';
		$hash            = md5( serialize( $filters ) );
		$count           = static fn( $v ): ?int => is_array( $v ) ? count( (array) ( $v['data'] ?? array() ) ) : null;

		return array(
			'live'       => $count( get_transient( self::CACHE_PREFIX . 'vehicles_' . $hash ) ),
			'stale'      => $count( get_transient( self::CACHE_PREFIX_STALE . 'vehicles_' . $hash ) ),
			'last_good'  => $count( get_transient( $this->lkg_key( 'vehicles_' . $hash ) ) ),
			'fetched_at' => self::get_vehicles_fetched_at( array( 'condition' => $filters['condition'] ) ),
		);
	}

	/**
	 * Queue a background refresh of one vehicle list (deduplicated), unless a request for
	 * it failed in the last FAILURE_BACKOFF seconds — otherwise an outage would re-queue
	 * a doomed refresh on every page view.
	 *
	 * @param array  $filters Filters including mode=full.
	 * @param string $hash    md5 of $filters.
	 * @return void
	 */
	private static function schedule_vehicles_regen( array $filters, string $hash ): void {
		if ( false !== get_transient( 'intice_fail_' . $hash ) || self::is_rate_limited() ) {
			return;
		}

		unset( $filters['mode'] );
		$args = array( $filters );

		if ( ! wp_next_scheduled( 'intice_vehicles_regen', $args ) ) {
			wp_schedule_single_event( time(), 'intice_vehicles_regen', $args );
		}

		spawn_cron();
	}

	/**
	 * Refresh one vehicle list from Nexus (called by WP cron). Bypasses the stale copy,
	 * but still goes through every guard in get_vehicles().
	 *
	 * @param array $filters Filters as passed to get_vehicles() (without mode).
	 * @return void
	 */
	public function regen_vehicles( array $filters ): void {
		self::force_fresh( fn() => $this->get_vehicles( $filters ) );
	}

	/**
	 * Commit a metadata response fetched via fetch_meta_raw() to the cache —
	 * see commit_vehicles().
	 *
	 * @param array $data Response from fetch_meta_raw().
	 * @return void
	 */
	public function commit_meta( array $data ): void {
		$this->store( self::CACHE_PREFIX . 'meta', self::CACHE_PREFIX_STALE . 'meta', 'meta', self::CACHE_TTL_META, $data );
	}

	/**
	 * Schedule a one-off background regen for a single VIN so the next visitor
	 * gets fresh data, mirroring the SRP stale-while-revalidate behavior instead
	 * of serving the same stale VDP copy until the next live fetch happens to fire.
	 *
	 * @param string $vin 17-character VIN.
	 * @return void
	 */
	private static function schedule_vdp_regen( string $vin ): void {
		if ( self::is_rate_limited() ) {
			return;
		}

		$args = array( $vin );

		if ( ! wp_next_scheduled( 'intice_vdp_cache_regen', $args ) ) {
			wp_schedule_single_event( time(), 'intice_vdp_cache_regen', $args );
		}

		spawn_cron();
	}

	// ─── Cache registry (backend-agnostic status/flush) ──────────────────────

	/**
	 * Record a cache key so status/flush works regardless of storage backend
	 * (DB transients vs. persistent object cache).
	 *
	 * @param string   $key        Transient key.
	 * @param string   $group      'vehicles', 'vehicle', or 'meta'.
	 * @param int      $ttl        Seconds until expiry, from now.
	 * @param int|null $fetched_at When the cached data was fetched from Nexus
	 *                             (kept when a live copy is re-saved as stale).
	 * @param array    $extra      Extra registry fields (e.g. 'condition' for VDP entries).
	 * @return void
	 */
	public static function track_key( string $key, string $group, int $ttl, ?int $fetched_at = null, array $extra = array() ): void {
		$registry = get_option( self::REGISTRY_OPTION, array() );

		// Prune long-expired entries so the registry doesn't grow unbounded — unlike DB
		// transients (garbage-collected by WP core), registry rows aren't auto-removed
		// on natural expiry since we only track writes/explicit deletes, not backend TTLs.
		$now = time();
		foreach ( $registry as $existing_key => $meta ) {
			if ( ( $meta['expires_at'] ?? 0 ) < $now - self::STALE_TTL ) {
				unset( $registry[ $existing_key ] );
			}
		}

		$registry[ $key ] = $extra + array(
			'group'      => $group,
			'expires_at' => $now + $ttl,
		);

		if ( null !== $fetched_at ) {
			$registry[ $key ]['fetched_at'] = $fetched_at;
		}

		update_option( self::REGISTRY_OPTION, $registry, false );
	}

	/**
	 * When the vehicle list for these filters was last successfully fetched from
	 * Nexus — from whichever of its live/stale cache copies is still tracked.
	 *
	 * @param array $filters Same filters as get_vehicles().
	 * @return int|null Unix time, or null when nothing is cached.
	 */
	public static function get_vehicles_fetched_at( array $filters ): ?int {
		$filters['mode'] = 'full';

		$hash     = md5( serialize( $filters ) );
		$registry = self::get_registry();
		$times    = array();

		foreach ( array(
			self::CACHE_PREFIX . 'vehicles_' . $hash       => self::CACHE_TTL_VEHICLES,
			self::CACHE_PREFIX_STALE . 'vehicles_' . $hash => self::STALE_TTL,
		) as $key => $ttl ) {
			if ( empty( $registry[ $key ] ) ) {
				continue;
			}

			// Entries written before fetched_at existed: expires_at - ttl is the write time.
			$times[] = (int) ( $registry[ $key ]['fetched_at'] ?? ( $registry[ $key ]['expires_at'] - $ttl ) );
		}

		return $times ? max( $times ) : null;
	}

	/**
	 * Remove a key from the registry (after delete_transient()).
	 *
	 * @param string $key Transient key.
	 * @return void
	 */
	public static function untrack_key( string $key ): void {
		$registry = get_option( self::REGISTRY_OPTION, array() );

		if ( isset( $registry[ $key ] ) ) {
			unset( $registry[ $key ] );
			update_option( self::REGISTRY_OPTION, $registry, false );
		}
	}

	/**
	 * Return the full cache key registry: key => [ group, expires_at ].
	 *
	 * @return array<string, array{group: string, expires_at: int}>
	 */
	public static function get_registry(): array {
		return get_option( self::REGISTRY_OPTION, array() );
	}

	// ─── Private helpers ──────────────────────────────────────────────────────

	/**
	 * Whether transient caching is currently enabled.
	 *
	 * @return bool
	 */
	private function is_cache_enabled(): bool {
		return (bool) get_option( Api_Settings::OPTION_CACHE_ENABLED, true );
	}

	/**
	 * Update vehicle fields via PATCH /api/v1/vehicles/{vin}.
	 *
	 * Top-level fields (year, make, price, etc.) are passed directly.
	 * Payload fields must be nested under a 'payload' key.
	 * Busts the per-VIN transient cache on success.
	 *
	 * @param string $vin  Uppercase 17-char VIN.
	 * @param array  $data Associative array of fields to update.
	 * @return array|\WP_Error Updated vehicle data or WP_Error on failure.
	 */
	public function update_vehicle( string $vin, array $data ) {
		$vin    = strtoupper( trim( $vin ) );
		$result = $this->request( 'PATCH', '/api/v1/vehicles/' . rawurlencode( $vin ), array(), $data );

		if ( ! is_wp_error( $result ) ) {
			delete_transient( self::CACHE_PREFIX . 'vehicle_' . $vin );
			delete_transient( self::CACHE_PREFIX_STALE . 'vehicle_' . $vin );
			self::untrack_key( self::CACHE_PREFIX . 'vehicle_' . $vin );
			self::untrack_key( self::CACHE_PREFIX_STALE . 'vehicle_' . $vin );
		}

		return $result;
	}

	/**
	 * Trash a vehicle via DELETE /api/v1/vehicles/{vin} (soft-delete on the Nexus side).
	 * Busts the per-VIN transient cache on success.
	 *
	 * @param string $vin Uppercase 17-char VIN.
	 * @return array|\WP_Error Decoded response array or WP_Error on failure.
	 */
	public function delete_vehicle( string $vin ) {
		$vin    = strtoupper( trim( $vin ) );
		$result = $this->request( 'DELETE', '/api/v1/vehicles/' . rawurlencode( $vin ) );

		if ( ! is_wp_error( $result ) ) {
			delete_transient( self::CACHE_PREFIX . 'vehicle_' . $vin );
			delete_transient( self::CACHE_PREFIX_STALE . 'vehicle_' . $vin );
			self::untrack_key( self::CACHE_PREFIX . 'vehicle_' . $vin );
			self::untrack_key( self::CACHE_PREFIX_STALE . 'vehicle_' . $vin );
		}

		return $result;
	}

	// ─── HTTP layer ───────────────────────────────────────────────────────────

	private function request( string $method, string $path, array $params = array(), array $body = array(), ?int $timeout = null ) {
		if ( empty( $this->base_url ) || empty( $this->api_key ) ) {
			return new \WP_Error(
				'intice_not_configured',
				__( 'Intice API URL or key is not configured.', 'shopperexpress' )
			);
		}

		// Nexus rate-limited us recently: don't spend another attempt (reads only — an
		// admin's PATCH/DELETE still goes through and gets Nexus's own answer).
		$rate_limited = get_transient( self::RATE_LIMIT_TRANSIENT );
		if ( 'GET' === $method && false !== $rate_limited ) {
			return new \WP_Error( 'intice_api_error', (string) $rate_limited, array( 'status' => 429 ) );
		}

		$url = $this->base_url . $path;

		if ( ! empty( $params ) ) {
			$url = add_query_arg( array_filter( $params, fn( $v ) => $v !== null && $v !== '' ), $url );
		}

		$request_args = array(
			'method'    => $method,
			'timeout'   => $timeout ?? self::TIMEOUT_LIVE,
			'sslverify' => false,
			'headers'   => array(
				'X-API-KEY'    => $this->api_key,
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
		);

		if ( ! empty( $body ) ) {
			$request_args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $request_args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = $data['error'] ?? $data['message'] ?? "HTTP {$code}";

			if ( 429 === (int) $code ) {
				self::start_rate_limit_pause( (string) $message, wp_remote_retrieve_header( $response, 'retry-after' ) );
			}

			return new \WP_Error( 'intice_api_error', $message, array( 'status' => $code ) );
		}

		if ( null === $data ) {
			return new \WP_Error( 'intice_json_error', __( 'Invalid JSON response from Intice API.', 'shopperexpress' ) );
		}

		return $data;
	}

	/**
	 * Start the site-wide pause after a 429 (see RATE_LIMIT_TRANSIENT).
	 *
	 * @param string       $message     Nexus's error message, replayed to callers during the pause.
	 * @param string|array $retry_after Retry-After header (seconds or HTTP date), '' if absent.
	 * @return void
	 */
	private static function start_rate_limit_pause( string $message, $retry_after ): void {
		$retry_after = is_array( $retry_after ) ? (string) reset( $retry_after ) : (string) $retry_after;
		$seconds     = self::RATE_LIMIT_DEFAULT;

		if ( ctype_digit( trim( $retry_after ) ) ) {
			$seconds = (int) $retry_after;
		} elseif ( '' !== $retry_after && false !== strtotime( $retry_after ) ) {
			$seconds = strtotime( $retry_after ) - time();
		}

		$seconds = max( self::RATE_LIMIT_MIN, min( self::RATE_LIMIT_MAX, $seconds ) );

		set_transient( self::RATE_LIMIT_TRANSIENT, $message, $seconds );
		self::log( sprintf( 'Intice Nexus returned 429 (%s) — pausing all Nexus reads for %d s.', $message, $seconds ) );
	}

	/**
	 * Whether Nexus reads are currently paused after a 429.
	 *
	 * @return bool
	 */
	public static function is_rate_limited(): bool {
		return false !== get_transient( self::RATE_LIMIT_TRANSIENT );
	}
}
