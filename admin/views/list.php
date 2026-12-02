<?php
/**
 * All experiments.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$lex_filter = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'all';
// phpcs:enable

$lex_all     = LE_X_Experiments::all();
$lex_rows    = array();
$lex_running = 0;
$lex_ready   = 0;
$lex_slots   = 0;
$lex_vis30   = 0;
$lex_edits   = 0;

global $wpdb;
$lex_since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
$lex_vis30 = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . LE_X_DB::table( 'visitors' ) . ' WHERE first_seen >= %s', $lex_since ) ); // phpcs:ignore WordPress.DB
$lex_edits = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . LE_X_DB::table( 'log' ) . " WHERE kind IN ('page','option') AND created_at >= %s", $lex_since ) ); // phpcs:ignore WordPress.DB

foreach ( $lex_all as $lex_exp ) {
	$lex_report = 'draft' === $lex_exp['status'] ? null : LE_X_Stats::report( $lex_exp );
	$lex_state  = $lex_exp['status'];
	if ( 'running' === $lex_state ) {
		$lex_running++;
		$lex_slots += count( LE_X_Experiments::testing_slots( $lex_exp ) );
	}
	$lex_r = $lex_report ? $lex_report['ready'] : 0;
	$lex_ready += $lex_r;

	$lex_group = in_array( $lex_state, array( 'running', 'paused' ), true ) ? 'running' : $lex_state;
	if ( 'all' !== $lex_filter && $lex_filter !== $lex_group ) {
		continue;
	}
	$lex_rows[] = array( 'exp' => $lex_exp, 'report' => $lex_report, 'ready' => $lex_r );
}
$lex_min_days = (int) le_x_get( 'winner', 'min_days' );
?>
<div class="lex-titlebar">
	<div>
		<h1><?php esc_html_e( 'Experiments', 'le-experiments' ); ?></h1>
		<p><?php esc_html_e( 'Test sections of a page in every combination. Edits to the rest of the page carry on as normal.', 'le-experiments' ); ?></p>
	</div>
	<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( LE_X_Admin::url( 'wizard' ) ); ?>"><?php esc_html_e( 'New experiment', 'le-experiments' ); ?></a>
</div>

<div class="lex-metrics">
	<div class="lex-metric"><span><?php esc_html_e( 'Running now', 'le-experiments' ); ?></span><b class="lex-num"><?php echo (int) $lex_running; ?></b><small><?php /* translators: %d: slots */ echo esc_html( sprintf( _n( '%d slot being tested', '%d slots being tested', $lex_slots, 'le-experiments' ), $lex_slots ) ); ?></small></div>
	<div class="lex-metric"><span><?php esc_html_e( 'Counted visitors, 30 days', 'le-experiments' ); ?></span><b class="lex-num"><?php echo esc_html( number_format_i18n( $lex_vis30 ) ); ?></b><small><?php esc_html_e( 'Visitors who accepted analytics', 'le-experiments' ); ?></small></div>
	<div class="lex-metric"><span><?php esc_html_e( 'Ready to apply', 'le-experiments' ); ?></span><b class="lex-num"><?php echo (int) $lex_ready; ?></b><small class="<?php echo $lex_ready ? 'is-good' : ''; ?>"><?php esc_html_e( 'Winners waiting to go live', 'le-experiments' ); ?></small></div>
	<div class="lex-metric"><span><?php esc_html_e( 'Page edits during tests', 'le-experiments' ); ?></span><b class="lex-num"><?php echo (int) $lex_edits; ?></b><small><?php esc_html_e( 'Last 30 days, logged on each timeline', 'le-experiments' ); ?></small></div>
</div>

<div class="lex-chips" role="group" aria-label="<?php esc_attr_e( 'Filter by status', 'le-experiments' ); ?>">
	<?php foreach ( array( 'all' => __( 'All', 'le-experiments' ), 'running' => __( 'Running', 'le-experiments' ), 'draft' => __( 'Drafts', 'le-experiments' ), 'ended' => __( 'Ended', 'le-experiments' ) ) as $lex_k => $lex_l ) : ?>
		<a class="lex-chip<?php echo $lex_k === $lex_filter ? ' is-on' : ''; ?>" href="<?php echo esc_url( LE_X_Admin::url( 'list', array( 'status' => $lex_k ) ) ); ?>"><?php echo esc_html( $lex_l ); ?></a>
	<?php endforeach; ?>
</div>

<div class="lex-card lex-card--flush">
	<?php if ( ! $lex_rows ) : ?>
		<div class="lex-empty">
			<h2><?php esc_html_e( 'No experiments here yet', 'le-experiments' ); ?></h2>
			<p><?php esc_html_e( 'Pick a page, choose the sections to test, and build the options in your page builder.', 'le-experiments' ); ?></p>
			<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( LE_X_Admin::url( 'wizard' ) ); ?>"><?php esc_html_e( 'New experiment', 'le-experiments' ); ?></a>
		</div>
	<?php else : ?>
	<div class="lex-scroll">
		<table class="lex-table">
			<thead><tr>
				<th><?php esc_html_e( 'Experiment', 'le-experiments' ); ?></th>
				<th><?php esc_html_e( 'What’s tested', 'le-experiments' ); ?></th>
				<th><?php esc_html_e( 'Goal', 'le-experiments' ); ?></th>
				<th><?php esc_html_e( 'Status', 'le-experiments' ); ?></th>
				<th class="lex-w-progress"><?php esc_html_e( 'Progress', 'le-experiments' ); ?></th>
				<th class="lex-right"><?php esc_html_e( 'Next step', 'le-experiments' ); ?></th>
			</tr></thead>
			<tbody>
			<?php
			foreach ( $lex_rows as $lex_row ) :
				$lex_exp    = $lex_row['exp'];
				$lex_report = $lex_row['report'];
				$lex_tslots = $lex_exp['slots'];
				$lex_combos = LE_X_Experiments::combo_count( $lex_exp );
				$lex_link   = 'draft' === $lex_exp['status'] ? LE_X_Admin::url( 'wizard', array( 'id' => $lex_exp['id'], 'step' => 2 ) ) : LE_X_Admin::url( 'results', array( 'id' => $lex_exp['id'] ) );

				$lex_slowest = null;
				if ( $lex_report ) {
					foreach ( $lex_report['slots'] as $lex_s ) {
						if ( 'running' === $lex_s['state'] && ( null === $lex_slowest || $lex_s['days'] < $lex_slowest ) ) {
							$lex_slowest = $lex_s['days'];
						}
					}
				}
				if ( 'draft' === $lex_exp['status'] ) {
					$lex_prog = 0;
					$lex_plab = __( 'Not started', 'le-experiments' );
				} elseif ( 'ended' === $lex_exp['status'] ) {
					$lex_prog = 100;
					/* translators: %d: days */
					$lex_plab = sprintf( __( 'Ran %d days', 'le-experiments' ), $lex_report['days'] );
				} else {
					$lex_d    = null === $lex_slowest ? $lex_report['days'] : $lex_slowest;
					$lex_prog = min( 100, round( $lex_d / max( 1, $lex_min_days ) * 100 ) );
					/* translators: 1: day, 2: days */
					$lex_plab = sprintf( __( 'Day %1$d · slowest slot day %2$d of %3$d', 'le-experiments' ), $lex_report['days'], $lex_d, $lex_min_days );
				}

				$lex_state = $lex_exp['status'];
				if ( 'running' === $lex_state && $lex_row['ready'] ) {
					$lex_state = 'ready';
				}
				if ( $lex_row['ready'] ) {
					/* translators: %d: winners */
					$lex_next = sprintf( _n( 'Apply %d winner', 'Apply %d winners', $lex_row['ready'], 'le-experiments' ), $lex_row['ready'] );
				} elseif ( 'draft' === $lex_exp['status'] ) {
					$lex_next = __( 'Finish set-up', 'le-experiments' );
				} elseif ( 'running' === $lex_exp['status'] ) {
					$lex_next = __( 'Keep waiting', 'le-experiments' );
				} elseif ( 'paused' === $lex_exp['status'] ) {
					$lex_next = __( 'Resume or end', 'le-experiments' );
				} else {
					$lex_next = __( 'Nothing to do', 'le-experiments' );
				}
				$lex_goals = array(
					'form'  => __( 'Form submitted', 'le-experiments' ),
					'tel'   => __( 'Phone link tapped', 'le-experiments' ),
					'click' => __( 'Button clicked', 'le-experiments' ),
					'page'  => __( 'Page reached', 'le-experiments' ),
					'order' => __( 'Order placed', 'le-experiments' ),
				);
				?>
				<tr>
					<td>
						<a class="lex-strong" href="<?php echo esc_url( $lex_link ); ?>"><?php echo esc_html( $lex_exp['name'] ); ?></a>
						<span class="lex-sub"><?php echo esc_html( get_the_title( $lex_exp['post_id'] ) ); ?></span>
					</td>
					<td>
						<b><?php echo count( $lex_tslots ) > 1 ? esc_html( sprintf( /* translators: 1: slots, 2: combinations */ __( '%1$d slots · %2$d combinations', 'le-experiments' ), count( $lex_tslots ), $lex_combos ) ) : esc_html( sprintf( /* translators: %d: options */ _n( '1 slot · %d option', '1 slot · %d options', $lex_combos, 'le-experiments' ), $lex_combos ) ); ?></b>
						<span class="lex-sub"><?php echo esc_html( implode( ', ', wp_list_pluck( $lex_tslots, 'label' ) ) ); ?></span>
					</td>
					<td><?php echo esc_html( isset( $lex_goals[ $lex_exp['goal']['type'] ] ) ? $lex_goals[ $lex_exp['goal']['type'] ] : '' ); ?></td>
					<td><?php echo LE_X_Admin::badge( $lex_state ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td>
						<div class="lex-progress" role="progressbar" aria-valuenow="<?php echo (int) $lex_prog; ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?php echo (int) $lex_prog; ?>%"></span></div>
						<span class="lex-sub"><?php echo esc_html( $lex_plab ); ?></span>
					</td>
					<td class="lex-right lex-strong"><?php echo esc_html( $lex_next ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</div>
