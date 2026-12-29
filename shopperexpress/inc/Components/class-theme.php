<?php
/**
 * Theme main class.
 * Main theme class takes care about initalizing theme features.
 *
 * @package Shopperexpress
 */

namespace App\Components;

use InvalidArgumentException;
use Auryn\Injector;
use Auryn\InjectionException;

/**
 * Class Theme
 *
 * @package App\Components
 */
class Theme {


	/**
	 * Dependency Injection Container.
	 *
	 * @var Injector
	 */
	private $injector;

	/**
	 * Constructor.
	 *
	 * @param Injector $injector Dependency Injection Container.
	 */
	public function __construct( Injector $injector ) {
		$this->injector = $injector;
	}

	/**
	 * Store all the theme classes inside an array
	 *
	 * @return array Full list of classes
	 */
	public function get_theme_components(): array {
		$components = array(
			\App\Components\Base\Theme_Support::class,
			\App\Components\Base\Shortcode::class,
			\App\Components\Base\Admin::class,
			\App\Components\Base\Options_Page::class,
			\App\Components\Base\Scripts::class,
			\App\Components\Base\Script_Manager::class,
			\App\Components\Base\Sidebars::class,
			\App\Components\Base\Menus::class,
			\App\Components\Base\CPT::class,
			\App\Components\Base\Api::class,
			\App\Components\Base\Ajax::class,
			\App\Components\Base\Rest::class,
			\App\Components\Base\ACF::class,
			\App\Components\Base\Vehicle_Views::class,
			\App\Components\Base\Similar_Cars::class,
			\App\Components\Base\JSON_LD::class,
			\App\Components\Base\ASC_Datalayer::class,
			\App\Components\Base\OpenAI_Ads::class,
			\App\Components\Base\Export::class,
			\App\Components\Base\PopupResolver::class,
			\App\Components\Base\Countdown::class,
			\App\Components\Base\Yoast_Admin_Shortcodes::class,
			\App\Components\Base\AI::class,
			\App\Components\Base\Faq::class,
			\App\Components\Base\AI_Crawler::class,
			\App\Components\Base\AI_VDP::class,
			\App\Components\Base\Import_Monitor::class,
			\App\Components\Base\Vin_Admin::class,
			\App\Components\Base\Login::class,
			\App\Components\Base\Required_Plugins::class,
			\App\Components\Base\ADF_Cron::class,
			\App\Components\Base\Lead_Trace::class,
			\App\Components\Base\Google_Business_Reviews::class,
			\App\Components\Base\Google_Reviews_Cron::class,
			\App\Components\Base\Llm_Inventory::class,
			\App\Components\SOC\SOC::class,
			// Intice_Rest hosts the /wp-json/v1/intice/cache/refresh webhook route and the
			// Team Members cache cron handlers — needed whenever Team Mode is on, even if
			// Listings API Mode is off (the two toggles are independent). Intice_VDP is
			// listings-only (VDP page rendering), so it stays gated on API Mode alone.
			...( \App\is_api_mode() || \App\Components\SOC\Modules\Api_Settings::is_team_mode_enabled() ? array(
				\App\Components\Api\Intice_Rest::class,
			) : array() ),
			...( \App\is_api_mode() ? array(
				\App\Components\Api\Intice_VDP::class,
				\App\Components\Api\Intice_Sitemap::class,
			) : array() ),
		);

		$gutenberg_components = array(
			\App\Components\Gutenberg\Custom_Blocks_Category::class,
			\App\Components\Gutenberg\Gutenberg_Color_Palette::class,
		);

		$components = array_merge( $components, $gutenberg_components );

		return $components;
	}

	/**
	 * Loop through the classes, initialize them, and call the register() method if it exists.
	 *
	 * @return void
	 * @throws InjectionException If cycling is detected during initialization.
	 */
	public function register_components(): void {
		$theme_components = $this->get_theme_components();

		array_map(
			function ( $class ) {
				$component = $this->injector->make( $class );

				if ( $component instanceof Theme_Component ) {
					$component->register();
				} else {
					throw new InvalidArgumentException(
						wp_kses_post(
							sprintf(
								// translators: %s: component name.
								esc_html__( 'The %s theme component don`t implements the Theme_Component interface.', 'shopperexpress' ),
								$class
							)
						)
					);
				}
			},
			$theme_components
		);
	}
}
