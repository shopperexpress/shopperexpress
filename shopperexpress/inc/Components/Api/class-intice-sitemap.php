<?php
/**
 * Intice Nexus inventory sitemaps for Yoast SEO.
 *
 * Yoast builds listings-sitemap.xml / used-listings-sitemap.xml from WordPress posts. In API
 * mode the vehicles are not posts, so those sitemaps hold no vehicles (or only leftover posts
 * from before the switch). This component serves the same two URLs from the Nexus vehicle lists
 * and lists them in Yoast's sitemap_index.xml.
 *
 * Registered only in API mode (see App\Components\Theme). Without Yoast SEO none of the hooks fire.
 *
 * @package Shopperexpress
 */

namespace App\Components\Api;

use App\Components\SOC\Modules\Api_Settings;
use App\Components\Theme_Component;

/**
 * Class Intice_Sitemap
 */
class Intice_Sitemap implements Theme_Component {

	/**
	 * Post type (= sitemap name) => Nexus condition.
	 */
	const CONDITIONS = array(
		'listings'      => 'new',
		'used-listings' => 'used',
	);

	/**
	 * Internal sitemap type prefix. Yoast's post type provider claims every type that is a
	 * registered post type, so ours must be named differently to reach build_sitemap().
	 */
	const TYPE_PREFIX = 'intice-';

	/**
	 * Transient with the ready URL list — the vehicle list itself is tens of MB on a large
	 * inventory, too heavy to load for every sitemap request.
	 */
	const CACHE_PREFIX = 'intice_sitemap_';

	/**
	 * Option: post type => { hash, changed_at }, for a lastmod that only moves when the URLs do.
	 */
	const STATE_OPTION = 'intice_sitemap_state';

	/**
	 * Hook into Yoast's sitemaps.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wpseo_sitemap_exclude_post_type', array( $this, 'exclude_post_type' ), 10, 2 );
		add_filter( 'wpseo_sitemap_index', array( $this, 'add_to_sitemap_index' ) );
		add_filter( 'wpseo_build_sitemap_post_type', array( $this, 'map_sitemap_type' ) );

		foreach ( array_keys( self::CONDITIONS ) as $post_type ) {
			add_action(
				'wpseo_do_sitemap_' . self::TYPE_PREFIX . $post_type,
				function () use ( $post_type ) {
					$this->build_sitemap( $post_type );
				}
			);
		}
	}

	/**
	 * Keep Yoast's own, post-based vehicle sitemaps out of the index.
	 *
	 * @param bool   $exclude   Whether the post type is excluded.
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public function exclude_post_type( $exclude, $post_type ): bool {
		return (bool) $exclude || isset( self::CONDITIONS[ $post_type ] );
	}

	/**
	 * Route {listings|used-listings}-sitemap.xml to build_sitemap().
	 *
	 * @param string $type Requested sitemap type.
	 * @return string
	 */
	public function map_sitemap_type( $type ) {
		return isset( self::CONDITIONS[ $type ] ) ? self::TYPE_PREFIX . $type : $type;
	}

	/**
	 * Append the vehicle sitemaps to Yoast's sitemap_index.xml.
	 *
	 * @param string $content Existing extra index entries.
	 * @return string
	 */
	public function add_to_sitemap_index( $content ): string {
		$content = (string) $content;

		foreach ( array_keys( self::CONDITIONS ) as $post_type ) {
			if ( $this->is_noindex( $post_type ) ) {
				continue;
			}

			// With Nexus down and nothing cached the first page stays listed, so the
			// sitemap doesn't drop out of the index because of an outage.
			$data    = $this->get_urls( $post_type );
			$pages   = null === $data ? 1 : $this->count_pages( $data['urls'] );
			$lastmod = null === $data ? '' : '<lastmod>' . esc_html( gmdate( 'c', $data['changed_at'] ) ) . '</lastmod>';

			for ( $page = 1; $page <= $pages; $page++ ) {
				$file     = $post_type . '-sitemap' . ( $page > 1 ? $page : '' ) . '.xml';
				$content .= "\t<sitemap><loc>" . esc_url( home_url( '/' . $file ) ) . '</loc>' . $lastmod . "</sitemap>\n";
			}
		}

		return $content;
	}

	/**
	 * Hand one page of a vehicle sitemap to Yoast for output.
	 *
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @return void
	 */
	private function build_sitemap( string $post_type ): void {
		$sitemaps = $GLOBALS['wpseo_sitemaps'];

		if ( $this->is_noindex( $post_type ) ) {
			$sitemaps->set_bad_sitemap( true );
			return;
		}

		$data = $this->get_urls( $post_type );

		if ( null === $data ) {
			// Nexus failed and no copy is cached. An empty sitemap or a 404 would tell search
			// engines the vehicles are gone; 503 makes them keep what they have and retry.
			status_header( 503 );
			header( 'Retry-After: ' . ( 10 * MINUTE_IN_SECONDS ) );
			nocache_headers();
			exit;
		}

		$page = max( 1, (int) get_query_var( 'sitemap_n' ) );

		if ( $page > $this->count_pages( $data['urls'] ) ) {
			$sitemaps->set_bad_sitemap( true );
			return;
		}

		$per_page = $this->get_entries_per_page();
		$xml      = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		// No per-vehicle lastmod: Nexus has no "last modified" date, and a made-up one is worse than none.
		foreach ( array_slice( $data['urls'], ( $page - 1 ) * $per_page, $per_page ) as $url ) {
			$xml .= "\t<url><loc>" . esc_url( $url ) . "</loc></url>\n";
		}

		$sitemaps->set_sitemap( $xml . '</urlset>' );
	}

	/**
	 * Archive URL + every VDP URL of a post type: the vehicles the SRP shows, under the same
	 * URL the VDP uses as its canonical.
	 *
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @return array{urls: string[], changed_at: int}|null Null when Nexus failed and nothing is cached.
	 */
	private function get_urls( string $post_type ): ?array {
		$filters   = array( 'condition' => self::CONDITIONS[ $post_type ] );
		$cache_key = self::CACHE_PREFIX . $post_type;
		$signature = $this->get_signature( $post_type, $filters );
		$cached    = get_transient( $cache_key );

		if ( null !== $signature && is_array( $cached ) && $signature === $cached['signature'] ) {
			return $cached;
		}

		$response = Intice_Api_Client::instance()->get_vehicles( $filters );

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$urls = array();

		foreach ( Intice_Rest::apply_vehicle_filters( $response['data'] ?? array(), $post_type ) as $vehicle ) {
			$vin = strtoupper( trim( (string) ( $vehicle['vin'] ?? '' ) ) );

			// The VDP route only resolves real 17-character VINs.
			if ( preg_match( '/^' . Intice_VDP::VIN_PATTERN . '$/', $vin ) ) {
				$urls[ $vin ] = Intice_VDP::vdp_url( $vin, $post_type, $vehicle );
			}
		}

		unset( $response );

		// Stable order, so a vehicle doesn't jump between pages when Nexus reorders the feed.
		ksort( $urls );
		$urls = array_merge( array( home_url( '/' . $post_type . '/' ) ), array_values( $urls ) );

		$data = array(
			'urls'       => $urls,
			'changed_at' => $this->track_change( $post_type, $urls ),
		);

		// Read again: get_vehicles() may have just fetched a newer list.
		$signature = $this->get_signature( $post_type, $filters );

		if ( null !== $signature ) {
			set_transient( $cache_key, $data + array( 'signature' => $signature ), Intice_Api_Client::CACHE_TTL_VEHICLES );
		}

		return $data;
	}

	/**
	 * Identifies the data a URL list was built from: list fetch time, SOC filters and site URL.
	 *
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @param array  $filters   Nexus list filters.
	 * @return string|null Null when no vehicle list is cached, i.e. the URLs can't be cached either.
	 */
	private function get_signature( string $post_type, array $filters ): ?string {
		$fetched_at = Intice_Api_Client::get_vehicles_fetched_at( $filters );

		if ( null === $fetched_at ) {
			return null;
		}

		return md5( (string) wp_json_encode( array( $fetched_at, Api_Settings::get_active_filters( $post_type ), home_url() ) ) );
	}

	/**
	 * When the set of URLs last changed.
	 *
	 * @param string   $post_type 'listings' or 'used-listings'.
	 * @param string[] $urls      Current URLs.
	 * @return int Unix time.
	 */
	private function track_change( string $post_type, array $urls ): int {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		// Paths only: the same inventory requested over http and https is not a change.
		$hash = md5( implode( "\n", array_map( 'wp_make_link_relative', $urls ) ) );

		if ( ( $state[ $post_type ]['hash'] ?? '' ) !== $hash ) {
			$state[ $post_type ] = array(
				'hash'       => $hash,
				'changed_at' => time(),
			);
			update_option( self::STATE_OPTION, $state, false );
		}

		return (int) $state[ $post_type ]['changed_at'];
	}

	/**
	 * Whether the post type is hidden from search results in Yoast's settings.
	 *
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @return bool
	 */
	private function is_noindex( string $post_type ): bool {
		$titles = get_option( 'wpseo_titles', array() );

		return is_array( $titles ) && ! empty( $titles[ 'noindex-' . $post_type ] );
	}

	/**
	 * Number of sitemap pages.
	 *
	 * @param string[] $urls All URLs of a sitemap.
	 * @return int
	 */
	private function count_pages( array $urls ): int {
		return max( 1, (int) ceil( count( $urls ) / $this->get_entries_per_page() ) );
	}

	/**
	 * URLs per sitemap page — Yoast's own limit, including any site-specific override.
	 *
	 * @return int
	 */
	private function get_entries_per_page(): int {
		return max( 1, (int) apply_filters( 'wpseo_sitemap_entries_per_page', 1000 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Yoast's own filter.
	}
}
