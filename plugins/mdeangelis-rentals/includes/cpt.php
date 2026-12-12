<?php
/**
 * Content model.
 *
 * - Post type `rental`: public, REST enabled, archive at /rentals/, single at /rentals/<slug>/.
 * - Taxonomy `zone`: non-hierarchical, public base /area/ (English URL convention of the static site).
 * - Taxonomy `feature`: non-hierarchical, public base /feature/.
 * - Zone terms seeded on activation, each carrying meta:
 *     ground      => 'blue' | 'navy' | 'deep'   (map/hero palette key)
 *     photo_id    => external listing id used as the zone photo
 *     photo_index => photo index inside that listing (0 based)
 */

defined('ABSPATH') || exit;

/**
 * Register the two taxonomies. Registered before the post type on purpose:
 * both are attached to `rental`, which is registered at a later priority.
 */
function mhs_rentals_register_taxonomies(): void
{
    register_taxonomy('zone', ['rental'], [
        'labels' => [
            'name' => __('Zones', 'mhs-rentals'),
            'singular_name' => __('Zone', 'mhs-rentals'),
            'search_items' => __('Search zones', 'mhs-rentals'),
            'all_items' => __('All zones', 'mhs-rentals'),
            'edit_item' => __('Edit zone', 'mhs-rentals'),
            'update_item' => __('Update zone', 'mhs-rentals'),
            'add_new_item' => __('Add new zone', 'mhs-rentals'),
            'new_item_name' => __('New zone name', 'mhs-rentals'),
            'menu_name' => __('Zones', 'mhs-rentals'),
        ],
        'public' => true,
        'hierarchical' => false,
        'show_in_rest' => true,
        'rest_base' => 'zones',
        'show_admin_column' => true,
        'rewrite' => ['slug' => 'rentals/area', 'with_front' => false],
    ]);

    register_taxonomy('feature', ['rental'], [
        'labels' => [
            'name' => __('Features', 'mhs-rentals'),
            'singular_name' => __('Feature', 'mhs-rentals'),
            'search_items' => __('Search features', 'mhs-rentals'),
            'all_items' => __('All features', 'mhs-rentals'),
            'edit_item' => __('Edit feature', 'mhs-rentals'),
            'update_item' => __('Update feature', 'mhs-rentals'),
            'add_new_item' => __('Add new feature', 'mhs-rentals'),
            'new_item_name' => __('New feature name', 'mhs-rentals'),
            'menu_name' => __('Features', 'mhs-rentals'),
        ],
        'public' => true,
        'hierarchical' => false,
        'show_in_rest' => true,
        'rest_base' => 'features',
        'show_admin_column' => true,
        'rewrite' => ['slug' => 'feature', 'with_front' => false],
    ]);
}
add_action('init', 'mhs_rentals_register_taxonomies', 5);

/**
 * Register the `rental` post type.
 */
function mhs_rentals_register_post_type(): void
{
    register_post_type('rental', [
        'labels' => [
            'name' => __('Rentals', 'mhs-rentals'),
            'singular_name' => __('Rental', 'mhs-rentals'),
            'add_new' => __('Add rental', 'mhs-rentals'),
            'add_new_item' => __('Add new rental', 'mhs-rentals'),
            'edit_item' => __('Edit rental', 'mhs-rentals'),
            'new_item' => __('New rental', 'mhs-rentals'),
            'view_item' => __('View rental', 'mhs-rentals'),
            'search_items' => __('Search rentals', 'mhs-rentals'),
            'not_found' => __('No rentals found', 'mhs-rentals'),
            'not_found_in_trash' => __('No rentals found in the trash', 'mhs-rentals'),
            'all_items' => __('All rentals', 'mhs-rentals'),
            'menu_name' => __('Rentals', 'mhs-rentals'),
        ],
        'description' => __('Holiday homes published by My Home Sorrento.', 'mhs-rentals'),
        'public' => true,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_rest' => true,
        'rest_base' => 'rentals',
        'menu_icon' => 'dashicons-admin-home',
        // Everything else (copy, photos, rates) lives in the Rental data metabox.
        'supports' => ['title'],
        'taxonomies' => ['zone', 'feature'],
        'has_archive' => 'rentals',
        'rewrite' => ['slug' => 'rentals', 'with_front' => false],
        'capability_type' => 'post',
        'map_meta_cap' => true,
        'hierarchical' => false,
        'menu_position' => 20,
    ]);
}
add_action('init', 'mhs_rentals_register_post_type', 6);

/**
 * Register term meta used by the map/hero palette and by the zone cards.
 */
function mhs_rentals_register_term_meta(): void
{
    // Closures, not internal functions: WordPress calls sanitize callbacks with
    // three arguments, which internal PHP functions reject.
    register_term_meta('zone', 'ground', [
        'type' => 'string',
        'single' => true,
        'show_in_rest' => true,
        'sanitize_callback' => static fn ($value): string => sanitize_key((string) $value),
        'auth_callback' => static fn (): bool => current_user_can('manage_categories'),
    ]);

    register_term_meta('zone', 'photo_id', [
        'type' => 'string',
        'single' => true,
        'show_in_rest' => true,
        'sanitize_callback' => static fn ($value): string => sanitize_text_field((string) $value),
        'auth_callback' => static fn (): bool => current_user_can('manage_categories'),
    ]);

    register_term_meta('zone', 'photo_index', [
        'type' => 'integer',
        'single' => true,
        'show_in_rest' => true,
        'sanitize_callback' => static fn ($value): int => absint($value),
        'auth_callback' => static fn (): bool => current_user_can('manage_categories'),
    ]);
}
add_action('init', 'mhs_rentals_register_term_meta', 5);

/**
 * Canonical zone definitions. Mirrors the ZONES map of the static build so a
 * fresh install looks the same before any import runs.
 *
 * @return array<string, array{name: string, ground: string, photo_id: string, photo_index: int}>
 */
function mhs_rentals_zone_definitions(): array
{
    return [
        'sorrento' => [
            'name' => 'Sorrento',
            'ground' => 'blue',
            'photo_id' => '485849',
            'photo_index' => 6,
        ],
        'sant-agnello' => [
            'name' => "Sant'Agnello",
            'ground' => 'navy',
            'photo_id' => '405624',
            'photo_index' => 4,
        ],
        'capri' => [
            'name' => 'Capri',
            'ground' => 'deep',
            'photo_id' => '409964',
            'photo_index' => 1,
        ],
    ];
}

/**
 * Create the zone terms if they are missing and keep their meta in sync.
 * Safe to call on every activation and from the importer.
 */
function mhs_rentals_register_zones(): void
{
    foreach (mhs_rentals_zone_definitions() as $slug => $zone) {
        $term = get_term_by('slug', $slug, 'zone');

        if (!$term instanceof WP_Term) {
            $created = wp_insert_term($zone['name'], 'zone', [
                'slug' => $slug,
                'description' => '',
            ]);

            if (is_wp_error($created)) {
                continue;
            }

            $term_id = (int) $created['term_id'];
        } else {
            $term_id = (int) $term->term_id;
        }

        // Seed only what is still missing, so an editor's palette or photo
        // choice is never reverted by a later import.
        foreach (['ground', 'photo_id', 'photo_index'] as $key) {
            if (get_term_meta($term_id, $key, true) === '') {
                update_term_meta($term_id, $key, $zone[$key]);
            }
        }
    }
}

/**
 * Activation callback: register the model in this request, seed zones, flush URLs.
 */
function mhs_rentals_activate(): void
{
    mhs_rentals_register_taxonomies();
    mhs_rentals_register_post_type();
    mhs_rentals_register_term_meta();
    mhs_rentals_register_zones();

    flush_rewrite_rules();
}

/**
 * Deactivation callback: the archive/term URLs must stop resolving.
 */
function mhs_rentals_deactivate(): void
{
    flush_rewrite_rules();
}

/**
 * Resolve a Zone term's active WordPress attachment ID (custom meta or automatic first rental cover).
 *
 * @param int $term_id Zone term ID.
 * @return array{id:int,is_custom:bool}
 */
function mdeangelis_zone_photo_info(int $term_id): array
{
    foreach (['image', '_mhs_zone_photo', 'photo_id'] as $key) {
        $pid = (int) get_term_meta($term_id, $key, true);
        if ($pid > 0 && wp_attachment_is_image($pid)) {
            return ['id' => $pid, 'is_custom' => true];
        }
    }

    $term = get_term($term_id, 'zone');
    if ($term instanceof WP_Term) {
        $homes = get_posts([
            'post_type' => 'rental',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
            'no_found_rows' => true,
            'tax_query' => [
                [
                    'taxonomy' => 'zone',
                    'field' => 'term_id',
                    'terms' => $term_id,
                ],
            ],
        ]);
        if (!empty($homes) && function_exists('mhs_rental_data')) {
            $data = mhs_rental_data((int) $homes[0]->ID);
            $ids = is_array($data['photo_ids'] ?? null) ? array_values(array_filter(array_map('intval', $data['photo_ids']))) : [];
            if (!empty($ids) && wp_attachment_is_image((int) $ids[0])) {
                return ['id' => (int) $ids[0], 'is_custom' => false];
            }
        }
    }

    return ['id' => 0, 'is_custom' => false];
}

/**
 * Enqueue wp.media and inline picker script on the Zone taxonomy admin screens.
 *
 * @param string $hook Current admin hook.
 */
function mdeangelis_zone_admin_enqueue(string $hook): void
{
    if (!in_array($hook, ['edit-tags.php', 'term.php'], true)) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || 'zone' !== $screen->taxonomy) {
        return;
    }
    wp_enqueue_media();
}
add_action('admin_enqueue_scripts', 'mdeangelis_zone_admin_enqueue');

/**
 * Render the inline JS for the Zone media picker (only on zone taxonomy screens).
 */
function mdeangelis_zone_media_picker_js(): void
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || 'zone' !== $screen->taxonomy) {
        return;
    }
    ?>
    <script>
    (function () {
        document.addEventListener('DOMContentLoaded', function () {
            var pick = document.getElementById('mdeangelis-zone-pick');
            var clear = document.getElementById('mdeangelis-zone-clear');
            var input = document.getElementById('mdeangelis-zone-image');
            var preview = document.getElementById('mdeangelis-zone-preview');
            if (!pick || !input || !window.wp || !window.wp.media) { return; }

            var frame = null;
            pick.addEventListener('click', function (e) {
                e.preventDefault();
                if (!frame) {
                    frame = window.wp.media({
                        title: 'Scegli immagine della Zona',
                        button: { text: 'Usa questa immagine' },
                        library: { type: 'image' },
                        multiple: false
                    });
                    frame.on('select', function () {
                        var att = frame.state().get('selection').first().toJSON();
                        input.value = String(att.id || 0);
                        if (preview) {
                            var url = (att.sizes && att.sizes.medium) ? att.sizes.medium.url : att.url;
                            preview.textContent = '';
                            var img = document.createElement('img');
                            img.src = url;
                            img.alt = '';
                            img.style.maxWidth = '240px';
                            img.style.height = 'auto';
                            img.style.borderRadius = '6px';
                            img.style.display = 'block';
                            preview.appendChild(img);
                        }
                    });
                }
                frame.open();
            });

            if (clear) {
                clear.addEventListener('click', function (e) {
                    e.preventDefault();
                    input.value = '0';
                    if (preview) {
                        preview.textContent = 'Nessuna immagine personalizzata (verrà usata la foto automatica di un alloggio della zona).';
                    }
                });
            }
        });
    })();
    </script>
    <?php
}
add_action('admin_footer-edit-tags.php', 'mdeangelis_zone_media_picker_js');
add_action('admin_footer-term.php', 'mdeangelis_zone_media_picker_js');

/**
 * Add "Immagine Zona" field to the Add Zone form (edit-tags.php?taxonomy=zone).
 */
function mdeangelis_zone_add_image_field(): void
{
    wp_nonce_field('mdeangelis_zone_image_save', 'mdeangelis_zone_image_nonce');
    ?>
    <div class="form-field">
        <label for="mdeangelis-zone-image"><?php esc_html_e('Immagine della Zona', 'mhs-rentals'); ?></label>
        <div id="mdeangelis-zone-preview" style="margin:6px 0;"></div>
        <input type="hidden" id="mdeangelis-zone-image" name="mdeangelis_zone_image" value="0">
        <button type="button" class="button" id="mdeangelis-zone-pick"><?php esc_html_e('Scegli immagine', 'mhs-rentals'); ?></button>
        <button type="button" class="button-link" id="mdeangelis-zone-clear" style="margin-left:8px;"><?php esc_html_e('Rimuovi', 'mhs-rentals'); ?></button>
        <p class="description"><?php esc_html_e('Mostrata nella pagina Destinazioni e nelle card delle zone.', 'mhs-rentals'); ?></p>
    </div>
    <?php
}
add_action('zone_add_form_fields', 'mdeangelis_zone_add_image_field');

/**
 * Add "Immagine Zona" field to the Edit Zone form (term.php?taxonomy=zone).
 *
 * @param WP_Term $term Current Zone term.
 */
function mdeangelis_zone_edit_image_field(WP_Term $term): void
{
    wp_nonce_field('mdeangelis_zone_image_save', 'mdeangelis_zone_image_nonce');
    $info = mdeangelis_zone_photo_info((int) $term->term_id);
    $custom_id = $info['is_custom'] ? $info['id'] : 0;
    $preview_html = $info['id'] > 0
        ? wp_get_attachment_image($info['id'], 'medium', false, ['style' => 'max-width:240px;height:auto;border-radius:6px;display:block;'])
        : '';
    ?>
    <tr class="form-field">
        <th scope="row">
            <label for="mdeangelis-zone-image"><?php esc_html_e('Immagine della Zona', 'mhs-rentals'); ?></label>
        </th>
        <td>
            <div id="mdeangelis-zone-preview" style="margin-bottom:8px;">
                <?php if ('' !== $preview_html) : ?>
                    <?php echo wp_kses_post($preview_html); ?>
                    <?php if (!$info['is_custom']) : ?>
                        <p class="description" style="margin-top:4px;"><?php esc_html_e('Attualmente usa in automatico la foto di un alloggio della zona.', 'mhs-rentals'); ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <input type="hidden" id="mdeangelis-zone-image" name="mdeangelis_zone_image" value="<?php echo esc_attr((string) $custom_id); ?>">
            <button type="button" class="button" id="mdeangelis-zone-pick"><?php esc_html_e('Cambia immagine', 'mhs-rentals'); ?></button>
            <button type="button" class="button-link" id="mdeangelis-zone-clear" style="margin-left:8px;"><?php esc_html_e('Ripristina automatica', 'mhs-rentals'); ?></button>
            <p class="description"><?php esc_html_e('Questa immagine appare nella pagina Destinazioni e nelle card delle zone.', 'mhs-rentals'); ?></p>
        </td>
    </tr>
    <?php
}
add_action('zone_edit_form_fields', 'mdeangelis_zone_edit_image_field', 10, 1);

/**
 * Save "Immagine della Zona" term meta when creating or editing a Zone term.
 *
 * @param int $term_id Term ID.
 */
function mdeangelis_zone_save_image_field(int $term_id): void
{
    if (!current_user_can('manage_categories')) {
        return;
    }
    if (!isset($_POST['mdeangelis_zone_image_nonce']) || !wp_verify_nonce(sanitize_key((string) wp_unslash($_POST['mdeangelis_zone_image_nonce'])), 'mdeangelis_zone_image_save')) {
        return;
    }
    if (!isset($_POST['mdeangelis_zone_image'])) {
        return;
    }

    $att_id = absint(wp_unslash((string) $_POST['mdeangelis_zone_image']));
    if ($att_id > 0 && wp_attachment_is_image($att_id)) {
        update_term_meta($term_id, 'image', $att_id);
        update_term_meta($term_id, '_mhs_zone_photo', $att_id);
    } else {
        delete_term_meta($term_id, 'image');
        delete_term_meta($term_id, '_mhs_zone_photo');
        delete_term_meta($term_id, 'photo_id');
    }

    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
    if (function_exists('do_action')) {
        do_action('litespeed_purge_all');
    }
}
add_action('created_zone', 'mdeangelis_zone_save_image_field', 10, 1);
add_action('edited_zone', 'mdeangelis_zone_save_image_field', 10, 1);

/**
 * Show quick back-navigation buttons at the top of the Zone list and Edit Zone screens.
 */
function mdeangelis_zone_admin_back_links(): void
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || 'zone' !== $screen->taxonomy || !in_array($screen->base, ['edit-tags', 'term'], true)) {
        return;
    }

    $zones_url = admin_url('edit-tags.php?taxonomy=zone&post_type=rental');
    $dest_en = get_page_by_path('destinations');
    $dest_it = get_page_by_path('it/destinazioni');
    ?>
    <div class="notice notice-info" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:10px 12px;margin:12px 0;">
        <strong><?php esc_html_e('Navigazione rapida:', 'mhs-rentals'); ?></strong>
        <?php if ('term' === $screen->base) : ?>
            <a class="button button-primary" href="<?php echo esc_url($zones_url); ?>">
                &larr; <?php esc_html_e('Torna a tutte le Zone', 'mhs-rentals'); ?>
            </a>
        <?php endif; ?>
        <?php if ($dest_en instanceof WP_Post) : ?>
            <a class="button button-secondary" href="<?php echo esc_url(admin_url('post.php?post=' . (int) $dest_en->ID . '&action=edit')); ?>">
                &larr; <?php esc_html_e('Torna a Destinazioni (EN)', 'mhs-rentals'); ?>
            </a>
        <?php endif; ?>
        <?php if ($dest_it instanceof WP_Post) : ?>
            <a class="button button-secondary" href="<?php echo esc_url(admin_url('post.php?post=' . (int) $dest_it->ID . '&action=edit')); ?>">
                &larr; <?php esc_html_e('Torna a Destinazioni (IT)', 'mhs-rentals'); ?>
            </a>
        <?php endif; ?>
    </div>
    <?php
}
add_action('admin_notices', 'mdeangelis_zone_admin_back_links');

/**
 * Add "Foto" preview column to the Zone taxonomy table (edit-tags.php?taxonomy=zone).
 *
 * @param array<string,string> $columns Existing columns.
 * @return array<string,string>
 */
function mdeangelis_zone_list_columns(array $columns): array
{
    $out = [];
    foreach ($columns as $key => $label) {
        if ('name' === $key) {
            $out['mdeangelis_zone_photo'] = __('Foto', 'mhs-rentals');
        }
        $out[$key] = $label;
    }
    return $out;
}
add_filter('manage_edit-zone_columns', 'mdeangelis_zone_list_columns');

/**
 * Render the thumbnail inside the Zone table "Foto" column.
 *
 * @param string $content     Default cell content.
 * @param string $column_name Column key.
 * @param int    $term_id     Term ID.
 * @return string
 */
function mdeangelis_zone_list_column_content(string $content, string $column_name, int $term_id): string
{
    if ('mdeangelis_zone_photo' !== $column_name) {
        return $content;
    }
    $info = mdeangelis_zone_photo_info($term_id);
    if ($info['id'] > 0) {
        $img = wp_get_attachment_image($info['id'], 'thumbnail', false, [
            'style' => 'width:52px;height:36px;object-fit:cover;border-radius:4px;display:block;',
        ]);
        if ('' !== $img) {
            return $img;
        }
    }
    return '—';
}
add_filter('manage_zone_custom_column', 'mdeangelis_zone_list_column_content', 10, 3);