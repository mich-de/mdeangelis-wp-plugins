<?php
/**
 * Daily refresh of the Kross cache.
 *
 * Nothing on the site breaks without it: every read has a transient and
 * expires on its own. The daily job only keeps the first visitor of the day
 * from paying the fetch, by renewing the property pages (licence, codes,
 * amenities) and the open days of the next twelve months for every linked
 * home.
 *
 * @package MHS_Kross
 */

defined('ABSPATH') || exit;

const MHS_KROSS_REFRESH_HOOK = 'mhs_kross_daily_refresh';

/**
 * Refresh the cached Kross data of every linked home.
 */
function mhs_kross_refresh_cache(): void
{
    $rentals = get_posts(
        array(
            'post_type' => 'rental',
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
        )
    );

    $homes = 0;

    foreach ($rentals as $post_id) {
        $post_id = (int) $post_id;
        $slug = mhs_kross_slug($post_id);

        if ('' === $slug) {
            continue;
        }

        // Property page (six-hour cache): drop it, then read it again, so the
        // next visitor finds a fresh copy.
        delete_transient('mhs_kross_prop_it_' . md5($slug));
        delete_transient('mhs_kross_prop_en_' . md5($slug));
        mhs_kross_property_html($slug, 'it');
        mhs_kross_property_html($slug, 'en');

        // Open days (one-hour cache).
        $html = mhs_kross_property_html($slug, 'it');
        $idrt = mhs_kross_property_idrt($html);

        if ('' !== $idrt) {
            delete_transient('mhs_kross_ava_' . $idrt);
        }

        mhs_kross_availability($post_id);
        $homes++;
    }

    update_option(
        'mhs_kross_last_refresh',
        array(
            'time' => time(),
            'homes' => $homes,
        ),
        false
    );
}
add_action(MHS_KROSS_REFRESH_HOOK, 'mhs_kross_refresh_cache');

/**
 * Schedule the daily run if it is missing.
 *
 * The event is registered on every request (not only on activation) so a
 * cron table emptied by a migration or a plugin reset repairs itself.
 */
function mhs_kross_schedule_refresh(): void
{
    if (!wp_next_scheduled(MHS_KROSS_REFRESH_HOOK)) {
        wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'daily', MHS_KROSS_REFRESH_HOOK);
    }
}
add_action('init', 'mhs_kross_schedule_refresh', 30);

/**
 * Remove the event when the plugin is deactivated.
 */
function mhs_kross_unschedule_refresh(): void
{
    wp_clear_scheduled_hook(MHS_KROSS_REFRESH_HOOK);
}
register_deactivation_hook(MHS_KROSS_FILE, 'mhs_kross_unschedule_refresh');