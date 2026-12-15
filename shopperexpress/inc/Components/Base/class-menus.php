<?php
/**
 * WordPress Nav Menus component.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Theme_Component;

/**
 * Class Menus
 *
 * @package App\Base\Component
 */
class Menus implements Theme_Component {

	/** ACF field: the SVG code of a menu item's icon. */
	const FIELD_SVG_ICON = 'field_68651a628ce4f';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'after_setup_theme', array( $this, 'register_nav_menus' ) );
		add_filter( 'acf/update_value/key=' . self::FIELD_SVG_ICON, array( $this, 'save_svg_icon' ), 10, 3 );
	}

	/**
	 * Menu editor: save a menu item's SVG code without breaking its attributes.
	 *
	 * ACF runs wp_kses() over the still-slashed $_POST['menu-item-acf']. Since WordPress 7.0 that
	 * parser reads `width=\"24\"` as an unquoted value, so each menu save wraps every attribute in
	 * one more `&quot;` and cuts it at the first space. Sanitize the submitted code again, unslashed.
	 *
	 * @param mixed      $value   Value to save, already filtered by ACF.
	 * @param int|string $post_id Menu item ID.
	 * @param array      $field   ACF field.
	 * @return mixed Slashed SVG code, or the given value when it does not come from the menu editor.
	 */
	public function save_svg_icon( $value, $post_id, $field ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ACF verified the nonce before saving; sanitized with wp_kses() below.
		if ( ! isset( $_POST['menu-item-acf'][ $post_id ][ $field['key'] ] ) ) {
			return $value;
		}

		$svg = wp_unslash( $_POST['menu-item-acf'][ $post_id ][ $field['key'] ] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		return is_string( $svg ) ? wp_slash( wp_kses( $svg, 'acf' ) ) : $value;
	}

	/**
	 * Register theme nav menus.
	 *
	 * @link https://developer.wordpress.org/reference/functions/register_nav_menus/
	 * @return void
	 */
	public function register_nav_menus(): void {
		register_nav_menus(
			array(
				'drop-down' => esc_html__( 'Drop-down', 'shopperexpress' ),
				'header'    => esc_html__( 'Header Navigation', 'shopperexpress' ),
			)
		);
	}
}
