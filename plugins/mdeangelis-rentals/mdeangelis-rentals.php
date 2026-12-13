<?php
/**
 * Plugin Name: mdeangelis-rentals
 * Plugin URI: https://mdeangelis.me
 * Description: Rental listings as a custom post type, bilingual meta, a REST payload that mirrors the static front-end data file, and a resumable JSON bundle importer.
 * Version: 1.0.30
 * Update URI:        https://github.com/mich-de/mdeangelis-wp-plugins
 * Author: mdeangelis
 * Author URI: https://mdeangelis.me
 * Text Domain: mhs-rentals
 * Domain Path: /languages
 * Requires PHP: 8.0
 * Requires at least: 6.4
 * License: GPL-2.0-or-later
 *
 * @author mdeangelis <mic.deangelis@gmail.com>
 * @link   https://mdeangelis.me
 */

defined('ABSPATH') || exit;

define('MHS_RENTALS_VERSION', '1.0.30');
define('MHS_RENTALS_FILE', __FILE__);
define('MHS_RENTALS_DIR', plugin_dir_path(__FILE__));
define('MHS_RENTALS_URL', plugin_dir_url(__FILE__));

require_once MHS_RENTALS_DIR . 'includes/cpt.php';
require_once MHS_RENTALS_DIR . 'includes/meta.php';
require_once MHS_RENTALS_DIR . 'includes/media.php';
require_once MHS_RENTALS_DIR . 'includes/places.php';
require_once MHS_RENTALS_DIR . 'includes/admin-places.php';
require_once MHS_RENTALS_DIR . 'includes/admin-metabox.php';
require_once MHS_RENTALS_DIR . 'includes/admin-list.php';
require_once MHS_RENTALS_DIR . 'includes/rest.php';
require_once MHS_RENTALS_DIR . 'includes/importer.php';
require_once MHS_RENTALS_DIR . 'includes/admin-post-importer.php';
require_once MHS_RENTALS_DIR . 'includes/admin-post-bilingual.php';
require_once MHS_RENTALS_DIR . 'includes/cli.php';

/**
 * Activation: register the content model, seed the zone terms, flush rewrite rules.
 */
register_activation_hook(__FILE__, 'mhs_rentals_activate');

/**
 * Deactivation: only the rewrite rules need a refresh.
 */
register_deactivation_hook(__FILE__, 'mhs_rentals_deactivate');

/**
 * Load translations. English is the source language; the bundled Italian
 * catalog makes the admin follow an it_IT install. Front-end copy stays in the
 * post meta (see mhs_rental_data()).
 */
function mhs_rentals_load_textdomain(): void
{
    load_plugin_textdomain('mhs-rentals', false, dirname(plugin_basename(MHS_RENTALS_FILE)) . '/languages');
}
add_action('init', 'mhs_rentals_load_textdomain');

/**
 * Show author email link in WP-Admin Plugins list.
 *
 * @param array<int,string> $links Existing row meta links.
 * @param string            $file  Plugin basename.
 * @return array<int,string>
 */
function mdeangelis_rentals_row_meta(array $links, string $file): array
{
    if (plugin_basename(__FILE__) === $file) {
        $links[] = '<a href="' . esc_url('mailto:mic.deangelis@gmail.com', array('mailto')) . '">mic.deangelis@gmail.com</a>';
    }
    return $links;
}
add_filter('plugin_row_meta', 'mdeangelis_rentals_row_meta', 10, 2);

require_once __DIR__ . '/includes/github-updater.php';
mdeangelis_github_updater_register( __FILE__, 'mdeangelis-rentals', '1.0.30' );
