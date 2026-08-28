<?php
/**
 * Runtime services for ScriptForge.
 *
 * @package ScriptForge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates registration, settings, execution, and public output.
 */
class ScriptForge_Core {

	/** @var ScriptForge_Core */
	private static $instance;

	/** @var array<int> Snippets executed in the current request. */
	private $executed_snippets = array();

	/** @var array<int> Snippets whose output was placed in the current request. */
	private $loaded_snippets = array();

	/** @var array<string,mixed> */
	private $settings = array();

	/**
	 * Singleton accessor.
	 *
	 * @return ScriptForge_Core
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Sets hooks; the class is not directly constructed outside the singleton.
	 */
	private function __construct() {
		$this->settings = wp_parse_args( get_option( 'scriptforge_settings', array() ), $this->default_settings() );
		add_action( 'init', array( $this, 'register_content_types' ), 1 );
		add_action( 'init', array( $this, 'register_rewrites' ), 2 );
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'register_shortcodes' ), 20 );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'template_redirect', array( $this, 'serve_virtual_file' ), 0 );
		add_action( 'template_redirect', array( $this, 'serve_generated_asset' ), 0 );
		add_filter( 'robots_txt', array( $this, 'append_virtual_robots' ), 99, 2 );

		add_action( 'plugins_loaded', array( $this, 'execute_early_php' ), 99 );
		add_action( 'wp', array( $this, 'execute_conditional_php' ), 1 );
		add_action( 'wp_head', array( $this, 'output_global_header' ), 1 );
		add_action( 'wp_head', array( $this, 'output_site_head_snippets' ), 20 );
		add_action( 'wp_body_open', array( $this, 'output_global_body' ), 1 );
		add_action( 'wp_body_open', array( $this, 'output_site_body_snippets' ), 20 );
		add_action( 'wp_footer', array( $this, 'output_global_footer' ), 1 );
		add_action( 'wp_footer', array( $this, 'output_site_footer_snippets' ), 20 );
		add_action( 'admin_head', array( $this, 'output_admin_head_snippets' ), 20 );
		add_action( 'admin_footer', array( $this, 'output_admin_footer_snippets' ), 20 );
		add_filter( 'the_content', array( $this, 'filter_content' ), 99 );
		add_filter( 'the_excerpt', array( $this, 'filter_excerpt' ), 99 );
		add_action( 'loop_start', array( $this, 'before_archive_loop' ) );
		add_action( 'loop_end', array( $this, 'after_archive_loop' ) );
		add_action( 'wp_head', array( $this, 'output_pixel_scripts' ), 5 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_information' ), 999 );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function default_settings() {
		return array(
			'simple_mode'             => false,
			'editor_height_auto'      => true,
			'editor_height'           => 360,
			'dark_mode'               => false,
			'admin_bar_info'          => true,
			'usage_tracking'          => false,
			'delete_data_on_uninstall'=> false,
			'error_logging'           => true,
			'testing_mode'            => false,
			'access'                  => array(),
			'disable_php'             => false,
		);
	}

	/** @return void */
	public function set_default_settings() {
		$current = get_option( 'scriptforge_settings', array() );
		update_option( 'scriptforge_settings', wp_parse_args( $current, $this->default_settings() ) );
		$this->settings = wp_parse_args( $current, $this->default_settings() );
	}

	/** @return void */
	public function load_textdomain() {
		load_plugin_textdomain( 'scriptforge-snippets', false, dirname( SCRIPTFORGE_BASENAME ) . '/languages' );
	}

	/**
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_setting( $key, $default = null ) {
		if ( array_key_exists( $key, $this->settings ) ) {
			return $this->settings[ $key ];
		}
		return $default;
	}

	/**
	 * @param string $key Setting key.
	 * @param mixed  $value Value to save.
	 * @return void
	 */
	public function update_setting( $key, $value ) {
		$this->settings[ $key ] = $value;
		update_option( 'scriptforge_settings', $this->settings );
	}

	/**
	 * @param array<string,mixed> $values Settings values.
	 * @return void
	 */
	public function update_settings( $values ) {
		$this->settings = wp_parse_args( $values, $this->settings );
		update_option( 'scriptforge_settings', $this->settings );
	}

	/** @return bool */
	public function is_simple_mode() {
		return ! empty( $this->get_setting( 'simple_mode' ) );
	}

	/**
	 * Registers the hidden data type and classifications used by snippets.
	 *
	 * @return void
	 */
	public function register_content_types() {
		$capabilities = array(
			'edit_post'              => 'edit_scriptforge_snippet',
			'read_post'              => 'read_scriptforge_snippet',
			'delete_post'            => 'delete_scriptforge_snippet',
			'edit_posts'             => 'edit_scriptforge_snippets',
			'edit_others_posts'      => 'edit_others_scriptforge_snippets',
			'publish_posts'          => 'publish_scriptforge_snippets',
			'read_private_posts'     => 'read_private_scriptforge_snippets',
			'delete_posts'           => 'delete_scriptforge_snippets',
			'delete_private_posts'   => 'delete_private_scriptforge_snippets',
			'delete_published_posts' => 'delete_published_scriptforge_snippets',
			'delete_others_posts'    => 'delete_others_scriptforge_snippets',
			'edit_private_posts'     => 'edit_private_scriptforge_snippets',
			'edit_published_posts'   => 'edit_published_scriptforge_snippets',
			'create_posts'           => 'edit_scriptforge_snippets',
		);
		register_post_type(
			'scriptforge_snippet',
			array(
				'labels'             => array( 'name' => __( 'ScriptForge Snippets', 'scriptforge-snippets' ) ),
				'public'             => false,
				'show_ui'            => false,
				'show_in_menu'       => false,
				'show_in_rest'       => false,
				'exclude_from_search'=> true,
				'supports'           => array( 'title', 'editor', 'author', 'revisions' ),
				'capability_type'    => array( 'scriptforge_snippet', 'scriptforge_snippets' ),
				'capabilities'       => $capabilities,
				'map_meta_cap'       => true,
			)
		);
		foreach ( array( 'scriptforge_type', 'scriptforge_location', 'scriptforge_tag' ) as $taxonomy ) {
			register_taxonomy(
				$taxonomy,
				'scriptforge_snippet',
				array(
					'public'       => false,
					'show_ui'      => false,
					'show_in_menu' => false,
					'hierarchical' => false,
				)
			);
		}
	}

	/** @return void */
	public function grant_administrator_capabilities() {
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		$capabilities = array(
			'edit_scriptforge_snippet', 'read_scriptforge_snippet', 'delete_scriptforge_snippet',
			'edit_scriptforge_snippets', 'edit_others_scriptforge_snippets', 'publish_scriptforge_snippets',
			'read_private_scriptforge_snippets', 'delete_scriptforge_snippets',
			'delete_private_scriptforge_snippets', 'delete_published_scriptforge_snippets',
			'delete_others_scriptforge_snippets', 'edit_private_scriptforge_snippets',
			'edit_published_scriptforge_snippets',
		);
		foreach ( $capabilities as $capability ) {
			$role->add_cap( $capability );
		}
	}

	/**
	 * Checks configured role access in addition to WordPress administrators.
	 *
	 * @param string $area Optional area such as snippets, settings, pixels, files, php.
	 * @return bool
	 */
	public function can( $area = 'snippets' ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$user = wp_get_current_user();
		$access = $this->get_setting( 'access', array() );
		$allowed = isset( $access[ $area ] ) && is_array( $access[ $area ] ) ? $access[ $area ] : array();
		return (bool) array_intersect( $user->roles, $allowed );
	}

	/**
	 * Registers virtual dynamic files.
	 *
	 * @return void
	 */
	public function register_rewrites() {
		add_rewrite_rule( '^ads\\.txt$', 'index.php?scriptforge_file=adstxt', 'top' );
		add_rewrite_rule( '^app-ads\\.txt$', 'index.php?scriptforge_file=appadstxt', 'top' );
		add_rewrite_rule( '^service-worker\\.js$', 'index.php?scriptforge_file=serviceworkerjs', 'top' );
	}

	/**
	 * @param array<int,string> $vars Query vars.
	 * @return array<int,string>
	 */
	public function register_query_var( $vars ) {
		$vars[] = 'scriptforge_file';
		$vars[] = 'scriptforge_asset';
		return $vars;
	}

	/** @return void */
	public function serve_virtual_file() {
		$file = get_query_var( 'scriptforge_file' );
		if ( empty( $file ) ) {
			return;
		}
		$files = get_option( 'scriptforge_files', array() );
		$data = isset( $files[ $file ] ) ? $files[ $file ] : array();
		if ( empty( $data['enabled'] ) ) {
			status_header( 404 );
			exit;
		}
		if ( 'serviceworkerjs' === $file ) {
			header( 'Content-Type: application/javascript; charset=utf-8' );
		} else {
			header( 'Content-Type: text/plain; charset=utf-8' );
		}
		header( 'X-Robots-Tag: noindex' );
		echo isset( $data['content'] ) ? $data['content'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * @param string $output Existing robots output.
	 * @param bool   $public Whether blog visibility permits indexing.
	 * @return string
	 */
	public function append_virtual_robots( $output, $public ) {
		$files = get_option( 'scriptforge_files', array() );
		if ( ! empty( $files['robotstxt']['enabled'] ) && ! empty( $files['robotstxt']['content'] ) ) {
			$output .= "\n" . trim( $files['robotstxt']['content'] ) . "\n";
		}
		return $output;
	}

	/**
	 * Serves a CSS or JavaScript snippet selected for generated-file delivery.
	 *
	 * @return void
	 */
	public function serve_generated_asset() {
		$id = absint( get_query_var( 'scriptforge_asset' ) );
		if ( ! $id ) { return; }
		$snippet = new ScriptForge_Snippet( $id );
		if ( ! $snippet->is_valid() || ! $snippet->is_active() || ! $snippet->get_meta( 'load_as_file', false ) || ! in_array( $snippet->get_type(), array( 'css', 'js' ), true ) || ! $snippet->should_run() ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: ' . ( 'css' === $snippet->get_type() ? 'text/css' : 'application/javascript' ) . '; charset=utf-8' );
		header( 'Cache-Control: public, max-age=300' );
		echo $snippet->replace_smart_tags( $snippet->get_code() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Migrates legacy Insert Headers and Footers options only when the ScriptForge value is empty.
	 * It does not alter or remove data owned by another plugin.
	 *
	 * @return void
	 */
	public function migrate_legacy_global_scripts() {
		$map = array(
			'ihaf_insert_header' => 'scriptforge_global_header',
			'ihaf_insert_body'   => 'scriptforge_global_body',
			'ihaf_insert_footer' => 'scriptforge_global_footer',
		);
		foreach ( $map as $legacy => $target ) {
			if ( false === get_option( $target, false ) && false !== get_option( $legacy, false ) ) {
				update_option( $target, get_option( $legacy ) );
			}
		}
	}

	/**
	 * @return bool
	 */
	private function can_output() {
		return ! is_feed() && ! is_robots() && ! is_trackback() && ! $this->get_setting( 'testing_mode', false );
	}

	/** @return void */
	public function output_global_header() {
		if ( $this->can_output() ) {
			echo (string) get_option( 'scriptforge_global_header', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** @return void */
	public function output_global_body() {
		if ( $this->can_output() ) {
			echo (string) get_option( 'scriptforge_global_body', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** @return void */
	public function output_global_footer() {
		if ( $this->can_output() ) {
			echo (string) get_option( 'scriptforge_global_footer', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** @return void */
	public function output_site_head_snippets() { $this->echo_location( 'site_wide_header' ); }
	/** @return void */
	public function output_site_body_snippets() { $this->echo_location( 'site_wide_body' ); }
	/** @return void */
	public function output_site_footer_snippets() { $this->echo_location( 'site_wide_footer' ); }
	/** @return void */
	public function output_admin_head_snippets() { $this->echo_location( 'admin_head', true ); }
	/** @return void */
	public function output_admin_footer_snippets() { $this->echo_location( 'admin_footer', true ); }

	/**
	 * @param string $location Insertion location.
	 * @param bool   $admin Whether administrative context is required.
	 * @return void
	 */
	private function echo_location( $location, $admin = false ) {
		if ( $this->is_simple_mode() || ! $this->can_output() || ( $admin !== is_admin() ) ) {
			return;
		}
		foreach ( $this->active_snippets( $location ) as $snippet ) {
			echo $this->render_snippet( $snippet ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Executes PHP code intended to run early in the WordPress lifecycle.
	 *
	 * @return void
	 */
	public function execute_early_php() {
		if ( $this->is_simple_mode() || $this->get_setting( 'disable_php' ) ) {
			return;
		}
		$locations = is_admin() ? array( 'everywhere', 'admin_only' ) : array( 'everywhere', 'frontend_only' );
		foreach ( $locations as $location ) {
			foreach ( $this->active_snippets( $location, true ) as $snippet ) {
				$this->render_snippet( $snippet );
			}
		}
	}

	/** @return void */
	public function execute_conditional_php() {
		if ( $this->is_simple_mode() || is_admin() || $this->get_setting( 'disable_php' ) ) {
			return;
		}
		foreach ( $this->active_snippets( 'frontend_conditional', true ) as $snippet ) {
			$this->render_snippet( $snippet );
		}
	}

	/**
	 * Returns active snippets in a location in priority order.
	 *
	 * @param string $location Location slug.
	 * @param bool   $php_only Restrict results to PHP and universal snippets.
	 * @return array<int,ScriptForge_Snippet>
	 */
	public function active_snippets( $location, $php_only = false ) {
		if ( $this->is_simple_mode() ) {
			return array();
		}
		$query = new WP_Query(
			array(
				'post_type'      => 'scriptforge_snippet',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'tax_query'      => array(
					array(
						'taxonomy' => 'scriptforge_location',
						'field'    => 'slug',
						'terms'    => $location,
					),
				),
			)
		);
		$items = array();
		foreach ( $query->posts as $post ) {
			$snippet = new ScriptForge_Snippet( $post );
			if ( $php_only && ! in_array( $snippet->get_type(), array( 'php', 'universal' ), true ) ) {
				continue;
			}
			if ( $snippet->should_run() ) {
				$items[] = $snippet;
			}
		}
		usort(
			$items,
			function( $a, $b ) {
				return $a->get_priority() - $b->get_priority();
			}
		);
		return $items;
	}

	/**
	 * Renders one snippet and registers it with the request-level code spotter.
	 *
	 * @param ScriptForge_Snippet $snippet Snippet model.
	 * @param array<string,mixed> $attributes Shortcode attributes.
	 * @return string
	 */
	public function render_snippet( $snippet, $attributes = array() ) {
		if ( ! $snippet instanceof ScriptForge_Snippet || ! $snippet->should_run() ) {
			return '';
		}
		$id = $snippet->get_id();
		$type = $snippet->get_type();
		if ( in_array( $type, array( 'php', 'universal' ), true ) && in_array( $id, $this->executed_snippets, true ) && empty( $attributes ) ) {
			return '';
		}
		if ( in_array( $type, array( 'php', 'universal' ), true ) && $this->get_setting( 'disable_php' ) ) {
			return '';
		}
		$this->loaded_snippets[ $id ] = $id;
		$code = $snippet->replace_smart_tags( $snippet->get_code(), $attributes );
		if ( 'php' === $type ) {
			$this->executed_snippets[ $id ] = $id;
			return $this->evaluate_php( $code, $snippet, $attributes );
		}
		if ( 'universal' === $type ) {
			$this->executed_snippets[ $id ] = $id;
			return $this->evaluate_universal( $code, $snippet, $attributes );
		}
		if ( 'css' === $type ) {
			if ( $snippet->get_meta( 'load_as_file', false ) ) {
				return '<link rel="stylesheet" id="scriptforge-snippet-' . $id . '" href="' . esc_url( add_query_arg( 'scriptforge_asset', $id, home_url( '/' ) ) ) . '">';
			}
			return false !== stripos( $code, '<style' ) ? $code : "<style id=\"scriptforge-snippet-{$id}\">\n{$code}\n</style>";
		}
		if ( 'js' === $type ) {
			if ( $snippet->get_meta( 'load_as_file', false ) ) {
				return '<script id="scriptforge-snippet-' . $id . '" src="' . esc_url( add_query_arg( 'scriptforge_asset', $id, home_url( '/' ) ) ) . '"></script>';
			}
			return false !== stripos( $code, '<script' ) ? $code : "<script id=\"scriptforge-snippet-{$id}\">\n{$code}\n</script>";
		}
		if ( 'text' === $type ) {
			return do_shortcode( wpautop( $code ) );
		}
		return do_shortcode( $code );
	}

	/**
	 * Runs an administrator-authored PHP snippet while recording errors for diagnostics.
	 *
	 * @param string               $code PHP code without opening tags.
	 * @param ScriptForge_Snippet  $snippet Snippet context.
	 * @param array<string,mixed>  $attributes Input attributes.
	 * @return string
	 */
	private function evaluate_php( $code, $snippet, $attributes ) {
		ob_start();
		try {
			if ( ! empty( $attributes ) ) {
				extract( $attributes, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			}
			eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		} catch ( Throwable $exception ) {
			ob_end_clean();
			$this->record_error( $snippet, $exception->getMessage(), $exception->getLine(), true );
			return '';
		}
		return ob_get_clean();
	}

	/**
	 * Runs a PHP-template snippet. This allows mixed HTML/PHP but is limited to authorized authors.
	 *
	 * @param string              $code Template content.
	 * @param ScriptForge_Snippet $snippet Snippet context.
	 * @param array<string,mixed> $attributes Input attributes.
	 * @return string
	 */
	private function evaluate_universal( $code, $snippet, $attributes ) {
		ob_start();
		try {
			if ( ! empty( $attributes ) ) {
				extract( $attributes, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			}
			eval( '?>' . $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		} catch ( Throwable $exception ) {
			ob_end_clean();
			$this->record_error( $snippet, $exception->getMessage(), $exception->getLine(), true );
			return '';
		}
		return ob_get_clean();
	}

	/**
	 * @param ScriptForge_Snippet $snippet Snippet.
	 * @param string              $message Error message.
	 * @param int                 $line Line number.
	 * @param bool                $deactivate Whether to disable the failed snippet.
	 * @return void
	 */
	public function record_error( $snippet, $message, $line = 0, $deactivate = false ) {
		$details = array(
			'message' => sanitize_text_field( $message ),
			'line'    => absint( $line ),
			'time'    => time(),
			'url'     => esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '' ) ),
		);
		update_post_meta( $snippet->get_id(), '_scriptforge_last_error', $details );
		if ( $deactivate ) {
			wp_update_post( array( 'ID' => $snippet->get_id(), 'post_status' => 'draft' ) );
		}
		if ( $this->get_setting( 'error_logging', true ) ) {
			$upload = wp_upload_dir();
			$folder = trailingslashit( $upload['basedir'] ) . 'scriptforge-logs';
			wp_mkdir_p( $folder );
			$line_text = sprintf( "[%s] Snippet #%d: %s (line %d) %s\n", gmdate( 'c' ), $snippet->get_id(), $details['message'], $details['line'], $details['url'] );
			@file_put_contents( trailingslashit( $folder ) . 'scriptforge-errors-' . gmdate( 'Y-m' ) . '.log', $line_text, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * @param string $content Post content.
	 * @return string
	 */
	public function filter_content( $content ) {
		if ( is_admin() || $this->is_simple_mode() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$before = $this->render_location_to_string( 'before_content' ) . $this->render_location_to_string( 'before_post' );
		$after = $this->render_location_to_string( 'after_content' ) . $this->render_location_to_string( 'after_post' );
		$content = $before . $content . $after;
		$content = $this->insert_at_paragraph( $content, 'before_paragraph', true );
		$content = $this->insert_at_paragraph( $content, 'after_paragraph', false );
		return $content;
	}

	/**
	 * @param string $content Excerpt content.
	 * @return string
	 */
	public function filter_excerpt( $content ) {
		if ( is_admin() || $this->is_simple_mode() || ! in_the_loop() ) {
			return $content;
		}
		$prefix = $this->render_location_to_string( 'before_excerpt' );
		$suffix = $this->render_location_to_string( 'after_excerpt' );
		if ( is_home() || is_archive() || is_search() ) {
			$prefix = $this->render_archive_position( 'archive_before_post' ) . $this->render_archive_position( 'between_posts' ) . $prefix;
			$suffix .= $this->render_archive_position( 'archive_after_post' );
		}
		return $prefix . $content . $suffix;
	}

	/**
	 * Renders an archive-loop insertion at the configured ordinal post.
	 *
	 * @param string $location Archive location.
	 * @return string
	 */
	private function render_archive_position( $location ) {
		global $wp_query;
		if ( ! $wp_query || ! isset( $wp_query->current_post ) ) {
			return '';
		}
		$position = absint( $wp_query->current_post ) + 1;
		$output = '';
		foreach ( $this->active_snippets( $location ) as $snippet ) {
			$number = max( 1, absint( $snippet->get_meta( 'insert_number', 1 ) ) );
			if ( 'between_posts' === $location ? $position > 1 && ( $position - 1 ) === $number : $position === $number ) {
				$output .= $this->render_snippet( $snippet );
			}
		}
		return $output;
	}

	/**
	 * @param string $content Content.
	 * @param string $location Location.
	 * @param bool   $before Before paragraph tag when true.
	 * @return string
	 */
	private function insert_at_paragraph( $content, $location, $before ) {
		$snippets = $this->active_snippets( $location );
		foreach ( $snippets as $snippet ) {
			$number = max( 1, absint( $snippet->get_meta( 'insert_number', 1 ) ) );
			$insertion = $this->render_snippet( $snippet );
			if ( empty( $insertion ) ) {
				continue;
			}
			$parts = preg_split( '/(<\\/p>|<p[^>]*>)/i', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
			if ( ! is_array( $parts ) ) {
				continue;
			}
			$count = 0;
			$result = '';
			for ( $i = 0; $i < count( $parts ); $i++ ) {
				$part = $parts[ $i ];
				if ( $before && preg_match( '/^<p/i', $part ) ) {
					$count++;
					if ( $count === $number ) {
						$result .= $insertion;
					}
				}
				$result .= $part;
				if ( ! $before && preg_match( '/^<\\/p/i', $part ) ) {
					$count++;
					if ( $count === $number ) {
						$result .= $insertion;
					}
				}
			}
			$content = $result;
		}
		return $content;
	}

	/**
	 * @param string $location Location.
	 * @return string
	 */
	private function render_location_to_string( $location ) {
		$output = '';
		foreach ( $this->active_snippets( $location ) as $snippet ) {
			$output .= $this->render_snippet( $snippet );
		}
		return $output;
	}

	/**
	 * @param WP_Query $query Loop query.
	 * @return void
	 */
	public function before_archive_loop( $query ) {
		return;
	}

	/**
	 * @param WP_Query $query Loop query.
	 * @return void
	 */
	public function after_archive_loop( $query ) {
		return;
	}

	/** @return void */
	public function register_shortcodes() {
		add_shortcode( 'scriptforge', array( $this, 'shortcode' ) );
		add_shortcode( 'sf_snippet', array( $this, 'shortcode' ) );
		$snippets = get_posts(
			array(
				'post_type'      => 'scriptforge_snippet',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'meta_key'       => '_scriptforge_custom_shortcode',
				'meta_compare'   => 'EXISTS',
			)
		);
		foreach ( $snippets as $post ) {
			$name = sanitize_key( get_post_meta( $post->ID, '_scriptforge_custom_shortcode', true ) );
			if ( $name && ! shortcode_exists( $name ) ) {
				add_shortcode( $name, array( $this, 'custom_shortcode' ) );
			}
		}
	}

	/**
	 * @param array<string,mixed> $atts Shortcode attributes.
	 * @param string|null         $content Enclosed content.
	 * @return string
	 */
	public function shortcode( $atts, $content = null ) {
		$id = isset( $atts['id'] ) ? absint( $atts['id'] ) : 0;
		if ( ! $id ) {
			return '';
		}
		$snippet = new ScriptForge_Snippet( $id );
		if ( ! $snippet->is_valid() || ! $snippet->is_active() || ! $snippet->should_run() ) {
			return '';
		}
		$attributes = $snippet->normalize_attributes( $atts, $content );
		return $this->render_snippet( $snippet, $attributes );
	}

	/**
	 * @param array<string,mixed> $atts Attributes.
	 * @param string|null         $content Enclosed content.
	 * @param string              $tag Registered tag.
	 * @return string
	 */
	public function custom_shortcode( $atts, $content = null, $tag = '' ) {
		$posts = get_posts(
			array(
				'post_type'      => 'scriptforge_snippet',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'meta_key'       => '_scriptforge_custom_shortcode',
				'meta_value'     => sanitize_key( $tag ),
			)
		);
		if ( empty( $posts ) ) {
			return '';
		}
		$snippet = new ScriptForge_Snippet( $posts[0] );
		return $this->render_snippet( $snippet, $snippet->normalize_attributes( $atts, $content ) );
	}

	/**
	 * Outputs standard client-side base tags for configured tracking vendors.
	 * Commerce event integration is emitted by the administration layer's saved options.
	 *
	 * @return void
	 */
	public function output_pixel_scripts() {
		if ( is_admin() || ! $this->can_output() || $this->is_simple_mode() ) {
			return;
		}
		$options = get_option( 'scriptforge_pixel_options', array() );
		if ( ! empty( $options['facebook_pixel_id'] ) ) {
			$id = esc_js( $options['facebook_pixel_id'] );
			echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{$id}');fbq('track','PageView');</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $options['google_analytics_id'] ) ) {
			$id = esc_attr( $options['google_analytics_id'] );
			echo "<script async src=\"https://www.googletagmanager.com/gtag/js?id={$id}\"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','" . esc_js( $options['google_analytics_id'] ) . "');</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $options['google_ads_id'] ) ) {
			$id = esc_js( $options['google_ads_id'] );
			echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('config','{$id}');</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $options['pinterest_id'] ) ) {
			$id = esc_js( $options['pinterest_id'] );
			echo "<script>!function(e){if(!window.pintrk){window.pintrk=function(){window.pintrk.queue.push(Array.prototype.slice.call(arguments))};var n=window.pintrk;n.queue=[],n.version='3.0';var t=document.createElement('script');t.async=!0,t.src=e;var r=document.getElementsByTagName('script')[0];r.parentNode.insertBefore(t,r)}}('https://s.pinimg.com/ct/core.js');pintrk('load','{$id}');pintrk('page');</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $options['tiktok_pixel_id'] ) ) {
			$id = esc_js( $options['tiktok_pixel_id'] );
			echo "<script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat([].slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load('{$id}');ttq.page()}(window,document,'ttq');</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $options['snapchat_pixel_id'] ) ) {
			$id = esc_js( $options['snapchat_pixel_id'] );
			echo "<script>(function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s='script',r=t.createElement(s);r.async=!0;r.src='https://sc-static.net/scevent.min.js';var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u)})(window,document);snaptr('init','{$id}',{});snaptr('track','PAGE_VIEW');</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $options['click_tracking'] ) && is_array( $options['click_tracking'] ) ) {
			$events = array();
			foreach ( $options['click_tracking'] as $event ) {
				if ( empty( $event['selector'] ) || empty( $event['event'] ) ) { continue; }
				$events[] = array( 'selector' => $event['selector'], 'event' => $event['event'] );
			}
			if ( $events ) {
				echo '<script>(function(){var e=' . wp_json_encode( $events ) . ';e.forEach(function(i){document.addEventListener("click",function(a){if(!a.target.closest(i.selector)){return;}window.dispatchEvent(new CustomEvent("scriptforge_click",{detail:i}));if(window.fbq){fbq("trackCustom",i.event);}if(window.gtag){gtag("event",i.event);}if(window.pintrk){pintrk("track",i.event);}if(window.ttq){ttq.track(i.event);}});});}());</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	/**
	 * Adds a compact request-level code spotter for logged-in administrators.
	 *
	 * @param WP_Admin_Bar $bar Admin bar object.
	 * @return void
	 */
	public function admin_bar_information( $bar ) {
		if ( is_admin() || ! is_user_logged_in() || ! $this->get_setting( 'admin_bar_info', true ) || ! $this->can( 'snippets' ) ) {
			return;
		}
		$count = count( $this->loaded_snippets );
		$bar->add_node(
			array(
				'id'    => 'scriptforge-info',
				'title' => sprintf( __( 'ScriptForge: %d active here', 'scriptforge-snippets' ), $count ),
				'href'  => admin_url( 'admin.php?page=scriptforge' ),
			)
		);
		foreach ( $this->loaded_snippets as $id ) {
			$bar->add_node(
				array(
					'id'     => 'scriptforge-info-' . $id,
					'parent' => 'scriptforge-info',
					'title'  => esc_html( get_the_title( $id ) ) . ' (#' . $id . ')',
					'href'   => admin_url( 'admin.php?page=scriptforge-snippet&snippet_id=' . $id ),
				)
			);
		}
	}

	/**
	 * @return array<int>
	 */
	public function loaded_snippet_ids() {
		return array_values( $this->loaded_snippets );
	}
}
