<?php
/**
 * Database tables.
 *
 * experiments  one row per test
 * slots        the sections being tested on the page
 * options      the versions of each slot (option 0 is the original, or "off" for a new slot)
 * visitors     one row per counted visitor per experiment: their combination,
 *              segment and what they did. Small sites, so stats are computed
 *              straight from this table.
 * log          timeline of page edits, restarts, starts, applies.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_DB {

	const VERSION = '1.0.0';

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'le_x_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$e       = self::table( 'experiments' );
		$s       = self::table( 'slots' );
		$o       = self::table( 'options' );
		$v       = self::table( 'visitors' );
		$l       = self::table( 'log' );

		dbDelta(
			"CREATE TABLE {$e} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL DEFAULT '',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  builder varchar(32) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT 'draft',
  goal longtext NULL,
  snapshot longtext NULL,
  uncounted bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  started_at datetime NULL,
  ended_at datetime NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY status (status)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$s} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  experiment_id bigint(20) unsigned NOT NULL,
  label varchar(191) NOT NULL DEFAULT '',
  kind varchar(16) NOT NULL DEFAULT 'existing',
  anchor varchar(64) NOT NULL DEFAULT '',
  sort int(10) unsigned NOT NULL DEFAULT 0,
  status varchar(16) NOT NULL DEFAULT 'testing',
  applied_option int(10) NULL,
  restart_at datetime NULL,
  PRIMARY KEY  (id),
  KEY experiment_id (experiment_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$o} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slot_id bigint(20) unsigned NOT NULL,
  idx int(10) unsigned NOT NULL DEFAULT 0,
  label varchar(191) NOT NULL DEFAULT '',
  template_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY slot_id (slot_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$v} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  experiment_id bigint(20) unsigned NOT NULL,
  vid char(16) NOT NULL,
  combo varchar(32) NOT NULL,
  first_seen datetime NOT NULL,
  device char(1) NOT NULL DEFAULT 'd',
  source varchar(16) NOT NULL DEFAULT 'direct',
  is_return tinyint(1) NOT NULL DEFAULT 0,
  views int(10) unsigned NOT NULL DEFAULT 1,
  engaged int(10) unsigned NOT NULL DEFAULT 0,
  scrolled tinyint(1) NOT NULL DEFAULT 0,
  form_started tinyint(1) NOT NULL DEFAULT 0,
  tel tinyint(1) NOT NULL DEFAULT 0,
  converted_at datetime NULL,
  goal varchar(32) NOT NULL DEFAULT '',
  value decimal(12,2) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY exp_vid (experiment_id,vid),
  KEY exp_seen (experiment_id,first_seen)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$l} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  experiment_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(16) NOT NULL DEFAULT 'page',
  slot_id bigint(20) unsigned NOT NULL DEFAULT 0,
  message text NULL,
  PRIMARY KEY  (id),
  KEY experiment_id (experiment_id,created_at)
) {$charset};"
		);

		update_option( 'le_x_db_version', self::VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'le_x_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function drop() {
		global $wpdb;
		foreach ( array( 'experiments', 'slots', 'options', 'visitors', 'log' ) as $t ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $t ) ); // phpcs:ignore WordPress.DB
		}
	}
}
