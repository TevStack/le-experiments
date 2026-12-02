<?php
/**
 * Results for one experiment: overview, then a tab per slot.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$lex_exp = LE_X_Experiments::get( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 );
$lex_tab = isset( $_GET['slot'] ) ? (int) $_GET['slot'] : 0;
// phpcs:enable

if ( ! $lex_exp ) {
	LE_X_Admin::notice( __( 'Experiment not found.', 'le-experiments' ), 'error' );
	return;
}

$lex_report  = LE_X_Stats::report( $lex_exp );
$lex_builder = LE_X_Builders::get( $lex_exp['builder'] );
$lex_combos  = LE_X_Experiments::combo_count( $lex_exp );
$lex_goals   = array(
	'form'  => __( 'Form submitted', 'le-experiments' ),
	'tel'   => __( 'Phone link tapped', 'le-experiments' ),
	'click' => __( 'Button clicked', 'le-experiments' ),
	'page'  => __( 'Page reached', 'le-experiments' ),
	'order' => __( 'Order placed', 'le-experiments' ),
);
$lex_state = $lex_exp['status'];
if ( 'running' === $lex_state && $lex_report['ready'] ) {
	$lex_state = 'ready';
}
$lex_current = null;
foreach ( $lex_report['slots'] as $lex_s ) {
	if ( $lex_s['slot']['id'] === $lex_tab ) {
		$lex_current = $lex_s;
	}
}
$lex_page_url = get_permalink( $lex_exp['post_id'] );
?>
<div class="lex-titlebar">
	<div>
		<a class="lex-back" href="<?php echo esc_url( LE_X_Admin::url( 'list' ) ); ?>">← <?php esc_html_e( 'All experiments', 'le-experiments' ); ?></a>
		<h1><?php echo esc_html( $lex_exp['name'] ); ?> <?php echo LE_X_Admin::badge( $lex_state ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>
		<p>
			<a href="<?php echo esc_url( $lex_page_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_the_title( $lex_exp['post_id'] ) ); ?></a>
			· <?php echo esc_html( sprintf( /* translators: %s: goal */ __( 'Goal: %s', 'le-experiments' ), isset( $lex_goals[ $lex_exp['goal']['type'] ] ) ? $lex_goals[ $lex_exp['goal']['type'] ] : '' ) ); ?>
			· <?php echo esc_html( 'draft' === $lex_exp['status'] ? __( 'Not started', 'le-experiments' ) : sprintf( /* translators: %d: day */ __( 'Day %d', 'le-experiments' ), $lex_report['days'] ) ); ?>
			· <?php echo esc_html( sprintf( /* translators: 1: slots, 2: combinations */ _n( '%1$d slot, %2$d combinations', '%1$d slots, %2$d combinations', count( $lex_exp['slots'] ), 'le-experiments' ), count( $lex_exp['slots'] ), $lex_combos ) ); ?>
			· <?php echo esc_html( sprintf( /* translators: 1: visitors, 2: conversions */ __( '%1$s counted visitors, %2$s conversions', 'le-experiments' ), number_format_i18n( $lex_report['visitors'] ), number_format_i18n( $lex_report['conversions'] ) ) ); ?>
		</p>
	</div>
	<div class="lex-actions">
		<?php if ( 'running' === $lex_exp['status'] ) : ?>
			<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( LE_X_Admin::action_url( 'pause', array( 'id' => $lex_exp['id'] ) ) ); ?>"><?php esc_html_e( 'Pause', 'le-experiments' ); ?></a>
		<?php elseif ( 'paused' === $lex_exp['status'] ) : ?>
			<a class="lex-btn lex-btn--primary" href="<?php echo esc_url( LE_X_Admin::action_url( 'start', array( 'id' => $lex_exp['id'] ) ) ); ?>"><?php esc_html_e( 'Resume', 'le-experiments' ); ?></a>
		<?php endif; ?>
		<?php if ( in_array( $lex_exp['status'], array( 'running', 'paused' ), true ) ) : ?>
			<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( LE_X_Admin::action_url( 'end', array( 'id' => $lex_exp['id'] ) ) ); ?>" data-lex-confirm="<?php esc_attr_e( 'End the test? Slots that haven’t been applied keep their original section. Data is kept.', 'le-experiments' ); ?>"><?php esc_html_e( 'End and keep originals', 'le-experiments' ); ?></a>
		<?php endif; ?>
		<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( LE_X_Admin::url( 'wizard', array( 'id' => $lex_exp['id'], 'step' => 3 ) ) ); ?>"><?php esc_html_e( 'Options', 'le-experiments' ); ?></a>
		<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( LE_X_Admin::action_url( 'export', array( 'id' => $lex_exp['id'] ) ) ); ?>"><?php esc_html_e( 'Export CSV', 'le-experiments' ); ?></a>
	</div>
</div>

<nav class="lex-chips lex-tabs" aria-label="<?php esc_attr_e( 'Results views', 'le-experiments' ); ?>">
	<a class="lex-chip<?php echo $lex_current ? '' : ' is-on'; ?>" href="<?php echo esc_url( LE_X_Admin::url( 'results', array( 'id' => $lex_exp['id'] ) ) ); ?>"><?php esc_html_e( 'Overview', 'le-experiments' ); ?></a>
	<?php foreach ( $lex_report['slots'] as $lex_s ) : ?>
		<a class="lex-chip<?php echo ( $lex_current && $lex_current['slot']['id'] === $lex_s['slot']['id'] ) ? ' is-on' : ''; ?>" href="<?php echo esc_url( LE_X_Admin::url( 'results', array( 'id' => $lex_exp['id'], 'slot' => $lex_s['slot']['id'] ) ) ); ?>"><?php echo esc_html( $lex_s['slot']['label'] ); ?></a>
	<?php endforeach; ?>
</nav>

<?php
if ( $lex_current ) {
	include LE_X_DIR . 'admin/views/results-slot.php';
} else {
	include LE_X_DIR . 'admin/views/results-overview.php';
}
