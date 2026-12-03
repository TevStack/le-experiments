<?php
/**
 * Settings.
 */

defined( 'ABSPATH' ) || exit;

$lex_s = le_x_settings();
$lex_toggle = function ( $name, $checked, $label, $help = '' ) {
	printf(
		'<label class="lex-toggle"><input type="hidden" name="%1$s" value="0"><input type="checkbox" name="%1$s" value="1"%2$s><span><b>%3$s</b>%4$s</span></label>',
		esc_attr( $name ),
		checked( (bool) $checked, true, false ),
		esc_html( $label ),
		$help ? '<small>' . esc_html( $help ) . '</small>' : ''
	);
};
?>
<div class="lex-titlebar">
	<div>
		<h1><?php esc_html_e( 'Settings', 'le-experiments' ); ?></h1>
		<p><?php esc_html_e( 'Who gets tested, when a winner can be applied, and what happens when the page is edited mid-test.', 'le-experiments' ); ?></p>
	</div>
	<button type="submit" form="lex-settings" class="lex-btn lex-btn--accent"><?php esc_html_e( 'Save settings', 'le-experiments' ); ?></button>
</div>

<form id="lex-settings" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lex-grid2">
	<?php wp_nonce_field( 'le_x_action' ); ?>
	<input type="hidden" name="action" value="le_x_settings">

	<div class="lex-card">
		<h2><?php esc_html_e( 'Consent', 'le-experiments' ); ?></h2>
		<div class="lex-choices">
			<label class="lex-choice"><input type="radio" name="le_x[consent][mode]" value="le_consent" <?php checked( $lex_s['consent']['mode'], 'le_consent' ); ?>><span><b><?php esc_html_e( 'Only test visitors who accept analytics', 'le-experiments' ); ?></b><small><?php esc_html_e( 'Safe default. Reads LE Consent. Everyone else sees the original page and isn’t counted.', 'le-experiments' ); ?></small></span></label>
			<label class="lex-choice"><input type="radio" name="le_x[consent][mode]" value="exempt" <?php checked( $lex_s['consent']['mode'], 'exempt' ); ?>><span><b><?php esc_html_e( 'Test everyone (statistics exemption)', 'le-experiments' ); ?></b><small><?php esc_html_e( 'Only use this once the ICO position on testing cookies has been confirmed for the client.', 'le-experiments' ); ?></small></span></label>
		</div>
		<h3><?php esc_html_e( 'When someone accepts on the page', 'le-experiments' ); ?></h3>
		<div class="lex-choices">
			<label class="lex-choice"><input type="radio" name="le_x[consent][after_consent]" value="reload" <?php checked( $lex_s['consent']['after_consent'], 'reload' ); ?>><span><b><?php esc_html_e( 'Switch them into the test straight away', 'le-experiments' ); ?></b><small><?php esc_html_e( 'The page reloads once with their combination. Best for landing pages, where most people only view one page.', 'le-experiments' ); ?></small></span></label>
			<label class="lex-choice"><input type="radio" name="le_x[consent][after_consent]" value="next" <?php checked( $lex_s['consent']['after_consent'], 'next' ); ?>><span><b><?php esc_html_e( 'From their next page view', 'le-experiments' ); ?></b><small><?php esc_html_e( 'No reload, but visitors who leave after one page are never counted.', 'le-experiments' ); ?></small></span></label>
		</div>
	</div>

	<div class="lex-card">
		<h2><?php esc_html_e( 'When a slot has a winner', 'le-experiments' ); ?></h2>
		<label class="lex-field"><span><?php esc_html_e( 'Minimum run (days)', 'le-experiments' ); ?></span><input type="number" min="7" name="le_x[winner][min_days]" value="<?php echo (int) $lex_s['winner']['min_days']; ?>"></label>
		<label class="lex-field"><span><?php esc_html_e( 'Minimum conversions in every option', 'le-experiments' ); ?></span><input type="number" min="10" name="le_x[winner][min_conversions]" value="<?php echo (int) $lex_s['winner']['min_conversions']; ?>"></label>
		<label class="lex-field"><span><?php esc_html_e( 'Chance the option is better (%)', 'le-experiments' ); ?></span><input type="number" min="80" max="99" name="le_x[winner][chance]" value="<?php echo (int) $lex_s['winner']['chance']; ?>"></label>
		<label class="lex-field"><span><?php esc_html_e( 'Stop automatically after (days)', 'le-experiments' ); ?></span><input type="number" min="14" name="le_x[winner][max_days]" value="<?php echo (int) $lex_s['winner']['max_days']; ?>"></label>
		<p class="lex-note"><?php esc_html_e( 'All three checks must pass before Apply unlocks. Lowering them makes false winners more likely.', 'le-experiments' ); ?></p>
	</div>

	<div class="lex-card">
		<h2><?php esc_html_e( 'Edits during a test', 'le-experiments' ); ?></h2>
		<?php $lex_toggle( 'le_x[edits][restart_on_option_edit]', $lex_s['edits']['restart_on_option_edit'], __( 'Restart a slot’s count when one of its options is edited', 'le-experiments' ), __( 'Recommended. Old numbers no longer describe what visitors see. Other slots keep counting either way.', 'le-experiments' ) ); ?>
		<p class="lex-note"><?php esc_html_e( 'Every save of a page under test is logged on its timeline, with the sections that changed.', 'le-experiments' ); ?></p>
	</div>

	<div class="lex-card">
		<h2><?php esc_html_e( 'Who isn’t counted', 'le-experiments' ); ?></h2>
		<?php $lex_toggle( 'le_x[exclude][logged_in]', $lex_s['exclude']['logged_in'], __( 'Logged-in users', 'le-experiments' ), __( 'They always see the original (or the combination in a preview link).', 'le-experiments' ) ); ?>
		<?php $lex_toggle( 'le_x[exclude][bots]', $lex_s['exclude']['bots'], __( 'Bots, crawlers and uptime monitors', 'le-experiments' ) ); ?>
		<label class="lex-field"><span><?php esc_html_e( 'Excluded IP addresses (Local Eyes office, the client)', 'le-experiments' ); ?></span><textarea name="le_x[exclude][ips]" rows="3" placeholder="203.0.113.10"><?php echo esc_textarea( $lex_s['exclude']['ips'] ); ?></textarea></label>
		<?php /* translators: %s: IP */ ?>
		<p class="lex-note"><?php echo esc_html( sprintf( __( 'Your IP right now: %s', 'le-experiments' ), le_x_client_ip() ) ); ?></p>
	</div>

	<div class="lex-card">
		<h2><?php esc_html_e( 'Send variants to', 'le-experiments' ); ?></h2>
		<?php $lex_toggle( 'le_x[send][clarity]', $lex_s['send']['clarity'], __( 'Microsoft Clarity', 'le-experiments' ), __( 'Custom tags lex_ID and one per slot, so recordings and heatmaps can be filtered by variant.', 'le-experiments' ) ); ?>
		<?php $lex_toggle( 'le_x[send][ga4]', $lex_s['send']['ga4'], __( 'Google Analytics 4', 'le-experiments' ), __( 'An experience_impression event with exp_variant_string, via gtag or the dataLayer.', 'le-experiments' ) ); ?>
	</div>

	<div class="lex-card">
		<h2><?php esc_html_e( 'Data', 'le-experiments' ); ?></h2>
		<label class="lex-field"><span><?php esc_html_e( 'Delete visitor data this many days after a test ends', 'le-experiments' ); ?></span><input type="number" min="30" name="le_x[storage][retention_days]" value="<?php echo (int) $lex_s['storage']['retention_days']; ?>"></label>
		<?php $lex_toggle( 'le_x[storage][delete_on_uninstall]', $lex_s['storage']['delete_on_uninstall'], __( 'Delete all data when the plugin is deleted', 'le-experiments' ) ); ?>
		<p class="lex-note"><?php esc_html_e( 'Visitor rows hold a random id, the combination seen, device type, traffic source and what they did. No names, IPs or form contents.', 'le-experiments' ); ?></p>
	</div>
</form>

<?php
$lex_on     = LE_X_Testing::switched_on();
$lex_cfg    = LE_X_Testing::by_config();
$lex_env    = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
?>
<div class="lex-card lex-testing" id="lex-testing">
	<h2><?php esc_html_e( 'Testing mode (staging sites only)', 'le-experiments' ); ?></h2>
	<p class="lex-muted"><?php esc_html_e( 'Lets the traffic simulator check a test on a staging copy: it can read what was recorded, clear it and backdate it. Never switch this on for a client’s live site.', 'le-experiments' ); ?></p>
	<?php if ( $lex_cfg ) : ?>
		<p class="lex-callout"><?php esc_html_e( 'Testing mode is set in wp-config.php (LE_X_TESTING), so it’s controlled there.', 'le-experiments' ); ?></p>
	<?php elseif ( $lex_on ) : ?>
		<p class="lex-callout is-warn">
			<?php
			/* translators: %s: time left */
			echo esc_html( sprintf( __( 'On. It turns itself off in %s.', 'le-experiments' ), human_time_diff( time(), (int) $lex_on['until'] ) ) );
			?>
		</p>
		<label class="lex-field"><span><?php esc_html_e( 'Testing key: paste this into the simulator when it asks', 'le-experiments' ); ?></span>
			<span class="lex-keyrow"><input type="text" readonly value="<?php echo esc_attr( $lex_on['key'] ); ?>" class="lex-num" data-lex-key><button type="button" class="lex-btn lex-btn--ghost" data-lex-copy><?php esc_html_e( 'Copy', 'le-experiments' ); ?></button></span>
		</label>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'le_x_action' ); ?>
			<input type="hidden" name="action" value="le_x_testing_off">
			<button type="submit" class="lex-btn lex-btn--primary"><?php esc_html_e( 'Turn testing mode off now', 'le-experiments' ); ?></button>
		</form>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'le_x_action' ); ?>
			<input type="hidden" name="action" value="le_x_testing_on">
			<?php if ( 'production' === $lex_env ) : ?>
				<p class="lex-callout is-warn"><?php esc_html_e( 'WordPress says this is a production site. Only continue if it’s really a staging or test copy.', 'le-experiments' ); ?></p>
			<?php endif; ?>
			<label class="lex-toggle"><input type="checkbox" name="confirm_staging" value="1" required><span><b><?php esc_html_e( 'This is a staging or test site, not a client’s live site', 'le-experiments' ); ?></b><small><?php /* translators: %s: host */ echo esc_html( sprintf( __( 'Site: %s', 'le-experiments' ), wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?></small></span></label>
			<button type="submit" class="lex-btn lex-btn--accent"><?php esc_html_e( 'Turn on for 24 hours', 'le-experiments' ); ?></button>
		</form>
	<?php endif; ?>
</div>
