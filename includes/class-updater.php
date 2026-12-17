<?php
/**
 * Free plugin updates, using Plugin Update Checker (MIT, bundled in lib/).
 *
 * Sites read a small public manifest (update.json) that names the latest
 * version and its zip. The release workflow writes it to the "updates" branch.
 * No token is needed, so none is ever shipped to a site. Reading a plain file
 * also avoids GitHub's API limit of 60 anonymous requests an hour per IP,
 * which sites on shared hosting would have to share.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Updater {

	public static function init() {
		$url = apply_filters( 'le_experiments_update_url', LE_X_UPDATE_URL );
		if ( ! $url || ! is_admin() && ! wp_doing_cron() ) {
			return;
		}

		// Never let a broken or incomplete update checker take the site down.
		$lib = LE_X_DIR . 'lib/plugin-update-checker/';
		if ( ! file_exists( $lib . 'load-v5p6.php' ) || ! file_exists( $lib . 'vendor/Parsedown.php' ) ) {
			return;
		}

		try {
			require_once $lib . 'load-v5p6.php';

			\YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker( $url, LE_X_FILE, 'le-experiments' );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'LE Experiments update checker: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
		}
	}
}
