<?php
/**
 * Results overview: impact, findings, every slot at a glance, interaction,
 * combinations, timeline, page map.
 *
 * @var array $lex_exp
 * @var array $lex_report
 * @var LE_X_Builder|null $lex_builder
 * @var int $lex_combos
 */

defined( 'ABSPATH' ) || exit;

$lex_timeline = LE_X_Experiments::timeline( $lex_exp['id'] );
$lex_started  = $lex_exp['started_at'] ? strtotime( $lex_exp['started_at'] . ' UTC' ) : time();
$lex_span     = max( 1, time() - $lex_started );
$lex_best     = array();
foreach ( $lex_report['slots'] as $lex_s ) {
	$lex_o      = isset( $lex_s['options'][ $lex_s['lead'] ] ) ? $lex_s['options'][ $lex_s['lead'] ] : null;
	$lex_best[] = array( 'slot' => $lex_s['slot']['label'], 'opt' => $lex_o ? le_x_letter( $lex_o['idx'] ) . ' · ' . $lex_o['label'] : '–' );
}
$lex_has_data = $lex_report['visitors'] > 0;
?>
<?php if ( 'draft' === $lex_exp['status'] ) : ?>
	<div class="lex-card lex-empty">
		<h2><?php esc_html_e( 'This experiment hasn’t started yet', 'le-experiments' ); ?></h2>
		<p><?php esc_html_e( 'Finish setting it up, then start it to begin splitting visitors.', 'le-experiments' ); ?></p>
		<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( LE_X_Admin::url( 'wizard', array( 'id' => $lex_exp['id'], 'step' => 2 ) ) ); ?>"><?php esc_html_e( 'Continue set-up', 'le-experiments' ); ?></a>
	</div>
	<?php
	return;
endif;
?>

<?php if ( $lex_report['visitors'] < 50 ) : ?>
	<p class="lex-callout"><?php esc_html_e( 'Fewer than 50 visitors counted so far, so the impact figures below are placeholders. They settle down once more data comes in.', 'le-experiments' ); ?></p>
<?php endif; ?>
<section class="lex-impact" data-lex-impact data-exp="<?php echo (int) $lex_exp['id']; ?>" data-extra="<?php echo esc_attr( round( $lex_report['extra_all'], 2 ) ); ?>">
	<div>
		<span class="lex-eyebrow"><?php esc_html_e( 'Best combination so far', 'le-experiments' ); ?></span>
		<div class="lex-impact__best">
			<?php foreach ( $lex_best as $lex_b ) : ?>
				<span><small><?php echo esc_html( $lex_b['slot'] ); ?></small><?php echo esc_html( $lex_b['opt'] ); ?></span>
			<?php endforeach; ?>
		</div>
	</div>
	<div>
		<span class="lex-eyebrow"><?php esc_html_e( 'If every leader holds', 'le-experiments' ); ?></span>
		<b class="lex-impact__big lex-num"><?php echo esc_html( ( $lex_report['extra_all'] >= 0 ? '+' : '−' ) . number_format_i18n( abs( $lex_report['extra_all'] ) ) ); ?></b>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: base rate, 2: new rate, 3: lift, 4: visitors */
					__( 'extra conversions a month. That takes the page from %1$s to %2$s (%3$s), across about %4$s visitors a month.', 'le-experiments' ),
					le_x_pct( $lex_report['base'] ),
					le_x_pct( $lex_report['base'] * $lex_report['mult_all'] ),
					le_x_signed( ( $lex_report['mult_all'] - 1 ) * 100 ),
					number_format_i18n( $lex_report['month_all'] )
				)
			);
			?>
		</p>
		<p class="lex-impact__proven">
			<?php
			/* translators: %s: conversions */
			echo esc_html( sprintf( __( 'Proven so far (winners only): %s a month', 'le-experiments' ), ( $lex_report['extra_proven'] >= 0 ? '+' : '−' ) . number_format_i18n( abs( $lex_report['extra_proven'] ) ) ) );
			?>
		</p>
	</div>
	<div>
		<label class="lex-eyebrow" for="lex-value"><?php esc_html_e( 'Value of one conversion (£)', 'le-experiments' ); ?></label>
		<input id="lex-value" type="number" min="0" step="10" placeholder="150" data-lex-value>
		<b class="lex-impact__money lex-num" data-lex-money><?php esc_html_e( 'Add a value to see this in £', 'le-experiments' ); ?></b>
		<p data-lex-money-year><?php esc_html_e( 'Use the client’s own figure for what an enquiry or sale is worth.', 'le-experiments' ); ?></p>
		<?php if ( $lex_report['ready'] ) : ?>
			<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( LE_X_Admin::action_url( 'apply_ready', array( 'id' => $lex_exp['id'] ) ) ); ?>" data-lex-confirm="<?php esc_attr_e( 'Write every winning option into the page now? A revision is saved first, and slots still testing carry on.', 'le-experiments' ); ?>">
				<?php /* translators: %d: winners */ echo esc_html( sprintf( _n( 'Apply %d winner now', 'Apply %d winners now', $lex_report['ready'], 'le-experiments' ), $lex_report['ready'] ) ); ?>
			</a>
		<?php else : ?>
			<span class="lex-btn lex-btn--disabled" aria-disabled="true"><?php esc_html_e( 'No winners ready yet', 'le-experiments' ); ?></span>
		<?php endif; ?>
	</div>
</section>
<p class="lex-note">
	<?php
	echo esc_html(
		sprintf(
			/* translators: %s: share */
			__( '%s of this page’s views come from visitors who accepted analytics, so only they are counted. The monthly figures scale up to all visitors.', 'le-experiments' ),
			le_x_pct( $lex_report['consent_share'], 0 )
		)
	);
	?>
</p>

<div class="lex-card">
	<h2><?php esc_html_e( 'What we’ve learned', 'le-experiments' ); ?></h2>
	<?php if ( ! $lex_has_data ) : ?>
		<p class="lex-muted"><?php esc_html_e( 'No visitors counted yet. Results appear as soon as consenting visitors arrive.', 'le-experiments' ); ?></p>
	<?php endif; ?>
	<ul class="lex-findings">
		<?php foreach ( $lex_report['findings'] as $lex_f ) : ?>
			<li class="is-<?php echo esc_attr( $lex_f['tone'] ); ?>"><span aria-hidden="true"><?php echo esc_html( $lex_f['icon'] ); ?></span><div><b><?php echo esc_html( $lex_f['title'] ); ?></b><p><?php echo esc_html( $lex_f['detail'] ); ?></p></div></li>
		<?php endforeach; ?>
	</ul>
</div>

<div class="lex-card">
	<div class="lex-card__head">
		<h2><?php esc_html_e( 'Every slot at a glance', 'le-experiments' ); ?></h2>
		<span class="lex-muted"><?php esc_html_e( 'Bar = likely uplift range (90%). Dot = best estimate. Line = no change.', 'le-experiments' ); ?></span>
	</div>
	<div class="lex-scroll">
		<table class="lex-table">
			<thead><tr>
				<th><?php esc_html_e( 'Slot', 'le-experiments' ); ?></th>
				<th><?php esc_html_e( 'Leading option', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Original', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Leader', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Uplift', 'le-experiments' ); ?></th>
				<th class="lex-w-range"><?php esc_html_e( 'Likely range', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Chance', 'le-experiments' ); ?></th>
				<th><?php esc_html_e( 'Status', 'le-experiments' ); ?></th>
			</tr></thead>
			<tbody>
			<?php
			foreach ( $lex_report['slots'] as $lex_s ) :
				$lex_c = $lex_s['cmp'];
				$lex_o = isset( $lex_s['options'][ $lex_s['lead'] ] ) ? $lex_s['options'][ $lex_s['lead'] ] : null;
				?>
				<tr>
					<td><a class="lex-strong" href="<?php echo esc_url( LE_X_Admin::url( 'results', array( 'id' => $lex_exp['id'], 'slot' => $lex_s['slot']['id'] ) ) ); ?>"><?php echo esc_html( $lex_s['slot']['label'] ); ?></a></td>
					<td><?php echo esc_html( $lex_o ? le_x_letter( $lex_o['idx'] ) . ' · ' . $lex_o['label'] : '–' ); ?></td>
					<td class="lex-right lex-num"><?php echo esc_html( le_x_pct( $lex_c['ra'] ) ); ?></td>
					<td class="lex-right lex-num lex-strong"><?php echo esc_html( $lex_s['lead'] ? le_x_pct( $lex_c['rb'] ) : '–' ); ?></td>
					<td class="lex-right lex-num lex-strong <?php echo $lex_c['ok'] && $lex_c['lo'] > 0 ? 'is-good' : ''; ?>"><?php echo esc_html( $lex_c['ok'] ? le_x_signed( $lex_c['up'] ) : '–' ); ?></td>
					<td>
						<?php echo LE_X_Charts::range_bar( $lex_c ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php if ( $lex_c['ok'] ) : ?><span class="lex-range__ends"><span><?php echo esc_html( le_x_signed( $lex_c['lo'] ) ); ?></span><span><?php echo esc_html( le_x_signed( $lex_c['hi'] ) ); ?></span></span><?php endif; ?>
					</td>
					<td class="lex-right lex-num"><?php echo esc_html( $lex_c['ok'] ? round( $lex_c['chance'] ) . '%' : '–' ); ?></td>
					<td><?php echo LE_X_Admin::badge( $lex_s['state'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>

<div class="lex-grid2">
	<?php
	$lex_int = $lex_report['interaction'];
	if ( $lex_int ) :
		$lex_all_rates = array_merge( $lex_int['rates'][0], $lex_int['rates'][1] );
		$lex_mx        = max( $lex_all_rates );
		$lex_mn        = min( $lex_all_rates );
		?>
		<div class="lex-card">
			<h2><?php echo esc_html( sprintf( /* translators: 1: slot, 2: slot */ __( 'Do slots work together? (%1$s × %2$s)', 'le-experiments' ), $lex_int['x'], $lex_int['y'] ) ); ?></h2>
			<div class="lex-heat">
				<span></span><b><?php echo esc_html( $lex_int['y'] . ' A' ); ?></b><b><?php echo esc_html( $lex_int['y'] . ' B' ); ?></b>
				<?php for ( $lex_i = 0; $lex_i < 2; $lex_i++ ) : ?>
					<b><?php echo esc_html( $lex_int['x'] . ' ' . le_x_letter( $lex_i ) ); ?></b>
					<?php
					for ( $lex_j = 0; $lex_j < 2; $lex_j++ ) :
						$lex_v = $lex_int['rates'][ $lex_i ][ $lex_j ];
						$lex_t = $lex_mx > $lex_mn ? ( $lex_v - $lex_mn ) / ( $lex_mx - $lex_mn ) : 0;
						?>
						<span class="lex-heat__cell lex-num <?php echo $lex_t > 0.66 ? 'is-hi' : ( $lex_t > 0.33 ? 'is-mid' : 'is-lo' ); ?>"><?php echo esc_html( le_x_pct( $lex_v ) ); ?><small><?php echo esc_html( number_format_i18n( $lex_int['grid'][ $lex_i ][ $lex_j ][0] ) ); ?></small></span>
					<?php endfor; ?>
				<?php endfor; ?>
			</div>
			<p><?php echo esc_html( $lex_int['note'] ); ?></p>
		</div>
	<?php endif; ?>

	<div class="lex-card">
		<h2><?php /* translators: %d: combinations */ echo esc_html( sprintf( __( 'All %d combinations', 'le-experiments' ), $lex_combos ) ); ?></h2>
		<?php
		$lex_max_rate = 0;
		foreach ( $lex_report['combos'] as $lex_cb ) {
			$lex_max_rate = max( $lex_max_rate, $lex_cb['rate'] );
		}
		foreach ( $lex_report['combos'] as $lex_cb ) :
			$lex_parts = le_x_combo_parts( $lex_cb['combo'] );
			$lex_name  = array();
			foreach ( $lex_exp['slots'] as $lex_i => $lex_sl ) {
				if ( count( $lex_sl['options'] ) > 1 ) {
					$lex_name[] = $lex_sl['label'] . ' ' . le_x_letter( isset( $lex_parts[ $lex_i ] ) ? $lex_parts[ $lex_i ] : 0 );
				}
			}
			?>
			<div class="lex-combo">
				<span><?php echo esc_html( implode( ' · ', $lex_name ) ); ?></span>
				<span class="lex-num lex-muted"><?php echo esc_html( number_format_i18n( $lex_cb['vis'] ) ); ?></span>
				<span class="lex-num lex-strong"><?php echo esc_html( le_x_pct( $lex_cb['rate'] ) ); ?></span>
				<span class="lex-meter"><span class="<?php echo $lex_cb['rate'] === $lex_max_rate && $lex_max_rate > 0 ? 'is-top' : ''; ?>" style="width:<?php echo esc_attr( $lex_max_rate ? round( $lex_cb['rate'] / $lex_max_rate * 100, 1 ) : 0 ); ?>%"></span></span>
			</div>
		<?php endforeach; ?>
		<?php if ( ! $lex_report['combos'] ) : ?>
			<p class="lex-muted"><?php esc_html_e( 'No visitors yet.', 'le-experiments' ); ?></p>
		<?php endif; ?>
		<p class="lex-note"><?php esc_html_e( 'Context only: each combination gets a fraction of the visitors. Winners are judged slot by slot, using everyone.', 'le-experiments' ); ?></p>
	</div>
</div>

<div class="lex-grid2 lex-grid2--wide">
	<div class="lex-card">
		<h2><?php esc_html_e( 'Timeline', 'le-experiments' ); ?></h2>
		<div class="lex-timeline" aria-hidden="true">
			<span class="lex-timeline__track"></span>
			<?php
			foreach ( $lex_timeline as $lex_ev ) :
				if ( ! in_array( $lex_ev['kind'], array( 'page', 'option', 'apply', 'warn' ), true ) ) {
					continue;
				}
				$lex_pos = min( 100, max( 0, ( strtotime( $lex_ev['created_at'] . ' UTC' ) - $lex_started ) / $lex_span * 100 ) );
				?>
				<span class="lex-timeline__dot is-<?php echo esc_attr( $lex_ev['kind'] ); ?>" style="left:<?php echo esc_attr( round( $lex_pos, 2 ) ); ?>%"></span>
			<?php endforeach; ?>
		</div>
		<ol class="lex-events">
			<?php
			foreach ( array_reverse( $lex_timeline ) as $lex_ev ) :
				$lex_user = $lex_ev['user_id'] ? get_userdata( (int) $lex_ev['user_id'] ) : null;
				$lex_day  = $lex_exp['started_at'] ? max( 1, (int) floor( ( strtotime( $lex_ev['created_at'] . ' UTC' ) - $lex_started ) / DAY_IN_SECONDS ) + 1 ) : 0;
				?>
				<li class="is-<?php echo esc_attr( $lex_ev['kind'] ); ?>">
					<span class="lex-events__when"><?php echo esc_html( $lex_ev['created_at'] >= $lex_exp['started_at'] && $lex_exp['started_at'] ? sprintf( /* translators: %d: day */ __( 'Day %d', 'le-experiments' ), $lex_day ) : __( 'Set-up', 'le-experiments' ) ); ?></span>
					<div>
						<b><?php echo esc_html( $lex_user ? $lex_user->display_name : __( 'System', 'le-experiments' ) ); ?></b>
						<span><?php echo esc_html( $lex_ev['message'] ); ?></span>
						<small><?php echo esc_html( get_date_from_gmt( $lex_ev['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></small>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
		<p class="lex-note"><span class="lex-dot is-page"></span> <?php esc_html_e( 'Page edit, applied to every combination', 'le-experiments' ); ?> · <span class="lex-dot is-option"></span> <?php esc_html_e( 'Edit to a tested option, so that slot’s count restarted', 'le-experiments' ); ?></p>
	</div>

	<div class="lex-card">
		<h2><?php esc_html_e( 'Where the slots are', 'le-experiments' ); ?></h2>
		<div class="lex-map">
			<?php
			$lex_outline = $lex_builder ? $lex_builder->outline( $lex_exp['post_id'] ) : array();
			$lex_by_anchor = array();
			foreach ( $lex_report['slots'] as $lex_s ) {
				$lex_by_anchor[ $lex_s['slot']['kind'] . '|' . $lex_s['slot']['anchor'] ][] = $lex_s;
			}
			$lex_print_slot = function ( $lex_s ) {
				$lex_o = isset( $lex_s['options'][ $lex_s['lead'] ] ) ? $lex_s['options'][ $lex_s['lead'] ] : null;
				printf( '<div class="lex-map__slot"><b>%s</b><span>%s</span></div>', esc_html( $lex_s['slot']['label'] ), esc_html( $lex_o ? le_x_letter( $lex_o['idx'] ) . ' · ' . $lex_o['label'] : '' ) );
			};
			foreach ( isset( $lex_by_anchor['new|__top'] ) ? $lex_by_anchor['new|__top'] : array() as $lex_s ) {
				$lex_print_slot( $lex_s );
			}
			foreach ( $lex_outline as $lex_row ) {
				if ( isset( $lex_by_anchor[ 'existing|' . $lex_row['id'] ] ) ) {
					foreach ( $lex_by_anchor[ 'existing|' . $lex_row['id'] ] as $lex_s ) {
						$lex_print_slot( $lex_s );
					}
				} else {
					printf( '<div class="lex-map__section">%s</div>', esc_html( $lex_row['label'] ) );
				}
				foreach ( isset( $lex_by_anchor[ 'new|' . $lex_row['id'] ] ) ? $lex_by_anchor[ 'new|' . $lex_row['id'] ] : array() as $lex_s ) {
					$lex_print_slot( $lex_s );
				}
			}
			?>
		</div>
		<p class="lex-note"><?php esc_html_e( 'Orange: tested slots, showing the option that’s leading. Grey: one shared page, the same for everyone.', 'le-experiments' ); ?></p>
	</div>
</div>
