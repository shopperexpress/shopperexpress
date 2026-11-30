<?php
/**
 * SOC → Intice Nexus → Events tab: Inventory Health (cache state + incident history).
 *
 * Read live on every render (not via the 1-minute SOC_Cache of the module data), so a
 * fresh incident is visible right away. Never contacts Nexus. History is kept for
 * Intice_Api_Client::EVENTS_RETENTION (7 days).
 *
 * @package Shopperexpress
 */

defined( 'ABSPATH' ) || exit;

$inv_client = \App\Components\Api\Intice_Api_Client::instance();
$inv_events = \App\Components\Api\Intice_Api_Client::get_events( 100 );
$inv_codes  = \App\Components\Api\Intice_Api_Client::event_codes();
$fmt_count  = static fn( $n ): string => null === $n ? '' : number_format_i18n( $n );

// Severity shown in the list: err | warn | info | ok. Falls back to the code's level.
$inv_sev_map = array(
	'empty_rejected'  => 'info',
	'empty_confirmed' => 'ok',
);
$inv_sev_of  = static function ( string $code ) use ( $inv_codes, $inv_sev_map ): string {
	if ( isset( $inv_sev_map[ $code ] ) ) {
		return $inv_sev_map[ $code ];
	}
	$level = $inv_codes[ $code ]['level'] ?? 'info';

	return 'fail' === $level ? 'err' : ( 'warn' === $level ? 'warn' : 'ok' );
};

// One card per inventory: which layer visitors are served from right now.
$inv_cards     = array();
$inv_attention = 0;
foreach ( array(
	'new'  => __( 'New inventory', 'shopperexpress' ),
	'used' => __( 'Used inventory', 'shopperexpress' ),
) as $cond => $cond_label ) {
	$st     = $inv_client->get_cache_state( $cond );
	$layers = array(
		'live'  => array( __( 'Live', 'shopperexpress' ), $st['live'] ),
		'stale' => array( __( 'Stale · 2h', 'shopperexpress' ), $st['stale'] ),
		'last'  => array( __( 'Last good · 3d', 'shopperexpress' ), $st['last_good'] ),
	);

	$serving = '';
	foreach ( $layers as $key => $layer ) {
		if ( null !== $layer[1] && $layer[1] > 0 ) {
			$serving = $key;
			break;
		}
	}

	if ( 'live' === $serving ) {
		$tone  = 'ok';
		$badge = __( 'Live', 'shopperexpress' );
	} elseif ( '' !== $serving ) {
		$tone  = 'warn';
		$badge = 'stale' === $serving ? __( 'Serving stale copy', 'shopperexpress' ) : __( 'Serving last good copy', 'shopperexpress' );
		++$inv_attention;
	} else {
		$tone  = 'err';
		$badge = __( 'Nothing to show', 'shopperexpress' );
		++$inv_attention;
	}

	$confirmed_empty = false;
	foreach ( $inv_events as $e ) {
		if ( ( $e['condition'] ?? '' ) === $cond ) {
			$confirmed_empty = 'empty_confirmed' === ( $e['code'] ?? '' );
			break; // Newest event for this inventory decides.
		}
	}

	$inv_cards[] = array(
		'label'   => $cond_label,
		'tone'    => $tone,
		'badge'   => $badge,
		'count'   => '' !== $serving ? (int) $layers[ $serving ][1] : 0,
		'caption' => '' !== $serving
			? __( 'vehicles shown to visitors', 'shopperexpress' )
			: ( $confirmed_empty ? __( 'vehicles · empty confirmed by Nexus', 'shopperexpress' ) : __( 'vehicles · nothing cached', 'shopperexpress' ) ),
		'layers'  => $layers,
		'serving' => $serving,
		'fetched' => $st['fetched_at'],
	);
}

// Rows for the list + chip counters.
$inv_rows   = array();
$inv_counts = array(
	'all'  => 0,
	'err'  => 0,
	'warn' => 0,
	'ok'   => 0,
);
foreach ( $inv_events as $event ) {
	$code = (string) ( $event['code'] ?? '' );
	$sev  = $inv_sev_of( $code );
	$test = ! empty( $event['test'] ) || false !== strpos( (string) ( $event['detail'] ?? '' ), '[TEST' );

	$inv_rows[] = array(
		'sev'    => $sev,
		'title'  => $inv_codes[ $code ]['label'] ?? $code,
		'inv'    => ucfirst( (string) ( $event['condition'] ?? '' ) ),
		'test'   => $test,
		'detail' => (string) ( $event['detail'] ?? '' ),
		'saw'    => (string) ( $event['served'] ?? '' ),
		'count'  => (int) ( $event['count'] ?? 1 ),
		'when'   => sprintf( /* translators: %s: time difference. */ __( '%s ago', 'shopperexpress' ), human_time_diff( (int) $event['last'] ) ),
		'exact'  => wp_date( 'Y-m-d H:i:s', (int) $event['last'] ),
		'code'   => in_array( $code, array( 'nexus_error', 'cold_no_history', 'filters_excluded_all' ), true ),
	);
}

$inv_icons    = array(
	'ok'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1E6B3A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>',
	'info' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2160A8" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>',
	'warn' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#9A6200" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>',
	'err'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#9B1C1C" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/></svg>',
);
?>
<style>
	.ih { margin-top: 20px; background: #fff; border: 1px solid #e3e5e8; border-radius: 12px; padding: 20px; color: #1d2327; font-size: 14px; }
	.ih * { box-sizing: border-box; }
	.ih h2, .ih h3 { margin: 0; font-weight: 600; }
	.ih__head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
	.ih__title { display: flex; align-items: center; gap: 10px; }
	.ih__title h2 { font-size: 16px; }
	.ih__pill { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 500; }
	.ih__pill--ok { background: #e8f5ec; color: #1e6b3a; }
	.ih__pill--warn { background: #fdf3dc; color: #7a4f00; }
	.ih__pill--err { background: #fdecec; color: #9b1c1c; }
	.ih__lead { margin: 8px 0 18px; font-size: 13px; line-height: 1.55; color: #50575e; max-width: 760px; }
	.ih__cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; }
	.ih__card { border: 1px solid #e3e5e8; border-radius: 12px; padding: 16px 18px; }
	.ih__card--err { border-color: #f0b9b9; }
	.ih__card-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
	.ih__card-head h3 { font-size: 14px; }
	.ih__big { margin: 12px 0 14px; display: flex; align-items: baseline; gap: 8px; }
	.ih__big strong { font-size: 30px; font-weight: 600; line-height: 1; }
	.ih__big--err strong { color: #9b1c1c; }
	.ih__big span { font-size: 13px; color: #50575e; }
	.ih__layers { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
	.ih__layer { border: 1px solid #e3e5e8; border-radius: 8px; padding: 8px 10px; }
	.ih__layer small { display: block; font-size: 11px; color: #646970; }
	.ih__layer b { font-size: 15px; font-weight: 400; }
	.ih__layer--empty b { color: #8c8f94; }
	.ih__layer--on { border: 2px solid #2160a8; background: #eaf1fa; padding: 7px 9px; }
	.ih__layer--on small { color: #2160a8; font-weight: 500; }
	.ih__layer--on b { font-weight: 600; color: #174a85; }
	.ih__fetched { margin-top: 12px; font-size: 12px; color: #646970; }
	.ih__bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 28px; }
	.ih__bar h3 { font-size: 14px; }
	.ih__filters { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
	.ih__chip { font: inherit; font-size: 13px; min-height: 34px; padding: 0 12px; border-radius: 999px; cursor: pointer; border: 1px solid #dcdfe3; background: #fff; color: #50575e; }
	.ih__chip[aria-pressed="true"] { border-color: #2160a8; background: #eaf1fa; color: #174a85; font-weight: 600; }
	.ih__chip span { opacity: .85; }
	.ih__scroll { margin-top: 10px; overflow-x: auto; }
	.ih__table { min-width: 640px; }
	.ih__row { display: grid; grid-template-columns: 28px minmax(0, 1fr) 190px 90px; gap: 14px; align-items: start; padding: 14px 12px; border-bottom: 1px solid #eef0f2; background: #fff; }
	.ih__row--err { background: #fdf2f2; }
	.ih__row--th { padding: 8px 12px; font-size: 11px; font-weight: 600; letter-spacing: .04em; color: #646970; border-bottom: 1px solid #e3e5e8; align-items: center; }
	.ih__row-title { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
	.ih__row-title b { font-size: 13px; font-weight: 600; }
	.ih__row--err .ih__row-title b { color: #9b1c1c; }
	.ih__tag { font-size: 11px; padding: 1px 7px; border-radius: 4px; background: #f0f1f2; color: #50575e; }
	.ih__tag--test { font-family: ui-monospace, monospace; padding: 1px 6px; background: none; border: 1px dashed #a7aaad; }
	.ih__detail { margin-top: 4px; font-size: 12px; line-height: 1.5; color: #50575e; word-break: break-word; }
	.ih__detail--code { font-family: ui-monospace, monospace; }
	.ih__saw { font-size: 13px; }
	.ih__row--err .ih__saw { color: #9b1c1c; font-weight: 500; }
	.ih__when { font-size: 12px; color: #646970; text-align: right; }
	.ih__none { padding: 28px 12px; text-align: center; font-size: 13px; color: #646970; }
	.ih__foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 8px; padding-top: 14px; border-top: 1px solid #e3e5e8; font-size: 12px; color: #646970; }
	.ih__clear { font: inherit; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 0 14px; border-radius: 8px; border: 1px solid #e9b4b4; background: #fff; color: #9b1c1c; cursor: pointer; }
	@media (max-width: 782px) { .ih__row { grid-template-columns: 28px minmax(0, 1fr); } .ih__row .ih__saw, .ih__row .ih__when { grid-column: 2; text-align: left; } .ih__row--th { display: none; } }
</style>

<div class="ih" id="soc-inventory-health">
	<div class="ih__head">
		<div class="ih__title">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#3c434a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg>
			<h2><?php esc_html_e( 'Inventory health', 'shopperexpress' ); ?></h2>
		</div>
		<?php if ( $inv_attention > 0 ) : ?>
			<span class="ih__pill ih__pill--warn">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of inventories. */
						_n( '%d inventory needs attention', '%d inventories need attention', $inv_attention, 'shopperexpress' ),
						$inv_attention
					)
				);
				?>
			</span>
		<?php else : ?>
			<span class="ih__pill ih__pill--ok"><?php esc_html_e( 'All inventories healthy', 'shopperexpress' ); ?></span>
		<?php endif; ?>
	</div>
	<p class="ih__lead"><?php esc_html_e( 'Visitors get the first layer that holds vehicles: the live cache, then the 2-hour stale copy, then the 3-day safety copy.', 'shopperexpress' ); ?></p>

	<div class="ih__cards">
		<?php foreach ( $inv_cards as $card ) : ?>
			<article class="ih__card<?php echo 'err' === $card['tone'] ? ' ih__card--err' : ''; ?>">
				<div class="ih__card-head">
					<h3><?php echo esc_html( $card['label'] ); ?></h3>
					<span class="ih__pill ih__pill--<?php echo esc_attr( $card['tone'] ); ?>"><?php echo esc_html( $card['badge'] ); ?></span>
				</div>
				<div class="ih__big<?php echo 'err' === $card['tone'] ? ' ih__big--err' : ''; ?>">
					<strong><?php echo esc_html( number_format_i18n( $card['count'] ) ); ?></strong>
					<span><?php echo esc_html( $card['caption'] ); ?></span>
				</div>
				<div class="ih__layers">
					<?php foreach ( $card['layers'] as $key => $layer ) : ?>
						<?php
						$is_on    = $card['serving'] === $key;
						$is_empty = null === $layer[1];
						$cls      = 'ih__layer' . ( $is_on ? ' ih__layer--on' : '' ) . ( $is_empty ? ' ih__layer--empty' : '' );
						?>
						<div class="<?php echo esc_attr( $cls ); ?>">
							<small><?php echo esc_html( $layer[0] . ( $is_on ? ' · ' . __( 'serving', 'shopperexpress' ) : '' ) ); ?></small>
							<b><?php echo $is_empty ? esc_html__( 'Empty', 'shopperexpress' ) : esc_html( $fmt_count( $layer[1] ) ); ?></b>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="ih__fetched">
					<?php
					echo $card['fetched']
						? esc_html( sprintf( /* translators: %s: time difference. */ __( 'Fetched from Nexus %s ago', 'shopperexpress' ), human_time_diff( $card['fetched'] ) ) )
						: esc_html__( 'Never fetched from Nexus', 'shopperexpress' );
					?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>

	<div class="ih__bar">
		<h3><?php esc_html_e( 'Recent events', 'shopperexpress' ); ?></h3>
		<div class="ih__filters" id="ih-filters">
			<?php
			foreach ( array(
				'all'  => __( 'All', 'shopperexpress' ),
				'err'  => __( 'Errors', 'shopperexpress' ),
				'warn' => __( 'Warnings', 'shopperexpress' ),
				'ok'   => __( 'Resolved', 'shopperexpress' ),
			) as $key => $label ) :
				?>
				<button type="button" class="ih__chip" data-ih-filter="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo 'all' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?> <span data-ih-count="<?php echo esc_attr( $key ); ?>"></span></button>
			<?php endforeach; ?>
		</div>
	</div>

	<?php if ( empty( $inv_rows ) ) : ?>
		<p class="ih__none">
			<span class="ih__pill ih__pill--ok"><?php esc_html_e( 'No incidents', 'shopperexpress' ); ?></span>
			<?php esc_html_e( 'Nothing has reduced or hidden inventory numbers in the last 7 days.', 'shopperexpress' ); ?>
		</p>
	<?php else : ?>
		<div class="ih__scroll">
			<div class="ih__table" id="ih-list">
				<div class="ih__row ih__row--th">
					<span></span>
					<span><?php esc_html_e( 'EVENT', 'shopperexpress' ); ?></span>
					<span><?php esc_html_e( 'VISITORS SAW', 'shopperexpress' ); ?></span>
					<span style="text-align:right"><?php esc_html_e( 'WHEN', 'shopperexpress' ); ?></span>
				</div>
				<?php foreach ( $inv_rows as $row ) : ?>
					<?php
					// "info" rows count under Warnings, like the chip counters in the design.
					$bucket = 'info' === $row['sev'] ? 'warn' : $row['sev'];
					?>
					<div class="ih__row<?php echo 'err' === $row['sev'] ? ' ih__row--err' : ''; ?>" data-ih-sev="<?php echo esc_attr( $bucket ); ?>">
						<div style="padding-top:1px"><?php echo $inv_icons[ $row['sev'] ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG markup. ?></div>
						<div style="min-width:0">
							<div class="ih__row-title">
								<b><?php echo esc_html( $row['title'] ); ?></b>
								<span class="ih__tag"><?php echo esc_html( $row['inv'] ); ?></span>
								<?php if ( $row['count'] > 1 ) : ?>
									<span class="ih__tag">×<?php echo esc_html( $row['count'] ); ?></span>
								<?php endif; ?>
								<?php if ( $row['test'] ) : ?>
									<span class="ih__tag ih__tag--test">TEST</span>
								<?php endif; ?>
							</div>
							<div class="ih__detail<?php echo $row['code'] ? ' ih__detail--code' : ''; ?>"><?php echo esc_html( $row['detail'] ); ?></div>
						</div>
						<div class="ih__saw"><?php echo esc_html( $row['saw'] ); ?></div>
						<div class="ih__when" title="<?php echo esc_attr( $row['exact'] ); ?>"><?php echo esc_html( $row['when'] ); ?></div>
					</div>
				<?php endforeach; ?>
				<div class="ih__none" id="ih-none" style="display:none"><?php esc_html_e( 'No events match this filter.', 'shopperexpress' ); ?></div>
			</div>
		</div>
	<?php endif; ?>

	<div class="ih__foot">
		<span><?php esc_html_e( 'Events older than 7 days are removed automatically.', 'shopperexpress' ); ?></span>
		<?php if ( ! empty( $inv_rows ) ) : ?>
			<button type="button" class="ih__clear" id="soc-clear-inventory-events">
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
				<?php esc_html_e( 'Clear events', 'shopperexpress' ); ?>
			</button>
		<?php endif; ?>
	</div>
</div>

<script>
jQuery(function ($) {
	var $root = $('#soc-inventory-health'), filter = 'all';

	function apply() {
		var shown = 0, counts = { all: 0, err: 0, warn: 0, ok: 0 };
		$root.find('[data-ih-sev]').each(function () {
			var $r = $(this), sev = $r.data('ih-sev');
			counts.all++; counts[sev]++;
			var on = filter === 'all' || filter === sev;
			$r.toggle(on);
			if (on) { shown++; }
		});
		$.each(counts, function (k, v) { $root.find('[data-ih-count="' + k + '"]').text(v); });
		$('#ih-none').toggle(shown === 0);
	}

	$root.off('click.ih').on('click.ih', '[data-ih-filter]', function () {
		filter = $(this).data('ih-filter');
		$root.find('[data-ih-filter]').attr('aria-pressed', 'false');
		$(this).attr('aria-pressed', 'true');
		apply();
	});

	$(document).off('click.socInvEvents').on('click.socInvEvents', '#soc-clear-inventory-events', function () {
		$.post(socData.ajaxUrl, { action: 'soc_clear_inventory_events', nonce: socData.nonce })
			.always(function () { location.reload(); });
	});

	apply();
});
</script>
