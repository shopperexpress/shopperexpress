<?php
/**
 * Conversion Block
 *
 * @package Shopperexpress
 */

class ConversionBlock {

	public $vin;
	public $post_type;
	public $post_id;

	/**
	 * ConversionBlock constructor.
	 *
	 * @param string $vin
	 * @param string $post_type
	 * @param string $post_id
	 */
	public function __construct( $vin = '', $post_type = '', $post_id = '' ) {
		$this->vin       = $vin;
		$this->post_type = $post_type;
		$this->post_id   = $post_id;
	}

	/**
	 * Render the Conversion Block.
	 *
	 * @return string
	 */
	public function render() {

		ob_start();
		get_template_part(
			'template-parts/conversion-block',
			null,
			array(
				'vin'       => $this->vin,
				'location'  => $this->getLocation(),
				'post_id'   => $this->post_id,
				'post_type' => $this->post_type,
			)
		);
		$output = ob_get_contents();
		ob_end_clean();

		return $output;
	}

	/**
	 * Get the location.
	 *
	 * @return string
	 */
	public function getLocation() {

		switch ( $this->post_type ) {
			case 'offers':
				$output = 'service-offers_';
				break;

			case 'finance-offers':
				$output = 'finance-offers_';
				break;

			case 'lease-offers':
				$output = 'lease-offers_';
				break;

			case 'conditional-offers':
				$output = 'conditional-offers_';
				break;

			default:
				$output = null;
				break;
		}

		if ( is_single() ) {
			$output = $output . 'single_';
		}

		return $output;
	}
}

add_action(
	'wp_head',
	function () {

		if ( is_singular( array( 'offers', 'used-listings', 'listings', 'conditional-offers', 'lease-offers', 'finance-offers' ) ) || is_page_template( 'pages/template-saved.php' ) || is_page_template( 'pages/template-srp.php' ) || is_post_type_archive( array( 'offers', 'used-listings', 'listings', 'conditional-offers', 'lease-offers', 'finance-offers' ) ) ) :
			$ConversionBlock = new ConversionBlock( 0, get_post_type() );

			$font_styling = $font_size_1 = $weight_1 = $font_size_2 = $weight_2 = $font_size_3 = $weight_3 = $font_size_4 = $weight_4 = $font_size_5 = $weight_5 = $primary_color = $color_2 = $color_3 = $text_color = null;

			$dm_vars           = array();
			$dm_font_secondary = '';

			while ( have_rows( $ConversionBlock->getLocation() . 'colors', 'options' ) ) :
				the_row();
				$primary_color          = get_sub_field( 'primary_color' );
				$color_2                = get_sub_field( 'color_2' );
				$color_3                = get_sub_field( 'color_3' );
				$text_color             = get_sub_field( 'text_color' );
				$new_style_color_widget = get_sub_field( 'new_style_color_widget' );

				// Dealmaker style colors: CSS custom property => Colors sub field.
				$dm_color_fields = array(
					'--dm-button'         => 'primary_color',
					'--dm-button-hover'   => 'color_2',
					'--dm-body'           => 'color_3',
					'--dm-button-text'    => 'text_color',
					'--dm-text'           => 'new_style_color_widget',
					'--dm-border'         => 'dm_border_color',
					'--dm-muted'          => 'dm_muted_color',
					'--dm-tools-bg'       => 'dm_tools_bg',
					'--dm-dialog-text'    => 'dm_dialog_text_color',
					'--dm-dialog-bg'      => 'dm_dialog_bg',
					'--dm-dialog-accent'  => 'dm_dialog_accent_color',
					'--dm-dialog-divider' => 'dm_dialog_divider_color',
					'--dm-backdrop'       => 'dm_dialog_backdrop',
					'--dm-outer-border'   => 'dm_outer_border_color',
					'--dm-tools-text'     => 'dm_tools_text_color',
				);
				foreach ( $dm_color_fields as $dm_var => $dm_field ) {
					$dm_value = get_sub_field( $dm_field );
					if ( $dm_value ) {
						$dm_vars[ $dm_var ] = $dm_value;
					}
				}
			endwhile;

			while ( have_rows( $ConversionBlock->getLocation() . 'fonts', 'options' ) ) :
				the_row();
				$font_styling = get_sub_field( 'font_styling' );
				$font_size_1  = get_sub_field( 'font_size_1' );
				$weight_1     = get_sub_field( 'weight_1' );
				$font_size_2  = get_sub_field( 'font_size_2' );
				$weight_2     = get_sub_field( 'weight_2' );
				$font_size_3  = get_sub_field( 'font_size_3' );
				$weight_3     = get_sub_field( 'weight_3' );
				$font_size_4  = get_sub_field( 'font_size_4' );
				$weight_4     = get_sub_field( 'weight_4' );
				$font_size_5  = get_sub_field( 'font_size_5' );
				$weight_5     = get_sub_field( 'weight_5' );

				// Dealmaker style typography: CSS custom property => Fonts sub field (sizes in px).
				$dm_font_fields = array(
					'--dm-fs-title'          => 'dm_fs_title',
					'--dm-fw-title'          => 'dm_fw_title',
					'--dm-fs-label'          => 'dm_fs_label',
					'--dm-fw-label'          => 'dm_fw_label',
					'--dm-fs-amount'         => 'dm_fs_amount',
					'--dm-fw-amount'         => 'dm_fw_amount',
					'--dm-fs-suffix'         => 'dm_fs_suffix',
					'--dm-fs-term'           => 'dm_fs_term',
					'--dm-fs-disclosure'     => 'dm_fs_disclosure',
					'--dm-fs-button'         => 'dm_fs_button',
					'--dm-fw-button'         => 'dm_fw_button',
					'--dm-fs-tools'          => 'dm_fs_tools',
					'--dm-fw-tools'          => 'dm_fw_tools',
					'--dm-fs-dialog-title'   => 'dm_fs_dialog_title',
					'--dm-fs-dialog-vehicle' => 'dm_fs_dialog_vehicle',
					'--dm-fs-dialog-section' => 'dm_fs_dialog_section',
					'--dm-fw-dialog-heading' => 'dm_fw_dialog_heading',
					'--dm-fs-dialog-body'    => 'dm_fs_dialog_body',
				);
				foreach ( $dm_font_fields as $dm_var => $dm_field ) {
					$dm_value = get_sub_field( $dm_field );
					if ( '' !== (string) $dm_value && null !== $dm_value ) {
						$dm_vars[ $dm_var ] = 0 === strpos( $dm_field, 'dm_fs_' ) ? (float) $dm_value . 'px' : (int) $dm_value;
					}
				}

				$dm_font_secondary = (string) get_sub_field( 'dm_font_secondary' );
				if ( '' !== $dm_font_secondary ) {
					// Unquoted on purpose: the vars are printed through esc_html(), which would turn quotes into &quot;.
					$dm_vars['--dm-font-secondary'] = $dm_font_secondary . ', sans-serif';
				}

				$dm_tools_transform = (string) get_sub_field( 'dm_tools_text_transform' );
				if ( in_array( $dm_tools_transform, array( 'none', 'uppercase' ), true ) ) {
					$dm_vars['--dm-tools-transform'] = $dm_tools_transform;
				}
			endwhile;

			get_font_family( $font_styling );
			if ( '' !== $dm_font_secondary && $dm_font_secondary !== $font_styling ) {
				get_font_family( $dm_font_secondary );
			}
			?>
		<style>
			:root {
				--mini-w-color: <?php echo esc_attr( $new_style_color_widget ); ?>;
			}

			.block_popup {
				font-family: <?php echo esc_html( $font_styling ); ?>;
			}

			.widget--btn__price-sub,
			.widget--btn__price-sup {
				font-size: <?php echo esc_html( $font_size_5 ); ?>px;
				font-weight: <?php echo esc_html( $weight_5 ); ?>
			}

			.widget--btn__num {
				font-size: <?php echo esc_html( $font_size_4 ); ?>px;
				font-weight: <?php echo esc_html( $weight_4 ); ?>
			}

			.fonttype3 {
				font-size: <?php echo esc_html( $font_size_3 ); ?>px;
				font-weight: <?php echo esc_html( $weight_3 ); ?>;
				color: <?php echo $text_color; ?>;
			}

			.fonttype1 {
				font-size: <?php echo esc_html( $font_size_1 ); ?>px;
				font-weight: <?php echo esc_html( $weight_1 ); ?>
			}

			.fonttype2 {
				font-size: <?php echo esc_html( $font_size_2 ); ?>px;
				font-weight: <?php echo esc_html( $weight_2 ); ?>
			}

			.showWidget,
			.showWidget button {
				color: <?php echo $text_color; ?>;
				font-family: <?php echo esc_html( $font_styling ); ?>, sans-serif;
			}

			.widget--btn__body {
				background-color: <?php echo $color_3; ?>;
			}

			.widget--buttons__item,
			.widget--btn__footer {
				background-color: <?php echo esc_html( $primary_color ); ?> !important;
				font-family: <?php echo esc_html( $font_styling ); ?>, sans-serif;
			}

			.widget--buttons__item:hover,
			.widget--buttons__item:focus,
			.paymentbtn:hover .widget--btn__footer,
			.paymentbtn:focus .widget--btn__footer {
				background-color: <?php echo $color_2; ?> !important;
			}

			.widget--buttons__holder a {
				color: <?php echo esc_html( $text_color ); ?>;
			}

			.widget--buttons__holder a:hover,
			.widget--buttons__holder a:focus {
				background: <?php echo esc_html( $color_2 ); ?> !important;
				border-color: <?php echo esc_html( $color_2 ); ?> !important;
			}

			.reverse-button {
				background-color: <?php echo esc_html( $primary_color ); ?> !important;
				color: <?php echo esc_html( $text_color ); ?> !important;
			}

			.widgetbox.widget--dealmaker {
				<?php foreach ( $dm_vars as $dm_var => $dm_value ) : ?>
					<?php echo esc_html( $dm_var . ': ' . $dm_value . ';' ); ?>
				<?php endforeach; ?>
				<?php if ( $font_styling ) : ?>
				font-family: <?php echo esc_html( $font_styling ); ?>, sans-serif;
				<?php endif; ?>
			}

			.fonttype4 {
				font-size: <?php echo esc_html( $font_size_4 ); ?>px;
				font-weight: <?php echo esc_html( $weight_4 ); ?>;
			}

			.fonttype5 {
				font-size: <?php echo esc_html( $font_size_5 ); ?>px;
				font-weight: <?php echo esc_html( $weight_5 ); ?>;
			}
		</style>
			<?php
	endif;
	}
);
