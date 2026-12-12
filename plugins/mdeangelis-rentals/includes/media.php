<?php
/**
 * Media groups: one folder per rental inside the media library.
 *
 * Attachments already carry `_mhs_import_key` ("<external_id>:<index>"), which is
 * invisible in the admin. A non-hierarchical taxonomy gives the owner real
 * folders under Media, a column in list mode and a term the media modal can
 * filter on, without duplicating the photo data.
 */

defined('ABSPATH') || exit;

/**
 * Register the `media_rental` taxonomy for attachments.
 */
function mhs_rentals_register_media_taxonomy(): void
{
    register_taxonomy('media_rental', ['attachment'], [
        'labels' => [
            'name' => __('Media groups', 'mhs-rentals'),
            'singular_name' => __('Media group', 'mhs-rentals'),
            'search_items' => __('Search media groups', 'mhs-rentals'),
            'all_items' => __('All media groups', 'mhs-rentals'),
            'edit_item' => __('Edit media group', 'mhs-rentals'),
            'update_item' => __('Update media group', 'mhs-rentals'),
            'add_new_item' => __('Add media group', 'mhs-rentals'),
            'new_item_name' => __('New media group', 'mhs-rentals'),
            'not_found' => __('No media group found', 'mhs-rentals'),
            'menu_name' => __('Media groups', 'mhs-rentals'),
        ],
        'description' => __('One group per rental, so the photos of each home stay together.', 'mhs-rentals'),
        'public' => false,
        'publicly_queryable' => false,
        'show_ui' => true,
        'show_in_menu' => 'upload.php',
        'show_in_nav_menus' => false,
        'show_admin_column' => true,
        'show_tagcloud' => false,
        'hierarchical' => false,
        'query_var' => true,
        'rewrite' => false,
        'update_count_callback' => '_update_generic_term_count',
    ]);
}
add_action('init', 'mhs_rentals_register_media_taxonomy', 5);

/**
 * Term that groups the photos of a rental. The slug follows the rental slug, so
 * the term survives a rename of the listing.
 *
 * @param int $rental_id Rental post ID.
 */
function mhs_rentals_media_term(int $rental_id): int
{
    if ($rental_id <= 0 || get_post_type($rental_id) !== 'rental') {
        return 0;
    }

    $slug = (string) get_post_field('post_name', $rental_id);

    if ($slug === '') {
        return 0;
    }

    $name = trim((string) get_the_title($rental_id));
    $name = $name !== '' ? $name : $slug;

    // Two listings can share a title: add the site reference so the two
    // folders stay distinguishable in the media library.
    if (isset(mhs_rentals_duplicate_titles()[$name])) {
        $external = trim((string) get_post_meta($rental_id, '_mhs_external_id', true));

        if ($external !== '') {
            $name .= ' (' . $external . ')';
        }
    }

    $term = get_term_by('slug', $slug, 'media_rental');

    if ($term instanceof WP_Term) {
        if ($term->name !== $name) {
            wp_update_term((int) $term->term_id, 'media_rental', ['name' => $name]);
        }

        return (int) $term->term_id;
    }

    $created = wp_insert_term($name, 'media_rental', ['slug' => $slug]);

    if (is_wp_error($created)) {
        return 0;
    }

    return (int) $created['term_id'];
}

/**
 * Titles used by more than one rental.
 *
 * @return array<string, true>
 */
function mhs_rentals_duplicate_titles(): array
{
    static $duplicates = null;

    if ($duplicates !== null) {
        return $duplicates;
    }

    $duplicates = [];
    $counts = [];

    $rentals = get_posts([
        'post_type' => 'rental',
        'post_status' => 'any',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ]);

    $titles = [];
    foreach ($rentals as $rental_id) {
        $titles[] = trim((string) get_the_title((int) $rental_id));
    }

    $counts = array_count_values($titles);

    foreach ($counts as $title => $count) {
        if ($count > 1) {
            $duplicates[$title] = true;
        }
    }

    return $duplicates;
}


/**
 * Put an attachment in the folder of its rental.
 *
 * @param int $attachment_id Attachment ID.
 * @param int $rental_id     Rental post ID.
 */
function mhs_rentals_assign_media(int $attachment_id, int $rental_id): void
{
    if ($attachment_id <= 0 || $rental_id <= 0) {
        return;
    }

    $term_id = mhs_rentals_media_term($rental_id);

    if ($term_id <= 0) {
        return;
    }

    wp_set_object_terms($attachment_id, [$term_id], 'media_rental', false);
    update_post_meta($attachment_id, '_mhs_rental_id', $rental_id);
}

/**
 * Create (or rename) the folder when a rental is saved, including the first
 * save of an import.
 */
add_action('save_post_rental', 'mhs_rentals_media_term', 20);

/**
 * Rental filter above the media list: picking a group reloads the library with
 * its slug, which core already translates into a taxonomy query.
 */
function mhs_rentals_media_filter(): void
{
    $screen = get_current_screen();

    if (!$screen || $screen->id !== 'upload') {
        return;
    }

    $terms = get_terms(['taxonomy' => 'media_rental', 'hide_empty' => false]);

    if (is_wp_error($terms) || !$terms) {
        return;
    }

    $current = isset($_GET['media_rental']) ? sanitize_title(wp_unslash((string) $_GET['media_rental'])) : '';

    echo '<label class="screen-reader-text" for="mhs-media-rental">' . esc_html__('Filter by rental', 'mhs-rentals') . '</label>';
    echo '<select name="media_rental" id="mhs-media-rental" onchange="if(this.value){window.location=\'' . esc_url(admin_url('upload.php')) . '?media_rental=\'+encodeURIComponent(this.value)+\'&post_type=attachment\';}else{window.location=\'' . esc_url(admin_url('upload.php')) . '\';}">';
    echo '<option value="">' . esc_html__('All rentals', 'mhs-rentals') . '</option>';

    foreach ($terms as $term) {
        printf(
            '<option value="%s"%s>%s (%d)</option>',
            esc_attr($term->slug),
            selected($current, $term->slug, false),
            esc_html($term->name),
            (int) $term->count
        );
    }

    echo '</select>';
}
add_action('restrict_manage_posts', 'mhs_rentals_media_filter');

/**
 * Create the groups and fill them from the import keys.
 *
 * Runs once per plugin version: on installs imported before the taxonomy
 * existed the photos are already there, only the grouping is missing.
 */
function mhs_rentals_sync_media_groups(): void
{
    if (get_option('mhs_rentals_media_groups') === MHS_RENTALS_VERSION) {
        return;
    }

    $rentals = get_posts([
        'post_type' => 'rental',
        'post_status' => 'any',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ]);

    $by_external = [];

    foreach ($rentals as $rental_id) {
        $rental_id = (int) $rental_id;

        // Create the folder even when the rental has no photos yet.
        mhs_rentals_media_term($rental_id);

        $external = (string) get_post_meta($rental_id, '_mhs_external_id', true);

        if ($external !== '') {
            $by_external[$external] = $rental_id;
        }
    }

    wp_defer_term_counting(true);

    $page = 1;

    do {
        $attachments = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => 200,
            'paged' => $page,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            'meta_key' => '_mhs_import_key',
            'no_found_rows' => true,
        ]);

        foreach ($attachments as $attachment_id) {
            $key = (string) get_post_meta((int) $attachment_id, '_mhs_import_key', true);

            if (!preg_match('/^([^:]+):/', $key, $matches)) {
                continue;
            }

            $rental_id = $by_external[$matches[1]] ?? 0;

            if ($rental_id > 0) {
                mhs_rentals_assign_media((int) $attachment_id, $rental_id);
            }
        }

        $page++;
    } while (count($attachments) === 200);

    wp_defer_term_counting(false);

    update_option('mhs_rentals_media_groups', MHS_RENTALS_VERSION);
}

/**
 * Schedule the media groups sync to run once on plugin activation/update,
 * not on every admin page load.
 */
function mhs_rentals_maybe_schedule_media_sync(): void
{
    if (get_option('mhs_rentals_media_groups') === MHS_RENTALS_VERSION) {
        return;
    }

    // Run once on the next cron tick (typically within a minute)
    if (!wp_next_scheduled('mhs_rentals_sync_media_groups')) {
        wp_schedule_single_event(time() + 60, 'mhs_rentals_sync_media_groups');
    }
}
add_action('admin_init', 'mhs_rentals_maybe_schedule_media_sync');
add_action('mhs_rentals_sync_media_groups', 'mhs_rentals_sync_media_groups');