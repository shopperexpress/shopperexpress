<?php
/**
 * SOC Lead Delivery — log table partial.
 *
 * Required in scope: $logs (array from Lead_Delivery::fetch_logs()).
 *
 * @package Shopperexpress
 */

defined( 'ABSPATH' ) || exit;

$rows     = $logs['rows']     ?? array();
$total    = (int) ( $logs['total']    ?? 0 );
$per_page = (int) ( $logs['per_page'] ?? 25 );
$page     = (int) ( $logs['page']     ?? 1 );
$pages    = $total > 0 ? (int) ceil( $total / $per_page ) : 1;

$status_badge = static function ( string $status ): string {
	$map = array(
		'success' => 'soc-badge--ok',
		'failed'  => 'soc-badge--fail',
		'pending' => 'soc-badge--warn',
		'stuck'   => 'soc-badge--fail',
	);
	$cls = $map[ $status ] ?? 'soc-badge--neutral';
	return '<span class="soc-badge ' . esc_attr( $cls ) . '">' . esc_html( 'skipped' === $status ? __( 'Not sent', 'shopperexpress' ) : ucfirst( $status ) ) . '</span>';
};

$stage_labels = array(
	'form'     => __( 'Form', 'shopperexpress' ),
	'webhook'  => __( 'Webhook', 'shopperexpress' ),
	'received' => __( 'Received', 'shopperexpress' ),
	'api'      => __( 'API', 'shopperexpress' ),
	'email'    => __( 'Email', 'shopperexpress' ),
);

// The latest status of every step the lead has been through, plus the steps it never reached.
$lead_path = static function ( array $row ) use ( $stage_labels ): array {
	$last = array_column( $row['events'], 'status', 'stage' );
	$path = array_intersect_key( array_replace( array_fill_keys( array_keys( $stage_labels ), '' ), $last ), $last );

	if ( isset( $last['webhook'] ) && in_array( $row['status'], array( 'failed', 'pending', 'stuck' ), true ) ) {
		$path += array( 'received' => 'none' );
		if ( ! isset( $last['api'] ) && ! isset( $last['email'] ) ) {
			$path['api'] = 'none';
		}
	}

	if ( 'stuck' === $row['status'] && isset( $path['webhook'] ) ) {
		$path['webhook'] = 'fail';
	}

	return $path;
};

$lead_events = static function ( array $events ) use ( $stage_labels ): string {
	return (string) wp_json_encode(
		array_map(
			static fn( $event ) => array(
				'time'    => $event['created_at'],
				'stage'   => $stage_labels[ $event['stage'] ] ?? $event['stage'],
				'status'  => $event['status'],
				'message' => $event['message'],
				'detail'  => $event['detail'],
			),
			$events
		)
	);
};
?>

<?php if ( empty( $rows ) ) : ?>
	<p class="soc-lead-empty"><?php esc_html_e( 'No lead records found.', 'shopperexpress' ); ?></p>
<?php else : ?>

<table class="soc-table soc-lead-log-table">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Date', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Site', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Form', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Name', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Email', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Phone', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Method', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Path', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Code', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Status', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Retries', 'shopperexpress' ); ?></th>
			<th><?php esc_html_e( 'Actions', 'shopperexpress' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr data-log-id="<?php echo (int) $row['id']; ?>">
				<td><?php echo esc_html( $row['submitted_at'] ?? '' ); ?></td>
				<td><?php echo esc_html( $row['site_name'] ?? '' ); ?></td>
				<td><?php echo esc_html( $row['form_name'] ?? '' ); ?></td>
				<td><?php echo esc_html( trim( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) ) ); ?></td>
				<td><?php echo esc_html( $row['email'] ?? '' ); ?></td>
				<td><?php echo esc_html( $row['phone'] ?? '' ); ?></td>
				<td>
					<span class="soc-badge soc-badge--neutral">
						<?php echo esc_html( strtoupper( $row['delivery_method'] ?? 'email' ) ); ?>
					</span>
				</td>
				<td class="soc-lead-path-cell">
					<?php if ( $row['events'] ) : ?>
						<ol class="soc-lead-path">
							<?php foreach ( $lead_path( $row ) as $stage => $stage_status ) : ?>
								<li class="is-<?php echo esc_attr( $stage_status ); ?>"><?php echo esc_html( $stage_labels[ $stage ] ?? $stage ); ?></li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
					<?php if ( 'success' !== $row['status'] && ! empty( $row['error_message'] ) ) : ?>
						<div class="soc-lead-path-error"><?php echo esc_html( $row['error_message'] ); ?></div>
					<?php elseif ( ! $row['events'] ) : ?>
						—
					<?php endif; ?>
				</td>
				<td><?php echo (int) ( $row['response_code'] ?? 0 ) ?: '—'; ?></td>
				<td><?php echo $status_badge( $row['status'] ?? 'pending' ); // phpcs:ignore ?></td>
				<td><?php echo (int) ( $row['retry_count'] ?? 0 ); ?></td>
				<td class="soc-lead-actions-cell">
					<?php
					$can_resend = \App\Components\Base\Lead_Trace::can_resend( $row );
					?>
					<?php if ( $can_resend || ( 'failed' === $row['status'] && ! empty( $row['adfxml_payload'] ) ) ) : ?>
						<button type="button"
							class="button button-small soc-lead-retry-btn"
							data-log-id="<?php echo (int) $row['id']; ?>">
							<?php echo $can_resend ? esc_html__( 'Resend webhook', 'shopperexpress' ) : esc_html__( 'Retry', 'shopperexpress' ); ?>
						</button>
					<?php endif; ?>
					<?php if ( ! empty( $row['entry_id'] ) ) : ?>
						<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=wpforms-entries&view=details&entry_id=' . (int) $row['entry_id'] ) ); ?>">
							<?php esc_html_e( 'Entry', 'shopperexpress' ); ?>
						</a>
					<?php endif; ?>
					<?php if ( $row['events'] || ! empty( $row['error_message'] ) || ! empty( $row['response_body'] ) || ! empty( $row['adfxml_payload'] ) ) : ?>
						<button type="button"
							class="button button-small soc-lead-detail-btn"
							data-log-id="<?php echo (int) $row['id']; ?>"
							data-error="<?php echo esc_attr( $row['error_message'] ?? '' ); ?>"
							data-response="<?php echo esc_attr( $row['response_body'] ?? '' ); ?>"
							data-payload="<?php echo esc_attr( $row['adfxml_payload'] ?? '' ); ?>"
							data-code="<?php echo (int) ( $row['response_code'] ?? 0 ); ?>"
							data-events="<?php echo esc_attr( $lead_events( $row['events'] ) ); ?>"
							data-name="<?php echo esc_attr( trim( ( $row['first_name'] ?? '' ) . ' ' . ( $row['last_name'] ?? '' ) ) ); ?>"
							data-time="<?php echo esc_attr( $row['submitted_at'] ?? '' ); ?>"
							data-formid="<?php echo esc_attr( $row['form_id'] ?? '' ); ?>">
							<?php esc_html_e( 'Details', 'shopperexpress' ); ?>
						</button>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<!-- Pagination -->
<?php if ( $pages > 1 ) : ?>
<div class="soc-lead-pagination">
	<button type="button"
		class="button soc-lead-page-btn"
		data-page="<?php echo max( 1, $page - 1 ); ?>"
		<?php disabled( $page <= 1 ); ?>>
		&laquo; <?php esc_html_e( 'Prev', 'shopperexpress' ); ?>
	</button>
	<span class="soc-lead-page-info">
		<?php
		printf(
			/* translators: 1: current page, 2: total pages, 3: total rows */
			esc_html__( 'Page %1$d of %2$d (%3$d total)', 'shopperexpress' ),
			$page,
			$pages,
			$total
		);
		?>
	</span>
	<button type="button"
		class="button soc-lead-page-btn"
		data-page="<?php echo min( $pages, $page + 1 ); ?>"
		<?php disabled( $page >= $pages ); ?>>
		<?php esc_html_e( 'Next', 'shopperexpress' ); ?> &raquo;
	</button>
</div>
<?php endif; ?>

<?php endif; ?>
