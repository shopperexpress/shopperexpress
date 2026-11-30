<?php
/**
 * WordPress Ajax.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Api\Intice_Api_Client;
use App\Components\Api\Intice_Rest;
use App\Components\Theme_Component;
use WP_Query;

/**
 * Class Shortcode
 *
 * @package App\Components\Base
 */
class Shortcode implements Theme_Component {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action(
			'init',
			function () {

				$methods = get_class_methods( $this );

				foreach ( $methods as $method ) {
					if ( in_array( $method, array( 'register', '__construct' ), true ) ) {
						continue;
					}

					add_shortcode( $method, array( $this, $method ) );
				}
			}
		);

		/*
		 * WordPress does not re-parse shortcodes that appear in the output of another
		 * shortcode. Wrappers defined outside the theme (e.g. a Code Snippets
		 * [sc_pricing_expiration_disclaimer]) return text containing [current_date],
		 * which would otherwise be printed literally.
		 */
		add_filter(
			'do_shortcode_tag',
			function ( $output, $tag ) {
				if ( 'current_date' !== $tag && is_string( $output ) && false !== strpos( $output, '[current_date' ) ) {
					return do_shortcode( $output );
				}
				return $output;
			},
			10,
			2
		);
	}

	/**
	 * Lease Payment shortcode.
	 *
	 * Usage: [lease_payment id="POST_ID"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function lease_payment( $atts = array() ) {
		$post_id = ! empty( $atts['id'] ) ? $atts['id'] : get_the_ID();
		$value   = get_field( 'lease_payment', $post_id );
		return $value ? esc_html( $value ) : '';
	}

	/**
	 * Year shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function year( $atts = array() ) {
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		return esc_html( get_field( 'year', $post_id ) ?: '' );
	}

	/**
	 * Make shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function make( $atts = array() ) {
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		return esc_html( get_field( 'make', $post_id ) ?: '' );
	}

	/**
	 * Model shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function model( $atts = array() ) {
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		return esc_html( get_field( 'model', $post_id ) ?: '' );
	}

	/**
	 * Trim shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function trim( $atts = array() ) {
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		return esc_html( get_field( 'trim', $post_id ) ?: '' );
	}

	/**
	 * Stock count shortcode.
	 *
	 * Usage: [stock condition="new" status="In Transit"]
	 *        [stock condition="used" field="body_style" value="SUV"]
	 *
	 * `status` is shorthand for filtering on the "vehicle-status" field (the
	 * same field the SOC → API Settings → Filters UI calls "Vehicle Status";
	 * Nexus feeds populate it with free-text values such as "In Stock",
	 * "In Transit", "On Order", "Sold" — match is case-insensitive). For
	 * anything else, use the generic `field`/`value` (optionally `operator`,
	 * default "=") pair — any key Intice_Rest::get_sort_field_value() can
	 * resolve (make, model, year, body_style, drivetrain, fuel_type, …) works.
	 * `status` and `field`/`value` are mutually exclusive; `status` wins if both are set.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function stock( $atts = array() ) {
		$condition = ! empty( $atts['condition'] ) ? strtolower( $atts['condition'] ) : 'new';
		$post_type = $condition == 'used' ? 'used-listings' : 'listings';

		$field    = ! empty( $atts['status'] ) ? 'vehicle-status' : ( $atts['field'] ?? '' );
		$value    = ! empty( $atts['status'] ) ? $atts['status'] : ( $atts['value'] ?? '' );
		$operator = ! empty( $atts['operator'] ) ? $atts['operator'] : '=';

		if ( \App\is_api_mode() ) {
			// get_vehicles_count() only reads meta.total from the raw API response, so it
			// can't apply the SOC → API Settings → Filters exclusion rules (those run against
			// full vehicle data). Reuse the same cached fetch + filter pass as
			// get_listings_count() so this never shows a number the SRP grid doesn't back up.
			$vehicles = \get_api_vehicles_by_condition( $condition );

			// Nexus unreachable and nothing cached: show the last good number, never a bogus 0.
			$lkg_key = 'wps_stock_lkg_' . md5( wp_json_encode( array( $condition, $field, $value, $operator ) ) );
			if ( null === $vehicles ) {
				$last_good = get_transient( $lkg_key );

				Intice_Api_Client::record_event(
					'count_unavailable',
					(string) $condition,
					sprintf( /* translators: %s: shortcode filter. */ __( '[stock] count (%s): no vehicle list available.', 'shopperexpress' ), $field ? "{$field} {$operator} {$value}" : 'all' ),
					false !== $last_good
						? sprintf( /* translators: %d: vehicle count. */ __( 'Last good count (%d)', 'shopperexpress' ), (int) $last_good )
						: __( '0 (no last good value)', 'shopperexpress' )
				);

				return false !== $last_good ? (int) $last_good : 0;
			}

			$vehicles = Intice_Rest::apply_vehicle_filters( $vehicles, $post_type );

			if ( '' !== $field && '' !== (string) $value ) {
				$rule = array(
					'field'      => $field,
					'custom_key' => $field,
					'operator'   => $operator,
					'value'      => $value,
				);

				$vehicles = array_filter(
					$vehicles,
					fn( $vehicle ) => Intice_Rest::filter_row_matches( $vehicle, $rule )
				);
			}

			if ( count( $vehicles ) > 0 ) {
				set_transient( $lkg_key, count( $vehicles ), 7 * DAY_IN_SECONDS );
			} else {
				$was = get_transient( $lkg_key );

				if ( false !== $was && (int) $was > 0 ) {
					Intice_Api_Client::record_event(
						'count_dropped',
						(string) $condition,
						sprintf( /* translators: 1: shortcode filter, 2: previous count. */ __( '[stock] count (%1$s) dropped from %2$d to 0.', 'shopperexpress' ), $field ? "{$field} {$operator} {$value}" : 'all', (int) $was ),
						__( '0', 'shopperexpress' )
					);
				}
			}

			return count( $vehicles );
		}

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);

		// "vehicle-status" is a real ACF field on both listings/used-listings
		// (populated from the dealer feed, same free-text values as the API's
		// vehicle-status field: "In Stock", "In Transit", "On Order", "Sold").
		// Any other `field` name works the same way once a matching meta key exists.
		if ( '' !== $field && '' !== (string) $value ) {
			$args['meta_query'] = array(
				array(
					'key'     => $field,
					'value'   => $value,
					'compare' => in_array( $operator, array( '>=', '<=', '>', '<' ), true ) ? $operator : '=',
				),
			);
		}

		$query = new WP_Query( $args );

		return $query->post_count;
	}

	/**
	 * Show — generic field/taxonomy reader.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function show( $atts = array() ) {

		if ( ! is_singular() ) {
			return '';
		}

		$post_id = get_the_ID();

		if ( ! empty( $atts['tax'] ) ) {
			return get_field( $atts['tax'], $post_id );
		}

		if ( ! empty( $atts['field'] ) ) {
			$output = get_field( $atts['field'], $post_id );
			return is_array( $output ) ? '' : (string) $output;
		}

		return '';
	}

	/**
	 * Generic get_field shortcode handler.
	 *
	 * @param array  $atts Attributes.
	 * @param string $content Optional content between shortcode tags.
	 * @return string
	 */
	public function get_field( $atts = array(), $content = '' ) {
		$field = ! empty( $atts['field'] ) ? $atts['field'] : '';

		if ( empty( $field ) ) {
			return '';
		}

		$post_id = ! empty( $atts['id'] ) ? $atts['id'] : get_the_ID();
		$value   = get_field( $field, $post_id );

		if ( is_array( $value ) ) {
			$value = implode( ', ', $value );
		}

		if ( empty( $value ) ) {
			return '';
		}

		$output = ( '' !== $content ? $content . ' ' : '' ) . $value;

		if ( ! empty( $atts['tag'] ) ) {
			$output = sprintf(
				'<%1$s>%2$s</%1$s>',
				esc_attr( $atts['tag'] ),
				$output
			);
		}

		return $output;
	}

	/**
	 * Price
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function price( $atts = array() ) {
		$output  = "<span class='js-is-empty'>";
		$post_id = ! empty( $atts['id'] ) ? $atts['id'] : get_the_ID();
		$price   = get_field( 'price', $post_id );
		if ( $price ) {
			$output .= $price;
		}
		$output .= '</span>';
		return $output;
	}

	/**
	 * Loan Term
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function loan_term( $atts = array() ) {
		$output  = "<span class='js-is-empty'>";
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		$value   = get_field( 'loanterm', $post_id );
		if ( $value ) {
			$output .= $value;
		}
		$output .= '</span>';
		return $output;
	}

	/**
	 * Loan APR
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function loan_apr( $atts = array() ) {
		$output  = "<span class='js-is-empty'>";
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		$value   = get_field( 'loanapr', $post_id );
		if ( $value ) {
			$output .= $value;
		}
		$output .= '</span>';
		return $output;
	}

	/**
	 * Lease Term
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function lease_term( $atts = array() ) {
		$output  = "<span class='js-is-empty'>";
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		$value   = get_field( 'leaseterm', $post_id );
		if ( $value ) {
			$output .= $value;
		}
		$output .= '</span>';
		return $output;
	}

	/**
	 * Down Payment
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function due_at_signing( $atts = array() ) {
		$output  = "<span class='js-is-empty'>";
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		$value   = get_field( 'down_payment', $post_id );
		if ( $value ) {
			$output .= $value;
		}
		$output .= '</span>';
		return $output;
	}

	/**
	 * Total of Payments
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function total_of_payments( $atts = array() ) {
		$output  = "<span class='js-is-empty'>";
		$post_id = ! empty( $atts['id'] ) ? (int) $atts['id'] : get_the_ID();
		$value   = get_field( 'totalofpmts', $post_id );
		if ( $value ) {
			$output .= $value;
		}
		$output .= '</span>';
		return $output;
	}

	/**
	 * Offer Payment
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function offer_payment( $atts = array() ) {
		$acf_prefix = 'service-';
		global $post;
		$post_id       = $post->ID;
		$condition     = wps_get_term( $post_id, 'condition' );
		$loanterm      = get_field( 'loanterm', $post_id );
		$loanapr       = get_field( 'loanapr', $post_id );
		$down_payment  = wps_get_term( $post_id, 'down-payment' );
		$lease_payment = wps_get_term( $post_id, 'lease-payment' );
		$loan_payment  = wps_get_term( $post_id, 'loan-payment' );
		$leaseterm     = wps_get_term( $post_id, 'leaseterm' );
		$is_used       = in_array( $condition, array( 'Slightly Used', 'Used' ), true );

		while ( have_rows( $acf_prefix . 'offers_flexible_content', 'options' ) ) :
			the_row();
			if ( get_row_layout() == 'payment' && have_rows( 'payment_list' ) ) {
				while ( have_rows( 'payment_list' ) ) :
					the_row();
					$link         = get_sub_field( 'link' );
					$lock         = get_sub_field( 'lock' );
					$show_payment = $lock ? get_sub_field( 'show_payment' ) : false;
					$show_event   = get_sub_field( 'show_event' );

					$down_payment = ( '' !== trim( (string) $down_payment ) ) ? $down_payment : number_format( $price );

					switch ( $atts['type'] ) {
						case 'lease-payment':
							if ( '' !== trim( (string) $down_payment ) && $lease_payment ) {
								$lease_payment = ! empty( $lease_payment ) ? '$' . number_format( $lease_payment ) : null;
								$output        = ! empty( $lease_payment ) ? '<span class="savings">$' . $down_payment . ' ' . __( 'DOWN', 'shopperexpress' ) . '</span>' . $lease_payment . ' <sub>/mo</sub>' : null;
							} else {
								$output = null;
							}
							break;

						case 'Disclosure_loan':
							if ( ! $is_used ) {
								$output = $loanterm ? '<span class="savings">' . $loanterm . ' ' . __( 'mos.', 'shopperexpress' ) . '</span>' : '';
								if ( $loanapr ) {
									$output .= $loanapr . '% <sub>APR</sub>';
								}
							} else {
								$output = 2;
							}
							break;

						case 'Disclosure_lease':
							if ( '' !== trim( (string) $down_payment ) && $lease_payment ) {
								$lease_payment = ! empty( $lease_payment ) && $lease_payment != 'None' && $lease_payment > 0 ? '$' . number_format( $lease_payment ) : null;
								$output        = ! empty( $lease_payment ) ? '<span class="savings">$' . $down_payment . ' ' . __( 'DOWN', 'shopperexpress' ) . ' ' . $leaseterm . ' ' . __( 'mos.', 'shopperexpress' ) . '</span>' . $lease_payment . ' <sub>/mo</sub>' : null;
							} else {
								$output = null;
							}
							break;

						case 'Disclosure_Cash':
							if ( ! $is_used ) {
								$cash_offer       = get_field( 'cash_offer' );
								$cash_offer       = is_int( $cash_offer ) ? '$' . number_format( $cash_offer ) : $cash_offer;
								$cash_offer_label = get_field( 'cash_offer_label' );
								$output           = ! empty( $cash_offer ) ? '<span class="savings">' . $cash_offer_label . '</span>' . $cash_offer : null;
							} else {
								$output = null;
							}
							break;

						default:
							$loan_payment = ! empty( $loan_payment ) && $loan_payment != 'None' ? '$' . number_format( $loan_payment ) . ' <sub>/mo</sub>' : null;
							$output       = ! empty( $loan_payment ) ? '<span class="savings">$' . $down_payment . ' ' . __( 'DOWN', 'shopperexpress' ) . '</span>' . $loan_payment : null;
							break;
					}

				endwhile;
			}
		endwhile;

		return strip_tags( $output );
	}

	/**
	 * Offer Content
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function offer_content( $atts = array() ) {
		global $post;
		$post_id = $post->ID;
		switch ( $atts['type'] ) {
			case 'lease':
				$output = get_field( 'disclosure_lease', $post_id );
				break;
			case 'loan':
				$output = get_field( 'disclosure_finance', $post_id );
				break;
			case 'cash':
				$output = get_field( 'disclosure_cash', $post_id );
				break;
		}

		return strip_tags( $output );
	}

	/**
	 * Site URL
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function site_url( $atts = array() ) {
		return get_template_directory_uri() . '/assets/';
	}

	/**
	 * Current Date.
	 *
	 * Usage: [current_date]
	 *        [current_date format="F j, Y"]
	 *        [current_date format="Y" offset="+1 year"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function current_date( $atts = array() ) {
		$format = ! empty( $atts['format'] ) ? $atts['format'] : get_option( 'date_format' );
		$offset = ! empty( $atts['offset'] ) ? $atts['offset'] : 'now';

		$timestamp = strtotime( $offset, current_time( 'timestamp' ) );

		if ( false === $timestamp ) {
			$timestamp = current_time( 'timestamp' );
		}

		return esc_html( wp_date( $format, $timestamp ) );
	}
}
