<?php
/**
 * Snippet data model and conditional evaluation for ScriptForge.
 *
 * @package ScriptForge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Represents one ScriptForge snippet stored as a WordPress post.
 */
class ScriptForge_Snippet {

	/** @var WP_Post|null */
	private $post;

	/** @var array<string,mixed> */
	private $data = array();

	/**
	 * @param int|WP_Post|array<string,mixed> $source Existing snippet or unsaved data.
	 */
	public function __construct( $source = 0 ) {
		if ( is_numeric( $source ) && absint( $source ) ) {
			$post = get_post( absint( $source ) );
			if ( $post && 'scriptforge_snippet' === $post->post_type ) {
				$this->post = $post;
			}
		} elseif ( $source instanceof WP_Post && 'scriptforge_snippet' === $source->post_type ) {
			$this->post = $source;
		} elseif ( is_array( $source ) ) {
			$this->data = $source;
			if ( ! empty( $source['id'] ) ) {
				$post = get_post( absint( $source['id'] ) );
				if ( $post && 'scriptforge_snippet' === $post->post_type ) {
					$this->post = $post;
				}
			}
		}
	}

	/** @return bool */
	public function is_valid() {
		return $this->post instanceof WP_Post || ! empty( $this->data );
	}

	/** @return int */
	public function get_id() {
		return $this->post ? absint( $this->post->ID ) : ( isset( $this->data['id'] ) ? absint( $this->data['id'] ) : 0 );
	}

	/** @return string */
	public function get_title() {
		if ( isset( $this->data['title'] ) ) {
			return $this->data['title'];
		}
		return $this->post ? $this->post->post_title : '';
	}

	/** @return string */
	public function get_code() {
		if ( array_key_exists( 'code', $this->data ) ) {
			return $this->data['code'];
		}
		return $this->post ? $this->post->post_content : '';
	}

	/** @return bool */
	public function is_active() {
		if ( isset( $this->data['active'] ) ) {
			return (bool) $this->data['active'];
		}
		return $this->post && 'publish' === $this->post->post_status;
	}

	/** @return string */
	public function get_type() {
		if ( ! empty( $this->data['type'] ) ) {
			return $this->data['type'];
		}
		return $this->term_slug( 'scriptforge_type', 'html' );
	}

	/** @return string */
	public function get_location() {
		if ( ! empty( $this->data['location'] ) ) {
			return $this->data['location'];
		}
		return $this->term_slug( 'scriptforge_location', '' );
	}

	/**
	 * @return array<int,string>
	 */
	public function get_tags() {
		if ( isset( $this->data['tags'] ) && is_array( $this->data['tags'] ) ) {
			return $this->data['tags'];
		}
		$terms = $this->post ? wp_get_post_terms( $this->post->ID, 'scriptforge_tag', array( 'fields' => 'names' ) ) : array();
		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * @param string $key Meta key without the ScriptForge prefix.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_meta( $key, $default = null ) {
		if ( isset( $this->data[ $key ] ) ) {
			return $this->data[ $key ];
		}
		if ( ! $this->post ) {
			return $default;
		}
		$value = get_post_meta( $this->post->ID, '_scriptforge_' . $key, true );
		return '' === $value || null === $value ? $default : $value;
	}

	/** @return int */
	public function get_priority() {
		return intval( $this->get_meta( 'priority', 10 ) );
	}

	/**
	 * Stores the instance’s current data under ScriptForge-owned keys.
	 *
	 * @return int|WP_Error
	 */
	public function save() {
		$data = $this->sanitize_data( $this->data );
		$post_data = array(
			'post_type'    => 'scriptforge_snippet',
			'post_title'   => empty( $data['title'] ) ? __( 'Untitled Snippet', 'scriptforge-snippets' ) : $data['title'],
			'post_content' => $data['code'],
			'post_status'  => ! empty( $data['active'] ) ? 'publish' : 'draft',
		);
		if ( $this->post ) {
			$post_data['ID'] = $this->post->ID;
			$id = wp_update_post( wp_slash( $post_data ), true );
		} else {
			$id = wp_insert_post( wp_slash( $post_data ), true );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		wp_set_post_terms( $id, $data['type'], 'scriptforge_type', false );
		if ( ! empty( $data['auto_insert'] ) && ! empty( $data['location'] ) ) {
			wp_set_post_terms( $id, $data['location'], 'scriptforge_location', false );
		} else {
			wp_set_post_terms( $id, array(), 'scriptforge_location', false );
		}
		wp_set_post_terms( $id, $data['tags'], 'scriptforge_tag', false );

		$meta_keys = array(
			'auto_insert', 'insert_number', 'conditions_enabled', 'conditions', 'priority', 'note',
			'custom_shortcode', 'shortcode_attributes', 'device_type', 'schedule', 'load_as_file',
			'compress_output', 'generator', 'generator_data', 'location_extra', 'template_source',
		);
		foreach ( $meta_keys as $key ) {
			if ( array_key_exists( $key, $data ) && '' !== $data[ $key ] && array() !== $data[ $key ] ) {
				update_post_meta( $id, '_scriptforge_' . $key, $data[ $key ] );
			} else {
				delete_post_meta( $id, '_scriptforge_' . $key );
			}
		}
		$this->post = get_post( $id );
		$this->data = $data;
		return $id;
	}

	/**
	 * @param array<string,mixed> $data Data from the administration editor.
	 * @return array<string,mixed>
	 */
	private function sanitize_data( $data ) {
		$types = array( 'html', 'text', 'css', 'js', 'php', 'universal' );
		$type = isset( $data['type'] ) && in_array( $data['type'], $types, true ) ? $data['type'] : 'html';
		$code = isset( $data['code'] ) ? $data['code'] : '';
		if ( 'php' === $type ) {
			$code = preg_replace( '/^\s*<\?(php)?/i', '', $code );
			$code = preg_replace( '/\?>\s*$/', '', $code );
		}
		if ( 'js' === $type ) {
			$code = preg_replace( '/^\s*<script[^>]*>/i', '', $code );
			$code = preg_replace( '/<\/script>\s*$/i', '', $code );
		}
		$data['type'] = $type;
		$data['code'] = $code;
		$data['title'] = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '';
		$data['active'] = ! empty( $data['active'] );
		$data['auto_insert'] = ! empty( $data['auto_insert'] );
		$data['location'] = isset( $data['location'] ) ? sanitize_key( $data['location'] ) : '';
		$data['insert_number'] = isset( $data['insert_number'] ) ? max( 1, absint( $data['insert_number'] ) ) : 1;
		$data['priority'] = isset( $data['priority'] ) ? intval( $data['priority'] ) : 10;
		$data['tags'] = isset( $data['tags'] ) && is_array( $data['tags'] ) ? array_filter( array_map( 'sanitize_text_field', $data['tags'] ) ) : array();
		$data['note'] = isset( $data['note'] ) ? wp_kses_post( $data['note'] ) : '';
		$data['custom_shortcode'] = isset( $data['custom_shortcode'] ) ? sanitize_key( $data['custom_shortcode'] ) : '';
		$data['shortcode_attributes'] = isset( $data['shortcode_attributes'] ) && is_array( $data['shortcode_attributes'] ) ? array_unique( array_filter( array_map( 'sanitize_key', $data['shortcode_attributes'] ) ) ) : array();
		$data['conditions_enabled'] = ! empty( $data['conditions_enabled'] );
		$data['conditions'] = isset( $data['conditions'] ) && is_array( $data['conditions'] ) ? $data['conditions'] : array();
		$data['device_type'] = isset( $data['device_type'] ) && in_array( $data['device_type'], array( 'any', 'desktop', 'mobile' ), true ) ? $data['device_type'] : 'any';
		$data['schedule'] = isset( $data['schedule'] ) && is_array( $data['schedule'] ) ? $data['schedule'] : array();
		$data['load_as_file'] = ! empty( $data['load_as_file'] );
		$data['compress_output'] = ! empty( $data['compress_output'] );
		return $data;
	}

	/**
	 * @param string $taxonomy Taxonomy.
	 * @param string $default Default slug.
	 * @return string
	 */
	private function term_slug( $taxonomy, $default ) {
		if ( ! $this->post ) {
			return $default;
		}
		$terms = wp_get_post_terms( $this->post->ID, $taxonomy );
		return ! is_wp_error( $terms ) && ! empty( $terms[0]->slug ) ? $terms[0]->slug : $default;
	}

	/**
	 * @return bool
	 */
	public function should_run() {
		if ( ! $this->is_active() || ! $this->matches_device() || ! $this->matches_schedule() ) {
			return false;
		}
		if ( ! $this->get_meta( 'conditions_enabled', false ) ) {
			return true;
		}
		$conditions = $this->get_meta( 'conditions', array() );
		if ( empty( $conditions['groups'] ) || ! is_array( $conditions['groups'] ) ) {
			return true;
		}
		$matches = false;
		foreach ( $conditions['groups'] as $group ) {
			if ( ! is_array( $group ) || empty( $group ) ) {
				continue;
			}
			$group_matches = true;
			foreach ( $group as $rule ) {
				if ( ! $this->evaluate_rule( $rule ) ) {
					$group_matches = false;
					break;
				}
			}
			if ( $group_matches ) {
				$matches = true;
				break;
			}
		}
		return isset( $conditions['show'] ) && 'hide' === $conditions['show'] ? ! $matches : $matches;
	}

	/**
	 * @return bool
	 */
	private function matches_device() {
		$type = $this->get_meta( 'device_type', 'any' );
		if ( 'any' === $type || empty( $type ) ) {
			return true;
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( $_SERVER['HTTP_USER_AGENT'] ) : '';
		$is_mobile = (bool) preg_match( '/android|avantgo|blackberry|iemobile|ipad|iphone|ipod|mobile|opera mini|webos|windows phone/', $agent );
		return ( 'mobile' === $type && $is_mobile ) || ( 'desktop' === $type && ! $is_mobile );
	}

	/**
	 * @return bool
	 */
	private function matches_schedule() {
		$schedule = $this->get_meta( 'schedule', array() );
		if ( ! is_array( $schedule ) || empty( $schedule ) ) {
			return true;
		}
		$now = current_time( 'timestamp' );
		$start = ! empty( $schedule['start'] ) ? strtotime( $schedule['start'] ) : false;
		$end = ! empty( $schedule['end'] ) ? strtotime( $schedule['end'] ) : false;
		return ( ! $start || $now >= $start ) && ( ! $end || $now <= $end );
	}

	/**
	 * @param array<string,mixed> $rule Rule definition.
	 * @return bool
	 */
	private function evaluate_rule( $rule ) {
		if ( empty( $rule['option'] ) ) {
			return false;
		}
		$option = sanitize_key( $rule['option'] );
		$relation = isset( $rule['relation'] ) ? sanitize_key( $rule['relation'] ) : 'is';
		$value = isset( $rule['value'] ) ? $rule['value'] : '';
		$current = null;
		switch ( $option ) {
			case 'logged_in':
				$current = is_user_logged_in() ? '1' : '0';
				break;
			case 'user_role':
				$current = is_user_logged_in() ? wp_get_current_user()->roles : array();
				break;
			case 'page_type':
				$current = $this->current_page_types();
				break;
			case 'post_type':
				$current = get_post_type( get_queried_object_id() );
				break;
			case 'post_id':
				$current = (string) get_queried_object_id();
				break;
			case 'page_template':
				$current = get_page_template_slug( get_queried_object_id() );
				break;
			case 'post_author':
				$current = (string) get_post_field( 'post_author', get_queried_object_id() );
				break;
			case 'post_meta':
				$key = isset( $rule['meta_key'] ) ? sanitize_key( $rule['meta_key'] ) : '';
				$current = $key ? get_post_meta( get_queried_object_id(), $key, true ) : '';
				break;
			case 'user_meta':
				$key = isset( $rule['meta_key'] ) ? sanitize_key( $rule['meta_key'] ) : '';
				$current = $key && is_user_logged_in() ? get_user_meta( get_current_user_id(), $key, true ) : '';
				break;
			case 'referrer':
				$current = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( $_SERVER['HTTP_REFERER'] ) : '';
				break;
			case 'page_url':
				$current = ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '' );
				break;
			case 'taxonomy':
				$current = is_tax() || is_category() || is_tag() ? get_queried_object()->taxonomy : '';
				break;
			case 'taxonomy_term':
				$current = (string) get_queried_object_id();
				break;
			case 'device_type':
				$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( $_SERVER['HTTP_USER_AGENT'] ) : '';
				$current = preg_match( '/android|iphone|ipod|mobile/', $agent ) ? 'mobile' : 'desktop';
				break;
			case 'weekday':
				$current = strtolower( wp_date( 'l' ) );
				break;
			case 'date_is':
				$current = wp_date( 'Y-m-d' );
				break;
			default:
				return false;
		}
		return $this->compare( $current, $value, $relation );
	}

	/**
	 * @return array<int,string>
	 */
	private function current_page_types() {
		$types = array();
		if ( is_front_page() ) { $types[] = 'front_page'; }
		if ( is_home() ) { $types[] = 'home'; }
		if ( is_singular() ) { $types[] = 'singular'; }
		if ( is_single() ) { $types[] = 'single'; }
		if ( is_page() ) { $types[] = 'page'; }
		if ( is_archive() ) { $types[] = 'archive'; }
		if ( is_category() ) { $types[] = 'category'; }
		if ( is_tag() ) { $types[] = 'tag'; }
		if ( is_tax() ) { $types[] = 'taxonomy'; }
		if ( is_search() ) { $types[] = 'search'; }
		if ( is_404() ) { $types[] = '404'; }
		if ( is_author() ) { $types[] = 'author'; }
		if ( is_date() ) { $types[] = 'date'; }
		return $types;
	}

	/**
	 * @param mixed  $current Actual value.
	 * @param mixed  $expected Expected value.
	 * @param string $relation Comparison relation.
	 * @return bool
	 */
	private function compare( $current, $expected, $relation ) {
		$expected_values = is_array( $expected ) ? $expected : array_filter( array_map( 'trim', explode( ',', (string) $expected ) ), 'strlen' );
		if ( empty( $expected_values ) ) {
			$expected_values = array( '' );
		}
		$current_values = is_array( $current ) ? $current : array( (string) $current );
		$found = false;
		foreach ( $current_values as $current_value ) {
			foreach ( $expected_values as $expected_value ) {
				if ( in_array( $relation, array( 'contains', 'not_contains' ), true ) ) {
					$match = false !== stripos( (string) $current_value, (string) $expected_value );
				} else {
					$match = (string) $current_value === (string) $expected_value;
				}
				if ( $match ) {
					$found = true;
					break 2;
				}
			}
		}
		return in_array( $relation, array( 'is_not', 'not_equals', 'not_contains' ), true ) ? ! $found : $found;
	}

	/**
	 * Replaces supported server-side smart tags.
	 *
	 * @param string              $code Source text.
	 * @param array<string,mixed> $attributes Shortcode values.
	 * @return string
	 */
	public function replace_smart_tags( $code, $attributes = array() ) {
		$replacements = array(
			'{site_url}'       => home_url(),
			'{site_name}'      => get_bloginfo( 'name' ),
			'{site_description}'=> get_bloginfo( 'description' ),
			'{current_url}'    => ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '' ),
			'{post_id}'        => (string) get_queried_object_id(),
			'{post_title}'     => get_the_title( get_queried_object_id() ),
			'{user_id}'        => (string) get_current_user_id(),
			'{user_email}'     => is_user_logged_in() ? wp_get_current_user()->user_email : '',
			'{date}'           => wp_date( get_option( 'date_format' ) ),
			'{time}'           => wp_date( get_option( 'time_format' ) ),
		);
		foreach ( $attributes as $key => $value ) {
			$replacements[ '{attr:' . sanitize_key( $key ) . '}' ] = is_scalar( $value ) ? (string) $value : '';
		}
		return strtr( $code, $replacements );
	}

	/**
	 * @param array<string,mixed> $atts Shortcode attrs.
	 * @param string|null         $content Enclosed content.
	 * @return array<string,string>
	 */
	public function normalize_attributes( $atts, $content = null ) {
		$allowed = $this->get_meta( 'shortcode_attributes', array() );
		$normalized = array();
		if ( is_array( $allowed ) ) {
			foreach ( $allowed as $name ) {
				if ( isset( $atts[ $name ] ) ) {
					$normalized[ $name ] = sanitize_text_field( $atts[ $name ] );
				}
			}
		}
		if ( null !== $content ) {
			$normalized['content'] = do_shortcode( $content );
		}
		return $normalized;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function export_data() {
		return array(
			'title'                => $this->get_title(),
			'code'                 => $this->get_code(),
			'type'                 => $this->get_type(),
			'location'             => $this->get_location(),
			'active'               => $this->is_active(),
			'auto_insert'          => (bool) $this->get_meta( 'auto_insert', false ),
			'insert_number'        => $this->get_meta( 'insert_number', 1 ),
			'conditions_enabled'   => (bool) $this->get_meta( 'conditions_enabled', false ),
			'conditions'           => $this->get_meta( 'conditions', array() ),
			'priority'             => $this->get_priority(),
			'note'                 => $this->get_meta( 'note', '' ),
			'tags'                 => $this->get_tags(),
			'custom_shortcode'     => $this->get_meta( 'custom_shortcode', '' ),
			'shortcode_attributes' => $this->get_meta( 'shortcode_attributes', array() ),
			'device_type'          => $this->get_meta( 'device_type', 'any' ),
			'schedule'             => $this->get_meta( 'schedule', array() ),
			'load_as_file'         => (bool) $this->get_meta( 'load_as_file', false ),
			'compress_output'      => (bool) $this->get_meta( 'compress_output', false ),
			'generator'            => $this->get_meta( 'generator', '' ),
			'generator_data'       => $this->get_meta( 'generator_data', array() ),
		);
	}

	/**
	 * @return int|WP_Error
	 */
	public function duplicate() {
		$data = $this->export_data();
		$data['title'] = sprintf( __( '%s (Copy)', 'scriptforge-snippets' ), $data['title'] );
		$data['active'] = false;
		$copy = new self( $data );
		return $copy->save();
	}
}
