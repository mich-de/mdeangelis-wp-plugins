<?php
/**
 * Rental meta fields and the normalized data accessor.
 *
 * DATA CONTRACT — mhs_rental_data(int $post_id): array
 * -------------------------------------------------------------------------
 * The returned array mirrors one entry of `site-mockup/_src/data/listings.json`
 * as closely as WordPress storage allows:
 *
 *   post_id             int      WordPress post ID (extra key, not in listings.json)
 *   id                  string   `_mhs_external_id` — Booking.com style id, e.g. "405301"
 *   slug                string   post_name, e.g. "veranda-villa-preziosa"
 *   zone                string   zone term slug: sorrento | sant-agnello | capri
 *   cover               int      `_mhs_cover` — index of the cover photo
 *   ixOrder             int      `_mhs_order_ix` — position on the /rentals/ list
 *   kind                string   apartment | house | room
 *   name                array    ['en' => string, 'it' => string]
 *   town                array    ['en' => string, 'it' => string]
 *   guests              int
 *   beds                int
 *   bedrooms            int
 *   bathrooms           int
 *   area                int      square metres
 *   reg                 string   regional registration code
 *   cin                 string   national identification code
 *   address             string
 *   lat                 float
 *   lng                 float
 *   places              array    nearby places: [{kind, kindEn, name, nameEn, m, text, source}]
 *   placesSource        string   `_mhs_places_source` — original | estimate
 *   nightlyFrom         int      lowest nightly price, euros
 *   photos              int      `_mhs_photo_count` — photos available in the source bundle
 *   photo_ids           int[]    `_mhs_photos` — attachment IDs imported for this rental,
 *                                in bundle order (the cover comes first)
 *   photo_indices       int[]    `_mhs_photo_indices` — source photo index of each entry
 *                                in photo_ids, so `cover` keeps meaning the original
 *                                index of listings.json
 *   photos_legacy_base  string   `_mhs_photos_legacy_base` — base path for the
 *                                "<base><index>-800.webp" legacy URL convention
 *   ota                 array    ['direct' => url, 'booking' => url, 'airbnb' => url];
 *                                empty strings when a listing is not on that platform
 *                                `direct` is any hosted booking page the owner
 *                                controls (KrossBooking engine, subdomain, ...)
 *   rates               array    weekly bands: [{from, to, weekly, fromPrice}],
 *                                sorted by start date; empty when not set
 *   availability        array    occupied nights: [["YYYY-MM-DD","YYYY-MM-DD"]],
 *                                checkout exclusive; empty when not set
 *   en                  array    decoded `_mhs_details_en`:
 *                                  description (string), mainFeatures (string[]),
 *                                  general (string[]), kitchen (string[]),
 *                                  kitchenTitle (string), bathroomItems (string[]),
 *                                  notSupplied (string[]), comments (string[]),
 *                                  schedules (array{in:string,out:string}),
 *                                  bedroomsDetail (array<array{room:string,beds:string[]}>)
 *                                Any extra key stored in the JSON blob (mandatory,
 *                                optional, cancel, cancelFeatured, kindLabel) is
 *                                passed through untouched.
 *   it                  array    same keys as `en`, Italian text
 *
 * Empty strings and zeroes are returned instead of nulls so templates can print
 * values without extra guards. `rates` and `path` are not stored per post: the
 * REST layer derives them (see includes/rest.php).
 */

defined('ABSPATH') || exit;

/**
 * Meta registry: meta key => [type, expose in REST, sanitizer].
 *
 * @return array<string, array{type: string, rest: bool}>
 */
function mhs_rentals_meta_fields(): array
{
    return [
        '_mhs_external_id' => ['type' => 'string', 'rest' => true],
        '_mhs_zone' => ['type' => 'string', 'rest' => true],
        '_mhs_cover' => ['type' => 'integer', 'rest' => true],
        '_mhs_order_ix' => ['type' => 'integer', 'rest' => true],
        '_mhs_photo_count' => ['type' => 'integer', 'rest' => true],
        '_mhs_kind' => ['type' => 'string', 'rest' => true],
        '_mhs_guests' => ['type' => 'integer', 'rest' => true],
        '_mhs_beds' => ['type' => 'integer', 'rest' => true],
        '_mhs_bedrooms' => ['type' => 'integer', 'rest' => true],
        '_mhs_bathrooms' => ['type' => 'integer', 'rest' => true],
        '_mhs_area' => ['type' => 'integer', 'rest' => true],
        '_mhs_nightly_from' => ['type' => 'integer', 'rest' => true],
        '_mhs_address' => ['type' => 'string', 'rest' => true],
        '_mhs_maps_url' => ['type' => 'string', 'rest' => true],
        '_mhs_lat' => ['type' => 'number', 'rest' => true],
        '_mhs_lng' => ['type' => 'number', 'rest' => true],
        '_mhs_reg' => ['type' => 'string', 'rest' => true],
        '_mhs_cin' => ['type' => 'string', 'rest' => true],
        '_mhs_places' => ['type' => 'string', 'rest' => false],
        '_mhs_places_source' => ['type' => 'string', 'rest' => false],
        '_mhs_name_en' => ['type' => 'string', 'rest' => true],
        '_mhs_name_it' => ['type' => 'string', 'rest' => true],
        '_mhs_town_en' => ['type' => 'string', 'rest' => true],
        '_mhs_town_it' => ['type' => 'string', 'rest' => true],
        '_mhs_description_en' => ['type' => 'string', 'rest' => true],
        '_mhs_description_it' => ['type' => 'string', 'rest' => true],
        '_mhs_details_en' => ['type' => 'string', 'rest' => false],
        '_mhs_details_it' => ['type' => 'string', 'rest' => false],
        '_mhs_photos' => ['type' => 'array', 'rest' => false],
        '_mhs_photo_indices' => ['type' => 'array', 'rest' => false],
        '_mhs_photos_legacy_base' => ['type' => 'string', 'rest' => false],
        '_mhs_ota_direct' => ['type' => 'string', 'rest' => true],
        '_mhs_ota_booking' => ['type' => 'string', 'rest' => true],
        '_mhs_ota_airbnb' => ['type' => 'string', 'rest' => true],
        '_mhs_rates' => ['type' => 'array', 'rest' => false],
        '_mhs_availability' => ['type' => 'array', 'rest' => false],
        '_mhs_ix_amen' => ['type' => 'array', 'rest' => false],
        '_mhs_ix_desc_it' => ['type' => 'string', 'rest' => false],
        '_mhs_i18n' => ['type' => 'array', 'rest' => false],
    ];
}

/**
 * Integer meta keys, kept in one place for the sanitizer.
 *
 * @return string[]
 */
function mhs_rentals_int_meta_keys(): array
{
    return [
        '_mhs_cover',
        '_mhs_order_ix',
        '_mhs_photo_count',
        '_mhs_guests',
        '_mhs_beds',
        '_mhs_bedrooms',
        '_mhs_bathrooms',
        '_mhs_area',
        '_mhs_nightly_from',
    ];
}

/**
 * Register every rental meta key.
 */
function mhs_rentals_register_meta(): void
{
    foreach (mhs_rentals_meta_fields() as $key => $field) {
        $args = [
            'type' => $field['type'],
            'single' => true,
            'show_in_rest' => $field['rest'],
            'sanitize_callback' => 'mhs_rentals_sanitize_meta',
            'auth_callback' => static fn (): bool => current_user_can('edit_posts'),
        ];

        register_post_meta('rental', $key, $args);
    }
}
add_action('init', 'mhs_rentals_register_meta', 7);

/**
 * Recursively clean a decoded JSON structure: strings are text-sanitized and
 * list indexes preserved. Associative keys are kept verbatim because the JSON
 * blobs use camelCase keys (mainFeatures, kitchenTitle, ...).
 *
 * @param mixed $value Raw value.
 * @return mixed
 */
function mhs_rentals_sanitize_deep($value)
{
    if (is_array($value)) {
        $clean = [];

        foreach ($value as $key => $item) {
            $clean_key = is_int($key) ? $key : (string) $key;
            $clean[$clean_key] = mhs_rentals_sanitize_deep($item);
        }

        return $clean;
    }

    if (is_bool($value) || is_int($value) || is_float($value)) {
        return $value;
    }

    return sanitize_text_field((string) $value);
}

/**
 * Store a details array as a JSON string. Invalid input collapses to ''.
 *
 * @param mixed $value Array or JSON string.
 */
function mhs_rentals_encode_details($value): string
{
    if (is_string($value)) {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $decoded = json_decode($value, true);

        if (!is_array($decoded)) {
            return '';
        }

        $value = $decoded;
    }

    if (!is_array($value)) {
        return '';
    }

    return (string) wp_json_encode(mhs_rentals_sanitize_deep($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * Keep only positive attachment IDs, deduplicated and re-indexed.
 *
 * @param mixed $value Array, comma separated string or single ID.
 * @return int[]
 */
function mhs_rentals_sanitize_id_list($value): array
{
    if (is_string($value)) {
        $value = preg_split('/[\s,]+/', $value) ?: [];
    }

    if (!is_array($value)) {
        $value = [$value];
    }

    $ids = [];

    foreach ($value as $item) {
        $id = absint($item);

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

/**
 * Positive-or-zero integer list, order preserved, duplicates dropped.
 *
 * Photo indices start at 0, so this is not the same as the ID list sanitizer.
 *
 * @param mixed $value Array, comma separated string or single index.
 * @return int[]
 */
function mhs_rentals_sanitize_index_list($value): array
{
    if (is_string($value)) {
        $value = preg_split('/[\s,]+/', $value) ?: [];
    }

    if (!is_array($value)) {
        $value = [$value];
    }

    $out = [];
    $seen = [];

    foreach ($value as $item) {
        if (!is_numeric($item)) {
            continue;
        }

        $index = (int) $item;

        if ($index < 0 || isset($seen[$index])) {
            continue;
        }

        $seen[$index] = true;
        $out[] = $index;
    }

    return $out;
}

/**
 * Bilingual block: ['it' => ['title' => ..., 'content' => ..., 'excerpt' => ...]].
 * Extra locales are accepted so the importer can grow without a schema change.
 *
 * @param mixed $value Raw value.
 * @return array<string, array{title: string, content: string, excerpt: string}>
 */
function mhs_rentals_sanitize_i18n($value): array
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : [];
    }

    if (!is_array($value)) {
        return [];
    }

    $clean = [];

    foreach ($value as $locale => $block) {
        if (!is_array($block)) {
            continue;
        }

        $content = isset($block['content']) ? (string) $block['content'] : '';
        // The bundle ships finished HTML (inline SVG icons included) and only an
        // administrator can run the importer: keep it verbatim. A logged in user
        // without unfiltered_html is filtered.
        $trusted = current_user_can('unfiltered_html');

        $clean[sanitize_key((string) $locale)] = [
            'title' => isset($block['title']) ? sanitize_text_field((string) $block['title']) : '',
            'content' => $trusted ? $content : wp_kses_post($content),
            'excerpt' => isset($block['excerpt']) ? sanitize_text_field((string) $block['excerpt']) : '',
        ];
    }

    return $clean;
}

/**
 * Weekly rate bands: [{from, to, weekly, fromPrice}], sorted by start date.
 *
 * Dates are plain YYYY-MM-DD strings, the same the static build and the
 * front-end JS compare with `>=`/`<=`. A band with a missing or inverted range
 * is dropped instead of being repaired, so the editor shows what is stored.
 * A weekly rate of 0 is kept: the period survives a price wipe (bulk "Set price
 * to 0") and the amount can be filled back in later.
 *
 * @param mixed $value Array, JSON string or single row.
 * @return array<int, array{from: string, to: string, weekly: int, fromPrice: bool}>
 */
function mhs_rentals_sanitize_rates($value): array
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : [];
    }

    if (!is_array($value)) {
        return [];
    }

    $out = [];

    foreach ($value as $row) {
        if (!is_array($row)) {
            continue;
        }

        $from = isset($row['from']) ? sanitize_text_field((string) $row['from']) : '';
        $to = isset($row['to']) ? sanitize_text_field((string) $row['to']) : '';
        $weekly = isset($row['weekly']) ? (int) $row['weekly'] : 0;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            continue;
        }

        if ($to < $from || $weekly < 0) {
            continue;
        }

        $out[] = [
            'from' => $from,
            'to' => $to,
            'weekly' => $weekly,
            'fromPrice' => !empty($row['fromPrice']),
        ];
    }

    usort($out, static fn (array $a, array $b): int => strcmp($a['from'], $b['from']));

    return $out;
}

/**
 * Occupied nights: [["YYYY-MM-DD", "YYYY-MM-DD"], ...], checkout exclusive.
 *
 * @param mixed $value Array, JSON string or single pair.
 * @return array<int, array{0: string, 1: string}>
 */
function mhs_rentals_sanitize_availability($value): array
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : [];
    }

    if (!is_array($value)) {
        return [];
    }

    $out = [];
    $seen = [];

    foreach ($value as $row) {
        if (!is_array($row) || count($row) < 2) {
            continue;
        }

        $start = sanitize_text_field((string) $row[0]);
        $end = sanitize_text_field((string) $row[1]);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            continue;
        }

        if ($end <= $start) {
            continue;
        }

        $key = $start . '|' . $end;

        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $out[] = [$start, $end];
    }

    usort($out, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));

    return $out;
}

/**
 * Single sanitizer dispatcher registered for every meta key.
 *
 * @param mixed  $value     Raw submitted value.
 * @param string $meta_key  Meta key being written.
 * @param string $meta_type Unused, provided by the meta API.
 * @return mixed
 */
function mhs_rentals_sanitize_meta($value, string $meta_key = '', string $meta_type = 'post')
{
    if ($meta_key === '_mhs_photos') {
        return mhs_rentals_sanitize_id_list($value);
    }

    if ($meta_key === '_mhs_photo_indices') {
        return mhs_rentals_sanitize_index_list($value);
    }

    if ($meta_key === '_mhs_ota_direct' || $meta_key === '_mhs_ota_booking' || $meta_key === '_mhs_ota_airbnb') {
        return is_scalar($value) ? esc_url_raw(trim((string) $value), ['http', 'https']) : '';
    }

    if ($meta_key === '_mhs_description_en' || $meta_key === '_mhs_description_it') {
        // Plain text with blank lines between paragraphs: keep the newlines.
        return is_scalar($value) ? trim(sanitize_textarea_field((string) $value)) : '';
    }

    if ($meta_key === '_mhs_i18n') {
        return mhs_rentals_sanitize_i18n($value);
    }

    if ($meta_key === '_mhs_rates') {
        return mhs_rentals_sanitize_rates($value);
    }

    if ($meta_key === '_mhs_availability') {
        return mhs_rentals_sanitize_availability($value);
    }

    if ($meta_key === '_mhs_ix_amen') {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($value)) {
            return [];
        }

        return array_slice(array_values(array_map('mhs_rentals_sanitize_deep', $value)), 0, 8);
    }

    if ($meta_key === '_mhs_details_en' || $meta_key === '_mhs_details_it') {
        return mhs_rentals_encode_details($value);
    }

    if ($meta_key === '_mhs_maps_url') {
        return esc_url_raw((string) $value, ['http', 'https']);
    }

    if ($meta_key === '_mhs_lat' || $meta_key === '_mhs_lng') {
        if (is_string($value)) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    if (in_array($meta_key, mhs_rentals_int_meta_keys(), true)) {
        return absint($value);
    }

    if ($meta_key === '_mhs_zone' || $meta_key === '_mhs_kind') {
        return sanitize_key((string) $value);
    }

    if (is_scalar($value)) {
        return sanitize_text_field((string) $value);
    }

    return '';
}

/**
 * Empty details skeleton used when a post has no JSON blob yet.
 *
 * @return array<string, mixed>
 */
function mhs_rentals_details_defaults(): array
{
    return [
        'mainFeatures' => [],
        'general' => [],
        'kitchen' => [],
        'kitchenTitle' => '',
        'bathroomItems' => [],
        'notSupplied' => [],
        'comments' => [],
        'schedules' => ['in' => '', 'out' => ''],
        'bedroomsDetail' => [],
    ];
}

/**
 * Decode a JSON array meta value; invalid or empty input gives an empty list.
 *
 * @param string $json Raw meta value.
 * @return array<int|string, mixed>
 */
function mhs_rentals_decode_list(string $json): array
{
    $decoded = $json !== '' ? json_decode($json, true) : null;

    return is_array($decoded) ? $decoded : [];
}

/**
 * Decode a details JSON string and fill missing keys with the skeleton values.
 *
 * @param string $json Raw meta value.
 * @return array<string, mixed>
 */
function mhs_rentals_decode_details(string $json): array
{
    $decoded = $json !== '' ? json_decode($json, true) : null;

    if (!is_array($decoded)) {
        return mhs_rentals_details_defaults();
    }

    $details = array_replace(mhs_rentals_details_defaults(), $decoded);

    if (!is_array($details['schedules'])) {
        $details['schedules'] = ['in' => '', 'out' => ''];
    }

    return $details;
}

/**
 * Normalized rental data for templates, the REST layer and the importer.
 *
 * See the data contract at the top of this file.
 *
 * @param int $post_id Rental post ID.
 * @return array<string, mixed>
 */
function mhs_rental_data(int $post_id): array
{
    $zone_terms = wp_get_object_terms($post_id, 'zone', ['fields' => 'slugs']);
    $zone = is_array($zone_terms) && $zone_terms ? (string) $zone_terms[0] : (string) get_post_meta($post_id, '_mhs_zone', true);

    $photo_ids = mhs_rentals_sanitize_id_list(get_post_meta($post_id, '_mhs_photos', true));
    $photo_count = (int) get_post_meta($post_id, '_mhs_photo_count', true);
    $legacy_base = (string) get_post_meta($post_id, '_mhs_photos_legacy_base', true);
    $photo_indices = mhs_rentals_sanitize_index_list(get_post_meta($post_id, '_mhs_photo_indices', true));

    // Installations imported before the index map existed: the attachment order
    // is the source order, so positions are good enough.
    if (!$photo_indices) {
        $photo_indices = range(0, max(0, count($photo_ids) - 1));
        $photo_indices = $photo_ids ? $photo_indices : [];
    }

    if ($photo_count === 0) {
        $photo_count = count($photo_ids);
    }

    $lat = (float) get_post_meta($post_id, '_mhs_lat', true);
    $lng = (float) get_post_meta($post_id, '_mhs_lng', true);

    return [
        'post_id' => $post_id,
        'id' => (string) get_post_meta($post_id, '_mhs_external_id', true),
        'slug' => (string) get_post_field('post_name', $post_id),
        'zone' => $zone,
        // _mhs_cover stores the photo_indices index of the cover (set by importer/admin).
        'cover' => (int) get_post_meta($post_id, '_mhs_cover', true),
        'ixOrder' => (int) get_post_meta($post_id, '_mhs_order_ix', true),
        'kind' => (string) get_post_meta($post_id, '_mhs_kind', true),
        'name' => [
            'en' => (string) get_post_meta($post_id, '_mhs_name_en', true),
            'it' => (string) get_post_meta($post_id, '_mhs_name_it', true),
        ],
        'town' => [
            'en' => (string) get_post_meta($post_id, '_mhs_town_en', true),
            'it' => (string) get_post_meta($post_id, '_mhs_town_it', true),
        ],
        'guests' => (int) get_post_meta($post_id, '_mhs_guests', true),
        'beds' => (int) get_post_meta($post_id, '_mhs_beds', true),
        'bedrooms' => (int) get_post_meta($post_id, '_mhs_bedrooms', true),
        'bathrooms' => (int) get_post_meta($post_id, '_mhs_bathrooms', true),
        'area' => (int) get_post_meta($post_id, '_mhs_area', true),
        'reg' => (string) get_post_meta($post_id, '_mhs_reg', true),
        'cin' => (string) get_post_meta($post_id, '_mhs_cin', true),
        'address' => (string) get_post_meta($post_id, '_mhs_address', true),
        'mapsUrl' => (string) get_post_meta($post_id, '_mhs_maps_url', true),
        'places' => mhs_rentals_resolve_places($post_id, $lat, $lng),
        'placesSource' => (string) get_post_meta($post_id, '_mhs_places_source', true),
        'lat' => $lat,
        'lng' => $lng,
        'nightlyFrom' => (int) get_post_meta($post_id, '_mhs_nightly_from', true),
        'photos' => $photo_count,
        'photo_ids' => $photo_ids,
        'photo_indices' => $photo_indices,
        'photos_legacy_base' => $legacy_base,
        'ota' => [
            'direct' => (string) get_post_meta($post_id, '_mhs_ota_direct', true),
            'booking' => (string) get_post_meta($post_id, '_mhs_ota_booking', true),
            'airbnb' => (string) get_post_meta($post_id, '_mhs_ota_airbnb', true),
        ],
        'rates' => mhs_rentals_sanitize_rates(get_post_meta($post_id, '_mhs_rates', true)),
        'availability' => mhs_rentals_sanitize_availability(get_post_meta($post_id, '_mhs_availability', true)),
        'ixAmen' => mhs_rentals_sanitize_meta(get_post_meta($post_id, '_mhs_ix_amen', true), '_mhs_ix_amen'),
        'ixDescIt' => (string) get_post_meta($post_id, '_mhs_ix_desc_it', true),
        'en' => ['description' => (string) get_post_meta($post_id, '_mhs_description_en', true)]
            + mhs_rentals_decode_details((string) get_post_meta($post_id, '_mhs_details_en', true)),
        'it' => ['description' => (string) get_post_meta($post_id, '_mhs_description_it', true)]
            + mhs_rentals_decode_details((string) get_post_meta($post_id, '_mhs_details_it', true)),
    ];
}

/* -------------------------------------------------------------------------
 * Zone mirror
 * ---------------------------------------------------------------------- */

/**
 * Keep the mirrored `_mhs_zone` meta in sync when the zone term is changed
 * from the block editor, the classic metabox or the importer.
 *
 * @param int    $object_id  Post ID.
 * @param array  $terms      Term slugs (or IDs) assigned.
 * @param array  $tt_ids     Term taxonomy IDs.
 * @param string $taxonomy   Taxonomy name.
 */
function mhs_rentals_sync_zone_meta($object_id, array $terms, array $tt_ids, string $taxonomy): void
{
    if ($taxonomy !== 'zone' || !$terms) {
        return;
    }

    $first = reset($terms);

    // The block editor sends term IDs, wp_set_object_terms() calls send slugs.
    if (is_numeric($first)) {
        $term = get_term((int) $first, 'zone');
        $slug = $term instanceof WP_Term ? (string) $term->slug : '';
    } else {
        $slug = sanitize_key((string) $first);
    }

    if ($slug !== '') {
        update_post_meta((int) $object_id, '_mhs_zone', $slug);
    }
}
add_action('set_object_terms', 'mhs_rentals_sync_zone_meta', 10, 4);