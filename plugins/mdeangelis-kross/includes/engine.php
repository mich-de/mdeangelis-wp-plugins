<?php
/**
 * Kross Booking engine: URLs, results page, prices.
 *
 * The engine was imported with the old property names, so a listing on this
 * site and a property in Kross are two different things: the link between them
 * lives per rental (see mapping.php). Everything here reads the engine over
 * HTTP from the server, never from the visitor's browser: inside a cross-site
 * iframe the engine loses its own results when third-party cookies are blocked,
 * which is the default in current browsers.
 *
 * @package MHS_Kross
 */

defined('ABSPATH') || exit;

/**
 * Values the plugin uses when the editor has not changed them.
 *
 * @return array<string,mixed>
 */
function mhs_kross_defaults(): array
{
    return array(
        'engine' => 'https://myhomesorrento.kross.travel',
        'path_it' => 'book/step1',
        'path_en' => 'en/apartments',
        'guests' => 2,
        'cache' => 30,
    );
}

/**
 * Settings saved from the Kross page in the admin, with defaults filled in.
 *
 * Everything the plugin reads about the engine goes through here, so the
 * editor can move to a new engine URL or results page without a code change.
 *
 * @return array<string,mixed>
 */
function mhs_kross_settings(): array
{
    $saved = get_option('mhs_kross_settings', array());
    $saved = is_array($saved) ? $saved : array();
    $out = mhs_kross_defaults();

    foreach ($out as $key => $default) {
        if (isset($saved[$key]) && '' !== $saved[$key] && null !== $saved[$key]) {
            $out[$key] = $saved[$key];
        }
    }

    return (array) apply_filters('mhs_kross_settings', $out);
}

/**
 * One setting.
 *
 * @param string $key Setting name.
 * @param mixed  $fallback Value used when the setting is missing.
 * @return mixed
 */
function mhs_kross_option(string $key, mixed $fallback = null): mixed
{
    $settings = mhs_kross_settings();

    return $settings[$key] ?? $fallback;
}

/**
 * Engine base URL, without the language prefix.
 */
function mhs_kross_engine(): string
{
    return (string) apply_filters('mhs_kross_engine', untrailingslashit((string) mhs_kross_option('engine')));
}

/**
 * Property page of the engine.
 *
 * Property pages are language neutral: `/la-veranda-di-villa-preziosa` works,
 * `/en/la-veranda-di-villa-preziosa` does not.
 *
 * @param string $slug Engine property slug.
 */
function mhs_kross_property_url(string $slug): string
{
    $slug = trim($slug, '/');

    if ('' === $slug) {
        return mhs_kross_engine();
    }

    return apply_filters('mhs_kross_property_url', mhs_kross_engine() . '/' . $slug, $slug);
}

/**
 * Direct booking link for a home, with the selected dates filled in.
 *
 * This is what the "Book direct" button opens: the property page on the
 * engine, already carrying the stay, so the visitor starts from the dates they
 * picked on the site instead of an empty calendar.
 *
 * @param int    $post_id Rental post ID.
 * @param string $from    Arrival as Y-m-d.
 * @param string $to      Departure as Y-m-d.
 * @param int    $guests  Number of guests, 0 to use the default.
 */
function mhs_kross_booking_url(int $post_id, string $from = '', string $to = '', int $guests = 0): string
{
    $slug = mhs_kross_slug($post_id);

    if ('' === $slug) {
        return '';
    }

    $url = mhs_kross_property_url($slug);
    $stay = mhs_kross_validate_stay($from, $to, $guests > 0 ? $guests : (int) mhs_kross_option('guests', 2));

    if (null === $stay) {
        return $url;
    }

    $from = $stay['from'];
    $to = $stay['to'];
    $guests = $stay['guests'];

    $args = array(
        'from' => $from,
        'to' => $to,
        'guests_rooms' => $guests . ',0;',
    );

    return (string) apply_filters('mhs_kross_booking_url', add_query_arg($args, $url), $post_id, $from, $to, $guests);
}

/**
 * Language of the current request.
 */
function mhs_kross_lang(): string
{
    if (function_exists('sms_lang')) {
        return sms_lang();
    }

    return str_starts_with((string) get_locale(), 'it') ? 'it' : 'en';
}

/**
 * Engine home for a language: Italian at the root, English under /en.
 *
 * @param string|null $lang Language slug, defaults to the current one.
 */
function mhs_kross_engine_url(?string $lang = null): string
{
    $lang = $lang ?: mhs_kross_lang();
    $url = 'it' === $lang ? mhs_kross_engine() . '/' : mhs_kross_engine() . '/en';

    return (string) apply_filters('mhs_kross_engine_url', $url, $lang);
}

/**
 * Results page of the engine for a date range.
 *
 * Kross answers on /book/step1 in Italian and on /en/apartments in English;
 * both read `from`, `to` and `guests_rooms` (`adults,children;` per room).
 *
 * @param string      $from   Arrival as Y-m-d, empty to open the search.
 * @param string      $to     Departure as Y-m-d.
 * @param int         $guests Number of guests.
 * @param string|null $lang   Language slug.
 */
function mhs_kross_results_url(string $from = '', string $to = '', int $guests = 2, ?string $lang = null): string
{
    $lang = $lang ?: mhs_kross_lang();
    $path = 'it' === $lang ? (string) mhs_kross_option('path_it') : (string) mhs_kross_option('path_en');
    $url = mhs_kross_engine() . '/' . trim($path, '/');
    $guests = max(1, min(20, $guests));
    $stay = ('' !== $from && '' !== $to) ? mhs_kross_validate_stay($from, $to, $guests) : null;
    $args = array();

    if (null !== $stay) {
        $args = array(
            'from' => $stay['from'],
            'to' => $stay['to'],
            'guests_rooms' => $stay['guests'] . ',0;',
        );
    }

    if ($args) {
        $url = add_query_arg($args, $url);
    }

    return (string) apply_filters('mhs_kross_results_url', $url, $from, $to, $guests, $lang);
}

/**
 * Availability and prices for a date range, read from the engine.
 *
 * Each home that is free ships as a `listing-item` element (id, price,
 * occupancy) plus an `additional_data` object (name, photo, address, URL), so
 * one request gives the whole list. Cached for half an hour.
 *
 * @param string      $from   Arrival as Y-m-d.
 * @param string      $to     Departure as Y-m-d.
 * @param int         $guests Number of guests.
 * @param string|null $lang   Language slug.
 * @return array{items:array<int,array<string,mixed>>,cached:bool,url:string}
 */
function mhs_kross_results(string $from, string $to, int $guests = 2, ?string $lang = null): array
{
    $stay = mhs_kross_validate_stay($from, $to, $guests);

    if (null === $stay) {
        return array('items' => array(), 'cached' => false, 'url' => '');
    }

    $from = $stay['from'];
    $to = $stay['to'];
    $guests = $stay['guests'];
    $lang = $lang ?: mhs_kross_lang();
    $url = mhs_kross_results_url($from, $to, $guests, $lang);
    $key = 'mhs_kross_' . md5($lang . '|' . $from . '|' . $to . '|' . $guests);
    $items = get_transient($key);

    if (is_array($items)) {
        return array('items' => $items, 'cached' => true, 'url' => $url);
    }

    $html = mhs_kross_get($url);
    $items = '' !== $html ? mhs_kross_parse($html, $from, $to, $guests) : array();
    $minutes = max(1, (int) mhs_kross_option('cache', 30));

    set_transient($key, $items, $items ? $minutes * MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS);

    return array('items' => $items, 'cached' => false, 'url' => $url);
}

/**
 * GET a page from the engine.
 *
 * @param string $url Absolute URL.
 */
function mhs_kross_get(string $url): string
{
    $response = wp_safe_remote_get(
        $url,
        array(
            'timeout' => 12,
            'user-agent' => 'MyHomeSorrento/1.0 (+' . home_url('/') . ')',
        )
    );

    if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
        return '';
    }

    return (string) wp_remote_retrieve_body($response);
}

/**
 * Turn the engine results page into a list of homes.
 *
 * @param string $html   Results page markup.
 * @param string $from   Arrival date, carried into each detail link.
 * @param string $to     Departure date.
 * @param int    $guests Guests.
 * @return array<int,array<string,mixed>>
 */
function mhs_kross_parse(string $html, string $from = '', string $to = '', int $guests = 2): array
{
    $extra = array();
    $items = array();

    if (preg_match_all("/additional_data\['apt-(\d+)'\] = (\{.*?\});\s*<\/script>/s", $html, $rows, PREG_SET_ORDER)) {
        foreach ($rows as $row) {
            $json = json_decode($row[2], true);

            if (is_array($json)) {
                $extra[(int) $row[1]] = $json;
            }
        }
    }

    if (!preg_match_all('/<div class="[^"]*listing-item[^"]*"[^>]*>/', $html, $tags)) {
        return $items;
    }

    foreach ($tags[0] as $tag) {
        if (!preg_match('/data-id="(\d+)"/', $tag, $match)) {
            continue;
        }

        $id = (int) $match[1];
        $data = $extra[$id] ?? array();

        $price = 0.0;
        if (preg_match('/data-calcpricefrom="([\d.,]+)"/', $tag, $match)) {
            $price = (float) str_replace(',', '.', $match[1]);
        }

        $path = (string) wp_parse_url((string) ($data['url'] ?? ''), PHP_URL_PATH);
        $slug = trim($path, '/');
        $link = '' !== $slug ? mhs_kross_property_url($slug) : '';

        if ('' !== $link && '' !== $from && '' !== $to) {
            $link = add_query_arg(
                array('from' => $from, 'to' => $to, 'guests_rooms' => max(1, $guests) . ',0;'),
                $link
            );
        }

        $items[] = array(
            'id' => $id,
            'slug' => $slug,
            'name' => mhs_kross_clean((string) ($data['name'] ?? '')),
            'url' => $link,
            'image' => (string) ($data['images'][0] ?? ''),
            'address' => mhs_kross_clean((string) ($data['address'] ?? '')),
            'city' => mhs_kross_clean((string) ($data['city'] ?? '')),
            'guests' => (int) preg_replace('/[^0-9]/', '', (string) ($data['max_occupancy_str'] ?? '')),
            'price' => $price,
            'instant' => false !== strpos($tag, 'data-instant_booking="1"'),
            'cancelled' => false !== strpos($tag, 'data-free_cancellation="1"'),
        );
    }

    usort(
        $items,
        static function (array $a, array $b): int {
            return $a['price'] <=> $b['price'];
        }
    );

    return $items;
}

/**
 * Plain text from an engine string.
 *
 * Entities are decoded and non-breaking spaces removed: the engine sends
 * `&nbsp;` where a home has no address, which would print as a lone dash.
 *
 * @param string $text Raw value.
 */
function mhs_kross_clean(string $text): string
{
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = str_replace("\xC2\xA0", ' ', $text);

    return trim($text, " \t\n\r\0\x0B·-");
}

/**
 * Total price of one home for a date range.
 *
 * The results page lists every free home with the price of the stay; a home
 * that is not in the list is not available for those dates.
 *
 * @param int    $post_id Rental post ID.
 * @param string $from    Arrival as Y-m-d.
 * @param string $to      Departure as Y-m-d.
 * @param int    $guests  Number of guests.
 * @return array{available:bool,price:int,label:string,url:string}
 */
function mhs_kross_stay_price(int $post_id, string $from, string $to, int $guests = 2): array
{
    $empty = array('available' => false, 'price' => 0, 'label' => '', 'url' => '');

    if ($post_id <= 0 || 'rental' !== get_post_type($post_id) || 'publish' !== get_post_status($post_id)) {
        return $empty;
    }

    $stay = mhs_kross_validate_stay($from, $to, $guests);

    if (null === $stay) {
        return $empty;
    }

    $slug = mhs_kross_slug($post_id);

    if ('' === $slug) {
        return $empty;
    }

    $from = $stay['from'];
    $to = $stay['to'];
    $guests = $stay['guests'];
    $key = 'mhs_kross_stay_' . md5($post_id . '|' . $from . '|' . $to . '|' . $guests);
    $cached = get_transient($key);

    if (is_array($cached)) {
        return $cached;
    }

    $results = mhs_kross_results($from, $to, $guests);
    $url = add_query_arg(
        array('from' => $from, 'to' => $to, 'guests_rooms' => $guests . ',0;'),
        mhs_kross_property_url($slug)
    );

    $out = array(
        'available' => false,
        'price' => 0,
        'label' => __('Not available for these dates.', 'mhs-kross'),
        'url' => $url,
    );

    foreach ($results['items'] as $item) {
        if ($slug !== ($item['slug'] ?? '')) {
            continue;
        }

        $price = (int) ($item['price'] ?? 0);
        $nights = mhs_kross_nights($from, $to);

        if ($price > 0) {
            $out = array(
                'available' => true,
                'price' => $price,
                /* translators: 1: price, 2: number of nights. */
                'label' => (string) sprintf(
                    _n('%1$s total for %2$d night', '%1$s total for %2$d nights', $nights, 'mhs-kross'),
                    mhs_kross_money($price),
                    $nights
                ),
                'url' => (string) $item['url'],
            );
        }

        break;
    }

    set_transient($key, $out, $out['available'] ? 20 * MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS);

    return $out;
}

/**
 * Formatted amount, following the site language.
 *
 * @param int $amount Amount in euro.
 */
function mhs_kross_money(int $amount): string
{
    if (function_exists('sms_price')) {
        return sms_price($amount);
    }

    return '€ ' . number_format_i18n($amount);
}

/**
 * Number of nights between two Y-m-d dates.
 *
 * @param string $from Arrival.
 * @param string $to   Departure.
 */
function mhs_kross_nights(string $from, string $to): int
{
    $from = trim($from);
    $to = trim($to);
    $utc = new DateTimeZone('UTC');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $utc);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to, $utc);

    if (
        !$start
        || !$end
        || $start->format('Y-m-d') !== $from
        || $end->format('Y-m-d') !== $to
        || $end <= $start
    ) {
        return 0;
    }

    return (int) $start->diff($end)->days;
}

/**
 * Validate a Y-m-d stay date within the allowed booking horizon (today .. +730 days).
 *
 * @param string $date Raw value.
 */
function mhs_kross_date(string $date): string
{
    $date = trim($date);

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return '';
    }

    $tz = wp_timezone();
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);

    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        return '';
    }

    $today = new DateTimeImmutable('today', $tz);
    $horizon = $today->modify('+730 days');

    if ($parsed < $today || $parsed > $horizon) {
        return '';
    }

    return $date;
}

/**
 * Validate stay dates, stay span (1..90 nights), and guest count (1..20).
 *
 * Rejects out-of-range guest counts instead of clamping them so invalid AJAX
 * probes (e.g. guests=999) never trigger upstream Kross calls or transient writes.
 *
 * @param string $from   Arrival as Y-m-d.
 * @param string $to     Departure as Y-m-d.
 * @param int    $guests Raw guest count.
 * @return array{from:string,to:string,nights:int,guests:int}|null
 */
function mhs_kross_validate_stay(string $from, string $to, int $guests = 2): ?array
{
    $from = mhs_kross_date($from);
    $to = mhs_kross_date($to);

    if ('' === $from || '' === $to || $to <= $from) {
        return null;
    }

    $nights = mhs_kross_nights($from, $to);

    if ($nights < 1 || $nights > 90) {
        return null;
    }

    if ($guests < 1 || $guests > 20) {
        return null;
    }

    return array(
        'from' => $from,
        'to' => $to,
        'nights' => $nights,
        'guests' => $guests,
    );
}