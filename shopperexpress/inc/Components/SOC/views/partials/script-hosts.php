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

$soc_state_badges = array(
	'ok'   => array( 'soc-badge--ok', __( 'OK', 'shopperexpress' ) ),
	'slow' => array( 'soc-badge--warn', __( 'Slow', 'shopperexpress' ) ),
	'down' => array( 'soc-badge--fail', __( 'Down', 'shopperexpress' ) ),
);

if ( empty( $soc_analysis['sources'] ) ) : ?>
	<span class="soc-tps__muted"><?php esc_html_e( 'Inline code only', 'shopperexpress' ); ?></span>
<?php else : ?>
	<ul class="soc-tps__hosts">
		<?php foreach ( $soc_analysis['sources'] as $soc_url ) : ?>
			<?php
			$soc_state = $soc_health_results[ $soc_url ]['state'] ?? '';
			$soc_badge = $soc_state_badges[ $soc_state ] ?? null;
			?>
			<li title="<?php echo esc_attr( $soc_url ); ?>">
				<code><?php echo esc_html( (string) wp_parse_url( $soc_url, PHP_URL_HOST ) ); ?></code>
				<?php if ( $soc_badge ) : ?>
					<span class="soc-badge <?php echo esc_attr( $soc_badge[0] ); ?>"><?php echo esc_html( $soc_badge[1] ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
