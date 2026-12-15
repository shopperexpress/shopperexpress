<?php
/**
 * SOC Header & Footer Code view
 *
 * @package Shopperexpress
 */

defined( 'ABSPATH' ) || exit;

use App\Components\Base\Script_Manager;

$sc_fields          = $data['fields'] ?? array();
$sc_modes           = $data['modes'] ?? Script_Manager::modes();
$sc_scopes          = $data['scopes'] ?? Script_Manager::scopes();
$sc_can_edit        = ! empty( $data['can_edit_code'] );
$soc_health_results = $data['health']['results'] ?? array();
?>

<div id="soc-action-notice" class="soc-notice" role="alert"></div>

<div class="soc-tps soc-sc">

	<p class="description soc-tps__intro">
		<?php esc_html_e( 'Code printed on every page (or on vehicle / offer pages only). These are the same fields as in Theme Options, Listings Options and Offers Options, so a change made here also shows up there.', 'shopperexpress' ); ?>
	</p>

	<div class="soc-section soc-sc__legend">
		<div class="soc-section__title"><?php esc_html_e( 'Loading modes', 'shopperexpress' ); ?></div>
		<ul class="soc-plain-list">
			<li><strong><?php echo esc_html( $sc_modes[ Script_Manager::MODE_NORMAL ] ); ?></strong> — <?php esc_html_e( 'printed as-is. A script without async/defer stops the page from rendering until its server answers.', 'shopperexpress' ); ?></li>
			<li><strong><?php echo esc_html( $sc_modes[ Script_Manager::MODE_DELAYED ] ); ?></strong> — <?php esc_html_e( 'added once the page is shown. Good for analytics, pixels and tags.', 'shopperexpress' ); ?></li>
			<li><strong><?php echo esc_html( $sc_modes[ Script_Manager::MODE_INTERACTION ] ); ?></strong> — <?php esc_html_e( 'added on the first scroll, tap, key press or mouse move. Good for chat and review widgets.', 'shopperexpress' ); ?></li>
			<li><strong><?php echo esc_html( $sc_modes[ Script_Manager::MODE_OFF ] ); ?></strong> — <?php esc_html_e( 'not printed at all; the code stays saved. Use it as an emergency switch.', 'shopperexpress' ); ?></li>
		</ul>
		<p class="description"><?php esc_html_e( 'Code that uses document.write, or that has to run before the page renders (consent banners, A/B testing snippets), should stay on Normal. Check the site after switching a mode.', 'shopperexpress' ); ?></p>
	</div>

	<?php if ( ! $sc_can_edit ) : ?>
		<p class="soc-badge soc-badge--warn"><?php esc_html_e( 'Your account cannot save raw HTML/JavaScript (unfiltered_html), so the code is read-only for you. Loading modes can still be changed.', 'shopperexpress' ); ?></p>
	<?php endif; ?>

	<?php foreach ( $sc_fields as $sc_field => $sc_row ) : ?>
		<div class="soc-section soc-sc__field" data-sc-field="<?php echo esc_attr( $sc_field ); ?>">
			<div class="soc-section__title soc-tps__title-row">
				<span>
					<?php echo esc_html( $sc_row['label'] ); ?>
					<span class="soc-badge soc-badge--neutral"><?php echo 'head' === $sc_row['placement'] ? '&lt;head&gt;' : '&lt;/body&gt;'; ?></span>
					<span class="soc-badge soc-badge--neutral"><?php echo esc_html( $sc_scopes[ $sc_row['scope'] ] ?? $sc_row['scope'] ); ?></span>
				</span>
				<a href="<?php echo esc_url( $sc_row['acf_url'] ); ?>" class="soc-tps__muted"><?php esc_html_e( 'Open the options screen', 'shopperexpress' ); ?></a>
			</div>

			<div class="soc-sc__meta">
				<div>
					<label class="soc-sc__lab" for="soc-sc-mode-<?php echo esc_attr( $sc_field ); ?>"><?php esc_html_e( 'Loading', 'shopperexpress' ); ?></label>
					<select id="soc-sc-mode-<?php echo esc_attr( $sc_field ); ?>" class="soc-sc-mode" data-field="<?php echo esc_attr( $sc_field ); ?>">
						<?php foreach ( $sc_modes as $sc_value => $sc_label ) : ?>
							<option value="<?php echo esc_attr( $sc_value ); ?>" <?php selected( $sc_row['mode'], $sc_value ); ?>><?php echo esc_html( $sc_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php if ( '' !== $sc_row['code'] ) : ?>
					<div>
						<span class="soc-sc__lab"><?php esc_html_e( 'External hosts', 'shopperexpress' ); ?></span>
						<?php
						$soc_analysis = $sc_row['analysis'];
						require __DIR__ . '/partials/script-hosts.php';
						?>
					</div>
					<div>
						<span class="soc-sc__lab"><?php esc_html_e( 'Checks', 'shopperexpress' ); ?></span>
						<?php
						$soc_mode = $sc_row['mode'];
						require __DIR__ . '/partials/script-checks.php';
						?>
					</div>
				<?php endif; ?>
			</div>

			<label class="screen-reader-text" for="soc-sc-code-<?php echo esc_attr( $sc_field ); ?>"><?php echo esc_html( $sc_row['label'] ); ?></label>
			<textarea
				id="soc-sc-code-<?php echo esc_attr( $sc_field ); ?>"
				class="large-text code soc-sc-editor"
				rows="10"
				spellcheck="false"
				data-field="<?php echo esc_attr( $sc_field ); ?>"
				<?php echo $sc_can_edit ? '' : 'readonly'; ?>
			><?php echo esc_textarea( $sc_row['code'] ); ?></textarea>

			<?php if ( $sc_can_edit ) : ?>
				<p class="soc-tps__form-actions">
					<span class="soc-sc__dirty" hidden><?php esc_html_e( 'Unsaved changes', 'shopperexpress' ); ?></span>
					<button type="button" class="button button-primary soc-sc-save" data-field="<?php echo esc_attr( $sc_field ); ?>"><?php esc_html_e( 'Save code', 'shopperexpress' ); ?></button>
				</p>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</div>
