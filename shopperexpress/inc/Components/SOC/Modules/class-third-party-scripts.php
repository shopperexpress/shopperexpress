<?php
/**
 * SOC Third-Party Scripts Module
 *
 * Admin side of App\Components\Base\Script_Manager for managed scripts: CRUD +
 * kill switch, the page-reveal timeout, render-blocking warnings and availability
 * monitoring. The theme-option script fields live in the Site_Code module.
 *
 * @package Shopperexpress
 */

namespace App\Components\SOC\Modules;

use App\Components\Base\Script_Manager;
use App\Components\SOC\Contracts\SOC_Module;

/**
 * Class Third_Party_Scripts
 */
class Third_Party_Scripts implements SOC_Module {

	/**
	 * Module slug.
	 *
	 * @return string
	 */
	public function get_slug(): string {
		return 'third-party-scripts';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Third-Party Scripts';
	}

	/**
	 * Module dashicon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'dashicons-shield';
	}

	/**
	 * Plain option reads — cheap and uncached so toggles never show stale values.
	 * Never probes remote hosts here (that's the "Check now" action).
	 *
	 * @param bool $force_refresh Unused.
	 * @return array
	 */
	public function collect( bool $force_refresh = false ): array {
		$scripts = array();
		foreach ( Script_Manager::get_scripts() as $id => $script ) {
			$scripts[ $id ] = array_merge( $script, array( 'analysis' => Script_Manager::analyze( $script['code'] ) ) );
		}

		return array(
			'scripts'        => $scripts,
			'settings'       => Script_Manager::get_settings(),
			'health'         => Script_Manager::get_health(),
			'monitored'      => Script_Manager::monitored_sources(),
			'modes'          => Script_Manager::modes(),
			'scopes'         => Script_Manager::scopes(),
			'defaults'       => Script_Manager::default_script(),
			'safe_mode_url'  => add_query_arg( Script_Manager::SAFE_MODE_PARAM, '1', home_url( '/' ) ),
			'can_edit_code'  => current_user_can( 'unfiltered_html' ),
			'admin_email'    => (string) get_option( 'admin_email' ),
			'next_scheduled' => (int) wp_next_scheduled( Script_Manager::CRON_HOOK ),
		);
	}

	/**
	 * Render the module view.
	 *
	 * @param array $data Collected data.
	 * @return void
	 */
	public function render( array $data ): void {
		$view = get_template_directory() . '/inc/Components/SOC/views/third-party-scripts.php';
		if ( file_exists( $view ) ) {
			include $view;
		}
	}

	// ─── Actions (called from SOC_Ajax) ──────────────────────────────────────

	/**
	 * Create or update a managed script.
	 *
	 * @param string $id  Existing id, or '' to create one from the name.
	 * @param array  $raw Raw input (code unslashed, not sanitized).
	 * @return string|\WP_Error Saved id.
	 */
	public function save_script( string $id, array $raw ) {
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			return new \WP_Error( 'cap', 'Your account is not allowed to save raw HTML/JavaScript (unfiltered_html).' );
		}

		$script = Script_Manager::sanitize_script( $raw );

		if ( '' === $script['name'] ) {
			return new \WP_Error( 'name', 'Please enter a name.' );
		}

		if ( '' === $script['code'] ) {
			return new \WP_Error( 'code', 'Please paste the script code.' );
		}

		$scripts = Script_Manager::get_scripts();

		if ( '' === $id ) {
			$base = sanitize_key( sanitize_title( $script['name'] ) );
			$base = '' !== $base ? $base : 'script';
			$id   = $base;
			$i    = 2;
			while ( isset( $scripts[ $id ] ) ) {
				$id = $base . '-' . $i;
				++$i;
			}
		} elseif ( ! isset( $scripts[ $id ] ) ) {
			return new \WP_Error( 'missing', 'Script not found.' );
		}

		$scripts[ $id ] = $script;
		Script_Manager::put_scripts( $scripts );
		$this->after_change();

		return $id;
	}

	/**
	 * Enable / disable a managed script (the emergency kill switch).
	 *
	 * @param string $id      Script id.
	 * @param bool   $enabled New state.
	 * @return bool|\WP_Error New state.
	 */
	public function toggle_script( string $id, bool $enabled ) {
		$scripts = Script_Manager::get_scripts();

		if ( ! isset( $scripts[ $id ] ) ) {
			return new \WP_Error( 'missing', 'Script not found.' );
		}

		$scripts[ $id ]['enabled'] = $enabled;
		Script_Manager::put_scripts( $scripts );
		$this->after_change();

		return $enabled;
	}

	/**
	 * Delete a managed script.
	 *
	 * @param string $id Script id.
	 * @return bool
	 */
	public function delete_script( string $id ): bool {
		$scripts = Script_Manager::get_scripts();

		if ( ! isset( $scripts[ $id ] ) ) {
			return false;
		}

		unset( $scripts[ $id ] );
		Script_Manager::put_scripts( $scripts );
		$this->after_change();

		return true;
	}

	/**
	 * Save the reveal timeout / alert settings.
	 *
	 * @param array $raw Raw settings.
	 * @return array Saved settings.
	 */
	public function save_settings( array $raw ): array {
		$settings = Script_Manager::save_settings( $raw );

		// Apply the alert schedule now instead of on the next request.
		( new Script_Manager() )->sync_cron();
		$this->after_change();

		return $settings;
	}

	/**
	 * Probe every monitored script host now.
	 *
	 * @return array<string, array>
	 */
	public function check_now(): array {
		return Script_Manager::run_health_check();
	}

	/**
	 * Page caches hold the old markup — purge them so a kill switch takes effect at once.
	 *
	 * @return void
	 */
	private function after_change(): void {
		Api_Settings::flush_downstream_caches();
	}
}
