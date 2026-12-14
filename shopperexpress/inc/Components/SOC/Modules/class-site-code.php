<?php
/**
 * SOC Header & Footer Code Module
 *
 * Edits the raw-markup theme option fields (`for_script_header`,
 * `for_script_footer`, `script`, `offers_script`) straight from the
 * Operation Center, together with their loading mode, external hosts and
 * render-blocking warnings.
 *
 * The code is written back to the very same ACF fields (by field key), so the
 * Theme Options / Listings / Offers option screens keep showing and editing the
 * same value — nothing is migrated.
 *
 * @package Shopperexpress
 */

namespace App\Components\SOC\Modules;

use App\Components\Base\Script_Manager;
use App\Components\SOC\Contracts\SOC_Module;

/**
 * Class Site_Code
 */
class Site_Code implements SOC_Module {

	/**
	 * Module slug.
	 *
	 * @return string
	 */
	public function get_slug(): string {
		return 'site-code';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Header & Footer Code';
	}

	/**
	 * Module dashicon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'dashicons-editor-code';
	}

	/**
	 * Plain option reads, uncached.
	 *
	 * @param bool $force_refresh Unused.
	 * @return array
	 */
	public function collect( bool $force_refresh = false ): array {
		$fields = array();

		foreach ( Script_Manager::LEGACY_FIELDS as $field => $meta ) {
			$code = Script_Manager::get_legacy_code( $field );

			$fields[ $field ] = array_merge(
				$meta,
				array(
					'field'    => $field,
					'code'     => $code,
					'mode'     => Script_Manager::get_legacy_mode( $field ),
					'analysis' => Script_Manager::analyze( $code ),
					'acf_url'  => admin_url( 'admin.php?page=' . $meta['options_page'] ),
				)
			);
		}

		return array(
			'fields'        => $fields,
			'modes'         => Script_Manager::modes(),
			'scopes'        => Script_Manager::scopes(),
			'health'        => Script_Manager::get_health(),
			'can_edit_code' => current_user_can( 'unfiltered_html' ),
		);
	}

	/**
	 * Render the module view.
	 *
	 * @param array $data Collected data.
	 * @return void
	 */
	public function render( array $data ): void {
		$view = get_template_directory() . '/inc/Components/SOC/views/site-code.php';
		if ( file_exists( $view ) ) {
			include $view;
		}
	}

	// ─── Actions (called from SOC_Ajax) ──────────────────────────────────────

	/**
	 * Save a field's code into its ACF option field.
	 *
	 * @param string $field Field name from Script_Manager::LEGACY_FIELDS.
	 * @param string $code  Raw markup (unslashed, not sanitized).
	 * @return true|\WP_Error
	 */
	public function save_code( string $field, string $code ) {
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			return new \WP_Error( 'cap', 'Your account is not allowed to save raw HTML/JavaScript (unfiltered_html).' );
		}

		$meta = Script_Manager::LEGACY_FIELDS[ $field ] ?? null;
		if ( ! $meta ) {
			return new \WP_Error( 'field', 'Unknown field.' );
		}

		if ( ! function_exists( 'update_field' ) ) {
			return new \WP_Error( 'acf', 'Advanced Custom Fields is not active.' );
		}

		$code = trim( $code );

		// update_field() returns false when the value didn't change — that's not an error.
		if ( Script_Manager::get_legacy_code( $field ) !== $code ) {
			update_field( $meta['acf_key'], $code, 'options' );

			if ( Script_Manager::get_legacy_code( $field ) !== $code ) {
				return new \WP_Error( 'save', 'The field could not be saved.' );
			}
		}

		Api_Settings::flush_downstream_caches();

		return true;
	}

	/**
	 * Set a field's loading mode.
	 *
	 * @param string $field Field name.
	 * @param string $mode  Script_Manager::MODE_*.
	 * @return true|\WP_Error
	 */
	public function set_mode( string $field, string $mode ) {
		if ( ! Script_Manager::set_legacy_mode( $field, $mode ) ) {
			return new \WP_Error( 'invalid', 'Unknown field or loading mode.' );
		}

		Api_Settings::flush_downstream_caches();

		return true;
	}
}
