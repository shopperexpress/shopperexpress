<?php
/**
 * Template part for displaying payment list
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/
 *
 * @package Shopperexpress
 */

$post_id   = ! empty( $args['post_id'] ) ? $args['post_id'] : get_the_id();
$post_type = ! empty( $args['post_type'] ) ? $args['post_type'] : get_post_type( $post_id );
$style     = ! empty( $args['style'] );
$is_single = ! empty( $args['is_single'] );
$html_1    = '';
$html_2    = '';

// search_in field values.
$search_in_map = array(
	1 => array( 'year' ),
	2 => array( 'make' ),
	3 => array( 'model', 'trim' ),
	4 => array( 'year', 'make' ),
	5 => array( 'year', 'make', 'model' ),
	6 => array( 'year', 'make', 'model', 'trim' ),
);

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
		$tax       = isset( $search_in_map[ $search_in ] ) ? $search_in_map[ $search_in ] : array();
		$rule      = (int) get_sub_field( 'rule_to_show' );

		switch ( $rule ) {
			case 1:
				$result = false;
				foreach ( $tax as $item ) {
					if ( false !== strpos( $search, strtolower( (string) get_field( $item, $post_id ) ) ) ) {
						$result = true;
						break;
					}
				}
				break;

			case 2:
				$result = true;
				foreach ( $tax as $item ) {
					if ( strtolower( (string) get_field( $item, $post_id ) ) === $search ) {
						$result = false;
						break;
					}
				}
				break;

			case 3:
				$tax_values = array();
				foreach ( $tax as $item ) {
					$tax_values[] = (string) get_field( $item, $post_id );
				}
				$result = ! empty( $tax_values ) && strtolower( implode( ' ', $tax_values ) ) === $search;
				break;
		}
	endif;

	if ( true !== $result ) :
		continue;
	endif;

	$heading           = get_sub_field( 'heading' );
	$resolve_field     = static fn( string $key ) => get_field( $key, $post_id );
	$description       = \App\replace_vehicle_fields( (string) get_sub_field( 'description' ), $resolve_field );
	$pop_up_details    = \App\replace_vehicle_fields( (string) get_sub_field( 'pop_up_details' ), $resolve_field, true );
	$value             = get_sub_field( 'value' );
	$select_value_type = (int) get_sub_field( 'select_value_type' );

	if ( 2 === $select_value_type || 4 === $select_value_type ) {
		$calculated_value = (int) get_field( strtolower( (string) get_sub_field( 'calculated_value' ) ), $post_id );
		$operand          = 2 === $select_value_type
			? (int) $value
			: (int) get_field( strtolower( (string) get_sub_field( 'calculated_field' ) ), $post_id );

		switch ( get_sub_field( 'operator' ) ) {
			case 'Subtract':
				$value = $calculated_value - $operand;
				break;
			case 'Add':
				$value = $calculated_value + $operand;
				break;
		}

		$value = ( ! empty( $value ) && (int) $value > 0 ) ? $value : null;

	} elseif ( 3 === $select_value_type || 5 === $select_value_type ) {
		$value_from_field = (int) get_field( strtolower( (string) get_sub_field( 'value_from_field' ) ), $post_id );
		$value_1          = (int) get_sub_field( 'value_1' );
		$value_1          = 5 === $select_value_type
			? (int) $value_1
			: (int) get_field( strtolower( (string) get_sub_field( 'calculated_field_1' ) ), $post_id );
		$condition        = false;

		switch ( get_sub_field( 'operator_1' ) ) {
			case '>':
				$condition = $value_from_field > $value_1;
				break;
			case '<':
				$condition = $value_from_field < $value_1;
				break;
			case '=':
				$condition = $value_from_field === $value_1;
				break;
			case '!=':
				$condition = $value_from_field !== $value_1;
				break;
		}

		if ( $condition ) {
			$calculated_value = (int) get_field( strtolower( (string) get_sub_field( 'calculated_value' ) ), $post_id );
			$operand          = 3 === $select_value_type
				? (int) $value
				: (int) get_field( strtolower( (string) get_sub_field( 'calculated_field' ) ), $post_id );

			switch ( get_sub_field( 'operator' ) ) {
				case 'Subtract':
					$value = $calculated_value - $operand;
					break;
				case 'Add':
					$value = $calculated_value + $operand;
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

	// Locked and unlocked rows are both always rendered — this markup can be served
	// from a full-page cache, so the show/hide decision is made purely with CSS
	// against the real-time "logged-in" class the client sets from its own cookie.
	$auth_class = '';
	if ( 'locked' === $show_payment ) {
		$auth_class = ' pay-locked';
	} elseif ( 'unlocked' === $show_payment ) {
		$auth_class = ' pay-unlocked';
	}

	$get_style = get_sub_field( ( is_single() ? 'vdp_' : 'srp_' ) . 'style' );
	$style_row = array();

	if ( ! empty( $get_style['padding_top'] ) || 0 <= $get_style['padding_top'] ) {
		$style_row[] = 'padding-top:' . $get_style['padding_top'] . 'px;';
	}

	if ( ! empty( $get_style['padding_bottom'] ) || 0 <= $get_style['padding_bottom'] ) {
		$style_row[] = 'padding-bottom:' . $get_style['padding_bottom'] . 'px;';
	}
	if ( isset( $get_style['min_height'] ) && '' !== $get_style['min_height'] ) {
		$style_row[] = 'min-height:' . $get_style['min_height'] . 'px;';
	}
	if ( ! empty( $style_row ) ) {
		$style_row = ' style="' . implode( '', $style_row ) . '"';
	}

	foreach ( array( 'title', 'description', 'price' ) as $key ) {
		${$key . '_style'} = ! empty( $get_style[ $key ] )
		? build_style_attr( $get_style[ $key ] )
		: '';
	}

	$show_symbol         = get_sub_field( 'show_symbol' );
	$show_symbol         = ! empty( $show_symbol ) && 'none' !== $show_symbol ? $show_symbol : '';
	$small_pricing_block = get_sub_field( 'small_pricing_block' );
	if ( is_numeric( $value ) ) {
		$formatted_value = $show_symbol . '$' . number_format( (int) $value );
		if ( get_sub_field( 'cross_heading' ) ) {
			$formatted_value = '<s>' . $formatted_value . '</s>';
		}
	} else {
		$formatted_value = $value;
	}
	$price_class = $style ? 'price-spr' : 'market-price';

	ob_start();
	?>
	<li class="show<?php echo esc_attr( $auth_class ); ?><?php echo $small_pricing_block ? ' text--sm' : ''; ?>" <?php echo ! is_array( $style_row ) ? $style_row : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>>
		<a href="#" data-content="<?php echo esc_attr( wp_json_encode( wp_kses_post( $pop_up_details ) ) ); ?>" data-bs-toggle="modal" data-bs-target="#popUpDetails">
			<?php if ( $style ) : ?>
				<strong class="dt" <?php echo $title_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>><?php echo esc_html( $heading ); ?></strong>
			<?php else : ?>
				<div class="text-holder">
					<h4 class="h3" <?php echo $title_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>><?php echo esc_html( $heading ); ?></h4>
					<?php if ( ! $small_pricing_block ) : ?>
						<p <?php echo $description_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>><?php echo esc_html( $description ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<strong class="price">
				<span class="<?php echo esc_attr( $price_class ); ?>"<?php echo $price_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>>
					<?php echo $formatted_value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above ?>
				</span>
			</strong>
		</a>
	</li>
	<?php
	if ( $small_pricing_block ) :
		$html_2 .= ob_get_clean();
	else :
		$html_1 .= ob_get_clean();
	endif;

endwhile;

echo $html_1; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaped parts above

if ( $html_2 ) :
	?>
	</ul>
	<ul class="payment-info">
	<?php
	echo $html_2; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaped parts above
endif;
