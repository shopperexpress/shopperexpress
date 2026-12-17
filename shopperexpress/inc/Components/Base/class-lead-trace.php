<?php
/**
 * Lead Trace
 *
 * Follows every lead from the form submission to the final delivery, so a lead that
 * gets lost on the way still has a row in the Lead Log that says where and why.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Theme_Component;

/**
 * Class Lead_Trace
 *
 * WP Forms hands a lead to the theme through an HTTP request the site makes to itself
 * (Webhooks addon → admin-ajax.php?action=adf). Anything in between — the host's bot
 * protection, Cloudflare, HTTP auth, a redirect — can drop that request before WordPress
 * sees it, and may even answer "200 OK" in its place, so
 * the log row is opened here, on the sending side, and each later step adds an event.
 *
 * It only watches. An error in here goes to the PHP log and never gets in the way of a lead.
 */
class Lead_Trace implements Theme_Component {

	/**
	 * Current schema version of the events table. Bump this when columns change.
	 */
	const TABLE_VERSION = 1;

	/**
	 * Request header that ties a webhook request to its log row on the receiving side.
	 */
	const HEADER = 'X-Shopperexpress-Lead';

	/**
	 * Key the per-submission ID travels under inside the WP Forms form data.
	 */
	const FORM_DATA_KEY = 'wps_lead_uid';

	/**
	 * Minutes after which a lead that is still pending is considered stuck.
	 */
	const STUCK_AFTER = 15;

	/**
	 * How many days back "Find lost leads" looks.
	 */
	const LOOKBACK_DAYS = 180;

	/**
	 * Column lengths — $wpdb rejects the whole row when a value is too long.
	 */
	const LIMITS = array(
		'site_name'       => 255,
		'form_name'       => 255,
		'form_id'         => 100,
		'lead_source'     => 500,
		'first_name'      => 100,
		'last_name'       => 100,
		'email'           => 255,
		'phone'           => 50,
		'delivery_method' => 20,
		'api_endpoint'    => 500,
		'email_to'        => 500,
		'response_body'   => 15000,
		'error_message'   => 2000,
	);

	/**
	 * The webhook request currently in flight: log row ID and the ID of its "sending" event.
	 *
	 * @var array{lead_id: int, event_id: int}|null
	 */
	private static $in_flight = null;

	/**
	 * Register component hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'after_setup_theme', array( $this, 'maybe_create_table' ) );

		add_filter( 'wpforms_process_before_form_data', array( $this, 'tag_submission' ), 99 );
		// Before the Webhooks addon (priority 10) queues its tasks.
		add_action( 'wpforms_process_complete', array( $this, 'on_form_submitted' ), 5, 4 );
		add_filter( 'wpforms_webhooks_process_delivery_request_options', array( $this, 'on_webhook_sending' ), 20, 5 );
		add_action( 'wpforms_webhooks_process_delivery_after', array( $this, 'on_webhook_response' ), 10, 2 );
	}

	/**
	 * Create the lead events table if it does not exist yet.
	 *
	 * @return void
	 */
	public function maybe_create_table(): void {
		global $wpdb;

		if ( (int) get_option( 'adf_lead_events_table_version', 0 ) >= self::TABLE_VERSION ) {
			return;
		}

		$table           = self::events_table();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			lead_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			stage varchar(20) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'info',
			message text NOT NULL,
			detail text NOT NULL,
			PRIMARY KEY  (id),
			KEY lead_id (lead_id)
		) {$charset_collate};"
		);

		update_option( 'adf_lead_events_table_version', self::TABLE_VERSION );
	}

	// -------------------------------------------------------------------------
	// WP Forms side: submission → webhook request → response
	// -------------------------------------------------------------------------

	/**
	 * Give the submission an ID that survives into the addon's async task.
	 *
	 * The entry ID can't do that job: it is 0 for forms that don't store entries.
	 *
	 * @param array $form_data Form data and settings.
	 * @return array
	 */
	public function tag_submission( $form_data ) {
		if ( is_array( $form_data ) ) {
			$form_data[ self::FORM_DATA_KEY ] = wp_generate_password( 32, false );
		}

		return $form_data;
	}

	/**
	 * Open a log row for every webhook this submission is about to trigger.
	 *
	 * @param array $fields    Submitted fields.
	 * @param array $entry     Raw submission (unused).
	 * @param array $form_data Form data and settings.
	 * @param int   $entry_id  Saved entry ID, 0 when the form stores no entries.
	 * @return void
	 */
	public function on_form_submitted( $fields, $entry, $form_data, $entry_id ): void {
		self::safely( fn() => $this->trace_submission( (array) $fields, (array) $form_data, (int) $entry_id ) );
	}

	/**
	 * Body of on_form_submitted().
	 *
	 * @param array $fields    Submitted fields.
	 * @param array $form_data Form data and settings.
	 * @param int   $entry_id  Saved entry ID.
	 * @return void
	 */
	private function trace_submission( array $fields, array $form_data, int $entry_id ): void {
		$settings = (array) ( $form_data['settings'] ?? array() );
		$webhooks = wp_validate_boolean( $settings['webhooks_enable'] ?? false ) ? (array) ( $settings['webhooks'] ?? array() ) : array();
		$matched  = array_filter( $webhooks, static fn( $webhook ) => self::passes_conditions( (array) $webhook, $fields, $form_data ) );

		if ( ! $matched ) {
			$reason  = $webhooks
				? 'Not sent: no webhook of this form matched its conditional logic.'
				: 'Not sent: this form has no active webhook (WP Forms → form settings → Webhooks).';
			$lead_id = self::open_from_submission( $fields, $form_data, $entry_id, 0 );

			self::event( $lead_id, 'webhook', 'info', $reason );
			self::update(
				$lead_id,
				array(
					'status'        => 'skipped',
					'error_message' => $reason,
				)
			);
			return;
		}

		foreach ( $matched as $webhook ) {
			$lead_id = self::open_from_submission( $fields, $form_data, $entry_id, absint( $webhook['id'] ?? 0 ) );

			self::event( $lead_id, 'webhook', 'info', sprintf( 'Queued: "%s".', sanitize_text_field( $webhook['name'] ?? '' ) ) );
		}
	}

	/**
	 * Record that the webhook request is leaving and attach the trace header to it.
	 *
	 * @param array $options      HTTP request arguments.
	 * @param array $webhook_data Webhook data.
	 * @param array $fields       Submitted fields.
	 * @param array $form_data    Form data and settings.
	 * @param int   $entry_id     Entry ID.
	 * @return array
	 */
	public function on_webhook_sending( $options, $webhook_data, $fields = array(), $form_data = array(), $entry_id = 0 ) {
		return self::safely( fn() => $this->trace_request( (array) $options, (array) $webhook_data, (array) $fields, (array) $form_data, (int) $entry_id ), $options );
	}

	/**
	 * Body of on_webhook_sending().
	 *
	 * @param array $options      HTTP request arguments.
	 * @param array $webhook_data Webhook data.
	 * @param array $fields       Submitted fields.
	 * @param array $form_data    Form data and settings.
	 * @param int   $entry_id     Entry ID.
	 * @return array
	 */
	private function trace_request( array $options, array $webhook_data, array $fields, array $form_data, int $entry_id ): array {
		$webhook_id = absint( $webhook_data['id'] ?? 0 );
		$row        = self::find( $form_data, $entry_id, $webhook_id );

		// Resent from an entry that predates this log.
		if ( ! $row ) {
			$row = self::get( self::open_from_submission( $fields, $form_data, $entry_id, $webhook_id ) );
		}

		if ( ! $row ) {
			return $options;
		}

		$lead_id = (int) $row['id'];
		$url     = (string) ( $webhook_data['url'] ?? '' );
		$body    = $options['body'] ?? array();
		$body    = is_string( $body ) ? json_decode( $body, true ) : $body;
		$body    = is_array( $body ) ? $body : array();

		if ( self::is_own_adf_webhook( $url, $body ) ) {
			$options['headers'][ self::HEADER ] = $row['trace_token'];
		}

		// The query string is left out: it may carry keys.
		$target  = (string) strtok( $url, '?' );
		$changes = array(
			'status'        => 'pending',
			'error_message' => '',
			'api_endpoint'  => $target,
		);

		// The mapped body knows better than the field types which field is the name or phone.
		foreach ( array( 'first_name', 'last_name', 'email', 'phone' ) as $key ) {
			if ( ! empty( $body[ $key ] ) && is_scalar( $body[ $key ] ) ) {
				$changes[ $key ] = sanitize_text_field( (string) $body[ $key ] );
			}
		}

		self::update( $lead_id, $changes );

		self::$in_flight = array(
			'lead_id'  => $lead_id,
			'event_id' => self::event( $lead_id, 'webhook', 'info', sprintf( 'Sending %s %s', $options['method'] ?? 'POST', $target ) ),
		);

		return $options;
	}

	/**
	 * Record how the webhook request ended.
	 *
	 * @param array           $options  HTTP request arguments.
	 * @param \WP_Error|array $response Response.
	 * @return void
	 */
	public function on_webhook_response( $options, $response ): void {
		self::safely( fn() => $this->trace_response( (array) $options, $response ) );
	}

	/**
	 * Body of on_webhook_response().
	 *
	 * @param array           $options  HTTP request arguments.
	 * @param \WP_Error|array $response Response.
	 * @return void
	 */
	private function trace_response( array $options, $response ): void {
		if ( null === self::$in_flight ) {
			return;
		}

		$lead_id         = self::$in_flight['lead_id'];
		$sent_event      = self::$in_flight['event_id'];
		self::$in_flight = null;

		$result  = self::diagnose( $response );
		$is_own  = isset( $options['headers'][ self::HEADER ] );
		$arrived = $is_own && self::has_event_after( $lead_id, 'received', $sent_event );

		if ( $result['success'] && ( $arrived || ! $is_own ) ) {
			self::event( $lead_id, 'webhook', 'ok', sprintf( 'Answered HTTP %d.', $result['code'] ) );

			if ( ! $is_own ) {
				self::update(
					$lead_id,
					array(
						'status'        => 'success',
						'response_code' => $result['code'],
						'response_body' => $result['body'],
					)
				);
			}
			return;
		}

		if ( $result['success'] ) {
			// A challenge page can come with "200 OK"; WP Forms takes it for a delivery.
			$result['message'] = '' !== $result['blocker']
				? $result['blocker']
				: sprintf( 'HTTP %d, but the request never reached WordPress: something in front of it (bot protection, cache, firewall) answered instead.', $result['code'] );
		}

		$row = self::get( $lead_id );

		// The lead got through and was dealt with; only the answer to the webhook was lost.
		if ( $arrived && $row && 'pending' !== $row['status'] ) {
			self::event( $lead_id, 'webhook', 'warn', 'The lead arrived, but the webhook got a bad answer. ' . $result['message'], $result['detail'] );
			return;
		}

		self::event( $lead_id, 'webhook', 'fail', $result['message'], $result['detail'] );
		self::update(
			$lead_id,
			array(
				'status'        => 'failed',
				'response_code' => $result['code'],
				'response_body' => $result['body'],
				'error_message' => $result['message'],
			)
		);

		$row = self::get( $lead_id );
		if ( $row ) {
			wps_adf_notify_admin_failure( $row );
		}
	}

	// -------------------------------------------------------------------------
	// Receiving side
	// -------------------------------------------------------------------------

	/**
	 * Match the current request to the log row of the webhook that made it.
	 *
	 * @return int Log row ID, 0 when the request carries no (valid) trace header.
	 */
	public static function receive(): int {
		global $wpdb;

		$token = sanitize_key( wp_unslash( $_SERVER['HTTP_X_SHOPPEREXPRESS_LEAD'] ?? '' ) );

		if ( 32 !== strlen( $token ) ) {
			return 0;
		}

		$table   = self::log_table();
		$lead_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE trace_token = %s LIMIT 1", $token ) ); // phpcs:ignore WordPress.DB

		if ( $lead_id ) {
			self::event( $lead_id, 'received', 'ok', 'WordPress received the webhook.' );
		}

		return $lead_id;
	}

	// -------------------------------------------------------------------------
	// Log rows and events
	// -------------------------------------------------------------------------

	/**
	 * Insert a pending log row.
	 *
	 * @param array $row Column => value map; missing columns get defaults.
	 * @return int Row ID, 0 on failure.
	 */
	public static function open( array $row ): int {
		global $wpdb;

		$row = array_merge(
			array(
				'submitted_at'    => current_time( 'mysql' ),
				'site_name'       => sanitize_text_field( get_option( 'adf_site_name', get_bloginfo( 'name' ) ) ),
				'delivery_method' => 'webhook',
				'status'          => 'pending',
				'response_body'   => '',
				'error_message'   => '',
				'adfxml_payload'  => '',
			),
			$row
		);

		return $wpdb->insert( self::log_table(), self::fit( $row ) ) ? (int) $wpdb->insert_id : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Update a log row.
	 *
	 * @param int   $lead_id Row ID.
	 * @param array $changes Column => value map.
	 * @return void
	 */
	public static function update( int $lead_id, array $changes ): void {
		global $wpdb;

		if ( $lead_id && $changes ) {
			$wpdb->update( self::log_table(), self::fit( $changes ), array( 'id' => $lead_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Add a step to the lead's path.
	 *
	 * @param int    $lead_id Log row ID; nothing is written for 0.
	 * @param string $stage   form|webhook|received|api|email.
	 * @param string $status  ok|fail|warn|info.
	 * @param string $message What happened, in plain words.
	 * @param string $detail  Technical details (headers, start of the response).
	 * @param string $time    MySQL site time; now by default.
	 * @return int Event ID.
	 */
	public static function event( int $lead_id, string $stage, string $status, string $message, string $detail = '', string $time = '' ): int {
		global $wpdb;

		if ( ! $lead_id ) {
			return 0;
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::events_table(),
			array(
				'lead_id'    => $lead_id,
				'created_at' => '' !== $time ? $time : current_time( 'mysql' ),
				'stage'      => $stage,
				'status'     => $status,
				'message'    => self::clip( $message, 2000 ),
				'detail'     => self::clip( $detail, 4000 ),
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Events of several leads, oldest first.
	 *
	 * @param int[] $lead_ids Log row IDs.
	 * @return array<int, array<int, array<string, string>>> Events keyed by lead ID.
	 */
	public static function events_for( array $lead_ids ): array {
		global $wpdb;

		$lead_ids = array_filter( array_map( 'intval', $lead_ids ) );
		if ( ! $lead_ids ) {
			return array();
		}

		$table = self::events_table();
		$ids   = implode( ',', $lead_ids );
		$rows  = $wpdb->get_results( "SELECT lead_id, created_at, stage, status, message, detail FROM `{$table}` WHERE lead_id IN ({$ids}) ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB

		$grouped = array();
		foreach ( (array) $rows as $row ) {
			$grouped[ (int) $row['lead_id'] ][] = $row;
		}

		return $grouped;
	}

	/**
	 * Send a mail and tell why it failed.
	 *
	 * @param string|string[] $to      Recipient(s).
	 * @param string          $subject Subject.
	 * @param string          $body    Body.
	 * @param string[]        $headers Headers.
	 * @return string Error message, empty when the mail was handed over.
	 */
	public static function mail( $to, string $subject, string $body, array $headers ): string {
		$error  = '';
		$listen = static function ( $wp_error ) use ( &$error ) {
			$error = $wp_error->get_error_message();
		};

		add_action( 'wp_mail_failed', $listen );
		$sent = wp_mail( $to, $subject, $body, $headers );
		remove_action( 'wp_mail_failed', $listen );

		if ( $sent ) {
			return '';
		}

		return '' !== $error ? $error : 'wp_mail() returned false.';
	}

	/**
	 * Explain an HTTP response in plain words.
	 *
	 * @param \WP_Error|array $response Response from wp_remote_request().
	 * `blocker` is set when the answer is a known protection page, whatever its HTTP code.
	 *
	 * @return array{success: bool, code: int, message: string, blocker: string, detail: string, body: string}
	 */
	public static function diagnose( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'code'    => 0,
				'message' => 'No answer: ' . $response->get_error_message(),
				'blocker' => '',
				'detail'  => '',
				'body'    => '',
			);
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$body    = (string) wp_remote_retrieve_body( $response );
		$success = $code >= 200 && $code < 300;
		$header  = static function ( string $name ) use ( $response ): string {
			$value = wp_remote_retrieve_header( $response, $name );
			return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		};

		$ray     = $header( 'cf-ray' );
		$blocker = '';

		if ( preg_match( '/imunify360/i', $header( 'server' ) . $body ) || preg_match( '/<title>\s*One moment, please/i', $body ) ) {
			$blocker = "HTTP {$code}: blocked by the hosting's bot protection (Imunify360). Whitelist this server's own IP — on Cloudways: Server → Security Management → IP Address.";
		} elseif ( preg_match( '/malcare/i', $body ) ) {
			$blocker = "HTTP {$code}: blocked by the MalCare firewall / bot protection. Whitelist this server's own IP there.";
		} elseif ( '' !== $header( 'cf-mitigated' ) || preg_match( '/cf-error-details|_cf_chl_|Attention Required! \| Cloudflare|<title>Just a moment|^error code: 1\d{3}/i', $body ) ) {
			$blocker = "HTTP {$code}: blocked by Cloudflare bot/firewall protection. Allow this server's IP in Cloudflare (Security → IP Access Rules); look the Ray ID up in Security → Events.";
		}

		if ( $success ) {
			$message = '';
		} elseif ( '' !== $blocker ) {
			$message = $blocker;
		} elseif ( $code >= 520 && $code <= 527 && '' !== $ray ) {
			$message = "HTTP {$code}: Cloudflare could not get an answer from the web server.";
		} elseif ( $code >= 300 && $code < 400 ) {
			$message = "HTTP {$code}: redirected to " . strtok( $header( 'location' ), '?' ) . '. Redirects are not followed — use the final address.';
		} elseif ( 401 === $code ) {
			$message = 'HTTP 401: authorization required (password-protected site or a wrong key).';
		} elseif ( in_array( $code, array( 403, 406, 429, 503 ), true ) ) {
			$message = "HTTP {$code}: refused by bot protection, a firewall, a security plugin or a rate limit.";
			if ( '' !== $ray ) {
				$message .= ' The request went through Cloudflare — check Security → Events by Ray ID first.';
			}
		} elseif ( $code >= 500 ) {
			$message = "HTTP {$code}: the server crashed while handling the request. See the PHP error log.";
		} else {
			$message = "HTTP {$code}";
		}

		$detail = array();
		foreach ( array( 'server', 'cf-ray', 'cf-mitigated', 'location', 'content-type' ) as $name ) {
			if ( '' !== $header( $name ) ) {
				$detail[] = $name . ': ' . ( 'location' === $name ? strtok( $header( $name ), '?' ) : $header( $name ) );
			}
		}

		$excerpt = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $body ) ) );
		if ( '' !== $excerpt ) {
			$detail[] = '';
			$detail[] = self::clip( $excerpt, 400 );
		}

		return array(
			'success' => $success,
			'code'    => $code,
			'message' => $message,
			'blocker' => $blocker,
			'detail'  => implode( "\n", $detail ),
			'body'    => $body,
		);
	}

	/**
	 * Find WP Forms entries whose lead never made it and give each one a log row.
	 *
	 * Covers what happened before path tracking was installed. An entry counts as lost when
	 * the Webhooks addon itself marked its webhook as failed, or — as a blocked webhook may
	 * look successful to the addon — when the log, already in use by then, has no lead with
	 * the same email or phone around that time. Safe to run again: entries that already have a row are skipped.
	 *
	 * @return int Number of leads added to the log.
	 */
	public static function find_lost(): int {
		global $wpdb;

		if ( ! function_exists( 'wpforms_decode' ) || ! function_exists( 'wpforms' ) || ! wpforms()->obj( 'entry' ) ) {
			return 0;
		}

		$forms = self::forms_with_own_webhooks();
		if ( ! $forms ) {
			return 0;
		}

		$table    = self::log_table();
		$entries  = $wpdb->prefix . 'wpforms_entries';
		$meta     = $wpdb->prefix . 'wpforms_entry_meta';
		$form_ids = implode( ',', array_map( 'intval', array_keys( $forms ) ) );
		$since    = time() - self::LOOKBACK_DAYS * DAY_IN_SECONDS;

		// phpcs:disable WordPress.DB
		// An empty status is a normal completed entry; spam, trash, partial… have one.
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT entry_id, form_id, fields, date FROM `{$entries}`
				 WHERE form_id IN ({$form_ids}) AND status IN ( '', 'completed' ) AND date >= %s
				 ORDER BY entry_id DESC LIMIT 5000",
				gmdate( 'Y-m-d H:i:s', $since )
			),
			ARRAY_A
		);

		$marked = $wpdb->get_results(
			$wpdb->prepare( "SELECT entry_id, data FROM `{$meta}` WHERE type = 'webhooks_failed' AND date >= %s", gmdate( 'Y-m-d H:i:s', $since ) ),
			ARRAY_A
		);

		$logged = $wpdb->get_results(
			$wpdb->prepare( "SELECT entry_id, webhook_id, email, phone, submitted_at FROM `{$table}` WHERE submitted_at >= %s", wp_date( 'Y-m-d H:i:s', $since - DAY_IN_SECONDS ) ),
			ARRAY_A
		);
		// Before the log's first lead there is nothing to compare with.
		$log_start = (string) $wpdb->get_var( "SELECT MIN(submitted_at) FROM `{$table}`" );
		// phpcs:enable

		$failed = array();
		foreach ( (array) $marked as $row ) {
			$failed[ (int) $row['entry_id'] ] = array_map( 'intval', (array) json_decode( (string) $row['data'], true ) );
		}

		$has_row = array();
		$seen    = array();
		foreach ( (array) $logged as $row ) {
			$has_row[ $row['entry_id'] . '|' . $row['webhook_id'] ] = true;
			foreach ( self::contact_keys( $row ) as $key ) {
				$seen[ $key ][] = strtotime( $row['submitted_at'] );
			}
		}

		// Email-only delivery used to leave no log row, so a missing one proves nothing there.
		$was_logged = in_array( get_option( 'adf_delivery_method', 'email' ), array( 'api', 'both' ), true );
		$found      = 0;

		foreach ( (array) $items as $item ) {
			$entry_id = (int) $item['entry_id'];
			$fields   = json_decode( (string) $item['fields'], true );
			$fields   = is_array( $fields ) ? $fields : array();
			$form     = $forms[ (int) $item['form_id'] ];
			$time     = get_date_from_gmt( $item['date'] );
			$stamp    = strtotime( $time );
			$keys     = self::contact_keys( self::contact_from_fields( $fields ) );

			$delivered = false;
			foreach ( $keys as $key ) {
				foreach ( $seen[ $key ] ?? array() as $logged_at ) {
					// The webhook runs from a queue, so the old row may be somewhat younger than the entry.
					$delivered = $delivered || ( $logged_at >= $stamp - 5 * MINUTE_IN_SECONDS && $logged_at <= $stamp + DAY_IN_SECONDS );
				}
			}

			foreach ( $form['webhooks'] as $webhook ) {
				$webhook_id = absint( $webhook['id'] ?? 0 );

				if ( isset( $has_row[ $entry_id . '|' . $webhook_id ] ) ) {
					continue;
				}

				if ( in_array( $webhook_id, $failed[ $entry_id ] ?? array(), true ) ) {
					$reason = 'WP Forms marked this webhook as failed. The reason was not recorded: it happened before path tracking was installed.';
				} elseif ( $was_logged && '' !== $log_start && $time >= $log_start && $form['tracked'] && $keys && ! $delivered && self::passes_conditions( $webhook, $fields, $form['data'] ) ) {
					$reason = 'The entry is saved in WP Forms, but no delivery was ever logged for it: the webhook most likely never reached WordPress. Check the CRM before resending.';
				} else {
					continue;
				}

				$lead_id = self::open_from_submission( $fields, $form['data'], $entry_id, $webhook_id, $time );

				self::event( $lead_id, 'webhook', 'fail', $reason );
				self::update(
					$lead_id,
					array(
						'status'        => 'failed',
						'error_message' => $reason,
					)
				);
				++$found;
			}
		}

		return $found;
	}

	/**
	 * Whether a lead's webhook can be sent again from its WP Forms entry.
	 *
	 * Only failed ones: a pending webhook may still leave the queue and arrive twice.
	 *
	 * @param array $row Log row.
	 * @return bool
	 */
	public static function can_resend( array $row ): bool {
		return 'failed' === $row['status'] && '' === (string) $row['adfxml_payload'] && $row['entry_id'] && $row['webhook_id']
			&& class_exists( '\WPFormsWebhooks\Process' );
	}

	/**
	 * Send a lead's webhook again, right now, through the Webhooks addon.
	 *
	 * The addon's own "Resend Failed Webhooks" only knows webhooks it considers failed,
	 * which leaves out the ones answered "200 OK" by a protection page.
	 *
	 * @param array $row Log row.
	 * @return array{success: bool, message: string}
	 */
	public static function resend_webhook( array $row ): array {
		$fail = static fn( string $message ): array => array(
			'success' => false,
			'message' => $message,
		);

		if ( ! self::can_resend( $row ) ) {
			return $fail( 'This lead has no WP Forms entry to send again.' );
		}

		$entry = wpforms()->obj( 'entry' ) ? wpforms()->obj( 'entry' )->get( (int) $row['entry_id'], array( 'cap' => false ) ) : null;
		$form  = $entry ? get_post( (int) $entry->form_id ) : null;

		if ( ! $entry || ! $form ) {
			return $fail( 'The WP Forms entry or the form itself was deleted.' );
		}

		$form_data = wpforms_decode( $form->post_content );
		$webhook   = null;
		foreach ( (array) ( $form_data['settings']['webhooks'] ?? array() ) as $candidate ) {
			if ( absint( $candidate['id'] ?? 0 ) === (int) $row['webhook_id'] ) {
				$webhook = $candidate;
			}
		}

		if ( null === $webhook ) {
			return $fail( 'This webhook no longer exists in the form settings.' );
		}

		// The same task the addon queues on submission, executed without the queue.
		$meta_id = ( new \WPForms\Tasks\Meta() )->add(
			array(
				'action' => \WPFormsWebhooks\Process::ACTION,
				'data'   => array( $webhook, json_decode( (string) $entry->fields, true ), $form_data, (int) $entry->entry_id ),
			)
		);
		( new \WPFormsWebhooks\Process() )->delivery( $meta_id );

		$lead_id = (int) $row['id'];
		self::update( $lead_id, array( 'retry_count' => min( 255, (int) $row['retry_count'] + 1 ) ) );
		$row = self::get( $lead_id );

		if ( $row && 'success' === $row['status'] ) {
			return array(
				'success' => true,
				'message' => 'Webhook re-sent, lead delivered.',
			);
		}

		return $fail( 'Resend failed: ' . ( $row && '' !== $row['error_message'] ? $row['error_message'] : 'the webhook was not sent (is the entry marked as spam?).' ) );
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Run tracing code so that a bug in it can't stop the form or the webhook it watches.
	 *
	 * @param callable $work     Tracing code.
	 * @param mixed    $fallback Returned when it throws.
	 * @return mixed
	 */
	private static function safely( callable $work, $fallback = null ) {
		try {
			return $work();
		} catch ( \Throwable $e ) {
			error_log( '[Lead Trace] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return $fallback;
		}
	}

	/**
	 * Open a log row for a WP Forms submission.
	 *
	 * @param array  $fields     Submitted fields.
	 * @param array  $form_data  Form data and settings.
	 * @param int    $entry_id   Entry ID.
	 * @param int    $webhook_id Webhook ID within the form, 0 for none.
	 * @param string $time       When it was submitted (MySQL site time); now by default.
	 * @return int Log row ID.
	 */
	private static function open_from_submission( array $fields, array $form_data, int $entry_id, int $webhook_id, string $time = '' ): int {
		$uid     = (string) ( $form_data[ self::FORM_DATA_KEY ] ?? wp_generate_password( 32, false ) );
		$lead_id = self::open(
			array_merge(
				self::contact_from_fields( $fields ),
				array(
					'submitted_at' => '' !== $time ? $time : current_time( 'mysql' ),
					'form_name'    => sanitize_text_field( $form_data['settings']['form_title'] ?? '' ),
					'form_id'      => (string) absint( $form_data['id'] ?? 0 ),
					'entry_id'     => $entry_id,
					'webhook_id'   => $webhook_id,
					'trace_token'  => self::token( $uid, $webhook_id ),
				)
			)
		);

		self::event( $lead_id, 'form', 'ok', $entry_id ? sprintf( 'Form submitted, entry #%d.', $entry_id ) : 'Form submitted (entries are not stored for this form).', '', $time );

		return $lead_id;
	}

	/**
	 * Find the log row a webhook request belongs to.
	 *
	 * @param array $form_data  Form data; has no submission ID when resent from the entry page.
	 * @param int   $entry_id   Entry ID.
	 * @param int   $webhook_id Webhook ID.
	 * @return array|null
	 */
	private static function find( array $form_data, int $entry_id, int $webhook_id ): ?array {
		global $wpdb;

		$table = self::log_table();

		// phpcs:disable WordPress.DB
		if ( ! empty( $form_data[ self::FORM_DATA_KEY ] ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE trace_token = %s LIMIT 1", self::token( (string) $form_data[ self::FORM_DATA_KEY ], $webhook_id ) ), ARRAY_A );
		} elseif ( $entry_id ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE entry_id = %d AND webhook_id = %d ORDER BY id DESC LIMIT 1", $entry_id, $webhook_id ), ARRAY_A );
		}
		// phpcs:enable

		return $row ?? null;
	}

	/**
	 * Get a log row.
	 *
	 * @param int $lead_id Row ID.
	 * @return array|null
	 */
	private static function get( int $lead_id ): ?array {
		global $wpdb;

		$table = self::log_table();

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $lead_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Whether the lead has an event of the given stage newer than another event.
	 *
	 * @param int    $lead_id  Row ID.
	 * @param string $stage    Stage.
	 * @param int    $event_id Event ID to compare with.
	 * @return bool
	 */
	private static function has_event_after( int $lead_id, string $stage, int $event_id ): bool {
		global $wpdb;

		$table = self::events_table();

		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE lead_id = %d AND stage = %s AND id > %d LIMIT 1", $lead_id, $stage, $event_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Unguessable token of one webhook of one submission — the endpoint is public.
	 *
	 * @param string $uid        Random submission ID.
	 * @param int    $webhook_id Webhook ID.
	 * @return string
	 */
	private static function token( string $uid, int $webhook_id ): string {
		return md5( $uid . '|' . $webhook_id );
	}

	/**
	 * Whether a webhook targets this site's own ADF handler.
	 *
	 * @param string $url  Webhook URL.
	 * @param array  $body Request body.
	 * @return bool
	 */
	private static function is_own_adf_webhook( string $url, array $body ): bool {
		$host = static fn( string $address ): string => (string) preg_replace( '/^www\./i', '', strtolower( (string) wp_parse_url( $address, PHP_URL_HOST ) ) );

		if ( ! in_array( $host( $url ), array( $host( home_url() ), $host( site_url() ) ), true ) ) {
			return false;
		}

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return str_ends_with( (string) wp_parse_url( $url, PHP_URL_PATH ), '/admin-ajax.php' )
			&& 'adf' === ( $body['action'] ?? $query['action'] ?? '' );
	}

	/**
	 * Forms with at least one active webhook to this site's ADF handler.
	 *
	 * @return array<int, array{data: array, webhooks: array, tracked: bool}> Keyed by form ID.
	 */
	private static function forms_with_own_webhooks(): array {
		$forms = array();

		foreach ( get_posts(
			array(
				'post_type'   => 'wpforms',
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		) as $post ) {
			$data = wpforms_decode( $post->post_content );

			if ( ! is_array( $data ) || ! wp_validate_boolean( $data['settings']['webhooks_enable'] ?? false ) ) {
				continue;
			}

			$webhooks = array_filter(
				(array) ( $data['settings']['webhooks'] ?? array() ),
				static fn( $webhook ) => self::is_own_adf_webhook( (string) ( $webhook['url'] ?? '' ), array_filter( array( 'action' => $webhook['body']['custom_action']['value'] ?? null ) ) )
			);

			if ( $webhooks ) {
				$forms[ $post->ID ] = array(
					'data'     => $data,
					'webhooks' => $webhooks,
					'tracked'  => wps_is_adf_tracked_form( (string) $post->ID, (string) $post->post_title ),
				);
			}
		}

		return $forms;
	}

	/**
	 * Normalised email and phone, to compare an entry with a log row.
	 *
	 * @param array $contact Array with `email` and `phone`.
	 * @return string[]
	 */
	private static function contact_keys( array $contact ): array {
		$digits = substr( (string) preg_replace( '/\D/', '', (string) $contact['phone'] ), -10 );

		return array_filter( array( strtolower( (string) $contact['email'] ), strlen( $digits ) >= 7 ? $digits : '' ) );
	}

	/**
	 * Same check the Webhooks addon makes before queueing a webhook (it is protected there).
	 *
	 * @param array $webhook   Webhook settings.
	 * @param array $fields    Submitted fields.
	 * @param array $form_data Form data and settings.
	 * @return bool
	 */
	private static function passes_conditions( array $webhook, array $fields, array $form_data ): bool {
		if ( empty( $webhook['conditional_logic'] ) || empty( $webhook['conditionals'] ) || ! function_exists( 'wpforms_conditional_logic' ) ) {
			return true;
		}

		$pass = (bool) wpforms_conditional_logic()->process( $fields, $form_data, $webhook['conditionals'] );

		return 'stop' === ( $webhook['conditional_type'] ?? '' ) ? ! $pass : $pass;
	}

	/**
	 * Pick the name, email and phone out of the submitted fields by field type.
	 *
	 * @param array $fields Submitted fields.
	 * @return array<string, string>
	 */
	private static function contact_from_fields( array $fields ): array {
		$contact = array(
			'first_name' => '',
			'last_name'  => '',
			'email'      => '',
			'phone'      => '',
		);

		foreach ( $fields as $field ) {
			$type  = $field['type'] ?? '';
			$value = $field['value'] ?? '';
			$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';

			if ( 'name' === $type && '' === $contact['first_name'] ) {
				$contact['first_name'] = sanitize_text_field( $field['first'] ?? '' );
				$contact['last_name']  = sanitize_text_field( $field['last'] ?? '' );
				if ( '' === $contact['first_name'] ) {
					$contact['first_name'] = $value;
				}
			} elseif ( in_array( $type, array( 'email', 'phone' ), true ) && '' === $contact[ $type ] ) {
				$contact[ $type ] = $value;
			}
		}

		return $contact;
	}

	/**
	 * Trim row values to their column lengths.
	 *
	 * @param array $row Column => value map.
	 * @return array
	 */
	private static function fit( array $row ): array {
		foreach ( self::LIMITS as $column => $length ) {
			if ( isset( $row[ $column ] ) ) {
				$row[ $column ] = self::clip( (string) $row[ $column ], $length );
			}
		}

		return $row;
	}

	/**
	 * Cut a string and drop invalid UTF-8, which the database would refuse.
	 *
	 * @param string $text   Text.
	 * @param int    $length Maximum length in characters.
	 * @return string
	 */
	private static function clip( string $text, int $length ): string {
		return mb_substr( wp_check_invalid_utf8( $text, true ), 0, $length );
	}

	/**
	 * Lead log table name.
	 *
	 * @return string
	 */
	private static function log_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'adf_lead_log';
	}

	/**
	 * Lead events table name.
	 *
	 * @return string
	 */
	private static function events_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'adf_lead_events';
	}
}
