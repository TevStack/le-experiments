<?php
/**
 * Testing mode, for staging sites only.
 *
 * Off unless switched on in Experiments → Settings (for 24 hours, with a
 * generated key), or wp-config.php has a testing key:
 *   define( 'LE_X_TESTING', 'a-long-random-key-of-at-least-20-characters' );
 * Never turn it on for a client's live site.
 *
 * Adds three admin-only REST routes the traffic simulator uses:
 *   GET  /le-x/v1/test/{id}           what each option should render, and what's been recorded
 *   POST /le-x/v1/test/{id}/reset     clear counted visitors for a fresh run
 *   POST /le-x/v1/test/{id}/backdate  spread recorded visitors over the last N days,
 *                                     so day-based checks and charts can be tested now
 * Each request must send the key in an X-LE-X-Test-Key header. That works even
 * when the staging server has its own password prompt (Basic Authentication),
 * which blocks WordPress Application Passwords. Setting LE_X_TESTING to true
 * instead of a key falls back to a logged-in admin (Application Password).
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Testing {

	const OPTION = 'le_x_testing';

	/** On through wp-config.php, or switched on in Settings for 24 hours. */
	public static function enabled() {
		if ( defined( 'LE_X_TESTING' ) && LE_X_TESTING ) {
			return true;
		}
		return (bool) self::switched_on();
	}

	/** The Settings switch, if it's on and hasn't run out. */
	public static function switched_on() {
		$o = get_option( self::OPTION );
		return ( is_array( $o ) && ! empty( $o['key'] ) && (int) $o['until'] > time() ) ? $o : null;
	}

	public static function by_config() {
		return defined( 'LE_X_TESTING' ) && LE_X_TESTING;
	}

	/** Turn on for 24 hours with a fresh random key. */
	public static function switch_on() {
		update_option(
			self::OPTION,
			array(
				'key'   => wp_generate_password( 32, false, false ),
				'until' => time() + DAY_IN_SECONDS,
				'by'    => get_current_user_id(),
			),
			false
		);
	}

	public static function switch_off() {
		delete_option( self::OPTION );
	}

	/** The testing key, or '' when testing mode relies on a logged-in admin. */
	public static function key() {
		if ( self::by_config() ) {
			return is_string( LE_X_TESTING ) && strlen( LE_X_TESTING ) >= 20 ? LE_X_TESTING : '';
		}
		$o = self::switched_on();
		return $o ? $o['key'] : '';
	}

	public static function allowed( WP_REST_Request $req ) {
		$key  = self::key();
		$sent = (string) $req->get_header( 'x_le_x_test_key' );
		if ( '' !== $key && '' !== $sent && hash_equals( $key, $sent ) ) {
			return true;
		}
		return current_user_can( le_x_capability() );
	}

	public static function init() {
		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function notice() {
		$msg = esc_html__( 'Its test routes can reset and rewrite experiment data. Only use this on a staging site, and remove LE_X_TESTING from wp-config.php when you’re done.', 'le-experiments' );
		$on = self::switched_on();
		if ( $on && ! self::by_config() ) {
			/* translators: %s: time left */
			$msg = sprintf( esc_html__( 'Switched on in Settings. It turns itself off in %s.', 'le-experiments' ), esc_html( human_time_diff( time(), (int) $on['until'] ) ) ) . ' ' . $msg;
		}
		if ( self::by_config() && true !== LE_X_TESTING && ! self::key() ) {
			$msg .= ' <strong>' . esc_html__( 'The testing key is too short: use at least 20 characters.', 'le-experiments' ) . '</strong>';
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'LE Experiments testing mode is on.', 'le-experiments' ) . '</strong> ' . wp_kses_post( $msg ) . '</p></div>';
	}

	/** Test answers must never be cached: the simulator compares before and after. */
	public static function no_cache( $res, $server, $req ) {
		if ( $res instanceof WP_REST_Response && 0 === strpos( $req->get_route(), '/' . LE_X_REST::NS . '/' ) ) {
			$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$res->header( 'Pragma', 'no-cache' );
			$res->header( 'Expires', '0' );
		}
		return $res;
	}

	public static function routes() {
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache' ), 10, 3 );
		$perm = array( __CLASS__, 'allowed' );
		register_rest_route(
			LE_X_REST::NS,
			'/test/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'info' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			LE_X_REST::NS,
			'/test/(?P<id>\d+)/reset',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'reset' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			LE_X_REST::NS,
			'/test/(?P<id>\d+)/backdate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'backdate' ),
				'permission_callback' => $perm,
			)
		);
	}

	private static function exp( WP_REST_Request $req ) {
		$exp = LE_X_Experiments::get( (int) $req['id'] );
		return $exp ? $exp : new WP_Error( 'le_x_missing', 'Experiment not found.', array( 'status' => 404 ) );
	}

	/** Top-level element ids an option puts on the page. */
	private static function option_ids( array $exp, array $slot, array $option ) {
		if ( 0 === (int) $option['idx'] ) {
			return 'existing' === $slot['kind'] ? array( $slot['anchor'] ) : array();
		}
		$builder = LE_X_Builders::get( $exp['builder'] );
		if ( ! $builder || ! $option['template_id'] || ! method_exists( $builder, 'data' ) ) {
			return array();
		}
		$ids = array();
		foreach ( $builder->data( $option['template_id'] ) as $el ) {
			if ( ! empty( $el['id'] ) ) {
				$ids[] = (string) $el['id'];
			}
		}
		return $ids;
	}

	public static function info( WP_REST_Request $req ) {
		global $wpdb;
		$exp = self::exp( $req );
		if ( is_wp_error( $exp ) ) {
			return $exp;
		}

		$slots = array();
		foreach ( $exp['slots'] as $s ) {
			$opts = array();
			foreach ( $s['options'] as $o ) {
				$opts[] = array(
					'idx'   => (int) $o['idx'],
					'label' => $o['label'],
					'ids'   => self::option_ids( $exp, $s, $o ),
				);
			}
			$slots[] = array(
				'label'   => $s['label'],
				'kind'    => $s['kind'],
				'anchor'  => $s['anchor'],
				'status'  => $s['status'],
				'options' => $opts,
			);
		}

		$v      = LE_X_DB::table( 'visitors' );
		$combos = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT combo, COUNT(*) AS visitors, SUM(converted_at IS NOT NULL) AS conversions, SUM(tel) AS tel, SUM(form_started) AS form_started, SUM(scrolled) AS scrolled, SUM(views) AS views FROM {$v} WHERE experiment_id = %d GROUP BY combo ORDER BY combo", $exp['id'] ), // phpcs:ignore WordPress.DB
			ARRAY_A
		);
		$by = function ( $col ) use ( $wpdb, $v, $exp ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT {$col} AS k, COUNT(*) AS n FROM {$v} WHERE experiment_id = %d GROUP BY {$col}", $exp['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
		};

		return array(
			'id'        => $exp['id'],
			'status'    => $exp['status'],
			'url'       => get_permalink( $exp['post_id'] ),
			'goal'      => $exp['goal'],
			'shape'     => LE_X_Experiments::shape( $exp ),
			'consent'   => le_x_get( 'consent' ),
			'excluded'  => array(
				'logged_in' => (bool) le_x_get( 'exclude', 'logged_in' ),
				'your_ip'   => le_x_client_ip(),
				'ip_listed' => le_x_ip_excluded(),
			),
			'slots'     => $slots,
			'recorded'  => array(
				'combos'    => $combos,
				'devices'   => $by( 'device' ),
				'sources'   => $by( 'source' ),
				'uncounted' => (int) $exp['uncounted'],
			),
		);
	}

	public static function reset( WP_REST_Request $req ) {
		global $wpdb;
		$exp = self::exp( $req );
		if ( is_wp_error( $exp ) ) {
			return $exp;
		}
		$wpdb->delete( LE_X_DB::table( 'visitors' ), array( 'experiment_id' => $exp['id'] ) ); // phpcs:ignore WordPress.DB
		LE_X_Experiments::update( $exp['id'], array( 'uncounted' => 0 ) );
		foreach ( $exp['slots'] as $s ) {
			LE_X_Experiments::update_slot( $s['id'], array( 'restart_at' => null ) );
		}
		LE_X_Experiments::log( $exp['id'], 'status', 'Testing: counted visitors cleared for a fresh simulator run.' );
		return array( 'reset' => true );
	}

	/**
	 * Spread every recorded visitor evenly over the last N days, keeping each
	 * conversion the same time after its visit, and move the start date back.
	 */
	public static function backdate( WP_REST_Request $req ) {
		global $wpdb;
		$exp = self::exp( $req );
		if ( is_wp_error( $exp ) ) {
			return $exp;
		}
		$days = max( 1, min( 120, (int) $req->get_param( 'days' ) ) );
		$now  = time();
		$from = $now - $days * DAY_IN_SECONDS;
		$v    = LE_X_DB::table( 'visitors' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, first_seen, converted_at FROM {$v} WHERE experiment_id = %d ORDER BY id", $exp['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$n    = count( $rows );
		foreach ( $rows as $i => $r ) {
			$seen = $from + (int) floor( ( $i + 0.5 ) / max( 1, $n ) * $days * DAY_IN_SECONDS );
			$gap  = $r['converted_at'] ? max( 0, strtotime( $r['converted_at'] . ' UTC' ) - strtotime( $r['first_seen'] . ' UTC' ) ) : 0;
			$wpdb->update( // phpcs:ignore WordPress.DB
				$v,
				array(
					'first_seen'   => gmdate( 'Y-m-d H:i:s', $seen ),
					'converted_at' => $r['converted_at'] ? gmdate( 'Y-m-d H:i:s', min( $now, $seen + $gap ) ) : null,
				),
				array( 'id' => (int) $r['id'] )
			);
		}
		LE_X_Experiments::update( $exp['id'], array( 'started_at' => gmdate( 'Y-m-d H:i:s', $from - HOUR_IN_SECONDS ) ) );
		foreach ( $exp['slots'] as $s ) {
			LE_X_Experiments::update_slot( $s['id'], array( 'restart_at' => null ) );
		}
		delete_transient( 'le_x_ready_' . $exp['id'] );
		/* translators: %d: days */
		LE_X_Experiments::log( $exp['id'], 'status', sprintf( 'Testing: %1$d visitors spread over the last %2$d days.', $n, $days ) );
		return array(
			'visitors' => $n,
			'days'     => $days,
		);
	}
}
