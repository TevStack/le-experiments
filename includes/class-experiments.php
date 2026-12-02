<?php
/**
 * Experiments, slots and options: reading, writing and status changes.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Experiments {

	const STATUSES = array( 'draft', 'running', 'paused', 'ended' );

	private static $cache = array();

	/* ------------------------------------------------------------- reading */

	/**
	 * One experiment with its slots and options, or null.
	 *
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( isset( self::$cache[ $id ] ) ) {
			return self::$cache[ $id ];
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LE_X_DB::table( 'experiments' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return null;
		}
		$row['id']       = (int) $row['id'];
		$row['post_id']  = (int) $row['post_id'];
		$row['goal']     = self::decode( $row['goal'], array( 'type' => 'form', 'selector' => '', 'url' => '' ) );
		$row['snapshot'] = self::decode( $row['snapshot'], array() );
		$row['slots']    = self::slots( $id );

		self::$cache[ $id ] = $row;
		return $row;
	}

	public static function slots( $experiment_id ) {
		global $wpdb;
		$slots = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LE_X_DB::table( 'slots' ) . ' WHERE experiment_id = %d ORDER BY sort ASC, id ASC', $experiment_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $slots ) {
			return array();
		}
		$ids  = wp_list_pluck( $slots, 'id' );
		$in   = implode( ',', array_map( 'intval', $ids ) );
		$opts = $wpdb->get_results( 'SELECT * FROM ' . LE_X_DB::table( 'options' ) . " WHERE slot_id IN ({$in}) ORDER BY idx ASC", ARRAY_A ); // phpcs:ignore WordPress.DB

		$by_slot = array();
		foreach ( $opts as $o ) {
			$o['id']          = (int) $o['id'];
			$o['idx']         = (int) $o['idx'];
			$o['template_id'] = (int) $o['template_id'];
			$by_slot[ (int) $o['slot_id'] ][] = $o;
		}
		foreach ( $slots as $i => $s ) {
			$slots[ $i ]['id']             = (int) $s['id'];
			$slots[ $i ]['sort']           = (int) $s['sort'];
			$slots[ $i ]['position']       = $i;
			$slots[ $i ]['applied_option'] = null === $s['applied_option'] ? null : (int) $s['applied_option'];
			$slots[ $i ]['options']        = isset( $by_slot[ (int) $s['id'] ] ) ? $by_slot[ (int) $s['id'] ] : array();
		}
		return $slots;
	}

	/**
	 * All experiments, newest first.
	 */
	public static function all() {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT id FROM ' . LE_X_DB::table( 'experiments' ) . ' ORDER BY id DESC' ); // phpcs:ignore WordPress.DB
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $ids ) ) );
	}

	/**
	 * Running experiments, keyed by post id. Cached per request and in a
	 * transient, because this is checked on every front-end page view.
	 */
	public static function running_map() {
		$map = get_transient( 'le_x_running' );
		if ( is_array( $map ) ) {
			return $map;
		}
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, post_id FROM ' . LE_X_DB::table( 'experiments' ) . " WHERE status = 'running'", ARRAY_A ); // phpcs:ignore WordPress.DB
		$map  = array();
		foreach ( $rows as $r ) {
			$map[ (int) $r['post_id'] ] = (int) $r['id'];
		}
		set_transient( 'le_x_running', $map, DAY_IN_SECONDS );
		return $map;
	}

	public static function running_for_post( $post_id ) {
		$map = self::running_map();
		return isset( $map[ (int) $post_id ] ) ? self::get( $map[ (int) $post_id ] ) : null;
	}

	/** Experiments (any status but ended) on a post. */
	public static function open_for_post( $post_id ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . LE_X_DB::table( 'experiments' ) . " WHERE post_id = %d AND status IN ('running','paused')", $post_id ) ); // phpcs:ignore WordPress.DB
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $ids ) ) );
	}

	/** Slots still being tested (not applied or ended). */
	public static function testing_slots( array $exp ) {
		return array_values(
			array_filter(
				$exp['slots'],
				function ( $s ) {
					return 'testing' === $s['status'] && count( $s['options'] ) > 1;
				}
			)
		);
	}

	/** Option counts per slot, in slot order. Applied slots count as 1. */
	public static function shape( array $exp ) {
		return array_map(
			function ( $s ) {
				return 'testing' === $s['status'] ? max( 1, count( $s['options'] ) ) : 1;
			},
			$exp['slots']
		);
	}

	/** Is "1-0-1" a valid combination for this experiment? */
	public static function valid_combo( array $exp, $combo ) {
		if ( ! preg_match( '/^\d(?:-\d){0,9}$/', (string) $combo ) ) {
			return false;
		}
		$parts = le_x_combo_parts( $combo );
		$shape = self::shape( $exp );
		if ( count( $parts ) !== count( $shape ) ) {
			return false;
		}
		foreach ( $parts as $i => $p ) {
			if ( $p >= $shape[ $i ] ) {
				return false;
			}
		}
		return true;
	}

	public static function combo_count( array $exp ) {
		return (int) array_product( self::shape( $exp ) ?: array( 1 ) );
	}

	public static function option_template( array $slot, $idx ) {
		foreach ( $slot['options'] as $o ) {
			if ( (int) $o['idx'] === (int) $idx ) {
				return $o;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------- writing */

	public static function create( $name, $post_id ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			LE_X_DB::table( 'experiments' ),
			array(
				'name'       => sanitize_text_field( $name ),
				'post_id'    => (int) $post_id,
				'builder'    => LE_X_Builders::detect( $post_id ),
				'status'     => 'draft',
				'goal'       => wp_json_encode( array( 'type' => 'form', 'selector' => '', 'url' => '' ) ),
				'created_at' => le_x_now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function update( $id, array $fields ) {
		global $wpdb;
		foreach ( array( 'goal', 'snapshot' ) as $json ) {
			if ( isset( $fields[ $json ] ) && is_array( $fields[ $json ] ) ) {
				$fields[ $json ] = wp_json_encode( $fields[ $json ] );
			}
		}
		$wpdb->update( LE_X_DB::table( 'experiments' ), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		self::flush( $id );
	}

	public static function add_slot( $experiment_id, $label, $kind, $anchor, $sort ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			LE_X_DB::table( 'slots' ),
			array(
				'experiment_id' => (int) $experiment_id,
				'label'         => sanitize_text_field( $label ),
				'kind'          => 'new' === $kind ? 'new' : 'existing',
				'anchor'        => sanitize_text_field( $anchor ),
				'sort'          => (int) $sort,
				'status'        => 'testing',
			)
		);
		$slot_id = (int) $wpdb->insert_id;
		// Option A always exists: the original section, or "off" for a new slot.
		self::add_option( $slot_id, 0, 'new' === $kind ? __( 'Off (as now)', 'le-experiments' ) : __( 'Original', 'le-experiments' ), 0 );
		self::flush( $experiment_id );
		return $slot_id;
	}

	public static function update_slot( $slot_id, array $fields ) {
		global $wpdb;
		$wpdb->update( LE_X_DB::table( 'slots' ), $fields, array( 'id' => (int) $slot_id ) ); // phpcs:ignore WordPress.DB
		self::flush();
	}

	public static function delete_slot( $slot_id ) {
		global $wpdb;
		foreach ( self::slot_options( $slot_id ) as $o ) {
			if ( $o['template_id'] ) {
				wp_trash_post( $o['template_id'] );
			}
		}
		$wpdb->delete( LE_X_DB::table( 'options' ), array( 'slot_id' => (int) $slot_id ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( LE_X_DB::table( 'slots' ), array( 'id' => (int) $slot_id ) );        // phpcs:ignore WordPress.DB
		self::flush();
	}

	public static function slot_options( $slot_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LE_X_DB::table( 'options' ) . ' WHERE slot_id = %d ORDER BY idx', $slot_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function add_option( $slot_id, $idx, $label, $template_id ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			LE_X_DB::table( 'options' ),
			array(
				'slot_id'     => (int) $slot_id,
				'idx'         => (int) $idx,
				'label'       => sanitize_text_field( $label ),
				'template_id' => (int) $template_id,
			)
		);
		self::flush();
		return (int) $wpdb->insert_id;
	}

	public static function update_option( $option_id, array $fields ) {
		global $wpdb;
		$wpdb->update( LE_X_DB::table( 'options' ), $fields, array( 'id' => (int) $option_id ) ); // phpcs:ignore WordPress.DB
		self::flush();
	}

	public static function delete_option( $option_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LE_X_DB::table( 'options' ) . ' WHERE id = %d', $option_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row || 0 === (int) $row['idx'] ) {
			return;
		}
		if ( $row['template_id'] ) {
			wp_trash_post( (int) $row['template_id'] );
		}
		$wpdb->delete( LE_X_DB::table( 'options' ), array( 'id' => (int) $option_id ) ); // phpcs:ignore WordPress.DB
		// Keep indexes contiguous: A, B, C.
		$rest = self::slot_options( (int) $row['slot_id'] );
		foreach ( $rest as $i => $o ) {
			if ( (int) $o['idx'] !== $i ) {
				$wpdb->update( LE_X_DB::table( 'options' ), array( 'idx' => $i ), array( 'id' => (int) $o['id'] ) ); // phpcs:ignore WordPress.DB
			}
		}
		self::flush();
	}

	/** Find the experiment and slot an option template belongs to. */
	public static function by_template( $template_id ) {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				'SELECT o.id AS option_id, o.idx, s.id AS slot_id, s.experiment_id FROM ' . LE_X_DB::table( 'options' ) . ' o JOIN ' . LE_X_DB::table( 'slots' ) . ' s ON s.id = o.slot_id WHERE o.template_id = %d',
				$template_id
			),
			ARRAY_A
		);
		return $row ? $row : null;
	}

	public static function log( $experiment_id, $kind, $message, $slot_id = 0 ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			LE_X_DB::table( 'log' ),
			array(
				'experiment_id' => (int) $experiment_id,
				'created_at'    => le_x_now(),
				'user_id'       => get_current_user_id(),
				'kind'          => $kind,
				'slot_id'       => (int) $slot_id,
				'message'       => $message,
			)
		);
	}

	public static function timeline( $experiment_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LE_X_DB::table( 'log' ) . ' WHERE experiment_id = %d ORDER BY created_at ASC, id ASC', $experiment_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/* -------------------------------------------------------- status changes */

	/**
	 * Start: needs a page, at least one slot with two options, and no other
	 * open experiment on the same page.
	 *
	 * @return true|WP_Error
	 */
	public static function start( $id ) {
		$exp = self::get( $id );
		if ( ! $exp ) {
			return new WP_Error( 'le_x_missing', __( 'Experiment not found.', 'le-experiments' ) );
		}
		if ( ! self::testing_slots( $exp ) ) {
			return new WP_Error( 'le_x_no_slots', __( 'Add at least one slot with two or more options first.', 'le-experiments' ) );
		}
		foreach ( self::open_for_post( $exp['post_id'] ) as $other ) {
			if ( $other['id'] !== $exp['id'] ) {
				return new WP_Error( 'le_x_busy', __( 'Another experiment is already running on this page. End it first.', 'le-experiments' ) );
			}
		}
		$builder = LE_X_Builders::get( $exp['builder'] );
		if ( ! $builder ) {
			return new WP_Error( 'le_x_builder', __( 'This page builder is not supported yet.', 'le-experiments' ) );
		}
		foreach ( self::testing_slots( $exp ) as $slot ) {
			if ( ! $builder->has_element( $exp['post_id'], $slot['anchor'] ) && '__top' !== $slot['anchor'] ) {
				/* translators: %s: slot name */
				return new WP_Error( 'le_x_anchor', sprintf( __( 'The section for “%s” is no longer on the page. Remove the slot or pick the section again.', 'le-experiments' ), $slot['label'] ) );
			}
		}

		$fields = array(
			'status'   => 'running',
			'snapshot' => $builder->snapshot( $exp['post_id'] ),
		);
		if ( 'draft' === $exp['status'] ) {
			$fields['started_at'] = le_x_now();
		}
		self::update( $id, $fields );
		self::log( $id, 'status', 'draft' === $exp['status'] ? __( 'Experiment started.', 'le-experiments' ) : __( 'Experiment resumed.', 'le-experiments' ) );
		self::purge_page_cache( $exp['post_id'] );
		return true;
	}

	public static function pause( $id ) {
		$exp = self::get( $id );
		if ( $exp && 'running' === $exp['status'] ) {
			self::update( $id, array( 'status' => 'paused' ) );
			self::log( $id, 'status', __( 'Experiment paused. Everyone sees the original until it is resumed.', 'le-experiments' ) );
			self::purge_page_cache( $exp['post_id'] );
		}
	}

	/** End without applying anything: the page keeps its originals. */
	public static function end( $id ) {
		$exp = self::get( $id );
		if ( ! $exp || 'ended' === $exp['status'] ) {
			return;
		}
		foreach ( $exp['slots'] as $slot ) {
			if ( 'testing' === $slot['status'] ) {
				self::update_slot( $slot['id'], array( 'status' => 'ended' ) );
			}
		}
		self::update( $id, array( 'status' => 'ended', 'ended_at' => le_x_now() ) );
		self::log( $id, 'status', __( 'Experiment ended. The page keeps its current sections.', 'le-experiments' ) );
		self::purge_page_cache( $exp['post_id'] );
	}

	/**
	 * Write a slot's chosen option into the page, then retire the slot.
	 *
	 * @return true|WP_Error
	 */
	public static function apply( $slot_id, $idx ) {
		global $wpdb;
		$slot_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LE_X_DB::table( 'slots' ) . ' WHERE id = %d', $slot_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $slot_row ) {
			return new WP_Error( 'le_x_missing', __( 'Slot not found.', 'le-experiments' ) );
		}
		$exp  = self::get( (int) $slot_row['experiment_id'] );
		$slot = null;
		foreach ( $exp['slots'] as $s ) {
			if ( (int) $s['id'] === (int) $slot_id ) {
				$slot = $s;
			}
		}
		if ( ! $slot || 'applied' === $slot['status'] ) {
			return new WP_Error( 'le_x_state', __( 'This slot has already been applied.', 'le-experiments' ) );
		}
		$builder = LE_X_Builders::get( $exp['builder'] );
		$option  = self::option_template( $slot, $idx );
		if ( ! $builder || ! $option ) {
			return new WP_Error( 'le_x_missing', __( 'Option not found.', 'le-experiments' ) );
		}

		$new_anchor = $slot['anchor'];
		if ( $idx > 0 ) {
			LE_X_Edits::pause();
			$result = $builder->apply( $exp['post_id'], $slot, $option );
			LE_X_Edits::resume();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$new_anchor = is_string( $result ) ? $result : $slot['anchor'];
		}

		// New slots anchored after this one follow the section's new id.
		if ( 'existing' === $slot['kind'] && $new_anchor !== $slot['anchor'] ) {
			foreach ( $exp['slots'] as $s ) {
				if ( 'new' === $s['kind'] && $s['anchor'] === $slot['anchor'] ) {
					self::update_slot( $s['id'], array( 'anchor' => $new_anchor ) );
				}
			}
		}

		// The winning content now lives on the page; retire the templates.
		foreach ( $slot['options'] as $o ) {
			if ( $o['template_id'] ) {
				wp_trash_post( $o['template_id'] );
			}
		}
		self::update_slot( $slot_id, array( 'status' => 'applied', 'applied_option' => (int) $idx ) );
		self::log(
			$exp['id'],
			'apply',
			/* translators: 1: slot, 2: option letter, 3: option label */
			sprintf( __( '%1$s: option %2$s (%3$s) applied to the page. A revision was saved first.', 'le-experiments' ), $slot['label'], le_x_letter( $idx ), $option['label'] ),
			$slot_id
		);

		// Refresh the snapshot so the apply itself isn't logged as an edit.
		self::flush( $exp['id'] );
		self::update( $exp['id'], array( 'snapshot' => $builder->snapshot( $exp['post_id'] ) ) );

		$exp = self::get( $exp['id'] );
		if ( ! self::testing_slots( $exp ) && 'ended' !== $exp['status'] ) {
			self::update( $exp['id'], array( 'status' => 'ended', 'ended_at' => le_x_now() ) );
			self::log( $exp['id'], 'status', __( 'Every slot is decided, so the experiment has ended.', 'le-experiments' ) );
		}
		self::purge_page_cache( $exp['post_id'] );
		return true;
	}

	/** Restart one slot's count after one of its options was edited. */
	public static function restart_slot( $slot_id, $reason ) {
		global $wpdb;
		$exp_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT experiment_id FROM ' . LE_X_DB::table( 'slots' ) . ' WHERE id = %d', $slot_id ) ); // phpcs:ignore WordPress.DB
		self::update_slot( $slot_id, array( 'restart_at' => le_x_now() ) );
		self::log( $exp_id, 'option', $reason, $slot_id );
	}

	public static function delete( $id ) {
		global $wpdb;
		$exp = self::get( $id );
		if ( ! $exp ) {
			return;
		}
		foreach ( $exp['slots'] as $s ) {
			self::delete_slot( $s['id'] );
		}
		foreach ( array( 'visitors', 'log' ) as $t ) {
			$wpdb->delete( LE_X_DB::table( $t ), array( 'experiment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		}
		$wpdb->delete( LE_X_DB::table( 'experiments' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		self::flush( $id );
	}

	/* ---------------------------------------------------------- upkeep */

	/** Daily: stop tests past their maximum length and prune old data. */
	public static function daily() {
		global $wpdb;
		$max = max( 7, (int) le_x_get( 'winner', 'max_days' ) );
		foreach ( self::all() as $exp ) {
			if ( 'running' === $exp['status'] && $exp['started_at'] && strtotime( $exp['started_at'] . ' UTC' ) < time() - $max * DAY_IN_SECONDS ) {
				self::end( $exp['id'] );
				/* translators: %d: days */
				self::log( $exp['id'], 'status', sprintf( __( 'Stopped automatically after %d days.', 'le-experiments' ), $max ) );
			}
		}
		$days = max( 30, (int) le_x_get( 'storage', 'retention_days' ) );
		$ended = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . LE_X_DB::table( 'experiments' ) . " WHERE status = 'ended' AND ended_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		foreach ( $ended as $id ) {
			$wpdb->delete( LE_X_DB::table( 'visitors' ), array( 'experiment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		}
	}

	/** Pages change what they serve when a test starts or stops. */
	public static function purge_page_cache( $post_id ) {
		clean_post_cache( $post_id );
		if ( function_exists( 'batcache_clear_url' ) ) {
			batcache_clear_url( get_permalink( $post_id ) );
		}
		do_action( 'le_experiments_purge_cache', $post_id );
	}

	public static function flush( $id = null ) {
		if ( null === $id ) {
			self::$cache = array();
		} else {
			unset( self::$cache[ (int) $id ] );
		}
		delete_transient( 'le_x_running' );
	}

	private static function decode( $json, $default ) {
		$v = json_decode( (string) $json, true );
		return is_array( $v ) ? array_merge( $default, $v ) : $default;
	}
}
