<?php
/**
 * Tracking endpoint. Public and unauthenticated, so everything is validated:
 * the experiment must be running, the combination must fit it, the visitor
 * id must look right, and bots and excluded IPs are dropped. Each visitor has
 * one row per experiment, so repeated beacons can't inflate the counts.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_REST {

	const NS = 'le-x/v1';

	const TYPES = array( 'view', 'pv', 'tel', 'start', 'scroll', 'time', 'goal', 'n' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/e',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'event' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function event( WP_REST_Request $req ) {
		// Beacons are sent as text/plain (no preflight, nothing for a proxy
		// or firewall to object to), so read the raw body when WordPress
		// hasn't parsed it as JSON.
		$p = $req->get_json_params();
		if ( ! is_array( $p ) ) {
			$p = json_decode( (string) $req->get_body(), true );
		}
		$p    = is_array( $p ) ? $p : array();
		$type = isset( $p['t'] ) ? sanitize_key( $p['t'] ) : '';
		$id   = isset( $p['e'] ) ? (int) $p['e'] : 0;

		if ( ! in_array( $type, self::TYPES, true ) || ! $id ) {
			return self::answer( 'dropped: not a tracking message (body ' . strlen( (string) $req->get_body() ) . ' bytes, type ' . $req->get_content_type()['value'] . ')' );
		}
		if ( le_x_get( 'exclude', 'bots' ) && le_x_is_bot() ) {
			return self::answer( 'dropped: looks like a bot (' . substr( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'no user agent', 0, 80 ) . ')' );
		}
		if ( le_x_ip_excluded() ) {
			return self::answer( 'dropped: IP address is excluded in Settings' );
		}

		$exp = LE_X_Experiments::get( $id );
		if ( ! $exp || 'running' !== $exp['status'] ) {
			return self::answer( 'dropped: experiment ' . $id . ' is ' . ( $exp ? $exp['status'] : 'missing' ) );
		}

		global $wpdb;
		$visitors = LE_X_DB::table( 'visitors' );

		// A view by someone who hasn't consented: counted, but anonymously.
		if ( 'n' === $type ) {
			$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . LE_X_DB::table( 'experiments' ) . ' SET uncounted = uncounted + 1 WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
			return self::answer( $n ? 'recorded' : 'dropped: database said ' . ( $wpdb->last_error ? $wpdb->last_error : 'no rows changed' ) );
		}

		$vid   = isset( $p['v'] ) ? (string) $p['v'] : '';
		$combo = isset( $p['c'] ) ? (string) $p['c'] : '';
		if ( ! preg_match( '/^[a-f0-9]{16}$/', $vid ) ) {
			return self::answer( 'dropped: no visitor id' );
		}
		if ( ! LE_X_Experiments::valid_combo( $exp, $combo ) ) {
			return self::answer( 'dropped: combination "' . $combo . '" does not fit the experiment' );
		}
		$n = 0;

		switch ( $type ) {
			case 'view':
				$device = isset( $p['d'] ) && in_array( $p['d'], array( 'm', 't', 'd' ), true ) ? $p['d'] : 'd';
				$source = isset( $p['s'] ) && in_array( $p['s'], array( 'ads', 'organic', 'social', 'email', 'referral', 'direct' ), true ) ? $p['s'] : 'direct';
				$n = $wpdb->query( // phpcs:ignore WordPress.DB
					$wpdb->prepare(
						"INSERT INTO {$visitors} (experiment_id, vid, combo, first_seen, device, source, is_return, views) VALUES (%d, %s, %s, %s, %s, %s, %d, 1) ON DUPLICATE KEY UPDATE views = views + 1", // phpcs:ignore WordPress.DB
						$id,
						$vid,
						$combo,
						le_x_now(),
						$device,
						$source,
						empty( $p['r'] ) ? 0 : 1
					)
				);
				break;

			case 'pv':
				$n = $wpdb->query( $wpdb->prepare( "UPDATE {$visitors} SET views = views + 1 WHERE experiment_id = %d AND vid = %s", $id, $vid ) ); // phpcs:ignore WordPress.DB
				break;

			case 'tel':
			case 'start':
			case 'scroll':
				$col = array( 'tel' => 'tel', 'start' => 'form_started', 'scroll' => 'scrolled' )[ $type ];
				$n = $wpdb->query( $wpdb->prepare( "UPDATE {$visitors} SET {$col} = 1 WHERE experiment_id = %d AND vid = %s", $id, $vid ) ); // phpcs:ignore WordPress.DB
				break;

			case 'time':
				$secs = isset( $p['g'] ) ? max( 0, min( 1800, (int) $p['g'] ) ) : 0;
				if ( $secs ) {
					$n = $wpdb->query( $wpdb->prepare( "UPDATE {$visitors} SET engaged = LEAST(7200, engaged + %d) WHERE experiment_id = %d AND vid = %s", $secs, $id, $vid ) ); // phpcs:ignore WordPress.DB
				}
				break;

			case 'goal':
				$g = isset( $p['g'] ) ? sanitize_key( $p['g'] ) : '';
				// Only the experiment's own goal counts, and only once per visitor.
				if ( $g === $exp['goal']['type'] ) {
					self::convert( $id, $vid, $g, 0 );
					$n = 1;
				}
				break;
		}

		if ( false === $n ) {
			return self::answer( 'dropped: database said ' . $wpdb->last_error );
		}
		return self::answer( 'recorded' );
	}

	/**
	 * Always 204 for visitors. While testing mode is on, the X-LE-X header
	 * says what happened to the message, so the simulator can report why
	 * something wasn't counted. ("recorded" for an update that matched no
	 * row, e.g. a scroll before the view arrived, still counts as received.)
	 */
	private static function answer( $what ) {
		$res = new WP_REST_Response( null, 204 );
		if ( class_exists( 'LE_X_Testing' ) && LE_X_Testing::enabled() ) {
			$res->header( 'X-LE-X', preg_replace( '/[\r\n]+/', ' ', $what ) );
		}
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/** Record a conversion once. Shared with the server-side goal hooks. */
	public static function convert( $experiment_id, $vid, $goal, $value ) {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				'UPDATE ' . LE_X_DB::table( 'visitors' ) . ' SET converted_at = %s, goal = %s, value = %f WHERE experiment_id = %d AND vid = %s AND converted_at IS NULL', // phpcs:ignore WordPress.DB
				le_x_now(),
				$goal,
				(float) $value,
				$experiment_id,
				$vid
			)
		);
	}
}
