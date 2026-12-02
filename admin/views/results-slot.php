<?php
/**
 * One slot in detail.
 *
 * @var array $lex_exp
 * @var array $lex_report
 * @var array $lex_current
 * @var LE_X_Builder|null $lex_builder
 */

defined( 'ABSPATH' ) || exit;

$lex_s     = $lex_current;
$lex_c     = $lex_s['cmp'];
$lex_slot  = $lex_s['slot'];
$lex_a     = $lex_s['options'][0];
$lex_l     = isset( $lex_s['options'][ $lex_s['vs'] ] ) ? $lex_s['options'][ $lex_s['vs'] ] : $lex_a;
$lex_set   = le_x_get( 'winner' );
$lex_max   = 0.0001;
foreach ( $lex_s['options'] as $lex_o ) {
	$lex_max = max( $lex_max, $lex_o['rate'] );
}
$lex_slot_month = 0;
$lex_vis_total  = array_sum( wp_list_pluck( $lex_s['options'], 'vis' ) );
if ( $lex_s['days'] ) {
	$lex_slot_month = $lex_vis_total / max( 1, ( ( 'ended' === $lex_exp['status'] && $lex_exp['ended_at'] ? strtotime( $lex_exp['ended_at'] . ' UTC' ) : time() ) - $lex_s['start'] ) / DAY_IN_SECONDS ) * 30.4 / max( 0.05, $lex_report['consent_share'] );
}
$lex_extra = $lex_c['ok'] ? $lex_slot_month * ( $lex_c['rb'] - $lex_c['ra'] ) : 0;
$lex_series = $lex_s['series'];
$lex_n      = count( $lex_series );
$lex_events = LE_X_Experiments::timeline( $lex_exp['id'] );
?>
<div class="lex-metrics lex-metrics--5">
	<div class="lex-metric"><span><?php esc_html_e( 'Original converts at', 'le-experiments' ); ?></span><b class="lex-num"><?php echo esc_html( le_x_pct( $lex_c['ra'] ) ); ?></b><small><?php echo esc_html( sprintf( /* translators: 1: conversions, 2: visitors */ __( '%1$s of %2$s visitors', 'le-experiments' ), number_format_i18n( $lex_a['conv'] ), number_format_i18n( $lex_a['vis'] ) ) ); ?></small></div>
	<div class="lex-metric"><span><?php esc_html_e( 'Leader converts at', 'le-experiments' ); ?></span><b class="lex-num"><?php echo esc_html( $lex_s['lead'] ? le_x_pct( $lex_c['rb'] ) : '–' ); ?></b><small><?php echo esc_html( $lex_s['lead'] ? sprintf( __( '%1$s of %2$s visitors', 'le-experiments' ), number_format_i18n( $lex_l['conv'] ), number_format_i18n( $lex_l['vis'] ) ) : __( 'The original is leading', 'le-experiments' ) ); ?></small></div>
	<div class="lex-metric"><span><?php esc_html_e( 'Uplift', 'le-experiments' ); ?></span><b class="lex-num"><?php echo esc_html( $lex_c['ok'] ? le_x_signed( $lex_c['up'] ) : '–' ); ?></b><small class="<?php echo $lex_c['ok'] && $lex_c['lo'] > 0 ? 'is-good' : ''; ?>"><?php echo esc_html( $lex_c['ok'] ? sprintf( /* translators: 1: low, 2: high */ __( 'likely %1$s to %2$s', 'le-experiments' ), le_x_signed( $lex_c['lo'] ), le_x_signed( $lex_c['hi'] ) ) : __( 'not enough data', 'le-experiments' ) ); ?></small></div>
	<div class="lex-metric"><span><?php esc_html_e( 'Chance leader is better', 'le-experiments' ); ?></span><b class="lex-num"><?php echo esc_html( $lex_c['ok'] ? round( $lex_c['chance'] ) . '%' : '–' ); ?></b><small class="<?php echo $lex_s['checks']['chance'] ? 'is-good' : ''; ?>"><?php /* translators: %d: percent */ echo esc_html( sprintf( __( 'Winner needs %d%%', 'le-experiments' ), (int) $lex_set['chance'] ) ); ?></small></div>
	<div class="lex-metric"><span><?php esc_html_e( 'Extra conversions a month', 'le-experiments' ); ?></span><b class="lex-num"><?php echo esc_html( $lex_c['ok'] ? ( $lex_extra >= 0 ? '+' : '−' ) . number_format_i18n( abs( $lex_extra ) ) : '–' ); ?></b><small><?php /* translators: %s: visitors */ echo esc_html( sprintf( __( 'across about %s visitors a month', 'le-experiments' ), number_format_i18n( $lex_slot_month ) ) ); ?></small></div>
</div>

<div class="lex-card">
	<div class="lex-card__head">
		<h2><?php echo esc_html( $lex_slot['label'] ); ?> <?php echo LE_X_Admin::badge( $lex_s['state'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
		<span class="lex-muted"><?php echo esc_html( ( 'new' === $lex_slot['kind'] ? __( 'New section', 'le-experiments' ) : __( 'Existing section', 'le-experiments' ) ) . ' · ' . sprintf( /* translators: %d: day */ __( 'day %d of its count', 'le-experiments' ), $lex_s['days'] ) ); ?></span>
	</div>
	<?php foreach ( $lex_s['options'] as $lex_o ) : ?>
		<div class="lex-option">
			<div><b><?php echo esc_html( le_x_letter( $lex_o['idx'] ) . ' · ' . $lex_o['label'] ); ?></b><span class="lex-num lex-muted"><?php echo esc_html( sprintf( __( '%1$s of %2$s', 'le-experiments' ), number_format_i18n( $lex_o['conv'] ), number_format_i18n( $lex_o['vis'] ) ) ); ?></span></div>
			<span class="lex-meter lex-meter--lg"><span class="<?php echo $lex_o['idx'] === $lex_s['lead'] && $lex_o['vis'] ? 'is-top' : ''; ?>" style="width:<?php echo esc_attr( round( $lex_o['rate'] / $lex_max * 100, 1 ) ); ?>%"></span></span>
			<span class="lex-num lex-strong lex-right"><?php echo esc_html( $lex_o['vis'] ? le_x_pct( $lex_o['rate'] ) : '–' ); ?></span>
			<span class="lex-right">
				<?php if ( $lex_o['template_id'] && $lex_builder && 'applied' !== $lex_s['state'] ) : ?>
					<a class="lex-btn lex-btn--sm lex-btn--ghost" href="<?php echo esc_url( $lex_builder->edit_url( $lex_o['template_id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Edit', 'le-experiments' ); ?></a>
				<?php endif; ?>
				<a class="lex-btn lex-btn--sm lex-btn--ghost" href="<?php echo esc_url( add_query_arg( 'lex', $lex_exp['id'] . ':' . implode( '-', array_map( function ( $sl ) use ( $lex_slot, $lex_o ) { return $sl['id'] === $lex_slot['id'] ? $lex_o['idx'] : 0; }, $lex_exp['slots'] ) ), get_permalink( $lex_exp['post_id'] ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'le-experiments' ); ?></a>
			</span>
		</div>
	<?php endforeach; ?>
	<div class="lex-checks">
		<span class="<?php echo $lex_s['checks']['days'] ? 'is-ok' : ''; ?>"><?php echo $lex_s['checks']['days'] ? '✓' : '•'; ?> <?php echo esc_html( sprintf( '%d/%d %s', $lex_s['days'], (int) $lex_set['min_days'], __( 'days', 'le-experiments' ) ) ); ?></span>
		<span class="<?php echo $lex_s['checks']['conv'] ? 'is-ok' : ''; ?>"><?php echo $lex_s['checks']['conv'] ? '✓' : '•'; ?> <?php echo esc_html( sprintf( __( 'lowest option %1$d/%2$d conversions', 'le-experiments' ), $lex_s['min_conv'], (int) $lex_set['min_conversions'] ) ); ?></span>
		<span class="<?php echo $lex_s['checks']['chance'] ? 'is-ok' : ''; ?>"><?php echo $lex_s['checks']['chance'] ? '✓' : '•'; ?> <?php echo esc_html( sprintf( __( '%1$d%%/%2$d%% chance', 'le-experiments' ), $lex_c['ok'] ? round( $lex_c['chance'] ) : 0, (int) $lex_set['chance'] ) ); ?></span>
		<span class="lex-spacer"></span>
		<?php if ( 'winner' === $lex_s['state'] ) : ?>
			<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( LE_X_Admin::action_url( 'apply', array( 'id' => $lex_exp['id'], 'slot' => $lex_slot['id'], 'option' => $lex_s['lead'] ) ) ); ?>" data-lex-confirm="<?php esc_attr_e( 'Write this option into the page for everyone? A revision is saved first so you can roll back.', 'le-experiments' ); ?>"><?php /* translators: %s: letter */ echo esc_html( sprintf( __( 'Apply %s to the page', 'le-experiments' ), le_x_letter( $lex_s['lead'] ) ) ); ?></a>
		<?php elseif ( 'applied' === $lex_s['state'] ) : ?>
			<span class="lex-btn lex-btn--disabled"><?php esc_html_e( 'Applied', 'le-experiments' ); ?></span>
		<?php else : ?>
			<span class="lex-btn lex-btn--disabled" title="<?php esc_attr_e( 'Unlocks when all three checks pass', 'le-experiments' ); ?>"><?php esc_html_e( 'Apply (locked)', 'le-experiments' ); ?></span>
		<?php endif; ?>
	</div>
	<?php if ( $lex_slot['restart_at'] && 'applied' !== $lex_s['state'] ) : ?>
		<p class="lex-callout is-warn"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Count restarted on %s after one of this slot’s options was edited. Only visitors since then count here.', 'le-experiments' ), get_date_from_gmt( $lex_slot['restart_at'], get_option( 'date_format' ) ) ) ); ?></p>
	<?php endif; ?>
	<?php if ( 'applied' === $lex_s['state'] ) : ?>
		<p class="lex-callout is-good"><?php esc_html_e( 'This option is now part of the page for everyone. The other options were moved to the bin and a revision was saved.', 'le-experiments' ); ?></p>
	<?php endif; ?>
</div>

<?php if ( ! $lex_vis_total ) : ?>
	<div class="lex-card lex-empty"><p><?php esc_html_e( 'No data yet. Charts appear once consenting visitors arrive.', 'le-experiments' ); ?></p></div>
	<?php
	return;
endif;

// ---------- Charts.
list( $lex_ymin, $lex_ymax ) = LE_X_Charts::rate_bounds( $lex_series );
$lex_ra  = array();
$lex_rb  = array();
$lex_ch  = array();
$lex_vol = array();
foreach ( $lex_series as $lex_i => $lex_d ) {
	$lex_ra[]  = ( $lex_i < 2 && $lex_n > 4 ) ? null : $lex_d['ra'];
	$lex_rb[]  = ( $lex_i < 2 && $lex_n > 4 ) ? null : $lex_d['rb'];
	$lex_ch[]  = $lex_d['chance'];
	$lex_vol[] = $lex_d['va'] + $lex_d['vb'];
}
$lex_first_cross = null;
$lex_dipped      = false;
foreach ( $lex_ch as $lex_i => $lex_v ) {
	if ( null === $lex_v ) {
		continue;
	}
	if ( null === $lex_first_cross && $lex_v >= $lex_set['chance'] ) {
		$lex_first_cross = $lex_i;
	} elseif ( null !== $lex_first_cross && $lex_v < $lex_set['chance'] ) {
		$lex_dipped = true;
	}
}
$lex_final = end( $lex_ch );
if ( null === $lex_first_cross ) {
	/* translators: %d: percent */
	$lex_peek = sprintf( __( 'It hasn’t reached %d%% yet.', 'le-experiments' ), (int) $lex_set['chance'] );
} elseif ( $lex_s['days'] < $lex_set['min_days'] && $lex_final >= $lex_set['chance'] ) {
	/* translators: 1: day, 2: min days */
	$lex_peek = sprintf( __( 'Already above the line, but it’s only day %1$d. Early leads often shrink, so it has to hold this until day %2$d.', 'le-experiments' ), $lex_s['days'], (int) $lex_set['min_days'] );
} elseif ( $lex_dipped && $lex_final < $lex_set['chance'] ) {
	/* translators: %d: day */
	$lex_peek = sprintf( __( 'It crossed the line on day %d and then dropped back. That’s why winners wait for the minimum days and conversions.', 'le-experiments' ), $lex_first_cross + 1 );
} elseif ( $lex_dipped ) {
	$lex_peek = sprintf( __( 'It crossed the line on day %d, wobbled below it, then settled above.', 'le-experiments' ), $lex_first_cross + 1 );
} else {
	$lex_peek = sprintf( __( 'It crossed the line on day %d and has stayed above it.', 'le-experiments' ), $lex_first_cross + 1 );
}
$lex_line_y  = 160 - $lex_set['chance'] / 100 * 160;
$lex_min_pos = $lex_n > 1 && $lex_n >= $lex_set['min_days'] ? ( $lex_set['min_days'] - 1 ) / ( $lex_n - 1 ) * 100 : null;
$lex_maxvol  = max( 1, max( $lex_vol ) );

// Edit markers on the slot's own day scale.
$lex_marks = array();
foreach ( $lex_events as $lex_ev ) {
	if ( ! in_array( $lex_ev['kind'], array( 'page', 'option' ), true ) ) {
		continue;
	}
	$lex_t = strtotime( $lex_ev['created_at'] . ' UTC' );
	if ( $lex_t < $lex_s['start'] || $lex_n < 2 ) {
		continue;
	}
	$lex_d       = ( $lex_t - $lex_s['start'] ) / DAY_IN_SECONDS;
	$lex_marks[] = array(
		'pos'  => min( 100, $lex_d / ( $lex_n - 1 ) * 100 ),
		'kind' => $lex_ev['kind'],
		'user' => $lex_ev['user_id'] ? get_the_author_meta( 'display_name', (int) $lex_ev['user_id'] ) : '',
	);
}
?>
<div class="lex-card">
	<div class="lex-card__head">
		<h2><?php esc_html_e( 'Conversion rate over time (running total)', 'le-experiments' ); ?></h2>
		<span class="lex-legend"><span class="is-a"></span><?php echo esc_html( 'A · ' . $lex_a['label'] ); ?> <span class="is-b"></span><?php echo esc_html( le_x_letter( $lex_l['idx'] ) . ' · ' . $lex_l['label'] ); ?></span>
	</div>
	<div class="lex-chart">
		<div class="lex-chart__y"><span class="lex-num"><?php echo esc_html( le_x_pct( $lex_ymax ) ); ?></span><span class="lex-num"><?php echo esc_html( le_x_pct( ( $lex_ymax + $lex_ymin ) / 2 ) ); ?></span><span class="lex-num"><?php echo esc_html( le_x_pct( $lex_ymin ) ); ?></span></div>
		<div class="lex-chart__plot">
			<svg viewBox="0 0 600 200" preserveAspectRatio="none" role="img" aria-label="<?php esc_attr_e( 'Running conversion rate for the original and the leader', 'le-experiments' ); ?>">
				<line x1="0" y1="100" x2="600" y2="100" class="lex-grid-line" vector-effect="non-scaling-stroke"></line>
				<polyline points="<?php echo esc_attr( LE_X_Charts::points( $lex_ra, $lex_ymin, $lex_ymax ) ); ?>" class="lex-line is-a" vector-effect="non-scaling-stroke"></polyline>
				<polyline points="<?php echo esc_attr( LE_X_Charts::points( $lex_rb, $lex_ymin, $lex_ymax ) ); ?>" class="lex-line is-b" vector-effect="non-scaling-stroke"></polyline>
			</svg>
			<?php foreach ( $lex_marks as $lex_m ) : ?>
				<span class="lex-mark is-<?php echo esc_attr( $lex_m['kind'] ); ?>" style="left:<?php echo esc_attr( round( $lex_m['pos'], 2 ) ); ?>%"><em><?php echo esc_html( $lex_m['user'] ? sprintf( /* translators: %s: name */ __( '%s edit', 'le-experiments' ), $lex_m['user'] ) : __( 'Edit', 'le-experiments' ) ); ?></em></span>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="lex-chart__x"><span><?php esc_html_e( 'Day 1', 'le-experiments' ); ?></span><span><?php /* translators: %d: day */ echo esc_html( sprintf( __( 'Day %d', 'le-experiments' ), $lex_n ) ); ?></span></div>
	<p class="lex-note"><?php esc_html_e( 'Early days swing a lot. The lines settling apart and staying apart is what you want to see.', 'le-experiments' ); ?></p>
</div>

<div class="lex-grid2">
	<div class="lex-card">
		<h2><?php esc_html_e( 'Chance the leader is better, day by day', 'le-experiments' ); ?></h2>
		<div class="lex-chart lex-chart--sm">
			<div class="lex-chart__y"><span>100%</span><span>50%</span><span>0%</span></div>
			<div class="lex-chart__plot">
				<svg viewBox="0 0 600 160" preserveAspectRatio="none" role="img" aria-label="<?php esc_attr_e( 'Chance the leading option is better, over time', 'le-experiments' ); ?>">
					<line x1="0" y1="<?php echo esc_attr( $lex_line_y ); ?>" x2="600" y2="<?php echo esc_attr( $lex_line_y ); ?>" class="lex-threshold" vector-effect="non-scaling-stroke"></line>
					<polyline points="<?php echo esc_attr( LE_X_Charts::points( $lex_ch, 0, 100, 600, 160 ) ); ?>" class="lex-line is-chance" vector-effect="non-scaling-stroke"></polyline>
				</svg>
				<span class="lex-threshold__label" style="top:<?php echo esc_attr( round( $lex_line_y / 160 * 100, 2 ) ); ?>%"><?php echo (int) $lex_set['chance']; ?>%</span>
				<?php if ( null !== $lex_min_pos ) : ?>
					<span class="lex-mark is-min" style="left:<?php echo esc_attr( round( $lex_min_pos, 2 ) ); ?>%"><em><?php /* translators: %d: day */ echo esc_html( sprintf( __( 'Day %d minimum', 'le-experiments' ), (int) $lex_set['min_days'] ) ); ?></em></span>
				<?php endif; ?>
			</div>
		</div>
		<p class="lex-note"><?php echo esc_html( $lex_peek ); ?></p>
	</div>

	<div class="lex-card">
		<h2><?php esc_html_e( 'How big is the improvement?', 'le-experiments' ); ?></h2>
		<?php echo LE_X_Charts::range_bar( $lex_c, 'is-lg' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<div class="lex-axis"><span>−40%</span><span><?php esc_html_e( 'No change', 'le-experiments' ); ?></span><span>+100%</span></div>
		<?php if ( $lex_c['ok'] ) : ?>
			<p>
				<b><?php /* translators: %s: estimate */ echo esc_html( sprintf( __( 'Best estimate %s.', 'le-experiments' ), le_x_signed( $lex_c['up'] ) ) ); ?></b>
				<?php
				/* translators: 1: low, 2: high */
				echo esc_html( sprintf( __( '90%% likely between %1$s and %2$s.', 'le-experiments' ), le_x_signed( $lex_c['lo'] ), le_x_signed( $lex_c['hi'] ) ) ) . ' ';
				echo esc_html( $lex_c['lo'] > 0 ? __( 'Even the low end is an improvement.', 'le-experiments' ) : ( $lex_c['hi'] < 0 ? __( 'Even the high end is worse than the original.', 'le-experiments' ) : __( 'The range still includes no change, so it isn’t proven yet.', 'le-experiments' ) ) );
				?>
			</p>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Chance each option is best', 'le-experiments' ); ?></h3>
		<?php
		$lex_best = array(
			array( 'A · ' . $lex_a['label'], 100 - $lex_c['chance'], 'is-a' ),
			array( le_x_letter( $lex_l['idx'] ) . ' · ' . $lex_l['label'], $lex_c['chance'], 'is-b' ),
		);
		foreach ( $lex_best as $lex_b ) :
			?>
			<div class="lex-bestbar"><span class="lex-meter"><span class="<?php echo esc_attr( $lex_b[2] ); ?>" style="width:<?php echo esc_attr( round( $lex_b[1], 1 ) ); ?>%"></span></span><b class="lex-num"><?php echo esc_html( round( $lex_b[1] ) . '%' ); ?></b><small><?php echo esc_html( $lex_b[0] ); ?></small></div>
		<?php endforeach; ?>
		<?php if ( count( $lex_s['options'] ) > 2 ) : ?>
			<p class="lex-note"><?php esc_html_e( 'With three or more options, this compares the original with the current leader.', 'le-experiments' ); ?></p>
		<?php endif; ?>
	</div>
</div>

<div class="lex-card">
	<div class="lex-card__head">
		<h2><?php esc_html_e( 'Counted visitors per day', 'le-experiments' ); ?></h2>
		<span class="lex-num lex-muted"><?php echo esc_html( sprintf( /* translators: 1: average, 2: peak */ __( 'avg %1$s a day · peak %2$s', 'le-experiments' ), number_format_i18n( array_sum( $lex_vol ) / max( 1, $lex_n ) ), number_format_i18n( $lex_maxvol ) ) ); ?></span>
	</div>
	<div class="lex-bars">
		<?php foreach ( $lex_series as $lex_i => $lex_d ) : ?>
			<span class="<?php echo $lex_d['weekend'] ? 'is-weekend' : ''; ?>" style="height:<?php echo esc_attr( round( ( $lex_d['va'] + $lex_d['vb'] ) / $lex_maxvol * 100, 1 ) ); ?>%" title="<?php echo esc_attr( sprintf( __( 'Day %1$d: %2$d visitors', 'le-experiments' ), $lex_i + 1, $lex_d['va'] + $lex_d['vb'] ) ); ?>"></span>
		<?php endforeach; ?>
	</div>
	<p class="lex-note"><?php esc_html_e( 'Darker bars are weekends. Tests run in whole weeks so weekday and weekend visitors are both covered.', 'le-experiments' ); ?></p>
</div>

<?php
$lex_xa = $lex_s['extra'][0];
$lex_xb = $lex_s['extra'][1];
$lex_change = function ( $a, $b, $lower_better = false ) {
	if ( ! $a ) {
		return array( '–', '' );
	}
	$v    = ( $b / $a - 1 ) * 100;
	$good = $lower_better ? $v < 0 : $v > 0;
	return array( le_x_signed( $v ), abs( $v ) < 2 ? '' : ( $good ? 'is-good' : 'is-bad' ) );
};
$lex_funnel = array(
	array( __( 'Visited the page', 'le-experiments' ), 1, 1 ),
	array( __( 'Scrolled three-quarters down', 'le-experiments' ), $lex_xa['scroll'], $lex_xb['scroll'] ),
	array( __( 'Started a form', 'le-experiments' ), $lex_xa['start'], $lex_xb['start'] ),
	array( __( 'Converted', 'le-experiments' ), $lex_xa['conv'], $lex_xb['conv'] ),
);
$lex_sec = array(
	array( __( 'Phone link taps', 'le-experiments' ), le_x_pct( $lex_xa['tel'] ), le_x_pct( $lex_xb['tel'] ), $lex_change( $lex_xa['tel'], $lex_xb['tel'] ) ),
	array( __( 'Form starts', 'le-experiments' ), le_x_pct( $lex_xa['start'] ), le_x_pct( $lex_xb['start'] ), $lex_change( $lex_xa['start'], $lex_xb['start'] ) ),
	array( __( 'Form completion', 'le-experiments' ), le_x_pct( $lex_xa['completion'], 0 ), le_x_pct( $lex_xb['completion'], 0 ), $lex_change( $lex_xa['completion'], $lex_xb['completion'] ) ),
	array( __( 'Scrolled three-quarters', 'le-experiments' ), le_x_pct( $lex_xa['scroll'], 0 ), le_x_pct( $lex_xb['scroll'], 0 ), $lex_change( $lex_xa['scroll'], $lex_xb['scroll'] ) ),
	array( __( 'Bounce rate', 'le-experiments' ), le_x_pct( $lex_xa['bounce'], 0 ), le_x_pct( $lex_xb['bounce'], 0 ), $lex_change( $lex_xa['bounce'], $lex_xb['bounce'], true ) ),
	array( __( 'Engaged time', 'le-experiments' ), round( $lex_xa['engaged'] ) . 's', round( $lex_xb['engaged'] ) . 's', $lex_change( $lex_xa['engaged'], $lex_xb['engaged'] ) ),
);
?>
<div class="lex-grid2">
	<div class="lex-card">
		<h2><?php esc_html_e( 'Where visitors drop off', 'le-experiments' ); ?></h2>
		<?php foreach ( $lex_funnel as $lex_f ) : ?>
			<div class="lex-funnel">
				<b><?php echo esc_html( $lex_f[0] ); ?></b>
				<div><span class="lex-meter"><span class="is-a" style="width:<?php echo esc_attr( max( 1.5, $lex_f[1] * 100 ) ); ?>%"></span></span><span class="lex-num"><?php echo esc_html( le_x_pct( $lex_f[1] ) ); ?></span></div>
				<div><span class="lex-meter"><span class="is-b" style="width:<?php echo esc_attr( max( 1.5, $lex_f[2] * 100 ) ); ?>%"></span></span><span class="lex-num lex-strong"><?php echo esc_html( le_x_pct( $lex_f[2] ) ); ?></span></div>
			</div>
		<?php endforeach; ?>
		<p class="lex-note"><?php esc_html_e( 'Blue = original, orange = leader.', 'le-experiments' ); ?></p>
	</div>
	<div class="lex-card">
		<h2><?php esc_html_e( 'Other things that changed', 'le-experiments' ); ?></h2>
		<table class="lex-table lex-table--tight">
			<thead><tr><th><?php esc_html_e( 'Measure', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Original', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Leader', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Change', 'le-experiments' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $lex_sec as $lex_r ) : ?>
					<tr><td><?php echo esc_html( $lex_r[0] ); ?></td><td class="lex-right lex-num"><?php echo esc_html( $lex_r[1] ); ?></td><td class="lex-right lex-num"><?php echo esc_html( $lex_r[2] ); ?></td><td class="lex-right lex-num lex-strong <?php echo esc_attr( $lex_r[3][1] ); ?>"><?php echo esc_html( $lex_r[3][0] ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $lex_xa['tel'] * $lex_xa['n'] >= 30 && $lex_xb['tel'] * $lex_xb['n'] >= 20 && $lex_c['ok'] && $lex_c['up'] > 0 ) :
			$lex_tel = ( $lex_xb['tel'] / $lex_xa['tel'] - 1 ) * 100;
			if ( $lex_tel <= -10 ) :
				?>
				<p class="lex-callout is-warn"><?php echo esc_html( sprintf( /* translators: 1: tel change, 2: uplift */ __( 'Phone taps %1$s but conversions %2$s. Some people may be using the form instead of calling. Check lead quality in WhatConverts before applying.', 'le-experiments' ), le_x_signed( $lex_tel ), le_x_signed( $lex_c['up'] ) ) ); ?></p>
				<?php
			endif;
		endif;
		?>
	</div>
</div>

<div class="lex-card">
	<div class="lex-card__head">
		<h2><?php esc_html_e( 'Who it works best for', 'le-experiments' ); ?></h2>
		<span class="lex-muted"><?php esc_html_e( 'Each segment’s uplift with its likely range. Smaller groups have wider ranges.', 'le-experiments' ); ?></span>
	</div>
	<div class="lex-scroll">
		<table class="lex-table">
			<thead><tr><th><?php esc_html_e( 'Segment', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Share', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Visitors', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Original', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Leader', 'le-experiments' ); ?></th><th class="lex-right"><?php esc_html_e( 'Uplift', 'le-experiments' ); ?></th><th class="lex-w-range"><?php esc_html_e( 'Likely range', 'le-experiments' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $lex_s['segments'] as $lex_g ) : ?>
					<tr>
						<td><span class="lex-sub"><?php echo esc_html( $lex_g['group'] ); ?></span><b><?php echo esc_html( $lex_g['name'] ); ?></b></td>
						<td class="lex-right lex-num"><?php echo esc_html( le_x_pct( $lex_g['share'], 0 ) ); ?></td>
						<td class="lex-right lex-num lex-muted"><?php echo esc_html( number_format_i18n( $lex_g['vis'] ) ); ?></td>
						<td class="lex-right lex-num"><?php echo esc_html( le_x_pct( $lex_g['cmp']['ra'] ) ); ?></td>
						<td class="lex-right lex-num lex-strong"><?php echo esc_html( le_x_pct( $lex_g['cmp']['rb'] ) ); ?></td>
						<td class="lex-right lex-num lex-strong <?php echo $lex_g['cmp']['ok'] && $lex_g['cmp']['lo'] > 0 ? 'is-good' : ''; ?>"><?php echo esc_html( $lex_g['cmp']['ok'] ? le_x_signed( $lex_g['cmp']['up'] ) : '–' ); ?></td>
						<td><?php echo LE_X_Charts::range_bar( $lex_g['cmp'], 'is-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<p class="lex-note"><?php esc_html_e( 'Use this to spot where a change helps most. Don’t act on one segment alone: small groups throw up chance differences.', 'le-experiments' ); ?></p>
</div>

<div class="lex-card">
	<div class="lex-card__head">
		<h2><?php esc_html_e( 'Daily data (last 14 days)', 'le-experiments' ); ?></h2>
		<a class="lex-btn lex-btn--sm lex-btn--ghost" href="<?php echo esc_url( LE_X_Admin::action_url( 'export', array( 'id' => $lex_exp['id'] ) ) ); ?>"><?php esc_html_e( 'Export every visitor as CSV', 'le-experiments' ); ?></a>
	</div>
	<div class="lex-scroll">
		<table class="lex-table lex-table--tight">
			<thead><tr>
				<th><?php esc_html_e( 'Day', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Visitors A', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php echo esc_html( sprintf( __( 'Visitors %s', 'le-experiments' ), le_x_letter( $lex_l['idx'] ) ) ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Conversions A', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php echo esc_html( sprintf( __( 'Conversions %s', 'le-experiments' ), le_x_letter( $lex_l['idx'] ) ) ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Running rate A', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php echo esc_html( sprintf( __( 'Running rate %s', 'le-experiments' ), le_x_letter( $lex_l['idx'] ) ) ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Chance', 'le-experiments' ); ?></th>
			</tr></thead>
			<tbody>
				<?php
				for ( $lex_i = $lex_n - 1; $lex_i >= max( 0, $lex_n - 14 ); $lex_i-- ) :
					$lex_d = $lex_series[ $lex_i ];
					?>
					<tr>
						<td class="lex-strong"><?php echo esc_html( sprintf( __( 'Day %d', 'le-experiments' ), $lex_i + 1 ) ); ?> <span class="lex-muted"><?php echo esc_html( wp_date( 'D j M', $lex_s['start'] + $lex_i * DAY_IN_SECONDS ) ); ?></span></td>
						<td class="lex-right lex-num"><?php echo (int) $lex_d['va']; ?></td>
						<td class="lex-right lex-num"><?php echo (int) $lex_d['vb']; ?></td>
						<td class="lex-right lex-num"><?php echo (int) $lex_d['ca']; ?></td>
						<td class="lex-right lex-num"><?php echo (int) $lex_d['cb']; ?></td>
						<td class="lex-right lex-num"><?php echo esc_html( null === $lex_d['ra'] ? '–' : le_x_pct( $lex_d['ra'] ) ); ?></td>
						<td class="lex-right lex-num"><?php echo esc_html( null === $lex_d['rb'] ? '–' : le_x_pct( $lex_d['rb'] ) ); ?></td>
						<td class="lex-right lex-num lex-strong"><?php echo esc_html( null === $lex_d['chance'] ? '–' : round( $lex_d['chance'] ) . '%' ); ?></td>
					</tr>
				<?php endfor; ?>
			</tbody>
		</table>
	</div>
</div>
