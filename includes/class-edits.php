<?php
/**
 * Edits during a test.
 *
 * The page stays one page, so edits outside the slots reach every
 * combination automatically. This class records them on the test timeline,
 * and restarts a slot's count when one of its options changes (including
 * the original section itself), because the old numbers no longer describe
 * what visitors see.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Edits {

	const SEO_KEYS = array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', 'rank_math_title', 'rank_math_description', '_aioseo_title', '_aioseo_description' );

	private static $paused = false;

	public static function pause() {
		self::$paused = true;
	}

	public static function resume() {
		self::$paused = false;
	}

	public static function init() {
		add_action( 'elementor/document/after_save', array( __CLASS__, 'elementor_saved' ), 20, 1 );
		add_action( 'post_updated', array( __CLASS__, 'post_updated' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'meta_updated' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'meta_updated' ), 10, 3 );
	}

	/**
	 * An Elementor save: either an option template or a page under test.
	 *
	 * @param object $document Elementor document.
	 */
	public static function elementor_saved( $document ) {
		if ( self::$paused || ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return;
		}
		// Autosaves and revisions aren't live, so they change nothing visitors see.
		if ( method_exists( $document, 'get_post' ) ) {
			$saved = $document->get_post();
			if ( $saved && ( wp_is_post_revision( $saved->ID ) || wp_is_post_autosave( $saved->ID ) ) ) {
				return;
			}
		}
		$post_id = (int) $document->get_main_id();

		// 1. An option template. Only a real change to its content counts.
		$owner = LE_X_Experiments::by_template( $post_id );
		if ( $owner ) {
			$hash = md5( (string) get_post_meta( $post_id, '_elementor_data', true ) );
			if ( get_post_meta( $post_id, '_le_x_hash', true ) === $hash ) {
				return;
			}
			update_post_meta( $post_id, '_le_x_hash', $hash );
			$exp = LE_X_Experiments::get( (int) $owner['experiment_id'] );
			if ( $exp && in_array( $exp['status'], array( 'running', 'paused' ), true ) ) {
				$slot = self::slot( $exp, (int) $owner['slot_id'] );
				if ( $slot && 'testing' === $slot['status'] ) {
					self::option_changed( $exp, $slot, (int) $owner['idx'] );
				}
			}
			return;
		}

		// 2. A page with an open experiment.
		foreach ( LE_X_Experiments::open_for_post( $post_id ) as $exp ) {
			self::page_changed( $exp );
		}
	}

	private static function slot( array $exp, $slot_id ) {
		foreach ( $exp['slots'] as $s ) {
			if ( (int) $s['id'] === (int) $slot_id ) {
				return $s;
			}
		}
		return null;
	}

	private static function option_changed( array $exp, array $slot, $idx ) {
		if ( le_x_get( 'edits', 'restart_on_option_edit' ) ) {
			LE_X_Experiments::restart_slot(
				$slot['id'],
				/* translators: 1: option letter, 2: slot */
				sprintf( __( 'Option %1$s of %2$s was edited, so this slot’s count restarted. Other slots kept counting.', 'le-experiments' ), le_x_letter( $idx ), $slot['label'] )
			);
		} else {
			/* translators: 1: option letter, 2: slot */
			LE_X_Experiments::log( $exp['id'], 'option', sprintf( __( 'Option %1$s of %2$s was edited. Counting carried on (restarts are switched off in settings).', 'le-experiments' ), le_x_letter( $idx ), $slot['label'] ), $slot['id'] );
		}
	}

	private static function page_changed( array $exp ) {
		$builder = LE_X_Builders::get( $exp['builder'] );
		if ( ! $builder ) {
			return;
		}
		$diff = $builder->diff( (array) $exp['snapshot'], $exp['post_id'] );
		if ( ! $diff['changed'] && ! $diff['added'] && ! $diff['removed'] ) {
			return;
		}

		$anchors = array();
		foreach ( $exp['slots'] as $s ) {
			if ( 'testing' === $s['status'] ) {
				$anchors[ $s['anchor'] ][] = $s;
			}
		}

		$names = array();
		foreach ( $diff['changed'] as $id ) {
			$tested = false;
			foreach ( isset( $anchors[ $id ] ) ? $anchors[ $id ] : array() as $s ) {
				if ( 'existing' === $s['kind'] ) {
					// The original section is option A of this slot.
					self::option_changed( $exp, $s, 0 );
					$tested = true;
				}
			}
			if ( ! $tested ) {
				$names[] = $builder->section_label( $exp['post_id'], $id );
			}
		}
		foreach ( $diff['added'] as $id ) {
			/* translators: %s: section name */
			$names[] = sprintf( __( '%s (new)', 'le-experiments' ), $builder->section_label( $exp['post_id'], $id ) );
		}
		if ( $diff['removed'] ) {
			/* translators: %d: number of sections */
			$names[] = sprintf( _n( '%d section removed', '%d sections removed', count( $diff['removed'] ), 'le-experiments' ), count( $diff['removed'] ) );
		}
		if ( $names ) {
			LE_X_Experiments::log(
				$exp['id'],
				'page',
				/* translators: 1: section names, 2: combinations */
				sprintf( __( 'Edited %1$s. Applied to all %2$d combinations.', 'le-experiments' ), implode( ', ', $names ), LE_X_Experiments::combo_count( $exp ) )
			);
		}
		foreach ( $diff['removed'] as $id ) {
			if ( isset( $anchors[ $id ] ) ) {
				foreach ( $anchors[ $id ] as $s ) {
					/* translators: %s: slot */
					LE_X_Experiments::log( $exp['id'], 'warn', sprintf( __( 'The section %s is anchored to was removed. That slot shows its original until the section is restored or the slot is ended.', 'le-experiments' ), $s['label'] ), $s['id'] );
				}
			}
		}

		LE_X_Experiments::update( $exp['id'], array( 'snapshot' => $builder->snapshot( $exp['post_id'] ) ) );
	}

	/** Title, slug or excerpt changes made outside the builder. */
	public static function post_updated( $post_id, $after, $before ) {
		if ( self::$paused || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$changes = array();
		if ( $after->post_title !== $before->post_title ) {
			$changes[] = __( 'page title', 'le-experiments' );
		}
		if ( $after->post_name !== $before->post_name ) {
			$changes[] = __( 'URL slug', 'le-experiments' );
		}
		if ( $after->post_excerpt !== $before->post_excerpt ) {
			$changes[] = __( 'excerpt', 'le-experiments' );
		}
		if ( ! $changes ) {
			return;
		}
		foreach ( LE_X_Experiments::open_for_post( $post_id ) as $exp ) {
			/* translators: %s: what changed */
			self::log_once( $exp, 'meta', sprintf( __( 'Changed the %s. Applies to every combination.', 'le-experiments' ), implode( ', ', $changes ) ) );
		}
	}

	/** SEO title and description from Yoast, Rank Math or AIOSEO. */
	public static function meta_updated( $meta_id, $post_id, $key ) {
		if ( self::$paused || ! in_array( $key, self::SEO_KEYS, true ) ) {
			return;
		}
		foreach ( LE_X_Experiments::open_for_post( $post_id ) as $exp ) {
			self::log_once( $exp, 'seo', __( 'Changed the SEO title or meta description. Applies to every combination.', 'le-experiments' ) );
		}
	}

	/** One entry per kind per experiment every ten minutes, so a busy save isn't logged five times. */
	private static function log_once( array $exp, $kind, $message ) {
		$key = 'le_x_edit_' . $exp['id'] . '_' . $kind;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );
		LE_X_Experiments::log( $exp['id'], 'page', $message );
	}
}
