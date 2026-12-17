<?php
/**
 * API-mode equivalent of template-parts/components/payment_list_new.php
 *
 * Reads vehicle fields directly from the Intice API vehicle array instead of
 * ACF post fields. Matching logic (search_in, rule_to_show) and display logic
 * are identical to the original — only the data source changes. API-only
 * addition: dealer-added accessories (payload accessories_names /
 * accessories_prices, see \App\get_vehicle_accessories()) rendered as "+$"
 * lines above the target row, whose value includes their total.
 *
 * Description and Pop Up Details may contain `{field}` placeholders for any vehicle
 * field, see \App\replace_vehicle_fields().
 *
 * Accepts $args:
 *   vehicle   (array)  — Intice API vehicle object
 *   post_type (string) — 'listings' or 'used-listings'
 *   style     (string) — 'archive' (SRP) | '' (VDP)
 *   is_single (bool)   — true on VDP, false on SRP
 *
 * Locked and unlocked rows are both always rendered into markup (this template can
 * be served from a full-page cache, so a server-side auth check baked into the
 * cache would go stale for other visitors). Each row gets a `pay-locked` or
 * `pay-unlocked` class, and CSS shows/hides them against the `logged-in` class on
 * `<body>`, which is corrected client-side from the real auth cookie on every load.
 *
 * @package Shopperexpress
 */

$vehicle   = $args['vehicle'] ?? array();
$post_type = $args['post_type'] ?? 'listings';
$style     = ! empty( $args['style'] );
$is_single = ! empty( $args['is_single'] );

if ( empty( $vehicle ) ) {
	return;
}

$payload = $vehicle['payload'] ?? array();

// A few ACF field-name tokens (from the "Calculated Value"/"Value from field"
// select choices) don't match their Nexus payload key 1:1 — map each to the
// candidate key(s) to actually look up, tried in order.
$field_aliases = array(
	'original_price' => array( 'original_price', 'msrp' ),
	'price'          => array( 'price' ),
	'price_sort'     => array( 'price_sort' ),
	'loan_payment'   => array( 'loan_payment', 'loan_payment_sort' ),
	'lease_payment'  => array( 'lease_payment', 'lease_payment_sort' ),
);

/**
 * Resolve an ACF-field-name-style token (as picked in the "Calculated Value" /
 * "Value from field" select, or the year/make/model/trim matching rules)
 * against the raw Intice vehicle array — top-level fields first, then the
 * dealer-mapped `payload` bag. Same fallback pattern as
 * Intice_Rest::build_terms()/resolve_field(). Unlike a hardcoded allowlist,
 * this resolves ANY payload key (invoiceamount, holdback, cost, pack, ...)
 * without needing a matching map entry.
 *
 * @param string $key Lowercased field token, e.g. 'year', 'invoiceamount', 'holdback'.
 * @return string
 */
$resolve_field = function ( string $key ) use ( $vehicle, $payload, $field_aliases ) {
	foreach ( $field_aliases[ $key ] ?? array( $key ) as $candidate ) {
		$value = $vehicle[ $candidate ] ?? ( $payload[ $candidate ] ?? null );

		if ( is_scalar( $value ) && '' !== $value ) {
			return (string) $value;
		}
	}

	return '';
};

// search_in field values — same as original.
$search_in_map = array(
	1 => array( 'year' ),
	2 => array( 'make' ),
	3 => array( 'model', 'trim' ),
	4 => array( 'year', 'make' ),
	5 => array( 'year', 'make', 'model' ),
	6 => array( 'year', 'make', 'model', 'trim' ),
);

$rows = array();

while ( have_rows( 'payment_list_new', 'options' ) ) :
	the_row();

	$active       = get_sub_field( 'active' );
	$show_payment = get_sub_field( 'show_payment' );
	$start_date   = get_sub_field( 'start_date' );
	$end_date     = get_sub_field( 'end_date' );
	$custom_text  = get_sub_field( 'custom_text' );
	$current_date = date_i18n( 'Ymd' );
	$show         = $active ? ( $current_date >= $start_date && $current_date <= $end_date ) : true;

	if ( get_sub_field( 'vehicle_type' ) !== $post_type || ! $show ) :
		continue;
	endif;

	$result = true;
	$search = strtolower( (string) get_sub_field( 'search' ) );

	if ( $search ) :
		$search_in = (int) get_sub_field( 'search_in' );
		$tax       = $search_in_map[ $search_in ] ?? array();
		$rule      = (int) get_sub_field( 'rule_to_show' );

		switch ( $rule ) {
			case 1:
				$result = false;
				foreach ( $tax as $item ) {
					if ( false !== strpos( $search, strtolower( $resolve_field( $item ) ) ) ) {
						$result = true;
						break;
					}
				}
				break;

			case 2:
				$result = true;
				foreach ( $tax as $item ) {
					if ( strtolower( $resolve_field( $item ) ) === $search ) {
						$result = false;
						break;
					}
				}
				break;

			case 3:
				$tax_values = array();
				foreach ( $tax as $item ) {
					$tax_values[] = $resolve_field( $item );
				}
				$result = ! empty( $tax_values ) && strtolower( implode( ' ', $tax_values ) ) === $search;
				break;
		}
	endif;

	if ( true !== $result ) :
		continue;
	endif;

	$heading           = get_sub_field( 'heading' );
	$description       = get_sub_field( 'description' );
	$value             = get_sub_field( 'value' );
	$select_value_type = (int) get_sub_field( 'select_value_type' );

	if ( 2 === $select_value_type || 4 === $select_value_type ) {
		$calculated_key = strtolower( (string) get_sub_field( 'calculated_value' ) );
		$calculated     = (int) $resolve_field( $calculated_key );
		$operand        = 2 === $select_value_type
			? (int) $value
			: (int) $resolve_field( strtolower( (string) get_sub_field( 'calculated_field' ) ) );

		switch ( get_sub_field( 'operator' ) ) {
			case 'Subtract':
				$value = $calculated - $operand;
				break;
			case 'Add':
				$value = $calculated + $operand;
				break;
		}

		$value = ( ! empty( $value ) && (int) $value > 0 ) ? $value : null;

	} elseif ( 3 === $select_value_type || 5 === $select_value_type ) {
		$from_key   = strtolower( (string) get_sub_field( 'value_from_field' ) );
		$from_value = (int) $resolve_field( $from_key );
		$value_1    = 5 === $select_value_type
			? (int) get_sub_field( 'value_1' )
			: (int) $resolve_field( strtolower( (string) get_sub_field( 'calculated_field_1' ) ) );
		$condition  = false;

		switch ( get_sub_field( 'operator_1' ) ) {
			case '>':
				$condition = $from_value > $value_1;
				break;
			case '<':
				$condition = $from_value < $value_1;
				break;
			case '=':
				$condition = $from_value === $value_1;
				break;
			case '!=':
				$condition = $from_value !== $value_1;
				break;
		}

		if ( $condition ) {
			$calculated_key = strtolower( (string) get_sub_field( 'calculated_value' ) );
			$calculated     = (int) $resolve_field( $calculated_key );
			$operand        = 3 === $select_value_type
				? (int) $value
				: (int) $resolve_field( strtolower( (string) get_sub_field( 'calculated_field' ) ) );

			switch ( get_sub_field( 'operator' ) ) {
				case 'Subtract':
					$value = $calculated - $operand;
					break;
				case 'Add':
					$value = $calculated + $operand;
					break;
			}

			$value = ( ! empty( $value ) && (int) $value > 0 ) ? $value : null;
		} else {
			$value = $custom_text;
		}
	}

	$show_block = $is_single ? get_sub_field( 'show_on_vdp' ) : get_sub_field( 'show_on_srp' );

	if ( ! $value || ! $heading || ! $show_block ) :
		continue;
	endif;

	// Both locked and unlocked rows are always rendered — this markup can be served
	// from a full-page cache, so the actual show/hide decision is made purely with
	// CSS against the real-time "logged-in" class the client sets from its own cookie.
	$auth_class = '';
	if ( 'locked' === $show_payment ) {
		$auth_class = ' pay-locked';
	} elseif ( 'unlocked' === $show_payment ) {
		$auth_class = ' pay-unlocked';
	}

	$get_style = get_sub_field( ( $is_single ? 'vdp_' : 'srp_' ) . 'style' );
	$style_row = array();

	if ( isset( $get_style['padding_top'] ) && '' !== $get_style['padding_top'] ) {
		$style_row[] = 'padding-top:' . $get_style['padding_top'] . 'px;';
	}
	if ( isset( $get_style['padding_bottom'] ) && '' !== $get_style['padding_bottom'] ) {
		$style_row[] = 'padding-bottom:' . $get_style['padding_bottom'] . 'px;';
	}
	if ( isset( $get_style['min_height'] ) && '' !== $get_style['min_height'] ) {
		$style_row[] = 'min-height:' . $get_style['min_height'] . 'px;';
	}

	$show_symbol = get_sub_field( 'show_symbol' );

	$rows[] = array(
		'value'               => $value,
		'heading'             => $heading,
		'description'         => (string) $description,
		'pop_up_details'      => (string) get_sub_field( 'pop_up_details' ),
		'auth_class'          => $auth_class,
		'small'               => (bool) get_sub_field( 'small_pricing_block' ),
		'cross_heading'       => (bool) get_sub_field( 'cross_heading' ),
		'show_symbol'         => ! empty( $show_symbol ) && 'none' !== $show_symbol ? $show_symbol : '',
		'style_row_attr'      => ! empty( $style_row ) ? ' style="' . implode( '', $style_row ) . '"' : '',
		'title_style'         => ! empty( $get_style['title'] ) ? build_style_attr( $get_style['title'] ) : '',
		'description_style'   => ! empty( $get_style['description'] ) ? build_style_attr( $get_style['description'] ) : '',
		'price_style'         => ! empty( $get_style['price'] ) ? build_style_attr( $get_style['price'] ) : '',
		'include_accessories' => (bool) get_sub_field( 'include_accessories' ),
		'is_accessory'        => false,
	);

endwhile;

/*
 * Dealer-added accessories (Nexus payload accessories_names / accessories_prices):
 * one "+$699" line per accessory, rendered right above the target row, whose
 * value then includes their total. Targets are the rows ticked "Include
 * accessories". A visitor no ticked row reaches gets the last pricing row (not
 * a small one) they can see instead — worked out separately for logged-out
 * (pay-locked) and logged-in (pay-unlocked) visitors, since each sees a
 * different set of rows. When one shared row is the target for only one of the
 * two, it is rendered twice: with the accessories for that audience, without
 * them for the other. Only a numeric, not struck-through row can be a target:
 * when that last row is "Call for Price" or crossed out, that audience gets no
 * accessory lines rather than lines that aren't added to any price.
 */
$accessories   = \App\get_vehicle_accessories( $vehicle );
$audiences_for = static function ( string $auth_class ): array {
	if ( ' pay-locked' === $auth_class ) {
		return array( 'guest' );
	}

	return ' pay-unlocked' === $auth_class ? array( 'member' ) : array( 'guest', 'member' );
};

$auth_class_for = static function ( array $audiences ): string {
	if ( 2 === count( $audiences ) ) {
		return '';
	}

	return in_array( 'guest', $audiences, true ) ? ' pay-locked' : ' pay-unlocked';
};

// Row index => audiences that see the accessories above it.
$accessory_targets = array();

if ( ! empty( $accessories['items'] ) ) {
	$covered = array();

	foreach ( $rows as $index => $row ) {
		if ( $row['include_accessories'] && is_numeric( $row['value'] ) ) {
			$accessory_targets[ $index ] = $audiences_for( $row['auth_class'] );
			$covered                     = array_merge( $covered, $accessory_targets[ $index ] );
		}
	}

	$last = array();

	foreach ( $rows as $index => $row ) {
		if ( $row['small'] ) {
			continue;
		}

		foreach ( array_diff( $audiences_for( $row['auth_class'] ), $covered ) as $audience ) {
			$last[ $audience ] = $index;
		}
	}

	foreach ( $last as $audience => $index ) {
		if ( is_numeric( $rows[ $index ]['value'] ) && ! $rows[ $index ]['cross_heading'] ) {
			$accessory_targets[ $index ][] = $audience;
		}
	}
}

$price_class = $style ? 'price-spr' : 'market-price';

$render_row = static function ( array $row ) use ( $style, $price_class, $resolve_field ): string {
	$value = $row['value'];

	$row['description']    = \App\replace_vehicle_fields( $row['description'], $resolve_field );
	$row['pop_up_details'] = \App\replace_vehicle_fields( $row['pop_up_details'], $resolve_field, true );

	if ( is_numeric( $value ) ) {
		$formatted_value = $row['show_symbol'] . '$' . number_format( (int) $value );
		if ( $row['cross_heading'] ) {
			$formatted_value = '<s>' . $formatted_value . '</s>';
		}
	} else {
		$formatted_value = $value;
	}

	// Configured rows always open the pop-up (as before); an accessory only when it has pop-up text.
	$has_popup = ! $row['is_accessory'] || '' !== $row['pop_up_details'];
	$show_desc = ! $row['small'] && ( ! $row['is_accessory'] || '' !== $row['description'] );

	ob_start();
	?>
	<li class="show<?php echo esc_attr( $row['auth_class'] ); ?><?php echo $row['small'] ? ' text--sm' : ''; ?><?php echo $row['is_accessory'] ? ' accessory' : ''; ?>"<?php echo $row['style_row_attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
		<?php if ( $has_popup ) : ?>
		<a href="#" data-content="<?php echo esc_attr( wp_json_encode( wp_kses_post( $row['pop_up_details'] ) ) ); ?>" data-bs-toggle="modal" data-bs-target="#popUpDetails">
		<?php else : ?>
		<a>
		<?php endif; ?>
			<?php if ( $style ) : ?>
				<strong class="dt"<?php echo $row['title_style']; // phpcs:ignore ?>><?php echo esc_html( $row['heading'] ); ?></strong>
			<?php else : ?>
				<div class="text-holder">
					<h4 class="h3"<?php echo $row['title_style']; // phpcs:ignore ?>><?php echo esc_html( $row['heading'] ); ?></h4>
					<?php if ( $show_desc ) : ?>
						<p<?php echo $row['description_style']; // phpcs:ignore ?>><?php echo esc_html( $row['description'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<strong class="price">
				<span class="<?php echo esc_attr( $price_class ); ?>"<?php echo $row['price_style']; // phpcs:ignore ?>>
					<?php echo $formatted_value; // phpcs:ignore ?>
				</span>
			</strong>
		</a>
	</li>
	<?php
	return (string) ob_get_clean();
};

// The accessory lines, then the target row with their total added, for one audience set.
// The lines take the ACF style of the row above them (a regular middle row such as
// "Processing Fee"), or the target row's own style when there is no row above it.
$render_with_accessories = static function ( array $row, string $auth_class, ?array $style_from ) use ( $accessories, $render_row ): string {
	$html       = '';
	$style_from = $style_from ?? $row;

	foreach ( $accessories['items'] as $item ) {
		$html .= $render_row(
			array(
				'value'             => $item['price'],
				'heading'           => $item['name'],
				'description'       => $item['description'],
				'pop_up_details'    => $item['pop_up_details'],
				'auth_class'        => $auth_class,
				'small'             => $row['small'],
				'cross_heading'     => false,
				'show_symbol'       => '+',
				'style_row_attr'    => $style_from['style_row_attr'],
				'title_style'       => $style_from['title_style'],
				'description_style' => $style_from['description_style'],
				'price_style'       => $style_from['price_style'],
				'is_accessory'      => true,
			)
		);
	}

	if ( is_numeric( $row['value'] ) ) {
		$row['value'] = (int) $row['value'] + $accessories['total'];
	}

	$row['auth_class'] = $auth_class;

	return $html . $render_row( $row );
};

$html_1 = '';
$html_2 = '';

// Last rendered row per list (main / small), the style source for accessory lines.
$prev_row = array(
	0 => null,
	1 => null,
);

foreach ( $rows as $index => $row ) {
	$list = $row['small'] ? 1 : 0;

	if ( ! isset( $accessory_targets[ $index ] ) ) {
		$html = $render_row( $row );
	} else {
		$row_audiences = $audiences_for( $row['auth_class'] );
		$with          = array_values( array_intersect( $row_audiences, $accessory_targets[ $index ] ) );
		$without       = array_values( array_diff( $row_audiences, $with ) );
		$html          = $render_with_accessories( $row, $auth_class_for( $with ), $prev_row[ $list ] );

		if ( ! empty( $without ) ) {
			$row['auth_class'] = $auth_class_for( $without );
			$html             .= $render_row( $row );
		}
	}

	$prev_row[ $list ] = $row;

	if ( $row['small'] ) {
		$html_2 .= $html;
	} else {
		$html_1 .= $html;
	}
}

echo $html_1; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

if ( $html_2 ) :
	?>
	</ul>
	<ul class="payment-info">
	<?php
	echo $html_2; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
endif;
