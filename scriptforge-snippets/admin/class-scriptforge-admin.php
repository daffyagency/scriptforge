<?php
/**
 * WordPress administration experience for ScriptForge.
 *
 * @package ScriptForge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides all ScriptForge settings pages and form handlers.
 */
class ScriptForge_Admin {

	/** @var ScriptForge_Core */
	private $core;

	/** @var string Current subpage slug. */
	private $page = '';

	/** @var array<string,string> */
	private $notices = array();

	/**
	 * @param ScriptForge_Core $core Runtime coordinator.
	 */
	public function __construct( $core ) {
		$this->core = $core;
		add_action( 'admin_menu', array( $this, 'register_menus' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_filter( 'plugin_action_links_' . SCRIPTFORGE_BASENAME, array( $this, 'plugin_links' ) );
	}

	/**
	 * @param array<int,string> $links Existing links.
	 * @return array<int,string>
	 */
	public function plugin_links( $links ) {
		$url = $this->core->is_simple_mode() ? admin_url( 'options-general.php?page=scriptforge-global' ) : admin_url( 'admin.php?page=scriptforge' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open ScriptForge', 'scriptforge-snippets' ) . '</a>' );
		return $links;
	}

	/** @return void */
	public function register_menus() {
		if ( $this->core->is_simple_mode() ) {
			add_options_page(
				__( 'Global Header & Footer', 'scriptforge-snippets' ),
				__( 'Header & Footer', 'scriptforge-snippets' ),
				'manage_options',
				'scriptforge-global',
				array( $this, 'render_global_page' )
			);
			return;
		}

		add_menu_page(
			__( 'ScriptForge Snippets', 'scriptforge-snippets' ),
			__( 'Code Snippets', 'scriptforge-snippets' ),
			'manage_options',
			'scriptforge',
			array( $this, 'render_snippets_page' ),
			'dashicons-editor-code',
			81
		);
		add_submenu_page( 'scriptforge', __( 'Code Snippets', 'scriptforge-snippets' ), __( 'All Snippets', 'scriptforge-snippets' ), 'manage_options', 'scriptforge', array( $this, 'render_snippets_page' ) );
		add_submenu_page( 'scriptforge', __( 'Add Snippet', 'scriptforge-snippets' ), __( 'Add Snippet', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-snippet', array( $this, 'render_snippet_editor' ) );
		add_submenu_page( 'scriptforge', __( 'Global Header & Footer', 'scriptforge-snippets' ), __( 'Header & Footer', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-global', array( $this, 'render_global_page' ) );
		add_submenu_page( 'scriptforge', __( 'Conversion Pixels', 'scriptforge-snippets' ), __( 'Conversion Pixels', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-pixels', array( $this, 'render_pixels_page' ) );
		add_submenu_page( 'scriptforge', __( 'Snippet Library', 'scriptforge-snippets' ), __( 'Library', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-library', array( $this, 'render_library_page' ) );
		add_submenu_page( 'scriptforge', __( 'File Editor', 'scriptforge-snippets' ), __( 'File Editor', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-files', array( $this, 'render_files_page' ) );
		add_submenu_page( 'scriptforge', __( 'Search & Replace', 'scriptforge-snippets' ), __( 'Search & Replace', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-search-replace', array( $this, 'render_search_replace_page' ) );
		add_submenu_page( 'scriptforge', __( 'Secure Backups', 'scriptforge-snippets' ), __( 'Secure Backups', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-backups', array( $this, 'render_backups_page' ) );
		add_submenu_page( 'scriptforge', __( 'Tools', 'scriptforge-snippets' ), __( 'Tools', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-tools', array( $this, 'render_tools_page' ) );
		add_submenu_page( 'scriptforge', __( 'ScriptForge Settings', 'scriptforge-snippets' ), __( 'Settings', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-settings', array( $this, 'render_settings_page' ) );
		add_submenu_page( null, __( 'Snippet Generator', 'scriptforge-snippets' ), __( 'Snippet Generator', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-generator', array( $this, 'render_generator_page' ) );
		add_submenu_page( null, __( 'Live CSS Preview', 'scriptforge-snippets' ), __( 'Live CSS Preview', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-preview', array( $this, 'render_preview_page' ) );
		add_submenu_page( null, __( 'Install Library Snippet', 'scriptforge-snippets' ), __( 'Install Library Snippet', 'scriptforge-snippets' ), 'manage_options', 'scriptforge-install-library', array( $this, 'render_library_install_page' ) );
	}

	/**
	 * @param string $hook Current screen hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'scriptforge' ) && false === strpos( $hook, 'toplevel_page_scriptforge' ) ) {
			return;
		}
		wp_enqueue_style( 'scriptforge-admin', SCRIPTFORGE_URL . 'assets/css/admin.css', array(), SCRIPTFORGE_VERSION );
		wp_enqueue_script( 'scriptforge-admin', SCRIPTFORGE_URL . 'assets/js/admin.js', array( 'jquery' ), SCRIPTFORGE_VERSION, true );
		wp_localize_script(
			'scriptforge-admin',
			'ScriptForgeAdmin',
			array(
				'confirmDelete' => __( 'Are you sure you want to permanently delete the selected item?', 'scriptforge-snippets' ),
				'copied'        => __( 'Copied.', 'scriptforge-snippets' ),
			)
		);
		wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
		wp_enqueue_script( 'wp-theme-plugin-editor' );
	}

	/**
	 * Handles all nonce-protected mutations before markup is rendered.
	 *
	 * @return void
	 */
	public function handle_actions() {
		$this->page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '';
		if ( 0 !== strpos( $this->page, 'scriptforge' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$action = isset( $_REQUEST['scriptforge_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['scriptforge_action'] ) ) : '';
		if ( empty( $action ) ) {
			return;
		}
		if ( ! isset( $_REQUEST['_scriptforge_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_scriptforge_nonce'] ) ), 'scriptforge_' . $action ) ) {
			$this->add_notice( 'error', __( 'Your request could not be verified. Please refresh the page and try again.', 'scriptforge-snippets' ) );
			return;
		}
		switch ( $action ) {
			case 'save_global':
				$this->save_global_scripts();
				break;
			case 'save_snippet':
				$this->save_snippet();
				break;
			case 'snippet_bulk':
				$this->perform_snippet_bulk_action();
				break;
			case 'save_settings':
				$this->save_settings();
				break;
			case 'save_pixels':
				$this->save_pixels();
				break;
			case 'save_file':
				$this->save_virtual_file();
				break;
			case 'save_library_template':
				$this->save_library_template();
				break;
			case 'delete_template':
				$this->delete_library_template();
				break;
			case 'import_snippets':
				$this->import_snippets();
				break;
			case 'export_snippets':
				$this->export_snippets();
				break;
			case 'backup_export':
				$this->export_backup();
				break;
			case 'generate_snippet':
				$this->generate_snippet();
				break;
			case 'run_search_preview':
				$this->perform_search_replace( false );
				break;
			case 'run_search_replace':
				$this->perform_search_replace( true );
				break;
			case 'delete_log':
				$this->delete_log();
				break;
		}
	}

	/**
	 * @param string $type Notice type.
	 * @param string $message Notice message.
	 * @return void
	 */
	private function add_notice( $type, $message ) {
		$this->notices[] = array( 'type' => $type, 'message' => $message );
		set_transient( 'scriptforge_notice_' . get_current_user_id(), $this->notices, 60 );
	}

	/** @return void */
	private function render_notices() {
		$stored = get_transient( 'scriptforge_notice_' . get_current_user_id() );
		if ( $stored ) {
			$this->notices = array_merge( $this->notices, $stored );
			delete_transient( 'scriptforge_notice_' . get_current_user_id() );
		}
		if ( isset( $_GET['message'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['message'] ) ) ) {
			$this->notices[] = array( 'type' => 'success', 'message' => __( 'Changes saved.', 'scriptforge-snippets' ) );
		}
		foreach ( $this->notices as $notice ) {
			$class = 'notice notice-' . ( 'error' === $notice['type'] ? 'error' : 'success' ) . ' is-dismissible';
			echo '<div class="' . esc_attr( $class ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>';
		}
	}

	/**
	 * @param string $title Screen title.
	 * @param string $subtitle Optional short description.
	 * @param array<int,array<string,string>> $actions Header actions.
	 * @return void
	 */
	private function page_start( $title, $subtitle = '', $actions = array() ) {
		$this->render_notices();
		$dark = $this->core->get_setting( 'dark_mode', false ) ? ' scriptforge-dark' : '';
		echo '<div class="wrap scriptforge-wrap' . esc_attr( $dark ) . '">';
		echo '<div class="scriptforge-header"><div><p class="scriptforge-brand">SCRIPTFORGE</p><h1>' . esc_html( $title ) . '</h1>';
		if ( $subtitle ) {
			echo '<p class="scriptforge-subtitle">' . esc_html( $subtitle ) . '</p>';
		}
		echo '</div><div class="scriptforge-header-actions">';
		if ( ! $this->core->is_simple_mode() ) {
			echo '<a class="button button-secondary" href="' . esc_url( admin_url( 'admin.php?page=scriptforge-settings' ) ) . '">' . esc_html__( 'Settings', 'scriptforge-snippets' ) . '</a>';
		}
		foreach ( $actions as $action ) {
			echo '<a class="button ' . esc_attr( isset( $action['class'] ) ? $action['class'] : 'button-secondary' ) . '" href="' . esc_url( $action['url'] ) . '">' . esc_html( $action['label'] ) . '</a>';
		}
		echo '</div></div>';
	}

	/** @return void */
	private function page_end() {
		echo '</div>';
	}

	/**
	 * @param array<string,string> $tabs Tab key => title.
	 * @param string               $active Active tab.
	 * @param string               $base Page slug.
	 * @return void
	 */
	private function tabs( $tabs, $active, $base ) {
		echo '<nav class="nav-tab-wrapper scriptforge-tabs">';
		foreach ( $tabs as $key => $title ) {
			$url = admin_url( 'admin.php?page=' . $base . '&view=' . rawurlencode( $key ) );
			echo '<a class="nav-tab ' . ( $active === $key ? 'nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * @return void
	 */
	public function render_global_page() {
		if ( ! $this->core->can( 'snippets' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage scripts.', 'scriptforge-snippets' ) );
		}
		$this->page_start( __( 'Global Header & Footer', 'scriptforge-snippets' ), __( 'Add scripts that should be output across your whole website.', 'scriptforge-snippets' ) );
		$header = get_option( 'scriptforge_global_header', '' );
		$body = get_option( 'scriptforge_global_body', '' );
		$footer = get_option( 'scriptforge_global_footer', '' );
		echo '<form method="post" class="scriptforge-form">';
		$this->nonce( 'save_global' );
		$this->code_field( 'scriptforge_global_header', __( 'Header', 'scriptforge-snippets' ), $header, __( 'Printed in the <head> section of every front-end page.', 'scriptforge-snippets' ), 'html' );
		$this->code_field( 'scriptforge_global_body', __( 'Body', 'scriptforge-snippets' ), $body, __( 'Printed immediately after the opening <body> tag when your theme supports wp_body_open().', 'scriptforge-snippets' ), 'html' );
		$this->code_field( 'scriptforge_global_footer', __( 'Footer', 'scriptforge-snippets' ), $footer, __( 'Printed before the closing </body> tag of every front-end page.', 'scriptforge-snippets' ), 'html' );
		if ( $this->core->is_simple_mode() ) {
			echo '<p class="description"><label><input type="checkbox" name="scriptforge_disable_simple_mode" value="1"> ' . esc_html__( 'Return to full snippet-management mode after saving.', 'scriptforge-snippets' ) . '</label></p>';
		}
		submit_button( __( 'Save Changes', 'scriptforge-snippets' ), 'primary', 'submit', false );
		echo '</form>';
		$this->page_end();
	}

	/** @return void */
	private function save_global_scripts() {
		if ( ! $this->core->can( 'snippets' ) || ! current_user_can( 'unfiltered_html' ) ) {
			$this->add_notice( 'error', __( 'You do not have permission to save unfiltered scripts.', 'scriptforge-snippets' ) );
			return;
		}
		foreach ( array( 'header', 'body', 'footer' ) as $placement ) {
			$key = 'scriptforge_global_' . $placement;
			$value = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
			update_option( $key, $value );
		}
		if ( ! empty( $_POST['scriptforge_disable_simple_mode'] ) ) {
			$this->core->update_setting( 'simple_mode', false );
		}
		$this->redirect( $this->core->is_simple_mode() ? admin_url( 'options-general.php?page=scriptforge-global&message=saved' ) : admin_url( 'admin.php?page=scriptforge-global&message=saved' ) );
	}

	/** @return void */
	public function render_snippets_page() {
		if ( ! $this->core->can( 'snippets' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage snippets.', 'scriptforge-snippets' ) );
		}
		$actions = array( array( 'url' => admin_url( 'admin.php?page=scriptforge-snippet' ), 'label' => __( 'Add New', 'scriptforge-snippets' ), 'class' => 'button-primary' ) );
		$this->page_start( __( 'Code Snippets', 'scriptforge-snippets' ), __( 'Create, organize, and safely control custom code without editing theme files.', 'scriptforge-snippets' ), $actions );
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'all';
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$tag = isset( $_GET['tag'] ) ? sanitize_text_field( wp_unslash( $_GET['tag'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$counts = wp_count_posts( 'scriptforge_snippet' );
		$views = array(
			'all' => sprintf( __( 'All (%d)', 'scriptforge-snippets' ), isset( $counts->publish ) && isset( $counts->draft ) ? $counts->publish + $counts->draft : 0 ),
			'active' => sprintf( __( 'Active (%d)', 'scriptforge-snippets' ), isset( $counts->publish ) ? $counts->publish : 0 ),
			'inactive' => sprintf( __( 'Inactive (%d)', 'scriptforge-snippets' ), isset( $counts->draft ) ? $counts->draft : 0 ),
			'trash' => sprintf( __( 'Trash (%d)', 'scriptforge-snippets' ), isset( $counts->trash ) ? $counts->trash : 0 ),
			'errors' => __( 'Errors', 'scriptforge-snippets' ),
		);
		$this->tabs( $views, $view, 'scriptforge' );
		$this->render_snippet_filters( $type, $tag, $search );
		$this->render_snippet_table( $view, $type, $tag, $search );
		$this->page_end();
	}

	/**
	 * @param string $type Selected type.
	 * @param string $tag Selected tag.
	 * @param string $search Search term.
	 * @return void
	 */
	private function render_snippet_filters( $type, $tag, $search ) {
		$types = $this->snippet_types();
		$tags = get_terms( array( 'taxonomy' => 'scriptforge_tag', 'hide_empty' => false ) );
		echo '<form method="get" class="scriptforge-filter-form"><input type="hidden" name="page" value="scriptforge">';
		echo '<select name="type"><option value="">' . esc_html__( 'All code types', 'scriptforge-snippets' ) . '</option>';
		foreach ( $types as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $type, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><select name="tag"><option value="">' . esc_html__( 'All tags', 'scriptforge-snippets' ) . '</option>';
		if ( ! is_wp_error( $tags ) ) {
			foreach ( $tags as $term ) {
				echo '<option value="' . esc_attr( $term->slug ) . '" ' . selected( $tag, $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
			}
		}
		echo '</select><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search snippets', 'scriptforge-snippets' ) . '"> <button class="button">' . esc_html__( 'Filter', 'scriptforge-snippets' ) . '</button></form>';
	}

	/**
	 * @param string $view View name.
	 * @param string $type Type slug.
	 * @param string $tag Tag slug.
	 * @param string $search Search term.
	 * @return void
	 */
	private function render_snippet_table( $view, $type, $tag, $search ) {
		$status = array( 'publish', 'draft' );
		if ( 'active' === $view ) { $status = 'publish'; }
		if ( 'inactive' === $view ) { $status = 'draft'; }
		if ( 'trash' === $view ) { $status = 'trash'; }
		$args = array(
			'post_type'      => 'scriptforge_snippet',
			'post_status'    => $status,
			'posts_per_page' => 100,
			's'              => $search,
			'orderby'        => isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], array( 'title', 'modified', 'date' ), true ) ? sanitize_key( $_GET['orderby'] ) : 'modified',
			'order'          => isset( $_GET['order'] ) && 'asc' === strtolower( $_GET['order'] ) ? 'ASC' : 'DESC',
		);
		$tax_query = array();
		if ( $type ) { $tax_query[] = array( 'taxonomy' => 'scriptforge_type', 'field' => 'slug', 'terms' => $type ); }
		if ( $tag ) { $tax_query[] = array( 'taxonomy' => 'scriptforge_tag', 'field' => 'slug', 'terms' => $tag ); }
		if ( ! empty( $tax_query ) ) { $args['tax_query'] = $tax_query; }
		$query = new WP_Query( $args );
		echo '<form method="post">';
		$this->nonce( 'snippet_bulk' );
		echo '<input type="hidden" name="page" value="scriptforge"><input type="hidden" name="scriptforge_action" value="snippet_bulk">';
		echo '<div class="tablenav top"><div class="alignleft actions"><select name="bulk_action"><option value="">' . esc_html__( 'Bulk actions', 'scriptforge-snippets' ) . '</option><option value="activate">' . esc_html__( 'Activate', 'scriptforge-snippets' ) . '</option><option value="deactivate">' . esc_html__( 'Deactivate', 'scriptforge-snippets' ) . '</option><option value="duplicate">' . esc_html__( 'Duplicate', 'scriptforge-snippets' ) . '</option><option value="trash">' . esc_html__( 'Move to Trash', 'scriptforge-snippets' ) . '</option><option value="restore">' . esc_html__( 'Restore', 'scriptforge-snippets' ) . '</option><option value="delete">' . esc_html__( 'Delete permanently', 'scriptforge-snippets' ) . '</option></select><button class="button action">' . esc_html__( 'Apply', 'scriptforge-snippets' ) . '</button></div></div>';
		echo '<table class="widefat striped scriptforge-list"><thead><tr><td class="check-column"><input type="checkbox" class="scriptforge-check-all"></td><th>' . esc_html__( 'Name', 'scriptforge-snippets' ) . '</th><th>' . esc_html__( 'Code Type', 'scriptforge-snippets' ) . '</th><th>' . esc_html__( 'Insertion', 'scriptforge-snippets' ) . '</th><th>' . esc_html__( 'Shortcode', 'scriptforge-snippets' ) . '</th><th>' . esc_html__( 'Priority', 'scriptforge-snippets' ) . '</th><th>' . esc_html__( 'Tags', 'scriptforge-snippets' ) . '</th><th>' . esc_html__( 'Updated', 'scriptforge-snippets' ) . '</th></tr></thead><tbody>';
		if ( empty( $query->posts ) ) {
			echo '<tr><td colspan="8">' . esc_html__( 'No snippets found. Create one to begin.', 'scriptforge-snippets' ) . '</td></tr>';
		}
		foreach ( $query->posts as $post ) {
			$snippet = new ScriptForge_Snippet( $post );
			$edit = admin_url( 'admin.php?page=scriptforge-snippet&snippet_id=' . $post->ID );
			$toggle_action = $snippet->is_active() ? 'deactivate' : 'activate';
			$toggle = $this->action_url( 'snippet_bulk', array( 'page' => 'scriptforge', 'bulk_action' => $toggle_action, 'snippet_ids[]' => $post->ID ) );
			$duplicate = $this->action_url( 'snippet_bulk', array( 'page' => 'scriptforge', 'bulk_action' => 'duplicate', 'snippet_ids[]' => $post->ID ) );
			$trash_action = 'trash' === $post->post_status ? 'restore' : 'trash';
			$trash = $this->action_url( 'snippet_bulk', array( 'page' => 'scriptforge', 'bulk_action' => $trash_action, 'snippet_ids[]' => $post->ID ) );
			$shortcode = $snippet->get_meta( 'custom_shortcode', '' ) ? '[' . $snippet->get_meta( 'custom_shortcode', '' ) . ']' : '[scriptforge id="' . $post->ID . '"]';
			echo '<tr><th class="check-column"><input type="checkbox" name="snippet_ids[]" value="' . absint( $post->ID ) . '"></th><td><strong><a href="' . esc_url( $edit ) . '">' . esc_html( $post->post_title ) . '</a></strong><div class="row-actions"><span><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'scriptforge-snippets' ) . '</a> | </span><span><a href="' . esc_url( $toggle ) . '">' . esc_html( ucfirst( $toggle_action ) ) . '</a> | </span><span><a href="' . esc_url( $duplicate ) . '">' . esc_html__( 'Duplicate', 'scriptforge-snippets' ) . '</a> | </span><span><a href="' . esc_url( $trash ) . '">' . esc_html( 'trash' === $trash_action ? __( 'Trash', 'scriptforge-snippets' ) : __( 'Restore', 'scriptforge-snippets' ) ) . '</a></span></div></td><td>' . esc_html( $this->type_label( $snippet->get_type() ) ) . '</td><td><span class="scriptforge-status ' . ( $snippet->is_active() ? 'active' : 'inactive' ) . '">' . esc_html( $snippet->is_active() ? __( 'Active', 'scriptforge-snippets' ) : __( 'Inactive', 'scriptforge-snippets' ) ) . '</span><br>' . esc_html( $this->location_label( $snippet->get_location() ) ) . '</td><td><code>' . esc_html( $shortcode ) . '</code></td><td>' . esc_html( $snippet->get_priority() ) . '</td><td>' . esc_html( implode( ', ', $snippet->get_tags() ) ) . '</td><td>' . esc_html( get_the_modified_date( '', $post ) ) . '</td></tr>';
		}
		echo '</tbody></table></form>';
	}

	/** @return void */
	private function perform_snippet_bulk_action() {
		$action = isset( $_REQUEST['bulk_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['bulk_action'] ) ) : '';
		$ids = isset( $_REQUEST['snippet_ids'] ) ? array_map( 'absint', (array) $_REQUEST['snippet_ids'] ) : array();
		if ( empty( $action ) || empty( $ids ) ) {
			$this->add_notice( 'error', __( 'Select at least one snippet and an action.', 'scriptforge-snippets' ) );
			return;
		}
		$count = 0;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'scriptforge_snippet' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			if ( 'activate' === $action ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); }
			elseif ( 'deactivate' === $action ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) ); }
			elseif ( 'duplicate' === $action ) { ( new ScriptForge_Snippet( $id ) )->duplicate(); }
			elseif ( 'trash' === $action ) { wp_trash_post( $id ); }
			elseif ( 'restore' === $action ) { wp_untrash_post( $id ); }
			elseif ( 'delete' === $action ) { wp_delete_post( $id, true ); }
			else { continue; }
			$count++;
		}
		$this->add_notice( 'success', sprintf( _n( '%d snippet updated.', '%d snippets updated.', $count, 'scriptforge-snippets' ), $count ) );
		$this->redirect( admin_url( 'admin.php?page=scriptforge' ) );
	}

	/** @return void */
	public function render_snippet_editor() {
		if ( ! $this->core->can( 'snippets' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage snippets.', 'scriptforge-snippets' ) );
		}
		$id = isset( $_GET['snippet_id'] ) ? absint( $_GET['snippet_id'] ) : 0;
		$snippet = $id ? new ScriptForge_Snippet( $id ) : new ScriptForge_Snippet();
		if ( $id && ! $snippet->is_valid() ) {
			wp_die( esc_html__( 'The requested snippet could not be found.', 'scriptforge-snippets' ) );
		}
		$show_library = ! $id && empty( $_GET['custom'] );
		if ( $show_library ) {
			$this->render_library_page( true );
			return;
		}
		$title = $id ? __( 'Edit Snippet', 'scriptforge-snippets' ) : __( 'Create Custom Snippet', 'scriptforge-snippets' );
		$this->page_start( $title, __( 'Choose a code type, select when it runs, and save when ready.', 'scriptforge-snippets' ), array( array( 'url' => admin_url( 'admin.php?page=scriptforge-snippet' ), 'label' => __( 'Browse Library', 'scriptforge-snippets' ) ) ) );
		$data = $id ? $snippet->export_data() : $this->empty_snippet_data();
		$error = $id ? get_post_meta( $id, '_scriptforge_last_error', true ) : array();
		if ( ! empty( $error['message'] ) ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Last execution error:', 'scriptforge-snippets' ) . '</strong> ' . esc_html( $error['message'] ) . '</p></div>';
		}
		echo '<form method="post" class="scriptforge-form scriptforge-snippet-editor">';
		$this->nonce( 'save_snippet' );
		echo '<input type="hidden" name="snippet_id" value="' . absint( $id ) . '">';
		echo '<div class="scriptforge-editor-actions"><label class="scriptforge-switch"><input type="checkbox" name="active" value="1" ' . checked( ! empty( $data['active'] ), true, false ) . '><span></span>' . esc_html__( 'Active', 'scriptforge-snippets' ) . '</label><button class="button button-primary">' . esc_html( $id ? __( 'Update Snippet', 'scriptforge-snippets' ) : __( 'Save Snippet', 'scriptforge-snippets' ) ) . '</button></div>';
		echo '<div class="scriptforge-card"><label for="scriptforge_title"><strong>' . esc_html__( 'Snippet Title', 'scriptforge-snippets' ) . '</strong></label><input class="large-text" id="scriptforge_title" name="title" value="' . esc_attr( $data['title'] ) . '" placeholder="' . esc_attr__( 'Add a descriptive name', 'scriptforge-snippets' ) . '"></div>';
		echo '<div class="scriptforge-card"><div class="scriptforge-inline-fields"><label><strong>' . esc_html__( 'Code Type', 'scriptforge-snippets' ) . '</strong><select name="type" class="scriptforge-code-type">';
		foreach ( $this->snippet_types() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $data['type'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
		echo '</select></label><button type="button" class="button scriptforge-insert-smart-tag">' . esc_html__( 'Insert Smart Tag', 'scriptforge-snippets' ) . '</button>';
		if ( in_array( $data['type'], array( 'css' ), true ) && $id ) { echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=scriptforge-preview&snippet_id=' . $id ) ) . '">' . esc_html__( 'Live Preview', 'scriptforge-snippets' ) . '</a>'; }
		echo '</div><textarea class="large-text code scriptforge-code-editor" rows="18" name="code" id="scriptforge_code">' . esc_textarea( $data['code'] ) . '</textarea><p class="description">' . esc_html__( 'Supported smart tags include {site_url}, {site_name}, {current_url}, {post_id}, {post_title}, {user_email}, {date}, and {attr:attribute_name}.', 'scriptforge-snippets' ) . '</p></div>';
		$this->editor_insertion_card( $data, $id );
		$this->editor_conditions_card( $data );
		$this->editor_advanced_card( $data );
		echo '<p><button class="button button-primary button-large">' . esc_html( $id ? __( 'Update Snippet', 'scriptforge-snippets' ) : __( 'Save Snippet', 'scriptforge-snippets' ) ) . '</button></p></form>';
		$this->page_end();
	}

	/**
	 * @return array<string,mixed>
	 */
	private function empty_snippet_data() {
		return array( 'title' => '', 'code' => '', 'type' => 'html', 'location' => 'site_wide_header', 'active' => false, 'auto_insert' => true, 'insert_number' => 1, 'conditions_enabled' => false, 'conditions' => array( 'show' => 'show', 'groups' => array() ), 'priority' => 10, 'note' => '', 'tags' => array(), 'custom_shortcode' => '', 'shortcode_attributes' => array(), 'device_type' => 'any', 'schedule' => array(), 'load_as_file' => false, 'compress_output' => false );
	}

	/**
	 * @param array<string,mixed> $data Snippet data.
	 * @param int                 $id Snippet ID.
	 * @return void
	 */
	private function editor_insertion_card( $data, $id ) {
		$locations = $this->insertion_locations();
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Insertion', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Use automatic insertion to run code in a chosen location, or use a shortcode to place it manually.', 'scriptforge-snippets' ) . '</p><div class="scriptforge-toggle-group"><label><input type="radio" name="auto_insert" value="1" ' . checked( ! empty( $data['auto_insert'] ), true, false ) . '> ' . esc_html__( 'Auto Insert', 'scriptforge-snippets' ) . '</label><label><input type="radio" name="auto_insert" value="0" ' . checked( empty( $data['auto_insert'] ), true, false ) . '> ' . esc_html__( 'Shortcode', 'scriptforge-snippets' ) . '</label></div><div class="scriptforge-auto-options"><label><strong>' . esc_html__( 'Location', 'scriptforge-snippets' ) . '</strong><select name="location">';
		foreach ( $locations as $group => $items ) {
			echo '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( $items as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $data['location'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
			echo '</optgroup>';
		}
		echo '</select></label><label class="scriptforge-number"><strong>' . esc_html__( 'Paragraph / item number', 'scriptforge-snippets' ) . '</strong><input type="number" min="1" name="insert_number" value="' . absint( $data['insert_number'] ) . '"></label></div>';
		$shortcode = $id ? '[scriptforge id="' . $id . '"]' : __( 'Save this snippet to generate its shortcode.', 'scriptforge-snippets' );
		echo '<div class="scriptforge-shortcode-options"><label><strong>' . esc_html__( 'Shortcode', 'scriptforge-snippets' ) . '</strong><div class="scriptforge-copy-field"><input readonly value="' . esc_attr( $shortcode ) . '"><button type="button" class="button scriptforge-copy">' . esc_html__( 'Copy', 'scriptforge-snippets' ) . '</button></div></label><label><strong>' . esc_html__( 'Custom Shortcode', 'scriptforge-snippets' ) . '</strong><input name="custom_shortcode" value="' . esc_attr( $data['custom_shortcode'] ) . '" placeholder="my_custom_snippet"><p class="description">' . esc_html__( 'Optional. Use a unique lowercase shortcode name without brackets.', 'scriptforge-snippets' ) . '</p></label><label><strong>' . esc_html__( 'Shortcode Attributes', 'scriptforge-snippets' ) . '</strong><input name="shortcode_attributes" value="' . esc_attr( implode( ',', $data['shortcode_attributes'] ) ) . '" placeholder="title, color, campaign"><p class="description">' . esc_html__( 'Comma-separated attribute names become available as {attr:name} and as PHP variables.', 'scriptforge-snippets' ) . '</p></label></div></section>';
	}

	/**
	 * @param array<string,mixed> $data Snippet data.
	 * @return void
	 */
	private function editor_conditions_card( $data ) {
		$conditions = isset( $data['conditions'] ) && is_array( $data['conditions'] ) ? $data['conditions'] : array( 'show' => 'show', 'groups' => array() );
		$groups = ! empty( $conditions['groups'] ) && is_array( $conditions['groups'] ) ? $conditions['groups'] : array( array( array( 'option' => 'logged_in', 'relation' => 'is', 'value' => '1' ) ) );
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Smart Conditional Logic', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Limit where this snippet runs. Rules within a group use AND. Groups use OR.', 'scriptforge-snippets' ) . '</p><label class="scriptforge-switch"><input type="checkbox" name="conditions_enabled" value="1" ' . checked( ! empty( $data['conditions_enabled'] ), true, false ) . '><span></span>' . esc_html__( 'Enable Logic', 'scriptforge-snippets' ) . '</label><div class="scriptforge-conditions"><label><select name="conditions_show"><option value="show" ' . selected( isset( $conditions['show'] ) ? $conditions['show'] : 'show', 'show', false ) . '>' . esc_html__( 'Show', 'scriptforge-snippets' ) . '</option><option value="hide" ' . selected( isset( $conditions['show'] ) ? $conditions['show'] : 'show', 'hide', false ) . '>' . esc_html__( 'Hide', 'scriptforge-snippets' ) . '</option></select> ' . esc_html__( 'this snippet if any rule group matches.', 'scriptforge-snippets' ) . '</label><div id="scriptforge-condition-groups">';
		foreach ( $groups as $group_index => $group ) {
			echo '<div class="scriptforge-condition-group"><div class="scriptforge-condition-rows">';
			foreach ( $group as $row_index => $rule ) { $this->condition_row( $group_index, $row_index, $rule ); }
			echo '</div><button type="button" class="button scriptforge-add-condition">' . esc_html__( 'Add AND rule', 'scriptforge-snippets' ) . '</button> <button type="button" class="button-link-delete scriptforge-remove-group">' . esc_html__( 'Remove group', 'scriptforge-snippets' ) . '</button></div>';
		}
		echo '</div><button type="button" class="button scriptforge-add-group">' . esc_html__( 'Add OR group', 'scriptforge-snippets' ) . '</button></div></section>';
	}

	/**
	 * @param int                 $group Group index.
	 * @param int                 $row Row index.
	 * @param array<string,mixed> $rule Rule.
	 * @return void
	 */
	private function condition_row( $group, $row, $rule ) {
		$prefix = 'conditions[' . absint( $group ) . '][' . absint( $row ) . ']';
		$options = $this->condition_options();
		$option = isset( $rule['option'] ) ? $rule['option'] : 'logged_in';
		$relation = isset( $rule['relation'] ) ? $rule['relation'] : 'is';
		$value = isset( $rule['value'] ) ? ( is_array( $rule['value'] ) ? implode( ',', $rule['value'] ) : $rule['value'] ) : '';
		echo '<div class="scriptforge-condition-row"><select name="' . esc_attr( $prefix . '[option]' ) . '" class="scriptforge-condition-option">';
		foreach ( $options as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $option, $key, false ) . '>' . esc_html( $label ) . '</option>'; }
		echo '</select><select name="' . esc_attr( $prefix . '[relation]' ) . '"><option value="is" ' . selected( $relation, 'is', false ) . '>' . esc_html__( 'is', 'scriptforge-snippets' ) . '</option><option value="is_not" ' . selected( $relation, 'is_not', false ) . '>' . esc_html__( 'is not', 'scriptforge-snippets' ) . '</option><option value="contains" ' . selected( $relation, 'contains', false ) . '>' . esc_html__( 'contains', 'scriptforge-snippets' ) . '</option><option value="not_contains" ' . selected( $relation, 'not_contains', false ) . '>' . esc_html__( 'does not contain', 'scriptforge-snippets' ) . '</option></select><input name="' . esc_attr( $prefix . '[value]' ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'Value', 'scriptforge-snippets' ) . '"><button type="button" class="button-link-delete scriptforge-remove-condition">×</button></div>';
	}

	/**
	 * @param array<string,mixed> $data Snippet data.
	 * @return void
	 */
	private function editor_advanced_card( $data ) {
		$schedule = isset( $data['schedule'] ) && is_array( $data['schedule'] ) ? $data['schedule'] : array();
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Basic Info & Advanced Options', 'scriptforge-snippets' ) . '</h2><div class="scriptforge-grid">';
		echo '<label><strong>' . esc_html__( 'Tags', 'scriptforge-snippets' ) . '</strong><input name="tags" value="' . esc_attr( implode( ',', $data['tags'] ) ) . '" placeholder="analytics, marketing"></label>';
		echo '<label><strong>' . esc_html__( 'Priority', 'scriptforge-snippets' ) . '</strong><input type="number" name="priority" value="' . esc_attr( $data['priority'] ) . '"><p class="description">' . esc_html__( 'Lower values run first.', 'scriptforge-snippets' ) . '</p></label>';
		echo '<label><strong>' . esc_html__( 'Device Type', 'scriptforge-snippets' ) . '</strong><select name="device_type"><option value="any" ' . selected( $data['device_type'], 'any', false ) . '>' . esc_html__( 'Any device', 'scriptforge-snippets' ) . '</option><option value="desktop" ' . selected( $data['device_type'], 'desktop', false ) . '>' . esc_html__( 'Desktop only', 'scriptforge-snippets' ) . '</option><option value="mobile" ' . selected( $data['device_type'], 'mobile', false ) . '>' . esc_html__( 'Mobile only', 'scriptforge-snippets' ) . '</option></select></label>';
		echo '<label><strong>' . esc_html__( 'Schedule start', 'scriptforge-snippets' ) . '</strong><input type="datetime-local" name="schedule_start" value="' . esc_attr( isset( $schedule['start'] ) ? $schedule['start'] : '' ) . '"></label>';
		echo '<label><strong>' . esc_html__( 'Schedule end', 'scriptforge-snippets' ) . '</strong><input type="datetime-local" name="schedule_end" value="' . esc_attr( isset( $schedule['end'] ) ? $schedule['end'] : '' ) . '"></label>';
		echo '<label class="scriptforge-check-row"><input type="checkbox" name="load_as_file" value="1" ' . checked( ! empty( $data['load_as_file'] ), true, false ) . '> ' . esc_html__( 'Load CSS/JS as a generated file', 'scriptforge-snippets' ) . '</label>';
		echo '<label class="scriptforge-check-row"><input type="checkbox" name="compress_output" value="1" ' . checked( ! empty( $data['compress_output'] ), true, false ) . '> ' . esc_html__( 'Compress output', 'scriptforge-snippets' ) . '</label>';
		echo '</div><label><strong>' . esc_html__( 'Private Note', 'scriptforge-snippets' ) . '</strong><textarea name="note" rows="4" class="large-text">' . esc_textarea( $data['note'] ) . '</textarea></label></section>';
	}

	/** @return void */
	private function save_snippet() {
		if ( ! $this->core->can( 'snippets' ) ) {
			$this->add_notice( 'error', __( 'You do not have permission to save snippets.', 'scriptforge-snippets' ) );
			return;
		}
		$id = isset( $_POST['snippet_id'] ) ? absint( $_POST['snippet_id'] ) : 0;
		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			$this->add_notice( 'error', __( 'You do not have permission to edit that snippet.', 'scriptforge-snippets' ) );
			return;
		}
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'html';
		if ( in_array( $type, array( 'php', 'universal' ), true ) && ( ! current_user_can( 'unfiltered_html' ) || $this->core->get_setting( 'disable_php', false ) ) ) {
			$this->add_notice( 'error', __( 'PHP and universal snippets are currently restricted by permissions or settings.', 'scriptforge-snippets' ) );
			return;
		}
		$conditions = $this->sanitize_conditions( isset( $_POST['conditions'] ) ? wp_unslash( $_POST['conditions'] ) : array(), isset( $_POST['conditions_show'] ) ? sanitize_key( wp_unslash( $_POST['conditions_show'] ) ) : 'show' );
		$tags = isset( $_POST['tags'] ) ? array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['tags'] ) ) ) ) ) : array();
		$attrs = isset( $_POST['shortcode_attributes'] ) ? array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['shortcode_attributes'] ) ) ) ) ) : array();
		$data = array(
			'id'                   => $id,
			'title'                => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'code'                 => isset( $_POST['code'] ) ? wp_unslash( $_POST['code'] ) : '',
			'type'                 => $type,
			'active'               => ! empty( $_POST['active'] ),
			'auto_insert'          => ! empty( $_POST['auto_insert'] ),
			'location'             => isset( $_POST['location'] ) ? sanitize_key( wp_unslash( $_POST['location'] ) ) : '',
			'insert_number'        => isset( $_POST['insert_number'] ) ? absint( $_POST['insert_number'] ) : 1,
			'conditions_enabled'   => ! empty( $_POST['conditions_enabled'] ),
			'conditions'           => $conditions,
			'priority'             => isset( $_POST['priority'] ) ? intval( $_POST['priority'] ) : 10,
			'note'                 => isset( $_POST['note'] ) ? wp_kses_post( wp_unslash( $_POST['note'] ) ) : '',
			'tags'                 => $tags,
			'custom_shortcode'     => isset( $_POST['custom_shortcode'] ) ? sanitize_key( wp_unslash( $_POST['custom_shortcode'] ) ) : '',
			'shortcode_attributes' => $attrs,
			'device_type'          => isset( $_POST['device_type'] ) ? sanitize_key( wp_unslash( $_POST['device_type'] ) ) : 'any',
			'schedule'             => array_filter( array( 'start' => isset( $_POST['schedule_start'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_start'] ) ) : '', 'end' => isset( $_POST['schedule_end'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_end'] ) ) : '' ) ),
			'load_as_file'         => ! empty( $_POST['load_as_file'] ),
			'compress_output'      => ! empty( $_POST['compress_output'] ),
		);
		$snippet = new ScriptForge_Snippet( $data );
		$result = $snippet->save();
		if ( is_wp_error( $result ) ) {
			$this->add_notice( 'error', $result->get_error_message() );
			return;
		}
		$this->add_notice( 'success', $id ? __( 'Snippet updated.', 'scriptforge-snippets' ) : __( 'Snippet created.', 'scriptforge-snippets' ) );
		$this->redirect( admin_url( 'admin.php?page=scriptforge-snippet&snippet_id=' . absint( $result ) ) );
	}

	/**
	 * @param array<mixed> $raw Raw submitted groups.
	 * @param string       $show Show/hide mode.
	 * @return array<string,mixed>
	 */
	private function sanitize_conditions( $raw, $show ) {
		$groups = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $group ) {
				$rows = array();
				if ( ! is_array( $group ) ) { continue; }
				foreach ( $group as $row ) {
					if ( ! is_array( $row ) || empty( $row['option'] ) ) { continue; }
					$rows[] = array(
						'option' => sanitize_key( $row['option'] ),
						'relation' => isset( $row['relation'] ) ? sanitize_key( $row['relation'] ) : 'is',
						'value' => isset( $row['value'] ) ? sanitize_text_field( $row['value'] ) : '',
						'meta_key' => isset( $row['meta_key'] ) ? sanitize_key( $row['meta_key'] ) : '',
					);
				}
				if ( ! empty( $rows ) ) { $groups[] = $rows; }
			}
		}
		return array( 'show' => 'hide' === $show ? 'hide' : 'show', 'groups' => $groups );
	}

	/**
	 * @param string $action Action.
	 * @param array<string,mixed> $args Query args.
	 * @return string
	 */
	private function action_url( $action, $args = array() ) {
		$args['scriptforge_action'] = $action;
		$args['_scriptforge_nonce'] = wp_create_nonce( 'scriptforge_' . $action );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * @param string $action Action token.
	 * @return void
	 */
	private function nonce( $action ) {
		echo '<input type="hidden" name="scriptforge_action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( 'scriptforge_' . $action, '_scriptforge_nonce' );
	}

	/**
	 * @param string $id Element id/name.
	 * @param string $label Label.
	 * @param string $value Current value.
	 * @param string $description Explanation.
	 * @param string $type Editor mime type.
	 * @return void
	 */
	private function code_field( $id, $label, $value, $description, $type ) {
		echo '<section class="scriptforge-card scriptforge-code-card"><label for="' . esc_attr( $id ) . '"><h2>' . esc_html( $label ) . '</h2></label><textarea class="large-text code scriptforge-code-editor" rows="10" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '">' . esc_textarea( $value ) . '</textarea><p class="description">' . esc_html( $description ) . '</p></section>';
	}

	/** @return array<string,string> */
	private function snippet_types() {
		return array(
			'html'      => __( 'HTML Snippet', 'scriptforge-snippets' ),
			'text'      => __( 'Text Snippet', 'scriptforge-snippets' ),
			'css'       => __( 'CSS Snippet', 'scriptforge-snippets' ),
			'js'        => __( 'JavaScript Snippet', 'scriptforge-snippets' ),
			'php'       => __( 'PHP Snippet', 'scriptforge-snippets' ),
			'universal' => __( 'Universal Snippet', 'scriptforge-snippets' ),
		);
	}

	/**
	 * @param string $type Type.
	 * @return string
	 */
	private function type_label( $type ) {
		$types = $this->snippet_types();
		return isset( $types[ $type ] ) ? $types[ $type ] : $type;
	}

	/** @return array<string,array<string,string>> */
	private function insertion_locations() {
		return array(
			__( 'Global', 'scriptforge-snippets' ) => array(
				'everywhere' => __( 'Run Everywhere (PHP only)', 'scriptforge-snippets' ),
				'frontend_only' => __( 'Frontend Only (PHP only)', 'scriptforge-snippets' ),
				'admin_only' => __( 'Admin Only (PHP only)', 'scriptforge-snippets' ),
				'frontend_conditional' => __( 'Frontend Conditional Logic (PHP only)', 'scriptforge-snippets' ),
				'on_demand' => __( 'On Demand / Manual execution', 'scriptforge-snippets' ),
				'site_wide_header' => __( 'Site Wide Header', 'scriptforge-snippets' ),
				'site_wide_body' => __( 'Site Wide Body', 'scriptforge-snippets' ),
				'site_wide_footer' => __( 'Site Wide Footer', 'scriptforge-snippets' ),
				'admin_head' => __( 'Admin Header', 'scriptforge-snippets' ),
				'admin_footer' => __( 'Admin Footer', 'scriptforge-snippets' ),
			),
			__( 'Page-Specific', 'scriptforge-snippets' ) => array(
				'before_post' => __( 'Before Post', 'scriptforge-snippets' ),
				'after_post' => __( 'After Post', 'scriptforge-snippets' ),
				'before_content' => __( 'Before Content', 'scriptforge-snippets' ),
				'after_content' => __( 'After Content', 'scriptforge-snippets' ),
				'before_paragraph' => __( 'Before Paragraph', 'scriptforge-snippets' ),
				'after_paragraph' => __( 'After Paragraph', 'scriptforge-snippets' ),
				'before_excerpt' => __( 'Before Excerpt', 'scriptforge-snippets' ),
				'after_excerpt' => __( 'After Excerpt', 'scriptforge-snippets' ),
				'archive_before_post' => __( 'Before Archive Post', 'scriptforge-snippets' ),
				'archive_after_post' => __( 'After Archive Post', 'scriptforge-snippets' ),
				'between_posts' => __( 'Between Posts', 'scriptforge-snippets' ),
			),
		);
	}

	/**
	 * @param string $location Location.
	 * @return string
	 */
	private function location_label( $location ) {
		foreach ( $this->insertion_locations() as $group ) {
			if ( isset( $group[ $location ] ) ) { return $group[ $location ]; }
		}
		return __( 'Shortcode', 'scriptforge-snippets' );
	}

	/** @return array<string,string> */
	private function condition_options() {
		return array(
			'logged_in' => __( 'User is logged in', 'scriptforge-snippets' ),
			'user_role' => __( 'User role', 'scriptforge-snippets' ),
			'page_type' => __( 'Type of page', 'scriptforge-snippets' ),
			'post_type' => __( 'Post type', 'scriptforge-snippets' ),
			'post_id' => __( 'Post or page ID', 'scriptforge-snippets' ),
			'page_template' => __( 'Page template', 'scriptforge-snippets' ),
			'post_author' => __( 'Post author ID', 'scriptforge-snippets' ),
			'post_meta' => __( 'Post meta value', 'scriptforge-snippets' ),
			'user_meta' => __( 'User meta value', 'scriptforge-snippets' ),
			'referrer' => __( 'Referrer URL', 'scriptforge-snippets' ),
			'page_url' => __( 'Page URL', 'scriptforge-snippets' ),
			'taxonomy' => __( 'Taxonomy archive', 'scriptforge-snippets' ),
			'taxonomy_term' => __( 'Taxonomy term ID', 'scriptforge-snippets' ),
			'device_type' => __( 'Device type', 'scriptforge-snippets' ),
			'weekday' => __( 'Weekday', 'scriptforge-snippets' ),
			'date_is' => __( 'Date', 'scriptforge-snippets' ),
		);
	}

	/**
	 * @param string $url Location.
	 * @return void
	 */
	private function redirect( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/** @return void */
	public function render_settings_page() {
		if ( ! $this->core->can( 'settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to change ScriptForge settings.', 'scriptforge-snippets' ) );
		}
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'general';
		if ( ! in_array( $view, array( 'general', 'errors', 'access' ), true ) ) { $view = 'general'; }
		$this->page_start( __( 'ScriptForge Settings', 'scriptforge-snippets' ), __( 'Configure how ScriptForge behaves across this website.', 'scriptforge-snippets' ) );
		$this->tabs( array( 'general' => __( 'General Settings', 'scriptforge-snippets' ), 'errors' => __( 'Error Handling', 'scriptforge-snippets' ), 'access' => __( 'Access Control', 'scriptforge-snippets' ) ), $view, 'scriptforge-settings' );
		echo '<form method="post" class="scriptforge-form">';
		$this->nonce( 'save_settings' );
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
		if ( 'general' === $view ) { $this->settings_general_fields(); }
		elseif ( 'errors' === $view ) { $this->settings_error_fields(); }
		else { $this->settings_access_fields(); }
		submit_button( __( 'Save Changes', 'scriptforge-snippets' ), 'primary', 'submit', false );
		echo '</form>';
		$this->page_end();
	}

	/** @return void */
	private function settings_general_fields() {
		$settings = $this->core->default_settings();
		foreach ( $settings as $key => $default ) { $settings[ $key ] = $this->core->get_setting( $key, $default ); }
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Mode and Interface', 'scriptforge-snippets' ) . '</h2>';
		$this->toggle_field( 'simple_mode', __( 'Headers & Footers mode', 'scriptforge-snippets' ), __( 'Show only the global Header & Footer page under Settings. This temporarily disables all managed snippets.', 'scriptforge-snippets' ), ! empty( $settings['simple_mode'] ) );
		echo '<label><strong>' . esc_html__( 'Editor Height', 'scriptforge-snippets' ) . '</strong><input type="number" min="100" max="2000" name="editor_height" value="' . absint( $settings['editor_height'] ) . '"> ';
		$this->checkbox( 'editor_height_auto', __( 'Auto height', 'scriptforge-snippets' ), ! empty( $settings['editor_height_auto'] ) );
		echo '<p class="description">' . esc_html__( 'Set a preferred editor height or allow it to grow with content.', 'scriptforge-snippets' ) . '</p></label>';
		$this->toggle_field( 'dark_mode', __( 'Dark Mode', 'scriptforge-snippets' ), __( 'Use a dark presentation across ScriptForge administration screens.', 'scriptforge-snippets' ), ! empty( $settings['dark_mode'] ) );
		$this->toggle_field( 'admin_bar_info', __( 'Admin Bar Info', 'scriptforge-snippets' ), __( 'Show which ScriptForge snippets are active on the viewed front-end page for authorized users.', 'scriptforge-snippets' ), ! empty( $settings['admin_bar_info'] ) );
		echo '</section><section class="scriptforge-card"><h2>' . esc_html__( 'Privacy & Lifecycle', 'scriptforge-snippets' ) . '</h2>';
		$this->toggle_field( 'usage_tracking', __( 'Allow Usage Tracking', 'scriptforge-snippets' ), __( 'Store no external analytics. This option is retained only for migration compatibility and is disabled by default.', 'scriptforge-snippets' ), ! empty( $settings['usage_tracking'] ) );
		$this->toggle_field( 'delete_data_on_uninstall', __( 'Delete All Data on Uninstall', 'scriptforge-snippets' ), __( 'Permanently remove ScriptForge snippets, settings, local templates, pixels, and virtual file content when the plugin is deleted.', 'scriptforge-snippets' ), ! empty( $settings['delete_data_on_uninstall'] ) );
		echo '</section>';
	}

	/** @return void */
	private function settings_error_fields() {
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Error Handling', 'scriptforge-snippets' ) . '</h2>';
		$this->toggle_field( 'error_logging', __( 'Error Logging', 'scriptforge-snippets' ), __( 'Record errors generated by PHP and universal snippets in protected ScriptForge log files and annotate the affected snippet.', 'scriptforge-snippets' ), $this->core->get_setting( 'error_logging', true ) );
		$this->toggle_field( 'disable_php', __( 'Disable PHP Snippets', 'scriptforge-snippets' ), __( 'Prevent PHP and universal snippet execution and hide their use from ordinary workflows. Existing snippets remain stored.', 'scriptforge-snippets' ), $this->core->get_setting( 'disable_php', false ) );
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=scriptforge-tools&view=logs' ) ) . '">' . esc_html__( 'View Error Logs', 'scriptforge-snippets' ) . '</a></p></section>';
	}

	/** @return void */
	private function settings_access_fields() {
		$access = $this->core->get_setting( 'access', array() );
		$roles = wp_roles()->roles;
		$areas = array( 'snippets' => __( 'Manage snippets and global scripts', 'scriptforge-snippets' ), 'php' => __( 'Create or edit PHP and universal snippets', 'scriptforge-snippets' ), 'pixels' => __( 'Manage conversion-pixel settings', 'scriptforge-snippets' ), 'files' => __( 'Manage virtual files', 'scriptforge-snippets' ), 'settings' => __( 'Change ScriptForge settings', 'scriptforge-snippets' ) );
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Access Control', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Administrators always retain full access. Select any additional WordPress roles that may manage each area.', 'scriptforge-snippets' ) . '</p>';
		foreach ( $areas as $area => $label ) {
			$selected = isset( $access[ $area ] ) && is_array( $access[ $area ] ) ? $access[ $area ] : array();
			echo '<label class="scriptforge-access-row"><strong>' . esc_html( $label ) . '</strong><select multiple name="access[' . esc_attr( $area ) . '][]" size="4">';
			foreach ( $roles as $role_key => $role ) { if ( 'administrator' !== $role_key ) { echo '<option value="' . esc_attr( $role_key ) . '" ' . selected( in_array( $role_key, $selected, true ), true, false ) . '>' . esc_html( translate_user_role( $role['name'] ) ) . '</option>'; } }
			echo '</select></label>';
		}
		echo '</section>';
	}

	/** @return void */
	private function save_settings() {
		if ( ! $this->core->can( 'settings' ) ) { $this->add_notice( 'error', __( 'You do not have permission to change settings.', 'scriptforge-snippets' ) ); return; }
		$view = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : 'general';
		if ( 'access' === $view ) {
			$access = array();
			if ( ! empty( $_POST['access'] ) && is_array( $_POST['access'] ) ) { foreach ( wp_unslash( $_POST['access'] ) as $area => $roles ) { $access[ sanitize_key( $area ) ] = is_array( $roles ) ? array_values( array_unique( array_map( 'sanitize_key', $roles ) ) ) : array(); } }
			$this->core->update_setting( 'access', $access );
		} elseif ( 'errors' === $view ) {
			$this->core->update_settings( array( 'error_logging' => ! empty( $_POST['error_logging'] ), 'disable_php' => ! empty( $_POST['disable_php'] ) ) );
		} else {
			$this->core->update_settings( array( 'simple_mode' => ! empty( $_POST['simple_mode'] ), 'editor_height_auto' => ! empty( $_POST['editor_height_auto'] ), 'editor_height' => isset( $_POST['editor_height'] ) ? max( 100, min( 2000, absint( $_POST['editor_height'] ) ) ) : 360, 'dark_mode' => ! empty( $_POST['dark_mode'] ), 'admin_bar_info' => ! empty( $_POST['admin_bar_info'] ), 'usage_tracking' => ! empty( $_POST['usage_tracking'] ), 'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ) ) );
		}
		$this->add_notice( 'success', __( 'Settings saved.', 'scriptforge-snippets' ) );
		if ( ! empty( $_POST['simple_mode'] ) && 'general' === $view ) { $this->redirect( admin_url( 'options-general.php?page=scriptforge-global&message=saved' ) ); }
		$this->redirect( admin_url( 'admin.php?page=scriptforge-settings&view=' . rawurlencode( $view ) ) );
	}

	/** @return void */
	public function render_pixels_page() {
		if ( ! $this->core->can( 'pixels' ) ) { wp_die( esc_html__( 'You do not have permission to manage conversion pixels.', 'scriptforge-snippets' ) ); }
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'facebook';
		$tabs = array( 'facebook' => 'Facebook', 'google' => 'Google', 'pinterest' => 'Pinterest', 'tiktok' => 'TikTok', 'snapchat' => 'Snapchat', 'openai' => 'OpenAI', 'click_tracking' => __( 'Click Tracking', 'scriptforge-snippets' ) );
		if ( ! isset( $tabs[ $view ] ) ) { $view = 'facebook'; }
		$options = wp_parse_args( get_option( 'scriptforge_pixel_options', array() ), $this->default_pixel_options() );
		$this->page_start( __( 'Conversion Pixels', 'scriptforge-snippets' ), __( 'Configure client-side tags and conversion-event settings without manually editing tracking code.', 'scriptforge-snippets' ) );
		$this->tabs( $tabs, $view, 'scriptforge-pixels' );
		echo '<form method="post" class="scriptforge-form">'; $this->nonce( 'save_pixels' ); echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
		if ( 'facebook' === $view ) { $this->pixel_fields( __( 'Facebook Pixel', 'scriptforge-snippets' ), array( 'facebook_pixel_id' => array( __( 'Facebook Pixel ID', 'scriptforge-snippets' ), false ), 'facebook_pixel_api_token' => array( __( 'Conversions API Token', 'scriptforge-snippets' ), true ) ), $options, 'facebook_pixel_events' ); }
		elseif ( 'google' === $view ) { $this->pixel_fields( __( 'Google Analytics & Ads Tracking', 'scriptforge-snippets' ), array( 'google_analytics_id' => array( __( 'Google Analytics ID', 'scriptforge-snippets' ), false ), 'google_ads_id' => array( __( 'Google Ads Tag ID', 'scriptforge-snippets' ), false ), 'google_ads_label' => array( __( 'Ads Conversion Label', 'scriptforge-snippets' ), false ) ), $options, 'google_pixel_events' ); }
		elseif ( 'pinterest' === $view ) { $this->pixel_fields( __( 'Pinterest Tag', 'scriptforge-snippets' ), array( 'pinterest_id' => array( __( 'Tag ID', 'scriptforge-snippets' ), false ), 'pinterest_ad_account_id' => array( __( 'Ad Account ID', 'scriptforge-snippets' ), false ), 'pinterest_conversion_token' => array( __( 'Conversion Access Token', 'scriptforge-snippets' ), true ) ), $options, 'pinterest_pixel_events' ); }
		elseif ( 'tiktok' === $view ) { $this->pixel_fields( __( 'TikTok Pixel', 'scriptforge-snippets' ), array( 'tiktok_pixel_id' => array( __( 'Pixel ID', 'scriptforge-snippets' ), false ), 'tiktok_access_token' => array( __( 'Events API Access Token', 'scriptforge-snippets' ), true ) ), $options, 'tiktok_pixel_events' ); }
		elseif ( 'snapchat' === $view ) { $this->pixel_fields( __( 'Snapchat Pixel', 'scriptforge-snippets' ), array( 'snapchat_pixel_id' => array( __( 'Snap Pixel ID', 'scriptforge-snippets' ), false ), 'snapchat_pixel_api_token' => array( __( 'Conversions API Token', 'scriptforge-snippets' ), true ) ), $options, 'snapchat_pixel_events' ); }
		elseif ( 'openai' === $view ) { $this->pixel_fields( __( 'OpenAI Ads Measurement Pixel', 'scriptforge-snippets' ), array( 'openai_pixel_id' => array( __( 'OpenAI Pixel ID', 'scriptforge-snippets' ), false ), 'openai_pixel_api_key' => array( __( 'OpenAI Conversion Key', 'scriptforge-snippets' ), true ) ), $options, 'openai_pixel_events' ); }
		else { $this->click_tracking_fields( $options ); }
		submit_button( __( 'Save Changes', 'scriptforge-snippets' ), 'primary', 'submit', false ); echo '</form>';
		$this->page_end();
	}

	/** @return array<string,mixed> */
	private function default_pixel_options() { return array( 'facebook_pixel_events' => array( 'page_view' => true ), 'google_pixel_events' => array( 'page_view' => true ), 'pinterest_pixel_events' => array(), 'tiktok_pixel_events' => array(), 'snapchat_pixel_events' => array( 'page_view' => true ), 'openai_pixel_events' => array( 'page_view' => true ), 'click_tracking' => array() ); }

	/** @return void */
	private function pixel_fields( $title, $fields, $options, $event_key ) {
		echo '<section class="scriptforge-card"><h2>' . esc_html( $title ) . '</h2>';
		foreach ( $fields as $key => $field ) { echo '<label class="scriptforge-field"><strong>' . esc_html( $field[0] ) . '</strong><input class="regular-text" type="' . ( $field[1] ? 'password' : 'text' ) . '" name="pixels[' . esc_attr( $key ) . ']" value="' . esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' ) . '"></label>'; }
		echo '<h3>' . esc_html__( 'Events', 'scriptforge-snippets' ) . '</h3><div class="scriptforge-checkbox-grid">';
		foreach ( array( 'page_view' => __( 'Page View', 'scriptforge-snippets' ), 'view_content' => __( 'View Content', 'scriptforge-snippets' ), 'add_to_cart' => __( 'Add to Cart', 'scriptforge-snippets' ), 'begin_checkout' => __( 'Begin Checkout', 'scriptforge-snippets' ), 'purchase' => __( 'Purchase', 'scriptforge-snippets' ), 'conversion' => __( 'Conversion', 'scriptforge-snippets' ) ) as $event => $label ) { echo '<label><input type="checkbox" name="pixels[' . esc_attr( $event_key ) . '][' . esc_attr( $event ) . ']" value="1" ' . checked( ! empty( $options[ $event_key ][ $event ] ), true, false ) . '> ' . esc_html( $label ) . '</label>'; }
		echo '</div><p class="description">' . esc_html__( 'Storefront event hooks can be used with a compatible commerce extension. Base tags also work with any manually configured custom snippet.', 'scriptforge-snippets' ) . '</p></section>';
	}

	/** @return void */
	private function click_tracking_fields( $options ) {
		$events = isset( $options['click_tracking'] ) && is_array( $options['click_tracking'] ) ? $options['click_tracking'] : array();
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Custom Click Tracking', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Create selector-based click events. Each event dispatches a browser CustomEvent for installed tracking tags or custom JavaScript to consume.', 'scriptforge-snippets' ) . '</p><div id="scriptforge-click-events">';
		foreach ( $events as $index => $event ) { $this->click_event_row( $index, $event ); }
		echo '</div><button type="button" class="button scriptforge-add-click-event">' . esc_html__( 'Add Click Event', 'scriptforge-snippets' ) . '</button></section>';
	}

	/** @return void */
	private function click_event_row( $index, $event ) { echo '<div class="scriptforge-repeater-row"><input name="pixels[click_tracking][' . absint( $index ) . '][selector]" value="' . esc_attr( isset( $event['selector'] ) ? $event['selector'] : '' ) . '" placeholder=".cta-button"><input name="pixels[click_tracking][' . absint( $index ) . '][event]" value="' . esc_attr( isset( $event['event'] ) ? $event['event'] : '' ) . '" placeholder="signup_click"><button type="button" class="button-link-delete scriptforge-remove-row">' . esc_html__( 'Remove', 'scriptforge-snippets' ) . '</button></div>'; }

	/** @return void */
	private function save_pixels() {
		if ( ! $this->core->can( 'pixels' ) ) { $this->add_notice( 'error', __( 'You do not have permission to save pixels.', 'scriptforge-snippets' ) ); return; }
		$raw = isset( $_POST['pixels'] ) && is_array( $_POST['pixels'] ) ? wp_unslash( $_POST['pixels'] ) : array(); $options = $this->default_pixel_options();
		foreach ( array( 'facebook_pixel_id', 'facebook_pixel_api_token', 'google_analytics_id', 'google_ads_id', 'google_ads_label', 'pinterest_id', 'pinterest_ad_account_id', 'pinterest_conversion_token', 'tiktok_pixel_id', 'tiktok_access_token', 'snapchat_pixel_id', 'snapchat_pixel_api_token', 'openai_pixel_id', 'openai_pixel_api_key' ) as $key ) { $options[ $key ] = isset( $raw[ $key ] ) ? sanitize_text_field( $raw[ $key ] ) : ''; }
		foreach ( array( 'facebook_pixel_events', 'google_pixel_events', 'pinterest_pixel_events', 'tiktok_pixel_events', 'snapchat_pixel_events', 'openai_pixel_events' ) as $key ) { $options[ $key ] = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? array_fill_keys( array_map( 'sanitize_key', array_keys( $raw[ $key ] ) ), true ) : array(); }
		$options['click_tracking'] = array(); if ( ! empty( $raw['click_tracking'] ) && is_array( $raw['click_tracking'] ) ) { foreach ( $raw['click_tracking'] as $event ) { if ( ! empty( $event['selector'] ) && ! empty( $event['event'] ) ) { $options['click_tracking'][] = array( 'selector' => sanitize_text_field( $event['selector'] ), 'event' => sanitize_key( $event['event'] ) ); } } }
		update_option( 'scriptforge_pixel_options', $options ); $this->add_notice( 'success', __( 'Pixel settings saved.', 'scriptforge-snippets' ) ); $view = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : 'facebook'; $this->redirect( admin_url( 'admin.php?page=scriptforge-pixels&view=' . rawurlencode( $view ) ) );
	}

	/** @return void */
	public function render_files_page() {
		if ( ! $this->core->can( 'files' ) ) { wp_die( esc_html__( 'You do not have permission to manage virtual files.', 'scriptforge-snippets' ) ); }
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'adstxt'; $tabs = array( 'adstxt' => 'ads.txt', 'appadstxt' => 'app-ads.txt', 'serviceworkerjs' => 'service-worker.js', 'robotstxt' => 'robots.txt' ); if ( ! isset( $tabs[ $view ] ) ) { $view = 'adstxt'; }
		$files = get_option( 'scriptforge_files', array() ); $value = isset( $files[ $view ] ) ? $files[ $view ] : array( 'enabled' => false, 'content' => '' );
		$this->page_start( __( 'File Editor', 'scriptforge-snippets' ), __( 'Create virtual site files dynamically from WordPress without FTP or a physical server file.', 'scriptforge-snippets' ) ); $this->tabs( $tabs, $view, 'scriptforge-files' );
		echo '<form method="post" class="scriptforge-form">'; $this->nonce( 'save_file' ); echo '<input type="hidden" name="file_key" value="' . esc_attr( $view ) . '"><section class="scriptforge-card"><h2>' . esc_html( $tabs[ $view ] ) . ' ' . esc_html__( 'Editor', 'scriptforge-snippets' ) . '</h2>';
		$this->toggle_field( 'file_enabled', __( 'Enable file output', 'scriptforge-snippets' ), sprintf( __( 'Serve dynamic content at /%s.', 'scriptforge-snippets' ), $tabs[ $view ] ), ! empty( $value['enabled'] ) );
		$this->code_field( 'file_content', __( 'File content', 'scriptforge-snippets' ), isset( $value['content'] ) ? $value['content'] : '', __( 'This content is stored in the WordPress database and served dynamically.', 'scriptforge-snippets' ), 'text' );
		if ( 'robotstxt' === $view ) { echo '<p class="description">' . esc_html__( 'Robots content is appended to WordPress and other plugins’ generated robots.txt output.', 'scriptforge-snippets' ) . '</p>'; }
		echo '<p><a class="button" target="_blank" href="' . esc_url( home_url( '/' . $tabs[ $view ] ) ) . '">' . esc_html__( 'View File', 'scriptforge-snippets' ) . '</a></p></section>'; submit_button( __( 'Save Changes', 'scriptforge-snippets' ), 'primary', 'submit', false ); echo '</form>'; $this->page_end();
	}

	/** @return void */
	private function save_virtual_file() {
		if ( ! $this->core->can( 'files' ) ) { $this->add_notice( 'error', __( 'You do not have permission to save files.', 'scriptforge-snippets' ) ); return; }
		$key = isset( $_POST['file_key'] ) ? sanitize_key( wp_unslash( $_POST['file_key'] ) ) : ''; if ( ! in_array( $key, array( 'adstxt', 'appadstxt', 'serviceworkerjs', 'robotstxt' ), true ) ) { $this->add_notice( 'error', __( 'Invalid virtual file selected.', 'scriptforge-snippets' ) ); return; }
		$files = get_option( 'scriptforge_files', array() ); $files[ $key ] = array( 'enabled' => ! empty( $_POST['file_enabled'] ), 'content' => isset( $_POST['file_content'] ) ? wp_unslash( $_POST['file_content'] ) : '' ); update_option( 'scriptforge_files', $files ); flush_rewrite_rules(); $this->add_notice( 'success', __( 'Virtual file saved.', 'scriptforge-snippets' ) ); $this->redirect( admin_url( 'admin.php?page=scriptforge-files&view=' . rawurlencode( $key ) ) );
	}

	/**
	 * @param string $name Input name.
	 * @param string $label Label.
	 * @param bool   $checked Checked state.
	 * @return void
	 */
	private function checkbox( $name, $label, $checked ) { echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '> ' . esc_html( $label ) . '</label>'; }

	/**
	 * @param string $name Input name.
	 * @param string $label Label.
	 * @param string $description Description.
	 * @param bool   $checked State.
	 * @return void
	 */
	private function toggle_field( $name, $label, $description, $checked ) { echo '<label class="scriptforge-toggle-field"><span><strong>' . esc_html( $label ) . '</strong><small>' . esc_html( $description ) . '</small></span><span class="scriptforge-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '><span></span></span></label>'; }

	/**
	 * @param bool $from_editor Render the library in Add Snippet context.
	 * @return void
	 */
	public function render_library_page( $from_editor = false ) {
		if ( ! $this->core->can( 'snippets' ) ) { wp_die( esc_html__( 'You do not have permission to use the library.', 'scriptforge-snippets' ) ); }
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'snippets';
		if ( ! in_array( $view, array( 'snippets', 'my_library', 'favorites' ), true ) ) { $view = 'snippets'; }
		$this->page_start( $from_editor ? __( 'Add Snippet', 'scriptforge-snippets' ) : __( 'Snippet Library', 'scriptforge-snippets' ), $from_editor ? __( 'Start from a local template, generate a snippet, or build your own.', 'scriptforge-snippets' ) : __( 'Browse reusable local templates and starter snippets.', 'scriptforge-snippets' ), array( array( 'url' => admin_url( 'admin.php?page=scriptforge-snippet&custom=1' ), 'label' => __( 'Create Custom Snippet', 'scriptforge-snippets' ), 'class' => 'button-primary' ), array( 'url' => admin_url( 'admin.php?page=scriptforge-generator' ), 'label' => __( 'Snippet Generators', 'scriptforge-snippets' ) ) ) );
		$this->tabs( array( 'snippets' => __( 'Snippets', 'scriptforge-snippets' ), 'my_library' => __( 'My Library', 'scriptforge-snippets' ), 'favorites' => __( 'My Favorites', 'scriptforge-snippets' ) ), $view, 'scriptforge-library' );
		if ( 'snippets' === $view ) { $this->library_cards( $this->starter_library(), false ); }
		elseif ( 'my_library' === $view ) { $this->library_save_form(); $this->library_cards( $this->local_library(), true ); }
		else { $this->render_favorites(); }
		$this->page_end();
	}

	/** @return void */
	private function render_favorites() {
		$library = $this->local_library();
		$favorites = array_filter( $library, function( $item ) { return ! empty( $item['favorite'] ); } );
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'My Favorites', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Star locally saved templates to keep frequently reused snippets together.', 'scriptforge-snippets' ) . '</p></section>';
		$this->library_cards( $favorites, true );
	}

	/**
	 * @param array<int,array<string,mixed>> $items Template collection.
	 * @param bool $is_local Whether templates can be deleted.
	 * @return void
	 */
	private function library_cards( $items, $is_local ) {
		if ( empty( $items ) ) { echo '<div class="scriptforge-empty"><p>' . esc_html__( 'No templates found here yet.', 'scriptforge-snippets' ) . '</p></div>'; return; }
		echo '<div class="scriptforge-library-grid">';
		foreach ( $items as $key => $item ) {
			$install = add_query_arg( array( 'page' => 'scriptforge-install-library', 'source' => $is_local ? 'local' : 'starter', 'key' => rawurlencode( $key ) ), admin_url( 'admin.php' ) );
			echo '<article class="scriptforge-library-card"><span class="scriptforge-type-pill">' . esc_html( $this->type_label( $item['type'] ) ) . '</span><h2>' . esc_html( $item['title'] ) . '</h2><p>' . esc_html( $item['description'] ) . '</p><div><a class="button button-primary" href="' . esc_url( $install ) . '">' . esc_html__( 'Use Snippet', 'scriptforge-snippets' ) . '</a>';
			if ( $is_local ) { $delete = $this->action_url( 'delete_template', array( 'page' => 'scriptforge-library', 'template_key' => $key ) ); echo ' <a class="button-link-delete" href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'scriptforge-snippets' ) . '</a>'; }
			echo '</div></article>';
		}
		echo '</div>';
	}

	/** @return void */
	private function library_save_form() {
		echo '<details class="scriptforge-card"><summary><strong>' . esc_html__( 'Save a Local Library Template', 'scriptforge-snippets' ) . '</strong></summary><form method="post" class="scriptforge-template-form">';
		$this->nonce( 'save_library_template' );
		echo '<label><strong>' . esc_html__( 'Title', 'scriptforge-snippets' ) . '</strong><input required name="template_title"></label><label><strong>' . esc_html__( 'Description', 'scriptforge-snippets' ) . '</strong><input required name="template_description"></label><label><strong>' . esc_html__( 'Code Type', 'scriptforge-snippets' ) . '</strong><select name="template_type">';
		foreach ( $this->snippet_types() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; }
		echo '</select></label><label><strong>' . esc_html__( 'Default Location', 'scriptforge-snippets' ) . '</strong><select name="template_location"><option value="">' . esc_html__( 'Shortcode / Manual', 'scriptforge-snippets' ) . '</option>';
		foreach ( $this->insertion_locations() as $group => $locations ) { echo '<optgroup label="' . esc_attr( $group ) . '">'; foreach ( $locations as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; } echo '</optgroup>'; }
		echo '</select></label><label><strong>' . esc_html__( 'Template Code', 'scriptforge-snippets' ) . '</strong><textarea required name="template_code" rows="8"></textarea></label><label><input type="checkbox" name="template_favorite" value="1"> ' . esc_html__( 'Add to favorites', 'scriptforge-snippets' ) . '</label><p><button class="button button-secondary">' . esc_html__( 'Save Template', 'scriptforge-snippets' ) . '</button></p></form></details>';
	}

	/** @return array<string,array<string,mixed>> */
	private function starter_library() {
		return array(
			'custom-css' => array( 'title' => __( 'Custom CSS', 'scriptforge-snippets' ), 'description' => __( 'Start with a clean CSS style snippet that loads site-wide in the header.', 'scriptforge-snippets' ), 'type' => 'css', 'location' => 'site_wide_header', 'code' => "/* Add site-wide CSS here */\n" ),
			'analytics-placeholder' => array( 'title' => __( 'Analytics Tracking Script', 'scriptforge-snippets' ), 'description' => __( 'A site-wide header HTML placeholder for a tracking provider’s supplied script.', 'scriptforge-snippets' ), 'type' => 'html', 'location' => 'site_wide_header', 'code' => "<!-- Paste your analytics tracking tag here -->\n" ),
			'disable-comments' => array( 'title' => __( 'Disable Comments Site-wide', 'scriptforge-snippets' ), 'description' => __( 'Disable support for comments and pingbacks on existing and future content.', 'scriptforge-snippets' ), 'type' => 'php', 'location' => 'everywhere', 'code' => "add_action( 'admin_init', function () {\n\tforeach ( get_post_types() as \$post_type ) {\n\t\tif ( post_type_supports( \$post_type, 'comments' ) ) {\n\t\t\tremove_post_type_support( \$post_type, 'comments' );\n\t\t\tremove_post_type_support( \$post_type, 'trackbacks' );\n\t\t}\n\t}\n} );" ),
			'allow-svg' => array( 'title' => __( 'Allow SVG Uploads', 'scriptforge-snippets' ), 'description' => __( 'Permit SVG files in the WordPress media uploader for users who may upload files.', 'scriptforge-snippets' ), 'type' => 'php', 'location' => 'everywhere', 'code' => "add_filter( 'upload_mimes', function ( \$mimes ) {\n\t\$mimes['svg'] = 'image/svg+xml';\n\treturn \$mimes;\n} );" ),
			'banner' => array( 'title' => __( 'Reusable Content Banner', 'scriptforge-snippets' ), 'description' => __( 'A text snippet ready for manual placement through a shortcode.', 'scriptforge-snippets' ), 'type' => 'text', 'location' => '', 'code' => '<div class="site-notice"><strong>Important notice</strong><p>Add your message here.</p></div>' ),
		);
	}

	/** @return array<string,array<string,mixed>> */
	private function local_library() { $library = get_option( 'scriptforge_library', array() ); return is_array( $library ) ? $library : array(); }

	/** @return void */
	public function render_library_install_page() {
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : 'starter'; $key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; $items = 'local' === $source ? $this->local_library() : $this->starter_library();
		if ( ! isset( $items[ $key ] ) ) { wp_die( esc_html__( 'This library item could not be found.', 'scriptforge-snippets' ) ); }
		$item = $items[ $key ]; $this->page_start( __( 'Confirm Snippet Installation', 'scriptforge-snippets' ), __( 'Review the snippet before it is added to your workspace.', 'scriptforge-snippets' ) );
		echo '<section class="scriptforge-card"><h2>' . esc_html( $item['title'] ) . '</h2><p>' . esc_html( $item['description'] ) . '</p><pre class="scriptforge-preview-code">' . esc_html( $item['code'] ) . '</pre><form method="post">'; $this->nonce( 'save_snippet' );
		echo '<input type="hidden" name="title" value="' . esc_attr( $item['title'] ) . '"><input type="hidden" name="type" value="' . esc_attr( $item['type'] ) . '"><input type="hidden" name="location" value="' . esc_attr( $item['location'] ) . '"><input type="hidden" name="auto_insert" value="' . ( ! empty( $item['location'] ) ? '1' : '0' ) . '"><textarea class="screen-reader-text" name="code">' . esc_textarea( $item['code'] ) . '</textarea><input type="hidden" name="priority" value="10"><input type="hidden" name="device_type" value="any"><button class="button button-primary">' . esc_html__( 'Install as Inactive Snippet', 'scriptforge-snippets' ) . '</button></form></section>'; $this->page_end();
	}

	/** @return void */
	private function save_library_template() {
		if ( ! $this->core->can( 'snippets' ) ) { return; }
		$library = $this->local_library(); $key = sanitize_title( isset( $_POST['template_title'] ) ? wp_unslash( $_POST['template_title'] ) : '' ); if ( empty( $key ) ) { $this->add_notice( 'error', __( 'A template title is required.', 'scriptforge-snippets' ) ); return; }
		$library[ $key ] = array( 'title' => sanitize_text_field( wp_unslash( $_POST['template_title'] ) ), 'description' => sanitize_text_field( wp_unslash( $_POST['template_description'] ) ), 'type' => sanitize_key( wp_unslash( $_POST['template_type'] ) ), 'location' => sanitize_key( wp_unslash( $_POST['template_location'] ) ), 'code' => wp_unslash( $_POST['template_code'] ), 'favorite' => ! empty( $_POST['template_favorite'] ) ); update_option( 'scriptforge_library', $library ); $this->add_notice( 'success', __( 'Template saved to My Library.', 'scriptforge-snippets' ) ); $this->redirect( admin_url( 'admin.php?page=scriptforge-library&view=my_library' ) );
	}

	/** @return void */
	private function delete_library_template() {
		$library = $this->local_library(); $key = isset( $_REQUEST['template_key'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['template_key'] ) ) : ''; if ( isset( $library[ $key ] ) ) { unset( $library[ $key ] ); update_option( 'scriptforge_library', $library ); $this->add_notice( 'success', __( 'Template deleted.', 'scriptforge-snippets' ) ); } $this->redirect( admin_url( 'admin.php?page=scriptforge-library&view=my_library' ) );
	}

	/** @return void */
	public function render_tools_page() {
		if ( ! $this->core->can( 'snippets' ) ) { wp_die( esc_html__( 'You do not have permission to access the tools page.', 'scriptforge-snippets' ) ); }
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'import';
		$tabs = array( 'import' => __( 'Import', 'scriptforge-snippets' ), 'export' => __( 'Export', 'scriptforge-snippets' ), 'system' => __( 'System Info', 'scriptforge-snippets' ), 'logs' => __( 'Logs', 'scriptforge-snippets' ) );
		if ( ! isset( $tabs[ $view ] ) ) { $view = 'import'; }
		$this->page_start( __( 'Tools', 'scriptforge-snippets' ), __( 'Import, export, diagnose, and maintain ScriptForge data.', 'scriptforge-snippets' ) ); $this->tabs( $tabs, $view, 'scriptforge-tools' );
		if ( 'import' === $view ) { $this->tools_import_view(); }
		elseif ( 'export' === $view ) { $this->tools_export_view(); }
		elseif ( 'system' === $view ) { $this->tools_system_view(); }
		else { $this->tools_logs_view(); }
		$this->page_end();
	}

	/** @return void */
	private function tools_import_view() {
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Import Code Snippets', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Upload a ScriptForge JSON export. Exports from compatible code-snippet plugins are also recognized when they contain a title, code, and code-type field.', 'scriptforge-snippets' ) . '</p><form method="post" enctype="multipart/form-data">';
		$this->nonce( 'import_snippets' ); echo '<input type="file" accept=".json,application/json" name="snippet_file" required><p><label><input type="checkbox" name="activate_imported" value="1"> ' . esc_html__( 'Activate imported snippets', 'scriptforge-snippets' ) . '</label></p><button class="button button-primary">' . esc_html__( 'Import Snippets', 'scriptforge-snippets' ) . '</button></form></section>';
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Migration Notes', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'ScriptForge imports its own portable format and maps common fields used by headers/footers and code-snippet exports. Imported items are always created as new ScriptForge snippets, leaving the original plugin’s data untouched.', 'scriptforge-snippets' ) . '</p></section>';
	}

	/** @return void */
	private function tools_export_view() {
		$types = $this->snippet_types(); $tags = get_terms( array( 'taxonomy' => 'scriptforge_tag', 'hide_empty' => false ) );
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Export Code Snippets', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Download a portable JSON file containing the selected snippets and their ScriptForge settings.', 'scriptforge-snippets' ) . '</p><form method="post">'; $this->nonce( 'export_snippets' );
		echo '<label><strong>' . esc_html__( 'Status', 'scriptforge-snippets' ) . '</strong><select name="export_status"><option value="all">' . esc_html__( 'All', 'scriptforge-snippets' ) . '</option><option value="publish">' . esc_html__( 'Active', 'scriptforge-snippets' ) . '</option><option value="draft">' . esc_html__( 'Inactive', 'scriptforge-snippets' ) . '</option></select></label><fieldset><legend><strong>' . esc_html__( 'Code types', 'scriptforge-snippets' ) . '</strong></legend>';
		foreach ( $types as $key => $label ) { echo '<label><input type="checkbox" name="export_types[]" value="' . esc_attr( $key ) . '"> ' . esc_html( $label ) . '</label> '; }
		echo '</fieldset><fieldset><legend><strong>' . esc_html__( 'Tags', 'scriptforge-snippets' ) . '</strong></legend>';
		if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) { foreach ( $tags as $tag ) { echo '<label><input type="checkbox" name="export_tags[]" value="' . absint( $tag->term_id ) . '"> ' . esc_html( $tag->name ) . ' (' . absint( $tag->count ) . ')</label> '; } } else { echo '<p>' . esc_html__( 'No tags available.', 'scriptforge-snippets' ) . '</p>'; }
		echo '</fieldset><p><button class="button button-primary">' . esc_html__( 'Export Snippets', 'scriptforge-snippets' ) . '</button></p></form></section>';
	}

	/** @return void */
	private function tools_system_view() {
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'System Information', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Copy this information when diagnosing a compatibility issue.', 'scriptforge-snippets' ) . '</p><textarea class="large-text code" rows="24" readonly>' . esc_textarea( $this->system_info() ) . '</textarea></section>';
	}

	/** @return string */
	private function system_info() {
		global $wpdb; $theme = wp_get_theme(); $uploads = wp_upload_dir();
		$lines = array( '### Begin ScriptForge System Info ###', '', '-- Site --', 'Site URL: ' . site_url(), 'Home URL: ' . home_url(), 'Multisite: ' . ( is_multisite() ? 'Yes' : 'No' ), '', '-- WordPress --', 'WordPress: ' . get_bloginfo( 'version' ), 'PHP: ' . PHP_VERSION, 'MySQL: ' . $wpdb->db_version(), 'Locale: ' . get_locale(), 'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ), 'Permalinks: ' . ( get_option( 'permalink_structure' ) ? get_option( 'permalink_structure' ) : 'Default' ), '', '-- Server --', 'Memory limit: ' . ini_get( 'memory_limit' ), 'Upload max filesize: ' . ini_get( 'upload_max_filesize' ), 'Post max size: ' . ini_get( 'post_max_size' ), 'Max execution time: ' . ini_get( 'max_execution_time' ), 'cURL: ' . ( function_exists( 'curl_init' ) ? 'Supported' : 'Not supported' ), '', '-- Paths --', 'Uploads: ' . $uploads['basedir'], 'Active plugins: ' . implode( ', ', (array) get_option( 'active_plugins', array() ) ), '', '### End ScriptForge System Info ###' );
		return implode( "\n", $lines );
	}

	/** @return void */
	private function tools_logs_view() {
		$upload = wp_upload_dir(); $directory = trailingslashit( $upload['basedir'] ) . 'scriptforge-logs'; $logs = glob( $directory . '/*.log' );
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Error Logs', 'scriptforge-snippets' ) . '</h2>';
		if ( empty( $logs ) ) { echo '<p>' . esc_html__( 'No ScriptForge error logs were found. Enable logging in Settings → Error Handling to capture future PHP or universal-snippet errors.', 'scriptforge-snippets' ) . '</p>'; }
		else { $selected = isset( $_GET['log'] ) ? basename( sanitize_file_name( wp_unslash( $_GET['log'] ) ) ) : basename( $logs[0] ); $path = trailingslashit( $directory ) . $selected; if ( ! in_array( $path, $logs, true ) ) { $path = $logs[0]; $selected = basename( $path ); }
			echo '<form method="get"><input type="hidden" name="page" value="scriptforge-tools"><input type="hidden" name="view" value="logs"><select name="log">'; foreach ( $logs as $log ) { $name = basename( $log ); echo '<option ' . selected( $selected, $name, false ) . ' value="' . esc_attr( $name ) . '">' . esc_html( $name ) . '</option>'; } echo '</select> <button class="button">' . esc_html__( 'View', 'scriptforge-snippets' ) . '</button></form>';
			$delete = $this->action_url( 'delete_log', array( 'page' => 'scriptforge-tools', 'view' => 'logs', 'log' => $selected ) ); echo '<p><a class="button-link-delete" href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete this log', 'scriptforge-snippets' ) . '</a></p><pre class="scriptforge-preview-code">' . esc_html( is_readable( $path ) ? file_get_contents( $path ) : '' ) . '</pre>'; }
		echo '</section>';
	}

	/** @return void */
	private function import_snippets() {
		if ( empty( $_FILES['snippet_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['snippet_file']['tmp_name'] ) ) { $this->add_notice( 'error', __( 'Please choose a JSON export file.', 'scriptforge-snippets' ) ); return; }
		$name = isset( $_FILES['snippet_file']['name'] ) ? sanitize_file_name( $_FILES['snippet_file']['name'] ) : ''; if ( 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) { $this->add_notice( 'error', __( 'The selected file must be a .json export.', 'scriptforge-snippets' ) ); return; }
		$content = file_get_contents( $_FILES['snippet_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$items = json_decode( preg_replace( '/^\xEF\xBB\xBF/', '', $content ), true ); if ( ! is_array( $items ) ) { $this->add_notice( 'error', __( 'The file does not contain a valid JSON snippet export.', 'scriptforge-snippets' ) ); return; }
		$count = 0; foreach ( $items as $item ) { if ( ! is_array( $item ) ) { continue; } $type = isset( $item['type'] ) ? $item['type'] : ( isset( $item['code_type'] ) ? $item['code_type'] : 'html' ); $snippet = new ScriptForge_Snippet( array( 'title' => isset( $item['title'] ) ? $item['title'] : ( isset( $item['post_title'] ) ? $item['post_title'] : '' ), 'code' => isset( $item['code'] ) ? $item['code'] : ( isset( $item['post_content'] ) ? $item['post_content'] : '' ), 'type' => $type, 'location' => isset( $item['location'] ) ? $item['location'] : '', 'active' => ! empty( $_POST['activate_imported'] ) ? true : ! empty( $item['active'] ), 'auto_insert' => ! empty( $item['auto_insert'] ), 'insert_number' => isset( $item['insert_number'] ) ? $item['insert_number'] : 1, 'conditions_enabled' => ! empty( $item['conditions_enabled'] ) || ! empty( $item['use_rules'] ), 'conditions' => isset( $item['conditions'] ) ? $item['conditions'] : ( isset( $item['rules'] ) ? $item['rules'] : array() ), 'priority' => isset( $item['priority'] ) ? $item['priority'] : 10, 'note' => isset( $item['note'] ) ? $item['note'] : '', 'tags' => isset( $item['tags'] ) && is_array( $item['tags'] ) ? $item['tags'] : array(), 'custom_shortcode' => isset( $item['custom_shortcode'] ) ? $item['custom_shortcode'] : '', 'shortcode_attributes' => isset( $item['shortcode_attributes'] ) ? $item['shortcode_attributes'] : array(), 'device_type' => isset( $item['device_type'] ) ? $item['device_type'] : 'any', 'schedule' => isset( $item['schedule'] ) ? $item['schedule'] : array() ) ); $result = $snippet->save(); if ( ! is_wp_error( $result ) ) { $count++; } }
		$this->add_notice( 'success', sprintf( _n( '%d snippet imported.', '%d snippets imported.', $count, 'scriptforge-snippets' ), $count ) ); $this->redirect( admin_url( 'admin.php?page=scriptforge-tools&view=import' ) );
	}

	/** @return void */
	private function export_snippets() {
		$status = isset( $_POST['export_status'] ) ? sanitize_key( wp_unslash( $_POST['export_status'] ) ) : 'all'; $args = array( 'post_type' => 'scriptforge_snippet', 'post_status' => 'all' === $status ? array( 'publish', 'draft' ) : $status, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'DESC' );
		$tax = array(); if ( ! empty( $_POST['export_types'] ) ) { $tax[] = array( 'taxonomy' => 'scriptforge_type', 'field' => 'slug', 'terms' => array_map( 'sanitize_key', wp_unslash( $_POST['export_types'] ) ) ); } if ( ! empty( $_POST['export_tags'] ) ) { $tax[] = array( 'taxonomy' => 'scriptforge_tag', 'field' => 'term_id', 'terms' => array_map( 'absint', $_POST['export_tags'] ) ); } if ( $tax ) { $args['tax_query'] = $tax; }
		$items = get_posts( $args ); $export = array(); foreach ( $items as $post ) { $export[] = ( new ScriptForge_Snippet( $post ) )->export_data(); }
		nocache_headers(); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Content-Disposition: attachment; filename=scriptforge-snippets-' . gmdate( 'Y-m-d' ) . '.json' ); echo wp_json_encode( $export, JSON_PRETTY_PRINT ); exit;
	}

	/** @return void */
	private function delete_log() {
		$upload = wp_upload_dir(); $directory = trailingslashit( $upload['basedir'] ) . 'scriptforge-logs'; $name = isset( $_REQUEST['log'] ) ? basename( sanitize_file_name( wp_unslash( $_REQUEST['log'] ) ) ) : ''; $path = trailingslashit( $directory ) . $name; if ( $name && 0 === strpos( realpath( $path ) ? realpath( $path ) : '', realpath( $directory ) ? realpath( $directory ) : $directory ) && file_exists( $path ) ) { wp_delete_file( $path ); $this->add_notice( 'success', __( 'Log deleted.', 'scriptforge-snippets' ) ); } $this->redirect( admin_url( 'admin.php?page=scriptforge-tools&view=logs' ) );
	}

	/** @return void */
	public function render_search_replace_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to use search and replace.', 'scriptforge-snippets' ) ); }
		$this->page_start( __( 'Search & Replace', 'scriptforge-snippets' ), __( 'Find and replace plain text across post fields with a mandatory preview step.', 'scriptforge-snippets' ) );
		$preview = get_transient( 'scriptforge_search_preview_' . get_current_user_id() ); if ( $preview ) { delete_transient( 'scriptforge_search_preview_' . get_current_user_id() ); echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Preview Results', 'scriptforge-snippets' ) . '</h2><p>' . sprintf( esc_html__( '%d matching records were found. No changes have been made.', 'scriptforge-snippets' ), count( $preview['ids'] ) ) . '</p><ul>'; foreach ( $preview['titles'] as $title ) { echo '<li>' . esc_html( $title ) . '</li>'; } echo '</ul></section>'; }
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'Replace Content', 'scriptforge-snippets' ) . '</h2><p class="description">' . esc_html__( 'This utility operates on post titles, post content, and excerpts. It does not attempt to modify serialized data, settings, or media files.', 'scriptforge-snippets' ) . '</p><form method="post">'; $this->nonce( 'run_search_preview' ); echo '<label><strong>' . esc_html__( 'Find', 'scriptforge-snippets' ) . '</strong><input required class="large-text" name="search_for"></label><label><strong>' . esc_html__( 'Replace with', 'scriptforge-snippets' ) . '</strong><input class="large-text" name="replace_with"></label><label><strong>' . esc_html__( 'Content type', 'scriptforge-snippets' ) . '</strong><select name="post_type"><option value="post">' . esc_html__( 'Posts', 'scriptforge-snippets' ) . '</option><option value="page">' . esc_html__( 'Pages', 'scriptforge-snippets' ) . '</option><option value="any">' . esc_html__( 'Posts and Pages', 'scriptforge-snippets' ) . '</option></select></label><p><button class="button">' . esc_html__( 'Preview Matches', 'scriptforge-snippets' ) . '</button></p></form>';
		echo '<form method="post" class="scriptforge-confirm-form">'; $this->nonce( 'run_search_replace' ); echo '<label><strong>' . esc_html__( 'Find', 'scriptforge-snippets' ) . '</strong><input required class="large-text" name="search_for"></label><label><strong>' . esc_html__( 'Replace with', 'scriptforge-snippets' ) . '</strong><input class="large-text" name="replace_with"></label><label><strong>' . esc_html__( 'Content type', 'scriptforge-snippets' ) . '</strong><select name="post_type"><option value="post">' . esc_html__( 'Posts', 'scriptforge-snippets' ) . '</option><option value="page">' . esc_html__( 'Pages', 'scriptforge-snippets' ) . '</option><option value="any">' . esc_html__( 'Posts and Pages', 'scriptforge-snippets' ) . '</option></select></label><p><label><input required type="checkbox" name="confirm" value="1"> ' . esc_html__( 'I understand this action changes matching content and cannot be undone by ScriptForge.', 'scriptforge-snippets' ) . '</label></p><button class="button button-primary">' . esc_html__( 'Run Search & Replace', 'scriptforge-snippets' ) . '</button></form></section>';
		$this->page_end();
	}

	/**
	 * @param bool $apply Whether to apply changes.
	 * @return void
	 */
	private function perform_search_replace( $apply ) {
		$find = isset( $_POST['search_for'] ) ? wp_unslash( $_POST['search_for'] ) : ''; $replace = isset( $_POST['replace_with'] ) ? wp_unslash( $_POST['replace_with'] ) : ''; $type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'post';
		if ( '' === $find ) { $this->add_notice( 'error', __( 'Enter text to find before proceeding.', 'scriptforge-snippets' ) ); return; }
		if ( $apply && empty( $_POST['confirm'] ) ) { $this->add_notice( 'error', __( 'Confirm the replacement before applying changes.', 'scriptforge-snippets' ) ); return; }
		$posts = get_posts( array( 'post_type' => 'any' === $type ? array( 'post', 'page' ) : $type, 'post_status' => 'any', 'posts_per_page' => -1, 's' => $find ) ); $ids = array(); $titles = array();
		foreach ( $posts as $post ) { $matches = false; foreach ( array( $post->post_title, $post->post_content, $post->post_excerpt ) as $field ) { if ( false !== strpos( $field, $find ) ) { $matches = true; break; } } if ( ! $matches ) { continue; } $ids[] = $post->ID; $titles[] = $post->post_title ?: '#' . $post->ID; if ( $apply ) { wp_update_post( array( 'ID' => $post->ID, 'post_title' => str_replace( $find, $replace, $post->post_title ), 'post_content' => str_replace( $find, $replace, $post->post_content ), 'post_excerpt' => str_replace( $find, $replace, $post->post_excerpt ) ) ); } }
		if ( $apply ) { $this->add_notice( 'success', sprintf( _n( '%d record updated.', '%d records updated.', count( $ids ), 'scriptforge-snippets' ), count( $ids ) ) ); } else { set_transient( 'scriptforge_search_preview_' . get_current_user_id(), array( 'ids' => $ids, 'titles' => array_slice( $titles, 0, 50 ) ), 300 ); }
		$this->redirect( admin_url( 'admin.php?page=scriptforge-search-replace' ) );
	}

	/** @return void */
	public function render_backups_page() {
		$this->page_start( __( 'Secure Backups', 'scriptforge-snippets' ), __( 'Export a portable ScriptForge configuration backup before larger site changes.', 'scriptforge-snippets' ) );
		echo '<section class="scriptforge-card"><h2>' . esc_html__( 'ScriptForge Configuration Backup', 'scriptforge-snippets' ) . '</h2><p>' . esc_html__( 'Download snippets, global scripts, settings, pixels, virtual files, and local library templates in a single JSON file. Keep this file in a secure location.', 'scriptforge-snippets' ) . '</p><form method="post">'; $this->nonce( 'backup_export' ); echo '<button class="button button-primary">' . esc_html__( 'Download Secure Backup', 'scriptforge-snippets' ) . '</button></form></section>';
		$this->page_end();
	}

	/** @return void */
	private function export_backup() {
		$posts = get_posts( array( 'post_type' => 'scriptforge_snippet', 'post_status' => 'any', 'posts_per_page' => -1 ) ); $snippets = array(); foreach ( $posts as $post ) { $snippets[] = ( new ScriptForge_Snippet( $post ) )->export_data(); }
		$backup = array( 'format' => 'scriptforge-backup', 'version' => SCRIPTFORGE_VERSION, 'created_at' => gmdate( 'c' ), 'settings' => get_option( 'scriptforge_settings', array() ), 'global_scripts' => array( 'header' => get_option( 'scriptforge_global_header', '' ), 'body' => get_option( 'scriptforge_global_body', '' ), 'footer' => get_option( 'scriptforge_global_footer', '' ) ), 'snippets' => $snippets, 'pixels' => get_option( 'scriptforge_pixel_options', array() ), 'files' => get_option( 'scriptforge_files', array() ), 'library' => get_option( 'scriptforge_library', array() ) );
		nocache_headers(); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Content-Disposition: attachment; filename=scriptforge-backup-' . gmdate( 'Y-m-d-His' ) . '.json' ); echo wp_json_encode( $backup, JSON_PRETTY_PRINT ); exit;
	}

	/** @return void */
	public function render_generator_page() {
		if ( ! $this->core->can( 'snippets' ) ) { wp_die( esc_html__( 'You do not have permission to use the snippet generator.', 'scriptforge-snippets' ) ); }
		$generators = $this->generator_definitions(); $selected = isset( $_GET['generator'] ) ? sanitize_key( wp_unslash( $_GET['generator'] ) ) : '';
		$this->page_start( __( 'Snippet Generators', 'scriptforge-snippets' ), __( 'Build structured WordPress code and schema markup from simple form fields.', 'scriptforge-snippets' ) );
		if ( empty( $selected ) || ! isset( $generators[ $selected ] ) ) {
			echo '<div class="scriptforge-library-grid">'; foreach ( $generators as $key => $generator ) { $url = admin_url( 'admin.php?page=scriptforge-generator&generator=' . rawurlencode( $key ) ); echo '<article class="scriptforge-library-card"><span class="scriptforge-type-pill">' . esc_html( $generator['category'] ) . '</span><h2>' . esc_html( $generator['title'] ) . '</h2><p>' . esc_html( $generator['description'] ) . '</p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Generate', 'scriptforge-snippets' ) . '</a></article>'; } echo '</div>';
		} else { $this->generator_form( $selected, $generators[ $selected ] ); }
		$this->page_end();
	}

	/** @return array<string,array<string,string>> */
	private function generator_definitions() {
		return array(
			'admin_bar' => array( 'title' => __( 'Admin Bar Menu', 'scriptforge-snippets' ), 'category' => 'Admin', 'description' => __( 'Add a custom item to the WordPress admin bar.', 'scriptforge-snippets' ) ),
			'contact_methods' => array( 'title' => __( 'Contact Methods', 'scriptforge-snippets' ), 'category' => 'Admin', 'description' => __( 'Add custom contact fields to user profiles.', 'scriptforge-snippets' ) ),
			'cronjob' => array( 'title' => __( 'Cron Job', 'scriptforge-snippets' ), 'category' => 'Admin', 'description' => __( 'Schedule a recurring WordPress task.', 'scriptforge-snippets' ) ),
			'hooks' => array( 'title' => __( 'Hooks', 'scriptforge-snippets' ), 'category' => 'Core', 'description' => __( 'Create an action or filter callback scaffold.', 'scriptforge-snippets' ) ),
			'menu' => array( 'title' => __( 'Navigation Menu', 'scriptforge-snippets' ), 'category' => 'Design', 'description' => __( 'Register a theme navigation menu location.', 'scriptforge-snippets' ) ),
			'post_status' => array( 'title' => __( 'Post Status', 'scriptforge-snippets' ), 'category' => 'Core', 'description' => __( 'Register a custom post status.', 'scriptforge-snippets' ) ),
			'post_type' => array( 'title' => __( 'Post Type', 'scriptforge-snippets' ), 'category' => 'Content', 'description' => __( 'Register a custom post type.', 'scriptforge-snippets' ) ),
			'script' => array( 'title' => __( 'Script', 'scriptforge-snippets' ), 'category' => 'Design', 'description' => __( 'Register and enqueue a JavaScript asset.', 'scriptforge-snippets' ) ),
			'sidebar' => array( 'title' => __( 'Sidebar', 'scriptforge-snippets' ), 'category' => 'Design', 'description' => __( 'Register a widget area.', 'scriptforge-snippets' ) ),
			'style' => array( 'title' => __( 'Style', 'scriptforge-snippets' ), 'category' => 'Design', 'description' => __( 'Register and enqueue a stylesheet.', 'scriptforge-snippets' ) ),
			'taxonomy' => array( 'title' => __( 'Taxonomy', 'scriptforge-snippets' ), 'category' => 'Content', 'description' => __( 'Register a custom taxonomy.', 'scriptforge-snippets' ) ),
			'widget' => array( 'title' => __( 'Widget', 'scriptforge-snippets' ), 'category' => 'Design', 'description' => __( 'Generate a basic WordPress widget class.', 'scriptforge-snippets' ) ),
			'query' => array( 'title' => __( 'WP_Query', 'scriptforge-snippets' ), 'category' => 'Query', 'description' => __( 'Generate a custom query loop scaffold.', 'scriptforge-snippets' ) ),
			'schema' => array( 'title' => __( 'Schema Markup', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Generate generic JSON-LD structured data.', 'scriptforge-snippets' ) ),
			'schema_article' => array( 'title' => __( 'Article Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe an article with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_book' => array( 'title' => __( 'Book Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a book with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_car' => array( 'title' => __( 'Car Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a vehicle with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_course' => array( 'title' => __( 'Course Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a course with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_dataset' => array( 'title' => __( 'Dataset Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a dataset with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_event' => array( 'title' => __( 'Event Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe an event with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_faq' => array( 'title' => __( 'FAQ Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe FAQ content with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_fact_check' => array( 'title' => __( 'Fact Check Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a fact check with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_how_to' => array( 'title' => __( 'How-To Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a how-to with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_job_posting' => array( 'title' => __( 'Job Posting Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a job posting with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_movie' => array( 'title' => __( 'Movie Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a movie with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_music' => array( 'title' => __( 'Music Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a music recording with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_person' => array( 'title' => __( 'Person Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a person with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_product' => array( 'title' => __( 'Product Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a product with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_product_review' => array( 'title' => __( 'Product Review Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a product review with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_recipe' => array( 'title' => __( 'Recipe Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a recipe with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_service' => array( 'title' => __( 'Service Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a service with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_software' => array( 'title' => __( 'Software Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe software with JSON-LD.', 'scriptforge-snippets' ) ),
			'schema_video' => array( 'title' => __( 'Video Schema', 'scriptforge-snippets' ), 'category' => 'Schema', 'description' => __( 'Describe a video with JSON-LD.', 'scriptforge-snippets' ) ),
		);
	}

	/** @return void */
	private function generator_form( $name, $generator ) {
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=scriptforge-generator' ) ) . '">← ' . esc_html__( 'All Generators', 'scriptforge-snippets' ) . '</a></p><form method="post" class="scriptforge-form">'; $this->nonce( 'generate_snippet' );
		echo '<input type="hidden" name="generator" value="' . esc_attr( $name ) . '"><section class="scriptforge-card"><h2>' . esc_html( $generator['title'] ) . '</h2><p>' . esc_html( $generator['description'] ) . '</p><div class="scriptforge-grid"><label><strong>' . esc_html__( 'Name', 'scriptforge-snippets' ) . '</strong><input required name="generator_name" placeholder="' . esc_attr__( 'Example Name', 'scriptforge-snippets' ) . '"></label><label><strong>' . esc_html__( 'Slug / Identifier', 'scriptforge-snippets' ) . '</strong><input required name="generator_slug" placeholder="example-name"></label><label><strong>' . esc_html__( 'Description', 'scriptforge-snippets' ) . '</strong><input name="generator_description" placeholder="' . esc_attr__( 'Short description', 'scriptforge-snippets' ) . '"></label><label><strong>' . esc_html__( 'URL (optional)', 'scriptforge-snippets' ) . '</strong><input type="url" name="generator_url" placeholder="https://example.com"></label></div><p><button class="button button-primary">' . esc_html__( 'Generate & Open Snippet', 'scriptforge-snippets' ) . '</button></p></section></form>';
	}

	/** @return void */
	private function generate_snippet() {
		$name = isset( $_POST['generator'] ) ? sanitize_key( wp_unslash( $_POST['generator'] ) ) : ''; $definitions = $this->generator_definitions(); if ( ! isset( $definitions[ $name ] ) ) { $this->add_notice( 'error', __( 'Unknown generator selected.', 'scriptforge-snippets' ) ); return; }
		$label = isset( $_POST['generator_name'] ) ? sanitize_text_field( wp_unslash( $_POST['generator_name'] ) ) : ''; $slug = isset( $_POST['generator_slug'] ) ? sanitize_key( wp_unslash( $_POST['generator_slug'] ) ) : ''; $description = isset( $_POST['generator_description'] ) ? sanitize_text_field( wp_unslash( $_POST['generator_description'] ) ) : ''; $url = isset( $_POST['generator_url'] ) ? esc_url_raw( wp_unslash( $_POST['generator_url'] ) ) : '';
		$code = $this->generated_code( $name, $label, $slug, $description, $url ); $type = 0 === strpos( $name, 'schema' ) ? 'html' : 'php'; $location = 0 === strpos( $name, 'schema' ) ? 'site_wide_header' : 'everywhere';
		$snippet = new ScriptForge_Snippet( array( 'title' => $definitions[ $name ]['title'] . ': ' . $label, 'code' => $code, 'type' => $type, 'location' => $location, 'active' => false, 'auto_insert' => true, 'priority' => 10, 'generator' => $name, 'generator_data' => array( 'name' => $label, 'slug' => $slug, 'description' => $description, 'url' => $url ) ) ); $result = $snippet->save();
		if ( is_wp_error( $result ) ) { $this->add_notice( 'error', $result->get_error_message() ); return; } $this->redirect( admin_url( 'admin.php?page=scriptforge-snippet&snippet_id=' . absint( $result ) ) );
	}

	/** @return string */
	private function generated_code( $generator, $name, $slug, $description, $url ) {
		if ( 0 === strpos( $generator, 'schema' ) ) { $schema_type = 'schema' === $generator ? 'Thing' : str_replace( array( 'schema_', '_' ), array( '', ' ' ), ucwords( $generator, '_' ) ); $data = array( '@context' => 'https://schema.org', '@type' => $schema_type, 'name' => $name, 'description' => $description, 'url' => $url ? $url : '{current_url}' ); return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . '</script>'; }
		switch ( $generator ) {
			case 'post_type': return "add_action( 'init', function () {\n\tregister_post_type( '{$slug}', array(\n\t\t'labels' => array( 'name' => '{$name}', 'singular_name' => '{$name}' ),\n\t\t'public' => true,\n\t\t'show_in_rest' => true,\n\t\t'supports' => array( 'title', 'editor', 'thumbnail' ),\n\t) );\n} );";
			case 'taxonomy': return "add_action( 'init', function () {\n\tregister_taxonomy( '{$slug}', array( 'post' ), array(\n\t\t'labels' => array( 'name' => '{$name}', 'singular_name' => '{$name}' ),\n\t\t'public' => true,\n\t\t'show_in_rest' => true,\n\t\t'hierarchical' => true,\n\t) );\n} );";
			case 'post_status': return "add_action( 'init', function () {\n\tregister_post_status( '{$slug}', array( 'label' => '{$name}', 'public' => true, 'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true ) );\n} );";
			case 'menu': return "add_action( 'after_setup_theme', function () {\n\tregister_nav_menu( '{$slug}', __( '{$name}', 'textdomain' ) );\n} );";
			case 'sidebar': return "add_action( 'widgets_init', function () {\n\tregister_sidebar( array( 'name' => '{$name}', 'id' => '{$slug}', 'description' => '{$description}', 'before_widget' => '<section id=\"%1\$s\" class=\"widget %2\$s\">', 'after_widget' => '</section>' ) );\n} );";
			case 'style': return "add_action( 'wp_enqueue_scripts', function () {\n\twp_enqueue_style( '{$slug}', '{$url}', array(), null );\n} );";
			case 'script': return "add_action( 'wp_enqueue_scripts', function () {\n\twp_enqueue_script( '{$slug}', '{$url}', array(), null, true );\n} );";
			case 'hooks': return "add_action( '{$slug}', function () {\n\t// {$description}\n} );";
			case 'cronjob': return "add_action( '{$slug}', function () {\n\t// {$description}\n} );\nif ( ! wp_next_scheduled( '{$slug}' ) ) {\n\twp_schedule_event( time(), 'daily', '{$slug}' );\n}";
			case 'contact_methods': return "add_filter( 'user_contactmethods', function ( \$methods ) {\n\t\$methods['{$slug}'] = '{$name}';\n\treturn \$methods;\n} );";
			case 'admin_bar': return "add_action( 'admin_bar_menu', function ( \$bar ) {\n\t\$bar->add_node( array( 'id' => '{$slug}', 'title' => '{$name}', 'href' => '{$url}' ) );\n}, 100 );";
			case 'query': return "\$query = new WP_Query( array(\n\t'post_type' => 'post',\n\t'posts_per_page' => 10,\n\t// {$description}\n) );\nwhile ( \$query->have_posts() ) {\n\t\$query->the_post();\n\t// Your loop markup.\n}\nwp_reset_postdata();";
			case 'widget': return "class {$slug}_Widget extends WP_Widget {\n\tpublic function __construct() { parent::__construct( '{$slug}', '{$name}' ); }\n\tpublic function widget( \$args, \$instance ) { echo \$args['before_widget'] . '{$description}' . \$args['after_widget']; }\n}\nadd_action( 'widgets_init', function () { register_widget( '{$slug}_Widget' ); } );";
			default: return "// {$name}\n// {$description}\n";
		}
	}

	/** @return void */
	public function render_preview_page() {
		$id = isset( $_GET['snippet_id'] ) ? absint( $_GET['snippet_id'] ) : 0; $snippet = new ScriptForge_Snippet( $id ); if ( ! $snippet->is_valid() || 'css' !== $snippet->get_type() ) { wp_die( esc_html__( 'Select an existing CSS snippet to use Live Preview.', 'scriptforge-snippets' ) ); }
		$this->page_start( __( 'Live CSS Preview', 'scriptforge-snippets' ), __( 'Preview unsaved CSS changes against your public home page before updating the snippet.', 'scriptforge-snippets' ), array( array( 'url' => admin_url( 'admin.php?page=scriptforge-snippet&snippet_id=' . $id ), 'label' => __( 'Exit Preview', 'scriptforge-snippets' ) ) ) );
		echo '<form method="post" class="scriptforge-live-preview">'; $this->nonce( 'save_snippet' ); echo '<input type="hidden" name="snippet_id" value="' . absint( $id ) . '"><input type="hidden" name="title" value="' . esc_attr( $snippet->get_title() ) . '"><input type="hidden" name="type" value="css"><input type="hidden" name="location" value="' . esc_attr( $snippet->get_location() ) . '"><input type="hidden" name="auto_insert" value="1"><input type="hidden" name="priority" value="' . esc_attr( $snippet->get_priority() ) . '"><input type="hidden" name="device_type" value="any"><input type="hidden" name="active" value="' . ( $snippet->is_active() ? '1' : '' ) . '"><div><h2>' . esc_html__( 'CSS Editor', 'scriptforge-snippets' ) . '</h2><textarea class="scriptforge-preview-editor" name="code" rows="28">' . esc_textarea( $snippet->get_code() ) . '</textarea><p><button class="button button-primary">' . esc_html__( 'Save & Exit', 'scriptforge-snippets' ) . '</button></p></div><div><h2>' . esc_html__( 'Preview', 'scriptforge-snippets' ) . '</h2><iframe id="scriptforge-preview-frame" src="' . esc_url( home_url( '/' ) ) . '"></iframe></div></form>';
		$this->page_end();
	}

}
