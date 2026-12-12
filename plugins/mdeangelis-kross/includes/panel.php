<?php
/**
 * Live price on the rental page.
 *
 * The panel sends the dates and the guest count to this site's own AJAX
 * endpoint; the answer comes from the engine, read by the server (see
 * engine.php). No third-party script runs in the browser, so ad blockers and
 * third-party cookie rules do not hide the price.
 *
 * @package MHS_Kross
 */

defined('ABSPATH') || exit;

/**
 * Hand the rental page what it needs to ask for the live price.
 *
 * Printed before the theme script so the panel finds it on the first run.
 */
function mhs_kross_panel_data(): void
{
    if (!is_singular('rental') || !function_exists('mhs_kross_slug')) {
        return;
    }

    $post_id = (int) get_queried_object_id();

    if ($post_id <= 0 || '' === mhs_kross_slug($post_id)) {
        return;
    }

    $json = wp_json_encode(
        array(
            'ajax' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mhs_kross_price'),
            'post' => $post_id,
            'i18n' => array(
                'loading' => __('Checking the live price…', 'mhs-kross'),
                'unavailable' => __('Not available for these dates.', 'mhs-kross'),
            ),
        )
    );

    if (!wp_script_is('sms-main', 'registered') && !wp_script_is('sms-main', 'enqueued')) {
        return;
    }

    wp_add_inline_script('sms-main', 'window.mhsKross = ' . $json . ';', 'before');
}
add_action('wp_enqueue_scripts', 'mhs_kross_panel_data', 30);

/**
 * Check and increment the per-IP rate limit for live price lookups.
 *
 * Allows up to 30 requests per 60-second window per REMOTE_ADDR using object
 * cache atomic increment when available, or a fixed-key transient bucket.
 */
function mhs_kross_price_rate_limited(): bool
{
    $raw_ip = isset($_SERVER['REMOTE_ADDR']) ? trim((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $ip = filter_var($raw_ip, FILTER_VALIDATE_IP) ? $raw_ip : 'unknown';
    $window = (int) floor(time() / 60);
    $limit = 30;

    if (wp_using_ext_object_cache()) {
        $cache_key = 'mhs_kross_rl_' . md5($ip . '|' . $window);
        wp_cache_add($cache_key, 0, 'mhs_kross_rl', 90);
        $count = (int) wp_cache_incr($cache_key, 1, 'mhs_kross_rl');

        return $count > $limit;
    }

    $key = 'mhs_kross_rl_' . substr(md5($ip), 0, 16);
    $bucket = get_transient($key);

    if (!is_array($bucket) || (int) ($bucket['w'] ?? 0) !== $window) {
        set_transient($key, array('w' => $window, 'c' => 1), 90);

        return false;
    }

    $count = (int) ($bucket['c'] ?? 0) + 1;
    set_transient($key, array('w' => $window, 'c' => $count), 90);

    return $count > $limit;
}

/**
 * Price of one home for a date range, for the panel.
 */
function mhs_kross_price_ajax(): void
{
    check_ajax_referer('mhs_kross_price', 'nonce');

    if (mhs_kross_price_rate_limited()) {
        wp_send_json_error(
            array('message' => __('Too many requests. Please try again shortly.', 'mhs-kross')),
            429
        );
    }

    $post_id = isset($_POST['post']) ? (int) wp_unslash($_POST['post']) : 0;
    $raw_from = isset($_POST['from']) ? sanitize_text_field(wp_unslash((string) $_POST['from'])) : '';
    $raw_to = isset($_POST['to']) ? sanitize_text_field(wp_unslash((string) $_POST['to'])) : '';
    $default_guests = (int) mhs_kross_option('guests', 2);
    $raw_guests = isset($_POST['guests']) ? (int) wp_unslash($_POST['guests']) : $default_guests;

    if (
        $post_id <= 0
        || 'rental' !== get_post_type($post_id)
        || 'publish' !== get_post_status($post_id)
        || '' === mhs_kross_slug($post_id)
    ) {
        wp_send_json_error(array('message' => 'Invalid stay parameters'), 400);
    }

    $stay = mhs_kross_validate_stay($raw_from, $raw_to, $raw_guests);

    if (null === $stay) {
        wp_send_json_error(array('message' => 'Invalid stay parameters'), 400);
    }

    wp_send_json_success(mhs_kross_stay_price($post_id, $stay['from'], $stay['to'], $stay['guests']));
}
add_action('wp_ajax_mhs_kross_price', 'mhs_kross_price_ajax');
add_action('wp_ajax_nopriv_mhs_kross_price', 'mhs_kross_price_ajax');