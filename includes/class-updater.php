<?php
/**
 * Free plugin updates from GitHub releases, using Plugin Update Checker
 * (MIT, bundled in lib/). Off until LE_X_UPDATE_REPO is set.
 *
 * The repo is private, so updates need a read-only token. Release zips
 * include it automatically (includes/update-token.php, generated from the
 * LE_X_UPDATE_TOKEN Actions secret). Defining LE_X_UPDATE_TOKEN
 * in wp-config.php still works and takes priority.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Updater {

	public static function init() {
		$repo = apply_filters( 'le_experiments_update_repo', LE_X_UPDATE_REPO );
		if ( ! $repo || ! is_admin() && ! wp_doing_cron() ) {
			return;
		}

		// Release zips carry the read-only token in this file (written by the
		// release workflow from a GitHub Actions secret; never committed).
		if ( ! defined( 'LE_X_UPDATE_TOKEN' ) && file_exists( LE_X_DIR . 'includes/update-token.php' ) ) {
			require_once LE_X_DIR . 'includes/update-token.php';
		}

		// Never let a broken or incomplete update checker take the site down.
		$lib = LE_X_DIR . 'lib/plugin-update-checker/';
		if ( ! file_exists( $lib . 'load-v5p6.php' ) || ! file_exists( $lib . 'vendor/Parsedown.php' ) ) {
			return;
		}

		try {
			require_once $lib . 'load-v5p6.php';

			$checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker( $repo, LE_X_FILE, 'le-experiments' );

			if ( method_exists( $checker, 'getVcsApi' ) ) {
				// Use the zip attached to each GitHub release (built by the release workflow).
				$checker->getVcsApi()->enableReleaseAssets();
			}
			if ( defined( 'LE_X_UPDATE_TOKEN' ) && LE_X_UPDATE_TOKEN && method_exists( $checker, 'setAuthentication' ) ) {
				$checker->setAuthentication( LE_X_UPDATE_TOKEN );
			}
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'LE Experiments update checker: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
		}
	}
}
