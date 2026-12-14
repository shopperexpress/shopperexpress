<?php
/**
 * SOC Third-Party Scripts view
 *
 * @package Shopperexpress
 */

defined( 'ABSPATH' ) || exit;

use App\Components\Base\Script_Manager;

$scripts        = $data['scripts'] ?? array();
$settings       = $data['settings'] ?? Script_Manager::default_settings();
$health         = $data['health'] ?? array(
	'checked_at' => 0,
	'results'    => array(),
);
$monitored      = $data['monitored'] ?? array();
$modes          = $data['modes'] ?? Script_Manager::modes();
$scopes         = $data['scopes'] ?? Script_Manager::scopes();
$can_edit_code  = ! empty( $data['can_edit_code'] );
$health_results = $health['results'];

$script_modes = $modes;
unset( $script_modes[ Script_Manager::MODE_OFF ] ); // Managed scripts use the Enabled switch instead.

$state_badge = array(
	'ok'   => array( 'soc-badge--ok', __( 'OK', 'shopperexpress' ) ),
	'slow' => array( 'soc-badge--warn', __( 'Slow', 'shopperexpress' ) ),
	'down' => array( 'soc-badge--fail', __( 'Down', 'shopperexpress' ) ),
);
?>

<div id="soc-action-notice" class="soc-notice" role="alert"></div>

<div class="soc-tps">

	<p class="description soc-tps__intro">
		<?php esc_html_e( 'A third-party script whose server is slow or down can hold up every page it is on. Here you can give each widget its own entry with its own loading mode and on/off switch, and watch whether the vendors\' servers answer. Every change purges the page cache.', 'shopperexpress' ); ?>
		<?php
		printf(
			/* translators: %s: link to the Header & Footer Code tab */
			esc_html__( 'Code pasted into the theme option fields is edited on the %s tab.', 'shopperexpress' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=soc-site-code' ) ) . '">' . esc_html__( 'Header & Footer Code', 'shopperexpress' ) . '</a>'
		);
		?>
	</p>

	<!-- 1. Page reveal safety -->
	<div class="soc-section">
		<div class="soc-section__title"><?php esc_html_e( 'Page Reveal Safety', 'shopperexpress' ); ?></div>
		<p class="description">
			<?php esc_html_e( 'Inventory cards, the search bar and some widgets stay hidden behind a loader until the page has fully loaded, and "fully loaded" includes every third-party file. This shows them anyway after the time below, even if some third-party server never answers.', 'shopperexpress' ); ?>
		</p>
		<div class="soc-action-bar">
			<label for="soc-tps-reveal-timeout"><?php esc_html_e( 'Show content after at most', 'shopperexpress' ); ?></label>
			<input type="number" id="soc-tps-reveal-timeout" class="small-text" min="0" max="30" step="1" value="<?php echo esc_attr( (string) $settings['reveal_timeout'] ); ?>" />
			<span><?php esc_html_e( 'seconds (0 = wait for the full page load, the old behavior)', 'shopperexpress' ); ?></span>
			<button type="button" id="soc-tps-save-reveal" class="button button-primary"><?php esc_html_e( 'Save', 'shopperexpress' ); ?></button>
		</div>
		<p class="description">
			<?php esc_html_e( 'Safe-mode preview: opens the site with all third-party code switched off (the theme option fields and the scripts below), for you only (logged-in admins). If a slow page is fast here, one of these scripts is the cause.', 'shopperexpress' ); ?>
			<a href="<?php echo esc_url( $data['safe_mode_url'] ?? home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open safe-mode preview', 'shopperexpress' ); ?> &#8599;</a>
		</p>
	</div>

	<!-- 2. Managed scripts -->
	<div class="soc-section">
		<div class="soc-section__title soc-tps__title-row">
			<span><?php esc_html_e( 'Managed Scripts', 'shopperexpress' ); ?></span>
			<?php if ( $can_edit_code ) : ?>
				<button type="button" id="soc-tps-add" class="button button-primary"><?php esc_html_e( 'Add script', 'shopperexpress' ); ?></button>
			<?php endif; ?>
		</div>
		<p class="description">
			<?php esc_html_e( 'Give each widget (chat, reviews, pixels) its own entry here instead of adding it to the theme option fields. Each one then has its own on/off switch, so a broken widget can be switched off in seconds without affecting the rest.', 'shopperexpress' ); ?>
		</p>

		<?php if ( ! $can_edit_code ) : ?>
			<p class="soc-badge soc-badge--warn"><?php esc_html_e( 'Your account cannot save raw HTML/JavaScript (unfiltered_html), so scripts are read-only for you.', 'shopperexpress' ); ?></p>
		<?php endif; ?>

		<?php if ( empty( $scripts ) ) : ?>
			<p class="soc-tps__muted"><?php esc_html_e( 'No managed scripts yet.', 'shopperexpress' ); ?></p>
		<?php else : ?>
			<table class="soc-table soc-tps__table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'Printed in', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'Loading', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'External hosts', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'Checks', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'Enabled', 'shopperexpress' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'shopperexpress' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $scripts as $tps_id => $script ) : ?>
						<?php
						$payload = $script;
						unset( $payload['analysis'] );
						?>
						<tr data-tps-id="<?php echo esc_attr( $tps_id ); ?>" data-tps-script="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>" class="<?php echo $script['enabled'] ? '' : 'soc-tps__row--off'; ?>">
							<td><strong><?php echo esc_html( $script['name'] ); ?></strong></td>
							<td>
								<?php echo 'head' === $script['placement'] ? '<code>&lt;head&gt;</code>' : '<code>&lt;/body&gt;</code>'; ?>
								<br><span class="soc-tps__muted"><?php echo esc_html( $scopes[ $script['scope'] ] ?? $script['scope'] ); ?></span>
							</td>
							<td><?php echo esc_html( $modes[ $script['mode'] ] ?? $script['mode'] ); ?></td>
							<td>
								<?php
								$soc_analysis       = $script['analysis'];
								$soc_health_results = $health_results;
								require __DIR__ . '/partials/script-hosts.php';
								?>
							</td>
							<td>
								<?php
								$soc_mode = $script['mode'];
								require __DIR__ . '/partials/script-checks.php';
								?>
							</td>
							<td>
								<label class="soc-toggle">
									<input type="checkbox" class="soc-tps-toggle" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: script name */ __( 'Enable %s', 'shopperexpress' ), $script['name'] ) ); ?>" <?php checked( $script['enabled'] ); ?>>
									<span class="soc-toggle__slider"></span>
								</label>
							</td>
							<td class="soc-tps__actions">
								<?php if ( $can_edit_code ) : ?>
									<button type="button" class="button soc-tps-edit"><?php esc_html_e( 'Edit', 'shopperexpress' ); ?></button>
									<button type="button" class="button soc-tps-delete"><?php esc_html_e( 'Delete', 'shopperexpress' ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $can_edit_code ) : ?>
			<div id="soc-tps-form" class="soc-tps__form" hidden data-defaults="<?php echo esc_attr( (string) wp_json_encode( $data['defaults'] ?? Script_Manager::default_script() ) ); ?>">
				<input type="hidden" id="soc-tps-id" value="">
				<h3 id="soc-tps-form-title"><?php esc_html_e( 'New script', 'shopperexpress' ); ?></h3>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="soc-tps-name"><?php esc_html_e( 'Name', 'shopperexpress' ); ?></label></th>
						<td><input type="text" id="soc-tps-name" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. CarChat widget', 'shopperexpress' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="soc-tps-code"><?php esc_html_e( 'Code', 'shopperexpress' ); ?></label></th>
						<td>
							<textarea id="soc-tps-code" class="large-text code" rows="8" spellcheck="false" placeholder="&lt;script src=&quot;https://…&quot; async&gt;&lt;/script&gt;"></textarea>
							<p class="description"><?php esc_html_e( 'Paste the snippet exactly as the vendor gave it. Shortcodes such as [show field="price"] work.', 'shopperexpress' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="soc-tps-mode"><?php esc_html_e( 'Loading', 'shopperexpress' ); ?></label></th>
						<td>
							<select id="soc-tps-mode">
								<?php foreach ( $script_modes as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Chat and review widgets: "On first interaction". Analytics and pixels: "Delayed". "Normal" only for code that has to run before the page renders.', 'shopperexpress' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="soc-tps-placement"><?php esc_html_e( 'Printed in', 'shopperexpress' ); ?></label></th>
						<td>
							<select id="soc-tps-placement">
								<option value="footer"><?php esc_html_e( 'Before </body>', 'shopperexpress' ); ?></option>
								<option value="head"><?php esc_html_e( '<head>', 'shopperexpress' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="soc-tps-scope"><?php esc_html_e( 'Pages', 'shopperexpress' ); ?></label></th>
						<td>
							<select id="soc-tps-scope">
								<?php foreach ( $scopes as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enabled', 'shopperexpress' ); ?></th>
						<td>
							<label class="soc-toggle">
								<input type="checkbox" id="soc-tps-enabled" aria-label="<?php esc_attr_e( 'Enabled', 'shopperexpress' ); ?>">
								<span class="soc-toggle__slider"></span>
							</label>
						</td>
					</tr>
				</table>

				<p class="soc-tps__form-actions">
					<button type="button" id="soc-tps-cancel" class="button"><?php esc_html_e( 'Cancel', 'shopperexpress' ); ?></button>
					<button type="button" id="soc-tps-save" class="button button-primary"><?php esc_html_e( 'Save script', 'shopperexpress' ); ?></button>
				</p>
			</div>
		<?php endif; ?>
	</div>

	<!-- 3. Monitoring -->
	<div class="soc-section">
		<div class="soc-section__title soc-tps__title-row">
			<span><?php esc_html_e( 'Availability Monitoring', 'shopperexpress' ); ?></span>
			<button type="button" id="soc-tps-check-now" class="button" <?php disabled( empty( $monitored ) ); ?>><?php esc_html_e( 'Check now', 'shopperexpress' ); ?></button>
		</div>
		<p class="description">
			<?php
			printf(
				/* translators: %d: slow threshold in milliseconds */
				esc_html__( 'Requests every external script file from this server. A host is "Slow" above %d ms and "Down" on an error or no answer. The check runs from the server, not from visitors\' browsers, so it shows whether a vendor is down, not how fast it is for every visitor. Switched-off code is not checked.', 'shopperexpress' ),
				(int) Script_Manager::SLOW_MS
			);
			?>
		</p>

		<div class="soc-toggle-list">
			<?php
			$soc_row = array(
				'id'       => 'soc-tps-alerts-toggle',
				'title'    => __( 'E-mail alerts', 'shopperexpress' ),
				'on'       => $settings['alerts'],
				'note_on'  => __( 'Checked every 15 minutes; e-mail when a host goes down/slow or recovers', 'shopperexpress' ),
				'note_off' => __( 'No background checks', 'shopperexpress' ),
				'desc_on'  => __( 'WP-Cron checks every external script host every 15 minutes and sends one e-mail when a host changes state (down, slow, recovered). It does not switch anything off by itself.', 'shopperexpress' ),
				'desc_off' => __( 'Turn on to have WP-Cron check every external script host every 15 minutes and e-mail you when one goes down or slow.', 'shopperexpress' ),
			);
			require __DIR__ . '/partials/toggle-row.php';
			?>
		</div>

		<div class="soc-action-bar">
			<label for="soc-tps-alert-email"><?php esc_html_e( 'Alert e-mail', 'shopperexpress' ); ?></label>
			<input type="email" id="soc-tps-alert-email" class="regular-text" value="<?php echo esc_attr( $settings['alert_email'] ); ?>" placeholder="<?php echo esc_attr( $data['admin_email'] ?? '' ); ?>" />
			<button type="button" id="soc-tps-save-email" class="button"><?php esc_html_e( 'Save e-mail', 'shopperexpress' ); ?></button>
			<span class="soc-tps__muted"><?php esc_html_e( 'Empty = site admin e-mail.', 'shopperexpress' ); ?></span>
		</div>

		<?php if ( empty( $monitored ) ) : ?>
			<p class="soc-tps__muted"><?php esc_html_e( 'No external script files found in the active code.', 'shopperexpress' ); ?></p>
		<?php else : ?>
			<table class="soc-table soc-tps__table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Script URL', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'Used by', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'Status', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'Response time', 'shopperexpress' ); ?></th>
						<th><?php esc_html_e( 'In this state since', 'shopperexpress' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $monitored as $url => $labels ) : ?>
						<?php
						$res   = $health_results[ $url ] ?? null;
						$badge = $res ? ( $state_badge[ $res['state'] ] ?? null ) : null;
						?>
						<tr>
							<td><code class="soc-tps__url"><?php echo esc_html( $url ); ?></code></td>
							<td><?php echo esc_html( implode( ', ', array_unique( $labels ) ) ); ?></td>
							<td>
								<?php if ( $badge ) : ?>
									<span class="soc-badge <?php echo esc_attr( $badge[0] ); ?>" <?php echo $res['error'] ? 'title="' . esc_attr( $res['error'] ) . '"' : ''; ?>><?php echo esc_html( $badge[1] ); ?></span>
									<?php if ( $res['error'] ) : ?>
										<br><span class="soc-tps__muted"><?php echo esc_html( $res['error'] ); ?></span>
									<?php endif; ?>
								<?php else : ?>
									<span class="soc-badge soc-badge--neutral"><?php esc_html_e( 'Not checked yet', 'shopperexpress' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo $res ? esc_html( number_format_i18n( (float) $res['ms'] ) . ' ms' ) : '—'; ?></td>
							<td><?php echo $res && ! empty( $res['since'] ) ? esc_html( wp_date( 'M j, H:i', (int) $res['since'] ) ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="soc-footer-note"><em>
				<?php
				echo $health['checked_at']
					/* translators: %s: date/time */
					? esc_html( sprintf( __( 'Last check: %s', 'shopperexpress' ), wp_date( 'M j, Y H:i', $health['checked_at'] ) ) )
					: esc_html__( 'Not checked yet.', 'shopperexpress' );

				if ( ! empty( $data['next_scheduled'] ) ) {
					/* translators: %s: date/time */
					echo ' · ' . esc_html( sprintf( __( 'Next scheduled check: %s', 'shopperexpress' ), wp_date( 'H:i', (int) $data['next_scheduled'] ) ) );
				}
				?>
			</em></p>
		<?php endif; ?>
	</div>
</div>
