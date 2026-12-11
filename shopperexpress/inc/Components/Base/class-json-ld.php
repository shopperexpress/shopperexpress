<?php
/**
 * WordPress JSON LD.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Theme_Component;

/**
 * Class JSON_LD
 *
 * @package App\Base\Component
 */
class JSON_LD implements Theme_Component {

	/**
	 * Default field config — matches current hardcoded behaviour.
	 * mode:'legacy' means this config is ignored and legacy methods run as-is.
	 *
	 * @var array
	 */
	private const DEFAULT_CONFIG = array(
		'mode'          => 'legacy',
		'post_types'    => array( 'listings', 'used-listings', 'offers', 'lease-offers', 'finance-offers', 'conditional-offers' ),
		'archive_limit' => 24,
		'vehicle'       => array(
			'name'                        => array( 'enabled' => true ),
			'description'                 => array( 'enabled' => true ),
			'image'                       => array( 'enabled' => true ),
			'brand'                       => array( 'enabled' => true,  'acf_key' => 'make'           ),
			'model'                       => array( 'enabled' => true,  'acf_key' => 'model'          ),
			'vehicleConfiguration'        => array( 'enabled' => true,  'acf_key' => 'trim'           ),
			'vehicleModelDate'            => array( 'enabled' => true,  'acf_key' => 'year'           ),
			'bodyType'                    => array( 'enabled' => true,  'acf_key' => 'body_style'     ),
			'vehicleIdentificationNumber' => array( 'enabled' => true,  'acf_key' => 'vin'            ),
			'vehicleEngine'               => array( 'enabled' => true,  'acf_key' => 'engine'         ),
			'fuelType'                    => array( 'enabled' => true,  'acf_key' => 'fuel_type'      ),
			'vehicleTransmission'         => array( 'enabled' => true,  'acf_key' => 'transmission'   ),
			'mileageFromOdometer'         => array( 'enabled' => true,  'acf_key' => 'mileage'        ),
			'color'                       => array( 'enabled' => true,  'acf_key' => 'exterior_color' ),
			'vehicleInteriorColor'        => array( 'enabled' => false, 'acf_key' => 'interior_color' ),
			'offers'                      => array( 'enabled' => true ),
			'offers_sub'                  => array(
				'price_currency' => 'USD',
				'price_key'      => 'price',
				'availability'   => 'InStock',
				'condition'      => 'auto',
				'seller_name_key' => 'dealer_name',
				'seller_url_key'  => 'dealer_url',
			),
			'additionalProperty'          => array( 'enabled' => true ),
			'features_limit'              => 0,
			// Extended Specs (all off by default — opt-in).
			'numberOfDoors'              => array( 'enabled' => false, 'acf_key' => 'doors'             ),
			'driveWheelConfiguration'    => array( 'enabled' => false, 'acf_key' => 'drive_type'        ),
			'vehicleSeatingCapacity'     => array( 'enabled' => false, 'acf_key' => 'seating_capacity'  ),
			'fuelConsumption'            => array( 'enabled' => false, 'acf_key' => 'mpg_city'          ),
			'knownVehicleDamages'        => array( 'enabled' => false, 'acf_key' => 'known_damages'     ),
			'vehicleSpecialUsage'        => array( 'enabled' => false, 'acf_key' => 'certified'         ),
			'meetsEmissionStandard'      => array( 'enabled' => false, 'acf_key' => 'emission_standard' ),
			'numberOfForwardGears'       => array( 'enabled' => false, 'acf_key' => 'gears'             ),
		),
		'custom_properties' => array(),
		// Generic "offers" post type (ACF group "Single: Offers" — price / information / year·make·model).
		'offer'             => array(
			'name'          => array( 'enabled' => true,  'acf_key' => '',            'static_value' => '' ),
			'description'   => array( 'enabled' => true,  'acf_key' => 'information', 'static_value' => '' ),
			'priceCurrency' => array( 'enabled' => true,  'acf_key' => '',            'static_value' => 'USD' ),
			'price'         => array( 'enabled' => true,  'acf_key' => 'price',       'static_value' => '' ),
			'validThrough'  => array( 'enabled' => false, 'acf_key' => '',            'static_value' => '' ),
			'availability'  => array( 'enabled' => true,  'acf_key' => '',            'static_value' => 'InStock' ),
			'url'           => array( 'enabled' => true,  'acf_key' => '',            'static_value' => '' ),
		),
		'lease_offer'       => array(
			'name'          => array( 'enabled' => true,  'acf_key' => '',            'static_value' => '' ),
			'description'   => array( 'enabled' => true,  'acf_key' => 'description', 'static_value' => '' ),
			'priceCurrency' => array( 'enabled' => true,  'acf_key' => '',            'static_value' => 'USD' ),
			'price'         => array( 'enabled' => true,  'acf_key' => 'payment',     'static_value' => '' ),
			'validThrough'  => array( 'enabled' => true,  'acf_key' => 'end_date',    'static_value' => '' ),
			'availability'  => array( 'enabled' => true,  'acf_key' => '',            'static_value' => 'InStock' ),
			'url'           => array( 'enabled' => true,  'acf_key' => '',            'static_value' => '' ),
			'seller'        => array( 'enabled' => true,  'acf_key' => 'dealer_name', 'static_value' => '' ),
		),
		'finance_offer'     => array(
			'name'          => array( 'enabled' => true,  'acf_key' => '',            'static_value' => '' ),
			'description'   => array( 'enabled' => true,  'acf_key' => 'description', 'static_value' => '' ),
			'priceCurrency' => array( 'enabled' => true,  'acf_key' => '',            'static_value' => 'USD' ),
			'price'         => array( 'enabled' => true,  'acf_key' => 'payment',     'static_value' => '' ),
			'validThrough'  => array( 'enabled' => true,  'acf_key' => 'end_date',    'static_value' => '' ),
			'availability'  => array( 'enabled' => true,  'acf_key' => '',            'static_value' => 'InStock' ),
			'url'           => array( 'enabled' => true,  'acf_key' => '',            'static_value' => '' ),
			'seller'        => array( 'enabled' => true,  'acf_key' => 'dealer_name', 'static_value' => '' ),
		),
		'conditional_offer' => array(
			'name'          => array( 'enabled' => true,  'acf_key' => '',                 'static_value' => '' ),
			'description'   => array( 'enabled' => true,  'acf_key' => 'description',      'static_value' => '' ),
			'priceCurrency' => array( 'enabled' => true,  'acf_key' => '',                 'static_value' => 'USD' ),
			'price'         => array( 'enabled' => true,  'acf_key' => 'conditional_cash', 'static_value' => '' ),
			'validThrough'  => array( 'enabled' => true,  'acf_key' => 'end_date',         'static_value' => '' ),
			'availability'  => array( 'enabled' => true,  'acf_key' => '',                 'static_value' => 'InStock' ),
			'url'           => array( 'enabled' => true,  'acf_key' => '',                 'static_value' => '' ),
		),
		'service_offer'     => array(
			'name'          => array( 'enabled' => true,  'acf_key' => '',             'static_value' => '' ),
			'description'   => array( 'enabled' => true,  'acf_key' => 'description',  'static_value' => '' ),
			'priceCurrency' => array( 'enabled' => true,  'acf_key' => '',             'static_value' => 'USD' ),
			'price'         => array( 'enabled' => true,  'acf_key' => 'payment',      'static_value' => '' ),
			'validThrough'  => array( 'enabled' => true,  'acf_key' => 'end_date',     'static_value' => '' ),
			'availability'  => array( 'enabled' => true,  'acf_key' => '',             'static_value' => 'InStock' ),
			'url'           => array( 'enabled' => true,  'acf_key' => '',             'static_value' => '' ),
			'seller'        => array( 'enabled' => true,  'acf_key' => 'dealer_name',  'static_value' => '' ),
			'itemOffered'   => array( 'enabled' => false, 'acf_key' => 'service_name', 'static_value' => '' ),
		),
		'archive_srp'          => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'New & Used Vehicles' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our inventory of new and pre-owned vehicles.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'archive_srp_listings' => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'New Vehicles' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our new vehicle inventory.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'archive_srp_used_listings' => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Pre-Owned Vehicles' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our pre-owned vehicle inventory.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'srp_item'          => array(
			'brand'                       => array( 'enabled' => true ),
			'model'                       => array( 'enabled' => true ),
			'vehicleModelDate'            => array( 'enabled' => true ),
			'vehicleIdentificationNumber' => array( 'enabled' => true ),
			'image'                       => array( 'enabled' => true ),
			'offers'                      => array( 'enabled' => true ),
		),
		'srp_item_offers_sub' => array(
			'price_currency'  => 'USD',
			'price_key'       => 'price',
			'availability'    => 'InStock',
			'condition'       => 'auto',
			'show_seller'     => '1',
			'seller_name_key' => 'dealer_name',
		),
		'offer_srp'         => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Offers' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our current offers and dealer specials.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'lease_offer_srp'   => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Lease Offers' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our current lease offers and special deals.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'finance_offer_srp' => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Finance Offers' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our current finance offers and loan specials.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'conditional_offer_srp' => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Conditional Offers' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our time-limited conditional offers and promotions.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'service_offer_srp' => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Service Offers' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our current service specials and maintenance offers.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'research_srp'      => array(
			'name'        => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Research & Buying Guides' ),
			'description' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => 'Browse our expert buying guides and vehicle research articles.' ),
			'url'         => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			'hasPart'     => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'research'          => array(
			'headline'      => array( 'enabled' => true,  'acf_key' => '',               'static_value' => '' ),
			'description'   => array( 'enabled' => true,  'acf_key' => 'description',    'static_value' => '' ),
			'author'        => array( 'enabled' => true,  'acf_key' => '',               'static_value' => '' ),
			'datePublished' => array( 'enabled' => true,  'acf_key' => '',               'static_value' => '' ),
			'image'         => array( 'enabled' => true,  'acf_key' => 'featured_image', 'static_value' => '' ),
		),
		// Site-wide blocks — output in <head> on every page (not tied to a post type).
		'reviews_schema_enabled' => true,
		'review'                 => array(
			// Name used for the itemReviewed→AutoDealer node; empty acf_key/static_value = site name.
			'itemReviewedName' => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
			// @id used for the itemReviewed→AutoDealer node; empty = home_url() . '#dealer'
			// (the previous hardcoded value). Override only to match the @id already used
			// by the Organization/LocalBusiness schema below when either is enabled, so a
			// page's JSON-LD graph doesn't end up with two disconnected dealer entities.
			'itemReviewedId'   => array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' ),
		),
		'organization_enabled'   => false,
		'organization'           => array(
			'name'      => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'url'       => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'logo'      => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'telephone' => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'street'    => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'city'      => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'state'     => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'zip'       => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'country'   => array( 'enabled' => true,  'acf_key' => '', 'static_value' => 'US' ),
			'sameAs'    => array( 'enabled' => false, 'acf_key' => '', 'static_value' => '' ),
		),
		'local_business_enabled' => false,
		'local_business'         => array(
			'name'      => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'url'       => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'image'     => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'telephone' => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'street'    => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'city'      => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'state'     => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'zip'       => array( 'enabled' => true,  'acf_key' => '', 'static_value' => '' ),
			'country'   => array( 'enabled' => true,  'acf_key' => '', 'static_value' => 'US' ),
		),
	);

	/**
	 * Default ACF / API source keys per property.
	 * Empty string = system-resolved (not a simple field lookup).
	 *
	 * @var array
	 */
	public const DEFAULT_SOURCES = array(
		'name'                        => array( 'acf' => '',               'api' => ''               ),
		'description'                 => array( 'acf' => 'ai_vdp_description', 'api' => ''           ),
		'image'                       => array( 'acf' => '',               'api' => ''               ),
		'brand'                       => array( 'acf' => 'make',           'api' => 'make'           ),
		'model'                       => array( 'acf' => 'model',          'api' => 'model'          ),
		'vehicleConfiguration'        => array( 'acf' => 'trim',           'api' => 'trim'           ),
		'vehicleModelDate'            => array( 'acf' => 'year',           'api' => 'year'           ),
		'bodyType'                    => array( 'acf' => 'body_style',     'api' => 'body_style'     ),
		'vehicleIdentificationNumber' => array( 'acf' => 'vin',            'api' => 'vin'            ),
		'vehicleEngine'               => array( 'acf' => 'engine',         'api' => 'engine'         ),
		'fuelType'                    => array( 'acf' => 'fuel_type',      'api' => 'fuel_type'      ),
		'vehicleTransmission'         => array( 'acf' => 'transmission',   'api' => 'transmission'   ),
		'mileageFromOdometer'         => array( 'acf' => 'mileage',        'api' => 'mileage'        ),
		'color'                       => array( 'acf' => 'exterior_color', 'api' => 'exterior_color' ),
		'vehicleInteriorColor'        => array( 'acf' => 'interior_color', 'api' => 'interior_color' ),
		'offers'                      => array( 'acf' => '',               'api' => ''               ),
		'additionalProperty'          => array( 'acf' => '',               'api' => ''               ),
		'numberOfDoors'               => array( 'acf' => 'doors',             'api' => 'doors'             ),
		'driveWheelConfiguration'     => array( 'acf' => 'drive_type',        'api' => 'drive_type'        ),
		'vehicleSeatingCapacity'      => array( 'acf' => 'seating_capacity',  'api' => 'seating_capacity'  ),
		'fuelConsumption'             => array( 'acf' => 'mpg_city',          'api' => 'mpg_city'          ),
		'knownVehicleDamages'         => array( 'acf' => 'known_damages',     'api' => 'known_damages'     ),
		'vehicleSpecialUsage'         => array( 'acf' => 'certified',         'api' => 'certified'         ),
		'meetsEmissionStandard'       => array( 'acf' => 'emission_standard', 'api' => 'emission_standard' ),
		'numberOfForwardGears'        => array( 'acf' => 'gears',             'api' => 'gears'             ),
	);

	/**
	 * Offer post types that use Offer schema instead of Vehicle schema.
	 *
	 * @var string[]
	 */
	private array $offer_types = array( 'offers', 'lease-offers', 'finance-offers', 'conditional-offers', 'service-offers', 'research' );

	/**
	 * Offer post types the SOC builder drives in builder mode: post type → config keys of its
	 * single-page Offer ('cfg') and archive CollectionPage ('srp'). research is not here — it
	 * is an Article, still rendered by the legacy path.
	 */
	private const OFFER_BUILDER_TYPES = array(
		'offers'             => array( 'cfg' => 'offer',             'srp' => 'offer_srp' ),
		'lease-offers'       => array( 'cfg' => 'lease_offer',       'srp' => 'lease_offer_srp' ),
		'finance-offers'     => array( 'cfg' => 'finance_offer',     'srp' => 'finance_offer_srp' ),
		'conditional-offers' => array( 'cfg' => 'conditional_offer', 'srp' => 'conditional_offer_srp' ),
		'service-offers'     => array( 'cfg' => 'service_offer',     'srp' => 'service_offer_srp' ),
	);

	/**
	 * ACF fields a builder offer property falls back to, per post type, when its configured
	 * acf_key is empty or resolves to nothing — the fields the legacy output reads, so a
	 * builder config that was never edited renders at least what legacy did.
	 */
	private const OFFER_FALLBACK_FIELDS = array(
		'offers'             => array(
			'description' => array( 'information' ),
			'price'       => array( 'price', 'cash_offer' ),
		),
		'lease-offers'       => array(
			'description'  => array( 'conditional_description' ),
			'price'        => array( 'payment' ),
			'validThrough' => array( 'end_date' ),
		),
		'finance-offers'     => array(
			'description'  => array( 'apr_description' ),
			'validThrough' => array( 'end_date' ),
		),
		'conditional-offers' => array(
			'description'  => array( 'conditional_description' ),
			'price'        => array( 'conditional_cash' ),
			'validThrough' => array( 'end_date' ),
		),
		'service-offers'     => array(
			'description'  => array( 'offertext', 'additioninfo' ),
			'validThrough' => array( 'expirationdate' ),
			'itemOffered'  => array( 'title' ),
		),
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'render_json' ) );
		add_action( 'wp_head', array( $this, 'render_site_schemas' ), 4 );
	}

	// ── Config ────────────────────────────────────────────────────────────────

	/**
	 * Merge saved option with defaults.
	 *
	 * @return array
	 */
	public static function get_config(): array {
		$config = array_replace_recursive(
			self::DEFAULT_CONFIG,
			self::restore_prop_key_case( (array) get_option( 'json_ld_field_config', array() ) )
		);
		// Fill type-specific vehicle configs from the base 'vehicle' defaults when not yet saved separately.
		if ( empty( $config['vehicle_listings'] ) ) {
			$config['vehicle_listings'] = $config['vehicle'];
		}
		if ( empty( $config['vehicle_used_listings'] ) ) {
			$config['vehicle_used_listings'] = $config['vehicle'];
		}
		if ( empty( $config['srp_item_listings'] ) ) {
			$config['srp_item_listings'] = $config['srp_item'];
		}
		if ( empty( $config['srp_item_used_listings'] ) ) {
			$config['srp_item_used_listings'] = $config['srp_item'];
		}
		if ( empty( $config['archive_srp_listings'] ) ) {
			$config['archive_srp_listings'] = $config['archive_srp'];
		}
		if ( empty( $config['archive_srp_used_listings'] ) ) {
			$config['archive_srp_used_listings'] = $config['archive_srp'];
		}
		if ( empty( $config['srp_item_offers_sub_listings'] ) ) {
			$config['srp_item_offers_sub_listings'] = $config['srp_item_offers_sub'];
		}
		if ( empty( $config['srp_item_offers_sub_used_listings'] ) ) {
			$config['srp_item_offers_sub_used_listings'] = $config['srp_item_offers_sub'];
		}
		// Ensure offers_sub and features_limit are present in per-type vehicle configs.
		foreach ( array( 'vehicle_listings', 'vehicle_used_listings' ) as $vt_key ) {
			if ( empty( $config[ $vt_key ]['offers_sub'] ) ) {
				$config[ $vt_key ]['offers_sub'] = $config['vehicle']['offers_sub'];
			}
			if ( ! isset( $config[ $vt_key ]['features_limit'] ) ) {
				$config[ $vt_key ]['features_limit'] = $config['vehicle']['features_limit'] ?? 0;
			}
		}
		return $config;
	}

	/**
	 * Undo the lowercasing older SOC saves applied to non-vehicle prop keys.
	 *
	 * The SOC save handler used to run every non-vehicle prop key through sanitize_key(),
	 * which lowercases it — so organization.sameAs was stored as "sameas", review.itemReviewedId
	 * as "itemreviewedid", lease_offer.validThrough as "validthrough", and so on. prop_cfg()
	 * looks the camelCase key up, never found the saved entry and silently fell back to the
	 * default. Map those keys back to the camelCase names the defaults (and prop_cfg() callers)
	 * use, so configs saved before the fix work again without a re-save. A camelCase entry
	 * already present wins over its lowercased twin.
	 *
	 * @param array $saved Raw json_ld_field_config option.
	 * @return array
	 */
	private static function restore_prop_key_case( array $saved ): array {
		static $map = null;
		if ( null === $map ) {
			$map        = array();
			$camel_keys = array_keys( self::DEFAULT_SOURCES );
			foreach ( self::DEFAULT_CONFIG as $sub ) {
				if ( is_array( $sub ) ) {
					$camel_keys = array_merge( $camel_keys, array_filter( array_keys( $sub ), 'is_string' ) );
				}
			}
			foreach ( $camel_keys as $key ) {
				if ( strtolower( $key ) !== $key ) {
					$map[ strtolower( $key ) ] = $key;
				}
			}
		}

		foreach ( $saved as $type_key => $type_cfg ) {
			if ( ! is_array( $type_cfg ) ) {
				continue;
			}
			foreach ( $map as $lower => $camel ) {
				if ( array_key_exists( $lower, $type_cfg ) ) {
					if ( ! array_key_exists( $camel, $type_cfg ) ) {
						$type_cfg[ $camel ] = $type_cfg[ $lower ];
					}
					unset( $type_cfg[ $lower ] );
				}
			}
			$saved[ $type_key ] = $type_cfg;
		}
		return $saved;
	}

	/**
	 * Reference to the site-wide dealer entity the Review schema's itemReviewed should
	 * point at: the Organization node when "Output Organization schema site-wide" is on,
	 * otherwise the LocalBusiness node when that one is on. @id, @type and name match what
	 * render_site_schemas() outputs in <head>, so the reviews join the same graph node
	 * instead of introducing a second, disconnected dealer entity.
	 *
	 * Both blocks only render in builder mode, so this returns null in legacy mode or when
	 * neither is enabled — callers keep their own fallback (the #dealer AutoDealer).
	 *
	 * @return array{'@type': string, '@id': string, name: string}|null
	 */
	public static function get_site_entity_reference(): ?array {
		if ( ! self::is_builder_mode() ) {
			return null;
		}

		$config = self::get_config();

		if ( ! empty( $config['organization_enabled'] ) ) {
			return array(
				'@type' => 'Organization',
				'@id'   => home_url( '/' ) . '#organization',
				'name'  => self::resolve_site_name( $config['organization'] ?? array() ),
			);
		}

		if ( ! empty( $config['local_business_enabled'] ) ) {
			return array(
				'@type' => 'LocalBusiness',
				'@id'   => home_url( '/' ) . '#localbusiness',
				'name'  => self::resolve_site_name( $config['local_business'] ?? array() ),
			);
		}

		return null;
	}

	/**
	 * Name of a site-wide Organization / LocalBusiness node, resolved the same way its
	 * <head> block does (site name when the prop is off or resolves to nothing).
	 *
	 * @param array $cfg 'organization' or 'local_business' sub-config.
	 * @return string
	 */
	private static function resolve_site_name( array $cfg ): string {
		$p = self::prop_cfg( $cfg, 'name' );
		if ( $p['enabled'] ) {
			$name = self::read_site_prop( $p, get_bloginfo( 'name' ) );
			if ( $name ) {
				return $name;
			}
		}
		return wp_strip_all_tags( get_bloginfo( 'name' ) );
	}

	/**
	 * True when the builder is active and drives field output.
	 *
	 * @return bool
	 */
	public static function is_builder_mode(): bool {
		return 'builder' === ( self::get_config()['mode'] ?? 'legacy' );
	}

	/**
	 * Normalise a single property entry from the saved config.
	 * Handles both old bool format and new array format for backward compat.
	 *
	 * Returns: ['enabled' => bool, 'acf_key' => string, 'static_value' => string]
	 *
	 * @param array  $vehicle_cfg The 'vehicle' sub-array from get_config().
	 * @param string $key         Property key, e.g. 'brand'.
	 * @return array
	 */
	public static function prop_cfg( array $vehicle_cfg, string $key ): array {
		$defaults = array(
			'enabled'      => false,
			'acf_key'      => self::DEFAULT_SOURCES[ $key ]['acf'] ?? '',
			'static_value' => '',
		);

		$raw = $vehicle_cfg[ $key ] ?? false;

		if ( is_bool( $raw ) ) {
			return array_merge( $defaults, array( 'enabled' => $raw ) );
		}

		return array_merge( $defaults, (array) $raw );
	}

	/**
	 * Read an ACF field value for the builder path.
	 * Returns static_value if set, otherwise reads from the resolved ACF key.
	 *
	 * @param array  $p       Normalised prop config from prop_cfg().
	 * @param string $default Fallback ACF field name if acf_key is empty.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	private static function read_acf( array $p, string $default, int $post_id ): string {
		if ( '' !== $p['static_value'] ) {
			return wp_strip_all_tags( $p['static_value'] );
		}
		$key = $p['acf_key'] ?: $default;
		return wp_strip_all_tags( (string) get_field( $key, $post_id ) );
	}

	/**
	 * Read an API $v field for the builder path.
	 * Returns static_value if set, otherwise reads from the resolved acf_key.
	 *
	 * @param array  $p       Normalised prop config from prop_cfg().
	 * @param string $default Fallback $v array key if acf_key is empty.
	 * @param array  $v       Vehicle data from Intice API.
	 * @return string
	 */
	private static function read_api( array $p, string $default, array $v ): string {
		if ( '' !== $p['static_value'] ) {
			return wp_strip_all_tags( $p['static_value'] );
		}
		$key = $p['acf_key'] ?: $default;
		return wp_strip_all_tags( (string) ( $v[ $key ] ?? '' ) );
	}

	// ── Hooks ─────────────────────────────────────────────────────────────────

	/**
	 * Render JSON LD.
	 *
	 * @return void
	 */
	public function render_json(): void {

		$singular_types    = array( 'listings', 'used-listings' );
		$is_singular_vdp   = is_singular( $singular_types );
		$is_singular_offer = is_singular( $this->offer_types );
		$is_page_with_pt   = is_page() && get_field( 'post_type' );
		$is_archive_pt     = is_post_type_archive();

		if ( ! $is_singular_vdp && ! $is_singular_offer && ! $is_page_with_pt && ! $is_archive_pt ) {
			return;
		}

		// In API mode, vehicle VDPs are served by single-listings-api.php which
		// registers its own wp_head JSON-LD action (priority 5). The fake queried
		// object has ID=0, so bail here to avoid a duplicate schema block.
		if ( \App\is_api_mode() && $is_singular_vdp ) {
			global $wp_query;
			$qo = $wp_query->queried_object ?? null;
			if ( $qo && 0 === (int) ( $qo->ID ?? -1 ) ) {
				return;
			}
		}
		// phpcs:ignore
		echo $this->get_json();
	}

	/**
	 * Render site-wide Organization / LocalBusiness JSON-LD, independent of
	 * render_json()'s post-type gating — these are dealer-level blocks meant
	 * to appear on every page, not just VDPs/offers/archives. Builder-mode
	 * only; each type has its own enable switch since there is no post to
	 * gate on.
	 *
	 * @return void
	 */
	public function render_site_schemas(): void {
		if ( ! self::is_builder_mode() ) {
			return;
		}

		$config = self::get_config();

		if ( ! empty( $config['organization_enabled'] ) ) {
			// phpcs:ignore
			echo $this->build_organization_json( $config['organization'] ?? array() );
		}

		if ( ! empty( $config['local_business_enabled'] ) ) {
			// phpcs:ignore
			echo $this->build_local_business_json( $config['local_business'] ?? array() );
		}
	}

	/**
	 * Read a site-wide (dealer-level) builder field: static_value first, then
	 * an ACF Options-page field at acf_key, falling back to $default.
	 *
	 * @param array  $p       Normalised prop config from prop_cfg().
	 * @param string $default Fallback value when neither static_value nor acf_key resolve.
	 * @return string
	 */
	private static function read_site_prop( array $p, string $default = '' ): string {
		// Shortcodes (e.g. [sc_dealership_phone]) are expanded before tags are stripped and the
		// value is trimmed, since some of them return leading whitespace.
		if ( '' !== $p['static_value'] ) {
			return trim( wp_strip_all_tags( do_shortcode( $p['static_value'] ) ) );
		}
		if ( '' !== $p['acf_key'] && function_exists( 'get_field' ) ) {
			$val = get_field( $p['acf_key'], 'option' );
			if ( $val ) {
				return trim( wp_strip_all_tags( do_shortcode( (string) $val ) ) );
			}
		}
		return $default;
	}

	/**
	 * Build a PostalAddress fragment shared by Organization / LocalBusiness.
	 *
	 * @param array $cfg Organization or local_business sub-config.
	 * @return array Empty array when no address fields resolve.
	 */
	private static function build_site_address( array $cfg ): array {
		$street  = self::read_site_prop( self::prop_cfg( $cfg, 'street' ) );
		$city    = self::read_site_prop( self::prop_cfg( $cfg, 'city' ) );
		$state   = self::read_site_prop( self::prop_cfg( $cfg, 'state' ) );
		$zip     = self::read_site_prop( self::prop_cfg( $cfg, 'zip' ) );
		$country = self::read_site_prop( self::prop_cfg( $cfg, 'country' ) );

		if ( ! $street && ! $city && ! $state && ! $zip && ! $country ) {
			return array();
		}

		$address = array( '@type' => 'PostalAddress' );
		if ( $street ) {
			$address['streetAddress'] = $street;
		}
		if ( $city ) {
			$address['addressLocality'] = $city;
		}
		if ( $state ) {
			$address['addressRegion'] = $state;
		}
		if ( $zip ) {
			$address['postalCode'] = $zip;
		}
		if ( $country ) {
			$address['addressCountry'] = $country;
		}
		return $address;
	}

	/**
	 * Build the site-wide Organization JSON-LD block.
	 *
	 * @param array $ocfg 'organization' sub-config from get_config().
	 * @return string
	 */
	private function build_organization_json( array $ocfg ): string {
		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Organization',
			'@id'      => home_url( '/' ) . '#organization',
		);

		$p = self::prop_cfg( $ocfg, 'name' );
		if ( $p['enabled'] ) {
			$name = self::read_site_prop( $p, get_bloginfo( 'name' ) );
			if ( $name ) {
				$schema['name'] = $name;
			}
		}

		$p = self::prop_cfg( $ocfg, 'url' );
		if ( $p['enabled'] ) {
			$url = self::read_site_prop( $p, home_url( '/' ) );
			if ( $url ) {
				$schema['url'] = esc_url( $url );
			}
		}

		$p = self::prop_cfg( $ocfg, 'logo' );
		if ( $p['enabled'] ) {
			$logo = self::read_site_prop( $p );
			if ( $logo ) {
				$schema['logo'] = esc_url( $logo );
			}
		}

		$p = self::prop_cfg( $ocfg, 'telephone' );
		if ( $p['enabled'] ) {
			$phone = self::read_site_prop( $p );
			if ( $phone ) {
				$schema['telephone'] = $phone;
			}
		}

		$address = self::build_site_address( $ocfg );
		if ( ! empty( $address ) ) {
			$schema['address'] = $address;
		}

		$p = self::prop_cfg( $ocfg, 'sameAs' );
		if ( $p['enabled'] ) {
			$same_as = self::read_site_prop( $p );
			if ( $same_as ) {
				$schema['sameAs'] = array_values( array_filter( array_map( 'trim', explode( ',', $same_as ) ) ) );
			}
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	/**
	 * Build the site-wide LocalBusiness JSON-LD block.
	 *
	 * @param array $lcfg 'local_business' sub-config from get_config().
	 * @return string
	 */
	private function build_local_business_json( array $lcfg ): string {
		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'LocalBusiness',
			'@id'      => home_url( '/' ) . '#localbusiness',
		);

		$p = self::prop_cfg( $lcfg, 'name' );
		if ( $p['enabled'] ) {
			$name = self::read_site_prop( $p, get_bloginfo( 'name' ) );
			if ( $name ) {
				$schema['name'] = $name;
			}
		}

		$p = self::prop_cfg( $lcfg, 'url' );
		if ( $p['enabled'] ) {
			$url = self::read_site_prop( $p, home_url( '/' ) );
			if ( $url ) {
				$schema['url'] = esc_url( $url );
			}
		}

		$p = self::prop_cfg( $lcfg, 'image' );
		if ( $p['enabled'] ) {
			$image = self::read_site_prop( $p );
			if ( $image ) {
				$schema['image'] = esc_url( $image );
			}
		}

		$p = self::prop_cfg( $lcfg, 'telephone' );
		if ( $p['enabled'] ) {
			$phone = self::read_site_prop( $p );
			if ( $phone ) {
				$schema['telephone'] = $phone;
			}
		}

		$address = self::build_site_address( $lcfg );
		if ( ! empty( $address ) ) {
			$schema['address'] = $address;
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	/**
	 * Get JSON LD.
	 *
	 * @return string
	 */
	public function get_json(): string {

		$singular_types = array( 'listings', 'used-listings' );

		$post_id = get_the_ID();

		$acf_post_type = function_exists( 'get_field' )
		? get_field( 'post_type', $post_id )
		: null;

		$is_vdp_single =
		is_singular( $singular_types )
		&& ! is_post_type_archive();

		$is_offer_single =
		is_singular( $this->offer_types )
		&& ! is_post_type_archive();

		$is_page_archive =
		is_page()
		&& in_array( $acf_post_type, array_merge( $singular_types, $this->offer_types ), true );

		$is_archive =
		is_post_type_archive()
		|| $is_page_archive;

		if ( $is_vdp_single ) {
			return self::is_builder_mode()
				? $this->get_single_vehicle_json_builder()
				: $this->get_single_vehicle_json_legacy();
		}

		if ( $is_offer_single ) {
			return self::is_builder_mode() && isset( self::OFFER_BUILDER_TYPES[ get_post_type( $post_id ) ] )
				? $this->get_single_offer_json_builder()
				: $this->get_single_offer_json();
		}

		if ( $is_archive ) {
			return $this->get_collection_json();
		}

		return '';
	}

	// ── Vehicle — Legacy path (unchanged) ────────────────────────────────────

	/**
	 * Build Vehicle JSON-LD using the original hardcoded field list.
	 * Called when mode = 'legacy'.
	 *
	 * @return string
	 */
	private function get_single_vehicle_json_legacy(): string {
		$post_id   = get_the_ID();
		$post_type = get_post_type( $post_id );
		$permalink = get_permalink( $post_id );

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Vehicle',
			'@id'      => esc_url( $permalink ) . '/#vehicle',
			'url'      => esc_url( $permalink ),
		);

		$title = wp_strip_all_tags( get_the_title( $post_id ) );
		if ( $title ) {
			$schema['name'] = $title;
		}

		$ai_desc = get_field( 'ai_vdp_description', $post_id );
		if ( $ai_desc ) {
			$schema['description'] = wp_strip_all_tags( $ai_desc );
		}

		$thumbnail = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $thumbnail ) {
			$schema['image'] = esc_url( $thumbnail );
		}

		$make = wp_strip_all_tags( (string) get_field( 'make', $post_id ) );
		if ( $make ) {
			$schema['brand'] = array(
				'@type' => 'Brand',
				'name'  => $make,
			);
		}

		$model = wp_strip_all_tags( (string) get_field( 'model', $post_id ) );
		if ( $model ) {
			$schema['model'] = $model;
		}

		$trim = wp_strip_all_tags( (string) get_field( 'trim', $post_id ) );
		if ( $trim ) {
			$schema['vehicleConfiguration'] = $trim;
		}

		$year = get_field( 'year', $post_id );
		if ( $year ) {
			$schema['vehicleModelDate'] = (string) $year;
		}

		$mileage = get_field( 'mileage', $post_id );
		if ( $mileage ) {
			$schema['mileageFromOdometer'] = array(
				'@type'    => 'QuantitativeValue',
				'value'    => (int) $mileage,
				'unitCode' => 'SMI',
			);
		}

		$vin = wp_strip_all_tags( (string) get_field( 'vin', $post_id ) );
		if ( $vin ) {
			$schema['vehicleIdentificationNumber'] = $vin;
		}

		$engine = wp_strip_all_tags( (string) get_field( 'engine', $post_id ) );
		if ( $engine ) {
			$schema['vehicleEngine'] = array(
				'@type'       => 'EngineSpecification',
				'description' => $engine,
			);
		}

		$fuel = wp_strip_all_tags( (string) get_field( 'fuel_type', $post_id ) );
		if ( $fuel ) {
			$schema['fuelType'] = $fuel;
		}

		$transmission = wp_strip_all_tags( (string) get_field( 'transmission', $post_id ) );
		if ( $transmission ) {
			$schema['vehicleTransmission'] = $transmission;
		}

		$body_style = wp_strip_all_tags( (string) get_field( 'body_style', $post_id ) );
		if ( $body_style ) {
			$schema['bodyType'] = $body_style;
		}

		$exterior_color = wp_strip_all_tags( (string) get_field( 'exterior_color', $post_id ) );
		if ( $exterior_color ) {
			$schema['color'] = $exterior_color;
		}

		$interior_color = wp_strip_all_tags( (string) get_field( 'interior_color', $post_id ) );
		if ( $interior_color ) {
			$schema['vehicleInteriorColor'] = $interior_color;
		}

		$condition = ( 'used-listings' === $post_type )
			? 'https://schema.org/UsedCondition'
			: 'https://schema.org/NewCondition';
		$offer     = array(
			'@type'         => 'Offer',
			'priceCurrency' => 'USD',
			'availability'  => 'https://schema.org/InStock',
			'itemCondition' => $condition,
			'url'           => esc_url( $permalink ),
		);

		$price = get_field( 'price', $post_id );
		if ( $price ) {
			$offer['price'] = (string) $price;
		}

		$dealer_name = wp_strip_all_tags( (string) get_field( 'dealer_name', $post_id ) );
		$dealer_url  = get_field( 'dealer_url', $post_id );
		if ( $dealer_name ) {
			$offer['seller'] = self::build_seller_nap( $post_id, $dealer_name, $dealer_url );
		}

		$schema['offers'] = $offer;

		$additional = $this->build_features_additional_property( get_the_ID() );
		if ( ! empty( $additional ) ) {
			$schema['additionalProperty'] = $additional;
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	// ── Vehicle — Builder path (config-driven) ────────────────────────────────

	/**
	 * Build Vehicle JSON-LD using the builder field config.
	 * Called when mode = 'builder'.
	 *
	 * @return string
	 */
	private function get_single_vehicle_json_builder(): string {
		$post_id   = get_the_ID();
		$post_type = get_post_type( $post_id );
		$permalink = get_permalink( $post_id );
		$cfg_key = 'used-listings' === $post_type ? 'vehicle_used_listings' : 'vehicle_listings';
		$vcfg    = self::get_config()[ $cfg_key ] ?? array();

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Vehicle',
			'@id'      => esc_url( $permalink ) . '/#vehicle',
			'url'      => esc_url( $permalink ),
		);

		$p = self::prop_cfg( $vcfg, 'name' );
		if ( $p['enabled'] ) {
			$title = '' !== $p['static_value']
				? wp_strip_all_tags( $p['static_value'] )
				: wp_strip_all_tags( get_the_title( $post_id ) );
			if ( $title ) {
				$schema['name'] = $title;
			}
		}

		$p = self::prop_cfg( $vcfg, 'description' );
		if ( $p['enabled'] ) {
			$desc = self::read_acf( $p, 'ai_vdp_description', $post_id );
			if ( $desc ) {
				$schema['description'] = $desc;
			}
		}

		$p = self::prop_cfg( $vcfg, 'image' );
		if ( $p['enabled'] ) {
			$img = '' !== $p['static_value']
				? esc_url( $p['static_value'] )
				: get_the_post_thumbnail_url( $post_id, 'full' );
			if ( $img ) {
				$schema['image'] = esc_url( $img );
			}
		}

		$p = self::prop_cfg( $vcfg, 'brand' );
		if ( $p['enabled'] ) {
			$make = self::read_acf( $p, 'make', $post_id );
			if ( $make ) {
				$schema['brand'] = array( '@type' => 'Brand', 'name' => $make );
			}
		}

		$p = self::prop_cfg( $vcfg, 'model' );
		if ( $p['enabled'] ) {
			$model = self::read_acf( $p, 'model', $post_id );
			if ( $model ) {
				$schema['model'] = $model;
			}
		}

		$p = self::prop_cfg( $vcfg, 'vehicleConfiguration' );
		if ( $p['enabled'] ) {
			$trim = self::read_acf( $p, 'trim', $post_id );
			if ( $trim ) {
				$schema['vehicleConfiguration'] = $trim;
			}
		}

		$p = self::prop_cfg( $vcfg, 'vehicleModelDate' );
		if ( $p['enabled'] ) {
			$year = '' !== $p['static_value']
				? wp_strip_all_tags( $p['static_value'] )
				: (string) get_field( $p['acf_key'] ?: 'year', $post_id );
			if ( $year ) {
				$schema['vehicleModelDate'] = $year;
			}
		}

		$p = self::prop_cfg( $vcfg, 'bodyType' );
		if ( $p['enabled'] ) {
			$body = self::read_acf( $p, 'body_style', $post_id );
			if ( $body ) {
				$schema['bodyType'] = $body;
			}
		}

		$p = self::prop_cfg( $vcfg, 'vehicleIdentificationNumber' );
		if ( $p['enabled'] ) {
			$vin = self::read_acf( $p, 'vin', $post_id );
			if ( $vin ) {
				$schema['vehicleIdentificationNumber'] = $vin;
			}
		}

		$p = self::prop_cfg( $vcfg, 'vehicleEngine' );
		if ( $p['enabled'] ) {
			$engine = self::read_acf( $p, 'engine', $post_id );
			if ( $engine ) {
				$schema['vehicleEngine'] = array( '@type' => 'EngineSpecification', 'description' => $engine );
			}
		}

		$p = self::prop_cfg( $vcfg, 'fuelType' );
		if ( $p['enabled'] ) {
			$fuel = self::read_acf( $p, 'fuel_type', $post_id );
			if ( $fuel ) {
				$schema['fuelType'] = $fuel;
			}
		}

		$p = self::prop_cfg( $vcfg, 'vehicleTransmission' );
		if ( $p['enabled'] ) {
			$trans = self::read_acf( $p, 'transmission', $post_id );
			if ( $trans ) {
				$schema['vehicleTransmission'] = $trans;
			}
		}

		$p = self::prop_cfg( $vcfg, 'mileageFromOdometer' );
		if ( $p['enabled'] ) {
			$mileage = '' !== $p['static_value']
				? (int) $p['static_value']
				: (int) get_field( $p['acf_key'] ?: 'mileage', $post_id );
			if ( $mileage ) {
				$schema['mileageFromOdometer'] = array(
					'@type'    => 'QuantitativeValue',
					'value'    => $mileage,
					'unitCode' => 'SMI',
				);
			}
		}

		$p = self::prop_cfg( $vcfg, 'color' );
		if ( $p['enabled'] ) {
			$color = self::read_acf( $p, 'exterior_color', $post_id );
			if ( $color ) {
				$schema['color'] = $color;
			}
		}

		$p = self::prop_cfg( $vcfg, 'vehicleInteriorColor' );
		if ( $p['enabled'] ) {
			$interior = self::read_acf( $p, 'interior_color', $post_id );
			if ( $interior ) {
				$schema['vehicleInteriorColor'] = $interior;
			}
		}

		$p_offers = self::prop_cfg( $vcfg, 'offers' );
		if ( $p_offers['enabled'] ) {
			$osub         = is_array( $vcfg['offers_sub'] ?? null ) ? $vcfg['offers_sub'] : array();
			$currency     = sanitize_text_field( $osub['price_currency'] ?? 'USD' ) ?: 'USD';
			$price_acf    = sanitize_text_field( $osub['price_key'] ?? $osub['price_acf'] ?? 'price' ) ?: 'price';
			$seller_n_acf = sanitize_text_field( $osub['seller_name_key'] ?? $osub['seller_name_acf'] ?? 'dealer_name' ) ?: 'dealer_name';
			$seller_u_acf = sanitize_text_field( $osub['seller_url_key'] ?? $osub['seller_url_acf'] ?? 'dealer_url' ) ?: 'dealer_url';
			$avail_key    = sanitize_text_field( $osub['availability'] ?? 'InStock' ) ?: 'InStock';
			$cond_raw     = sanitize_text_field( $osub['condition'] ?? 'auto' );
			if ( 'auto' === $cond_raw || empty( $cond_raw ) ) {
				$cond_key = ( 'used-listings' === $post_type ) ? 'UsedCondition' : 'NewCondition';
			} else {
				$cond_key = $cond_raw;
			}
			$offer = array(
				'@type'         => 'Offer',
				'priceCurrency' => $currency,
				'availability'  => 'https://schema.org/' . $avail_key,
				'itemCondition' => 'https://schema.org/' . $cond_key,
				'url'           => esc_url( $permalink ),
			);
			$price = get_field( $price_acf, $post_id );
			if ( $price ) {
				$offer['price'] = self::adjust_price( $price, $osub );
			}
			$dealer_name = wp_strip_all_tags( (string) get_field( $seller_n_acf, $post_id ) );
			$dealer_url  = get_field( $seller_u_acf, $post_id );
			if ( $dealer_name ) {
				$offer['seller'] = self::build_seller_nap( $post_id, $dealer_name, $dealer_url );
			}
			$schema['offers'] = $offer;
		}

		$p_feat = self::prop_cfg( $vcfg, 'additionalProperty' );
		if ( $p_feat['enabled'] ) {
			$limit      = (int) ( $vcfg['features_limit'] ?? 0 );
			$additional = $this->build_features_additional_property( $post_id, $limit );
			if ( ! empty( $additional ) ) {
				$schema['additionalProperty'] = $additional;
			}
		}

		// Extended Specs.
		$p = self::prop_cfg( $vcfg, 'numberOfDoors' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'doors', $post_id );
			if ( $val ) { $schema['numberOfDoors'] = $val; }
		}

		$p = self::prop_cfg( $vcfg, 'driveWheelConfiguration' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'drive_type', $post_id );
			if ( $val ) { $schema['driveWheelConfiguration'] = $val; }
		}

		$p = self::prop_cfg( $vcfg, 'vehicleSeatingCapacity' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'seating_capacity', $post_id );
			if ( $val ) { $schema['vehicleSeatingCapacity'] = $val; }
		}

		$p = self::prop_cfg( $vcfg, 'fuelConsumption' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'mpg_city', $post_id );
			if ( $val ) {
				$schema['fuelConsumption'] = array( '@type' => 'QuantitativeValue', 'value' => $val, 'unitText' => 'mpg' );
			}
		}

		$p = self::prop_cfg( $vcfg, 'knownVehicleDamages' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'known_damages', $post_id );
			if ( $val ) { $schema['knownVehicleDamages'] = $val; }
		}

		$p = self::prop_cfg( $vcfg, 'vehicleSpecialUsage' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'certified', $post_id );
			if ( $val ) { $schema['vehicleSpecialUsage'] = $val; }
		}

		$p = self::prop_cfg( $vcfg, 'meetsEmissionStandard' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'emission_standard', $post_id );
			if ( $val ) { $schema['meetsEmissionStandard'] = $val; }
		}

		$p = self::prop_cfg( $vcfg, 'numberOfForwardGears' );
		if ( $p['enabled'] ) {
			$val = self::read_acf( $p, 'gears', $post_id );
			if ( $val ) { $schema['numberOfForwardGears'] = $val; }
		}

		// Custom Properties.
		foreach ( self::get_config()['custom_properties'] ?? array() as $cp ) {
			$key = sanitize_key( $cp['key'] ?? '' );
			$val = wp_strip_all_tags( (string) ( $cp['value'] ?? '' ) );
			if ( $key && $val ) {
				$schema[ $key ] = $val;
			}
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	// ── API mode static helper ────────────────────────────────────────────────

	/**
	 * Build Vehicle JSON-LD from Intice Nexus API data.
	 * Respects builder config when mode = 'builder', outputs all fields otherwise.
	 *
	 * @param array  $v         Vehicle data from Intice_Api_Client::get_vehicle().
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @param string $url       Canonical VDP URL.
	 * @param string $desc      Pre-built description string (auto-generated or from payload).
	 * @return string Full <script type="application/ld+json"> tag or empty string.
	 */
	public static function build_vehicle_schema_from_api( array $v, string $post_type, string $url, string $desc ): string {
		$use_builder = self::is_builder_mode();
		$vcfg_key    = 'used-listings' === $post_type ? 'vehicle_used_listings' : 'vehicle_listings';
		$vcfg        = $use_builder ? ( self::get_config()[ $vcfg_key ] ?? array() ) : array();

		$prop = function ( string $key ) use ( $use_builder, $vcfg ): array {
			if ( ! $use_builder ) {
				return array( 'enabled' => true, 'acf_key' => '', 'static_value' => '' );
			}
			return self::prop_cfg( $vcfg, $key );
		};

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Vehicle',
			'@id'      => esc_url( $url ) . '/#vehicle',
			'url'      => esc_url( $url ),
		);

		$p = $prop( 'name' );
		if ( $p['enabled'] ) {
			$name = '' !== $p['static_value']
				? wp_strip_all_tags( $p['static_value'] )
				: trim( implode( ' ', array_filter( array( $v['year'] ?? '', $v['make'] ?? '', $v['model'] ?? '', $v['trim'] ?? '' ) ) ) );
			if ( $name ) {
				$schema['name'] = $name;
			}
		}

		$p = $prop( 'description' );
		if ( $p['enabled'] && $desc ) {
			$schema['description'] = '' !== $p['static_value']
				? wp_strip_all_tags( $p['static_value'] )
				: wp_strip_all_tags( $desc );
		}

		$p = $prop( 'image' );
		if ( $p['enabled'] ) {
			if ( '' !== $p['static_value'] ) {
				$img = $p['static_value'];
			} elseif ( '' !== $p['acf_key'] ) {
				$img = $v[ $p['acf_key'] ] ?? '';
				if ( is_array( $img ) ) {
					$img = $img[0]['url'] ?? ( $img['url'] ?? '' );
				}
			} else {
				// $v['images'] is Nexus's own raw active_image_list, which is not
				// reliably populated — resolve through the same gallery helper the
				// VDP template and OG/Twitter image use (payload.use_images_list →
				// images_primary/images_srp, falling back to images/image/thumb).
				$gallery = \App\resolve_vehicle_gallery( $v );
				$img     = $gallery[0]['url'] ?? '';
			}
			if ( $img ) {
				$schema['image'] = esc_url( $img );
			}
		}

		$p = $prop( 'brand' );
		if ( $p['enabled'] ) {
			$make = self::read_api( $p, 'make', $v );
			if ( $make ) {
				$schema['brand'] = array( '@type' => 'Brand', 'name' => $make );
			}
		}

		$p = $prop( 'model' );
		if ( $p['enabled'] ) {
			$model = self::read_api( $p, 'model', $v );
			if ( $model ) {
				$schema['model'] = $model;
			}
		}

		$p = $prop( 'vehicleConfiguration' );
		if ( $p['enabled'] ) {
			$trim = self::read_api( $p, 'trim', $v );
			if ( $trim ) {
				$schema['vehicleConfiguration'] = $trim;
			}
		}

		$p = $prop( 'vehicleModelDate' );
		if ( $p['enabled'] ) {
			$year = '' !== $p['static_value']
				? wp_strip_all_tags( $p['static_value'] )
				: (string) ( $v[ $p['acf_key'] ?: 'year' ] ?? '' );
			if ( $year ) {
				$schema['vehicleModelDate'] = $year;
			}
		}

		$p = $prop( 'bodyType' );
		if ( $p['enabled'] ) {
			$body = self::read_api( $p, 'body_style', $v );
			if ( $body ) {
				$schema['bodyType'] = $body;
			}
		}

		$p = $prop( 'vehicleIdentificationNumber' );
		if ( $p['enabled'] ) {
			$vin = self::read_api( $p, 'vin', $v );
			if ( $vin ) {
				$schema['vehicleIdentificationNumber'] = $vin;
			}
		}

		$p = $prop( 'vehicleEngine' );
		if ( $p['enabled'] ) {
			$engine = self::read_api( $p, 'engine', $v );
			if ( $engine ) {
				$schema['vehicleEngine'] = array( '@type' => 'EngineSpecification', 'description' => $engine );
			}
		}

		$p = $prop( 'fuelType' );
		if ( $p['enabled'] ) {
			$fuel = self::read_api( $p, 'fuel_type', $v );
			if ( $fuel ) {
				$schema['fuelType'] = $fuel;
			}
		}

		$p = $prop( 'vehicleTransmission' );
		if ( $p['enabled'] ) {
			$trans = self::read_api( $p, 'transmission', $v );
			if ( $trans ) {
				$schema['vehicleTransmission'] = $trans;
			}
		}

		$p = $prop( 'mileageFromOdometer' );
		if ( $p['enabled'] ) {
			$mileage = '' !== $p['static_value']
				? (int) $p['static_value']
				: (int) ( $v[ $p['acf_key'] ?: 'mileage' ] ?? 0 );
			if ( $mileage ) {
				$schema['mileageFromOdometer'] = array(
					'@type'    => 'QuantitativeValue',
					'value'    => $mileage,
					'unitCode' => 'SMI',
				);
			}
		}

		$p = $prop( 'color' );
		if ( $p['enabled'] ) {
			$color = self::read_api( $p, 'exterior_color', $v );
			if ( $color ) {
				$schema['color'] = $color;
			}
		}

		$p = $prop( 'vehicleInteriorColor' );
		if ( $p['enabled'] ) {
			$interior = self::read_api( $p, 'interior_color', $v );
			if ( $interior ) {
				$schema['vehicleInteriorColor'] = $interior;
			}
		}

		$p_offers = $prop( 'offers' );
		if ( $p_offers['enabled'] ) {
			$osub         = is_array( $vcfg['offers_sub'] ?? null ) ? $vcfg['offers_sub'] : array();
			$currency     = sanitize_text_field( $osub['price_currency'] ?? 'USD' ) ?: 'USD';
			$price_api    = sanitize_text_field( $osub['price_key'] ?? $osub['price_api'] ?? 'price' ) ?: 'price';
			$seller_n_api = sanitize_text_field( $osub['seller_name_key'] ?? $osub['seller_name_api'] ?? 'dealer_name' ) ?: 'dealer_name';
			$avail_key    = sanitize_text_field( $osub['availability'] ?? 'InStock' ) ?: 'InStock';
			$cond_raw     = sanitize_text_field( $osub['condition'] ?? 'auto' );
			if ( 'auto' === $cond_raw || empty( $cond_raw ) ) {
				$cond_key = ( 'used-listings' === $post_type ) ? 'UsedCondition' : 'NewCondition';
			} else {
				$cond_key = $cond_raw;
			}
			$offer = array(
				'@type'         => 'Offer',
				'priceCurrency' => $currency,
				'availability'  => 'https://schema.org/' . $avail_key,
				'itemCondition' => 'https://schema.org/' . $cond_key,
				'url'           => esc_url( $url ),
			);
			$price_val = $v[ $price_api ] ?? ( $v['price'] ?? '' );
			if ( ! empty( $price_val ) ) {
				$offer['price'] = self::adjust_price( $price_val, $osub );
			}
			$dealer_name = $v[ $seller_n_api ] ?? ( $v['payload']['dealer name'] ?? ( $v['dealer_name'] ?? '' ) );
			if ( $dealer_name ) {
				$offer['seller'] = array( '@type' => 'AutoDealer', 'name' => wp_strip_all_tags( $dealer_name ) );
			}
			$schema['offers'] = $offer;
		}

		$p_feat = $prop( 'additionalProperty' );
		if ( $p_feat['enabled'] ) {
			$flat = array();
			foreach ( $v['features'] ?? array() as $group ) {
				foreach ( $group['features'] ?? array() as $row ) {
					$flat[] = $row;
				}
			}

			if ( ! empty( $flat ) ) {
				usort( $flat, fn( $a, $b ) => (int) ( $b['ranking'] ?? 0 ) - (int) ( $a['ranking'] ?? 0 ) );

				$overrides = array();
				while ( have_rows( 'feature_list_chromedata', 'options' ) ) {
					the_row();
					$overrides[ (string) get_sub_field( 'id' ) ] = (string) get_sub_field( 'text' );
				}

				$limit      = $use_builder
					? (int) ( $vcfg['features_limit'] ?? 0 )
					: (int) get_field( 'limit_feature_list', 'options' );
				$additional = array();

				foreach ( $flat as $i => $feat ) {
					if ( $limit > 0 && $i >= $limit ) {
						break;
					}
					$id   = (string) ( $feat['id'] ?? '' );
					$text = ! empty( $overrides[ $id ] ) ? $overrides[ $id ] : ( $feat['feature'] ?? '' );
					if ( $text ) {
						$additional[] = array(
							'@type' => 'PropertyValue',
							'name'  => 'Feature',
							'value' => wp_strip_all_tags( $text ),
						);
					}
				}

				if ( ! empty( $additional ) ) {
					$schema['additionalProperty'] = $additional;
				}
			}
		}

		// Extended Specs.
		$ext_simple = array(
			'numberOfDoors'           => 'doors',
			'driveWheelConfiguration' => 'drive_type',
			'vehicleSeatingCapacity'  => 'seating_capacity',
			'knownVehicleDamages'     => 'known_damages',
			'vehicleSpecialUsage'     => 'certified',
			'meetsEmissionStandard'   => 'emission_standard',
			'numberOfForwardGears'    => 'gears',
		);
		foreach ( $ext_simple as $schema_key => $default_api_key ) {
			$p = $prop( $schema_key );
			if ( $p['enabled'] ) {
				$val = self::read_api( $p, $default_api_key, $v );
				if ( $val ) { $schema[ $schema_key ] = $val; }
			}
		}

		$p = $prop( 'fuelConsumption' );
		if ( $p['enabled'] ) {
			$val = self::read_api( $p, 'mpg_city', $v );
			if ( $val ) {
				$schema['fuelConsumption'] = array( '@type' => 'QuantitativeValue', 'value' => $val, 'unitText' => 'mpg' );
			}
		}

		// Custom Properties.
		foreach ( self::get_config()['custom_properties'] ?? array() as $cp ) {
			$key = sanitize_key( $cp['key'] ?? '' );
			$val = wp_strip_all_tags( (string) ( $cp['value'] ?? '' ) );
			if ( $key && $val ) {
				$schema[ $key ] = $val;
			}
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	// ── Seller (AutoDealer) NAP helper ───────────────────────────────────────

	/**
	 * Apply the "price adjustment" configured next to the price key of an Offer.
	 *
	 * `price_adjust` is a signed number; `price_adjust_mode` says whether it is a flat
	 * amount (default, e.g. 599 or -500) or a percentage (e.g. 2.5 = +2.5%). Anything that
	 * is not a clean number, or a result below zero, leaves the original price untouched,
	 * so a misconfigured adjustment can never blank or corrupt the schema price.
	 *
	 * @param mixed $price Raw price as read from the vehicle ("27890", "$27,890", 27890).
	 * @param array $osub  Offer sub-field config (price_adjust, price_adjust_mode).
	 * @return string Price to output in the schema.
	 */
	public static function adjust_price( $price, array $osub ): string {
		$price = (string) $price;
		$adj   = trim( (string) ( $osub['price_adjust'] ?? '' ) );

		if ( '' === $adj || ! is_numeric( $adj ) ) {
			return $price;
		}

		$clean = preg_replace( '/[^0-9.\-]/', '', $price );

		if ( '' === $clean || ! is_numeric( $clean ) ) {
			return $price;
		}

		$base   = (float) $clean;
		$adj    = (float) $adj;
		$result = 'percent' === ( $osub['price_adjust_mode'] ?? 'amount' ) ? $base * ( 1 + $adj / 100 ) : $base + $adj;

		if ( $result < 0 ) {
			return $price;
		}

		$result = round( $result, 2 );

		return floor( $result ) === $result ? (string) (int) $result : number_format( $result, 2, '.', '' );
	}

	/**
	 * Build an AutoDealer seller object with NAP (name/address/phone) data.
	 *
	 * Address/phone come from the per-vehicle ACF fields populated by the
	 * dealer's feed import (dealer_address, dealer_city, dealer_state,
	 * dealer_zip, dealer_phone) — same field group as dealer_name/dealer_url,
	 * not a site-wide options value (there isn't one with real data).
	 *
	 * @param int    $post_id Vehicle post ID.
	 * @param string $name    Dealer name (already resolved by the caller — may be from a custom ACF key in builder mode).
	 * @param mixed  $url     Dealer URL (already resolved by the caller), or empty.
	 * @return array{'@type': string, name: string, url?: string, telephone?: string, address?: array}
	 */
	private static function build_seller_nap( int $post_id, string $name, $url ): array {
		$seller = array(
			'@type' => 'AutoDealer',
			'name'  => $name,
		);

		if ( $url ) {
			$seller['url'] = esc_url( $url );
		}

		$phone = wp_strip_all_tags( (string) get_field( 'dealer_phone', $post_id ) );
		if ( $phone ) {
			$seller['telephone'] = $phone;
		}

		$street = wp_strip_all_tags( (string) get_field( 'dealer_address', $post_id ) );
		$city   = wp_strip_all_tags( (string) get_field( 'dealer_city', $post_id ) );
		$state  = wp_strip_all_tags( (string) get_field( 'dealer_state', $post_id ) );
		$zip    = wp_strip_all_tags( (string) get_field( 'dealer_zip', $post_id ) );

		if ( $street || $city || $state || $zip ) {
			$address = array( '@type' => 'PostalAddress' );
			if ( $street ) {
				$address['streetAddress'] = $street;
			}
			if ( $city ) {
				$address['addressLocality'] = $city;
			}
			if ( $state ) {
				$address['addressRegion'] = $state;
			}
			if ( $zip ) {
				$address['postalCode'] = $zip;
			}
			$seller['address'] = $address;
		}

		return $seller;
	}

	/**
	 * Build an AutoDealer seller object with NAP data for API-mode vehicles,
	 * where there is no WP post to pull ACF fields from — address/phone come
	 * from the Nexus API vehicle payload instead (same dealer_address,
	 * dealer_city, dealer_state, dealer_zip, dealer_phone keys used by the
	 * "Edit Vehicle" modal, see template-parts/modal-edit-api.php).
	 *
	 * @param array  $v    Nexus API vehicle row (with 'payload' sub-array).
	 * @param string $name Dealer name (already resolved by the caller).
	 * @param string $url  Dealer/VDP URL (already resolved by the caller), or empty.
	 * @return array{'@type': string, name: string, url?: string, telephone?: string, address?: array}
	 */
	private static function build_seller_nap_api( array $v, string $name, string $url = '' ): array {
		$payload = is_array( $v['payload'] ?? null ) ? $v['payload'] : array();
		$field   = static function ( string $key ) use ( $v, $payload ): string {
			return wp_strip_all_tags( (string) ( $v[ $key ] ?? $payload[ $key ] ?? '' ) );
		};

		$seller = array(
			'@type' => 'AutoDealer',
			'name'  => $name,
		);

		if ( $url ) {
			$seller['url'] = esc_url( $url );
		}

		$phone = $field( 'dealer_phone' );
		if ( $phone ) {
			$seller['telephone'] = $phone;
		}

		$street = $field( 'dealer_address' );
		$city   = $field( 'dealer_city' );
		$state  = $field( 'dealer_state' );
		$zip    = $field( 'dealer_zip' );

		if ( $street || $city || $state || $zip ) {
			$address = array( '@type' => 'PostalAddress' );
			if ( $street ) {
				$address['streetAddress'] = $street;
			}
			if ( $city ) {
				$address['addressLocality'] = $city;
			}
			if ( $state ) {
				$address['addressRegion'] = $state;
			}
			if ( $zip ) {
				$address['postalCode'] = $zip;
			}
			$seller['address'] = $address;
		}

		return $seller;
	}

	// ── Features helper ───────────────────────────────────────────────────────

	/**
	 * Build additionalProperty array from ACF features_items for a post.
	 *
	 * @param int $post_id
	 * @param int $limit   0 = no limit (reads ACF option when 0 and called from legacy path).
	 * @return array
	 */
	private function build_features_additional_property( int $post_id, int $limit = -1 ): array {
		$flat = array();

		while ( have_rows( 'features_items', $post_id ) ) {
			the_row();
			while ( have_rows( 'features' ) ) {
				the_row();
				$flat[] = array(
					'ranking' => (int) get_sub_field( 'ranking' ),
					'feature' => (string) get_sub_field( 'feature' ),
					'id'      => (string) get_sub_field( 'id' ),
				);
			}
		}

		if ( empty( $flat ) ) {
			return array();
		}

		usort( $flat, fn( $a, $b ) => $b['ranking'] - $a['ranking'] );

		$overrides = array();
		while ( have_rows( 'feature_list_chromedata', 'options' ) ) {
			the_row();
			$overrides[ (string) get_sub_field( 'id' ) ] = (string) get_sub_field( 'text' );
		}

		// -1 sentinel = called from legacy path, read ACF option as before.
		if ( -1 === $limit ) {
			$limit = (int) get_field( 'limit_feature_list', 'options' );
		}

		$additional = array();

		foreach ( $flat as $i => $feat ) {
			if ( $limit > 0 && $i >= $limit ) {
				break;
			}
			$text = ! empty( $overrides[ $feat['id'] ] ) ? $overrides[ $feat['id'] ] : $feat['feature'];
			if ( $text ) {
				$additional[] = array(
					'@type' => 'PropertyValue',
					'name'  => 'Feature',
					'value' => wp_strip_all_tags( $text ),
				);
			}
		}

		return $additional;
	}

	// ── Offer schemas — Legacy path ──────────────────────────────────────────

	/**
	 * Build Offer JSON-LD for a single offer page with the original hardcoded field list.
	 * Called in legacy mode (and for research in either mode); builder mode uses
	 * get_single_offer_json_builder().
	 *
	 * @return string
	 */
	private function get_single_offer_json(): string {
		$post_id   = get_the_ID();
		$post_type = get_post_type( $post_id );
		$permalink = get_permalink( $post_id );
		$title     = wp_strip_all_tags( get_the_title( $post_id ) );

		$schema = array(
			'@context'     => 'https://schema.org',
			'@type'        => 'Offer',
			'@id'          => esc_url( $permalink ) . '/#offer',
			'name'         => $title,
			'url'          => esc_url( $permalink ),
			'availability' => 'https://schema.org/InStock',
		);

		switch ( $post_type ) {

			case 'lease-offers':
				$description = wp_strip_all_tags( (string) get_field( 'conditional_description', $post_id ) );
				if ( $description ) {
					$schema['description'] = $description;
				}

				$payment = get_field( 'payment', $post_id );
				if ( $payment ) {
					$schema['price']         = (string) $payment;
					$schema['priceCurrency'] = 'USD';
				}
				$prices = get_field( 'prices', $post_id );
				$price  = 0;
				if ( is_array( $prices ) && ! empty( $prices[0]['price'] ) ) {
					$price = $prices[0]['price'];
				}
				if ( ! empty( $price ) ) {
					$schema['price']         = (string) $price;
					$schema['priceCurrency'] = 'USD';
				}

				$end_date = get_field( 'end_date', $post_id );
				if ( $end_date ) {
					$schema['validThrough'] = $end_date;
				}

				// photo, Lease Term / Due at Signing / Mileage Allowance, offered Car.
				$schema = array_merge( $schema, $this->get_offer_extras( $post_id, $post_type ) );
				break;

			case 'finance-offers':
				$description = wp_strip_all_tags( (string) get_field( 'apr_description', $post_id ) );
				if ( $description ) {
					$schema['description'] = $description;
				}

				$end_date = get_field( 'end_date', $post_id );
				if ( $end_date ) {
					$schema['validThrough'] = $end_date;
				}

				// APR / Term, offered Car.
				$schema = array_merge( $schema, $this->get_offer_extras( $post_id, $post_type ) );
				break;

			case 'conditional-offers':
			case 'offers':
				$description = wp_strip_all_tags( (string) get_field( 'conditional_description', $post_id ) );
				if ( $description ) {
					$schema['description'] = $description;
				}

				$cash = get_field( 'conditional_cash', $post_id );
				if ( $cash ) {
					$schema['price']         = (string) (int) $cash;
					$schema['priceCurrency'] = 'USD';
				}

				$end_date = get_field( 'end_date', $post_id );
				if ( $end_date ) {
					$schema['validThrough'] = $end_date;
				}
				break;
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	// ── Offer schemas — Builder path ─────────────────────────────────────────

	/**
	 * Build Offer JSON-LD for a single offer page from the SOC builder config
	 * (offer / lease_offer / finance_offer / conditional_offer / service_offer).
	 *
	 * @return string
	 */
	private function get_single_offer_json_builder(): string {
		$post_id   = (int) get_the_ID();
		$post_type = (string) get_post_type( $post_id );

		$schema = array_merge(
			array(
				'@context' => 'https://schema.org',
				'@id'      => esc_url( get_permalink( $post_id ) ) . '/#offer',
			),
			$this->build_offer_schema_builder( $post_id, $post_type ),
			$this->get_offer_extras( $post_id, $post_type )
		);

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	/**
	 * The builder-configured Offer object for one offer post — used both for the single page
	 * and for each item of the offer archive (whose "Item Properties" are the single config).
	 * name and url are always output; every other property only when enabled and non-empty.
	 *
	 * @param int    $post_id   Offer post ID.
	 * @param string $post_type One of OFFER_BUILDER_TYPES' keys.
	 * @return array
	 */
	private function build_offer_schema_builder( int $post_id, string $post_type ): array {
		$cfg   = self::get_config()[ self::OFFER_BUILDER_TYPES[ $post_type ]['cfg'] ] ?? array();
		$value = fn( string $key, string $default = '' ): string => $this->offer_prop_value( self::prop_cfg( $cfg, $key ), $key, $post_type, $post_id, $default );
		$on    = static fn( string $key ): bool => self::prop_cfg( $cfg, $key )['enabled'];

		$permalink = (string) get_permalink( $post_id );
		$schema    = array( '@type' => 'Offer' );

		$schema['name'] = $value( 'name', wp_strip_all_tags( get_the_title( $post_id ) ) );
		$schema['url']  = esc_url( $value( 'url', $permalink ) ?: $permalink );

		if ( $on( 'description' ) ) {
			$description = $value( 'description' );
			if ( '' !== $description ) {
				$schema['description'] = $description;
			}
		}

		if ( $on( 'price' ) ) {
			$price = self::normalize_offer_price( $value( 'price' ) );
			if ( '' !== $price ) {
				$schema['price'] = $price;
				// priceCurrency only means something next to a price.
				$schema['priceCurrency'] = $on( 'priceCurrency' ) ? ( $value( 'priceCurrency', 'USD' ) ?: 'USD' ) : 'USD';
			}
		}

		if ( $on( 'validThrough' ) ) {
			$valid = self::normalize_offer_date( $value( 'validThrough' ) );
			if ( '' !== $valid ) {
				$schema['validThrough'] = $valid;
			}
		}

		if ( $on( 'availability' ) ) {
			$availability = $value( 'availability', 'InStock' ) ?: 'InStock';
			$schema['availability'] = 0 === strpos( $availability, 'http' ) ? $availability : 'https://schema.org/' . $availability;
		}

		if ( $on( 'seller' ) ) {
			$schema['seller'] = array(
				'@type' => 'AutoDealer',
				'name'  => $value( 'seller', wp_strip_all_tags( get_bloginfo( 'name' ) ) ),
				'url'   => home_url( '/' ),
			);
		}

		if ( 'service-offers' === $post_type && $on( 'itemOffered' ) ) {
			$schema['itemOffered'] = array(
				'@type' => 'Service',
				'name'  => $value( 'itemOffered', $schema['name'] ),
			);
		}

		return $schema;
	}

	/**
	 * Resolve one builder offer property: static_value (shortcodes allowed) → the configured
	 * acf_key → the post type's legacy field(s) (OFFER_FALLBACK_FIELDS) → $default.
	 *
	 * @param array  $p         Normalised prop config from prop_cfg().
	 * @param string $key       Property key, e.g. 'price'.
	 * @param string $post_type Offer post type.
	 * @param int    $post_id   Offer post ID.
	 * @param string $default   Value when nothing resolves.
	 * @return string
	 */
	private function offer_prop_value( array $p, string $key, string $post_type, int $post_id, string $default = '' ): string {
		if ( '' !== (string) $p['static_value'] ) {
			return self::render_text( (string) $p['static_value'] );
		}

		$fields = array_merge(
			'' !== (string) $p['acf_key'] ? array( (string) $p['acf_key'] ) : array(),
			self::OFFER_FALLBACK_FIELDS[ $post_type ][ $key ] ?? array()
		);

		foreach ( array_unique( $fields ) as $field ) {
			$raw = get_field( $field, $post_id );
			if ( is_scalar( $raw ) ) {
				$text = self::render_text( (string) $raw );
				if ( '' !== $text ) {
					return $text;
				}
			}
		}

		return $default;
	}

	/**
	 * Reduce a price-like value ("$1,500", "289.00") to a schema.org number string, or ''.
	 *
	 * @param string $raw Raw value.
	 * @return string
	 */
	private static function normalize_offer_price( string $raw ): string {
		$clean = preg_replace( '/[^0-9.]/', '', $raw );

		if ( '' === $clean || ! is_numeric( $clean ) || 0.0 === (float) $clean ) {
			return '';
		}

		return (string) ( (float) $clean );
	}

	/**
	 * Normalise an offer end date to ISO 8601 (Y-m-d) when it parses, else keep it as-is.
	 *
	 * @param string $raw Raw date from ACF.
	 * @return string
	 */
	private static function normalize_offer_date( string $raw ): string {
		if ( '' === $raw || preg_match( '/^\d{4}-\d{2}-\d{2}/', $raw ) ) {
			return $raw;
		}

		$ts = strtotime( $raw );

		return false !== $ts ? gmdate( 'Y-m-d', $ts ) : $raw;
	}

	/**
	 * Offer data the builder has no switch for, kept from the legacy output on single offer
	 * pages: lease/finance terms as additionalProperty, a lease photo, and the offered Car.
	 *
	 * @param int    $post_id   Offer post ID.
	 * @param string $post_type Offer post type.
	 * @return array
	 */
	private function get_offer_extras( int $post_id, string $post_type ): array {
		$extras     = array();
		$additional = array();

		if ( 'lease-offers' === $post_type ) {
			$imagelist = get_field( 'imagelistpath', $post_id );
			if ( is_array( $imagelist ) && ! empty( $imagelist[0]['image_url'] ) ) {
				$extras['photo'] = $imagelist[0]['image_url'];
			}

			$term = get_field( 'term', $post_id );
			if ( $term ) {
				$additional[] = array( '@type' => 'PropertyValue', 'name' => 'Lease Term', 'value' => $term . ' Months' );
			}
			$due_at_signing = get_field( 'due_at_signing', $post_id );
			if ( $due_at_signing ) {
				$additional[] = array( '@type' => 'PropertyValue', 'name' => 'Due at Signing', 'value' => '$' . $due_at_signing );
			}
			$yearly_mileage = get_field( 'yearly_excess_mileage', $post_id );
			if ( $yearly_mileage ) {
				$additional[] = array( '@type' => 'PropertyValue', 'name' => 'Mileage Allowance', 'value' => number_format( (int) $yearly_mileage ) . ' miles/year' );
			}
		}

		if ( 'finance-offers' === $post_type ) {
			$apr = get_field( 'apr', $post_id );
			if ( $apr ) {
				$additional[] = array( '@type' => 'PropertyValue', 'name' => 'APR', 'value' => $apr . '%' );
			}
			$term = get_field( 'term', $post_id );
			if ( $term ) {
				$additional[] = array( '@type' => 'PropertyValue', 'name' => 'Term', 'value' => $term . ' Months' );
			}
		}

		if ( $additional ) {
			$extras['additionalProperty'] = $additional;
		}

		if ( in_array( $post_type, array( 'lease-offers', 'finance-offers', 'offers' ), true ) ) {
			$car = $this->build_car_schema( $post_id );
			if ( ! empty( $car ) ) {
				$extras['itemOffered'] = $car;
			}
		}

		return $extras;
	}

	/**
	 * Builder-mode CollectionPage for an offer archive (or a page whose ACF post_type is an
	 * offer type): name / description / url / hasPart from the type's *_srp config, each
	 * ItemList entry built from the single-offer config.
	 *
	 * @param string $post_type   One of OFFER_BUILDER_TYPES' keys.
	 * @param string $title       Archive / page title (default name).
	 * @param string $permalink   Archive / page URL (default url).
	 * @param string $description Default description ('' = none).
	 * @param array  $rows        Transient rows (already limited to archive_limit).
	 * @return string
	 */
	private function get_offer_collection_json_builder( string $post_type, string $title, string $permalink, string $description, array $rows ): string {
		$srp = self::get_config()[ self::OFFER_BUILDER_TYPES[ $post_type ]['srp'] ] ?? array();
		$p   = static fn( string $key ): array => self::prop_cfg( $srp, $key );
		$sv  = static fn( string $key, string $fallback ): string => '' !== (string) $p( $key )['static_value'] ? self::render_text( (string) $p( $key )['static_value'] ) : $fallback;

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'CollectionPage',
			'@id'      => esc_url( $permalink ) . '/#collection',
		);

		if ( $p( 'name' )['enabled'] ) {
			$schema['name'] = $sv( 'name', self::render_text( $title ) );
		}
		if ( $p( 'description' )['enabled'] ) {
			$desc = $sv( 'description', $description );
			if ( '' !== $desc ) {
				$schema['description'] = $desc;
			}
		}
		if ( $p( 'url' )['enabled'] ) {
			$schema['url'] = esc_url( $sv( 'url', $permalink ) );
		}

		if ( $p( 'hasPart' )['enabled'] ) {
			$items = array();
			foreach ( $rows as $row ) {
				$item_id = (int) ( $row['id'] ?? 0 );
				if ( ! $item_id && ! empty( $row['link'] ) ) {
					// Transients written before rows carried their post ID.
					$item_id = url_to_postid( $row['link'] );
				}

				if ( $item_id ) {
					$offer = $this->build_offer_schema_builder( $item_id, $post_type );
				} else {
					$offer = array(
						'@type' => 'Offer',
						'name'  => self::render_text( (string) ( $row['title'] ?? '' ) ),
						'url'   => esc_url( $row['link'] ?? '' ),
					);
				}

				if ( ! empty( $row['photo'] ) ) {
					$offer['image'] = esc_url( $row['photo'] );
				}

				$items[] = array(
					'@type'    => 'ListItem',
					'position' => count( $items ) + 1,
					'url'      => $offer['url'],
					'item'     => $offer,
				);
			}

			$schema['mainEntity'] = array(
				'@type'           => 'ItemList',
				'numberOfItems'   => count( $items ),
				'itemListElement' => $items,
			);
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}

	/**
	 * Build a Car schema fragment from ACF fields on a given post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	private function build_car_schema( int $post_id ): array {
		$car = array();

		$year  = wp_strip_all_tags( (string) get_field( 'year', $post_id ) );
		$make  = wp_strip_all_tags( (string) get_field( 'make', $post_id ) );
		$model = wp_strip_all_tags( (string) get_field( 'model', $post_id ) );
		$trim  = wp_strip_all_tags( (string) get_field( 'trim', $post_id ) );

		if ( ! $make && ! $model && ! $year ) {
			return array();
		}

		$car['@type'] = 'Car';

		$name_parts = array_filter( array( $year, $make, $model, $trim ) );
		if ( ! empty( $name_parts ) ) {
			$car['name'] = implode( ' ', $name_parts );
		}

		if ( $make ) {
			$car['brand'] = array(
				'@type' => 'Brand',
				'name'  => $make,
			);
		}

		if ( $model ) {
			$car['model'] = $model;
		}

		if ( $year ) {
			$car['vehicleModelDate'] = $year;
		}

		if ( $trim ) {
			$car['vehicleConfiguration'] = $trim;
		}

		$gallery = get_field( 'gallery', $post_id );
		if ( ! empty( $gallery ) && is_array( $gallery ) ) {
			$first_image = reset( $gallery );
			$image_url   = $first_image['image_url'] ?? ( $first_image['image_background'] ?? '' );
			if ( $image_url ) {
				$car['image'] = esc_url( $image_url );
			}
		}

		return $car;
	}

	// ── Archive / SRP ─────────────────────────────────────────────────────────

	/**
	 * Inventory filter set on an SRP-template page through its ACF `key` / `value`
	 * fields (the same pair archive-listings.php hands to the JS filter as
	 * data-key / data-value).
	 *
	 * @return array{key: string, value: string}|array{} Empty when the page has none.
	 */
	private static function get_page_filter(): array {
		if ( ! is_page() || ! function_exists( 'get_field' ) ) {
			return array();
		}

		$post_id = (int) get_the_ID();
		$key     = trim( (string) get_field( 'key', $post_id ) );
		$value   = trim( (string) get_field( 'value', $post_id ) );

		if ( '' === $key || '' === $value ) {
			return array();
		}

		return array(
			'key'   => $key,
			'value' => $value,
		);
	}

	/**
	 * Whether a vehicle's field value (string or list of strings) equals the page
	 * filter value — case-insensitive, also comparing slugs ("accord-sedan").
	 *
	 * @param mixed  $field_value Vehicle value(s).
	 * @param string $wanted      Page filter value.
	 * @return bool
	 */
	private static function filter_value_matches( $field_value, string $wanted ): bool {
		$wanted_norm = strtolower( self::render_text( $wanted ) );
		$wanted_slug = sanitize_title( $wanted_norm );

		foreach ( (array) $field_value as $candidate ) {
			if ( ! is_scalar( $candidate ) ) {
				continue;
			}
			$norm = strtolower( self::render_text( (string) $candidate ) );
			if ( '' !== $norm && ( $norm === $wanted_norm || sanitize_title( $norm ) === $wanted_slug ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Shortcodes expanded, tags stripped, entities decoded (esc_html() is applied
	 * on output, so encoded entities would otherwise be double-escaped).
	 *
	 * @param string $text Raw text, e.g. a title containing [sc_dealership_city].
	 * @return string
	 */
	private static function render_text( string $text ): string {
		return trim( html_entity_decode( wp_strip_all_tags( do_shortcode( $text ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * The page's Yoast SEO meta description, rendered (Yoast %%vars%% and
	 * shortcodes), or '' when none is set.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	private static function get_page_seo_description( int $post_id ): string {
		$desc = (string) get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
		if ( '' === $desc ) {
			return '';
		}
		if ( function_exists( 'wpseo_replace_vars' ) ) {
			$desc = wpseo_replace_vars( $desc, get_post( $post_id ) );
		}

		return self::render_text( $desc );
	}

	/**
	 * Build CollectionPage + ItemList JSON-LD for archive / page-with-post-type.
	 *
	 * @return string
	 */
	private function get_collection_json(): string {
		if ( is_post_type_archive() ) {
			$pt_object = get_queried_object();
			$post_type = $pt_object->name;
			$title     = $pt_object->labels->singular_name;
			$permalink = get_post_type_archive_link( $post_type );
		} else {
			$post_id   = get_the_ID();
			$post_type = get_field( 'post_type', $post_id );
			$title     = get_the_title( $post_id );
			$permalink = get_permalink( $post_id );
		}

		// SRP-template pages can narrow the inventory with the page's ACF `key` /
		// `value` fields (e.g. /new-honda-vehicles/accord-sedan/ → Model = Accord
		// Sedan). The front end applies it in JS, so the schema has to as well —
		// otherwise every model page lists the whole new/used inventory.
		// Pages without the pair (/listings/, /new-honda-vehicles/) are untouched.
		$page_filter = in_array( $post_type, array( 'listings', 'used-listings' ), true )
			? self::get_page_filter()
			: array();

		// Builder-mode overrides for CollectionPage name / description. A filtered
		// (per-model) page keeps its own title and SEO description instead of the
		// site-wide "New Vehicles" defaults.
		$coll_description = '';
		if ( $page_filter ) {
			$title            = self::render_text( (string) $title );
			$coll_description = self::get_page_seo_description( (int) get_the_ID() );
		}
		if ( ! $page_filter && self::is_builder_mode() && in_array( $post_type, array( 'listings', 'used-listings' ), true ) ) {
			$coll_cfg_key = 'used-listings' === $post_type ? 'archive_srp_used_listings' : 'archive_srp_listings';
			$coll_cfg     = self::get_config()[ $coll_cfg_key ] ?? array();
			if ( ! empty( $coll_cfg['name']['enabled'] ) && '' !== ( $coll_cfg['name']['static_value'] ?? '' ) ) {
				$title = $coll_cfg['name']['static_value'];
			}
			if ( ! empty( $coll_cfg['description']['enabled'] ) && '' !== ( $coll_cfg['description']['static_value'] ?? '' ) ) {
				$coll_description = $coll_cfg['description']['static_value'];
			}
		}

		if ( \App\is_api_mode() && in_array( $post_type, array( 'listings', 'used-listings' ), true ) ) {
			return $this->get_collection_json_api( $post_type, (string) $title, (string) $permalink, $coll_description, $page_filter );
		}

		$transient     = get_field( $post_type . '_transient', 'option' );
		$get_transient = get_transient( $transient );

		if ( ! $get_transient ) {
			return '';
		}

		if ( $page_filter ) {
			$get_transient['vehicles'] = array_values(
				array_filter(
					(array) ( $get_transient['vehicles'] ?? array() ),
					static function ( $item ) use ( $page_filter ): bool {
						$slug = sanitize_title( $page_filter['key'] );
						$val  = $item['terms'][ $slug ] ?? $item['terms'][ strtolower( $page_filter['key'] ) ] ?? $item[ $slug ] ?? null;
						return self::filter_value_matches( $val, $page_filter['value'] );
					}
				)
			);
			if ( empty( $get_transient['vehicles'] ) ) {
				return '';
			}
		}

		$archive_limit             = self::is_builder_mode()
			? (int) ( self::get_config()['archive_limit'] ?? 24 )
			: 24;
		$get_transient['vehicles'] = array_slice( $get_transient['vehicles'], 0, $archive_limit );
		$is_offer_archive          = in_array( $post_type, $this->offer_types, true );

		if ( $is_offer_archive && self::is_builder_mode() && isset( self::OFFER_BUILDER_TYPES[ $post_type ] ) ) {
			return $this->get_offer_collection_json_builder( $post_type, (string) $title, (string) $permalink, $coll_description, (array) $get_transient['vehicles'] );
		}

		if ( $is_offer_archive ) :
			$items    = array();
			$position = 1;
			foreach ( $get_transient['vehicles'] as $item ) {
				$offer_item = array(
					'@type' => 'Offer',
					'name'  => esc_html( $item['title'] ),
					'url'   => esc_url( $item['link'] ),
				);

				if ( ! empty( $item['photo'] ) ) {
					$offer_item['image'] = esc_url( $item['photo'] );
				}
				if ( ! empty( $item['payment'] ) ) {
					$offer_item['price']         = (string) $item['payment'];
					$offer_item['priceCurrency'] = 'USD';
				}
				if ( ! empty( $item['price'] ) ) {
					$offer_item['price']         = (string) $item['price'];
					$offer_item['priceCurrency'] = 'USD';
				}
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position,
					'item'     => $offer_item,
				);
				++$position;
			}

			$schema = array_filter( array(
				'@context'    => 'https://schema.org',
				'@type'       => 'CollectionPage',
				'@id'         => esc_url( $permalink ) . '/#collection',
				'name'        => esc_html( $title ),
				'description' => '' !== $coll_description ? esc_html( $coll_description ) : null,
				'url'         => esc_url( $permalink ),
				'mainEntity'  => array(
					'@type'           => 'ItemList',
					'numberOfItems'   => count( $items ),
					'itemListElement' => $items,
				),
			), fn( $v ) => null !== $v );

			$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

			echo '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n"; // phpcs:ignore
		else :
			$wp_srp_key  = 'used-listings' === $post_type ? 'srp_item_used_listings' : 'srp_item_listings';
			$wp_item_cfg = self::is_builder_mode() ? ( self::get_config()[ $wp_srp_key ] ?? array() ) : array();
			$wp_prop_on  = static function ( string $key ) use ( $wp_item_cfg ): bool {
				if ( empty( $wp_item_cfg ) ) {
					return true;
				}
				$p = $wp_item_cfg[ $key ] ?? array( 'enabled' => true );
				return is_array( $p ) ? ! empty( $p['enabled'] ) : ! empty( $p );
			};
			// Returns static_value from config if set, otherwise $fallback.
			$item_sv = static function ( string $key, $fallback ) use ( $wp_item_cfg ) {
				$p = $wp_item_cfg[ $key ] ?? array();
				$sv = is_array( $p ) ? trim( $p['static_value'] ?? '' ) : '';
				return '' !== $sv ? $sv : $fallback;
			};
			$items    = array();
			$position = 1;
			foreach ( $get_transient['vehicles'] as $item ) {
				$vehicle = array(
					'@type' => 'Vehicle',
					'name'  => esc_html( $item['title'] ),
					'url'   => esc_url( $item['link'] ),
				);

				if ( ! empty( $item['ai_vdp_description'] ) ) {
					$vehicle['description'] = wp_strip_all_tags( trim( $item['ai_vdp_description'] ) );
				}

				if ( $wp_prop_on( 'image' ) && ! empty( $item['photo'] ) ) {
					$vehicle['image'] = esc_url( $item_sv( 'image', $item['photo'] ) );
				}

				if ( $wp_prop_on( 'brand' ) && ! empty( $item['terms']['make'][0] ) ) {
					$vehicle['brand'] = array(
						'@type' => 'Brand',
						'name'  => esc_html( $item_sv( 'brand', $item['terms']['make'][0] ) ),
					);
				}

				if ( $wp_prop_on( 'model' ) && ! empty( $item['terms']['model'][0] ) ) {
					$model = esc_html( $item['terms']['model'][0] );
					if ( ! empty( $item['terms']['trim'][0] ) ) {
						$model .= ' ' . esc_html( $item['terms']['trim'][0] );
					}
					$vehicle['model'] = $item_sv( 'model', $model );
				}

				if ( $wp_prop_on( 'vehicleModelDate' ) && ! empty( $item['year'] ) ) {
					$vehicle['vehicleModelDate'] = esc_html( $item_sv( 'vehicleModelDate', $item['year'] ) );
				}

				if ( $wp_prop_on( 'vehicleIdentificationNumber' ) && ! empty( $item['terms']['vin'][0] ) ) {
					$vehicle['vehicleIdentificationNumber'] = esc_html( $item_sv( 'vehicleIdentificationNumber', $item['terms']['vin'][0] ) );
				}

				if ( $wp_prop_on( 'offers' ) ) {
					$offer = array(
						'@type'         => 'Offer',
						'priceCurrency' => 'USD',
						'availability'  => 'https://schema.org/InStock',
						'itemCondition' => 'https://schema.org/NewCondition',
						'url'           => esc_url( $item['link'] ),
					);

					$wp_osub_key = 'used-listings' === $post_type ? 'srp_item_offers_sub_used_listings' : 'srp_item_offers_sub_listings';
					$wp_osub     = self::is_builder_mode() ? ( self::get_config()[ $wp_osub_key ] ?? array() ) : array();
					$wp_price_k  = sanitize_text_field( $wp_osub['price_key'] ?? $wp_osub['price_api'] ?? 'price' ) ?: 'price';
					$wp_price    = $item[ $wp_price_k ] ?? ( $item['price'] ?? '' );
					if ( ! empty( $wp_price ) || 0 == $wp_price ) {
						$offer['price'] = self::adjust_price( $wp_price, $wp_osub );
					}

					if ( ! empty( $item['dealer_name'] ) ) {
						$offer['seller'] = array(
							'@type' => 'AutoDealer',
							'name'  => esc_html( $item['dealer_name'] ),
							'url'   => esc_url( $item['link'] ),
						);
					}

					$vehicle['offers'] = $offer;
				}

				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position,
					'url'      => esc_url( $item['link'] ),
					'item'     => $vehicle,
				);
				++$position;
			}

			$schema = array_filter( array(
				'@context'    => 'https://schema.org',
				'@type'       => 'CollectionPage',
				'@id'         => esc_url( $permalink ) . '/#collection',
				'name'        => esc_html( $title ),
				'description' => '' !== $coll_description ? esc_html( $coll_description ) : null,
				'url'         => esc_url( $permalink ),
				'mainEntity'  => array(
					'@type'           => 'ItemList',
					'numberOfItems'   => count( $items ),
					'itemListElement' => $items,
				),
			), fn( $v ) => null !== $v );

			$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
			echo '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n"; // phpcs:ignore

		endif;

		return '';
	}

	// ── Archive / SRP — API mode ──────────────────────────────────────────────

	/**
	 * Build CollectionPage + ItemList JSON-LD from the Intice Nexus API.
	 * Used on /listings/ and /used-listings/ (and their page equivalents) when
	 * API mode is active — the WP transient path never populates in that mode.
	 *
	 * @param string $post_type 'listings' or 'used-listings'.
	 * @param string $title     Page/archive title for the CollectionPage name.
	 * @param string $permalink Canonical URL for the CollectionPage.
	 * @return string Full <script type="application/ld+json"> tag or empty string.
	 */
	private function get_collection_json_api( string $post_type, string $title, string $permalink, string $description = '', array $page_filter = array() ): string {
		$condition = 'used-listings' === $post_type ? 'used' : 'new';
		$client    = \App\Components\Api\Intice_Api_Client::instance();
		// Same cached list the SRP REST endpoint serves; the page filter is then
		// applied locally, exactly as the front end does it.
		$api_data = $client->get_vehicles( array( 'condition' => $condition ) );

		if ( is_wp_error( $api_data ) || empty( $api_data['data'] ) ) {
			return '';
		}

		$archive_limit = self::is_builder_mode()
			? (int) ( self::get_config()['archive_limit'] ?? 24 )
			: 24;

		$all_vehicles = (array) $api_data['data'];
		if ( $page_filter ) {
			$slug         = sanitize_title( $page_filter['key'] );
			$all_vehicles = array_filter(
				$all_vehicles,
				static function ( $v ) use ( $slug, $page_filter ): bool {
					$field = str_replace( '-', '_', $slug );
					$val   = $v[ $field ] ?? $v[ $slug ] ?? $v['payload'][ $field ] ?? $v['payload'][ $slug ] ?? null;
					return self::filter_value_matches( $val, $page_filter['value'] );
				}
			);
		}

		$raw_vehicles = array_slice( array_values( $all_vehicles ), 0, $archive_limit );
		$use_builder  = self::is_builder_mode();
		$srp_item_key = 'used-listings' === $post_type ? 'srp_item_used_listings' : 'srp_item_listings';
		$item_cfg     = $use_builder ? ( self::get_config()[ $srp_item_key ] ?? array() ) : array();
		$prop_on      = static function ( string $key ) use ( $item_cfg ): bool {
			if ( empty( $item_cfg ) ) {
				return true;
			}
			$p = $item_cfg[ $key ] ?? array( 'enabled' => true );
			return is_array( $p ) ? ! empty( $p['enabled'] ) : ! empty( $p );
		};
		// Returns static_value from item config if set, otherwise $fallback.
		$item_sv = static function ( string $key, $fallback ) use ( $item_cfg ) {
			$p = $item_cfg[ $key ] ?? array();
			$sv = is_array( $p ) ? trim( $p['static_value'] ?? '' ) : '';
			return '' !== $sv ? $sv : $fallback;
		};
		$srp_osub_key = 'used-listings' === $post_type ? 'srp_item_offers_sub_used_listings' : 'srp_item_offers_sub_listings';
		$osub         = $use_builder ? ( self::get_config()[ $srp_osub_key ] ?? array() ) : array();
		$o_currency   = sanitize_text_field( $osub['price_currency'] ?? 'USD' ) ?: 'USD';
		$o_price_api  = sanitize_text_field( $osub['price_key'] ?? $osub['price_api'] ?? 'price' ) ?: 'price';
		$o_avail      = sanitize_text_field( $osub['availability'] ?? 'InStock' ) ?: 'InStock';
		$o_cond_raw   = sanitize_text_field( $osub['condition'] ?? 'auto' );
		$o_cond_key   = ( 'auto' === $o_cond_raw || '' === $o_cond_raw )
			? ( 'used-listings' === $post_type ? 'UsedCondition' : 'NewCondition' )
			: $o_cond_raw;
		$o_show_seller  = ! isset( $osub['show_seller'] ) || ! empty( $osub['show_seller'] );
		$o_seller_api   = sanitize_text_field( $osub['seller_name_api'] ?? 'dealer_name' ) ?: 'dealer_name';
		$items    = array();
		$position = 1;

		foreach ( $raw_vehicles as $v ) {
			$vin  = strtoupper( $v['vin'] ?? '' );
			$url  = \App\Components\Api\Intice_VDP::vdp_url( $vin, $post_type, $v );

			$name_parts = array_filter( array( $v['year'] ?? '', $v['make'] ?? '', $v['model'] ?? '', $v['trim'] ?? '' ) );
			$vehicle    = array(
				'@type' => 'Vehicle',
				'name'  => trim( implode( ' ', $name_parts ) ),
				'url'   => esc_url( $url ),
			);

			if ( $prop_on( 'brand' ) && ! empty( $v['make'] ) ) {
				$vehicle['brand'] = array( '@type' => 'Brand', 'name' => esc_html( $item_sv( 'brand', $v['make'] ) ) );
			}
			if ( $prop_on( 'model' ) && ! empty( $v['model'] ) ) {
				$vehicle['model'] = esc_html( $item_sv( 'model', $v['model'] ) );
			}
			if ( $prop_on( 'vehicleModelDate' ) && ! empty( $v['year'] ) ) {
				$vehicle['vehicleModelDate'] = (string) $item_sv( 'vehicleModelDate', $v['year'] );
			}
			if ( $prop_on( 'vehicleIdentificationNumber' ) && $vin ) {
				$vehicle['vehicleIdentificationNumber'] = $item_sv( 'vehicleIdentificationNumber', $vin );
			}
			$gallery = \App\resolve_vehicle_gallery( $v );
			$photo   = $v['thumb'] ?? ( $gallery[0]['url'] ?? '' );
			if ( $prop_on( 'image' ) && $photo ) {
				$vehicle['image'] = esc_url( $item_sv( 'image', $photo ) );
			}

			if ( $prop_on( 'offers' ) ) {
				$offer = array(
					'@type'         => 'Offer',
					'priceCurrency' => $o_currency,
					'availability'  => 'https://schema.org/' . $o_avail,
					'itemCondition' => 'https://schema.org/' . $o_cond_key,
					'url'           => esc_url( $url ),
				);
				$price_val = $v[ $o_price_api ] ?? ( $v['price'] ?? '' );
				if ( '' !== (string) $price_val ) {
					$offer['price'] = self::adjust_price( $price_val, $osub );
				}
				if ( $o_show_seller ) {
					$dealer_name = $v[ $o_seller_api ] ?? ( $v['dealer_name'] ?? ( $v['payload']['dealer name'] ?? '' ) );
					if ( $dealer_name ) {
						$offer['seller'] = self::build_seller_nap_api( $v, wp_strip_all_tags( (string) $dealer_name ) );
					}
				}
				$vehicle['offers'] = $offer;
			}

			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position,
				'url'      => esc_url( $url ),
				'item'     => $vehicle,
			);
			++$position;
		}

		if ( empty( $items ) ) {
			return '';
		}

		$schema = array_filter( array(
			'@context'    => 'https://schema.org',
			'@type'       => 'CollectionPage',
			'@id'         => esc_url( $permalink ) . '/#collection',
			'name'        => esc_html( $title ),
			'description' => '' !== $description ? esc_html( $description ) : null,
			'url'         => esc_url( $permalink ),
			'mainEntity'  => array(
				'@type'           => 'ItemList',
				'numberOfItems'   => count( $items ),
				'itemListElement' => $items,
			),
		), fn( $v ) => null !== $v );

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>' . "\n";
	}
}
