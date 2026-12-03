<?php
/**
 * Elementor adapter.
 *
 * Options are Elementor templates (elementor_library posts), so they're edited
 * in the normal Elementor editor. At render time the page's element tree is
 * filtered: an existing slot's section is swapped for the visitor's option,
 * a new slot's option is inserted after its anchor section. Winners are
 * written back through Elementor's document API, which saves a revision and
 * regenerates the page CSS.
 */

defined( 'ABSPATH' ) || exit;

class LE_X_Builder_Elementor extends LE_X_Builder {

	public function id() {
		return 'elementor';
	}

	public function label() {
		return 'Elementor';
	}

	public function detects( $post_id ) {
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/* ------------------------------------------------------------- data */

	private function elementor() {
		return class_exists( '\Elementor\Plugin' ) ? \Elementor\Plugin::$instance : null;
	}

	/** Element tree of a post or template. */
	public function data( $post_id ) {
		$plugin = $this->elementor();
		if ( $plugin && isset( $plugin->documents ) ) {
			$doc = $plugin->documents->get( $post_id );
			if ( $doc ) {
				$data = $doc->get_elements_data();
				return is_array( $data ) ? $data : array();
			}
		}
		$raw  = get_post_meta( $post_id, '_elementor_data', true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $data ) ? $data : array();
	}

	public function outline( $post_id ) {
		$out = array();
		foreach ( $this->data( $post_id ) as $i => $el ) {
			if ( empty( $el['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'    => (string) $el['id'],
				'label' => $this->element_label( $el, $i ),
				'type'  => isset( $el['elType'] ) ? $el['elType'] : 'section',
			);
		}
		return $out;
	}

	/** Navigator name, else first heading, else first text, else a fallback. */
	private function element_label( array $el, $i ) {
		if ( ! empty( $el['settings']['_title'] ) ) {
			return wp_strip_all_tags( $el['settings']['_title'] );
		}
		$heading = $this->find_text( $el, array( 'heading' => 'title', 'animated-headline' => 'before_text', 'call-to-action' => 'title' ) );
		if ( $heading ) {
			return $heading;
		}
		$text = $this->find_text( $el, array( 'text-editor' => 'editor', 'button' => 'text', 'form' => 'form_name', 'image' => '' ) );
		if ( $text ) {
			return $text;
		}
		/* translators: %d: position on the page */
		return sprintf( __( 'Section %d', 'le-experiments' ), $i + 1 );
	}

	private function find_text( array $el, array $widgets ) {
		if ( isset( $el['widgetType'] ) && array_key_exists( $el['widgetType'], $widgets ) ) {
			$key = $widgets[ $el['widgetType'] ];
			if ( '' === $key ) {
				return __( 'Image', 'le-experiments' );
			}
			if ( ! empty( $el['settings'][ $key ] ) ) {
				$t = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $el['settings'][ $key ] ) ) );
				if ( '' !== $t ) {
					return wp_trim_words( $t, 8, '…' );
				}
			}
		}
		if ( ! empty( $el['elements'] ) ) {
			foreach ( $el['elements'] as $child ) {
				$found = $this->find_text( $child, $widgets );
				if ( $found ) {
					return $found;
				}
			}
		}
		return '';
	}

	public function has_element( $post_id, $element_id ) {
		return null !== $this->find_path( $this->data( $post_id ), $element_id );
	}

	public function snapshot( $post_id ) {
		$out = array();
		foreach ( $this->data( $post_id ) as $el ) {
			if ( ! empty( $el['id'] ) ) {
				$out[ (string) $el['id'] ] = md5( wp_json_encode( $el ) );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------- tree helpers */

	/** Path of keys to an element anywhere in the tree, or null. */
	private function find_path( array $elements, $id, array $path = array() ) {
		foreach ( $elements as $i => $el ) {
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $id ) {
				return array_merge( $path, array( $i ) );
			}
			if ( ! empty( $el['elements'] ) ) {
				$found = $this->find_path( $el['elements'], $id, array_merge( $path, array( $i, 'elements' ) ) );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Replace (or insert after) the element at $id with $new elements.
	 */
	private function splice( array $elements, $id, array $new, $replace ) {
		if ( '__top' === $id ) {
			return array_merge( $new, $elements );
		}
		$path = $this->find_path( $elements, $id );
		if ( null === $path ) {
			return $elements;
		}
		$index  = array_pop( $path );
		$parent = &$elements;
		foreach ( $path as $key ) {
			$parent = &$parent[ $key ];
		}
		array_splice( $parent, $replace ? $index : $index + 1, $replace ? 1 : 0, $new );
		unset( $parent );
		return $elements;
	}

	/** Fresh ids throughout, so copies never clash with the page. */
	private function reid( array $elements ) {
		foreach ( $elements as $i => $el ) {
			$elements[ $i ]['id'] = $this->new_id();
			if ( ! empty( $el['elements'] ) ) {
				$elements[ $i ]['elements'] = $this->reid( $el['elements'] );
			}
		}
		return $elements;
	}

	private function new_id() {
		if ( class_exists( '\Elementor\Utils' ) && method_exists( '\Elementor\Utils', 'generate_random_string' ) ) {
			return \Elementor\Utils::generate_random_string();
		}
		return substr( md5( wp_generate_uuid4() ), 0, 7 );
	}

	/* ------------------------------------------------------------- options */

	public function create_option( array $exp, array $slot, $idx, $copy_anchor ) {
		$page = $this->data( $exp['post_id'] );

		if ( $copy_anchor ) {
			$path = $this->find_path( $page, $slot['anchor'] );
			if ( null === $path ) {
				return new WP_Error( 'le_x_anchor', __( 'That section is no longer on the page.', 'le-experiments' ) );
			}
			$el = $page;
			foreach ( $path as $key ) {
				$el = $el[ $key ];
			}
			$elements = $this->reid( array( $el ) );
		} else {
			$elements = $this->blank( $page );
		}

		$type = ( isset( $elements[0]['elType'] ) && 'container' === $elements[0]['elType'] ) ? 'container' : 'section';
		$plugin = $this->elementor();
		if ( 'container' === $type && $plugin && isset( $plugin->documents ) && ! $plugin->documents->get_document_type( 'container', false ) ) {
			$type = 'section';
		}

		$title = sprintf(
			/* translators: 1: experiment id, 2: slot, 3: option letter */
			__( 'LE Experiment #%1$d · %2$s · Option %3$s', 'le-experiments' ),
			$exp['id'],
			$slot['label'],
			le_x_letter( $idx )
		);

		$tid = wp_insert_post(
			array(
				'post_type'   => 'elementor_library',
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);
		if ( is_wp_error( $tid ) ) {
			return $tid;
		}

		update_post_meta( $tid, '_elementor_edit_mode', 'builder' );
		update_post_meta( $tid, '_elementor_template_type', $type );
		update_post_meta( $tid, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		update_post_meta( $tid, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' );
		update_post_meta( $tid, '_le_x_template', (int) $exp['id'] );
		update_post_meta( $tid, '_le_x_hash', md5( (string) get_post_meta( $tid, '_elementor_data', true ) ) );
		wp_set_object_terms( $tid, $type, 'elementor_library_type' );

		// Page settings like custom CSS classes on the body don't apply to a
		// template; the section's own styling comes across with it.
		return (int) $tid;
	}

	/** A starter section for a new slot, matching the page's layout system. */
	private function blank( array $page ) {
		$heading = array(
			'id'         => $this->new_id(),
			'elType'     => 'widget',
			'widgetType' => 'heading',
			'settings'   => array( 'title' => __( 'New section: edit me', 'le-experiments' ) ),
			'elements'   => array(),
		);
		$uses_containers = ! $page || ( isset( $page[0]['elType'] ) && 'container' === $page[0]['elType'] );
		if ( $uses_containers ) {
			return array(
				array(
					'id'       => $this->new_id(),
					'elType'   => 'container',
					'settings' => array(),
					'elements' => array( $heading ),
					'isInner'  => false,
				),
			);
		}
		return array(
			array(
				'id'       => $this->new_id(),
				'elType'   => 'section',
				'settings' => array(),
				'elements' => array(
					array(
						'id'       => $this->new_id(),
						'elType'   => 'column',
						'settings' => array( '_column_size' => 100 ),
						'elements' => array( $heading ),
					),
				),
			),
		);
	}

	public function edit_url( $template_id ) {
		$plugin = $this->elementor();
		if ( $plugin && isset( $plugin->documents ) ) {
			$doc = $plugin->documents->get( $template_id );
			if ( $doc && method_exists( $doc, 'get_edit_url' ) ) {
				return $doc->get_edit_url();
			}
		}
		return admin_url( 'post.php?post=' . (int) $template_id . '&action=elementor' );
	}

	/* ------------------------------------------------------------- rendering */

	public function hooks() {
		add_filter( 'elementor/frontend/builder_content_data', array( $this, 'filter_content' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );

		// Element Caching (on by default for containers in recent Elementor)
		// stores a page's rendered HTML and serves it again without looking
		// at the element data, so a swapped-in option would never show.
		// Combination URLs render without it. The clean URL keeps it.
		if ( LE_X_Frontend::lex_requested() ) {
			add_filter( 'pre_option_elementor_element_cache_ttl', array( $this, 'no_element_cache' ) );
			add_filter( 'pre_option_elementor_experiment-e_element_cache', array( $this, 'no_element_cache_feature' ) );
		}
	}

	public function no_element_cache() {
		LE_X_Frontend::trace( 'element_cache', 'off for this request' );
		return 'disable';
	}

	public function no_element_cache_feature() {
		return 'inactive';
	}

	/**
	 * Option templates the current request needs: slot => template id.
	 *
	 * @return array( 'exp' => array, 'items' => array of array( slot, option ) )
	 */
	private function plan( $post_id ) {
		static $plans = array();
		if ( isset( $plans[ $post_id ] ) ) {
			return $plans[ $post_id ];
		}
		$plans[ $post_id ] = null;

		$assign = LE_X_Frontend::assignment_for( $post_id );
		if ( ! $assign ) {
			return null;
		}
		$exp   = $assign['exp'];
		$parts = le_x_combo_parts( $assign['combo'] );
		$items = array();
		foreach ( $exp['slots'] as $i => $slot ) {
			if ( 'testing' !== $slot['status'] || empty( $parts[ $i ] ) ) {
				continue;
			}
			$opt = LE_X_Experiments::option_template( $slot, $parts[ $i ] );
			if ( $opt && $opt['template_id'] && 'publish' === get_post_status( $opt['template_id'] ) ) {
				$items[] = array( 'slot' => $slot, 'option' => $opt );
			}
		}
		$plans[ $post_id ] = array( 'exp' => $exp, 'items' => $items );
		return $plans[ $post_id ];
	}

	public function filter_content( $data, $post_id ) {
		if ( ! is_array( $data ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $data;
		}
		$plan = $this->plan( $post_id );
		if ( ! $plan || ! $plan['items'] ) {
			LE_X_Frontend::trace( 'render', array( 'post' => (int) $post_id, 'swapped' => 0, 'why' => $plan ? 'combination shows the original everywhere' : 'no combination for this post' ) );
			return $data;
		}
		$done = array();
		foreach ( $plan['items'] as $item ) {
			$tid      = (int) $item['option']['template_id'];
			$elements = $this->data( $tid );
			$anchor   = $item['slot']['anchor'];
			if ( ! $elements ) {
				$done[] = array( 'slot' => $item['slot']['label'], 'template' => $tid, 'result' => 'option template is empty' );
				continue;
			}
			if ( '__top' !== $anchor && null === $this->find_path( $data, $anchor ) ) {
				$done[] = array( 'slot' => $item['slot']['label'], 'template' => $tid, 'result' => 'section ' . $anchor . ' not found on the page' );
				continue;
			}
			$data   = $this->splice( $data, $anchor, $elements, 'existing' === $item['slot']['kind'] );
			$done[] = array( 'slot' => $item['slot']['label'], 'template' => $tid, 'result' => 'swapped' );
		}
		LE_X_Frontend::trace( 'render', array( 'post' => (int) $post_id, 'swaps' => $done ) );
		return $data;
	}

	/** Each option template has its own generated CSS file. */
	public function enqueue() {
		if ( ! is_singular() || ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			return;
		}
		$plan = $this->plan( get_queried_object_id() );
		if ( ! $plan ) {
			return;
		}
		foreach ( $plan['items'] as $item ) {
			$css = \Elementor\Core\Files\CSS\Post::create( $item['option']['template_id'] );
			$css->enqueue();
		}
	}

	/* ------------------------------------------------------------- applying */

	public function apply( $post_id, array $slot, array $option ) {
		$elements = $this->reid( $this->data( $option['template_id'] ) );
		if ( ! $elements ) {
			return new WP_Error( 'le_x_empty', __( 'That option is empty, so there is nothing to apply.', 'le-experiments' ) );
		}
		$data = $this->data( $post_id );
		if ( '__top' !== $slot['anchor'] && null === $this->find_path( $data, $slot['anchor'] ) ) {
			return new WP_Error( 'le_x_anchor', __( 'The section this slot points at is no longer on the page.', 'le-experiments' ) );
		}
		$data = $this->splice( $data, $slot['anchor'], $elements, 'existing' === $slot['kind'] );

		// A revision first, so the change can be rolled back from Elementor.
		wp_save_post_revision( $post_id );

		$plugin = $this->elementor();
		$doc    = ( $plugin && isset( $plugin->documents ) ) ? $plugin->documents->get( $post_id ) : null;
		if ( $doc ) {
			$doc->save( array( 'elements' => $data ) );
		} else {
			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
			delete_post_meta( $post_id, '_elementor_css' );
		}

		return 'existing' === $slot['kind'] ? (string) $elements[0]['id'] : $slot['anchor'];
	}
}
