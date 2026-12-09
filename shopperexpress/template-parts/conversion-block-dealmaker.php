<?php
/**
 * Conversion Block — "dealmaker" style of the payment button (button_4 layout).
 *
 * Rendered from template-parts/conversion-block.php inside the `buttons_conversion`
 * row loop, so the layout's sub fields are read with get_sub_field() here.
 * Every visible string is editable in Listings options → Conversion Block →
 * Payment button → "Dealmaker style"; fields never saved fall back to the defaults below.
 *
 * @package Shopperexpress
 *
 * @param array $args {
 *     @type string     $identifier    Page-unique id of the vehicle (post ID or VIN).
 *     @type int|string $dm_post_id       Vehicle post ID (CPT mode).
 *     @type string     $dm_post_type     Vehicle post type.
 *     @type string     $vin           Vehicle VIN.
 *     @type bool       $is_api        Whether the site runs in API mode.
 *     @type array|null $api_vehicle   Nexus vehicle (API mode).
 *     @type mixed      $loan_payment  Monthly finance payment.
 *     @type mixed      $lease_payment Monthly lease payment.
 *     @type bool       $show_finance  Layout "Show Finance" toggle.
 *     @type bool       $show_lease    Layout "Show Lease" toggle.
 *     @type string[]   $events        Layout "Events" (JS run by the main button).
 *     @type string     $events_finance Ready-made onclick attribute for the finance column.
 *     @type string     $events_lease  Ready-made onclick attribute for the lease column.
 *     @type string     $classes       Extra wrapper classes (e.g. desktop-button).
 * }
 */

$identifier   = (string) ( $args['identifier'] ?? '' );
$dm_post_id   = $args['post_id'] ?? 0;
$dm_post_type = $args['post_type'] ?? '';
$vin          = $args['vin'] ?? '';
$is_api       = ! empty( $args['is_api'] );
$api_vehicle  = is_array( $args['api_vehicle'] ?? null ) ? $args['api_vehicle'] : array();
$show_finance = ! empty( $args['show_finance'] );
$show_lease   = ! empty( $args['show_lease'] );
$events       = array_filter( (array) ( $args['events'] ?? array() ) );

if ( ! function_exists( 'wps_dm_field' ) ) {
	/**
	 * Layout sub field with a default for values that were never saved.
	 *
	 * A field saved empty stays empty (so editors can hide a line); only `null`,
	 * which ACF returns for rows created before the field existed, gets the default.
	 *
	 * @param string $name    Sub field name.
	 * @param string $fallback Default text.
	 * @return string
	 */
	function wps_dm_field( $name, $fallback = '' ) {
		$value = get_sub_field( $name );

		return null === $value ? $fallback : (string) $value;
	}

	/**
	 * Parse a stored money/number value ("$5,398", "5398.00", "8.64%") to a float.
	 *
	 * @param mixed $value Raw value.
	 * @return float|null Null when there is no number.
	 */
	function wps_dm_number( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}

		$clean = preg_replace( '/[^\d.\-]/', '', (string) $value );

		return ( '' === $clean || ! is_numeric( $clean ) ) ? null : (float) $clean;
	}

	/**
	 * Format a dollar amount: cents only when there are any ($445.36, $267, $0.20).
	 *
	 * @param mixed $value    Raw value.
	 * @param bool  $keep_zero Whether 0 is a real value ($0 security deposit) or "no data".
	 * @return string Empty string when there is no value.
	 */
	function wps_dm_money( $value, $keep_zero = false ) {
		$number = wps_dm_number( $value );

		if ( null === $number || ( ! $keep_zero && 0.0 === $number ) ) {
			return '';
		}

		$decimals = ( abs( $number - round( $number ) ) > 0.004 ) ? 2 : 0;

		return '$' . number_format( $number, $decimals );
	}

	/**
	 * Format a plain number (term, APR, mileage): no trailing zeros.
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty string when there is no value.
	 */
	function wps_dm_plain( $value ) {
		$number = wps_dm_number( $value );

		if ( null === $number || 0.0 === $number ) {
			return '';
		}

		if ( abs( $number - round( $number ) ) < 0.0001 ) {
			return number_format( $number );
		}

		// 8.60 → 8.6, 8.64 → 8.64.
		return rtrim( number_format( $number, 2 ), '0' );
	}

	/**
	 * Replace {tokens} in an editor-written template.
	 *
	 * Returns '' when any token used has no value, so a line like
	 * "{loanterm} months · {loanapr}% est. APR" disappears instead of rendering
	 * " months · % est. APR" for a vehicle without finance data.
	 *
	 * @param string $template Template text (basic HTML allowed).
	 * @param array  $tokens   Token name => formatted value.
	 * @return string Sanitized HTML.
	 */
	function wps_dm_render( $template, array $tokens ) {
		$template = trim( (string) $template );

		if ( '' === $template ) {
			return '';
		}

		$missing = false;
		$output  = preg_replace_callback(
			'/\{([a-z_]+)\}/',
			function ( $matches ) use ( $tokens, &$missing ) {
				if ( ! array_key_exists( $matches[1], $tokens ) ) {
					return $matches[0];
				}

				if ( '' === (string) $tokens[ $matches[1] ] ) {
					$missing = true;
				}

				return esc_html( (string) $tokens[ $matches[1] ] );
			},
			$template
		);

		return $missing ? '' : wp_kses_post( $output );
	}

	/**
	 * Read a vehicle value in either CPT mode (ACF field) or API mode (Nexus payload).
	 *
	 * @param string     $name        Field name.
	 * @param int|string $dm_post_id     Post ID.
	 * @param bool       $is_api      API mode.
	 * @param array      $api_vehicle Nexus vehicle.
	 * @return mixed
	 */
	function wps_dm_vehicle_value( $name, $dm_post_id, $is_api, array $api_vehicle ) {
		if ( $is_api ) {
			$payload = $api_vehicle['payload'] ?? array();
			$value   = $api_vehicle[ $name ] ?? '';

			return ( '' !== $value && null !== $value ) ? $value : ( $payload[ $name ] ?? '' );
		}

		return get_field( $name, $dm_post_id );
	}
}

$vehicle = function ( $name ) use ( $dm_post_id, $is_api, $api_vehicle ) {
	return wps_dm_vehicle_value( $name, $dm_post_id, $is_api, $api_vehicle );
};

$loan_payment  = $show_finance ? wps_dm_number( $args['loan_payment'] ?? '' ) : null;
$lease_payment = $show_lease ? wps_dm_number( $args['lease_payment'] ?? '' ) : null;
$loan_payment  = $loan_payment ? $loan_payment : null;
$lease_payment = $lease_payment ? $lease_payment : null;

$price = $vehicle( 'price' );
if ( ! wps_dm_number( $price ) ) {
	$price = $vehicle( 'price_sort' );
}

$down_payment = $vehicle( 'down_payment' );
$lease_term   = wps_dm_number( $vehicle( 'leaseterm' ) );
$lease_total  = ( $lease_payment && $lease_term ) ? $lease_payment * $lease_term : null;

$tokens = array(
	'price'            => wps_dm_money( $price ),
	'loan_payment'     => wps_dm_money( $loan_payment ),
	'loanterm'         => wps_dm_plain( $vehicle( 'loanterm' ) ),
	'loanapr'          => wps_dm_plain( $vehicle( 'loanapr' ) ),
	'down_payment'     => wps_dm_money( $down_payment, true ),
	'totalofpmts'      => wps_dm_money( $vehicle( 'totalofpmts' ) ),
	'lease_payment'    => wps_dm_money( $lease_payment ),
	'leaseterm'        => wps_dm_plain( $lease_term ),
	'lease_total'      => wps_dm_money( $lease_total ),
	// The feed has no separate lease "due at signing": it is the vehicle's down payment.
	'due_at_signing'   => wps_dm_money( $down_payment, true ),
	'lease_miles'      => trim( wps_dm_field( 'dm_lease_miles', '10,000' ) ),
	'security_deposit' => wps_dm_money( wps_dm_field( 'dm_security_deposit', '0' ), true ),
	'excess_mile_fee'  => wps_dm_money( wps_dm_field( 'dm_excess_mile_fee', '0.20' ), true ),
	'year'             => (string) $vehicle( 'year' ),
	'make'             => (string) $vehicle( 'make' ),
	'model'            => (string) $vehicle( 'model' ),
	'trim'             => (string) $vehicle( 'trim' ),
);

$has_finance = (bool) $loan_payment;
$has_lease   = (bool) $lease_payment;

// Read before the detail repeaters below move the row pointer.
$loan_header  = (string) get_sub_field( 'loan_header' );
$lease_header = (string) get_sub_field( 'lease_header' );
$loan_header  = '' !== trim( $loan_header ) ? $loan_header : __( 'Finance', 'shopperexpress' );
$lease_header = '' !== trim( $lease_header ) ? $lease_header : __( 'Lease', 'shopperexpress' );

$finance_rows = array();
if ( have_rows( 'dm_details_finance_rows' ) ) {
	while ( have_rows( 'dm_details_finance_rows' ) ) {
		the_row();
		$finance_rows[] = array( get_sub_field( 'label' ), get_sub_field( 'value' ) );
	}
} else {
	$finance_rows = array(
		array( __( 'Selling Price:', 'shopperexpress' ), '{price}' ),
		array( __( 'Term:', 'shopperexpress' ), '{loanterm} months' ),
		array( __( 'Estimated APR:', 'shopperexpress' ), '{loanapr}%' ),
		array( __( 'Down Payment:', 'shopperexpress' ), '{down_payment}' ),
		array( __( 'Total Installment Cost:', 'shopperexpress' ), '{totalofpmts}' ),
	);
}

$lease_rows = array();
if ( have_rows( 'dm_details_lease_rows' ) ) {
	while ( have_rows( 'dm_details_lease_rows' ) ) {
		the_row();
		$lease_rows[] = array( get_sub_field( 'label' ), get_sub_field( 'value' ) );
	}
} else {
	$lease_rows = array(
		array( __( 'Due at Signing:', 'shopperexpress' ), '{due_at_signing}' ),
		array( __( 'Security Deposit:', 'shopperexpress' ), '{security_deposit}' ),
		array( __( 'Total Scheduled Payments:', 'shopperexpress' ), '{lease_total}' ),
	);
}

$finance_summary = wps_dm_render( wps_dm_field( 'dm_finance_summary', '{loanterm} months · {loanapr}% est. APR' ), $tokens );
$lease_summary   = wps_dm_render( wps_dm_field( 'dm_lease_summary', '{leaseterm} months · {lease_miles} mi/yr' ), $tokens );
$finance_terms   = $has_finance ? wps_dm_render( wps_dm_field( 'dm_finance_terms', '<strong>Finance terms.</strong> {down_payment} down · {totalofpmts} total installment cost.' ), $tokens ) : '';
$lease_terms     = $has_lease ? wps_dm_render( wps_dm_field( 'dm_lease_terms', '<strong>Lease terms.</strong> Closed-end lease · {due_at_signing} due at signing · {security_deposit} security deposit · {lease_total} in scheduled payments · {excess_mile_fee} per excess mile.' ), $tokens ) : '';

$dm_title      = wps_dm_field( 'dm_title', __( 'Estimated payments', 'shopperexpress' ) );
$button_text   = (string) get_sub_field( 'primary_button_text' );
$button_url    = trim( wps_dm_field( 'dm_button_url', '' ) );
$button_url    = $button_url ? get_url_with_fields( $is_api ? $vin : $dm_post_id, '-' . $dm_post_type, $button_url ) : '';
$button_events = $events ? implode( ' ', $events ) : '';

$per_month             = wps_dm_field( 'dm_per_month', '/mo.' );
$no_payment_label      = wps_dm_field( 'dm_no_payment_label', __( 'Personalize', 'shopperexpress' ) );
$no_payment_text       = wps_dm_field( 'dm_no_payment_text', __( 'My Payment', 'shopperexpress' ) );
$close_label           = wps_dm_field( 'dm_close_label', __( 'Close', 'shopperexpress' ) );
$details_finance_title = wps_dm_field( 'dm_details_finance_title', __( 'Finance', 'shopperexpress' ) );
$details_lease_title   = wps_dm_field( 'dm_details_lease_title', __( 'Lease', 'shopperexpress' ) );
$details_title         = wps_dm_field( 'dm_details_title', __( 'Estimated Payment Details', 'shopperexpress' ) );
$details_intro         = wps_dm_field( 'dm_details_intro', __( 'Payments are estimates and may vary based on credit approval, taxes, fees, incentives, trade value and lender terms.', 'shopperexpress' ) );
$details_subtitle      = wps_dm_render( wps_dm_field( 'dm_details_lease_subtitle', '{leaseterm}-month closed-end lease' ), $tokens );
$details_notes         = array_filter(
	array_map(
		function ( $line ) use ( $tokens ) {
			return wps_dm_render( $line, $tokens );
		},
		preg_split( '/\R/', wps_dm_field( 'dm_details_lease_notes', "{lease_miles} miles/year\n{excess_mile_fee} per excess mile" ) )
	)
);
$details_footer        = wps_dm_field( 'dm_details_footer', 'For additional lease information, call toll-free: <a href="tel:+18337754777">1-833-775-4777</a>.' );

$render_rows = function ( array $rows ) use ( $tokens ) {
	$out = '';
	foreach ( $rows as $row ) {
		$value = wps_dm_render( (string) $row[1], $tokens );
		if ( '' === $value ) {
			continue;
		}
		$out .= '<div><dt>' . wp_kses_post( (string) $row[0] ) . '</dt> <dd>' . $value . '</dd></div>';
	}
	return $out;
};

$finance_details = $has_finance ? $render_rows( $finance_rows ) : '';
$lease_details   = $has_lease ? $render_rows( $lease_rows ) : '';

$dialog_id      = 'dm-details-' . sanitize_html_class( $identifier );
$vehicle_name   = trim( implode( ' ', array_filter( array( $tokens['year'], $tokens['make'], $tokens['model'], $tokens['trim'] ) ) ) );
$has_details    = $finance_details || $lease_details;
$events_finance = $args['events_finance'] ?? '';
$events_lease   = $args['events_lease'] ?? '';
?>
<div class="widget--dm <?php echo esc_attr( $args['classes'] ?? '' ); ?>">
	<div class="widget--dm__body">
		<div class="widget--dm__heading">
			<?php if ( $dm_title ) : ?>
				<p class="widget--dm__title"><?php echo esc_html( $dm_title ); ?></p>
			<?php endif; ?>
			<?php if ( $has_details ) : ?>
				<button class="widget--dm__info" type="button" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $dialog_id ); ?>"
					aria-label="<?php echo esc_attr( trim( $details_title . ' ' . $vehicle_name ) ); ?>"
					onclick="event.preventDefault();event.stopPropagation();document.getElementById('<?php echo esc_js( $dialog_id ); ?>').showModal();">
					<span aria-hidden="true">i</span>
				</button>
			<?php endif; ?>
		</div>

		<?php if ( $has_finance || $has_lease ) : ?>
			<div class="widget--dm__estimates">
				<?php if ( $has_finance ) : ?>
					<div class="widget--dm__col"<?php echo $events_finance; // phpcs:ignore WordPress.Security.EscapeOutput -- ready-made onclick attribute from conversion-block.php, same as the classic style. ?>>
						<p class="widget--dm__label"><?php echo esc_html( $loan_header ); ?></p>
						<p class="widget--dm__amount"><strong class="finance-num"><?php echo esc_html( $tokens['loan_payment'] ); ?></strong>
						<?php
						if ( $per_month ) :
							?>
							<span><?php echo esc_html( $per_month ); ?></span><?php endif; ?></p>
						<?php if ( $finance_summary ) : ?>
							<p class="widget--dm__term"><?php echo $finance_summary; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitized in wps_dm_render(). ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( $has_lease ) : ?>
					<div class="widget--dm__col"<?php echo $events_lease; // phpcs:ignore WordPress.Security.EscapeOutput -- ready-made onclick attribute from conversion-block.php, same as the classic style. ?>>
						<p class="widget--dm__label"><?php echo esc_html( $lease_header ); ?></p>
						<p class="widget--dm__amount"><strong class="lease-num"><?php echo esc_html( $tokens['lease_payment'] ); ?></strong>
						<?php
						if ( $per_month ) :
							?>
							<span><?php echo esc_html( $per_month ); ?></span><?php endif; ?></p>
						<?php if ( $lease_summary ) : ?>
							<p class="widget--dm__term"><?php echo $lease_summary; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitized in wps_dm_render(). ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<div class="widget--dm__estimates">
				<div class="widget--dm__col">
					<p class="widget--dm__label"><?php echo esc_html( $no_payment_label ); ?></p>
					<p class="widget--dm__amount"><strong><?php echo esc_html( $no_payment_text ); ?></strong></p>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $finance_terms || $lease_terms ) : ?>
			<div class="widget--dm__disclosure">
				<?php if ( $finance_terms ) : ?>
					<p><?php echo $finance_terms; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitized in wps_dm_render(). ?></p>
				<?php endif; ?>
				<?php if ( $lease_terms ) : ?>
					<p><?php echo $lease_terms; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitized in wps_dm_render(). ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $button_text ) : ?>
			<?php if ( $button_url ) : ?>
				<a class="widget--dm__button" href="<?php echo esc_url( $button_url ); ?>" data-asc-type="banner"
					<?php
					if ( $button_events ) :
						?>
						onclick="<?php echo esc_attr( $button_events ); ?>"<?php endif; ?>><?php echo esc_html( $button_text ); ?></a>
			<?php else : ?>
				<button class="widget--dm__button" type="button" data-asc-type="banner"
					<?php
					if ( $button_events ) :
						?>
						onclick="<?php echo esc_attr( $button_events ); ?>"<?php endif; ?>><?php echo esc_html( $button_text ); ?></button>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<?php if ( $has_details ) : ?>
		<dialog class="widget--dm__dialog" id="<?php echo esc_attr( $dialog_id ); ?>" onclick="if(event.target===this){this.close();}">
			<div class="widget--dm__dialog-content">
				<div class="widget--dm__dialog-header">
					<p class="widget--dm__dialog-title"><?php echo esc_html( $details_title ); ?></p>
					<button class="widget--dm__close" type="button" aria-label="<?php echo esc_attr( $close_label ); ?>" onclick="this.closest('dialog').close();">
						<span aria-hidden="true">&times;</span>
					</button>
				</div>
				<?php if ( $vehicle_name ) : ?>
					<p class="widget--dm__dialog-vehicle"><?php echo esc_html( $vehicle_name ); ?></p>
				<?php endif; ?>
				<?php if ( $details_intro ) : ?>
					<p class="widget--dm__dialog-intro"><?php echo wp_kses_post( $details_intro ); ?></p>
				<?php endif; ?>

				<?php if ( $finance_details ) : ?>
					<div class="widget--dm__section">
						<p class="widget--dm__section-title"><?php echo esc_html( $details_finance_title ); ?></p>
						<dl><?php echo $finance_details; // phpcs:ignore WordPress.Security.EscapeOutput -- built from wp_kses_post()/wps_dm_render() output. ?></dl>
					</div>
				<?php endif; ?>

				<?php if ( $lease_details ) : ?>
					<div class="widget--dm__section">
						<p class="widget--dm__section-title"><?php echo esc_html( $details_lease_title ); ?></p>
						<?php if ( $details_subtitle ) : ?>
							<p><?php echo $details_subtitle; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitized in wps_dm_render(). ?></p>
						<?php endif; ?>
						<dl><?php echo $lease_details; // phpcs:ignore WordPress.Security.EscapeOutput -- built from wp_kses_post()/wps_dm_render() output. ?></dl>
						<?php foreach ( $details_notes as $note ) : ?>
							<p><?php echo $note; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitized in wps_dm_render(). ?></p>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( $details_footer && $lease_details ) : ?>
					<p class="widget--dm__dialog-footer"><?php echo wp_kses_post( $details_footer ); ?></p>
				<?php endif; ?>
			</div>
		</dialog>
	<?php endif; ?>
</div>
