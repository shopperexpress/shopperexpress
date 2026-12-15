<?php
/**
 * SOC partial — warning badges for a block of third-party markup in its
 * current loading mode.
 *
 * Expects:
 *   $soc_analysis  array   Script_Manager::analyze() result.
 *   $soc_mode      string  Loading mode (Script_Manager::MODE_*).
 *
 * @package Shopperexpress
 */

defined( 'ABSPATH' ) || exit;

use App\Components\Base\Script_Manager;

$soc_deferred = in_array( $soc_mode, array( Script_Manager::MODE_DELAYED, Script_Manager::MODE_INTERACTION ), true );
$soc_issues   = 0;

if ( Script_Manager::MODE_NORMAL === $soc_mode && ! empty( $soc_analysis['blocking'] ) ) :
	++$soc_issues;
	?>
	<span class="soc-badge soc-badge--fail" title="<?php echo esc_attr( implode( "\n", $soc_analysis['blocking'] ) ); ?>">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %d: number of scripts */
				_n( 'Render-blocking: %d script without async/defer', 'Render-blocking: %d scripts without async/defer', count( $soc_analysis['blocking'] ), 'shopperexpress' ),
				count( $soc_analysis['blocking'] )
			)
		);
		?>
	</span>
	<?php
endif;

if ( ! empty( $soc_analysis['document_write'] ) ) :
	++$soc_issues;
	?>
	<?php if ( $soc_deferred ) : ?>
		<span class="soc-badge soc-badge--fail"><?php esc_html_e( 'Uses document.write — will break when delayed', 'shopperexpress' ); ?></span>
	<?php else : ?>
		<span class="soc-badge soc-badge--warn"><?php esc_html_e( 'Uses document.write — cannot be delayed', 'shopperexpress' ); ?></span>
	<?php endif; ?>
	<?php
endif;

if ( 0 === $soc_issues ) :
	?>
	<span class="soc-badge soc-badge--ok"><?php esc_html_e( 'No issues found', 'shopperexpress' ); ?></span>
	<?php
endif;
