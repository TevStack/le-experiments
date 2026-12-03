<?php
/**
 * WP admin: menu, screens and form handlers.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Admin {

	const SLUG = 'le-experiments';

	const ACTIONS = array( 'create', 'page', 'slots', 'add_option', 'delete_option', 'options', 'goal', 'start', 'pause', 'end', 'delete', 'apply', 'apply_ready', 'export', 'settings', 'testing_on', 'testing_off' );

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LE_X_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( self::ACTIONS as $a ) {
			add_action( 'admin_post_le_x_' . $a, array( __CLASS__, 'handle' ) );
		}
		add_action( 'admin_notices', array( __CLASS__, 'template_notice' ) );
	}

	public static function url( $view = 'list', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'view' => $view ), $args ), admin_url( 'admin.php' ) );
	}

	public static function action_url( $action, array $args = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'le_x_' . $action ), $args ), admin_url( 'admin-post.php' ) ), 'le_x_action' );
	}

	public static function menu() {
		$ready = 0;
		foreach ( LE_X_Experiments::all() as $exp ) {
			if ( in_array( $exp['status'], array( 'running', 'ended' ), true ) && $exp['started_at'] ) {
				$ready += self::ready_count( $exp );
			}
		}
		$title = __( 'Experiments', 'le-experiments' );
		if ( $ready ) {
			$title .= ' <span class="awaiting-mod">' . (int) $ready . '</span>';
		}
		add_menu_page( __( 'Experiments', 'le-experiments' ), $title, le_x_capability(), self::SLUG, array( __CLASS__, 'render' ), 'dashicons-randomize', 82 );
		add_submenu_page( self::SLUG, __( 'All experiments', 'le-experiments' ), __( 'All experiments', 'le-experiments' ), le_x_capability(), self::SLUG, array( __CLASS__, 'render' ) );
		add_submenu_page( self::SLUG, __( 'New experiment', 'le-experiments' ), __( 'New experiment', 'le-experiments' ), le_x_capability(), self::SLUG . '&view=wizard', '__return_null' );
		add_submenu_page( self::SLUG, __( 'Settings', 'le-experiments' ), __( 'Settings', 'le-experiments' ), le_x_capability(), self::SLUG . '&view=settings', '__return_null' );
	}

	/** Winners ready to apply, cached briefly because the menu runs on every admin page. */
	public static function ready_count( array $exp ) {
		$key = 'le_x_ready_' . $exp['id'];
		$n   = get_transient( $key );
		if ( false === $n ) {
			$report = LE_X_Stats::report( $exp );
			$n      = (int) $report['ready'];
			set_transient( $key, $n, 15 * MINUTE_IN_SECONDS );
		}
		return (int) $n;
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Experiments', 'le-experiments' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'le-x-admin', LE_X_URL . 'assets/css/admin.css', array(), LE_X_VERSION );
		wp_enqueue_script( 'le-x-admin', LE_X_URL . 'assets/js/admin.js', array(), LE_X_VERSION, true );
	}

	/** On an option template's edit screen, say what it is. */
	public static function template_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'elementor_library' !== $screen->post_type || empty( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$owner = LE_X_Experiments::by_template( (int) $_GET['post'] ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $owner ) {
			printf(
				'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'This template is an option in an LE Experiments test. Edits restart that slot’s count while the test runs.', 'le-experiments' ),
				esc_url( self::url( 'results', array( 'id' => (int) $owner['experiment_id'] ) ) ),
				esc_html__( 'Back to the experiment', 'le-experiments' )
			);
		}
	}

	/* -------------------------------------------------------------- render */

	public static function view() {
		$view = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $view, array( 'list', 'results', 'wizard', 'settings' ), true ) ? $view : 'list';
	}

	public static function render() {
		if ( ! current_user_can( le_x_capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'le-experiments' ) );
		}
		$view = self::view();
		echo '<div class="wrap lex-admin">';
		include LE_X_DIR . 'admin/views/header.php';
		include LE_X_DIR . 'admin/views/' . $view . '.php';
		echo '</div>';
	}

	public static function notice( $message, $type = 'success' ) {
		printf( '<div class="lex-notice lex-notice--%1$s" role="status">%2$s</div>', esc_attr( $type ), wp_kses_post( $message ) );
	}

	public static function badge( $state ) {
		$map = array(
			'draft'   => array( __( 'Draft', 'le-experiments' ), 'neutral' ),
			'running' => array( __( 'Running', 'le-experiments' ), 'blue' ),
			'paused'  => array( __( 'Paused', 'le-experiments' ), 'warn' ),
			'ended'   => array( __( 'Ended', 'le-experiments' ), 'neutral' ),
			'winner'  => array( __( 'Winner found', 'le-experiments' ), 'good' ),
			'applied' => array( __( 'Applied', 'le-experiments' ), 'good' ),
			'flat'    => array( __( 'No clear winner', 'le-experiments' ), 'warn' ),
			'ready'   => array( __( 'Running · winner ready', 'le-experiments' ), 'good' ),
		);
		$b = isset( $map[ $state ] ) ? $map[ $state ] : array( ucfirst( $state ), 'neutral' );
		return '<span class="lex-badge lex-badge--' . esc_attr( $b[1] ) . '">' . esc_html( $b[0] ) . '</span>';
	}

	/** Pages built with a supported builder, for the page picker. */
	public static function testable_posts() {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', 'elementor_library' ) ) );
		return get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => 300,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_key'       => '_elementor_edit_mode', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 'builder',              // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	/* -------------------------------------------------------------- handlers */

	public static function handle() {
		if ( ! current_user_can( le_x_capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'le-experiments' ) );
		}
		check_admin_referer( 'le_x_action' );
		$action = isset( $_REQUEST['action'] ) ? substr( sanitize_key( $_REQUEST['action'] ), 5 ) : '';
		$id     = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0;
		$method = 'do_' . $action;
		if ( ! in_array( $action, self::ACTIONS, true ) || ! method_exists( __CLASS__, $method ) ) {
			wp_die( esc_html__( 'Unknown action.', 'le-experiments' ) );
		}
		$result = self::$method( $id );
		if ( $id ) {
			delete_transient( 'le_x_ready_' . $id );
		}
		if ( is_wp_error( $result ) ) {
			$back = wp_get_referer() ? wp_get_referer() : self::url();
			wp_safe_redirect( add_query_arg( 'lex_error', rawurlencode( $result->get_error_message() ), $back ) );
			exit;
		}
		wp_safe_redirect( $result );
		exit;
	}

	private static function post( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default; // phpcs:ignore WordPress.Security
	}

	private static function draft_only( $exp ) {
		if ( ! $exp ) {
			return new WP_Error( 'le_x_missing', __( 'Experiment not found.', 'le-experiments' ) );
		}
		if ( 'draft' !== $exp['status'] ) {
			return new WP_Error( 'le_x_locked', __( 'Slots and options can only be added or removed before the test starts. You can still edit any option’s content.', 'le-experiments' ) );
		}
		return true;
	}

	/** Step 1, new: name and page. */
	private static function do_create() {
		$post_id = (int) self::post( 'post_id', 0 );
		$name    = sanitize_text_field( self::post( 'name' ) );
		if ( ! $post_id || ! get_post( $post_id ) ) {
			return new WP_Error( 'le_x_page', __( 'Pick a page to test.', 'le-experiments' ) );
		}
		if ( ! LE_X_Builders::detect( $post_id ) ) {
			return new WP_Error( 'le_x_builder', __( 'That page isn’t built with a supported page builder yet.', 'le-experiments' ) );
		}
		if ( '' === $name ) {
			/* translators: %s: page title */
			$name = sprintf( __( '%s test', 'le-experiments' ), get_the_title( $post_id ) );
		}
		$id = LE_X_Experiments::create( $name, $post_id );
		LE_X_Experiments::log( $id, 'status', __( 'Experiment created.', 'le-experiments' ) );
		return self::url( 'wizard', array( 'id' => $id, 'step' => 2 ) );
	}

	/** Step 1, existing draft: rename or change page. */
	private static function do_page( $id ) {
		$exp = LE_X_Experiments::get( $id );
		if ( ! $exp ) {
			return new WP_Error( 'le_x_missing', __( 'Experiment not found.', 'le-experiments' ) );
		}
		$fields = array( 'name' => sanitize_text_field( self::post( 'name', $exp['name'] ) ) );
		$post_id = (int) self::post( 'post_id', $exp['post_id'] );
		if ( 'draft' === $exp['status'] && $post_id && $post_id !== $exp['post_id'] ) {
			foreach ( $exp['slots'] as $s ) {
				LE_X_Experiments::delete_slot( $s['id'] );
			}
			$fields['post_id'] = $post_id;
			$fields['builder'] = LE_X_Builders::detect( $post_id );
		}
		LE_X_Experiments::update( $id, $fields );
		return self::url( 'wizard', array( 'id' => $id, 'step' => 2 ) );
	}

	/** Step 2: which sections are slots, and where new slots go. */
	private static function do_slots( $id ) {
		$exp = LE_X_Experiments::get( $id );
		$ok  = self::draft_only( $exp );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$builder = LE_X_Builders::get( $exp['builder'] );
		$outline = $builder ? $builder->outline( $exp['post_id'] ) : array();
		$order   = array( '__top' => 0 );
		$labels  = array();
		foreach ( $outline as $i => $row ) {
			$order[ $row['id'] ]  = $i + 1;
			$labels[ $row['id'] ] = $row['label'];
		}

		$sections = array_map( 'sanitize_text_field', (array) self::post( 'sections', array() ) );
		$gaps     = array_map( 'sanitize_text_field', (array) self::post( 'gaps', array() ) );
		$names    = (array) self::post( 'gap_label', array() );

		$want = array();
		foreach ( $sections as $sid ) {
			if ( isset( $order[ $sid ] ) && '__top' !== $sid ) {
				$want[ 'existing|' . $sid ] = array( 'existing', $sid, $labels[ $sid ], $order[ $sid ] * 2 + 1 );
			}
		}
		foreach ( $gaps as $gid ) {
			if ( isset( $order[ $gid ] ) ) {
				$label = isset( $names[ $gid ] ) ? sanitize_text_field( $names[ $gid ] ) : '';
				if ( '' === $label ) {
					/* translators: %s: section name */
					$label = '__top' === $gid ? __( 'New section at the top', 'le-experiments' ) : sprintf( __( 'New section after %s', 'le-experiments' ), $labels[ $gid ] );
				}
				$want[ 'new|' . $gid ] = array( 'new', $gid, $label, $order[ $gid ] * 2 + 2 );
			}
		}

		// Keep slots that are still wanted (and their options); drop the rest.
		foreach ( $exp['slots'] as $s ) {
			$key = $s['kind'] . '|' . $s['anchor'];
			if ( isset( $want[ $key ] ) ) {
				$upd = array( 'sort' => $want[ $key ][3] );
				if ( 'new' === $s['kind'] ) {
					$upd['label'] = $want[ $key ][2];
				}
				LE_X_Experiments::update_slot( $s['id'], $upd );
				unset( $want[ $key ] );
			} else {
				LE_X_Experiments::delete_slot( $s['id'] );
			}
		}
		foreach ( $want as $w ) {
			$slot_id = LE_X_Experiments::add_slot( $id, $w[2], $w[0], $w[1], $w[3] );
			// Give every new slot its option B straight away, ready to edit.
			$exp  = LE_X_Experiments::get( $id );
			foreach ( $exp['slots'] as $s ) {
				if ( $s['id'] === $slot_id ) {
					self::make_option( $exp, $s );
				}
			}
		}
		return self::url( 'wizard', array( 'id' => $id, 'step' => 3 ) );
	}

	private static function make_option( array $exp, array $slot ) {
		$builder = LE_X_Builders::get( $exp['builder'] );
		$idx     = count( $slot['options'] );
		if ( ! $builder || $idx > 3 ) {
			return new WP_Error( 'le_x_max', __( 'Up to four options per slot.', 'le-experiments' ) );
		}
		$tid = $builder->create_option( $exp, $slot, $idx, 'existing' === $slot['kind'] );
		if ( is_wp_error( $tid ) ) {
			return $tid;
		}
		$label = 'existing' === $slot['kind']
			/* translators: %s: option letter */
			? sprintf( __( 'Copy of original (%s)', 'le-experiments' ), le_x_letter( $idx ) )
			/* translators: %s: option letter */
			: sprintf( __( 'New section %s', 'le-experiments' ), le_x_letter( $idx ) );
		LE_X_Experiments::add_option( $slot['id'], $idx, $label, $tid );
		return true;
	}

	/** Step 3: add an option to a slot. */
	private static function do_add_option( $id ) {
		$exp = LE_X_Experiments::get( $id );
		$ok  = self::draft_only( $exp );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$slot_id = (int) ( isset( $_GET['slot'] ) ? $_GET['slot'] : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( $exp['slots'] as $s ) {
			if ( $s['id'] === $slot_id ) {
				$r = self::make_option( $exp, $s );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
			}
		}
		return self::url( 'wizard', array( 'id' => $id, 'step' => 3 ) );
	}

	private static function do_delete_option( $id ) {
		$exp = LE_X_Experiments::get( $id );
		$ok  = self::draft_only( $exp );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		LE_X_Experiments::delete_option( (int) ( isset( $_GET['option'] ) ? $_GET['option'] : 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		return self::url( 'wizard', array( 'id' => $id, 'step' => 3 ) );
	}

	/** Step 3: option names. */
	private static function do_options( $id ) {
		$exp = LE_X_Experiments::get( $id );
		if ( ! $exp ) {
			return new WP_Error( 'le_x_missing', __( 'Experiment not found.', 'le-experiments' ) );
		}
		$labels = (array) self::post( 'option_label', array() );
		foreach ( $exp['slots'] as $s ) {
			foreach ( $s['options'] as $o ) {
				if ( isset( $labels[ $o['id'] ] ) && '' !== trim( $labels[ $o['id'] ] ) ) {
					LE_X_Experiments::update_option( $o['id'], array( 'label' => sanitize_text_field( $labels[ $o['id'] ] ) ) );
				}
			}
		}
		$next = (int) self::post( 'next_step', 4 );
		return 'draft' === $exp['status'] ? self::url( 'wizard', array( 'id' => $id, 'step' => $next ) ) : self::url( 'results', array( 'id' => $id, 'updated' => 1 ) );
	}

	/** Step 4: goal. */
	private static function do_goal( $id ) {
		$exp = LE_X_Experiments::get( $id );
		if ( ! $exp ) {
			return new WP_Error( 'le_x_missing', __( 'Experiment not found.', 'le-experiments' ) );
		}
		$type = sanitize_key( self::post( 'goal_type', 'form' ) );
		if ( ! in_array( $type, array( 'form', 'tel', 'click', 'page', 'order' ), true ) ) {
			$type = 'form';
		}
		$goal = array(
			'type'     => $type,
			'selector' => sanitize_text_field( self::post( 'goal_selector' ) ),
			'url'      => esc_url_raw( self::post( 'goal_url' ) ),
		);
		if ( 'click' === $type && '' === $goal['selector'] ) {
			return new WP_Error( 'le_x_goal', __( 'Add a CSS selector for the button to count.', 'le-experiments' ) );
		}
		if ( 'page' === $type && '' === $goal['url'] ) {
			return new WP_Error( 'le_x_goal', __( 'Add the address of the page that counts as a conversion.', 'le-experiments' ) );
		}
		if ( 'draft' !== $exp['status'] && $goal['type'] !== $exp['goal']['type'] ) {
			return new WP_Error( 'le_x_goal', __( 'The goal can’t change once a test has started, because earlier conversions were counted against the old one.', 'le-experiments' ) );
		}
		LE_X_Experiments::update( $id, array( 'goal' => $goal ) );
		return self::url( 'wizard', array( 'id' => $id, 'step' => 5 ) );
	}

	private static function do_start( $id ) {
		$r = LE_X_Experiments::start( $id );
		return is_wp_error( $r ) ? $r : self::url( 'results', array( 'id' => $id, 'started' => 1 ) );
	}

	private static function do_pause( $id ) {
		LE_X_Experiments::pause( $id );
		return self::url( 'results', array( 'id' => $id ) );
	}

	private static function do_end( $id ) {
		LE_X_Experiments::end( $id );
		return self::url( 'results', array( 'id' => $id ) );
	}

	private static function do_delete( $id ) {
		LE_X_Experiments::delete( $id );
		return self::url( 'list', array( 'deleted' => 1 ) );
	}

	/** Apply one slot's option (normally its winner). */
	private static function do_apply( $id ) {
		$slot = (int) ( isset( $_GET['slot'] ) ? $_GET['slot'] : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$idx  = (int) ( isset( $_GET['option'] ) ? $_GET['option'] : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$r    = LE_X_Experiments::apply( $slot, $idx );
		return is_wp_error( $r ) ? $r : self::url( 'results', array( 'id' => $id, 'applied' => 1 ) );
	}

	/** Apply every slot that passed its checks. */
	private static function do_apply_ready( $id ) {
		$exp = LE_X_Experiments::get( $id );
		if ( ! $exp ) {
			return new WP_Error( 'le_x_missing', __( 'Experiment not found.', 'le-experiments' ) );
		}
		$report = LE_X_Stats::report( $exp );
		$done   = 0;
		foreach ( $report['slots'] as $s ) {
			if ( 'winner' === $s['state'] ) {
				$r = LE_X_Experiments::apply( $s['slot']['id'], $s['lead'] );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$done++;
			}
		}
		return self::url( 'results', array( 'id' => $id, 'applied' => $done ) );
	}

	/** All visitor rows as CSV. */
	private static function do_export( $id ) {
		global $wpdb;
		$exp = LE_X_Experiments::get( $id );
		if ( ! $exp ) {
			return new WP_Error( 'le_x_missing', __( 'Experiment not found.', 'le-experiments' ) );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT combo, first_seen, device, source, is_return, views, engaged, scrolled, form_started, tel, converted_at, goal, value FROM ' . LE_X_DB::table( 'visitors' ) . ' WHERE experiment_id = %d ORDER BY first_seen', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=le-experiment-' . (int) $id . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out   = fopen( 'php://output', 'w' );
		$heads = array( 'combination' );
		foreach ( $exp['slots'] as $s ) {
			$heads[] = $s['label'];
		}
		fputcsv( $out, array_merge( $heads, array( 'first_seen_utc', 'device', 'source', 'returning', 'page_views', 'engaged_seconds', 'scrolled_75', 'started_form', 'tapped_phone', 'converted_at_utc', 'goal', 'value' ) ) );
		foreach ( $rows as $r ) {
			$letters = array_map( 'le_x_letter', le_x_combo_parts( $r['combo'] ) );
			fputcsv( $out, array_merge( array( $r['combo'] ), $letters, array_slice( array_values( $r ), 1 ) ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Testing mode for 24 hours, for staging sites where wp-config.php can't be edited. */
	private static function do_testing_on() {
		if ( empty( $_POST['confirm_staging'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return new WP_Error( 'le_x_confirm', __( 'Tick the box to confirm this is a staging or test site first.', 'le-experiments' ) );
		}
		LE_X_Testing::switch_on();
		return self::url( 'settings', array( 'testing' => 1 ) ) . '#lex-testing';
	}

	private static function do_testing_off() {
		LE_X_Testing::switch_off();
		return self::url( 'settings', array( 'updated' => 1 ) ) . '#lex-testing';
	}

	private static function do_settings() {
		$in       = (array) self::post( 'le_x', array() );
		$defaults = le_x_defaults();
		$clean    = array();
		foreach ( $defaults as $section => $values ) {
			foreach ( $values as $key => $default ) {
				$raw = isset( $in[ $section ][ $key ] ) ? $in[ $section ][ $key ] : null;
				if ( is_int( $default ) ) {
					$clean[ $section ][ $key ] = null === $raw ? 0 : absint( $raw );
				} else {
					$clean[ $section ][ $key ] = null === $raw ? $default : sanitize_textarea_field( $raw );
				}
			}
		}
		$clean['consent']['mode']          = in_array( $clean['consent']['mode'], array( 'le_consent', 'exempt' ), true ) ? $clean['consent']['mode'] : 'le_consent';
		$clean['consent']['after_consent'] = in_array( $clean['consent']['after_consent'], array( 'reload', 'next' ), true ) ? $clean['consent']['after_consent'] : 'reload';
		$clean['winner']['min_days']        = max( 7, $clean['winner']['min_days'] );
		$clean['winner']['min_conversions'] = max( 10, $clean['winner']['min_conversions'] );
		$clean['winner']['chance']          = min( 99, max( 80, $clean['winner']['chance'] ) );
		$clean['winner']['max_days']        = max( $clean['winner']['min_days'], $clean['winner']['max_days'] );
		update_option( LE_X_OPTION, $clean );
		foreach ( LE_X_Experiments::all() as $exp ) {
			delete_transient( 'le_x_ready_' . $exp['id'] );
		}
		return self::url( 'settings', array( 'updated' => 1 ) );
	}
}
