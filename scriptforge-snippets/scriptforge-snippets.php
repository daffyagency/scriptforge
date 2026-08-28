<?php
/**
 * Plugin Name: ScriptForge – Headers, Footers & Snippets
 * Plugin URI:  https://example.com/scriptforge
 * Description: Manage global scripts, custom code snippets, insertion rules, reusable templates, generator tools, pixels, virtual files, and diagnostics from one WordPress dashboard.
 * Version:     1.0.0
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Author:      ScriptForge Contributors
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: scriptforge-snippets
 * Domain Path: /languages
 *
 * @package ScriptForge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SCRIPTFORGE_VERSION', '1.0.0' );
define( 'SCRIPTFORGE_FILE', __FILE__ );
define( 'SCRIPTFORGE_BASENAME', plugin_basename( __FILE__ ) );
define( 'SCRIPTFORGE_PATH', plugin_dir_path( __FILE__ ) );
define( 'SCRIPTFORGE_URL', plugin_dir_url( __FILE__ ) );

require_once SCRIPTFORGE_PATH . 'includes/class-scriptforge-core.php';
require_once SCRIPTFORGE_PATH . 'includes/class-scriptforge-snippet.php';

if ( is_admin() ) {
	require_once SCRIPTFORGE_PATH . 'admin/class-scriptforge-admin.php';
}

/**
 * Returns the plugin singleton.
 *
 * @return ScriptForge_Core
 */
function scriptforge() {
	return ScriptForge_Core::instance();
}

/**
 * Creates data structures and durable capability grants.
 *
 * @return void
 */
function scriptforge_activate() {
	$plugin = scriptforge();
	$plugin->register_content_types();
	$plugin->register_rewrites();
	$plugin->grant_administrator_capabilities();
	$plugin->set_default_settings();
	$plugin->migrate_legacy_global_scripts();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'scriptforge_activate' );

/**
 * Clears rules created for virtual files.
 *
 * @return void
 */
function scriptforge_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'scriptforge_deactivate' );

/**
 * Removes this plugin's own data only when explicitly selected in Settings.
 *
 * @return void
 */
function scriptforge_uninstall() {
	$settings = get_option( 'scriptforge_settings', array() );
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	$snippets = get_posts(
		array(
			'post_type'      => 'scriptforge_snippet',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $snippets as $snippet_id ) {
		wp_delete_post( $snippet_id, true );
	}

	delete_option( 'scriptforge_settings' );
	delete_option( 'scriptforge_files' );
	delete_option( 'scriptforge_library' );
	delete_option( 'scriptforge_pixel_options' );
}

register_uninstall_hook( __FILE__, 'scriptforge_uninstall' );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	scriptforge();
	if ( is_admin() ) {
		new ScriptForge_Admin( scriptforge() );
	}
}
