<?php
/**
 * Similar Cars widget data for New and Used vehicle pages.
 *
 * Builds one normalized card array for both data sources (Intice Nexus API and
 * WordPress posts), so template-parts/similar-cars.php does not care which one
 * the site uses.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Api\Intice_Api_Client;
use App\Components\Api\Intice_Rest;
use App\Components\Api\Intice_VDP;
use App\Components\Theme_Component;

/**
 * Similar Cars component.
 */
class Similar_Cars implements Theme_Component {

	/**
	 * How many cars the widget shows at most.
	 */
	const LIMIT = 12;

	/**
	 * How long the matching post IDs are cached (WordPress mode).
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Register component.
	 *
	 * The widget is rendered directly by the VDP templates, so there is nothing
	 * to hook.
	 *
	 * @return void
	 */
	public function register(): void {}

	/**
	 * Whether the site has switched the widget on.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return function_exists( 'get_field' ) && (bool) get_field( 'similar_cars_widget', 'options' );
	}

	/**
	 * Cards for a vehicle stored in WordPress.
	 *
	 * @param int    $post_id   Current vehicle.
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @return array List of card arrays.
	 */
	public static function get_cpt_cards( int $post_id, string $post_type ): array {
		$ids = self::get_cpt_ids( $post_id, $post_type );

		if ( empty( $ids ) ) {
			return array();
		}

		update_meta_cache( 'post', $ids );
		_prime_post_caches( $ids, false, false );

		$price_row = self::get_price_row( $post_type );
		$cards     = array();

		foreach ( $ids as $id ) {
			if ( count( $cards ) >= self::LIMIT ) {
				break;
			}

			// The ID list is cached, so re-check what may have changed since.
			if ( 'publish' !== get_post_status( $id ) || self::is_sold( get_field( 'sold', $id ) ) ) {
				continue;
			}

			$vehicle = array(
				'year'           => (string) get_field( 'year', $id ),
				'make'           => (string) get_field( 'make', $id ),
				'model'          => (string) get_field( 'model', $id ),
				'trim'           => (string) get_field( 'trim', $id ),
				'body_style'     => (string) get_field( 'body_style', $id ),
				'exterior_color' => (string) get_field( 'exterior_color', $id ),
			);

			$gallery  = \App\resolve_cpt_vehicle_gallery( $id, (string) get_field( 'use_images_list', $id ) );
			$favorite = shortcode_exists( 'favorite_button' ) ? do_shortcode( '[favorite_button post_id="' . (int) $id . '"]' ) : '';
			$value    = $price_row ? (float) get_field( $price_row['field'], $id ) : 0;

			$cards[] = self::build_card(
				$vehicle,
				$post_type,
				array(
					'url'      => (string) get_permalink( $id ),
					'image'    => (string) ( $gallery[0]['image_url'] ?? '' ),
					'mileage'  => (float) get_field( 'mileage', $id ),
					'price'    => $price_row ? self::price_html( $price_row, $value, (string) $id ) : self::built_price_html(
						'template-parts/components/payment_list_new',
						array(
							'post_id'   => $id,
							'post_type' => $post_type,
						)
					),
					'favorite' => $favorite,
				)
			);
		}

		return $cards;
	}

	/**
	 * Cards for a vehicle coming from the Intice Nexus API.
	 *
	 * @param array  $current   Current Intice vehicle.
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @return array List of card arrays.
	 */
	public static function get_api_cards( array $current, string $post_type ): array {
		$condition = 'used-listings' === $post_type ? 'used' : 'new';
		$response  = Intice_Api_Client::instance()->get_vehicles( array( 'condition' => $condition ) );

		if ( is_wp_error( $response ) || empty( $response['data'] ) ) {
			return array();
		}

		$current_vin = strtoupper( (string) ( $current['vin'] ?? '' ) );
		$target      = self::api_match_data( $current );
		$matches     = array();

		foreach ( Intice_Rest::apply_vehicle_filters( $response['data'], $post_type ) as $vehicle ) {
			$vin = strtoupper( (string) ( $vehicle['vin'] ?? '' ) );

			if ( ! $vin || $vin === $current_vin || ! empty( $vehicle['sold'] ) ) {
				continue;
			}

			$rank = self::rank( $target, self::api_match_data( $vehicle ) );

			if ( null !== $rank ) {
				$matches[] = array(
					'rank'    => $rank,
					'vehicle' => $vehicle,
				);
			}
		}

		usort( $matches, static fn( $a, $b ) => $a['rank'] <=> $b['rank'] );

		$price_row = self::get_price_row( $post_type );
		$cards     = array();

		foreach ( array_slice( $matches, 0, self::LIMIT ) as $match ) {
			$vehicle = $match['vehicle'];
			$vin     = strtoupper( (string) $vehicle['vin'] );
			$gallery = \App\resolve_vehicle_gallery( $vehicle );
			$value   = 0;

			if ( $price_row ) {
				$value = (float) ( $vehicle['price_sort'] ?? $vehicle['price'] ?? 0 );
			}

			$cards[] = self::build_card(
				array(
					'year'           => (string) ( $vehicle['year'] ?? '' ),
					'make'           => (string) ( $vehicle['make'] ?? '' ),
					'model'          => (string) ( $vehicle['model'] ?? '' ),
					'trim'           => \App\resolve_vehicle_field( $vehicle, 'trim' ),
					'body_style'     => \App\resolve_vehicle_field( $vehicle, 'body_style' ),
					'exterior_color' => (string) ( $vehicle['exterior_color'] ?? '' ),
				),
				$post_type,
				array(
					'url'      => Intice_VDP::vdp_url( $vin, $post_type, $vehicle ),
					'image'    => (string) ( $gallery[0]['url'] ?? '' ),
					'mileage'  => (float) ( $vehicle['mileage'] ?? 0 ),
					'price'    => $price_row ? self::price_html( $price_row, $value, $vin ) : self::built_price_html(
						'template-parts/api/payment_list_new',
						array(
							'vehicle'   => $vehicle,
							'post_type' => $post_type,
						)
					),
					'favorite' => sprintf(
						'<button type="button" class="api-favorite-button" data-postid="%1$s" data-posttype="%2$s" aria-label="%3$s"><i class="sf-icon-star-empty"></i></button>',
						esc_attr( $vin ),
						esc_attr( $post_type ),
						esc_attr__( 'Add to favorite', 'shopperexpress' )
					),
				)
			);
		}

		return $cards;
	}

	/**
	 * Matching post IDs in display order (WordPress mode), cached.
	 *
	 * @param int    $post_id   Current vehicle.
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @return int[]
	 */
	private static function get_cpt_ids( int $post_id, string $post_type ): array {
		$cache_key = 'similar_cars_' . $post_id;
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$all = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'post__not_in'     => array( $post_id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
				'suppress_filters' => false,
			)
		);

		update_meta_cache( 'post', array_merge( $all, array( $post_id ) ) );

		$target  = self::cpt_match_data( $post_id );
		$matches = array();

		foreach ( $all as $id ) {
			if ( self::is_sold( get_post_meta( $id, 'sold', true ) ) ) {
				continue;
			}

			$rank = self::rank( $target, self::cpt_match_data( (int) $id ) );

			if ( null !== $rank ) {
				$matches[ (int) $id ] = $rank;
			}
		}

		uasort( $matches, static fn( $a, $b ) => $a <=> $b );

		$ids = array_keys( $matches );

		set_transient( $cache_key, $ids, self::CACHE_TTL );

		return $ids;
	}

	/**
	 * Fields used to compare vehicles, read from post meta.
	 *
	 * @param int $post_id Vehicle.
	 * @return array{make:string,model:string,body_style:string,price:float}
	 */
	private static function cpt_match_data( int $post_id ): array {
		return array(
			'make'       => self::normalize( get_post_meta( $post_id, 'make', true ) ),
			'model'      => self::normalize( get_post_meta( $post_id, 'model', true ) ),
			'body_style' => self::normalize( get_post_meta( $post_id, 'body_style', true ) ),
			'price'      => (float) get_post_meta( $post_id, 'price', true ),
		);
	}

	/**
	 * Fields used to compare vehicles, read from an Intice vehicle.
	 *
	 * @param array $vehicle Intice vehicle.
	 * @return array{make:string,model:string,body_style:string,price:float}
	 */
	private static function api_match_data( array $vehicle ): array {
		return array(
			'make'       => self::normalize( $vehicle['make'] ?? '' ),
			'model'      => self::normalize( $vehicle['model'] ?? '' ),
			'body_style' => self::normalize( \App\resolve_vehicle_field( $vehicle, 'body_style' ) ),
			'price'      => (float) ( $vehicle['price_sort'] ?? $vehicle['price'] ?? 0 ),
		);
	}

	/**
	 * Sort rank of a candidate: same model first, then same body style; inside
	 * each group the closest price first, unknown prices last.
	 *
	 * @param array $target    Current vehicle match data.
	 * @param array $candidate Candidate match data.
	 * @return array|null Comparable rank, or null when the car is not similar.
	 */
	private static function rank( array $target, array $candidate ): ?array {
		$same_model = '' !== $target['model'] && $target['model'] === $candidate['model'] && $target['make'] === $candidate['make'];
		$same_body  = '' !== $target['body_style'] && $target['body_style'] === $candidate['body_style'];

		if ( ! $same_model && ! $same_body ) {
			return null;
		}

		$difference = ( $target['price'] > 0 && $candidate['price'] > 0 )
			? abs( $target['price'] - $candidate['price'] )
			: PHP_FLOAT_MAX;

		return array( $same_model ? 0 : 1, $difference );
	}

	/**
	 * Lower-cased, trimmed value for comparisons.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function normalize( $value ): string {
		return is_scalar( $value ) ? mb_strtolower( trim( (string) $value ) ) : '';
	}

	/**
	 * Whether the `sold` field (free text in the import) marks a car as sold.
	 *
	 * @param mixed $value Field value.
	 * @return bool
	 */
	private static function is_sold( $value ): bool {
		return ! in_array( self::normalize( $value ), array( '', '0', 'no', 'false' ), true );
	}

	/**
	 * Assemble one card.
	 *
	 * @param array  $vehicle   Year, make, model, trim, body_style, exterior_color.
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @param array  $data      url, image, mileage, price, favorite.
	 * @return array
	 */
	private static function build_card( array $vehicle, string $post_type, array $data ): array {
		$condition = 'used-listings' === $post_type ? __( 'Used', 'shopperexpress' ) : __( 'New', 'shopperexpress' );
		$name      = array( $condition, $vehicle['year'], $vehicle['make'], $vehicle['model'], $vehicle['body_style'], $vehicle['trim'] );
		$alt       = array( $vehicle['year'], $vehicle['make'], $vehicle['model'], $vehicle['trim'], $vehicle['exterior_color'] );

		return array(
			'url'      => $data['url'],
			'name'     => trim( (string) preg_replace( '/\s+/', ' ', implode( ' ', array_filter( $name ) ) ) ),
			'image'    => $data['image'] ? $data['image'] : (string) get_default_image( $post_type ),
			'alt'      => implode( ' ', array_filter( $alt ) ) . ' - ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'mileage'  => $data['mileage'] > 0 ? number_format( (int) $data['mileage'] ) . ' ' . __( 'mi', 'shopperexpress' ) : '',
			'price'    => $data['price'],
			'favorite' => $data['favorite'],
		);
	}

	/**
	 * The selling-price row of the `payment_list` option that has "Show on SRP"
	 * for this post type.
	 *
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @return array|null Row settings, or null when no price may be shown.
	 */
	private static function get_price_row( string $post_type ): ?array {
		$price_fields = array( 'price', 'price_sort' );
		$found        = null;

		while ( have_rows( 'payment_list', 'options' ) ) {
			the_row();

			// The loop always runs to the end so ACF resets its row pointer.
			if ( $found || ! get_sub_field( 'show_on_srp' ) || ! in_array( get_sub_field( 'vehicle_type' ), array( $post_type, 'All' ), true ) ) {
				continue;
			}

			if ( 'payment' === get_row_layout() ) {
				$type = get_sub_field( 'payment_type' );
				$show = get_sub_field( 'show_payment' );

				if ( ! in_array( $type['value'] ?? '', $price_fields, true ) || 'hidden' === $show ) {
					continue;
				}

				$symbol = get_sub_field( 'show_symbol' );
				$found  = array(
					'field'       => $type['value'],
					'locked'      => 'visible' !== $show,
					'lock'        => (string) get_sub_field( 'lock_text' ),
					'threshold'   => get_sub_field( 'show_text_if_less_than' ) ? (float) get_sub_field( 'price' ) : 0,
					'replacement' => (string) get_sub_field( 'title_condition' ),
					'prefix'      => ( $symbol && 'none' !== $symbol ) ? $symbol : '',
					'suffix'      => get_sub_field( 'add_asterisk' ) ? '*' : '',
				);
			} elseif ( 'enhanced_payment' === get_row_layout() ) {
				$field = strtolower( (string) get_sub_field( 'show_payment' ) );

				if ( ! in_array( $field, $price_fields, true ) ) {
					continue;
				}

				$found = array(
					'field'       => $field,
					'locked'      => (bool) get_sub_field( 'lock' ),
					'lock'        => (string) get_sub_field( 'lock_text' ),
					'threshold'   => 0,
					'replacement' => '',
					'prefix'      => '',
					'suffix'      => '',
				);
			}
		}

		return $found;
	}

	/**
	 * Price markup for a card. A locked amount is never written into the HTML.
	 *
	 * @param array|null $row   Result of get_price_row().
	 * @param float      $value Vehicle price.
	 * @param string     $id    Post ID or VIN, passed to the unlock form.
	 * @return string Escaped HTML, or an empty string.
	 */
	private static function price_html( ?array $row, float $value, string $id ): string {
		if ( ! $row ) {
			return '';
		}

		if ( $row['locked'] && ! wps_auth() ) {
			return sprintf(
				'<button type="button" class="btn btn-primary unlock-item" data-post="%1$s" data-bs-toggle="modal" data-bs-target="#unlockSavingsModal">%2$s</button>',
				esc_attr( $id ),
				esc_html( $row['lock'] ? $row['lock'] : __( 'Unlock Price', 'shopperexpress' ) )
			);
		}

		if ( $value <= 0 || $value <= $row['threshold'] ) {
			$text = wp_strip_all_tags( $row['replacement'] );

			return $text ? '<span>' . esc_html( $text ) . '</span>' : '';
		}

		return '<span>' . esc_html( $row['prefix'] . '$' . number_format( (int) $value ) . $row['suffix'] ) . '</span>';
	}

	/**
	 * Price of a card on sites priced by `payment_list_new`.
	 *
	 * That template holds all the calculations, so it is run as the listing page
	 * runs it, and the last full-size price line a logged-out visitor sees is
	 * taken. Lines for unlocked visitors are always skipped, which keeps their
	 * amounts out of the HTML even behind a full-page cache.
	 *
	 * @param string $template Template part to run.
	 * @param array  $args     Its arguments, without the style.
	 * @return string Escaped HTML, or an empty string.
	 */
	private static function built_price_html( string $template, array $args ): string {
		ob_start();
		get_template_part(
			$template,
			null,
			$args + array(
				'style'     => 'archive',
				'is_single' => false,
			)
		);

		// Small-print lines are printed in a second list; only the first one holds prices.
		$html = explode( '</ul>', (string) ob_get_clean() )[0];

		if ( '' === trim( $html ) ) {
			return '';
		}

		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?><ul>' . $html . '</ul>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath = new \DOMXPath( $document );
		$lines = $xpath->query( '//li[not(contains(@class,"pay-unlocked")) and not(contains(@class,"text--sm")) and not(contains(@class,"accessory"))]//strong[@class="price"]' );
		$price = '';

		foreach ( $lines as $line ) {
			$text = trim( $line->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

			// Skip struck-through amounts and "+$" / "-$" adjustment lines.
			if ( '' === $text || $line->getElementsByTagName( 's' )->length || '+' === $text[0] || '-' === $text[0] ) {
				continue;
			}

			$price = $text;
		}

		return '' !== $price ? '<span>' . esc_html( $price ) . '</span>' : '';
	}
}
