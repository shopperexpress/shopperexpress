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

$state_labels = array(
	'ok'   => __( 'OK', 'shopperexpress' ),
	'slow' => __( 'Slow', 'shopperexpress' ),
	'down' => __( 'Down', 'shopperexpress' ),
);

// Managed scripts use their own Enabled switch instead of the "Off" mode.
$mode_choices = array(
	Script_Manager::MODE_INTERACTION => array(
		'badge' => __( 'Chat & reviews', 'shopperexpress' ),
		'text'  => __( 'Added on the first scroll, tap, key press or mouse move.', 'shopperexpress' ),
	),
	Script_Manager::MODE_DELAYED     => array(
		'badge' => __( 'Analytics & pixels', 'shopperexpress' ),
		'text'  => __( 'Added once the page is shown and the browser is idle.', 'shopperexpress' ),
	),
	Script_Manager::MODE_NORMAL      => array(
		'badge' => __( 'Only if required', 'shopperexpress' ),
		'text'  => __( 'Printed as-is. For code that has to run before the page renders.', 'shopperexpress' ),
	),
);

// ─── Overview ────────────────────────────────────────────────────────────────
$enabled_count = count( array_filter( array_column( $scripts, 'enabled' ) ) );
$state_count   = array(
	'ok'   => 0,
	'slow' => 0,
	'down' => 0,
);
$problem_hosts = array(
	'down' => array(),
	'slow' => array(),
);
foreach ( array_keys( $monitored ) as $url ) {
	$state = $health_results[ $url ]['state'] ?? '';
	if ( isset( $state_count[ $state ] ) ) {
		++$state_count[ $state ];
	}
	if ( isset( $problem_hosts[ $state ] ) ) {
		$problem_hosts[ $state ][] = (string) wp_parse_url( $url, PHP_URL_HOST );
	}
}
$checked_count = array_sum( $state_count );

if ( empty( $monitored ) ) {
	$overview_state = 'neutral';
	$overview_title = __( 'No external script files to watch', 'shopperexpress' );
} elseif ( $state_count['down'] ) {
	$overview_state = 'fail';
	/* translators: %d: number of script URLs */
	$overview_title = sprintf( _n( '%d vendor script is down', '%d vendor scripts are down', $state_count['down'], 'shopperexpress' ), $state_count['down'] );
} elseif ( $state_count['slow'] ) {
	$overview_state = 'warn';
	/* translators: %d: number of script URLs */
	$overview_title = sprintf( _n( '%d vendor script is slow', '%d vendor scripts are slow', $state_count['slow'], 'shopperexpress' ), $state_count['slow'] );
} elseif ( 0 === $checked_count ) {
	$overview_state = 'neutral';
	$overview_title = __( 'Vendor servers not checked yet', 'shopperexpress' );
} else {
	$overview_state = 'ok';
	/* translators: %d: number of script URLs */
	$overview_title = sprintf( _n( '%d vendor script answered', 'All %d vendor scripts answered', $checked_count, 'shopperexpress' ), $checked_count );
}

$overview_parts = array();
foreach ( array_filter( $problem_hosts ) as $state => $hosts ) {
	$overview_parts[] = $state_labels[ $state ] . ': ' . implode( ', ', array_unique( $hosts ) );
}

if ( $overview_parts ) {
	$overview_sub = implode( ' · ', $overview_parts );
} elseif ( $health['checked_at'] ) {
	/* translators: %s: date/time */
	$overview_sub = sprintf( __( 'Last check %s', 'shopperexpress' ), wp_date( 'M j, H:i', $health['checked_at'] ) );
} else {
	$overview_sub = empty( $monitored ) ? __( 'The active code has no external script files.', 'shopperexpress' ) : __( 'Run "Check now" below.', 'shopperexpress' );
}

$reveal_timeout = (int) $settings['reveal_timeout'];
?>

<div id="soc-action-notice" class="soc-notice" role="alert"></div>

<div class="soc-tps">

	<!-- Overview -->
	<div class="soc-tps-overview soc-tps-overview--<?php echo esc_attr( $overview_state ); ?>">
		<div class="soc-tps-overview__status">
			<span class="soc-tps-dot soc-tps-dot--<?php echo esc_attr( $overview_state ); ?>" aria-hidden="true"></span>
			<div>
				<strong class="soc-tps-overview__title"><?php echo esc_html( $overview_title ); ?></strong>
				<span class="soc-tps-overview__sub"><?php echo esc_html( $overview_sub ); ?></span>
			</div>
		</div>
		<dl class="soc-tps-overview__facts">
			<div>
				<dt><?php esc_html_e( 'Managed scripts', 'shopperexpress' ); ?></dt>
				<dd>
					<?php
					echo esc_html(
						$scripts
							/* translators: 1: enabled scripts, 2: all scripts */
							? sprintf( __( '%1$d of %2$d on', 'shopperexpress' ), $enabled_count, count( $scripts ) )
							: __( 'None', 'shopperexpress' )
					);
					?>
				</dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Content shown', 'shopperexpress' ); ?></dt>
				<dd class="<?php echo $reveal_timeout ? '' : 'soc-tps-overview__warn'; ?>">
					<?php
					echo esc_html(
						$reveal_timeout
							/* translators: %d: seconds */
							? sprintf( __( 'after ≤ %d s', 'shopperexpress' ), $reveal_timeout )
							: __( 'after full load', 'shopperexpress' )
					);
					?>
				</dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'E-mail alerts', 'shopperexpress' ); ?></dt>
				<dd><?php echo $settings['alerts'] ? esc_html__( 'On', 'shopperexpress' ) : esc_html__( 'Off', 'shopperexpress' ); ?></dd>
			</div>
		</dl>
	</div>

	<p class="description soc-tps__intro">
		<?php esc_html_e( 'A third-party script whose server is slow or down can hold up every page it is on. Give each widget its own entry with its own loading mode and on/off switch, and watch whether the vendors\' servers answer. Every change purges the page cache.', 'shopperexpress' ); ?>
		<?php
		printf(
			/* translators: %s: link to the Header & Footer Code tab */
			esc_html__( 'Code pasted into the theme option fields is edited on the %s tab.', 'shopperexpress' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=soc-site-code' ) ) . '">' . esc_html__( 'Header & Footer Code', 'shopperexpress' ) . '</a>'
		);
		?>
	</p>

	<!-- Managed scripts -->
	<div class="soc-section">
		<div class="soc-section__title soc-tps__title-row">
			<span><?php esc_html_e( 'Managed Scripts', 'shopperexpress' ); ?></span>
			<?php if ( $can_edit_code && $scripts ) : ?>
				<button type="button" id="soc-tps-add" class="button button-primary soc-tps__btn-icon">
					<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add script', 'shopperexpress' ); ?>
				</button>
			<?php endif; ?>
		</div>

		<?php if ( ! $can_edit_code ) : ?>
			<p class="soc-tps__callout soc-tps__callout--warn">
				<span class="dashicons dashicons-lock" aria-hidden="true"></span>
				<?php esc_html_e( 'Your account cannot save raw HTML/JavaScript (unfiltered_html), so scripts are read-only for you. You can still switch them on and off.', 'shopperexpress' ); ?>
			</p>
		<?php endif; ?>

		<?php if ( empty( $scripts ) ) : ?>
			<div class="soc-tps-empty">
				<span class="dashicons dashicons-shield" aria-hidden="true"></span>
				<p class="soc-tps-empty__title"><?php esc_html_e( 'No managed scripts yet', 'shopperexpress' ); ?></p>
				<p class="soc-tps-empty__text"><?php esc_html_e( 'Add chat, review and tracking widgets here instead of the theme option fields. Each one gets its own on/off switch, so a broken widget can be turned off in seconds without touching the rest.', 'shopperexpress' ); ?></p>
				<?php if ( $can_edit_code ) : ?>
					<button type="button" id="soc-tps-add" class="button button-primary soc-tps__btn-icon">
						<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add your first script', 'shopperexpress' ); ?>
					</button>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<ul class="soc-tps-list">
				<?php foreach ( $scripts as $tps_id => $script ) : ?>
					<?php
					$payload = $script;
					unset( $payload['analysis'] );
					?>
					<li class="soc-tps-item<?php echo $script['enabled'] ? '' : ' soc-tps-item--off'; ?>" data-tps-id="<?php echo esc_attr( $tps_id ); ?>" data-tps-script="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>">
						<div class="soc-tps-item__main">
							<div class="soc-tps-item__head">
								<strong class="soc-tps-item__name"><?php echo esc_html( $script['name'] ); ?></strong>
								<span class="soc-tps-item__off-pill"><?php esc_html_e( 'Off', 'shopperexpress' ); ?></span>
							</div>
							<div class="soc-tps-item__meta">
								<span><?php echo esc_html( $modes[ $script['mode'] ] ?? $script['mode'] ); ?></span>
								<span><?php echo 'head' === $script['placement'] ? '&lt;head&gt;' : esc_html__( 'Before </body>', 'shopperexpress' ); ?></span>
								<span><?php echo esc_html( $scopes[ $script['scope'] ] ?? $script['scope'] ); ?></span>
							</div>
							<div class="soc-tps-item__diag">
								<?php
								$soc_analysis       = $script['analysis'];
								$soc_health_results = $health_results;
								require __DIR__ . '/partials/script-hosts.php';

								$soc_mode = $script['mode'];
								require __DIR__ . '/partials/script-checks.php';
								?>
							</div>
						</div>

						<div class="soc-tps-item__side">
							<?php if ( $can_edit_code ) : ?>
								<button type="button" class="button button-small soc-tps-edit"><?php esc_html_e( 'Edit', 'shopperexpress' ); ?></button>
								<button type="button" class="button-link soc-tps-item__delete soc-tps-delete"><?php esc_html_e( 'Delete', 'shopperexpress' ); ?></button>
							<?php endif; ?>
							<label class="soc-toggle-row__switch">
								<input type="checkbox" role="switch" class="soc-tps-toggle" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: script name */ __( 'Enable %s', 'shopperexpress' ), $script['name'] ) ); ?>" <?php checked( $script['enabled'] ); ?>>
								<span class="soc-toggle-row__track" aria-hidden="true"></span>
							</label>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( $can_edit_code ) : ?>
			<div id="soc-tps-form" class="soc-tps-form" hidden data-defaults="<?php echo esc_attr( (string) wp_json_encode( $data['defaults'] ?? Script_Manager::default_script() ) ); ?>">
				<input type="hidden" id="soc-tps-id" value="">
				<div class="soc-tps-form__header">
					<h3 id="soc-tps-form-title" class="soc-tps-form__title"><?php esc_html_e( 'New script', 'shopperexpress' ); ?></h3>
				</div>

				<div class="soc-tps-form__body">
					<div class="soc-tps-form__field">
						<label class="soc-tps-form__label" for="soc-tps-name"><?php esc_html_e( 'Name', 'shopperexpress' ); ?></label>
						<input type="text" id="soc-tps-name" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. CarChat widget', 'shopperexpress' ); ?>">
					</div>

					<div class="soc-tps-form__field">
						<label class="soc-tps-form__label" for="soc-tps-code"><?php esc_html_e( 'Code', 'shopperexpress' ); ?></label>
						<textarea id="soc-tps-code" class="large-text code" rows="8" spellcheck="false" placeholder="&lt;script src=&quot;https://…&quot; async&gt;&lt;/script&gt;"></textarea>
						<p class="soc-tps-form__hint"><?php esc_html_e( 'Paste the snippet exactly as the vendor gave it. Shortcodes such as [show field="price"] work.', 'shopperexpress' ); ?></p>
					</div>

					<div class="soc-tps-form__field">
						<span class="soc-tps-form__label" id="soc-tps-mode-label"><?php esc_html_e( 'Loading', 'shopperexpress' ); ?></span>
						<div class="soc-choice-group soc-tps-form__modes" role="radiogroup" aria-labelledby="soc-tps-mode-label">
							<?php foreach ( $mode_choices as $value => $choice ) : ?>
								<label class="soc-choice">
									<input type="radio" name="soc-tps-mode" value="<?php echo esc_attr( $value ); ?>">
									<span class="soc-choice__card">
										<span class="soc-choice__check dashicons dashicons-yes" aria-hidden="true"></span>
										<strong class="soc-choice__title"><?php echo esc_html( $modes[ $value ] ?? $value ); ?></strong>
										<span class="soc-choice__badge"><?php echo esc_html( $choice['badge'] ); ?></span>
										<span class="soc-choice__text"><?php echo esc_html( $choice['text'] ); ?></span>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="soc-tps-form__row">
						<div class="soc-tps-form__field">
							<label class="soc-tps-form__label" for="soc-tps-placement"><?php esc_html_e( 'Printed in', 'shopperexpress' ); ?></label>
							<select id="soc-tps-placement">
								<option value="footer"><?php esc_html_e( 'Before </body>', 'shopperexpress' ); ?></option>
								<option value="head"><?php esc_html_e( '<head>', 'shopperexpress' ); ?></option>
							</select>
						</div>
						<div class="soc-tps-form__field">
							<label class="soc-tps-form__label" for="soc-tps-scope"><?php esc_html_e( 'Pages', 'shopperexpress' ); ?></label>
							<select id="soc-tps-scope">
								<?php foreach ( $scopes as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="soc-tps-form__field">
							<span class="soc-tps-form__label" id="soc-tps-enabled-label"><?php esc_html_e( 'Enabled', 'shopperexpress' ); ?></span>
							<label class="soc-toggle-row__switch soc-tps-form__switch">
								<input type="checkbox" role="switch" id="soc-tps-enabled" aria-labelledby="soc-tps-enabled-label">
								<span class="soc-toggle-row__track" aria-hidden="true"></span>
							</label>
						</div>
					</div>
				</div>

				<div class="soc-tps-form__footer">
					<button type="button" id="soc-tps-cancel" class="button"><?php esc_html_e( 'Cancel', 'shopperexpress' ); ?></button>
					<button type="button" id="soc-tps-save" class="button button-primary"><?php esc_html_e( 'Save script', 'shopperexpress' ); ?></button>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<!-- Page reveal safety -->
	<div class="soc-section">
		<div class="soc-section__title"><?php esc_html_e( 'Page Reveal Safety', 'shopperexpress' ); ?></div>

		<div class="soc-tps-settings">
			<div class="soc-tps-settings__row">
				<div class="soc-tps-settings__body">
					<label class="soc-tps-settings__title" for="soc-tps-reveal-timeout"><?php esc_html_e( 'Show content after at most', 'shopperexpress' ); ?></label>
					<p class="soc-tps-settings__note"><?php esc_html_e( 'Inventory cards, the search bar and some widgets wait behind a loader for the full page load, which includes every third-party file. After this time they are shown anyway. 0 = always wait for the full load (the old behavior).', 'shopperexpress' ); ?></p>
				</div>
				<div class="soc-tps-settings__control">
					<span class="soc-tps-input-unit">
						<input type="number" id="soc-tps-reveal-timeout" min="0" max="30" step="1" inputmode="numeric" value="<?php echo esc_attr( (string) $reveal_timeout ); ?>" />
						<span aria-hidden="true"><?php esc_html_e( 'sec', 'shopperexpress' ); ?></span>
					</span>
					<button type="button" id="soc-tps-save-reveal" class="button button-primary"><?php esc_html_e( 'Save', 'shopperexpress' ); ?></button>
				</div>
			</div>
			<div class="soc-tps-settings__row">
				<div class="soc-tps-settings__body">
					<span class="soc-tps-settings__title"><?php esc_html_e( 'Safe-mode preview', 'shopperexpress' ); ?></span>
					<p class="soc-tps-settings__note"><?php esc_html_e( 'Opens the site with all third-party code switched off (theme option fields and managed scripts), only for you. If a slow page is fast there, one of these scripts is the cause.', 'shopperexpress' ); ?></p>
				</div>
				<div class="soc-tps-settings__control">
					<a class="button soc-tps__btn-icon" href="<?php echo esc_url( $data['safe_mode_url'] ?? home_url( '/' ) ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Open preview', 'shopperexpress' ); ?><span class="dashicons dashicons-external" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'shopperexpress' ); ?></span>
					</a>
				</div>
			</div>
		</div>
	</div>

	<!-- Monitoring -->
	<div class="soc-section">
		<div class="soc-section__title soc-tps__title-row">
			<span><?php esc_html_e( 'Availability Monitoring', 'shopperexpress' ); ?></span>
			<button type="button" id="soc-tps-check-now" class="button soc-tps__btn-icon" <?php disabled( empty( $monitored ) ); ?>>
				<span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Check now', 'shopperexpress' ); ?>
			</button>
		</div>
		<p class="description soc-tps__intro">
			<?php
			printf(
				/* translators: %d: slow threshold in milliseconds */
				esc_html__( 'This server requests every external script file. Above %d ms it is "Slow", on an error or no answer it is "Down". The check shows whether a vendor is down, not how fast it is for every visitor. Switched-off code is not checked.', 'shopperexpress' ),
				(int) Script_Manager::SLOW_MS
			);
			?>
		</p>

		<?php if ( empty( $monitored ) ) : ?>
			<p class="soc-tps-empty soc-tps-empty--compact"><?php esc_html_e( 'No external script files found in the active code.', 'shopperexpress' ); ?></p>
		<?php else : ?>
			<div class="soc-tps-table-wrap">
				<table class="soc-table soc-tps-health">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Script file', 'shopperexpress' ); ?></th>
							<th><?php esc_html_e( 'Used by', 'shopperexpress' ); ?></th>
							<th><?php esc_html_e( 'Status', 'shopperexpress' ); ?></th>
							<th class="soc-tps-health__num"><?php esc_html_e( 'Response', 'shopperexpress' ); ?></th>
							<th><?php esc_html_e( 'Since', 'shopperexpress' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $monitored as $url => $labels ) : ?>
							<?php
							$res      = $health_results[ $url ] ?? null;
							$state    = $res['state'] ?? '';
							$host     = (string) wp_parse_url( $url, PHP_URL_HOST );
							$url_path = (string) wp_parse_url( $url, PHP_URL_PATH );
							?>
							<tr class="soc-tps-health__row--<?php echo esc_attr( $state ? $state : 'none' ); ?>">
								<td class="soc-tps-health__url" title="<?php echo esc_attr( $url ); ?>">
									<strong><?php echo esc_html( $host ); ?></strong>
									<span><?php echo esc_html( $url_path ); ?></span>
								</td>
								<td><?php echo esc_html( implode( ', ', array_unique( $labels ) ) ); ?></td>
								<td>
									<span class="soc-tps-state">
										<span class="soc-tps-dot soc-tps-dot--<?php echo esc_attr( $state ? $state : 'neutral' ); ?>" aria-hidden="true"></span>
										<?php echo esc_html( $state_labels[ $state ] ?? __( 'Not checked', 'shopperexpress' ) ); ?>
									</span>
									<?php if ( ! empty( $res['error'] ) ) : ?>
										<span class="soc-tps-health__error"><?php echo esc_html( $res['error'] ); ?></span>
									<?php endif; ?>
								</td>
								<td class="soc-tps-health__num"><?php echo $res ? esc_html( number_format_i18n( (float) $res['ms'] ) . ' ms' ) : '—'; ?></td>
								<td><?php echo $res && ! empty( $res['since'] ) ? esc_html( wp_date( 'M j, H:i', (int) $res['since'] ) ) : '—'; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="soc-footer-note">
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
			</p>
		<?php endif; ?>

		<div class="soc-toggle-list soc-tps-alerts">
			<?php
			$soc_row = array(
				'id'       => 'soc-tps-alerts-toggle',
				'title'    => __( 'E-mail alerts', 'shopperexpress' ),
				'on'       => $settings['alerts'],
				'note_on'  => __( 'Checked every 15 minutes; e-mail when a script goes down/slow or recovers', 'shopperexpress' ),
				'note_off' => __( 'No background checks', 'shopperexpress' ),
				'desc_on'  => __( 'WP-Cron checks every external script file every 15 minutes and sends one e-mail when one changes state (down, slow, recovered). It does not switch anything off by itself.', 'shopperexpress' ),
				'desc_off' => __( 'Turn on to have WP-Cron check every external script file every 15 minutes and e-mail you when one goes down or slow.', 'shopperexpress' ),
			);
			require __DIR__ . '/partials/toggle-row.php';
			?>
			<div class="soc-tps-alerts__email">
				<label for="soc-tps-alert-email"><?php esc_html_e( 'Send to', 'shopperexpress' ); ?></label>
				<input type="email" id="soc-tps-alert-email" class="regular-text" value="<?php echo esc_attr( $settings['alert_email'] ); ?>" placeholder="<?php echo esc_attr( $data['admin_email'] ?? '' ); ?>" aria-describedby="soc-tps-alert-email-note" />
				<button type="button" id="soc-tps-save-email" class="button"><?php esc_html_e( 'Save', 'shopperexpress' ); ?></button>
				<span id="soc-tps-alert-email-note" class="soc-tps__muted"><?php esc_html_e( 'Empty = site admin e-mail.', 'shopperexpress' ); ?></span>
			</div>
		</div>
	</div>
</div>
