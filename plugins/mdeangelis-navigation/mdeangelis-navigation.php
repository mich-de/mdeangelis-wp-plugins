<?php
/**
 * Plugin Name: mdeangelis-navigation
 * Plugin URI:  https://mdeangelis.me
 * Description: Edit the header navigation and the footer link columns from Appearance → Menu e footer, in Italian and English.
 * Version:     1.0.0
 * Update URI:        https://github.com/mich-de/mdeangelis-wp-plugins
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author:      mdeangelis
 * Author URI:  https://mdeangelis.me
 * Text Domain: mhs-navigation
 *
 * @package MHS_Navigation
 * @author  mdeangelis <mic.deangelis@gmail.com>
 * @link    https://mdeangelis.me
 */

defined( 'ABSPATH' ) || exit;

define( 'MHS_NAV_VERSION', '1.0.0' );
define( 'MHS_NAV_FILE', __FILE__ );
define( 'MHS_NAV_DIR', plugin_dir_path( __FILE__ ) );
define( 'MHS_NAV_URL', plugin_dir_url( __FILE__ ) );

require_once MHS_NAV_DIR . 'includes/store.php';
require_once MHS_NAV_DIR . 'includes/filter.php';
require_once MHS_NAV_DIR . 'includes/admin.php';

/**
 * Show author email link in WP-Admin Plugins list.
 *
 * @param array<int,string> $links Existing row meta links.
 * @param string            $file  Plugin basename.
 * @return array<int,string>
 */
function mdeangelis_navigation_row_meta( array $links, string $file ): array {
	if ( plugin_basename( __FILE__ ) === $file ) {
		$links[] = '<a href="' . esc_url( 'mailto:mic.deangelis@gmail.com', array( 'mailto' ) ) . '">mic.deangelis@gmail.com</a>';
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'mdeangelis_navigation_row_meta', 10, 2 );

require_once __DIR__ . '/includes/github-updater.php';
mdeangelis_github_updater_register( __FILE__, 'mdeangelis-navigation', '1.0.0' );
