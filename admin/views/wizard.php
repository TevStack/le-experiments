<?php
/**
 * New experiment, in six steps: page, slots, options, goal, traffic check, start.
 * Steps after the first edit a saved draft, so nothing is lost between them.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$lex_exp  = ! empty( $_GET['id'] ) ? LE_X_Experiments::get( (int) $_GET['id'] ) : null;
$lex_step = $lex_exp ? max( 1, min( 6, isset( $_GET['step'] ) ? (int) $_GET['step'] : 2 ) ) : 1;
// phpcs:enable

$lex_steps = array(
	1 => __( 'Page', 'le-experiments' ),
	2 => __( 'Slots', 'le-experiments' ),
	3 => __( 'Options', 'le-experiments' ),
	4 => __( 'Goal', 'le-experiments' ),
	5 => __( 'Traffic check', 'le-experiments' ),
	6 => __( 'Check and start', 'le-experiments' ),
);
$lex_locked  = $lex_exp && 'draft' !== $lex_exp['status'];
$lex_builder = $lex_exp ? LE_X_Builders::get( $lex_exp['builder'] ) : null;
$lex_step_url = function ( $n ) use ( $lex_exp ) {
	return $lex_exp ? LE_X_Admin::url( 'wizard', array( 'id' => $lex_exp['id'], 'step' => $n ) ) : LE_X_Admin::url( 'wizard' );
};
?>
<div class="lex-titlebar">
	<div>
		<a class="lex-back" href="<?php echo esc_url( $lex_exp && $lex_locked ? LE_X_Admin::url( 'results', array( 'id' => $lex_exp['id'] ) ) : LE_X_Admin::url( 'list' ) ); ?>">← <?php echo esc_html( $lex_locked ? __( 'Back to results', 'le-experiments' ) : __( 'All experiments', 'le-experiments' ) ); ?></a>
		<h1><?php echo esc_html( $lex_exp ? $lex_exp['name'] : __( 'New experiment', 'le-experiments' ) ); ?></h1>
		<p><?php echo esc_html( sprintf( /* translators: 1: step, 2: name */ __( 'Step %1$d of 6 · %2$s', 'le-experiments' ), $lex_step, $lex_steps[ $lex_step ] ) ); ?></p>
	</div>
</div>

<ol class="lex-steps">
	<?php foreach ( $lex_steps as $lex_n => $lex_label ) : ?>
		<li class="<?php echo $lex_n === $lex_step ? 'is-current' : ( $lex_n < $lex_step ? 'is-done' : '' ); ?>">
			<?php if ( $lex_exp ) : ?>
				<a href="<?php echo esc_url( $lex_step_url( $lex_n ) ); ?>"><span><?php echo (int) $lex_n; ?></span><?php echo esc_html( $lex_label ); ?></a>
			<?php else : ?>
				<span><span><?php echo (int) $lex_n; ?></span><?php echo esc_html( $lex_label ); ?></span>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ol>

<?php if ( $lex_locked && in_array( $lex_step, array( 2, 3 ), true ) ) : ?>
	<?php LE_X_Admin::notice( __( 'This test has started, so slots and options can’t be added or removed. You can still edit any option’s content in the page builder; that restarts its slot’s count.', 'le-experiments' ), 'warn' ); ?>
<?php endif; ?>

<div class="lex-card lex-wizard">
<?php
switch ( $lex_step ) :

	/* ------------------------------------------------------------- 1. Page */
	case 1:
		$lex_posts = LE_X_Admin::testable_posts();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'le_x_action' ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( $lex_exp ? 'le_x_page' : 'le_x_create' ); ?>">
			<?php if ( $lex_exp ) : ?><input type="hidden" name="id" value="<?php echo (int) $lex_exp['id']; ?>"><?php endif; ?>
			<h2><?php esc_html_e( 'Which page?', 'le-experiments' ); ?></h2>
			<label class="lex-field"><span><?php esc_html_e( 'Page', 'le-experiments' ); ?></span>
				<select name="post_id" required <?php disabled( $lex_locked ); ?>>
					<option value=""><?php esc_html_e( 'Choose a page…', 'le-experiments' ); ?></option>
					<?php foreach ( $lex_posts as $lex_p ) : ?>
						<option value="<?php echo (int) $lex_p->ID; ?>" <?php selected( $lex_exp ? $lex_exp['post_id'] : 0, $lex_p->ID ); ?>><?php echo esc_html( $lex_p->post_title . ' · ' . wp_make_link_relative( get_permalink( $lex_p ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php if ( ! $lex_posts ) : ?>
				<p class="lex-callout is-warn"><?php esc_html_e( 'No pages built with Elementor were found. Other builders are coming in a later version.', 'le-experiments' ); ?></p>
			<?php endif; ?>
			<label class="lex-field"><span><?php esc_html_e( 'Experiment name', 'le-experiments' ); ?></span>
				<input type="text" name="name" value="<?php echo esc_attr( $lex_exp ? $lex_exp['name'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Landing page: header form, CTA bar, proof bar', 'le-experiments' ); ?>">
			</label>
			<p class="lex-callout"><?php esc_html_e( 'The plugin reads the page’s sections so you can pick what to test next. Nothing changes on the page until you start.', 'le-experiments' ); ?></p>
			<div class="lex-wizard__foot"><span></span><button type="submit" class="lex-btn lex-btn--accent"><?php esc_html_e( 'Next', 'le-experiments' ); ?></button></div>
		</form>
		<?php
		break;

	/* ------------------------------------------------------------- 2. Slots */
	case 2:
		$lex_outline = $lex_builder ? $lex_builder->outline( $lex_exp['post_id'] ) : array();
		$lex_have    = array();
		foreach ( $lex_exp['slots'] as $lex_s ) {
			$lex_have[ $lex_s['kind'] . '|' . $lex_s['anchor'] ] = $lex_s;
		}
		$lex_gap = function ( $anchor, $after_label ) use ( $lex_have, $lex_locked ) {
			$on    = isset( $lex_have[ 'new|' . $anchor ] );
			$label = $on ? $lex_have[ 'new|' . $anchor ]['label'] : '';
			?>
			<div class="lex-gap<?php echo $on ? ' is-on' : ''; ?>" data-lex-gap>
				<label class="lex-gap__toggle">
					<input type="checkbox" name="gaps[]" value="<?php echo esc_attr( $anchor ); ?>" <?php checked( $on ); ?> <?php disabled( $lex_locked ); ?>>
					<span><?php echo esc_html( '__top' === $anchor ? __( '+ Add a new slot at the top', 'le-experiments' ) : __( '+ Add a new slot here', 'le-experiments' ) ); ?></span>
				</label>
				<input type="text" class="lex-gap__name" name="gap_label[<?php echo esc_attr( $anchor ); ?>]" value="<?php echo esc_attr( $label ); ?>" placeholder="<?php esc_attr_e( 'Name it, e.g. Proof bar', 'le-experiments' ); ?>" <?php disabled( $lex_locked ); ?>>
			</div>
			<?php
		};
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-lex-slots>
			<?php wp_nonce_field( 'le_x_action' ); ?>
			<input type="hidden" name="action" value="le_x_slots">
			<input type="hidden" name="id" value="<?php echo (int) $lex_exp['id']; ?>">
			<div class="lex-card__head">
				<h2><?php esc_html_e( 'Pick the slots to test', 'le-experiments' ); ?></h2>
				<span class="lex-strong" data-lex-slot-count></span>
			</div>
			<p class="lex-muted"><?php esc_html_e( 'Tick an existing section to test versions of it, or add a new slot between sections to test something the page doesn’t have yet (a header form, a proof bar).', 'le-experiments' ); ?></p>
			<div class="lex-outline">
				<?php $lex_gap( '__top', '' ); ?>
				<?php foreach ( $lex_outline as $lex_row ) : ?>
					<?php $lex_on = isset( $lex_have[ 'existing|' . $lex_row['id'] ] ); ?>
					<label class="lex-section<?php echo $lex_on ? ' is-on' : ''; ?>">
						<span class="lex-section__name"><?php echo esc_html( $lex_row['label'] ); ?><small><?php echo esc_html( $lex_row['type'] . ' · #' . $lex_row['id'] ); ?></small></span>
						<span class="lex-section__tag"><?php esc_html_e( 'Testing', 'le-experiments' ); ?></span>
						<input type="checkbox" name="sections[]" value="<?php echo esc_attr( $lex_row['id'] ); ?>" <?php checked( $lex_on ); ?> <?php disabled( $lex_locked ); ?>>
						<span class="lex-section__btn"><?php esc_html_e( 'Test this section', 'le-experiments' ); ?></span>
					</label>
					<?php $lex_gap( $lex_row['id'], $lex_row['label'] ); ?>
				<?php endforeach; ?>
				<?php if ( ! $lex_outline ) : ?>
					<p class="lex-callout is-warn"><?php esc_html_e( 'This page has no sections the plugin can read. Open it in Elementor and save it once, then come back.', 'le-experiments' ); ?></p>
				<?php endif; ?>
			</div>
			<p class="lex-note"><?php esc_html_e( 'Section names come from Elementor’s Navigator. Rename sections there to make this list clearer.', 'le-experiments' ); ?></p>
			<div class="lex-wizard__foot">
				<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( $lex_step_url( 1 ) ); ?>"><?php esc_html_e( 'Back', 'le-experiments' ); ?></a>
				<?php if ( $lex_locked ) : ?>
					<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( $lex_step_url( 3 ) ); ?>"><?php esc_html_e( 'Next', 'le-experiments' ); ?></a>
				<?php else : ?>
					<button type="submit" class="lex-btn lex-btn--accent"><?php esc_html_e( 'Save slots and make options', 'le-experiments' ); ?></button>
				<?php endif; ?>
			</div>
		</form>
		<?php
		break;

	/* ------------------------------------------------------------- 3. Options */
	case 3:
		$lex_shape  = array();
		$lex_pieces = 0;
		foreach ( $lex_exp['slots'] as $lex_s ) {
			$lex_shape[] = max( 1, count( $lex_s['options'] ) );
			$lex_pieces += max( 0, count( $lex_s['options'] ) - 1 );
		}
		$lex_total = $lex_shape ? array_product( $lex_shape ) : 0;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'le_x_action' ); ?>
			<input type="hidden" name="action" value="le_x_options">
			<input type="hidden" name="id" value="<?php echo (int) $lex_exp['id']; ?>">
			<input type="hidden" name="next_step" value="4">
			<div class="lex-card__head">
				<h2><?php esc_html_e( 'Make the options', 'le-experiments' ); ?></h2>
				<?php if ( $lex_shape ) : ?>
					<span class="lex-pill lex-num"><?php echo esc_html( implode( ' × ', $lex_shape ) . ' = ' . sprintf( /* translators: %d: combinations */ _n( '%d combination', '%d combinations', $lex_total, 'le-experiments' ), $lex_total ) ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ! $lex_exp['slots'] ) : ?>
				<p class="lex-callout is-warn"><?php esc_html_e( 'No slots yet. Go back a step and pick what to test.', 'le-experiments' ); ?></p>
			<?php else : ?>
				<p class="lex-muted"><?php echo esc_html( sprintf( /* translators: 1: pieces, 2: combinations */ __( 'You build %1$d sections. The plugin makes all %2$d combinations for you. “Edit” opens just that section in Elementor, in a new tab. Save it there, then come back.', 'le-experiments' ), $lex_pieces, $lex_total ) ); ?></p>
			<?php endif; ?>
			<?php foreach ( $lex_exp['slots'] as $lex_s ) : ?>
				<div class="lex-slot">
					<div class="lex-slot__head">
						<b><?php echo esc_html( $lex_s['label'] ); ?></b>
						<span class="lex-muted"><?php echo esc_html( 'new' === $lex_s['kind'] ? __( 'New slot', 'le-experiments' ) : __( 'Existing section', 'le-experiments' ) ); ?></span>
					</div>
					<?php foreach ( $lex_s['options'] as $lex_o ) : ?>
						<div class="lex-slot__opt">
							<span class="lex-letter"><?php echo esc_html( le_x_letter( $lex_o['idx'] ) ); ?></span>
							<?php if ( 0 === $lex_o['idx'] ) : ?>
								<span class="lex-grow"><?php echo esc_html( 'new' === $lex_s['kind'] ? __( 'Off: not shown, as the page is now', 'le-experiments' ) : __( 'Original, as on the page now', 'le-experiments' ) ); ?></span>
								<span class="lex-muted"><?php echo esc_html( 'new' === $lex_s['kind'] ? __( 'Nothing to build', 'le-experiments' ) : __( 'Edit it on the page itself', 'le-experiments' ) ); ?></span>
							<?php else : ?>
								<input class="lex-grow" type="text" name="option_label[<?php echo (int) $lex_o['id']; ?>]" value="<?php echo esc_attr( $lex_o['label'] ); ?>" aria-label="<?php esc_attr_e( 'Option name', 'le-experiments' ); ?>">
								<?php if ( $lex_o['template_id'] && $lex_builder ) : ?>
									<a class="lex-btn lex-btn--sm lex-btn--primary" href="<?php echo esc_url( $lex_builder->edit_url( $lex_o['template_id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Edit in Elementor', 'le-experiments' ); ?></a>
								<?php endif; ?>
								<?php if ( ! $lex_locked ) : ?>
									<a class="lex-btn lex-btn--sm lex-btn--ghost" href="<?php echo esc_url( LE_X_Admin::action_url( 'delete_option', array( 'id' => $lex_exp['id'], 'option' => $lex_o['id'] ) ) ); ?>" data-lex-confirm="<?php esc_attr_e( 'Remove this option? Its template goes to the bin.', 'le-experiments' ); ?>"><?php esc_html_e( 'Remove', 'le-experiments' ); ?></a>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<?php if ( ! $lex_locked && count( $lex_s['options'] ) < 4 ) : ?>
						<a class="lex-link" href="<?php echo esc_url( LE_X_Admin::action_url( 'add_option', array( 'id' => $lex_exp['id'], 'slot' => $lex_s['id'] ) ) ); ?>"><?php echo esc_html( 'new' === $lex_s['kind'] ? __( '+ Add another new section', 'le-experiments' ) : __( '+ Add another copy to edit', 'le-experiments' ) ); ?></a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<div class="lex-wizard__foot">
				<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( $lex_step_url( 2 ) ); ?>"><?php esc_html_e( 'Back', 'le-experiments' ); ?></a>
				<button type="submit" class="lex-btn lex-btn--accent"><?php echo esc_html( $lex_locked ? __( 'Save names', 'le-experiments' ) : __( 'Next', 'le-experiments' ) ); ?></button>
			</div>
		</form>
		<?php
		break;

	/* ------------------------------------------------------------- 4. Goal */
	case 4:
		$lex_goal  = $lex_exp['goal'];
		$lex_types = array(
			'form'  => array( __( 'Form submitted', 'le-experiments' ), __( 'Elementor Pro forms (and LE Lead Capture), Contact Form 7, Gravity Forms and WPForms, recorded on the server.', 'le-experiments' ) ),
			'tel'   => array( __( 'Phone link tapped', 'le-experiments' ), __( 'Any tel: link on the site.', 'le-experiments' ) ),
			'click' => array( __( 'Button clicked', 'le-experiments' ), __( 'Anything matching a CSS selector.', 'le-experiments' ) ),
			'page'  => array( __( 'Page reached', 'le-experiments' ), __( 'For example the thank-you page.', 'le-experiments' ) ),
			'order' => array( __( 'WooCommerce order placed', 'le-experiments' ), __( 'Counts orders and records their value.', 'le-experiments' ) ),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'le_x_action' ); ?>
			<input type="hidden" name="action" value="le_x_goal">
			<input type="hidden" name="id" value="<?php echo (int) $lex_exp['id']; ?>">
			<h2><?php esc_html_e( 'What counts as a win?', 'le-experiments' ); ?></h2>
			<div class="lex-choices">
				<?php foreach ( $lex_types as $lex_k => $lex_t ) : ?>
					<label class="lex-choice">
						<input type="radio" name="goal_type" value="<?php echo esc_attr( $lex_k ); ?>" <?php checked( $lex_goal['type'], $lex_k ); ?> <?php disabled( $lex_locked && $lex_goal['type'] !== $lex_k ); ?>>
						<span><b><?php echo esc_html( $lex_t[0] ); ?></b><small><?php echo esc_html( $lex_t[1] ); ?></small></span>
					</label>
				<?php endforeach; ?>
			</div>
			<label class="lex-field" data-lex-goal-field="click"><span><?php esc_html_e( 'CSS selector of the button', 'le-experiments' ); ?></span><input type="text" name="goal_selector" value="<?php echo esc_attr( $lex_goal['selector'] ); ?>" placeholder=".book-survey, #quote-button"></label>
			<label class="lex-field" data-lex-goal-field="page"><span><?php esc_html_e( 'Address of the page', 'le-experiments' ); ?></span><input type="url" name="goal_url" value="<?php echo esc_attr( $lex_goal['url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/thank-you/' ) ); ?>"></label>
			<p class="lex-note"><?php esc_html_e( 'One goal decides the winner. Phone taps, form starts, scroll and time on page are tracked alongside it anyway.', 'le-experiments' ); ?></p>
			<div class="lex-wizard__foot">
				<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( $lex_step_url( 3 ) ); ?>"><?php esc_html_e( 'Back', 'le-experiments' ); ?></a>
				<button type="submit" class="lex-btn lex-btn--accent"><?php esc_html_e( 'Next', 'le-experiments' ); ?></button>
			</div>
		</form>
		<?php
		break;

	/* ------------------------------------------------------------- 5. Traffic */
	case 5:
		$lex_shape = array();
		foreach ( $lex_exp['slots'] as $lex_s ) {
			if ( count( $lex_s['options'] ) > 1 ) {
				$lex_shape[] = count( $lex_s['options'] );
			}
		}
		?>
		<div data-lex-traffic data-shape="<?php echo esc_attr( wp_json_encode( $lex_shape ) ); ?>">
			<h2><?php esc_html_e( 'Traffic check', 'le-experiments' ); ?></h2>
			<p class="lex-muted"><?php esc_html_e( 'Use the page’s figures from GA4 or Clarity. Every slot is judged on all visitors, so testing slots together is far quicker than one after another.', 'le-experiments' ); ?></p>
			<div class="lex-traffic">
				<div class="lex-traffic__inputs">
					<label class="lex-field"><span><?php esc_html_e( 'Current conversion rate', 'le-experiments' ); ?> <b data-lex-out="cr"></b></span><input type="range" min="0.5" max="20" step="0.5" value="5" data-lex-in="cr"></label>
					<label class="lex-field"><span><?php esc_html_e( 'Smallest uplift worth finding', 'le-experiments' ); ?> <b data-lex-out="up"></b></span><input type="range" min="5" max="60" step="5" value="25" data-lex-in="up"></label>
					<label class="lex-field"><span><?php esc_html_e( 'Visitors a week to this page', 'le-experiments' ); ?> <b data-lex-out="tr"></b></span><input type="range" min="50" max="5000" step="50" value="500" data-lex-in="tr"></label>
					<label class="lex-field"><span><?php esc_html_e( 'Share who accept analytics cookies', 'le-experiments' ); ?> <b data-lex-out="cs"></b></span><input type="range" min="30" max="100" step="5" value="70" data-lex-in="cs"></label>
				</div>
				<div class="lex-traffic__out">
					<span class="lex-eyebrow" data-lex-out="label"></span>
					<b class="lex-num" data-lex-out="all"></b>
					<span class="lex-num" data-lex-out="seq"></span>
					<p data-lex-out="verdict"></p>
					<small class="lex-num" data-lex-out="need"></small>
				</div>
			</div>
		</div>
		<div class="lex-wizard__foot">
			<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( $lex_step_url( 4 ) ); ?>"><?php esc_html_e( 'Back', 'le-experiments' ); ?></a>
			<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( $lex_step_url( 6 ) ); ?>"><?php esc_html_e( 'Next', 'le-experiments' ); ?></a>
		</div>
		<?php
		break;

	/* ------------------------------------------------------------- 6. Start */
	case 6:
		$lex_problems = array();
		if ( ! LE_X_Experiments::testing_slots( $lex_exp ) ) {
			$lex_problems[] = __( 'No slot has two options yet.', 'le-experiments' );
		}
		if ( 'le_consent' === le_x_get( 'consent', 'mode' ) && ! defined( 'LE_CONSENT_VERSION' ) ) {
			$lex_problems[] = __( 'LE Consent isn’t active, so nobody would be counted.', 'le-experiments' );
		}
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			$lex_problems[] = __( 'Elementor isn’t active.', 'le-experiments' );
		}
		$lex_goal_names = array(
			'form'  => __( 'Form submitted', 'le-experiments' ),
			'tel'   => __( 'Phone link tapped', 'le-experiments' ),
			'click' => __( 'Button clicked', 'le-experiments' ),
			'page'  => __( 'Page reached', 'le-experiments' ),
			'order' => __( 'Order placed', 'le-experiments' ),
		);
		$lex_slot_desc = array();
		foreach ( $lex_exp['slots'] as $lex_s ) {
			/* translators: 1: slot, 2: options */
			$lex_slot_desc[] = sprintf( _n( '%1$s (%2$d option)', '%1$s (%2$d options)', count( $lex_s['options'] ), 'le-experiments' ), $lex_s['label'], count( $lex_s['options'] ) );
		}
		$lex_review = array(
			__( 'Page', 'le-experiments' )         => get_the_title( $lex_exp['post_id'] ) . ' (' . ( $lex_builder ? $lex_builder->label() : '?' ) . ')',
			__( 'Slots', 'le-experiments' )        => $lex_slot_desc ? implode( ', ', $lex_slot_desc ) : '–',
			__( 'Combinations', 'le-experiments' ) => sprintf( __( '%d, made automatically', 'le-experiments' ), LE_X_Experiments::combo_count( $lex_exp ) ),
			__( 'Goal', 'le-experiments' )         => $lex_goal_names[ $lex_exp['goal']['type'] ] . ( $lex_exp['goal']['selector'] ? ' · ' . $lex_exp['goal']['selector'] : '' ) . ( $lex_exp['goal']['url'] ? ' · ' . $lex_exp['goal']['url'] : '' ),
			__( 'Visitors', 'le-experiments' )     => 'exempt' === le_x_get( 'consent', 'mode' ) ? __( 'Everyone except bots and excluded users, split evenly', 'le-experiments' ) : __( 'Visitors who accept analytics cookies, split evenly. Others see the original.', 'le-experiments' ),
			__( 'Winner rules', 'le-experiments' ) => sprintf( __( '%1$d days, %2$d conversions per option, %3$d%% chance', 'le-experiments' ), le_x_get( 'winner', 'min_days' ), le_x_get( 'winner', 'min_conversions' ), le_x_get( 'winner', 'chance' ) ),
		);
		?>
		<h2><?php esc_html_e( 'Check and start', 'le-experiments' ); ?></h2>
		<dl class="lex-review">
			<?php foreach ( $lex_review as $lex_k => $lex_v ) : ?>
				<div><dt><?php echo esc_html( $lex_k ); ?></dt><dd><?php echo esc_html( $lex_v ); ?></dd></div>
			<?php endforeach; ?>
		</dl>
		<p class="lex-callout"><?php esc_html_e( 'While it runs, keep editing the page as normal. Edits outside the slots apply to every combination and are logged on the timeline. Editing one of a slot’s options restarts that slot’s count.', 'le-experiments' ); ?></p>
		<?php foreach ( $lex_problems as $lex_p ) : ?>
			<p class="lex-callout is-warn"><?php echo esc_html( $lex_p ); ?></p>
		<?php endforeach; ?>
		<?php if ( $lex_exp['slots'] ) : ?>
			<p class="lex-muted">
				<?php esc_html_e( 'Preview a combination before starting:', 'le-experiments' ); ?>
				<?php
				$lex_shape = LE_X_Experiments::shape( $lex_exp );
				$lex_all_b = implode( '-', array_map( function ( $n ) { return $n > 1 ? 1 : 0; }, $lex_shape ) );
				?>
				<a href="<?php echo esc_url( add_query_arg( 'lex', $lex_exp['id'] . ':' . implode( '-', array_fill( 0, count( $lex_shape ), 0 ) ), get_permalink( $lex_exp['post_id'] ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'all originals', 'le-experiments' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( 'lex', $lex_exp['id'] . ':' . $lex_all_b, get_permalink( $lex_exp['post_id'] ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'every option B', 'le-experiments' ); ?></a>
			</p>
		<?php endif; ?>
		<div class="lex-wizard__foot">
			<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( $lex_step_url( 5 ) ); ?>"><?php esc_html_e( 'Back', 'le-experiments' ); ?></a>
			<div class="lex-actions">
				<?php if ( 'draft' === $lex_exp['status'] ) : ?>
					<a class="lex-btn lex-btn--ghost" href="<?php echo esc_url( LE_X_Admin::action_url( 'delete', array( 'id' => $lex_exp['id'] ) ) ); ?>" data-lex-confirm="<?php esc_attr_e( 'Delete this draft and its option templates?', 'le-experiments' ); ?>"><?php esc_html_e( 'Delete draft', 'le-experiments' ); ?></a>
					<a class="lex-btn lex-btn--accent<?php echo $lex_problems ? ' lex-btn--disabled' : ''; ?>" href="<?php echo $lex_problems ? '#' : esc_url( LE_X_Admin::action_url( 'start', array( 'id' => $lex_exp['id'] ) ) ); ?>" <?php echo $lex_problems ? 'aria-disabled="true"' : ''; ?>><?php esc_html_e( 'Start experiment', 'le-experiments' ); ?></a>
				<?php else : ?>
					<a class="lex-btn lex-btn--accent" href="<?php echo esc_url( LE_X_Admin::url( 'results', array( 'id' => $lex_exp['id'] ) ) ); ?>"><?php esc_html_e( 'Back to results', 'le-experiments' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		break;
endswitch;
?>
</div>
