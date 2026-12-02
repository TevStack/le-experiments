<?php
/**
 * Settings and small helpers.
 */

defined( 'ABSPATH' ) || exit;

const LE_X_OPTION = 'le_x_settings';

/**
 * Default settings, one array per section. Saved settings are merged over
 * these one level deep, so new keys pick up their defaults automatically.
 */
function le_x_defaults() {
	return array(
		'consent' => array(
			'mode'          => 'le_consent', // le_consent | exempt
			'after_consent' => 'reload',     // reload | next
		),
		'winner'  => array(
			'min_days'        => 28,
			'min_conversions' => 100,
			'chance'          => 95,
			'max_days'        => 90,
		),
		'exclude' => array(
			'logged_in' => 1,
			'bots'      => 1,
			'ips'       => '',
		),
		'send'    => array(
			'clarity' => 1,
			'ga4'     => 1,
		),
		'edits'   => array(
			'restart_on_option_edit' => 1,
		),
		'storage' => array(
			'retention_days'      => 365,
			'delete_on_uninstall' => 0,
		),
	);
}

function le_x_settings() {
	$saved    = get_option( LE_X_OPTION, array() );
	$defaults = le_x_defaults();
	$out      = array();
	foreach ( $defaults as $section => $values ) {
		$out[ $section ] = isset( $saved[ $section ] ) && is_array( $saved[ $section ] ) ? array_merge( $values, $saved[ $section ] ) : $values;
	}
	return $out;
}

/**
 * One setting, or a whole section when $key is null.
 */
function le_x_get( $section, $key = null ) {
	$settings = le_x_settings();
	if ( null === $key ) {
		return isset( $settings[ $section ] ) ? $settings[ $section ] : array();
	}
	return isset( $settings[ $section ][ $key ] ) ? $settings[ $section ][ $key ] : null;
}

function le_x_capability() {
	return apply_filters( 'le_experiments_capability', 'manage_options' );
}

function le_x_now() {
	return current_time( 'mysql', true );
}

/** Option index as a letter: 0 → A. */
function le_x_letter( $idx ) {
	return chr( 65 + (int) $idx );
}

/** Known crawlers, headless browsers and uptime monitors. */
function le_x_is_bot( $ua = null ) {
	if ( null === $ua ) {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}
	if ( '' === $ua ) {
		return true;
	}
	return (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|lighthouse|headless|pingdom|uptime|monitor|curl|wget|python|httpclient|preview/i', $ua );
}

function le_x_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return (string) apply_filters( 'le_experiments_client_ip', $ip );
}

function le_x_ip_excluded() {
	$list = preg_split( '/[\s,]+/', (string) le_x_get( 'exclude', 'ips' ), -1, PREG_SPLIT_NO_EMPTY );
	return $list && in_array( le_x_client_ip(), $list, true );
}

/** Visitor id from the tracking cookie, or '' if missing/invalid. */
function le_x_cookie_vid() {
	$vid = isset( $_COOKIE['le_x_vid'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['le_x_vid'] ) ) : '';
	return preg_match( '/^[a-f0-9]{16}$/', $vid ) ? $vid : '';
}

/** Combination the visitor was given for an experiment, from its cookie. */
function le_x_cookie_combo( $experiment_id ) {
	$name  = 'le_x_' . (int) $experiment_id;
	$combo = isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';
	return preg_match( '/^\d(?:-\d){0,9}$/', $combo ) ? $combo : '';
}

/** Parse "1-0-1" into array( 1, 0, 1 ). */
function le_x_combo_parts( $combo ) {
	return array_map( 'intval', explode( '-', (string) $combo ) );
}

/** Format a signed percentage: +12% / −4%. */
function le_x_signed( $value, $dp = 0 ) {
	return ( $value >= 0 ? '+' : '−' ) . number_format_i18n( abs( $value ), $dp ) . '%';
}

function le_x_pct( $ratio, $dp = 1 ) {
	return number_format_i18n( $ratio * 100, $dp ) . '%';
}
