<?php
/**
 * Template part for displaying footer
 *
 * @package Shopperexpress
 */

?>
</main>
<footer id="footer">
	<div class="container-fluid">
		<?php if ( is_active_sidebar( 'footer-sidebar' ) ) : ?>
			<div class="row footer-holder">
				<?php dynamic_sidebar( 'footer-sidebar' ); ?>
				<div class="order-first order-md-last col-12 col-lg-6">
					<div class="search-bar-container">
						<?php
						if ( ! get_field( 'hide_search_form_footer', 'options' ) ) {
							get_template_part( 'template-parts/search-form' );
						}
						get_template_part( 'template-parts/spinning-icon-buttons', 'spinning-icon-buttons', array( 'post_id' => 'options' ) );
						?>
					</div>
				</div>
			</div>
		<?php endif; ?>
		<div class="row">
			<div class="col-sm-6">
				<span class="copyright"><?php esc_html_e( 'Version', 'shopperexpress' ); ?> <?php echo wp_get_theme()->get( 'Version' ); ?> © <?php echo date( 'Y' ); ?>
					<?php
					$link = get_field( 'copyright', 'options' );
					if ( $link ) {
						echo wps_get_link( $link );
					}
					?>
				</span>
			</div>
			<div class="col-sm-6">
				<?php
				$text_right_side = get_field( 'text_right_side', 'options' );
				if ( $text_right_side ) :
					?>
					<span class="by"><?php echo wp_kses_post( $text_right_side ); ?></span>
				<?php endif; ?>
			</div>
		</div>
	</div>
</footer>
</div>

<?php
get_template_part( 'template-parts/modals' );
get_template_part( 'template-parts/compare' );
get_template_part( 'template-parts/cookie', 'modal' );
do_action( 'filter_modal' );
wp_footer();

// Raw third-party markup from theme options. Script_Manager applies the loading
// mode chosen in Operation Center → Third-Party Scripts (normal/delayed/interaction/off).
if ( is_singular( array( 'listings', 'used-listings' ) ) ) {
	echo \App\Components\Base\Script_Manager::legacy_output( 'script', do_shortcode( (string) get_field( 'script', 'options' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-defined raw markup.
}
if ( is_singular( 'offers' ) ) {
	echo \App\Components\Base\Script_Manager::legacy_output( 'offers_script', do_shortcode( (string) get_field( 'offers_script', 'options' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-defined raw markup.
}
echo \App\Components\Base\Script_Manager::legacy_output( 'for_script_footer', (string) get_field( 'for_script_footer', 'options' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-defined raw markup.
?>
</body>

</html>
