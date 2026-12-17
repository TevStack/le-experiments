<?php
/**
 * Plugin Name:       LE Experiments
 * Plugin URI:        https://localeyes.co.uk
 * Description:       In-house A/B and multivariate testing for Local Eyes client sites. Test sections of a page in every combination, edit options in the page builder, see results slot by slot and apply winners in one click. Works with page caching and LE Consent.
 * Version:           0.1.7
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Local Eyes
 * Author URI:        https://localeyes.co.uk
 * License:           GPL-2.0-or-later
 * Text Domain:       le-experiments
 */

defined( 'ABSPATH' ) || exit;

define( 'LE_X_VERSION', '0.1.7' );
define( 'LE_X_FILE', __FILE__ );
define( 'LE_X_DIR', plugin_dir_path( __FILE__ ) );
define( 'LE_X_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'LE_X_UPDATE_URL' ) ) {
	// Set to '' to disable update checks.
	define( 'LE_X_UPDATE_URL', 'https://raw.githubusercontent.com/TevStack/le-experiments/updates/update.json' );
}

require_once LE_X_DIR . 'includes/functions.php';
require_once LE_X_DIR . 'includes/class-db.php';
require_once LE_X_DIR . 'includes/class-experiments.php';
require_once LE_X_DIR . 'includes/class-builders.php';
require_once LE_X_DIR . 'includes/builders/class-builder-elementor.php';
require_once LE_X_DIR . 'includes/class-frontend.php';
require_once LE_X_DIR . 'includes/class-rest.php';
require_once LE_X_DIR . 'includes/class-goals.php';
require_once LE_X_DIR . 'includes/class-edits.php';
require_once LE_X_DIR . 'includes/class-stats.php';
require_once LE_X_DIR . 'includes/class-updater.php';
require_once LE_X_DIR . 'includes/class-testing.php';

if ( is_admin() ) {
	require_once LE_X_DIR . 'includes/class-charts.php';
	require_once LE_X_DIR . 'includes/class-admin.php';
}

register_activation_hook( __FILE__, 'le_x_activate' );
register_deactivation_hook( __FILE__, 'le_x_deactivate' );

function le_x_activate() {
	LE_X_DB::install();
	if ( false === get_option( LE_X_OPTION ) ) {
		add_option( LE_X_OPTION, array() );
	}
	if ( ! wp_next_scheduled( 'le_x_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'le_x_daily' );
	}
}

function le_x_deactivate() {
	wp_clear_scheduled_hook( 'le_x_daily' );
}

add_action( 'plugins_loaded', 'le_x_boot' );

function le_x_boot() {
	load_plugin_textdomain( 'le-experiments', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	LE_X_DB::maybe_upgrade();
	LE_X_Builders::init();
	LE_X_Frontend::init();
	LE_X_REST::init();
	LE_X_Goals::init();
	LE_X_Edits::init();
	LE_X_Updater::init();
	LE_X_Testing::init();

	add_action( 'le_x_daily', array( 'LE_X_Experiments', 'daily' ) );

	if ( is_admin() ) {
		LE_X_Admin::init();
	}
}
