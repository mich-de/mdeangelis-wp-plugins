<?php
/**
 * Rental list table: zone, starting price, photo count and a content health
 * flag, plus a zone filter and a "needs attention" view.
 *
 * The per-listing checklist lives in the editor; this file gives the same
 * signal at a glance across the whole list, so missing photos or copy are
 * visible without opening every rental.
 */

defined('ABSPATH') || exit;

/**
 * Reasons a listing is not ready, as short labels.
 *
 * @param array<string, mixed> $data Normalised rental data.
 * @return list<string>
 */
function mhs_rentals_health_issues(array $data): array
{
    $issues = [];
    $photos = is_array($data['photo_ids'] ?? null) ? array_filter($data['photo_ids']) : [];
    $ota = is_array($data['ota'] ?? null) ? array_filter($data['ota']) : [];

    if (!$photos) {
        $issues[] = __('no photos', 'mhs-rentals');
    }

    foreach (['en' => __('English', 'mhs-rentals'), 'it' => __('Italian', 'mhs-rentals')] as $lang => $label) {
        $row = is_array($data[$lang] ?? null) ? $data[$lang] : [];

        if ('' === trim((string) ($row['description'] ?? ''))) {
            /* translators: %s: language name. */
            $issues[] = sprintf(__('no %s description', 'mhs-rentals'), $label);
        }
    }

    if ((int) ($data['nightlyFrom'] ?? 0) <= 0) {
        $issues[] = __('no starting price', 'mhs-rentals');
    }

    if ('' === (string) ($data['zone'] ?? '')) {
        $issues[] = __('no zone', 'mhs-rentals');
    }

    if (!$ota) {
        $issues[] = __('no booking link', 'mhs-rentals');
    }

    return $issues;
}

/**
 * Rental ids that still have issues, cached per request.
 *
 * @return list<int>
 */
function mhs_rentals_attention_ids(): array
{
    static $ids = null;

    if (null !== $ids) {
        return $ids;
    }

    $ids = [];
    $posts = get_posts([
        'post_type' => 'rental',
        'post_status' => ['publish', 'draft', 'pending', 'private'],
        'numberposts' => -1,
        'fields' => 'ids',
    ]);

    foreach ($posts as $post_id) {
        if (mhs_rentals_health_issues(mhs_rental_data((int) $post_id))) {
            $ids[] = (int) $post_id;
        }
    }

    return $ids;
}

/**
 * Insert the extra columns after the title.
 *
 * @param array<string, string> $columns Existing columns.
 * @return array<string, string>
 */
function mhs_rentals_list_columns(array $columns): array
{
    $new = [];

    foreach ($columns as $key => $label) {
        $new[$key] = $label;

        if ('title' !== $key) {
            continue;
        }

        $new['mhs_guests']    = __('Guests', 'mhs-rentals');
        $new['mhs_bedrooms']  = __('Bedrooms', 'mhs-rentals');
        $new['mhs_beds']      = __('Beds', 'mhs-rentals');
        $new['mhs_bathrooms'] = __('Bathrooms', 'mhs-rentals');
        $new['mhs_area']      = __('Area (m²)', 'mhs-rentals');
        $new['mhs_price']     = __('From', 'mhs-rentals');
        $new['mhs_photos']    = __('Photos', 'mhs-rentals');
        $new['mhs_health']    = __('Content', 'mhs-rentals');
    }

    // The list is crowded: the feature taxonomy is empty on every listing and
    // the author is not meaningful for imported homes.
    unset($new['taxonomy-feature'], $new['author']);

    return $new;
}
add_filter('manage_rental_posts_columns', 'mhs_rentals_list_columns');

/**
 * Print a column value.
 *
 * @param string $column  Column key.
 * @param int    $post_id Rental id.
 */
function mhs_rentals_list_column(string $column, int $post_id): void
{
    if (!in_array($column, ['mhs_guests', 'mhs_bedrooms', 'mhs_beds', 'mhs_bathrooms', 'mhs_area', 'mhs_price', 'mhs_photos', 'mhs_health'], true)) {
        return;
    }

    $data = mhs_rental_data($post_id);

    $numbers = [
        'mhs_guests' => (int) ($data['guests'] ?? 0),
        'mhs_bedrooms' => (int) ($data['bedrooms'] ?? 0),
        'mhs_beds' => (int) ($data['beds'] ?? 0),
        'mhs_bathrooms' => (int) ($data['bathrooms'] ?? 0),
    ];

    if (isset($numbers[$column])) {
        echo $numbers[$column] > 0 ? esc_html((string) $numbers[$column]) : '&mdash;';
        return;
    }

    if ('mhs_area' === $column) {
        $area = (int) ($data['area'] ?? 0);
        echo $area > 0 ? esc_html(number_format_i18n($area)) : '&mdash;';
        return;
    }

    if ('mhs_price' === $column) {
        $price = (int) ($data['nightlyFrom'] ?? 0);
        echo $price > 0 ? esc_html('€ ' . number_format_i18n($price)) : '&mdash;';
        return;
    }

    if ('mhs_photos' === $column) {
        $photos = is_array($data['photo_ids'] ?? null) ? array_filter($data['photo_ids']) : [];
        echo esc_html((string) count($photos));
        return;
    }

    $issues = mhs_rentals_health_issues($data);

    if (!$issues) {
        printf(
            '<span class="mhs-health mhs-health--ok" title="%1$s"><span aria-hidden="true">✓</span><span class="screen-reader-text">%2$s</span></span>',
            esc_attr__('Content complete', 'mhs-rentals'),
            esc_html__('Content complete', 'mhs-rentals')
        );
        return;
    }

    printf(
        '<span class="mhs-health mhs-health--todo" title="%1$s"><span aria-hidden="true">!</span> %2$d</span>',
        esc_attr(implode(', ', $issues)),
        count($issues)
    );
}
add_action('manage_rental_posts_custom_column', 'mhs_rentals_list_column', 10, 2);

/**
 * Style the health flag and the list table columns.
 */
function mhs_rentals_list_styles(): void
{
    $screen = get_current_screen();

    if (!$screen || 'edit-rental' !== $screen->id) {
        return;
    }

    echo '<style>
        .column-mhs_guests, .column-mhs_bedrooms, .column-mhs_beds,
        .column-mhs_bathrooms, .column-mhs_area { width: 50px; }
        .column-mhs_price { width: 60px; }
        .column-mhs_photos { width: 50px; }
        .column-mhs_health { width: 80px; }
        .column-taxonomy-zone { width: 90px; }
        .column-title { min-width: 180px; }
        .mhs-health { display: inline-flex; align-items: center; gap: .35rem; font-weight: 600; }
        .mhs-health--ok { color: #1a7f37; }
        .mhs-health--todo { color: #b32d2e; }
    </style>';
}
add_action('admin_head-edit.php', 'mhs_rentals_list_styles');

/**
 * Zone filter above the list.
 *
 * @param string $post_type Current post type.
 */
function mhs_rentals_zone_filter(string $post_type): void
{
    if ('rental' !== $post_type) {
        return;
    }

    $terms = get_terms([
        'taxonomy' => 'zone',
        'hide_empty' => false,
    ]);

    if (is_wp_error($terms) || !$terms) {
        return;
    }

    $current = isset($_GET['mhs_zone_filter']) ? sanitize_key(wp_unslash($_GET['mhs_zone_filter'])) : '';

    echo '<label class="screen-reader-text" for="mhs-zone-filter">' . esc_html__('Filter by zone', 'mhs-rentals') . '</label>';
    echo '<select name="mhs_zone_filter" id="mhs-zone-filter">';
    echo '<option value="">' . esc_html__('All zones', 'mhs-rentals') . '</option>';

    foreach ($terms as $term) {
        printf(
            '<option value="%1$s"%2$s>%3$s</option>',
            esc_attr($term->slug),
            selected($current, $term->slug, false),
            esc_html($term->name)
        );
    }

    echo '</select>';
}
add_action('restrict_manage_posts', 'mhs_rentals_zone_filter');

/**
 * Apply the zone filter and the "needs attention" view.
 *
 * @param WP_Query $query Main query.
 */
function mhs_rentals_list_query(WP_Query $query): void
{
    if (!is_admin() || !$query->is_main_query() || 'rental' !== $query->get('post_type')) {
        return;
    }

    $tax_query = [];

    if (isset($_GET['mhs_zone_filter']) && '' !== $_GET['mhs_zone_filter']) {
        $tax_query[] = [
            'taxonomy' => 'zone',
            'field' => 'slug',
            'terms' => sanitize_key(wp_unslash($_GET['mhs_zone_filter'])),
        ];
    }

    if ($tax_query) {
        $query->set('tax_query', $tax_query);
    }

    if (isset($_GET['mhs_health']) && 'missing' === $_GET['mhs_health']) {
        $ids = mhs_rentals_attention_ids();
        $query->set('post__in', $ids ?: [0]);
    }
}
add_action('pre_get_posts', 'mhs_rentals_list_query');

/**
 * Add a "Needs attention" view next to All / Published.
 *
 * @param array<string, string> $views Existing views.
 * @return array<string, string>
 */
function mhs_rentals_attention_view(array $views): array
{
    $ids = mhs_rentals_attention_ids();

    if (!$ids) {
        return $views;
    }

    $url = add_query_arg(
        [
            'post_type' => 'rental',
            'mhs_health' => 'missing',
        ],
        admin_url('edit.php')
    );

    $class = isset($_GET['mhs_health']) && 'missing' === $_GET['mhs_health'] ? ' class="current"' : '';

    $views['mhs_attention'] = sprintf(
        '<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
        esc_url($url),
        $class,
        esc_html__('Needs attention', 'mhs-rentals'),
        count($ids)
    );

    return $views;
}
add_filter('views_edit-rental', 'mhs_rentals_attention_view');

/**
 * Add the "Set price to 0" bulk action.
 *
 * @param array<string, string> $actions Existing bulk actions.
 * @return array<string, string>
 */
function mhs_rentals_bulk_actions(array $actions): array
{
    $actions['mhs_price_zero'] = __('Set price to 0', 'mhs-rentals');

    return $actions;
}
add_filter('bulk_actions-edit-rental', 'mhs_rentals_bulk_actions');

/**
 * Zero the price of every selected rental.
 *
 * `nightlyFrom` becomes 0 (no "from" price anywhere) and every weekly band is
 * set to 0: the periods stay, so filling the amounts back in is all it takes to
 * restore the rates. WordPress has already checked the bulk-action nonce.
 *
 * @param string $redirect Redirect URL.
 * @param string $action   Chosen bulk action.
 * @param int[]  $post_ids Selected rentals.
 */
function mhs_rentals_handle_price_zero(string $redirect, string $action, array $post_ids): string
{
    if ('mhs_price_zero' !== $action) {
        return $redirect;
    }

    $done = 0;

    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;

        if ('rental' !== get_post_type($post_id) || !current_user_can('edit_post', $post_id)) {
            continue;
        }

        $rates = get_post_meta($post_id, '_mhs_rates', true);
        $rates = is_array($rates) ? $rates : [];

        foreach ($rates as $index => $rate) {
            if (!is_array($rate)) {
                unset($rates[$index]);
                continue;
            }

            $rates[$index]['weekly'] = 0;
        }

        update_post_meta($post_id, '_mhs_nightly_from', 0);

        if ($rates) {
            update_post_meta($post_id, '_mhs_rates', array_values($rates));
        }

        $done++;
    }

    return add_query_arg('mhs_price_zero', $done, $redirect);
}
add_filter('handle_bulk_actions-edit-rental', 'mhs_rentals_handle_price_zero', 10, 3);

/**
 * Confirm how many rentals were zeroed.
 */
function mhs_rentals_price_zero_notice(): void
{
    if (!isset($_GET['mhs_price_zero'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only result flag.
        return;
    }

    $count = (int) $_GET['mhs_price_zero']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    printf(
        '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
        esc_html(
            sprintf(
                /* translators: %d: number of rentals. */
                _n('%d rental set to price 0.', '%d rentals set to price 0.', $count, 'mhs-rentals'),
                $count
            )
        )
    );
}
add_action('admin_notices', 'mhs_rentals_price_zero_notice');