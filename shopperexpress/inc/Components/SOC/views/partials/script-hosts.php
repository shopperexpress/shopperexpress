<?php
/**
 * SOC partial — external hosts of a block of third-party markup, each with
 * its last known availability state.
 *
 * Expects:
 *   $soc_analysis        array  Script_Manager::analyze() result.
 *   $soc_health_results  array  Script_Manager::get_health()['results'].
 *
 * @package Shopperexpress
 */

defined( 'ABSPATH' ) || exit;

$soc_state_labels = array(
	'ok'   => __( 'OK', 'shopperexpress' ),
	'slow' => __( 'Slow', 'shopperexpress' ),
	'down' => __( 'Down', 'shopperexpress' ),
);

if ( empty( $soc_analysis['sources'] ) ) : ?>
	<span class="soc-tps-host soc-tps-host--inline"><?php esc_html_e( 'Inline code only', 'shopperexpress' ); ?></span>
<?php else : ?>
	<ul class="soc-tps__hosts">
		<?php foreach ( $soc_analysis['sources'] as $soc_url ) : ?>
			<?php
			$soc_state = $soc_health_results[ $soc_url ]['state'] ?? '';
			$soc_label = $soc_state_labels[ $soc_state ] ?? __( 'Not checked', 'shopperexpress' );
			?>
			<li class="soc-tps-host soc-tps-host--<?php echo esc_attr( $soc_state ? $soc_state : 'none' ); ?>" title="<?php echo esc_attr( $soc_url . ' — ' . $soc_label ); ?>">
				<span class="soc-tps-dot soc-tps-dot--<?php echo esc_attr( $soc_state ? $soc_state : 'neutral' ); ?>" aria-hidden="true"></span>
				<code><?php echo esc_html( (string) wp_parse_url( $soc_url, PHP_URL_HOST ) ); ?></code>
				<?php if ( 'slow' === $soc_state || 'down' === $soc_state ) : ?>
					<span class="soc-tps-host__state"><?php echo esc_html( $soc_label ); ?></span>
				<?php else : ?>
					<span class="screen-reader-text"><?php echo esc_html( $soc_label ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
