<?php
/**
 * Plugin Name: mdeangelis-kross
 * Plugin URI: https://mdeangelis.me
 * Description: Links the rental listings to the Kross Booking engine, shows the live price for the selected dates on the rental page, and powers the availability list behind /book/.
 * Version: 1.0.0
 * Update URI:        https://github.com/mich-de/mdeangelis-wp-plugins
 * Author: mdeangelis
 * Author URI: https://mdeangelis.me
 * Text Domain: mhs-kross
 * Requires PHP: 8.0
 * Requires at least: 6.4
 * License: GPL-2.0-or-later
 *
 * @package MHS_Kross
 * @author  mdeangelis <mic.deangelis@gmail.com>
 * @link    https://mdeangelis.me
 */

defined('ABSPATH') || exit;

define('MHS_KROSS_VERSION', '1.0.0');
define('MHS_KROSS_FILE', __FILE__);
define('MHS_KROSS_DIR', plugin_dir_path(__FILE__));

require_once MHS_KROSS_DIR . 'includes/engine.php';
require_once MHS_KROSS_DIR . 'includes/mapping.php';
require_once MHS_KROSS_DIR . 'includes/admin.php';
require_once MHS_KROSS_DIR . 'includes/panel.php';
require_once MHS_KROSS_DIR . 'includes/sync.php';
require_once MHS_KROSS_DIR . 'includes/cron.php';

/**
 * Activation: nothing to register in the database, but the engine list is
 * fetched once so the rental editor has it ready.
 */
register_activation_hook(__FILE__, 'mhs_kross_activate');

/**
 * Show author email link in WP-Admin Plugins list.
 *
 * @param array<int,string> $links Existing row meta links.
 * @param string            $file  Plugin basename.
 * @return array<int,string>
 */
function mdeangelis_kross_row_meta(array $links, string $file): array
{
    if (plugin_basename(__FILE__) === $file) {
        $links[] = '<a href="' . esc_url('mailto:mic.deangelis@gmail.com', array('mailto')) . '">mic.deangelis@gmail.com</a>';
    }
    return $links;
}
add_filter('plugin_row_meta', 'mdeangelis_kross_row_meta', 10, 2);

require_once __DIR__ . '/includes/github-updater.php';
mdeangelis_github_updater_register( __FILE__, 'mdeangelis-kross', '1.0.0' );
