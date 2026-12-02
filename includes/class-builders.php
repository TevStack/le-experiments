<?php
/**
 * Page-builder adapters.
 *
 * The test engine never touches builder data directly. Each adapter knows how
 * to list a page's sections, copy one into an option, swap options in when
 * the page renders, and write a winner back into the page. Elementor ships
 * first; Beaver Builder and Gutenberg plug in here the same way.
 */

defined( 'ABSPATH' ) || exit;

abstract class LE_X_Builder {

	abstract public function id();

	abstract public function label();

	/** Does this post use this builder? */
	abstract public function detects( $post_id );

	/**
	 * Top-level sections of the page, in order.
	 *
	 * @return array[] each array( 'id' => string, 'label' => string, 'type' => string )
	 */
	abstract public function outline( $post_id );

	abstract public function has_element( $post_id, $element_id );

	/** Hash of each top-level section, to spot edits later. */
	abstract public function snapshot( $post_id );

	/**
	 * Make an option. $copy_anchor: copy the anchor section (existing slot),
	 * or start from a blank section (new slot).
	 *
	 * @return int|WP_Error template post id
	 */
	abstract public function create_option( array $exp, array $slot, $idx, $copy_anchor );

	abstract public function edit_url( $template_id );

	/** Hook into rendering. Called once on boot. */
	abstract public function hooks();

	/**
	 * Write an option into the page in place of (existing) or after (new) the anchor.
	 *
	 * @return string|WP_Error id of the section now at the slot's place
	 */
	abstract public function apply( $post_id, array $slot, array $option );

	/**
	 * Compare a stored snapshot with the page now.
	 *
	 * @return array( 'changed' => string[] ids, 'added' => string[], 'removed' => string[] )
	 */
	public function diff( array $old, $post_id ) {
		$new = $this->snapshot( $post_id );
		$out = array( 'changed' => array(), 'added' => array(), 'removed' => array() );
		foreach ( $new as $id => $hash ) {
			if ( ! isset( $old[ $id ] ) ) {
				$out['added'][] = $id;
			} elseif ( $old[ $id ] !== $hash ) {
				$out['changed'][] = $id;
			}
		}
		foreach ( $old as $id => $hash ) {
			if ( ! isset( $new[ $id ] ) ) {
				$out['removed'][] = $id;
			}
		}
		return $out;
	}

	/** Human name for a section id, from the outline. */
	public function section_label( $post_id, $element_id ) {
		foreach ( $this->outline( $post_id ) as $row ) {
			if ( $row['id'] === $element_id ) {
				return $row['label'];
			}
		}
		return $element_id;
	}
}

class LE_X_Builders {

	/** @var LE_X_Builder[] */
	private static $builders = array();

	public static function init() {
		self::register( new LE_X_Builder_Elementor() );
		do_action( 'le_experiments_register_builders' );
		foreach ( self::$builders as $b ) {
			$b->hooks();
		}
	}

	public static function register( LE_X_Builder $builder ) {
		self::$builders[ $builder->id() ] = $builder;
	}

	/** @return LE_X_Builder|null */
	public static function get( $id ) {
		return isset( self::$builders[ $id ] ) ? self::$builders[ $id ] : null;
	}

	public static function detect( $post_id ) {
		foreach ( self::$builders as $id => $b ) {
			if ( $b->detects( $post_id ) ) {
				return $id;
			}
		}
		return '';
	}

	public static function all() {
		return self::$builders;
	}
}
