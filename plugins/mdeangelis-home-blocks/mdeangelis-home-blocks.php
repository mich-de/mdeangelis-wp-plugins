<?php
/**
 * Plugin Name: mdeangelis-home-blocks
 * Plugin URI: https://mdeangelis.me
 * Description: Abilita la modifica a blocchi Gutenberg della homepage mantenendo le sezioni dinamiche del tema.
 * Version: 1.3.3
 * Update URI:        https://github.com/mich-de/mdeangelis-wp-plugins
 * Author: mdeangelis
 * Author URI: https://mdeangelis.me
 * Text Domain: mhs-home-blocks
 * Requires PHP: 8.0
 * Requires at least: 6.4
 * License: GPL-2.0-or-later
 *
 * @author mdeangelis <mic.deangelis@gmail.com>
 * @link   https://mdeangelis.me
 */

defined('ABSPATH') || exit;

define('MHS_HOME_BLOCKS_VERSION', '1.3.3');
define('MHS_HOME_BLOCKS_DIR', plugin_dir_path(__FILE__));
define('MHS_HOME_BLOCKS_URL', plugin_dir_url(__FILE__));

/**
 * Definition of the homepage section blocks.
 *
 * @return array<string, array{title: string, desc: string, icon: string}>
 */
function mhs_home_blocks_definitions(string $lang = 'it'): array
{
    if ($lang === 'en') {
        return [
            'hero' => [
                'title' => 'Hero & Carousel',
                'desc' => 'Main homepage header with photo carousel and action buttons.',
                'icon' => 'cover-image',
                'defaultKicker' => 'A local welcome since 2016 · Sorrento, Sant’Agnello & Capri',
                'defaultTitle' => 'My Home Sorrento',
                'defaultLead' => 'Find your place between Sorrento, Sant’Agnello and Capri. Explore 14 homes, then choose the dates and the booking platform that work for you.',
                'hasLead' => true,
            ],
            'search' => [
                'title' => 'Date Search Bar',
                'desc' => 'Availability search form by dates and number of guests.',
                'icon' => 'search',
                'defaultKicker' => '',
                'defaultTitle' => 'Check dates',
                'defaultLead' => 'Pick your dates once: the homes show the live price of your stay, read from our booking system.',
                'hasLead' => true,
            ],
            'zones' => [
                'title' => 'Zones Grid',
                'desc' => 'Dynamic cards for the areas (Sorrento, Sant’Agnello, Capri).',
                'icon' => 'location-alt',
                'defaultKicker' => 'Where we are',
                'defaultTitle' => 'Three places, one welcome',
                'defaultLead' => 'Pick a coast and we will take care of the rest: keys, tips and the right table for dinner.',
                'hasLead' => true,
            ],
            'homes' => [
                'title' => 'Featured Homes',
                'desc' => 'List of featured holiday homes with photos and prices.',
                'icon' => 'admin-home',
                'defaultKicker' => 'The homes',
                'defaultTitle' => 'A few favourites',
                'defaultLead' => 'Book direct with us, or on Booking.com and Airbnb if you prefer. The home is the same.',
                'hasLead' => true,
            ],
            'how' => [
                'title' => 'How It Works',
                'desc' => 'Three steps to book directly without intermediaries.',
                'icon' => 'editor-ol',
                'defaultKicker' => 'How it works',
                'defaultTitle' => 'Three steps to your stay',
                'hasLead' => false,
            ],
            'reviews' => [
                'title' => 'Guest Reviews',
                'desc' => 'Section with verified guest reviews.',
                'icon' => 'star-filled',
                'defaultKicker' => 'Guest reviews',
                'defaultTitle' => 'What our guests say',
                'defaultLead' => '',
                'hasLead' => true,
            ],
            'why' => [
                'title' => 'Why Choose Us',
                'desc' => 'Reasons to book directly with local hosts.',
                'icon' => 'awards',
                'defaultKicker' => 'Why us',
                'defaultTitle' => 'Looked after by the people who live here',
                'hasLead' => false,
            ],
            'blog' => [
                'title' => 'Latest Blog Posts',
                'desc' => 'Latest stories and guides from the Sorrento coast.',
                'icon' => 'admin-post',
                'defaultKicker' => 'From the blog',
                'defaultTitle' => 'Notes from the coast',
                'hasLead' => false,
            ],
            'cta' => [
                'title' => 'Contact / CTA Banner',
                'desc' => 'Final call to action to write or check availability.',
                'icon' => 'megaphone',
                'defaultKicker' => '',
                'defaultTitle' => 'Tell us when you are coming',
                'defaultLead' => 'We answer within a few hours, every day.',
                'hasLead' => true,
            ],
        ];
    }

    return [
        'hero' => [
            'title' => 'Hero e Carosello',
            'desc' => 'Intestazione principale della home con carosello foto e pulsanti.',
            'icon' => 'cover-image',
            'defaultKicker' => 'Un’accoglienza di casa dal 2016 · Sorrento, Sant’Agnello e Capri',
            'defaultTitle' => 'My Home Sorrento',
            'defaultLead' => 'Trova il tuo posto tra Sorrento, Sant’Agnello e Capri. Esplora 14 alloggi, scegli le date e prenota direttamente.',
            'hasLead' => true,
        ],
        'search' => [
            'title' => 'Barra Ricerca Date',
            'desc' => 'Modulo di ricerca disponibilità per date e numero ospiti.',
            'icon' => 'search',
            'defaultKicker' => '',
            'defaultTitle' => 'Verifica disponibilità',
            'defaultLead' => 'Scegli le date una volta sola: gli alloggi mostrano il prezzo aggiornato del soggiorno.',
            'hasLead' => true,
        ],
        'zones' => [
            'title' => 'Griglia Zone',
            'desc' => 'Card dinamiche delle zone (Sorrento, Sant’Agnello, Capri).',
            'icon' => 'location-alt',
            'defaultKicker' => 'Dove siamo',
            'defaultTitle' => 'Tre luoghi, una stessa accoglienza',
            'defaultLead' => 'Scegli la costa e al resto pensiamo noi: chiavi, consigli e il tavolo giusto per cena.',
            'hasLead' => true,
        ],
        'homes' => [
            'title' => 'Alloggi in Evidenza',
            'desc' => 'Elenco dei principali alloggi con foto e prezzi.',
            'icon' => 'admin-home',
            'defaultKicker' => 'Le nostre case',
            'defaultTitle' => 'Alcune delle nostre preferite',
            'defaultLead' => 'Prenota direttamente con noi, oppure su Booking.com e Airbnb se preferisci. La casa è la stessa.',
            'hasLead' => true,
        ],
        'how' => [
            'title' => 'Come Funziona',
            'desc' => 'I 3 passaggi per prenotare direttamente senza intermediari.',
            'icon' => 'editor-ol',
            'defaultKicker' => 'Come funziona',
            'defaultTitle' => 'Tre passi per il tuo soggiorno',
            'hasLead' => false,
        ],
        'reviews' => [
            'title' => 'Recensioni Ospiti',
            'desc' => 'Sezione con le recensioni verificate degli ospiti.',
            'icon' => 'star-filled',
            'defaultKicker' => 'Recensioni degli ospiti',
            'defaultTitle' => 'Cosa dicono i nostri ospiti',
            'defaultLead' => '',
            'hasLead' => true,
        ],
        'why' => [
            'title' => 'Perché Sceglierci',
            'desc' => 'Punti di forza della prenotazione diretta.',
            'icon' => 'awards',
            'defaultKicker' => 'Perché noi',
            'defaultTitle' => 'Seguiti da chi vive qui',
            'hasLead' => false,
        ],
        'blog' => [
            'title' => 'Ultimi Articoli Blog',
            'desc' => 'Le ultime storie e guide dalla penisola sorrentina.',
            'icon' => 'admin-post',
            'defaultKicker' => 'Dal blog',
            'defaultTitle' => 'Appunti dalla costiera',
            'hasLead' => false,
        ],
        'cta' => [
            'title' => 'Banner Contatti / CTA',
            'desc' => 'Invito finale a scrivere o cercare disponibilità.',
            'icon' => 'megaphone',
            'defaultKicker' => '',
            'defaultTitle' => 'Dicci quando arrivi',
            'defaultLead' => 'Rispondiamo entro poche ore, tutti i giorni.',
            'hasLead' => true,
        ],
    ];
}

/**
 * Register custom Gutenberg block category.
 *
 * @param array<int, array<string, mixed>> $categories
 * @return array<int, array<string, mixed>>
 */
function mhs_home_blocks_category(array $categories): array
{
    array_unshift($categories, [
        'slug' => 'mhs-home',
        'title' => 'My Home Sorrento — Homepage',
    ]);

    return $categories;
}
add_filter('block_categories_all', 'mhs_home_blocks_category');

/**
 * Render one homepage section block via the active theme template.
 *
 * @param string               $key   Section key.
 * @param array<string, mixed> $attrs Block attributes.
 */
function mhs_home_blocks_render_section(string $key, array $attrs = []): string
{
    if (!empty($attrs['hidden'])) {
        return '';
    }

    if (!function_exists('sms_section_enabled')) {
        return '';
    }

    $clean_attrs = [
        'kicker' => isset($attrs['kicker']) && is_scalar($attrs['kicker']) ? sanitize_text_field((string) $attrs['kicker']) : '',
        'title' => isset($attrs['title']) && is_scalar($attrs['title']) ? sanitize_text_field((string) $attrs['title']) : '',
        'lead' => isset($attrs['lead']) && is_scalar($attrs['lead']) ? sanitize_textarea_field((string) $attrs['lead']) : '',
        'hidden' => !empty($attrs['hidden']),
    ];

    add_filter('sms_section_enabled', '__return_true', 99);
    ob_start();
    get_template_part('template-parts/home/sections', null, [
        'only' => $key,
        'attrs' => $clean_attrs,
    ]);
    $html = (string) ob_get_clean();
    remove_filter('sms_section_enabled', '__return_true', 99);

    return $html;
}

/**
 * Register all `mhs-home/*` dynamic blocks.
 */
function mhs_home_blocks_register(): void
{
    wp_register_script(
        'mhs-home-blocks-editor',
        MHS_HOME_BLOCKS_URL . 'assets/blocks.js',
        ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components'],
        MHS_HOME_BLOCKS_VERSION,
        true
    );

    wp_register_style(
        'mhs-home-blocks-editor',
        MHS_HOME_BLOCKS_URL . 'assets/editor.css',
        ['wp-edit-blocks'],
        MHS_HOME_BLOCKS_VERSION
    );

    $editor_lang = 'it';
    if (is_admin()) {
        $post_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ($post_id > 0 && function_exists('sms_admin_page_language')) {
            $editor_lang = sms_admin_page_language($post_id);
        }
    }

    $defs = mhs_home_blocks_definitions($editor_lang);
    wp_localize_script('mhs-home-blocks-editor', 'mhsHomeBlocksData', $defs);

    foreach (array_keys($defs) as $key) {
        register_block_type('mhs-home/' . $key, [
            'api_version' => 2,
            'editor_script' => 'mhs-home-blocks-editor',
            'editor_style' => 'mhs-home-blocks-editor',
            'attributes' => [
                'kicker' => ['type' => 'string', 'default' => ''],
                'title' => ['type' => 'string', 'default' => ''],
                'lead' => ['type' => 'string', 'default' => ''],
                'hidden' => ['type' => 'boolean', 'default' => false],
            ],
            'render_callback' => static fn (array $attrs): string => mhs_home_blocks_render_section($key, $attrs),
        ]);
    }
}
add_action('init', 'mhs_home_blocks_register');

/**
 * Default block markup containing all 9 homepage sections in order.
 */
function mhs_home_blocks_default_markup(): string
{
    $out = '';
    foreach (array_keys(mhs_home_blocks_definitions()) as $key) {
        $out .= "<!-- wp:mhs-home/{$key} /-->\n\n";
    }
    return trim($out) . "\n";
}

/**
 * Ensure an English Home page exists and seed empty Home pages with the default blocks.
 */
function mhs_home_blocks_seed_pages(): void
{
    if (!get_option('mhs_home_en_page_created')) {
        $front_id = (int) get_option('page_on_front');
        $en_home = $front_id > 0 ? get_post($front_id) : get_page_by_path('home');

        if (!$en_home instanceof WP_Post) {
            $new_id = wp_insert_post([
                'post_type' => 'page',
                'post_title' => 'Home',
                'post_name' => 'home',
                'post_status' => 'publish',
                'post_parent' => 0,
                'post_content' => mhs_home_blocks_default_markup(),
            ]);

            if (!is_wp_error($new_id) && $new_id > 0) {
                update_post_meta($new_id, '_wp_page_template', 'page-templates/home.php');
                update_option('show_on_front', 'page');
                update_option('page_on_front', (int) $new_id);
            }
        }

        update_option('mhs_home_en_page_created', 1, false);
    }

    if (get_option('mhs_home_blocks_seeded')) {
        return;
    }

    $home_pages = get_posts([
        'post_type' => 'page',
        'post_status' => 'any',
        'meta_key' => '_wp_page_template',
        'meta_value' => 'page-templates/home.php',
        'numberposts' => 10,
    ]);

    $front_id = (int) get_option('page_on_front');
    if ($front_id > 0) {
        $front_post = get_post($front_id);
        if ($front_post instanceof WP_Post) {
            $home_pages[] = $front_post;
        }
    }

    $seen = [];
    $default = mhs_home_blocks_default_markup();

    foreach ($home_pages as $page) {
        if (!$page instanceof WP_Post || isset($seen[$page->ID])) {
            continue;
        }
        $seen[$page->ID] = true;

        if (trim((string) $page->post_content) === '') {
            wp_update_post([
                'ID' => $page->ID,
                'post_content' => $default,
            ]);
        }
    }

    update_option('mhs_home_blocks_seeded', 1, false);
}
add_action('init', 'mhs_home_blocks_seed_pages', 30);

register_activation_hook(__FILE__, 'mhs_home_blocks_seed_pages');

/**
 * Show author email link in WP-Admin Plugins list.
 *
 * @param array<int,string> $links Existing row meta links.
 * @param string            $file  Plugin basename.
 * @return array<int,string>
 */
function mdeangelis_home_blocks_row_meta(array $links, string $file): array
{
    if (plugin_basename(__FILE__) === $file) {
        $links[] = '<a href="' . esc_url('mailto:mic.deangelis@gmail.com', array('mailto')) . '">mic.deangelis@gmail.com</a>';
    }
    return $links;
}
add_filter('plugin_row_meta', 'mdeangelis_home_blocks_row_meta', 10, 2);

require_once __DIR__ . '/includes/github-updater.php';
mdeangelis_github_updater_register( __FILE__, 'mdeangelis-home-blocks', '1.3.3' );
