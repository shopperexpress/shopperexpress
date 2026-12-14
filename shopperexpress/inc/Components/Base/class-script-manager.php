<?php
/**
 * Third-party script manager.
 *
 * Keeps one slow or dead third-party server (a chat widget, a pixel, a tag)
 * from taking the whole page down with it:
 *
 *  - Page-ready fallback: the theme reveals inventory cards, the search bar and
 *    a few widgets only once `body.page-loaded` is set, and that used to wait
 *    for `window.load` — which waits for every third-party request on the page.
 *    The inline bootstrap printed here sets the class on `load` OR after
 *    `reveal_timeout` seconds, whichever comes first.
 *  - Loading modes per script block: normal (printed as-is), delayed (injected
 *    after the page is ready), on interaction (injected on the first scroll,
 *    tap, key or mouse move) and off. Applies to the managed scripts stored in
 *    the SOC "Third-Party Scripts" module and to the legacy ACF option fields
 *    (`for_script_header`, `for_script_footer`, `script`, `offers_script`).
 *  - Diagnostics: render-blocking `<script src>` / `document.write` detection,
 *    preconnect hints for immediately-loaded hosts, a periodic availability
 *    check of every external script host with optional e-mail alerts, and an
 *    admin-only `?se-safe-mode=1` preview with every third-party script off.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Theme_Component;
use App\Components\SOC\Support\SOC_Logger;

/**
 * Class Script_Manager
 */
class Script_Manager implements Theme_Component {

	const OPTION_SCRIPTS      = 'shopperexpress_third_party_scripts';
	const OPTION_LEGACY_MODES = 'shopperexpress_third_party_legacy_modes';
	const OPTION_SETTINGS     = 'shopperexpress_third_party_settings';
	const OPTION_HEALTH       = 'shopperexpress_third_party_health';

	const CRON_HOOK     = 'shopperexpress_third_party_health_check';
	const CRON_SCHEDULE = 'shopperexpress_every_15_minutes';

	const MODE_NORMAL      = 'normal';
	const MODE_DELAYED     = 'delayed';
	const MODE_INTERACTION = 'interaction';
	const MODE_OFF         = 'off';

	const SAFE_MODE_PARAM = 'se-safe-mode';

	/**
	 * A host answering slower than this (server-side probe) is reported as "slow".
	 */
	const SLOW_MS = 3000;

	/**
	 * Most preconnect hints worth emitting — every extra one costs a socket.
	 */
	const MAX_PRECONNECT = 4;

	/**
	 * Legacy ACF option fields that print raw third-party markup.
	 *
	 * @var array<string, array{label: string, placement: string, scope: string, options_page: string, acf_key: string}>
	 */
	const LEGACY_FIELDS = array(
		'for_script_header' => array(
			'label'        => 'Theme Options → For script (header)',
			'placement'    => 'head',
			'scope'        => 'all',
			'options_page' => 'acf-options-theme-options',
			'acf_key'      => 'field_608facac26e46',
		),
		'for_script_footer' => array(
			'label'        => 'Theme Options → For script (footer)',
			'placement'    => 'footer',
			'scope'        => 'all',
			'options_page' => 'acf-options-theme-options',
			'acf_key'      => 'field_608faccc26e47',
		),
		'script'            => array(
			'label'        => 'Listings Options → Script (vehicle pages)',
			'placement'    => 'footer',
			'scope'        => 'vehicles',
			'options_page' => 'listings',
			'acf_key'      => 'field_653adcf9d4f91',
		),
		'offers_script'     => array(
			'label'        => 'Offers Options → Script (offer pages)',
			'placement'    => 'footer',
			'scope'        => 'offers',
			'options_page' => 'special-offers',
			'acf_key'      => 'field_65415d2989825',
		),
	);

	/**
	 * Per-request memo for analyze() — the same field is analysed for hints and output.
	 *
	 * @var array<string, array>
	 */
	private static array $analysis_memo = array();

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- 15 minutes, intentionally.
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedule' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_check' ) );
		add_action( 'init', array( $this, 'sync_cron' ) );

		if ( is_admin() ) {
			return;
		}

		// Priority 0: before any enqueued script and before the legacy header field (priority 10).
		add_action( 'wp_head', array( $this, 'print_bootstrap' ), 0 );
		add_action( 'wp_head', array( $this, 'print_head_scripts' ), 11 );
		add_action( 'wp_footer', array( $this, 'print_footer_scripts' ), 100 );
		add_filter( 'wp_resource_hints', array( $this, 'resource_hints' ), 10, 2 );
	}

	// ─── Settings & storage ──────────────────────────────────────────────────

	/**
	 * Allowed loading modes with their admin labels.
	 *
	 * @return array<string, string>
	 */
	public static function modes(): array {
		return array(
			self::MODE_NORMAL      => __( 'Normal (as pasted)', 'shopperexpress' ),
			self::MODE_DELAYED     => __( 'Delayed (after page is ready)', 'shopperexpress' ),
			self::MODE_INTERACTION => __( 'On first interaction', 'shopperexpress' ),
			self::MODE_OFF         => __( 'Off', 'shopperexpress' ),
		);
	}

	/**
	 * Allowed page scopes with their admin labels.
	 *
	 * @return array<string, string>
	 */
	public static function scopes(): array {
		return array(
			'all'      => __( 'All pages', 'shopperexpress' ),
			'vehicles' => __( 'Vehicle pages (VDP)', 'shopperexpress' ),
			'offers'   => __( 'Offer pages', 'shopperexpress' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array{reveal_timeout: int, alerts: bool, alert_email: string}
	 */
	public static function default_settings(): array {
		return array(
			'reveal_timeout' => 4,
			'alerts'         => false,
			'alert_email'    => '',
		);
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @return array{reveal_timeout: int, alerts: bool, alert_email: string}
	 */
	public static function get_settings(): array {
		$stored = get_option( self::OPTION_SETTINGS, array() );

		return self::sanitize_settings( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Normalize a settings array.
	 *
	 * @param array $raw Raw settings.
	 * @return array{reveal_timeout: int, alerts: bool, alert_email: string}
	 */
	public static function sanitize_settings( array $raw ): array {
		$settings = array_merge( self::default_settings(), $raw );
		$email    = sanitize_email( (string) $settings['alert_email'] );

		return array(
			'reveal_timeout' => max( 0, min( 30, (int) $settings['reveal_timeout'] ) ),
			'alerts'         => (bool) $settings['alerts'],
			'alert_email'    => is_email( $email ) ? $email : '',
		);
	}

	/**
	 * Persist settings.
	 *
	 * @param array $raw Raw settings (merged over the current ones).
	 * @return array Saved settings.
	 */
	public static function save_settings( array $raw ): array {
		$settings = self::sanitize_settings( array_merge( self::get_settings(), $raw ) );
		update_option( self::OPTION_SETTINGS, $settings, true );

		return $settings;
	}

	/**
	 * Default shape of a managed script.
	 *
	 * @return array{name: string, code: string, enabled: bool, placement: string, mode: string, scope: string}
	 */
	public static function default_script(): array {
		return array(
			'name'      => '',
			'code'      => '',
			'enabled'   => true,
			'placement' => 'footer',
			'mode'      => self::MODE_DELAYED,
			'scope'     => 'all',
		);
	}

	/**
	 * Normalize a managed script. `code` is admin-supplied raw HTML and is kept
	 * verbatim — callers must check `unfiltered_html` before saving it.
	 *
	 * @param array $raw Raw input.
	 * @return array{name: string, code: string, enabled: bool, placement: string, mode: string, scope: string}
	 */
	public static function sanitize_script( array $raw ): array {
		$script = array_merge( self::default_script(), $raw );

		return array(
			'name'      => sanitize_text_field( (string) $script['name'] ),
			'code'      => trim( (string) $script['code'] ),
			'enabled'   => (bool) $script['enabled'],
			'placement' => 'head' === $script['placement'] ? 'head' : 'footer',
			'mode'      => array_key_exists( $script['mode'], self::modes() ) && self::MODE_OFF !== $script['mode'] ? $script['mode'] : self::MODE_DELAYED,
			'scope'     => array_key_exists( $script['scope'], self::scopes() ) ? $script['scope'] : 'all',
		);
	}

	/**
	 * All managed scripts, keyed by id, in display/output order.
	 *
	 * @return array<string, array>
	 */
	public static function get_scripts(): array {
		$stored = get_option( self::OPTION_SCRIPTS, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$scripts = array();
		foreach ( $stored as $id => $script ) {
			if ( is_array( $script ) ) {
				$scripts[ (string) $id ] = self::sanitize_script( $script );
			}
		}

		return $scripts;
	}

	/**
	 * Persist the full managed-script list.
	 *
	 * @param array<string, array> $scripts Scripts keyed by id.
	 * @return void
	 */
	public static function put_scripts( array $scripts ): void {
		update_option( self::OPTION_SCRIPTS, $scripts, true );
		self::$analysis_memo = array();
	}

	/**
	 * Loading mode of a legacy ACF field (defaults to normal = unchanged behaviour).
	 *
	 * @param string $field Field name from LEGACY_FIELDS.
	 * @return string
	 */
	public static function get_legacy_mode( string $field ): string {
		$modes = get_option( self::OPTION_LEGACY_MODES, array() );
		$mode  = is_array( $modes ) ? ( $modes[ $field ] ?? self::MODE_NORMAL ) : self::MODE_NORMAL;

		return array_key_exists( $mode, self::modes() ) ? $mode : self::MODE_NORMAL;
	}

	/**
	 * Set the loading mode of a legacy ACF field.
	 *
	 * @param string $field Field name from LEGACY_FIELDS.
	 * @param string $mode  One of the MODE_* constants.
	 * @return bool False for an unknown field or mode.
	 */
	public static function set_legacy_mode( string $field, string $mode ): bool {
		if ( ! isset( self::LEGACY_FIELDS[ $field ] ) || ! array_key_exists( $mode, self::modes() ) ) {
			return false;
		}

		$modes           = get_option( self::OPTION_LEGACY_MODES, array() );
		$modes           = is_array( $modes ) ? $modes : array();
		$modes[ $field ] = $mode;
		update_option( self::OPTION_LEGACY_MODES, $modes, true );

		return true;
	}

	/**
	 * Raw (unprocessed) markup stored in a legacy ACF field.
	 *
	 * @param string $field Field name from LEGACY_FIELDS.
	 * @return string
	 */
	public static function get_legacy_code( string $field ): string {
		if ( ! function_exists( 'get_field' ) ) {
			return '';
		}

		return trim( (string) get_field( $field, 'options', false ) );
	}

	// ─── Front-end output ────────────────────────────────────────────────────

	/**
	 * Whether the current request is an admin's "all third-party scripts off" preview.
	 *
	 * @return bool
	 */
	public static function is_safe_mode(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview flag.
		return isset( $_GET[ self::SAFE_MODE_PARAM ] ) && is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Whether a scope applies to the current page.
	 *
	 * @param string $scope all|vehicles|offers.
	 * @return bool
	 */
	public static function matches_scope( string $scope ): bool {
		switch ( $scope ) {
			case 'vehicles':
				return is_singular( array( 'listings', 'used-listings' ) );
			case 'offers':
				return is_singular( 'offers' );
			default:
				return true;
		}
	}

	/**
	 * Wrap a block of third-party markup according to its loading mode.
	 *
	 * Delayed / interaction blocks become inert `<template>` elements that the
	 * bootstrap loader (print_bootstrap()) re-creates node by node later on.
	 *
	 * @param string $html  Markup, already shortcode-expanded.
	 * @param string $mode  One of the MODE_* constants.
	 * @param string $label Human label, used in HTML comments and console messages.
	 * @return string
	 */
	public static function render_block( string $html, string $mode, string $label ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		if ( self::is_safe_mode() ) {
			return "\n<!-- se-scripts: \"" . esc_html( $label ) . "\" skipped (safe mode) -->\n";
		}

		if ( self::MODE_OFF === $mode ) {
			return "\n<!-- se-scripts: \"" . esc_html( $label ) . "\" disabled in Operation Center -->\n";
		}

		if ( self::MODE_DELAYED === $mode || self::MODE_INTERACTION === $mode ) {
			return sprintf(
				"\n<template data-se-defer=\"%s\" data-se-label=\"%s\">%s</template>\n",
				esc_attr( $mode ),
				esc_attr( $label ),
				$html
			);
		}

		return $html;
	}

	/**
	 * Output wrapper for a legacy ACF field. Call sites keep their own
	 * do_shortcode()/formatting and pass the result in here.
	 *
	 * @param string $field Field name from LEGACY_FIELDS.
	 * @param string $html  Processed field markup.
	 * @return string
	 */
	public static function legacy_output( string $field, string $html ): string {
		$label = self::LEGACY_FIELDS[ $field ]['label'] ?? $field;

		return self::render_block( $html, self::get_legacy_mode( $field ), $label );
	}

	/**
	 * Print managed scripts placed in `<head>`.
	 *
	 * @return void
	 */
	public function print_head_scripts(): void {
		$this->print_managed( 'head' );
	}

	/**
	 * Print managed scripts placed before `</body>`.
	 *
	 * @return void
	 */
	public function print_footer_scripts(): void {
		$this->print_managed( 'footer' );
	}

	/**
	 * Print enabled managed scripts for one placement.
	 *
	 * @param string $placement head|footer.
	 * @return void
	 */
	private function print_managed( string $placement ): void {
		foreach ( self::get_scripts() as $id => $script ) {
			if ( ! $script['enabled'] || $placement !== $script['placement'] || ! self::matches_scope( $script['scope'] ) ) {
				continue;
			}

			$label = '' !== $script['name'] ? $script['name'] : $id;

			echo self::render_block( do_shortcode( $script['code'] ), $script['mode'], $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-defined raw third-party markup.
		}
	}

	/**
	 * Inline bootstrap: page-ready fallback + deferred-script loader.
	 *
	 * Inline (not part of app.js) on purpose: it has to work even when a
	 * render-blocking third-party script keeps the deferred theme bundle from
	 * ever running.
	 *
	 * @return void
	 */
	public function print_bootstrap(): void {
		$settings = self::get_settings();
		$config   = array(
			'revealAfter' => $settings['reveal_timeout'] * 1000,
			'scriptWait'  => 8000,
		);

		$js = <<<'JS'
(function (w, d, cfg) {
	'use strict';
	var ready = false, queue = [];

	function markReady() {
		if (ready) { return; }
		if (!d.body) { setTimeout(markReady, 200); return; }
		ready = true;
		d.body.classList.add('page-loaded');
		var cbs = queue; queue = [];
		for (var i = 0; i < cbs.length; i++) {
			try { cbs[i](); } catch (e) { if (w.console) { console.error(e); } }
		}
	}

	w.sePageReady = function (cb) { if (ready) { cb(); } else { queue.push(cb); } };
	w.addEventListener('load', markReady);
	if (cfg.revealAfter > 0) { setTimeout(markReady, cfg.revealAfter); }

	function domReady(cb) {
		if (d.readyState !== 'loading') { cb(); } else { d.addEventListener('DOMContentLoaded', cb); }
	}

	var HEAD_TAGS = { LINK: 1, META: 1, STYLE: 1, BASE: 1, TITLE: 1 };

	function cloneScript(old) {
		var s = d.createElement('script');
		for (var i = 0; i < old.attributes.length; i++) {
			s.setAttribute(old.attributes[i].name, old.attributes[i].value);
		}
		if (!old.hasAttribute('src')) { s.text = old.textContent; }
		return s;
	}

	function activate(tpl) {
		if (tpl.getAttribute('data-se-done')) { return; }
		tpl.setAttribute('data-se-done', '1');

		var label = tpl.getAttribute('data-se-label') || '';
		var inBody = d.body && d.body.contains(tpl);
		var nodes = Array.prototype.slice.call(tpl.content.childNodes);

		function place(node) {
			if (HEAD_TAGS[node.nodeName] || !inBody) {
				(HEAD_TAGS[node.nodeName] ? d.head : d.body).appendChild(node);
			} else {
				tpl.parentNode.insertBefore(node, tpl);
			}
		}

		(function next() {
			var node = nodes.shift();
			if (!node) { return; }

			if (node.nodeType !== 1) {
				next();
				return;
			}

			if (node.nodeName === 'SCRIPT') {
				var s = cloneScript(node);
				if (!node.hasAttribute('src')) { place(s); next(); return; }

				// External script: keep the pasted order (an inline init snippet
				// after it usually needs it), but never wait on a dead server for long.
				var done = false;
				var go = function () { if (!done) { done = true; clearTimeout(timer); next(); } };
				var timer = setTimeout(function () {
					if (w.console) { console.warn('[se-scripts] "' + label + '" still loading after ' + cfg.scriptWait + 'ms, continuing:', s.src); }
					go();
				}, cfg.scriptWait);
				s.async = false;
				s.onload = go;
				s.onerror = function () {
					if (w.console) { console.warn('[se-scripts] "' + label + '" failed to load:', s.src); }
					go();
				};
				place(s);
				return;
			}

			var el = d.importNode(node, true);
			var inner = el.querySelectorAll ? el.querySelectorAll('script') : [];
			for (var i = 0; i < inner.length; i++) {
				inner[i].parentNode.replaceChild(cloneScript(inner[i]), inner[i]);
			}
			place(el);
			next();
		}());
	}

	function run(mode) {
		var list = d.querySelectorAll('template[data-se-defer="' + mode + '"]');
		for (var i = 0; i < list.length; i++) { activate(list[i]); }
	}

	w.sePageReady(function () {
		domReady(function () {
			var idle = w.requestIdleCallback || function (cb) { return setTimeout(cb, 1); };
			idle(function () { run('delayed'); }, { timeout: 2000 });
		});
	});

	var events = ['pointerdown', 'keydown', 'touchstart', 'scroll', 'wheel', 'mousemove'];
	var opts = { passive: true, capture: true };
	function onInteract() {
		for (var i = 0; i < events.length; i++) { w.removeEventListener(events[i], onInteract, opts); }
		domReady(function () { run('interaction'); });
	}
	for (var j = 0; j < events.length; j++) { w.addEventListener(events[j], onInteract, opts); }

	w.seScripts = { run: run };
}(window, document, __SE_CONFIG__));
JS;

		$js = str_replace( '__SE_CONFIG__', (string) wp_json_encode( $config ), $js );

		wp_print_inline_script_tag( $js, array( 'id' => 'se-scripts-bootstrap' ) );
	}

	/**
	 * Add preconnect hints for hosts of immediately-loaded third-party scripts.
	 *
	 * Delayed / interaction scripts are skipped: browsers drop an unused
	 * preconnect after ~10 s, so it would only waste a socket.
	 *
	 * @param array  $urls          URLs to print for the relation type.
	 * @param string $relation_type Relation type.
	 * @return array
	 */
	public function resource_hints( $urls, $relation_type ) {
		if ( 'preconnect' !== $relation_type || self::is_safe_mode() ) {
			return $urls;
		}

		$own_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$origins  = array();

		foreach ( self::active_blocks() as $block ) {
			if ( self::MODE_NORMAL !== $block['mode'] ) {
				continue;
			}

			foreach ( $block['analysis']['sources'] as $src ) {
				$parts = wp_parse_url( $src );
				if ( empty( $parts['host'] ) || $parts['host'] === $own_host ) {
					continue;
				}
				$origins[ $parts['scheme'] . '://' . $parts['host'] ] = true;
			}
		}

		foreach ( array_slice( array_keys( $origins ), 0, self::MAX_PRECONNECT ) as $origin ) {
			$urls[] = $origin;
		}

		return $urls;
	}

	// ─── Analysis ────────────────────────────────────────────────────────────

	/**
	 * Find external sources and risky patterns in a block of third-party markup.
	 *
	 * @param string $html Raw markup.
	 * @return array{sources: string[], blocking: string[], document_write: bool}
	 */
	public static function analyze( string $html ): array {
		$key = md5( $html );
		if ( isset( self::$analysis_memo[ $key ] ) ) {
			return self::$analysis_memo[ $key ];
		}

		$sources  = array();
		$blocking = array();

		if ( preg_match_all( '#<(script|iframe)\b([^>]*)>#i', $html, $tags, PREG_SET_ORDER ) ) {
			foreach ( $tags as $tag ) {
				$attrs = $tag[2];

				if ( ! preg_match( '#\bsrc\s*=\s*(["\']?)([^"\'\s>]+)\1#i', $attrs, $src ) ) {
					continue;
				}

				$url = self::normalize_url( $src[2] );
				if ( '' === $url ) {
					continue;
				}

				$sources[] = $url;

				if ( 'script' !== strtolower( $tag[1] ) ) {
					continue;
				}

				// Drop attribute values so "…/defer.js" doesn't read as a defer attribute.
				$bare = preg_replace( '#=\s*(["\']).*?\1#s', '', $attrs );
				if ( preg_match( '#\b(async|defer)\b#i', (string) $bare ) || preg_match( '#\btype\s*=\s*["\']?module#i', $attrs ) ) {
					continue;
				}

				$blocking[] = $url;
			}
		}

		$result = array(
			'sources'        => array_values( array_unique( $sources ) ),
			'blocking'       => array_values( array_unique( $blocking ) ),
			'document_write' => (bool) preg_match( '#document\s*\.\s*write#i', $html ),
		);

		self::$analysis_memo[ $key ] = $result;

		return $result;
	}

	/**
	 * Absolute http(s) URL, or '' for relative/shortcode/data URLs.
	 *
	 * @param string $url Raw src value.
	 * @return string
	 */
	private static function normalize_url( string $url ): string {
		$url = html_entity_decode( trim( $url ), ENT_QUOTES );

		if ( str_starts_with( $url, '//' ) ) {
			$url = 'https:' . $url;
		}

		if ( false !== strpos( $url, '[' ) || ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
			return '';
		}

		return esc_url_raw( $url );
	}

	/**
	 * Every block of third-party markup that is not switched off, with its analysis.
	 *
	 * @param bool $current_page_only Only blocks whose scope matches the current request.
	 * @return array<int, array{label: string, mode: string, analysis: array}>
	 */
	public static function active_blocks( bool $current_page_only = true ): array {
		$blocks = array();

		foreach ( self::LEGACY_FIELDS as $field => $meta ) {
			$mode = self::get_legacy_mode( $field );
			if ( self::MODE_OFF === $mode || ( $current_page_only && ! self::matches_scope( $meta['scope'] ) ) ) {
				continue;
			}

			$code = self::get_legacy_code( $field );
			if ( '' === $code ) {
				continue;
			}

			$blocks[] = array(
				'label'    => $meta['label'],
				'mode'     => $mode,
				'analysis' => self::analyze( $code ),
			);
		}

		foreach ( self::get_scripts() as $id => $script ) {
			if ( ! $script['enabled'] || ( $current_page_only && ! self::matches_scope( $script['scope'] ) ) ) {
				continue;
			}

			$blocks[] = array(
				'label'    => '' !== $script['name'] ? $script['name'] : $id,
				'mode'     => $script['mode'],
				'analysis' => self::analyze( $script['code'] ),
			);
		}

		return $blocks;
	}

	// ─── Availability monitoring ─────────────────────────────────────────────

	/**
	 * Register the 15-minute cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_cron_schedule( $schedules ) {
		$schedules[ self::CRON_SCHEDULE ] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Every 15 minutes (third-party script check)',
		);

		return $schedules;
	}

	/**
	 * Keep the check scheduled only while e-mail alerts are on.
	 *
	 * @return void
	 */
	public function sync_cron(): void {
		$alerts    = self::get_settings()['alerts'];
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( $alerts && ! $scheduled ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK );
		} elseif ( ! $alerts && $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function run_scheduled_check(): void {
		self::run_health_check();
	}

	/**
	 * Last stored check: `checked_at` (unix) and `results` keyed by URL.
	 *
	 * @return array{checked_at: int, results: array<string, array>}
	 */
	public static function get_health(): array {
		$stored = get_option( self::OPTION_HEALTH, array() );

		return array(
			'checked_at' => (int) ( $stored['checked_at'] ?? 0 ),
			'results'    => is_array( $stored['results'] ?? null ) ? $stored['results'] : array(),
		);
	}

	/**
	 * Every external script/iframe URL across all non-disabled blocks (all scopes).
	 *
	 * @return array<string, string[]> URL => labels of the blocks using it.
	 */
	public static function monitored_sources(): array {
		$sources = array();

		foreach ( self::active_blocks( false ) as $block ) {
			foreach ( $block['analysis']['sources'] as $url ) {
				$sources[ $url ][] = $block['label'];
			}
		}

		return $sources;
	}

	/**
	 * Probe every monitored URL, store the result, and e-mail on state changes
	 * (when alerts are on). Used by the cron job, the SOC "Check now" button
	 * and the API Health panel, so all three share one state history.
	 *
	 * @param int $timeout Per-request timeout, seconds.
	 * @return array<string, array> Results keyed by URL.
	 */
	public static function run_health_check( int $timeout = 5 ): array {
		$previous = self::get_health()['results'];
		$results  = array();
		$changes  = array();

		foreach ( self::monitored_sources() as $url => $labels ) {
			$result          = self::probe( $url, $timeout );
			$result['label'] = implode( ', ', array_unique( $labels ) );

			$was             = $previous[ $url ]['state'] ?? null;
			$result['since'] = ( $was === $result['state'] && ! empty( $previous[ $url ]['since'] ) ) ? (int) $previous[ $url ]['since'] : time();

			if ( null !== $was && $was !== $result['state'] && ( 'ok' === $was || 'ok' === $result['state'] ) ) {
				$changes[] = $result;
			} elseif ( null === $was && 'ok' !== $result['state'] ) {
				$changes[] = $result;
			}

			if ( 'ok' !== $result['state'] ) {
				SOC_Logger::write( 'api', 'Third-party script ' . $result['state'] . ': ' . $url . ' (' . $result['label'] . ')' . ( $result['error'] ? ' — ' . $result['error'] : '' ) );
			}

			$results[ $url ] = $result;
		}

		update_option(
			self::OPTION_HEALTH,
			array(
				'checked_at' => time(),
				'results'    => $results,
			),
			false
		);

		if ( $changes ) {
			self::notify( $changes );
		}

		return $results;
	}

	/**
	 * Probe one URL from the server.
	 *
	 * @param string $url     Script URL.
	 * @param int    $timeout Seconds.
	 * @return array{url: string, host: string, code: int, ms: float, state: string, error: string, checked_at: int}
	 */
	private static function probe( string $url, int $timeout ): array {
		$start    = microtime( true );
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => $timeout,
				'redirection'         => 3,
				'limit_response_size' => 65536,
				'user-agent'          => 'Mozilla/5.0 (compatible; ShopperExpress-ScriptCheck/1.0)',
			)
		);
		$ms       = round( ( microtime( true ) - $start ) * 1000, 1 );

		$result = array(
			'url'        => $url,
			'host'       => (string) wp_parse_url( $url, PHP_URL_HOST ),
			'code'       => 0,
			'ms'         => $ms,
			'state'      => 'ok',
			'error'      => '',
			'checked_at' => time(),
		);

		if ( is_wp_error( $response ) ) {
			$result['state'] = 'down';
			$result['error'] = $response->get_error_message();
			return $result;
		}

		$result['code'] = (int) wp_remote_retrieve_response_code( $response );

		if ( $result['code'] < 200 || $result['code'] >= 400 ) {
			$result['state'] = 'down';
			$result['error'] = 'HTTP ' . $result['code'];
		} elseif ( $ms > self::SLOW_MS ) {
			$result['state'] = 'slow';
			$result['error'] = sprintf( 'Answered in %d ms (slower than %d ms)', $ms, self::SLOW_MS );
		}

		return $result;
	}

	/**
	 * E-mail the admin about hosts that went down/slow or recovered.
	 *
	 * @param array<int, array> $changes Results whose state changed.
	 * @return void
	 */
	private static function notify( array $changes ): void {
		$settings = self::get_settings();
		if ( ! $settings['alerts'] ) {
			return;
		}

		$to = $settings['alert_email'] ? $settings['alert_email'] : (string) get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}

		$lines = array();
		foreach ( $changes as $change ) {
			$lines[] = sprintf(
				'- [%s] %s (%s)%s',
				strtoupper( $change['state'] ),
				$change['url'],
				$change['label'],
				$change['error'] ? ' — ' . $change['error'] : ''
			);
		}

		$body = sprintf(
			"Third-party script status changed on %s:\n\n%s\n\nA down or slow script delays every page it is on. Switch it to \"Delayed\", \"On first interaction\" or \"Off\" here:\n%s\n",
			home_url(),
			implode( "\n", $lines ),
			admin_url( 'admin.php?page=soc-third-party-scripts' )
		);

		wp_mail(
			$to,
			sprintf( '[%s] Third-party script status changed', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			$body
		);
	}
}
