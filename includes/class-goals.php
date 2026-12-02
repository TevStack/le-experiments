<?php
/**
 * Goals recorded on the server, where they can't be faked or blocked:
 * form plugins' successful-submission hooks and WooCommerce orders.
 * The visitor is identified from their LE Experiments cookies, which the
 * browser sends with the form's request.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Goals {

	public static function init() {
		// Elementor Pro forms (and LE Lead Capture, which extends them).
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'form' ), 10, 0 );
		// Contact Form 7.
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'form' ), 10, 0 );
		// Gravity Forms.
		add_action( 'gform_after_submission', array( __CLASS__, 'form' ), 10, 0 );
		// WPForms.
		add_action( 'wpforms_process_complete', array( __CLASS__, 'form' ), 10, 0 );
		// WooCommerce orders, with revenue.
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order' ), 10, 1 );
	}

	public static function form() {
		self::record( 'form', 0 );
	}

	public static function order( $order ) {
		$value = 0;
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order );
		}
		if ( is_object( $order ) && method_exists( $order, 'get_total' ) ) {
			$value = (float) $order->get_total();
		}
		self::record( 'order', $value );
	}

	/** Mark every running experiment with this goal as converted for this visitor. */
	private static function record( $goal, $value ) {
		$vid = le_x_cookie_vid();
		if ( ! $vid ) {
			return;
		}
		foreach ( LE_X_Experiments::running_map() as $id ) {
			$exp = LE_X_Experiments::get( $id );
			if ( ! $exp || $goal !== $exp['goal']['type'] || ! le_x_cookie_combo( $id ) ) {
				continue;
			}
			LE_X_REST::convert( $id, $vid, $goal, $value );
		}
	}
}
