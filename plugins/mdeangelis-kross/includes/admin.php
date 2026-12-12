<?php
/**
 * Admin: one field on the rental, one page of settings.
 *
 * The link between a home and its Kross property is edited on the home itself,
 * where the photos and the address are; the engine URL, the results pages and
 * the cache live on a settings page, so a change in Kross never needs a code
 * edit. Rates, calendar and property names stay inside Kross: the plugin reads
 * them, it does not own them.
 *
 * @package MHS_Kross
 */

defined('ABSPATH') || exit;

/* -------------------------------------------------------------------------
 * Rental editor: "Kross Booking" box
 * ---------------------------------------------------------------------- */

/**
 * Add the box to the rental editor.
 */
function mhs_kross_add_box(): void
{
    add_meta_box(
        'mhs_kross',
        __('mdeangelis-krossbooking', 'mhs-kross'),
        'mhs_kross_render_box',
        'rental',
        'side',
        'high'
    );
}
add_action('add_meta_boxes_rental', 'mhs_kross_add_box');

/**
 * Keep the box visible and open.
 *
 * WordPress remembers the boxes a user closed in Screen Options, and a box
 * that was collapsed once stays collapsed forever. This one is the link to the
 * booking engine: it is too important to disappear behind a forgotten click.
 *
 * @param array<int,string>|mixed $closed Box ids the user closed.
 * @return array<int,string>|mixed
 */
function mhs_kross_keep_box_open($closed)
{
    if (!is_array($closed)) {
        return $closed;
    }

    return array_values(array_diff($closed, array('mhs_kross')));
}
add_filter('get_user_option_closedpostboxes_rental', 'mhs_kross_keep_box_open');
add_filter('get_user_option_metaboxhidden_rental', 'mhs_kross_keep_box_open');

/**
 * Box markup: the property field, what is in use now, and a suggestion.
 *
 * @param WP_Post $post Rental being edited.
 */
function mhs_kross_render_box(WP_Post $post): void
{
    $slug = mhs_kross_slug($post->ID);
    $properties = mhs_kross_properties();

    wp_nonce_field('mhs_kross_box', 'mhs_kross_nonce');
    ?>
    <p>
        <label for="mhs_kross_slug"><strong><?php esc_html_e('Kross property', 'mhs-kross'); ?></strong></label>
        <select id="mhs_kross_slug" name="mhs_kross_slug" class="widefat">
            <option value=""><?php esc_html_e('— not linked —', 'mhs-kross'); ?></option>
            <?php foreach ($properties as $property) : ?>
                <option value="<?php echo esc_attr($property); ?>" <?php selected($slug, $property); ?>>
                    <?php echo esc_html($property); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>

    <?php if ($slug) : ?>
        <p class="description">
            <?php
            printf(
                /* translators: %s: engine property slug. */
                esc_html__('In use: %s', 'mhs-kross'),
                '<code>' . esc_html($slug) . '</code>'
            );
            ?>
            <br>
            <a href="<?php echo esc_url(mhs_kross_property_url($slug)); ?>" target="_blank" rel="noopener">
                <?php esc_html_e('Open in Kross', 'mhs-kross'); ?>
            </a>
            <br>
            <?php esc_html_e('“Book direct” link:', 'mhs-kross'); ?>
            <code style="word-break:break-all"><?php echo esc_html(mhs_kross_property_url($slug)); ?></code>
            <br>
            <?php esc_html_e('The dates chosen on the page are added to it automatically.', 'mhs-kross'); ?>
        </p>
    <?php else : ?>
        <p class="description"><?php esc_html_e('No property linked: the page shows only the “from” price and the engine link.', 'mhs-kross'); ?></p>
    <?php endif; ?>

    <?php
    $report = get_transient('mhs_kross_sync_report_' . get_current_user_id());

    if (is_array($report)) {
        delete_transient('mhs_kross_sync_report_' . get_current_user_id());
        ?>
        <div class="notice notice-<?php echo !empty($report['ok']) ? 'success' : 'warning'; ?> inline">
            <p><?php echo esc_html((string) ($report['message'] ?? '')); ?></p>
        </div>
        <?php
    }
    ?>

    <?php if ($slug) : ?>
        <?php
        $licence = (string) get_post_meta($post->ID, '_mhs_reg', true);
        $cin = (string) get_post_meta($post->ID, '_mhs_cin', true);
        $details_it = function_exists('mhs_rentals_decode_details')
            ? mhs_rentals_decode_details((string) get_post_meta($post->ID, '_mhs_details_it', true))
            : array();
        $schedules = (array) ($details_it['schedules'] ?? array());
        ?>
        <p class="description">
            <strong><?php esc_html_e('On the site now', 'mhs-kross'); ?></strong><br>
            <?php esc_html_e('Registration:', 'mhs-kross'); ?>
            <code><?php echo esc_html('' !== $licence ? $licence : '—'); ?></code><br>
            <?php esc_html_e('CIN:', 'mhs-kross'); ?>
            <code><?php echo esc_html('' !== $cin ? $cin : '—'); ?></code><br>
            <?php esc_html_e('Check-in:', 'mhs-kross'); ?>
            <code><?php echo esc_html((string) ($schedules['in'] ?? '—')); ?></code>
            <?php esc_html_e('Check-out:', 'mhs-kross'); ?>
            <code><?php echo esc_html((string) ($schedules['out'] ?? '—')); ?></code>
        </p>

        <p class="description">
            <strong><?php esc_html_e('Sync from Kross', 'mhs-kross'); ?></strong><br>
            <?php
            $sync_url = add_query_arg(
                array(
                    'action' => 'mhs_kross_sync',
                    'post_id' => (int) $post->ID,
                    '_wpnonce' => wp_create_nonce('mhs_kross_sync_' . $post->ID),
                ),
                admin_url('admin-post.php')
            );
            ?>
            <a class="button button-secondary" href="<?php echo esc_url($sync_url); ?>">
                <?php esc_html_e('Sync from Kross', 'mhs-kross'); ?>
            </a>
            <br>
            <a href="<?php echo esc_url(add_query_arg('overwrite', '1', $sync_url)); ?>">
                <?php esc_html_e('Sync and replace the fields that are already filled', 'mhs-kross'); ?>
            </a>
            <br>
            <?php esc_html_e('Licence, registration code, check-in/out, occupancy and amenities, read from this home’s page on Kross. Empty fields are filled; nothing written is deleted.', 'mhs-kross'); ?>
        </p>
    <?php endif; ?>

    <?php $suggestions = mhs_kross_suggestions($post->ID); ?>

    <?php if ($suggestions) : ?>
        <p class="description">
            <strong><?php esc_html_e('Looks like', 'mhs-kross'); ?></strong><br>
            <?php foreach ($suggestions as $suggestion) : ?>
                <code><?php echo esc_html($suggestion['slug']); ?></code>
                (<?php echo (int) $suggestion['score']; ?>%)<br>
            <?php endforeach; ?>
            <?php esc_html_e('A hint only: copy the right one into the field.', 'mhs-kross'); ?>
        </p>
    <?php endif; ?>

    <?php if (!$properties) : ?>
        <p class="description">
            <?php esc_html_e('The engine list is empty: check the engine URL on mdeangelis-krossbooking.', 'mhs-kross'); ?>
        </p>
    <?php endif; ?>
    <?php
}

/**
 * Save the property field.
 *
 * An empty field deletes the meta, so the built-in pairing for the ten homes
 * that were matched by hand keeps working.
 *
 * @param int $post_id Rental post ID.
 */
function mhs_kross_save_box(int $post_id): void
{
    if (!isset($_POST['mhs_kross_nonce'])) {
        return;
    }

    $nonce = sanitize_text_field(wp_unslash((string) $_POST['mhs_kross_nonce']));

    if (!wp_verify_nonce($nonce, 'mhs_kross_box')) {
        return;
    }

    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
        return;
    }

    $slug = isset($_POST['mhs_kross_slug'])
        ? sanitize_title(wp_unslash((string) $_POST['mhs_kross_slug']))
        : '';

    if ('' === $slug) {
        delete_post_meta($post_id, mhs_kross_meta_key());

        return;
    }

    update_post_meta($post_id, mhs_kross_meta_key(), $slug);
}
add_action('save_post_rental', 'mhs_kross_save_box');

/* -------------------------------------------------------------------------
 * Rentals list: "Kross" column
 * ---------------------------------------------------------------------- */

/**
 * Add the column to the rentals list.
 *
 * @param array<string,string> $columns Existing columns.
 * @return array<string,string>
 */
function mhs_kross_list_column(array $columns): array
{
    $out = array();

    foreach ($columns as $key => $label) {
        if ('date' === $key) {
            $out['mhs_kross'] = __('Kross', 'mhs-kross');
        }

        $out[$key] = $label;
    }

    if (!isset($out['mhs_kross'])) {
        $out['mhs_kross'] = __('Kross', 'mhs-kross');
    }

    return $out;
}
add_filter('manage_rental_posts_columns', 'mhs_kross_list_column');

/**
 * Print the engine property of each home, or say that there is none.
 *
 * @param string $column  Column key.
 * @param int    $post_id Rental post ID.
 */
function mhs_kross_list_column_content(string $column, int $post_id): void
{
    if ('mhs_kross' !== $column) {
        return;
    }

    $slug = mhs_kross_slug($post_id);

    if ('' === $slug) {
        printf(
            '<span style="color:#b32d2e">%s</span>',
            esc_html__('not linked', 'mhs-kross')
        );

        return;
    }

    printf(
        '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
        esc_url(mhs_kross_property_url($slug)),
        esc_html($slug)
    );
}
add_action('manage_rental_posts_custom_column', 'mhs_kross_list_column_content', 10, 2);

/* -------------------------------------------------------------------------
 * Rentals list: bulk action "Sync from Kross"
 * ---------------------------------------------------------------------- */

/**
 * Add the bulk action to the rentals list.
 *
 * @param array<string,string> $actions Existing actions.
 * @return array<string,string>
 */
function mhs_kross_bulk_actions(array $actions): array
{
    $actions['mhs_kross_sync'] = __('Sync from Kross', 'mhs-kross');
    $actions['mhs_kross_sync_overwrite'] = __('Sync from Kross, replace filled fields', 'mhs-kross');

    return $actions;
}
add_filter('bulk_actions-edit-rental', 'mhs_kross_bulk_actions');

/**
 * Run the sync for every selected home.
 *
 * @param string       $redirect URL to redirect to after the action.
 * @param string       $action   Action name.
 * @param array<int>   $post_ids Selected post IDs.
 */
function mhs_kross_handle_bulk_sync(string $redirect, string $action, array $post_ids): string
{
    if (!in_array($action, array('mhs_kross_sync', 'mhs_kross_sync_overwrite'), true)) {
        return $redirect;
    }

    $overwrite = 'mhs_kross_sync_overwrite' === $action;
    $synced = 0;
    $changed = 0;
    $failed = 0;

    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;

        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            continue;
        }

        $result = mhs_kross_sync_rental($post_id, $overwrite);

        if (!$result['ok']) {
            $failed++;
            continue;
        }

        $synced++;

        if ($result['written']) {
            $changed++;
        }
    }

    return add_query_arg(
        array(
            'mhs_kross_synced' => $synced,
            'mhs_kross_changed' => $changed,
            'mhs_kross_failed' => $failed,
        ),
        $redirect
    );
}
add_filter('handle_bulk_actions-edit-rental', 'mhs_kross_handle_bulk_sync', 10, 3);

/**
 * Report the result of a bulk sync above the rentals list.
 */
function mhs_kross_bulk_notice(): void
{
    if (!isset($_GET['mhs_kross_synced'])) {
        return;
    }

    $screen = get_current_screen();

    if (!$screen || 'edit-rental' !== $screen->id) {
        return;
    }

    $synced = (int) wp_unslash($_GET['mhs_kross_synced']);
    $changed = isset($_GET['mhs_kross_changed']) ? (int) wp_unslash($_GET['mhs_kross_changed']) : 0;
    $failed = isset($_GET['mhs_kross_failed']) ? (int) wp_unslash($_GET['mhs_kross_failed']) : 0;

    printf(
        '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
        $failed > 0 ? 'warning' : 'success',
        esc_html(
            sprintf(
                /* translators: 1: homes read, 2: homes changed, 3: failures. */
                __('Synced from Kross: %1$d homes read, %2$d changed, %3$d not linked or not readable.', 'mhs-kross'),
                $synced,
                $changed,
                $failed
            )
        )
    );
}
add_action('admin_notices', 'mhs_kross_bulk_notice');

/* -------------------------------------------------------------------------
 * Settings → Kross Booking
 * ---------------------------------------------------------------------- */

/**
 * Redirect legacy ?page=mhs-kross to ?page=mdeangelis-kross.
 */
function mhs_kross_legacy_slug_redirect(): void
{
    if (!is_admin() || !current_user_can('manage_options')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
    if ('mhs-kross' === $page) {
        wp_safe_redirect(admin_url('admin.php?page=mdeangelis-kross'));
        exit;
    }
}
add_action('admin_init', 'mhs_kross_legacy_slug_redirect', 1);

/**
 * Add the settings page.
 */
function mhs_kross_add_settings_page(): void
{
    add_menu_page(
        __('mdeangelis-krossbooking', 'mhs-kross'),
        __('mdeangelis-krossbooking', 'mhs-kross'),
        'manage_options',
        'mdeangelis-kross',
        'mhs_kross_render_settings',
        'dashicons-calendar-alt',
        61
    );
}
add_action('admin_menu', 'mhs_kross_add_settings_page');

/**
 * Fields of the settings page, with their type and help text.
 *
 * @return array<string,array{label:string,help:string,type:string}>
 */
function mhs_kross_settings_fields(): array
{
    return array(
        'engine' => array(
            'label' => __('Engine address', 'mhs-kross'),
            'help' => __('Your Kross booking site, no trailing slash. Example: https://myhomesorrento.kross.travel', 'mhs-kross'),
            'type' => 'url',
        ),
        'path_it' => array(
            'label' => __('Results page, Italian', 'mhs-kross'),
            'help' => __('Path after the engine address that lists availability. Example: book/step1', 'mhs-kross'),
            'type' => 'text',
        ),
        'path_en' => array(
            'label' => __('Results page, English', 'mhs-kross'),
            'help' => __('Path after the engine address for the English results. Example: en/apartments', 'mhs-kross'),
            'type' => 'text',
        ),
        'guests' => array(
            'label' => __('Guests when the form is empty', 'mhs-kross'),
            'help' => __('Used by the price lookup and by the availability list when no guest count is given.', 'mhs-kross'),
            'type' => 'number',
        ),
        'cache' => array(
            'label' => __('Cache, minutes', 'mhs-kross'),
            'help' => __('How long the availability of a date range is kept before asking Kross again. Prices for one home follow the same answer.', 'mhs-kross'),
            'type' => 'number',
        ),
    );
}

/**
 * Delete every transient of the plugin.
 *
 * @return int Number of rows removed.
 */
function mhs_kross_flush(): int
{
    global $wpdb;

    $pattern = $wpdb->esc_like('_transient_mhs_kross') . '%';
    $timeout = $wpdb->esc_like('_transient_timeout_mhs_kross') . '%';

    // phpcs:disable WordPress.DB.DirectDatabaseQuery
    $deleted = (int) $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $pattern,
            $timeout
        )
    );
    // phpcs:enable

    if (function_exists('wp_cache_flush_group')) {
        wp_cache_flush_group('options');
    }

    return $deleted;
}

/**
 * Probe the configured IT and EN Kross results endpoints and cache the check.
 *
 * @param bool $fresh Force a live re-check bypassing the 15-minute transient.
 * @return array{checked_at:int,routes:array<string,array{label:string,url:string,code:int,items:int,ok:bool,error:string}>}
 */
function mhs_kross_probe_endpoints(bool $fresh = false): array
{
    $settings = mhs_kross_settings();
    $engine = untrailingslashit((string) ($settings['engine'] ?? ''));
    $path_it = trim((string) ($settings['path_it'] ?? ''), '/');
    $path_en = trim((string) ($settings['path_en'] ?? ''), '/');
    $sig = md5($engine . '|' . $path_it . '|' . $path_en);
    $key = 'mhs_kross_endpoint_check';

    if (!$fresh) {
        $cached = get_transient($key);
        if (is_array($cached) && ($cached['sig'] ?? '') === $sig && isset($cached['routes'])) {
            return $cached;
        }
    }

    $targets = array(
        'it' => array(
            'label' => __('Italiano (path_it)', 'mhs-kross'),
            'url' => '' !== $engine && '' !== $path_it ? $engine . '/' . $path_it : '',
        ),
        'en' => array(
            'label' => __('Inglese (path_en)', 'mhs-kross'),
            'url' => '' !== $engine && '' !== $path_en ? $engine . '/' . $path_en : '',
        ),
    );

    $routes = array();
    foreach ($targets as $lang => $meta) {
        $url = $meta['url'];
        if ('' === $url || 0 !== stripos($url, 'https://')) {
            $routes[$lang] = array(
                'label' => $meta['label'],
                'url' => $url,
                'code' => 0,
                'items' => 0,
                'ok' => false,
                'error' => __('URL HTTPS non configurato', 'mhs-kross'),
            );
            continue;
        }

        $res = wp_safe_remote_get(
            $url,
            array(
                'timeout' => 8,
                'redirection' => 2,
                'user-agent' => 'MyHomeSorrento/1.0 (+' . home_url('/') . ')',
            )
        );

        if (is_wp_error($res)) {
            $routes[$lang] = array(
                'label' => $meta['label'],
                'url' => $url,
                'code' => 0,
                'items' => 0,
                'ok' => false,
                'error' => $res->get_error_message(),
            );
            continue;
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $body = 200 === $code ? (string) wp_remote_retrieve_body($res) : '';
        $items = 200 === $code ? (int) preg_match_all('/<div class="[^"]*listing-item[^"]*"[^>]*>/', $body) : 0;

        $routes[$lang] = array(
            'label' => $meta['label'],
            'url' => $url,
            'code' => $code,
            'items' => $items,
            'ok' => 200 === $code && $items > 0,
            'error' => 200 !== $code
                ? sprintf('HTTP %d', $code)
                : (0 === $items ? __('Pagina 200 ma 0 alloggi rilevati', 'mhs-kross') : ''),
        );
    }

    $result = array(
        'sig' => $sig,
        'checked_at' => time(),
        'routes' => $routes,
    );

    set_transient($key, $result, 15 * MINUTE_IN_SECONDS);

    return $result;
}

/**
 * Save the settings, or empty the cache, when the form is posted.
 */
function mhs_kross_maybe_save_settings(): void
{
    if (!is_admin() || !isset($_POST['mhs_kross_settings_nonce'])) {
        return;
    }

    if (!current_user_can('manage_options')) {
        return;
    }

    $nonce = sanitize_text_field(wp_unslash((string) $_POST['mhs_kross_settings_nonce']));

    if (!wp_verify_nonce($nonce, 'mhs_kross_settings')) {
        return;
    }

    if (isset($_POST['mhs_kross_check_paths'])) {
        $probe = mhs_kross_probe_endpoints(true);
        $it_ok = !empty($probe['routes']['it']['ok']);
        $en_ok = !empty($probe['routes']['en']['ok']);

        add_settings_error(
            'mhs_kross',
            'checked',
            $it_ok && $en_ok
                ? sprintf(
                    'Percorsi Kross verificati: IT (%d alloggi) ed EN (%d alloggi) rispondono entrambi HTTP 200 OK.',
                    (int) ($probe['routes']['it']['items'] ?? 0),
                    (int) ($probe['routes']['en']['items'] ?? 0)
                )
                : 'Verifica completata: uno o entrambi i percorsi Kross hanno restituito un errore. Controlla il riquadro di stato qui sotto.',
            $it_ok && $en_ok ? 'updated' : 'error'
        );

        return;
    }

    if (isset($_POST['mhs_kross_flush'])) {
        $removed = mhs_kross_flush();
        mhs_kross_properties();
        mhs_kross_probe_endpoints(true);

        add_settings_error(
            'mhs_kross',
            'flushed',
            sprintf(
                /* translators: %d: number of cached entries removed. */
                __('Cache emptied: %d entries. The engine list has been read again.', 'mhs-kross'),
                $removed
            ),
            'updated'
        );

        return;
    }

    $defaults = mhs_kross_defaults();
    $clean = array(
        'engine' => untrailingslashit(esc_url_raw(wp_unslash((string) ($_POST['mhs_kross_engine'] ?? '')))),
        'path_it' => trim(sanitize_text_field(wp_unslash((string) ($_POST['mhs_kross_path_it'] ?? ''))), '/'),
        'path_en' => trim(sanitize_text_field(wp_unslash((string) ($_POST['mhs_kross_path_en'] ?? ''))), '/'),
        'guests' => max(1, (int) ($_POST['mhs_kross_guests'] ?? $defaults['guests'])),
        'cache' => max(1, (int) ($_POST['mhs_kross_cache'] ?? $defaults['cache'])),
    );

    update_option('mhs_kross_settings', $clean);
    mhs_kross_flush();

    add_settings_error('mhs_kross', 'saved', __('Settings saved. Cache emptied.', 'mhs-kross'), 'updated');
}
add_action('admin_init', 'mhs_kross_maybe_save_settings');

/**
 * Settings page markup.
 */
function mhs_kross_render_settings(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = mhs_kross_settings();
    $properties = mhs_kross_properties();

    $widget_active = shortcode_exists('kross-booking');
    $widget_opts = get_option('krossbooking_settings', array());
    $widget_opts = is_array($widget_opts) ? $widget_opts : array();
    $widget_hotel = isset($widget_opts['krossbooking_hotel_id'])
        ? trim((string) $widget_opts['krossbooking_hotel_id'])
        : '';
    $widget_id = isset($widget_opts['krossbooking_widget_id'])
        ? absint($widget_opts['krossbooking_widget_id'])
        : 0;
    $widget_ready = $widget_active && '' !== $widget_hotel && $widget_id > 0;
    $engine_host = strtolower((string) wp_parse_url((string) ($settings['engine'] ?? ''), PHP_URL_HOST));
    $host_matches = '' !== $widget_hotel && 0 === strpos($engine_host, strtolower($widget_hotel) . '.');
    $endpoint_probe = mhs_kross_probe_endpoints(false);
    $routes = is_array($endpoint_probe['routes'] ?? null) ? $endpoint_probe['routes'] : array();

    settings_errors('mhs_kross');
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('mdeangelis-krossbooking', 'mhs-kross'); ?></h1>

        <div class="card" style="max-width:52rem;margin:12px 0 18px;padding:12px 16px;">
            <h2 style="margin-top:0;font-size:14px;">
                <?php esc_html_e('Stato integrazione con il plugin ufficiale Kross Booking v6', 'mhs-kross'); ?>
            </h2>
            <p style="margin:6px 0;">
                <strong><?php esc_html_e('Widget v6:', 'mhs-kross'); ?></strong>
                <?php if ($widget_ready) : ?>
                    <span style="color:#007017;font-weight:600;"><?php esc_html_e('Attivo e configurato', 'mhs-kross'); ?></span>
                <?php elseif ($widget_active) : ?>
                    <span style="color:#996800;font-weight:600;"><?php esc_html_e('Plugin attivo ma Hotel ID o Widget ID mancanti', 'mhs-kross'); ?></span>
                <?php else : ?>
                    <span style="color:#b32d2e;font-weight:600;"><?php esc_html_e('Plugin krossbooking-wp-v6 non attivo', 'mhs-kross'); ?></span>
                <?php endif; ?>
                &nbsp;|&nbsp;
                <strong>Hotel ID:</strong> <code><?php echo esc_html('' !== $widget_hotel ? $widget_hotel : '—'); ?></code>
                &nbsp;|&nbsp;
                <strong>Widget ID:</strong> <code><?php echo esc_html($widget_id > 0 ? (string) $widget_id : '—'); ?></code>
            </p>
            <?php if ($widget_ready && !$host_matches && '' !== $engine_host) : ?>
                <p style="margin:6px 0;color:#996800;">
                    <?php
                    printf(
                        /* translators: 1: engine host, 2: hotel id. */
                        esc_html__('Attenzione: il dominio del motore (%1$s) non inizia con Hotel ID (%2$s). Verifica che entrambi puntino allo stesso account Kross.', 'mhs-kross'),
                        esc_html($engine_host),
                        esc_html($widget_hotel)
                    );
                    ?>
                </p>
            <?php endif; ?>
            <p style="margin:6px 0 0;">
                <a class="button button-small" href="<?php echo esc_url(admin_url('options-general.php?page=krossbooking')); ?>">
                    <?php esc_html_e('Apri impostazioni Widget Kross v6', 'mhs-kross'); ?>
                </a>
            </p>

            <hr style="margin:14px 0;border:0;border-top:1px solid #e2e4e7;">

            <h2 style="margin:0 0 8px;font-size:14px;">
                <?php esc_html_e('Verifica percorsi live Kross Booking (IT / EN)', 'mhs-kross'); ?>
            </h2>
            <table class="widefat striped" style="margin:0 0 8px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Lingua', 'mhs-kross'); ?></th>
                        <th><?php esc_html_e('URL interrogato', 'mhs-kross'); ?></th>
                        <th><?php esc_html_e('Stato', 'mhs-kross'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($routes as $route) : ?>
                        <tr>
                            <td><strong><?php echo esc_html((string) ($route['label'] ?? '')); ?></strong></td>
                            <td>
                                <?php if (!empty($route['url'])) : ?>
                                    <a href="<?php echo esc_url((string) $route['url']); ?>" target="_blank" rel="noopener noreferrer">
                                        <code><?php echo esc_html((string) $route['url']); ?></code>
                                    </a>
                                <?php else : ?>
                                    <code>—</code>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($route['ok'])) : ?>
                                    <span style="color:#007017;font-weight:600;">
                                        <?php
                                        printf(
                                            /* translators: 1: HTTP code, 2: properties count. */
                                            esc_html__('OK (HTTP %1$d · %2$d alloggi)', 'mhs-kross'),
                                            (int) ($route['code'] ?? 200),
                                            (int) ($route['items'] ?? 0)
                                        );
                                        ?>
                                    </span>
                                <?php else : ?>
                                    <span style="color:#b32d2e;font-weight:600;">
                                        <?php echo esc_html('ERRORE (' . (string) ($route['error'] ?? 'non raggiungibile') . ')'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="description" style="margin:0;">
                <?php
                printf(
                    /* translators: %s: last check timestamp. */
                    esc_html__('Ultimo controllo: %s (cache 15 min — si aggiorna automaticamente al salvataggio o con il pulsante "Verifica percorsi Kross ora").', 'mhs-kross'),
                    esc_html(wp_date('d/m/Y H:i:s', (int) ($endpoint_probe['checked_at'] ?? time())))
                );
                ?>
            </p>
        </div>

        <p>
            <?php
            printf(
                /* translators: %d: number of properties found on the engine. */
                esc_html__('%d properties found on the engine.', 'mhs-kross'),
                count($properties)
            );
            ?>
            <?php esc_html_e('The link to each home is edited on the home itself, in the “mdeangelis-krossbooking” box.', 'mhs-kross'); ?>
            <a href="<?php echo esc_url(admin_url('edit.php?post_type=rental')); ?>"><?php esc_html_e('Rentals', 'mhs-kross'); ?></a>
        </p>

        <form method="post">
            <?php wp_nonce_field('mhs_kross_settings', 'mhs_kross_settings_nonce'); ?>

            <table class="form-table" role="presentation">
                <tbody>
                <?php foreach (mhs_kross_settings_fields() as $key => $field) : ?>
                    <tr>
                        <th scope="row">
                            <label for="mhs_kross_<?php echo esc_attr($key); ?>"><?php echo esc_html($field['label']); ?></label>
                        </th>
                        <td>
                            <input
                                type="<?php echo esc_attr($field['type']); ?>"
                                id="mhs_kross_<?php echo esc_attr($key); ?>"
                                name="mhs_kross_<?php echo esc_attr($key); ?>"
                                class="regular-text"
                                value="<?php echo esc_attr((string) ($settings[$key] ?? '')); ?>"
                                <?php echo 'number' === $field['type'] ? 'min="1" step="1"' : ''; ?>
                            >
                            <p class="description"><?php echo esc_html($field['help']); ?></p>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <p>
                <button type="submit" class="button button-primary"><?php esc_html_e('Save settings', 'mhs-kross'); ?></button>
                <button type="submit" class="button" name="mhs_kross_check_paths" value="1"><?php esc_html_e('Verifica percorsi Kross ora', 'mhs-kross'); ?></button>
                <button type="submit" class="button" name="mhs_kross_flush" value="1"><?php esc_html_e('Empty cache and re-read the engine', 'mhs-kross'); ?></button>
            </p>
        </form>

        <?php
        $report = get_transient('mhs_kross_sync_report_' . get_current_user_id());

        if (is_array($report)) {
            delete_transient('mhs_kross_sync_report_' . get_current_user_id());
            ?>
            <div class="notice notice-<?php echo !empty($report['ok']) ? 'success' : 'warning'; ?> inline">
                <p><?php echo esc_html((string) ($report['message'] ?? '')); ?></p>
            </div>
            <?php
        }
        ?>

        <h2><?php esc_html_e('Sync the details of every home', 'mhs-kross'); ?></h2>
        <p>
            <?php esc_html_e('Reads licence, registration code, check-in and check-out, occupancy and the amenities from the Kross property page of each linked home. Empty fields are filled; nothing that is already written is deleted.', 'mhs-kross'); ?>
        </p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="mhs_kross_sync_all">
            <?php wp_nonce_field('mhs_kross_sync_all'); ?>
            <p>
                <label>
                    <input type="checkbox" name="mhs_kross_overwrite" value="1">
                    <?php esc_html_e('Replace the values that are already filled', 'mhs-kross'); ?>
                </label>
            </p>
            <p>
                <button type="submit" class="button"><?php esc_html_e('Sync every home from Kross', 'mhs-kross'); ?></button>
            </p>
        </form>

        <h2><?php esc_html_e('What the plugin can change', 'mhs-kross'); ?></h2>
        <p><?php esc_html_e('Here and on each rental: the engine address, the results pages, the property of every home, guests and cache. Rates, calendar and availability stay in Kross and are read from there; the property details (licence, codes, check-in/out, amenities) are copied from Kross into the home.', 'mhs-kross'); ?></p>

        <?php if ($properties) : ?>
            <h2><?php esc_html_e('Properties on the engine', 'mhs-kross'); ?></h2>
            <ul style="columns:2;max-width:52rem">
                <?php foreach ($properties as $property) : ?>
                    <li>
                        <a href="<?php echo esc_url(mhs_kross_property_url($property)); ?>" target="_blank" rel="noopener">
                            <?php echo esc_html($property); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php
}