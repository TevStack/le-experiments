<?php
/**
 * Shared header: brand bar, navigation, notices.
 *
 * @var string $view
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$lex_nav = array(
	'list'     => __( 'Experiments', 'le-experiments' ),
	'wizard'   => __( 'New experiment', 'le-experiments' ),
	'settings' => __( 'Settings', 'le-experiments' ),
);
$lex_current = 'results' === $view ? 'list' : $view;
if ( 'wizard' === $view && ! empty( $_GET['id'] ) ) {
	$lex_current = 'list';
}
?>
<header class="lex-brand">
	<div class="lex-brand__id">
		<svg width="30" height="27" viewBox="31 50 36 32" aria-hidden="true"><path fill="#f6851f" d="M60.09,57.65c.82,1.54,1.26,3.27,1.26,5.07s-.44,3.53-1.26,5.07l-5.07-5.07,5.07-5.07ZM42.82,55.23l.33-.32c2.01-1.91,4.65-2.97,7.43-2.97s5.35,1.03,7.35,2.9l-7.88,7.88,7.88,7.88c-2,1.87-4.6,2.9-7.35,2.9s-5.5-1.09-7.53-3.06l-7.72-7.72,7.43-7.42.06-.06ZM64.52,77.19l1.47-1.47s.06-.06.07-.1c.42-.75.29-1.57-.24-2.1l-3.17-3.17c1.44-2.26,2.21-4.89,2.21-7.63s-.77-5.37-2.21-7.63l3.3-3.3c.58-.58.58-1.53,0-2.11l-1.43-1.43-4.11,4.11c-2.67-2.53-6.15-3.93-9.84-3.93s-7.19,1.4-9.87,3.95c-.04.04-.08.08-.12.11l-.26.26s-.07.07-.09.09l-9.87,9.87,9.99,9.99c.06.06.11.12.17.17l.07.07c2.69,2.62,6.23,4.06,9.98,4.06s7.17-1.39,9.84-3.93l4.11,4.11Z"/></svg>
		<div>
			<strong><?php esc_html_e( 'LE Experiments', 'le-experiments' ); ?></strong>
			<span><?php echo esc_html( sprintf( 'v%s · %s', LE_X_VERSION, wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?></span>
		</div>
	</div>
	<nav class="lex-brand__nav" aria-label="<?php esc_attr_e( 'Experiments sections', 'le-experiments' ); ?>">
		<?php foreach ( $lex_nav as $lex_key => $lex_label ) : ?>
			<a href="<?php echo esc_url( LE_X_Admin::url( $lex_key ) ); ?>" class="<?php echo $lex_key === $lex_current ? 'is-active' : ''; ?>"<?php echo $lex_key === $lex_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $lex_label ); ?></a>
		<?php endforeach; ?>
	</nav>
</header>
<?php
if ( ! empty( $_GET['lex_error'] ) ) {
	LE_X_Admin::notice( esc_html( sanitize_text_field( wp_unslash( $_GET['lex_error'] ) ) ), 'error' );
}
if ( ! empty( $_GET['updated'] ) ) {
	LE_X_Admin::notice( __( 'Saved.', 'le-experiments' ) );
}
if ( ! empty( $_GET['started'] ) ) {
	LE_X_Admin::notice( __( 'Started. Consenting visitors are now being split between the combinations. If the site uses a page cache, it has been cleared for this page.', 'le-experiments' ) );
}
if ( ! empty( $_GET['applied'] ) ) {
	LE_X_Admin::notice( __( 'Applied. The winning option is now part of the page for everyone, and a revision was saved so you can roll back from the page builder.', 'le-experiments' ) );
}
if ( ! empty( $_GET['testing'] ) ) {
	LE_X_Admin::notice( __( 'Testing mode is on for 24 hours. Copy the testing key below into the simulator.', 'le-experiments' ), 'warn' );
}
if ( ! empty( $_GET['deleted'] ) ) {
	LE_X_Admin::notice( __( 'Experiment deleted.', 'le-experiments' ) );
}
if ( 'le_consent' === le_x_get( 'consent', 'mode' ) && ! defined( 'LE_CONSENT_VERSION' ) ) {
	LE_X_Admin::notice(
		sprintf(
			/* translators: %s: settings link */
			__( 'LE Consent isn’t active, so nobody can consent to testing and no one will be counted. Activate LE Consent, or change the consent setting in <a href="%s">Settings</a>.', 'le-experiments' ),
			esc_url( LE_X_Admin::url( 'settings' ) )
		),
		'warn'
	);
}
if ( ! class_exists( '\Elementor\Plugin' ) ) {
	LE_X_Admin::notice( __( 'Elementor isn’t active. Experiments need it to show and edit options.', 'le-experiments' ), 'warn' );
}
// phpcs:enable
