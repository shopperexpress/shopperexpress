<?php
/**
 * WordPress Ajax.
 *
 * @package Shopperexpress
 */

namespace App\Components\Base;

use App\Components\Theme_Component;
use WP_Query;

/**
 * Class Ajax
 *
 * @package App\Base\Component
 */
class Ajax implements Theme_Component {


	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {

		foreach ( $this->wp_end_point() as $key => $array ) {
			if ( $key == 'ajax' ) {
				foreach ( $array as $action => $function ) {
					add_action( 'wp_ajax_' . $action, array( $this, $function ) );
					add_action( 'wp_ajax_nopriv_' . $action, array( $this, $function ) );
				}
			} elseif ( $key == 'admin-ajax' ) {
				foreach ( $array as $action => $function ) {
					add_action( 'wp_ajax_' . $action, array( $this, $function ) );
				}
			} elseif ( $key == 'template_redirect' ) {
				foreach ( $array as $function ) {
					add_action( 'template_redirect', array( $this, $function ) );
				}
			}
		}
	}

	public function wp_end_point() {
		return array(
			'ajax'              => array(
				'register_user'            => 'register_user',
				'ajax_login'               => 'ajax_login',
				'adf'                      => 'adf_action',
				'submit_adf_lead'          => 'submit_adf_lead',
				'favorite'                 => 'favorite_action',
				'get_pdf'                  => 'get_pdf',
				'wps_api_favorite_toggle'  => 'api_favorite_toggle',
				'wps_api_favorites_list'   => 'api_favorites_list',
				'wps_api_render_favorites' => 'api_render_favorites',
			),
			'admin-ajax'        => array(
				'save_listing'           => 'save_listing',
				'delete_listings'        => 'delete_listings',
				'clear'                  => 'clear_action',
				'wps_api_save_vehicle'   => 'api_save_vehicle',
				'wps_api_delete_vehicle' => 'api_delete_vehicle',
			),
			'template_redirect' => array(
				'unlock_form',
				'auto_check',
				'offers_form',
			),
		);
	}

	/**
	 * Get PDF.
	 *
	 * @return void
	 */
	public function get_pdf() {

		if ( empty( $_REQUEST['vin_number'] ) && empty( $_REQUEST['dealer_name'] ) ) {
			wp_send_json_error( array( 'message' => 'VIN and dealer name is required' ) );

		}
		$vin        = sanitize_text_field( wp_unslash( $_REQUEST['vin_number'] ) );
		$dealerName = sanitize_text_field( wp_unslash( $_REQUEST['dealer_name'] ) );

		$upload_dir = wp_upload_dir();
		$vdr_dir    = trailingslashit( $upload_dir['basedir'] ) . 'vdr/';
		$vdr_url    = trailingslashit( $upload_dir['baseurl'] ) . 'vdr/';
		$file_path  = $vdr_dir . $vin . '.pdf';
		$file_url   = $vdr_url . $vin . '.pdf';

		if ( ! file_exists( $vdr_dir ) ) {
			wp_mkdir_p( $vdr_dir );
		}

		if ( file_exists( $file_path ) ) {
			$this->log_vdr_request( $vin, $dealerName, 'success', 200, true );
			wp_send_json_success(
				array(
					'url'    => $file_url,
					'cached' => true,
				)
			);
		}

		/**
		 * API ChromeData
		 */
		$url  = 'https://cvd-api.jdpower.com/CVD/v1.0/vehicledetailsreport';
		$data = array(
			'vin'        => $vin,
			'dealerName' => $dealerName,
		);

		$mt        = explode( ' ', microtime() );
		$timestamp = ( (int) $mt[1] ) * 1000 + (int) round( $mt[0] * 1000 );
		$nonce     = substr( str_replace( array( '+', '/', '=' ), '', base64_encode( random_bytes( 32 ) ) ), 0, 32 );

		$app_id = get_field( 'chromedata_app_id', 'options' );
		$secret = get_field( 'shared_secret', 'options' );

		$digest_raw = $nonce . $timestamp . $secret;
		$digest     = base64_encode( sha1( $digest_raw, true ) );

		$token = sprintf(
			'Atmosphere realm="http://chromedata.com",chromedata_app_id="%s",chromedata_nonce="%s",chromedata_secret_digest="%s",chromedata_digest_method=SHA1,chromedata_version=1.0,chromedata_timestamp="%s"',
			$app_id,
			$nonce,
			$digest,
			$timestamp
		);

		$ch = curl_init( $url );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_CUSTOMREQUEST  => 'PUT',
				CURLOPT_POSTFIELDS     => json_encode( $data ),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HTTPHEADER     => array(
					'Content-Type: application/json',
					'Accept: application/pdf',
					"Authorization: {$token}",
				),
			)
		);

		$pdf       = curl_exec( $ch );
		$http_code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		curl_close( $ch );

		if ( $http_code !== 200 || empty( $pdf ) ) {
			$this->log_vdr_request( $vin, $dealerName, 'error', $http_code, false );
			set_transient( 'vdr_error_' . $vin, 1, DAY_IN_SECONDS );
			wp_send_json_error(
				array(
					'message'   => 'Failed to generate VDR',
					'http_code' => $http_code,
				)
			);
		}

		file_put_contents( $file_path, $pdf );
		delete_transient( 'vdr_error_' . $vin );

		$this->log_vdr_request( $vin, $dealerName, 'success', $http_code, false );
		wp_send_json_success(
			array(
				'url'    => $file_url,
				'cached' => false,
			)
		);
	}

	private function log_vdr_request( string $vin, string $dealer_name, string $result, int $http_code, bool $from_cache ): void {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'vdr_log',
			array(
				'vin'         => $vin,
				'dealer_name' => $dealer_name,
				'site_name'   => get_bloginfo( 'name' ),
				'result'      => $result,
				'http_code'   => $http_code,
				'from_cache'  => $from_cache ? 1 : 0,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d' )
		);
	}


	public function clear_action() {

		$post_type = sanitize_text_field( $_REQUEST['post_type'] ?? '' );
		if ( ! $post_type ) {
			wp_die( 'No post type.' );
		}

		// API mode: the legacy command below clears WP-mode caches and does nothing
		// for Nexus data. Refresh the VDP, SRP and feed caches for this inventory
		// directly instead (admins/editors only — same gate as the edit modal).
		if ( \App\is_api_mode() ) {
			if ( ! wps_check_current_usser() ) {
				wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
			}

			if ( ! in_array( $post_type, array( 'listings', 'used-listings' ), true ) ) {
				wp_send_json_error( array( 'message' => 'Unknown inventory type.' ) );
			}

			$user   = wp_get_current_user();
			$result = ( new \App\Components\Api\Intice_Rest() )->refresh_condition_cache(
				'used-listings' === $post_type ? 'used' : 'new',
				$user->user_email ?: 'unknown'
			);

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			wp_send_json_success( array( 'message' => __( 'Cache cleared and rebuilt.', 'shopperexpress' ) ) );
		}

		$command = "wp api clear {$post_type} --clear=true";
		exec( escapeshellcmd( $command ) . ' > /dev/null 2>&1 &' );

		wp_send_json_success(
			array(
				'message' => 'The cache will be cleared in the background shortly.',
			)
		);

		wp_die();
	}

	public function delete_listings() {

		$post_id = intval( $_POST['post_id'] ?? 0 );
		if ( ! $post_id ) {
			wp_send_json_error( 'Invalid ID' );
		}
		$result = wp_delete_post( $post_id, true );
		if ( $result ) {
			wp_send_json_success();
		} else {
			wp_send_json_error( 'Delete failed' );
		}

		exit;
	}

	public function auto_check() {

		if ( ! empty( $_REQUEST['action'] ) && $_REQUEST['action'] == 'auto_check' ) {
			$vin = get_field( 'vin_number' );
			// API-mode pages have no WP post, so the VIN comes in the link.
			if ( ! $vin && ! empty( $_REQUEST['vin'] ) ) {
				$vin = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_REQUEST['vin'] ) ) );
				$vin = preg_match( '/^[A-HJ-NPR-Z0-9]{17}$/', $vin ) ? $vin : '';
			}
			if ( ! $vin ) {
				exit;
			}
			while ( have_rows( 'auto_check', 'options' ) ) :
				the_row();

				$post_data = array(
					'VIN' => $vin,
					'CID' => get_sub_field( 'cid' ),
					'PWD' => get_sub_field( 'pwd' ),
					'SID' => get_sub_field( 'sid' ),
				);

				$poststring = null;

				foreach ( $post_data as $key => $val ) {
					$poststring .= urlencode( $key ) . '=' . urlencode( $val ) . '&';
				}

				$poststring = substr( $poststring, 0, -1 );

				$ch = curl_init();

				curl_setopt( $ch, CURLOPT_POST, 1 );
				curl_setopt( $ch, CURLOPT_HEADER, 0 );
				curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 1 );
				curl_setopt( $ch, CURLOPT_URL, 'https://www.autocheck.com/DealerWebLink.jsp' );
				curl_setopt( $ch, CURLOPT_POSTFIELDS, $poststring );

				curl_exec( $ch );

				curl_close( $ch );
			endwhile;
			exit;
		}
	}


	public function register_user() {
		$first_name = stripcslashes( $_POST['first-name'] );
		$last_name  = stripcslashes( $_POST['last-name'] );
		$email      = strtolower( $_POST['email'] );
		$phone      = preg_replace( '/[^0-9]/', '', $_POST['phone'] );
		$zip        = $_POST['zip'];

		$responce = array();

		$user_data = array(
			'user_pass'  => wp_generate_password( 12 ),
			'user_login' => $email,
			'user_email' => $email,
			'first_name' => $first_name,
			'last_name'  => $last_name,
		);

		$user_id = get_user_by( 'email', $email );

		$user_id = ! empty( $user_id->ID ) ? $user_id->ID : wp_insert_user( $user_data );
		if ( ! is_wp_error( $user_id ) ) {
			update_field( 'phone', $phone, 'user_' . $user_id );
			update_field( 'zip', $zip, 'user_' . $user_id );

			if ( have_rows( 'email_notification', 'options' ) ) {

				$mail_to = array();

				while ( have_rows( 'email_notification', 'options' ) ) :
					the_row();
					$mail_to[] = get_sub_field( 'email' );
				endwhile;

				$headers = array(
					'content-type: text/plain',
				);

				foreach ( $_POST as $index => $value ) {
					$subject  = str_replace( '{{' . $index . '}}', $value, get_field( 'adf_subject_get_price', 'options' ) );
					$template = str_replace( '{{' . $index . '}}', $value, get_field( 'adf_template_get_price', 'options' ) );
				}

				if ( $subject && $template ) {
					wp_mail( implode( ', ', $mail_to ), 'intice360: ' . $first_name . ' ' . $last_name, $message, $headers );
				}
			}

			$this->auto_login_new_user( $user_id, $_POST['permalink'] );
		} else {
			if ( isset( $user_id->errors['empty_user_login'] ) ) {
				$responce['error'] = __( 'All fields mandatory.', 'shopperexpress' );
			} elseif ( isset( $user_id->errors['existing_user_login'] ) ) {
				$responce['error'] = __( 'Email already exists.', 'shopperexpress' );
			} else {
				$responce['error'] = __( 'Error Occured please fill up the sign up form carefully.', 'shopperexpress' );
			}
			header( 'Content-Type: application/json' );
			echo json_encode( $responce );
		}

		die;
	}

	public function auto_login_new_user( $user, $permalink ) {
		$user = get_user_by( 'ID', $user );
		wp_set_current_user( $user->ID, $user->data->user_login );
		wp_set_auth_cookie( $user->ID );
		echo wp_new_user_notification( $user->ID, null, 'user' );
		echo $permalink;
		exit;
	}

	public function ajax_login() {
		$username = $_POST['username'];
		$password = $_POST['password'];
		$nonce    = $_POST['nonce'];
		$remember = ( isset( $_POST['remember_me'] ) && ! empty( $_POST['remember_me'] ) ? $_POST['remember_me'] : '' );

		if ( wp_verify_nonce( $nonce, 'ajax_login_none' ) && ! empty( $username ) && ! empty( $password ) ) {
			$creds = array();

			$creds['user_login']    = sanitize_text_field( $username );
			$creds['user_password'] = sanitize_text_field( $password );
			$creds['remember_me']   = sanitize_text_field( ( $remember == 'yes' ? true : false ) );

			$user = wp_signon( $creds, false );

			if ( ! is_wp_error( $user ) ) {
				echo 'success';
			} elseif ( ! empty( $user->errors['invalid_username'] ) ) {

					echo $user->errors['invalid_username'][0];
			} elseif ( ! empty( $user->errors['invalid_email'] ) ) {
				echo $user->errors['invalid_email'][0];
			} elseif ( ! empty( $user->errors['incorrect_password'] ) ) {
				echo $user->errors['incorrect_password'][0];
			}
		}

		die;
	}

	public function adf_action() {

		// Some webhooks (e.g. intice.io) send a raw JSON body instead of
		// form-urlencoded fields. PHP only populates $_POST/$_REQUEST for
		// form-urlencoded/multipart bodies, so a JSON body leaves every field
		// (including form_id) empty unless we decode and merge it in here.
		$content_type = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( $_SERVER['CONTENT_TYPE'] ) : '';
		if ( false !== strpos( $content_type, 'application/json' ) ) {
			$json_body = json_decode( file_get_contents( 'php://input' ), true );
			if ( is_array( $json_body ) ) {
				$_REQUEST = array_merge( $json_body, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification
			}
		}

		$lead_id = Lead_Trace::receive();

		// Some forms name the free-text field "message" instead of "comments" —
		// the ADF template's {{comments}} token expects the latter.
		if ( empty( $_REQUEST['comments'] ) && ! empty( $_REQUEST['message'] ) ) {
			$_REQUEST['comments'] = $_REQUEST['message'];
		}

		// FullCircle visitor/session IDs — validate as UUIDs before they can reach
		// the ADF XML. Never generate a replacement ID; an invalid or missing
		// value is simply dropped (see wps_inject_fullcircle_ids() below).
		$fullcircle_visitor_id           = sanitize_text_field( wp_unslash( $_REQUEST['FullCircleVisitorID'] ?? '' ) );
		$fullcircle_session_id           = sanitize_text_field( wp_unslash( $_REQUEST['FullCircleSessionID'] ?? '' ) );
		$_REQUEST['FullCircleVisitorID'] = wps_is_valid_uuid( $fullcircle_visitor_id ) ? $fullcircle_visitor_id : '';
		$_REQUEST['FullCircleSessionID'] = wps_is_valid_uuid( $fullcircle_session_id ) ? $fullcircle_session_id : '';

		// API mode: the vehicle_* fields the webhook posts only reflect what the
		// WPForms hidden fields' Smart Tags resolved to at page render time. Overwrite
		// them with fresh data pulled directly from Nexus so the ADF XML {{vehicle_*}}
		// tokens are correct even if that upstream resolution failed or was stale.
		$this->maybe_override_adf_vehicle_fields();

		$template = null;

		if ( ! empty( $_REQUEST['template'] ) ) {

			while ( have_rows( 'adf_templates', 'options' ) ) :
				the_row();
				if ( get_row_index() == $_REQUEST['template'] ) {
					$subject  = get_sub_field( 'subject' );
					$template = get_sub_field( 'template' );
					break;
				}
			endwhile;

			$template_missing = empty( $template );
			$template         = str_replace( '{{date}}', date( 'm-d-Y' ), $template );

			if ( ! empty( $_REQUEST['userjourney'] ) ) {
				$userjourney = stripslashes( $_REQUEST['userjourney'] );
				$userjourney = json_decode( $userjourney, true );
				$vars        = array(
					'AdGroupId',
					'CampaignId',
					'MediaType',
					'ReferrerSite',
					'IPAddress',
				);
				foreach ( $vars as $var ) {
					$template = str_replace( '{{' . $var . '}}', $userjourney['value'][0][ $var ], $template );
				}
				$journey = '';
				foreach ( $userjourney['value'] as $index => $item ) {
					$journey .= '
					<id source="BrowseHistory" sequence="' . $index . '">' . $item['PageUrl'] . '</id>';
				}
				$template = str_replace( '{{BrowseHistory}}', $journey, $template );
			}

			foreach ( $_REQUEST as $index => $value ) {
				$subject  = str_replace( '{{' . $index . '}}', $value, $subject );
				$template = str_replace( '{{' . $index . '}}', $value, $template );
			}

			// Inject FullCircle IDs directly into the rendered XML (works for both the
			// plain wp_mail() leg below and the wps_dispatch_adf() leg further down,
			// regardless of whether this template's <intice> section exists yet).
			$template = wps_inject_fullcircle_ids( $template, $_REQUEST['FullCircleVisitorID'], $_REQUEST['FullCircleSessionID'] );

			// Only forms in the "WP Forms — ADF Form IDs" whitelist (SOC → Lead Delivery)
			// are allowed to trigger the *API* leg. An empty whitelist leaves everything
			// exactly as it was before this check existed. Matches by form_id when the
			// webhook sends one, otherwise falls back to Form_Name — which every existing
			// webhook already sends — so no webhook reconfiguration is required.
			$form_id    = sanitize_text_field( wp_unslash( $_REQUEST['form_id'] ?? '' ) );
			$form_name  = sanitize_text_field( wp_unslash( $_REQUEST['Form_Name'] ?? '' ) );
			$is_tracked = wps_is_adf_tracked_form( $form_id, $form_name );

			$lead_fields = array(
				'first_name'  => sanitize_text_field( $_REQUEST['first_name'] ?? '' ),
				'last_name'   => sanitize_text_field( $_REQUEST['last_name'] ?? '' ),
				'email'       => sanitize_email( $_REQUEST['email'] ?? '' ),
				'phone'       => sanitize_text_field( $_REQUEST['phone'] ?? '' ),
				'form_name'   => sanitize_text_field( $_REQUEST['Form_Name'] ?? 'adf_action' ),
				'form_id'     => $form_id,
				'lead_source' => sanitize_text_field( $_REQUEST['prospect_source'] ?? '' ),
			);

			// Not one of this site's own webhooks (another site, a script): the path starts here.
			if ( ! $lead_id ) {
				$lead_id = Lead_Trace::open( $lead_fields );
				Lead_Trace::event( $lead_id, 'received', 'ok', 'WordPress received a direct request (not a WP Forms webhook of this site).' );
			}
			$lead_fields['log_id'] = $lead_id;

			if ( $template_missing ) {
				Lead_Trace::event( $lead_id, 'received', 'fail', sprintf( 'ADF template #%s does not exist or is empty (Theme Options), so the ADF-XML is empty.', sanitize_text_field( wp_unslash( $_REQUEST['template'] ) ) ) );
			}

			if ( ! empty( $_REQUEST['delivery_address'] ) ) {
				$adf_method = get_option( 'adf_delivery_method', 'email' );

				// Downgrade api/both to email-only when this form isn't tracked — the
				// configured delivery method itself is otherwise left untouched.
				if ( ! $is_tracked && 'email' !== $adf_method ) {
					$adf_method = 'email';
				}

				// Email leg — unchanged legacy behavior for 'email' and 'both' delivery methods.
				if ( 'api' !== $adf_method ) {
					$mail_error = Lead_Trace::mail( $_REQUEST['delivery_address'], (string) $subject, (string) $template, array( 'content-type: text/plain' ) );
					$mail_to    = sanitize_text_field( wp_unslash( $_REQUEST['delivery_address'] ) );

					Lead_Trace::event( $lead_id, 'email', '' === $mail_error ? 'ok' : 'fail', '' === $mail_error ? "Handed to the mail server for {$mail_to}." : "Email to {$mail_to} failed: {$mail_error}" );

					// With no API leg to follow, this is the final result of the lead.
					if ( 'email' === $adf_method ) {
						Lead_Trace::update(
							$lead_id,
							array_filter( array_diff_key( $lead_fields, array( 'log_id' => 0 ) ) ) + array(
								'delivery_method' => 'email',
								'api_endpoint'    => '',
								'email_to'        => $mail_to,
								'adfxml_payload'  => (string) $template,
								'status'          => '' === $mail_error ? 'success' : 'failed',
								'error_message'   => $mail_error,
							)
						);
					}
				}

				// API leg — reuse the existing wps_dispatch_adf() API path (same code that
				// already sends/logs API leads elsewhere) for 'api' and 'both'. Force the
				// method to 'api' for this one call so it never also fires its own email
				// leg here — the email above already covers 'email' and 'both'.
				if ( 'api' === $adf_method || 'both' === $adf_method ) {
					$force_api = static function () {
						return 'api';
					};
					add_filter( 'pre_option_adf_delivery_method', $force_api );
					wps_dispatch_adf( $template, $lead_fields );
					remove_filter( 'pre_option_adf_delivery_method', $force_api );
				}
			} else {
				$adf_method = get_option( 'adf_delivery_method', 'email' );

				if ( ! $is_tracked && ( 'api' === $adf_method || 'both' === $adf_method ) ) {
					$force_email = static function () {
						return 'email';
					};
					add_filter( 'pre_option_adf_delivery_method', $force_email );
				}

				wps_dispatch_adf( $template, $lead_fields );

				if ( isset( $force_email ) ) {
					remove_filter( 'pre_option_adf_delivery_method', $force_email );
				}
			}

			wp_send_json_success(
				array(
					'message'   => 'Lead submitted.',
					'asc_event' => array(
						'event'       => 'asc_lead_submit',
						'event_owner' => 'intice',
						'lead'        => array(
							'first_name' => sanitize_text_field( $_REQUEST['first_name'] ?? '' ),
							'last_name'  => sanitize_text_field( $_REQUEST['last_name'] ?? '' ),
							'email'      => sanitize_email( $_REQUEST['email'] ?? '' ),
							'phone'      => sanitize_text_field( $_REQUEST['phone'] ?? '' ),
						),
					),
				)
			);
		}

		$reason = 'The webhook has no "template" parameter, so no ADF-XML was built and nothing was sent.';
		Lead_Trace::event( $lead_id, 'received', 'fail', $reason );
		Lead_Trace::update(
			$lead_id,
			array(
				'status'        => 'failed',
				'error_message' => $reason,
			)
		);
		exit;
	}

	/**
	 * In API mode, overwrite the vehicle_* ADF template tokens in $_REQUEST with
	 * fresh data pulled directly from the Intice Nexus API.
	 *
	 * The webhook's vehicle_* body params only carry whatever value the submitted
	 * WPForms hidden fields happened to have — which depends on the
	 * wpforms_smart_tag_process filter (theme-filters.php) having successfully
	 * resolved the vehicle's Smart Tags at page render time. If that upstream
	 * resolution failed (stale cache, field rendered outside a VDP context, etc.)
	 * the literal "{year}"/"{vin_number}"/... tag text gets submitted and ends up
	 * baked into the ADF XML unresolved. Re-fetching by VIN here guarantees the
	 * final {{vehicle_*}} substitution always uses live vehicle data.
	 *
	 * @return void
	 */
	private function maybe_override_adf_vehicle_fields(): void {
		if ( ! get_option( 'shopperexpress_api_mode_enabled' ) || ! class_exists( '\App\Components\Api\Intice_Api_Client' ) ) {
			return;
		}

		$vin_pattern = '[A-HJ-NPR-Z0-9]{17}';
		$vin         = '';

		$raw_vin = isset( $_REQUEST['vehicle_vin'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['vehicle_vin'] ) ) : '';
		if ( preg_match( '/^' . $vin_pattern . '$/i', $raw_vin ) ) {
			$vin = strtoupper( $raw_vin );
		}

		// Fall back to the VIN embedded in the VDP URL slug when the hidden
		// field never resolved (e.g. still holds the literal "{vin_number}" tag).
		if ( ! $vin && ! empty( $_REQUEST['Entry_URL'] ) ) {
			$entry_url = sanitize_text_field( wp_unslash( $_REQUEST['Entry_URL'] ) );
			if ( preg_match( '/(?:^|-)(' . $vin_pattern . ')(?:-|\/|$)/i', $entry_url, $m ) ) {
				$vin = strtoupper( $m[1] );
			}
		}

		if ( ! $vin ) {
			return;
		}

		$api_result = \App\Components\Api\Intice_Api_Client::instance()->get_vehicle( $vin );
		if ( is_wp_error( $api_result ) || empty( $api_result['data'] ) ) {
			return;
		}

		$v = $api_result['data'];

		$msrp  = $this->vehicle_field( $v, array( 'original_price', 'msrp' ) );
		$price = $this->vehicle_field( $v, array( 'price' ) );

		// price_sort is meant to be the "best" advertised price, but some feed rows
		// carry a negative sentinel there (e.g. "call for price") instead of a real
		// number — fall back to the plain price whenever it isn't a sane positive value.
		$price_sort = $this->vehicle_field( $v, array( 'price_sort' ) );
		$best_price = ( is_numeric( $price_sort ) && $price_sort > 0 ) ? $price_sort : $price;

		$internet_price = $this->vehicle_field( $v, array( 'customprice2', 'internet_price' ) );
		$mileage        = $this->vehicle_field( $v, array( 'mileage', 'miles_display', 'miles' ) );
		$stock          = $this->vehicle_field( $v, array( 'stock', 'stock_number' ) );

		$_REQUEST['vehicle_year']           = $this->vehicle_field( $v, array( 'year' ) ) ?? '';
		$_REQUEST['vehicle_make']           = $this->vehicle_field( $v, array( 'make' ) ) ?? '';
		$_REQUEST['vehicle_model']          = $this->vehicle_field( $v, array( 'model' ) ) ?? '';
		$_REQUEST['vehicle_trim']           = $this->vehicle_field( $v, array( 'trim' ) ) ?? '';
		$_REQUEST['vehicle_miles']          = null !== $mileage ? $mileage : '';
		$_REQUEST['vehicle_vin']            = strtoupper( $this->vehicle_field( $v, array( 'vin', 'vin_number' ) ) ?? $vin );
		$_REQUEST['vehicle_stock']          = null !== $stock ? $stock : '';
		$_REQUEST['vehicle_type']           = $this->vehicle_field( $v, array( 'vehicle_type', 'condition' ) ) ?? '';
		$_REQUEST['vehicle_msrp']           = is_numeric( $msrp ) ? number_format( (int) $msrp ) : '';
		$_REQUEST['vehicle_best_price']     = is_numeric( $best_price ) ? number_format( (int) $best_price ) : '';
		$_REQUEST['vehicle_internet_price'] = is_numeric( $internet_price ) ? number_format( (int) $internet_price ) : '';
	}

	/**
	 * Look up a vehicle field by key, checking `payload` first (the raw feed data —
	 * usually the more complete/authoritative source) and falling back to the
	 * same key(s) at the top level of the Nexus response.
	 *
	 * @param array    $vehicle Vehicle data as returned by Intice_Api_Client::get_vehicle().
	 * @param string[] $keys    Candidate keys to try, in priority order.
	 * @return mixed|null First non-empty value found, or null.
	 */
	private function vehicle_field( array $vehicle, array $keys ) {
		$payload = $vehicle['payload'] ?? array();

		foreach ( $keys as $key ) {
			if ( isset( $payload[ $key ] ) && '' !== $payload[ $key ] ) {
				return $payload[ $key ];
			}
			if ( isset( $vehicle[ $key ] ) && '' !== $vehicle[ $key ] ) {
				return $vehicle[ $key ];
			}
		}

		return null;
	}

	/**
	 * Accept raw lead data and dispatch it via adf_email().
	 *
	 * Expected POST params: first_name, last_name, email, phone, comments, zip, nonce.
	 *
	 * @return void
	 */
	public function submit_adf_lead(): void {
		if ( ! check_ajax_referer( 'submit_adf_lead', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		$first_name = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
		$last_name  = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
		$email      = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$phone      = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );

		if ( '' === $first_name || '' === $last_name || ! is_email( $email ) || '' === $phone ) {
			wp_send_json_error( array( 'message' => 'Missing required fields.' ), 422 );
		}

		$fullcircle_visitor_id = sanitize_text_field( wp_unslash( $_POST['FullCircleVisitorID'] ?? '' ) );
		$fullcircle_session_id = sanitize_text_field( wp_unslash( $_POST['FullCircleSessionID'] ?? '' ) );

		$lead_fields = array(
			'first_name' => $first_name,
			'last_name'  => $last_name,
			'email'      => $email,
			'phone'      => $phone,
			'comments'   => sanitize_text_field( wp_unslash( $_POST['comments'] ?? '' ) ),
			'zip'        => sanitize_text_field( wp_unslash( $_POST['zip'] ?? '' ) ),
		);

		$template_row = wps_resolve_adf_template();

		if ( null === $template_row ) {
			wp_send_json_error( array( 'message' => 'No ADF template is configured.' ), 500 );
		}

		$xml = wps_render_adf_template( $template_row['template'], $lead_fields );

		$result = wps_dispatch_adf(
			$xml,
			array(
				'first_name'          => $first_name,
				'last_name'           => $last_name,
				'email'               => $email,
				'phone'               => $phone,
				'form_name'           => sanitize_text_field( wp_unslash( $_POST['form_name'] ?? 'submit_adf_lead' ) ),
				'FullCircleVisitorID' => $fullcircle_visitor_id,
				'FullCircleSessionID' => $fullcircle_session_id,
			)
		);

		if ( $result['success'] ) {
			wp_send_json_success( array( 'message' => 'Lead submitted.' ) );
		} else {
			wp_send_json_error( array( 'message' => 'Lead delivery failed.' ), 500 );
		}
	}

	/**
	 * Render a WPForms form for an AJAX/HTML-fragment response together with
	 * every asset WPForms would normally print in wp_footer for it: its CSS,
	 * the core + Pro + addon scripts (page navigation, smart phone, user
	 * journey, …) and the `wpforms_settings` object (honeypot data, nonce).
	 *
	 * Without this the fragment only carried wpforms.min.js, so forms using
	 * features whose scripts weren't already on the page (e.g. page breaks)
	 * stayed half-initialized. The client (unlockSavings.js) drops any
	 * <script>/<link>/<style> whose id is already present on the page, so
	 * shared dependencies like jQuery are never re-executed.
	 *
	 * @param int|string $form_id WPForms form ID.
	 * @return void
	 */
	private function render_wpforms_with_assets( $form_id ): void {
		$form_id = absint( $form_id );

		if ( ! $form_id ) {
			return;
		}

		echo do_shortcode( '[wpforms id="' . $form_id . '" title="false"]' );

		$frontend = function_exists( 'wpforms' ) ? wpforms()->obj( 'frontend' ) : null;

		if ( ! $frontend ) {
			return;
		}

		// Same sequence WPForms runs on wp_footer: enqueue assets for the forms
		// rendered above (fires wpforms_wp_footer for addons), print them, then
		// output wpforms_settings.
		$frontend->assets_footer();
		wp_print_styles();
		wp_print_scripts();
		$frontend->footer_end();
	}

	public function unlock_form() {
		if ( ! empty( $_REQUEST['action'] ) && $_REQUEST['action'] == 'unlock_form' ) {

			$raw_post_id = $_REQUEST['post_id'] ?? '';
			$form_id     = ! empty( $_REQUEST['form_id'] ) ? $_REQUEST['form_id'] : '';

			if ( empty( $form_id ) ) {
				if ( wps_auth() ) {
					$form_id = get_field( 'contact_savings_form', 'options' );
				} else {
					$form_id = get_field( 'unlock_savings_form', 'options' );
				}
			}

			// VIN (non-numeric) — API mode: no WP post context needed.
			if ( ! is_numeric( $raw_post_id ) ) {
				if ( $form_id ) {
					$this->render_wpforms_with_assets( $form_id );
				}
				exit;
			} else {
				$query = new WP_Query(
					array(
						'post_type'      => 'any',
						'post__in'       => array( absint( $raw_post_id ) ),
						'posts_per_page' => 1,
					)
				);

				if ( $query->have_posts() ) {
					while ( $query->have_posts() ) {
						$query->the_post();
						if ( $form_id ) {
							$this->render_wpforms_with_assets( $form_id );
						}
					}
					wp_reset_query();
				} elseif ( $form_id ) {
					$this->render_wpforms_with_assets( $form_id );
				}
			}

			exit;
		}
	}

	public function save_listing() {
		// check_ajax_referer('shopperexpress_nonce', 'security');

		if ( empty( $_POST['acf'] ) || empty( $_POST['post_id'] ) ) {
			wp_send_json_error( array( 'message' => 'Missing required data' ) );
		}

		$post_id = absint( $_POST['post_id'] );

		acf_save_post( $post_id );

		wp_send_json_success(
			array(
				'message' => 'Fields saved successfully!',
			)
		);
	}

	public function offers_form() {
		if ( ! empty( $_REQUEST['action'] ) && $_REQUEST['action'] == 'offers_form' ) {

			$query   = new WP_Query(
				array(
					'post_type'      => 'any',
					'post__in'       => array( $_REQUEST['post_id'] ),
					'posts_per_page' => 1,
				)
			);
			$form_id = ! empty( $_REQUEST['form_id'] ) ? $_REQUEST['form_id'] : '';

			if ( ! empty( $_REQUEST['target'] ) ) {
				switch ( $_REQUEST['target'] ) {
					case '#Disclosure_lease-acf':
						$form_id = get_field( 'form_lease_special', 'options' );
						break;
					case '#Disclosure_loan-acf':
						$form_id = get_field( 'form_id_special_apr', 'options' );
						break;
					default:
						$form_id = get_field( 'offers_form_cash', 'options' );
						break;
				}
			} else {
				$form_id = get_field( 'form_id_special_apr', 'options' ) ? get_field( 'form_id_special_apr', 'options' ) : get_field( 'form_special_apr', 'options' );
			}

			if ( $query->have_posts() ) {
				while ( $query->have_posts() ) {
					$query->the_post();
					if ( $form_id ) {
						$this->render_wpforms_with_assets( $form_id );
					}
				}
				wp_reset_query();
			} elseif ( $form_id ) {
					$this->render_wpforms_with_assets( $form_id );
			}

			exit;
		}
	}

	// ─── API Favorites (VIN-based) ────────────────────────────────────────────

	/**
	 * Toggle a VIN favorite for the current user (logged-in: user_meta, guest: cookie).
	 */
	public function api_favorite_toggle() {
		$vin       = strtoupper( sanitize_text_field( wp_unslash( $_POST['vin'] ?? '' ) ) );
		$post_type = sanitize_key( $_POST['post_type'] ?? 'listings' );
		$status    = ( isset( $_POST['status'] ) && 'active' === $_POST['status'] ) ? 'active' : 'inactive';

		$allowed_types = array( 'listings', 'used-listings' );
		if ( ! $vin || ! in_array( $post_type, $allowed_types, true ) ) {
			wp_send_json_error( array( 'message' => 'Invalid data' ) );
		}

		$favorites = $this->get_api_favorites();

		if ( 'active' === $status ) {
			if ( ! in_array( $vin, $favorites[ $post_type ] ?? array(), true ) ) {
				$favorites[ $post_type ][] = $vin;
			}
		} else {
			$favorites[ $post_type ] = array_values(
				array_filter( $favorites[ $post_type ] ?? array(), fn( $v ) => $v !== $vin )
			);
		}

		$this->save_api_favorites( $favorites );

		wp_send_json_success(
			array(
				'active' => 'active' === $status,
				'count'  => count( $favorites[ $post_type ] ),
			)
		);
	}

	/**
	 * Return all API VIN favorites grouped by post_type.
	 */
	public function api_favorites_list() {
		wp_send_json_success( $this->get_api_favorites() );
	}

	/**
	 * Read API favorites from user_meta (logged-in) or cookie (guest).
	 *
	 * @return array  e.g. [ 'listings' => ['VIN1'], 'used-listings' => ['VIN2'] ]
	 */
	private function get_api_favorites(): array {
		if ( is_user_logged_in() ) {
			$meta = get_user_meta( get_current_user_id(), 'wps_api_favorites', true );
			return is_array( $meta ) ? $meta : array();
		}

		$raw = isset( $_COOKIE['wps_api_favorites'] )
			? json_decode( stripslashes( $_COOKIE['wps_api_favorites'] ), true )
			: null;

		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Persist API favorites.
	 *
	 * @param array $favorites
	 */
	private function save_api_favorites( array $favorites ): void {
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), 'wps_api_favorites', $favorites );
		} else {
			setcookie(
				'wps_api_favorites',
				wp_json_encode( $favorites ),
				time() + 30 * DAY_IN_SECONDS,
				COOKIEPATH,
				COOKIE_DOMAIN,
				is_ssl(),
				false
			);
		}
	}

	/**
	 * Render saved API vehicles as HTML cards for the saved page.
	 */
	public function api_render_favorites() {
		$post_type = sanitize_key( $_POST['post_type'] ?? '' );
		$vins      = $_POST['vins'] ?? array();

		$allowed = array( 'listings', 'used-listings' );
		if ( ! in_array( $post_type, $allowed, true ) || ! is_array( $vins ) ) {
			wp_send_json_error( array( 'message' => 'Invalid data' ) );
		}

		if ( ! class_exists( '\App\Components\Api\Intice_Api_Client' ) ) {
			wp_send_json_error( array( 'message' => 'API client not available' ) );
		}

		$client = \App\Components\Api\Intice_Api_Client::instance();

		ob_start();
		foreach ( $vins as $vin ) {
			$vin     = strtoupper( sanitize_text_field( $vin ) );
			$vehicle = $client->get_vehicle( $vin );
			if ( is_wp_error( $vehicle ) || empty( $vehicle ) ) {
				continue;
			}
			$permalink = home_url( '/' . $post_type . '/' . $vin . '/' );
			get_template_part(
				'template-parts/content-listings-api',
				null,
				array(
					'vehicle'   => $vehicle,
					'post_type' => $post_type,
					'permalink' => $permalink,
					'loged'     => is_user_logged_in() ? 'true' : '',
				)
			);
		}
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Save vehicle fields via Intice Nexus API (API mode VDP edit modal).
	 *
	 * Expects POST: vin, nonce, and any number of vehicle fields as flat keys.
	 * Top-level fields (year, make, model, trim, price, mileage, condition, etc.)
	 * are sent directly; all others go into the "payload" sub-object.
	 *
	 * @return void
	 */
	public function api_save_vehicle(): void {
		if ( ! wps_check_current_usser() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}

		if ( ! check_ajax_referer( 'wps_api_save_vehicle', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ), 403 );
		}

		$vin = strtoupper( sanitize_text_field( wp_unslash( $_POST['vin'] ?? '' ) ) );

		if ( ! $vin || ! preg_match( '/^[A-HJ-NPR-Z0-9]{17}$/i', $vin ) ) {
			wp_send_json_error( array( 'message' => 'Invalid VIN' ) );
		}

		// Top-level API vehicle fields. body_style, fuel_type and transmission are
		// deliberately NOT here: Nexus only accepts them inside `payload` (a
		// top-level PATCH of them is rejected with "No updatable fields provided"),
		// and the VDP reads them payload-first (see resolve_vehicle_field()).
		$top_level_fields = array(
			'year',
			'make',
			'model',
			'trim',
			'condition',
			'mileage',
			'price',
			'msrp',
			'original_price',
			'price_sort',
			'stock',
			'exterior_color',
			'interior_color',
			'drivetrain',
			'certified',
			'sold',
			'use_images_list',
			'primary_image_url',
			'primary_thumb_url',
		);

		// Multi-line payload fields — preserve line breaks instead of
		// collapsing them with sanitize_text_field().
		$textarea_fields = array(
			'message',
			'information',
			'vehicle_overview',
		);

		$top     = array();
		$payload = array();

		foreach ( $_POST as $key => $value ) {
			if ( in_array( $key, array( 'action', 'vin', 'nonce' ), true ) ) {
				continue;
			}
			$clean_value = in_array( $key, $textarea_fields, true )
				? sanitize_textarea_field( wp_unslash( $value ) )
				: sanitize_text_field( wp_unslash( $value ) );
			if ( in_array( $key, $top_level_fields, true ) ) {
				$top[ $key ] = $clean_value;
			} else {
				$payload[ $key ] = $clean_value;
			}
		}

		$data = $top;
		if ( ! empty( $payload ) ) {
			$data['payload'] = $payload;
		}

		$result = \App\Components\Api\Intice_Api_Client::instance()->update_vehicle( $vin, $data );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// update_vehicle() dropped this VIN's cached copy. Re-read it now so the
		// VDP shows the edit on the next load, and refresh the lists/SRP cards that
		// embed it (the vehicle's own condition says which inventory to refresh).
		$message = __( 'Data saved successfully!', 'shopperexpress' );
		$client  = \App\Components\Api\Intice_Api_Client::instance();
		$fresh   = \App\Components\Api\Intice_Api_Client::force_fresh( fn() => $client->get_vehicle( $vin ) );

		$condition = ! is_wp_error( $fresh ) ? \App\Components\Api\Intice_Api_Client::condition_of( (array) ( $fresh['data'] ?? array() ) ) : '';
		$user      = wp_get_current_user();
		$refreshed = '' !== $condition
			? ( new \App\Components\Api\Intice_Rest() )->refresh_condition_cache( $condition, $user->user_email ?: 'unknown', (array) $fresh['data'] )
			: new \WP_Error( 'unknown_condition', 'Could not read the vehicle back from Nexus.' );

		if ( is_wp_error( $refreshed ) ) {
			// The edit itself is saved — fall back to the background (stale-while-
			// revalidate) refresh so listing pages catch up shortly.
			foreach ( array( 'listings', 'used-listings' ) as $pt ) {
				\App\Components\Api\Intice_Rest::clear_cache( $pt, false );
				\App\Components\Api\Intice_Rest::clear_cache( $pt, true );
			}

			$message .= ' ' . __( 'Listing pages will refresh shortly.', 'shopperexpress' );
		}

		wp_send_json_success( array( 'message' => $message ) );
	}

	/**
	 * Trash a vehicle via Intice Nexus API (API mode VDP edit modal).
	 *
	 * Expects POST: vin, nonce. Soft-deletes the vehicle on the Nexus side
	 * (DELETE /api/v1/vehicles/{vin}) — it disappears from the site immediately
	 * but is restored automatically on the next re-sync if still in the source feed.
	 *
	 * @return void
	 */
	public function api_delete_vehicle(): void {
		if ( ! wps_check_current_usser() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}

		if ( ! check_ajax_referer( 'wps_api_delete_vehicle', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ), 403 );
		}

		$vin = strtoupper( sanitize_text_field( wp_unslash( $_POST['vin'] ?? '' ) ) );

		if ( ! $vin || ! preg_match( '/^[A-HJ-NPR-Z0-9]{17}$/i', $vin ) ) {
			wp_send_json_error( array( 'message' => 'Invalid VIN' ) );
		}

		if ( ! class_exists( '\App\Components\Api\Intice_Api_Client' ) ) {
			wp_send_json_error( array( 'message' => 'API client not available' ) );
		}

		$result = \App\Components\Api\Intice_Api_Client::instance()->delete_vehicle( $vin );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Vehicle trashed.', 'shopperexpress' ) ) );
	}
}
