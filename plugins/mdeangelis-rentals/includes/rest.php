<?php
/**
 * Public REST payload.
 *
 * Route `mhs/v1/listings` returns the exact object the static front-end loads
 * from `assets/js/data.js` into `window.MHS`, so `index-live.js`, `site.js` and
 * `ix-map.js` keep working unchanged:
 *
 *   {
 *     listings: [ { id, slug, zone, kind, guests, name{en,it}, town{en,it},
 *                   cover, from, rates[{from,to,weekly,fromPrice}], photos,
 *                   path{en,it} } ],
 *     availability: { source, updated, listings: { "<id>": [["YYYY-MM-DD","YYYY-MM-DD"]] } },
 *     zones: { "<slug>": { name{en,it}, ground } },
 *     wa: "<whatsapp number>",
 *     live: [ { id, guests, bedrooms, ppNight, weekly, descIt, amen[], beachM, townM } ],
 *     paths: { homes: { en, it } },
 *     ui: { "<key>": { en, it } }
 *   }
 *
 * Notes on derived values:
 * - `rates` comes from `_mhs_rates`; a listing without stored bands gets one
 *   open-ended band computed from `_mhs_nightly_from`. The
 *   `mhs_rentals_listing_rates` filter can still replace the whole table.
 * - `availability` comes from `_mhs_availability` (occupied nights, checkout
 *   exclusive) and can be replaced by the `mhs_rentals_availability` filter.
 * - `live` is a reduced list used by the home/cards blocks (description teaser,
 *   first four amenities with an icon). It is rebuilt from the listing meta.
 * - `ui` comes from the theme (`inc/copy.php`) when present, so translations are
 *   not duplicated in the plugin. Fall back to a small core set otherwise.
 *
 * The whole payload is cached in a transient and invalidated on rental saves,
 * deletions and term changes.
 */

defined('ABSPATH') || exit;

if (!defined('MHS_RENTALS_CACHE_KEY')) {
    define('MHS_RENTALS_CACHE_KEY', 'mhs_rentals_payload_v1');
}

if (!defined('MHS_RENTALS_CACHE_TTL')) {
    define('MHS_RENTALS_CACHE_TTL', 6 * HOUR_IN_SECONDS);
}

/**
 * Register both routes. Both are public: they only expose published listings.
 */
function mhs_rentals_rest_register(): void
{
    register_rest_route('mhs/v1', '/listings', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'mhs_rentals_rest_listings',
        'permission_callback' => '__return_true',
        'args' => [
            'fresh' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'Bypass the transient cache.',
            ],
        ],
    ]);

    register_rest_route('mhs/v1', '/zones', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'mhs_rentals_rest_zones',
        'permission_callback' => '__return_true',
    ]);
}
add_action('rest_api_init', 'mhs_rentals_rest_register');

/**
 * GET /wp-json/mhs/v1/listings
 *
 * @param WP_REST_Request $request Current request.
 * @return WP_REST_Response
 */
function mhs_rentals_rest_listings(WP_REST_Request $request): WP_REST_Response
{
    $fresh = (bool) $request->get_param('fresh') && current_user_can('edit_posts');
    $cache_status = 'MISS';
    $payload = mhs_rentals_payload($fresh, $cache_status);
    $response = rest_ensure_response($payload);
    $response->header('X-MHS-Cache', $cache_status);

    return $response;
}

/**
 * GET /wp-json/mhs/v1/zones — zone cards with their palette and photo pointer.
 *
 * @return WP_REST_Response
 */
function mhs_rentals_rest_zones(): WP_REST_Response
{
    $out = [];

    foreach (mhs_rentals_zone_payload() as $slug => $zone) {
        $term = get_term_by('slug', $slug, 'zone');
        $link = $term instanceof WP_Term ? get_term_link($term) : '';

        $out[$slug] = $zone + [
            'photo_id' => $term instanceof WP_Term ? (string) get_term_meta($term->term_id, 'photo_id', true) : '',
            'photo_index' => $term instanceof WP_Term ? (int) get_term_meta($term->term_id, 'photo_index', true) : 0,
            'count' => $term instanceof WP_Term ? (int) $term->count : 0,
            'url' => is_string($link) ? $link : '',
        ];
    }

    return rest_ensure_response($out);
}

/**
 * Cached payload accessor.
 *
 * @param bool $fresh Skip the cache.
 * @return array<string, mixed>
 */
function mhs_rentals_payload(bool $fresh = false, ?string &$cache_status = null): array
{
    if (!$fresh) {
        $cached = get_transient(MHS_RENTALS_CACHE_KEY);

        if (is_array($cached) && isset($cached['listings'])) {
            $cache_status = 'HIT';
            return $cached;
        }

        $cache_status = 'MISS';
    } else {
        $cache_status = 'BYPASS';
    }

    $payload = mhs_rentals_build_payload();

    set_transient(MHS_RENTALS_CACHE_KEY, $payload, (int) MHS_RENTALS_CACHE_TTL);

    return $payload;
}

/**
 * Build the payload from published rentals.
 *
 * @return array<string, mixed>
 */
function mhs_rentals_build_payload(): array
{
    $listings = [];
    $live = [];
    $calendars = [];

    $query = new WP_Query([
        'post_type' => 'rental',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
    ]);

    // Pre-load zone terms to avoid N+1 queries in mhs_rental_data
    $post_ids = wp_list_pluck($query->posts, 'ID');
    if ($post_ids) {
        update_object_term_cache($post_ids, 'post');
    }

    foreach ($query->posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }

        $rental = mhs_rental_data($post->ID);

        // A post without an external id still needs a stable key for the JS.
        if ($rental['id'] === '') {
            $rental['id'] = (string) $post->ID;
        }

        $listings[] = mhs_rentals_payload_listing($rental);
        $live[] = mhs_rentals_payload_live($rental);
        $calendars[(string) $rental['id']] = isset($rental['availability']) && is_array($rental['availability'])
            ? $rental['availability']
            : [];
    }

    wp_reset_postdata();

    return [
        'listings' => $listings,
        'availability' => mhs_rentals_availability_payload(array_column($listings, 'id'), $calendars),
        'zones' => mhs_rentals_zone_payload(),
        'wa' => mhs_rentals_whatsapp(),
        'live' => $live,
        'paths' => mhs_rentals_paths(),
        'ui' => mhs_rentals_ui_strings(),
    ];
}

/**
 * One entry of `listings`, shaped like data.js.
 *
 * @param array<string, mixed> $rental Normalized rental (see meta.php).
 * @return array<string, mixed>
 */
function mhs_rentals_payload_listing(array $rental): array
{
    $nightly = (int) $rental['nightlyFrom'];
    $paths = mhs_rentals_paths();
    $slug = (string) $rental['slug'];
    $homes = isset($paths['homes']) && is_array($paths['homes']) ? $paths['homes'] : ['en' => 'rentals/', 'it' => 'it/affitti/'];

    $default_rates = [[
        'from' => '2000-01-01',
        'to' => '2099-12-31',
        'weekly' => $nightly * 7,
        'fromPrice' => false,
    ]];

    $stored = isset($rental['rates']) && is_array($rental['rates']) ? $rental['rates'] : [];
    $rates = $stored ? $stored : $default_rates;
    $rates = apply_filters('mhs_rentals_listing_rates', $rates, $rental);
    $rates = is_array($rates) && $rates ? array_values($rates) : $default_rates;

    return [
        'id' => (string) $rental['id'],
        'slug' => $slug,
        'zone' => (string) $rental['zone'],
        'kind' => (string) $rental['kind'],
        'guests' => (int) $rental['guests'],
        'name' => [
            'en' => (string) ($rental['name']['en'] ?? ''),
            'it' => (string) ($rental['name']['it'] ?? ''),
        ],
        'town' => [
            'en' => (string) ($rental['town']['en'] ?? ''),
            'it' => (string) ($rental['town']['it'] ?? ''),
        ],
        // Cover index in payload: mhs_rental_data already returns cover as the
        // index within photo_ids (which has cover first). Use it directly.
        'cover' => (int) $rental['cover'],
        'from' => $nightly,
        'rates' => $rates,
        'photos' => (int) $rental['photos'],
        'path' => [
            'en' => (string) ($homes['en'] ?? 'rentals/') . $slug . '/',
            'it' => (string) ($homes['it'] ?? 'it/affitti/') . $slug . '/',
        ],
    ];
}

/**
 * One entry of `live`: teaser text, price per person per night, amenity icons.
 *
 * @param array<string, mixed> $rental Normalized rental.
 * @return array<string, mixed>
 */
function mhs_rentals_payload_live(array $rental): array
{
    $guests = max(1, (int) $rental['guests']);
    $weekly = (int) $rental['nightlyFrom'] * 7;

    $features_it = isset($rental['it']['mainFeatures']) && is_array($rental['it']['mainFeatures'])
        ? array_values(array_filter($rental['it']['mainFeatures'], 'is_string'))
        : [];
    $features_en = isset($rental['en']['mainFeatures']) && is_array($rental['en']['mainFeatures'])
        ? array_values(array_filter($rental['en']['mainFeatures'], 'is_string'))
        : [];

    $amen = [];
    $count = min(4, max(count($features_it), count($features_en)));

    for ($i = 0; $i < $count; $i++) {
        $it = $features_it[$i] ?? '';
        $en = $features_en[$i] ?? $it;
        $item = [
            'it' => (string) $it,
            'en' => (string) $en,
            'icon' => mhs_rentals_feature_icon($it !== '' ? $it : $en),
        ];

        $meters = mhs_rentals_distance_meters($it !== '' ? $it : $en);
        $is_place = preg_match('/spiaggia|beach|citt[aà]|\bcity\b|\btown\b|centro/iu', $it . ' ' . $en) === 1;

        if ($meters > 0 && $is_place) {
            $item['meters'] = $meters;
            $item['kind'] = preg_match('/spiaggia|beach/iu', $it . ' ' . $en) === 1 ? 'beach' : 'town';
        }

        $amen[] = $item;
    }

    $description = (string) ($rental['it']['description'] ?? '');
    $stored_amen = isset($rental['ixAmen']) && is_array($rental['ixAmen']) ? array_values($rental['ixAmen']) : [];
    $stored_desc = isset($rental['ixDescIt']) ? (string) $rental['ixDescIt'] : '';

    return [
        'id' => (string) $rental['id'],
        'guests' => (int) $rental['guests'],
        'bedrooms' => (int) $rental['bedrooms'],
        'ppNight' => round($weekly / 7 / $guests, 2),
        'weekly' => $weekly,
        'descIt' => $stored_desc !== '' ? $stored_desc : mhs_rentals_teaser($description),
        'amen' => $stored_amen ?: $amen,
        'beachM' => mhs_rentals_distance_by_kind($features_it, $features_en, 'beach'),
        'townM' => mhs_rentals_distance_by_kind($features_it, $features_en, 'town'),
    ];
}

/**
 * Short Italian teaser used by the cards: 120 characters, cut on a word boundary.
 *
 * @param string $text Full description.
 */
function mhs_rentals_teaser(string $text): string
{
    $text = trim(wp_strip_all_tags($text));

    if ($text === '') {
        return '';
    }

    // Split on UTF-8 characters without depending on mbstring.
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);

    if (!is_array($chars) || count($chars) <= 120) {
        return $text;
    }

    $cut = implode('', array_slice($chars, 0, 120));
    $space = strrpos($cut, ' ');

    if ($space !== false && $space > (int) (strlen($cut) * 0.6)) {
        $cut = substr($cut, 0, $space);
    }

    return rtrim($cut, " \t\n\r\0\x0B.,;:") . '...';
}

/**
 * Match a feature label against the icon table of the static build.
 *
 * @param string $label Feature label, Italian or English.
 */
function mhs_rentals_feature_icon(string $label): string
{
    $map = [
        '/vista.*mare|sea view|fronte mare|sea ?front|waterfront/iu' => 'sea',
        '/spiaggia|beach/iu' => 'beach',
        '/citt[aà]|\bcity\b|\btown\b|centro|centre|center/iu' => 'town',
        '/asciugacapelli|hair ?dryer/iu' => 'hairdryer',
        '/air[ -]?cond|\baria\b|condiz|clim/iu' => 'ac',
        '/internet|wi-?fi/iu' => 'wifi',
        '/satellit|televis|\btv\b/iu' => 'tv',
        '/camino|fireplace/iu' => 'fire',
        '/riscald|heat|pompa/iu' => 'heat',
        '/park|parch|posto auto/iu' => 'parking',
        '/piscina|pool/iu' => 'pool',
        '/barbecue|bbq/iu' => 'bbq',
        '/balcon/iu' => 'balcony',
        '/terrazz|terrace/iu' => 'terrace',
        '/recintat|fenced/iu' => 'fence',
        '/giardin|garden/iu' => 'leaf',
        '/tennis/iu' => 'tennis',
        '/ascens|\blift\b|elevator/iu' => 'lift',
        '/frigo|refrigerat|fridge/iu' => 'fridge',
        '/congelat|freezer/iu' => 'freezer',
        '/forno|oven/iu' => 'oven',
        '/microonde|microwave/iu' => 'microwave',
        '/lavastov|dishwasher/iu' => 'dishwasher',
        '/lavatrice|washing/iu' => 'washer',
        '/bollitore|kettle/iu' => 'kettle',
        '/caffett|coffee/iu' => 'coffee',
        '/tostapane|toaster/iu' => 'toaster',
        '/stoviglie|posate|crockery|cutlery|dishes/iu' => 'cutlery',
        '/utensil|cucin|kitchen/iu' => 'pot',
        '/ferro da stiro|\biron\b/iu' => 'iron',
        '/vasca|bath ?tub|bathtub/iu' => 'tub',
        '/doccia|shower/iu' => 'shower',
        '/\bwc\b|toilet/iu' => 'wc',
        '/zanzarier|mosquito/iu' => 'net',
        '/no smoking|fumator|smok/iu' => 'nosmoke',
        '/ammett|ammess|admitted|animali|animals?\b|pets?\b/iu' => 'paw',
        '/m²|\bmq\b|alloggio|property|area/iu' => 'area',
    ];

    foreach ($map as $pattern => $icon) {
        if (preg_match($pattern, $label) === 1) {
            return $icon;
        }
    }

    return 'check';
}

/**
 * Read "900 m" / "1 km" out of a distance feature label.
 *
 * @param string $label Feature label.
 */
function mhs_rentals_distance_meters(string $label): int
{
    if (preg_match('/(\d+(?:[.,]\d+)?)\s*(km|m)\b/iu', $label, $match) !== 1) {
        return 0;
    }

    $value = (float) str_replace(',', '.', $match[1]);

    return (int) round(strtolower($match[2]) === 'km' ? $value * 1000 : $value);
}

/**
 * Distance to the beach or to the town, 0 when the label is absent.
 *
 * @param string[] $features_it Italian labels.
 * @param string[] $features_en English labels.
 * @param string   $kind        'beach' or 'town'.
 */
function mhs_rentals_distance_by_kind(array $features_it, array $features_en, string $kind): int
{
    $pattern = $kind === 'beach' ? '/spiaggia|beach/iu' : '/citt[aà]|\bcity\b|\btown\b|centro/iu';

    foreach (array_merge($features_it, $features_en) as $label) {
        if (preg_match($pattern, (string) $label) === 1) {
            $meters = mhs_rentals_distance_meters((string) $label);

            if ($meters > 0) {
                return $meters;
            }
        }
    }

    return 0;
}

/**
 * Zones map for the front end: slug => name + palette ground.
 *
 * @return array<string, array{name: array{en: string, it: string}, ground: string}>
 */
function mhs_rentals_zone_payload(): array
{
    $out = [];

    foreach (mhs_rentals_zone_definitions() as $slug => $fallback) {
        $term = get_term_by('slug', $slug, 'zone');
        $name = $term instanceof WP_Term ? $term->name : $fallback['name'];
        $ground = $term instanceof WP_Term ? (string) get_term_meta($term->term_id, 'ground', true) : '';

        $name_it = $term instanceof WP_Term ? (string) get_term_meta($term->term_id, 'name_it', true) : '';
        $out[$slug] = [
            'name' => ['en' => $name, 'it' => $name_it !== '' ? $name_it : $name],
            'ground' => $ground !== '' ? $ground : $fallback['ground'],
        ];
    }

    return $out;
}

/**
 * Listing URL prefixes, overridable with a filter.
 *
 * @return array{homes: array{en: string, it: string}}
 */
function mhs_rentals_paths(): array
{
    $paths = [
        'homes' => [
            'en' => 'rentals/',
            'it' => 'it/affitti/',
        ],
    ];

    $filtered = apply_filters('mhs_rentals_paths', $paths);

    return is_array($filtered) && isset($filtered['homes']) ? $filtered : $paths;
}

/**
 * Public availability feed.
 *
 * `$calendars` maps listing id => occupied nights as stored in the post meta;
 * when it is missing the default is an empty calendar map, so a channel
 * manager integration can still replace everything through the filter.
 *
 * @param string[] $ids Listing ids present in the payload.
 * @param array<string, array<int, array{0: string, 1: string}>> $calendars Per-listing calendars.
 * @return array{source: string, updated: string, listings: array<string, array<int, array{0: string, 1: string}>>}
 */
function mhs_rentals_availability_payload(array $ids, array $calendars = []): array
{
    $listings = [];

    foreach (array_map('strval', $ids) as $id) {
        $listings[$id] = isset($calendars[$id]) && is_array($calendars[$id]) ? array_values($calendars[$id]) : [];
    }

    $default = [
        'source' => $listings ? 'meta' : 'plugin',
        'updated' => gmdate('c'),
        'listings' => $listings,
    ];

    $filtered = apply_filters('mhs_rentals_availability', $default);

    return is_array($filtered) ? $filtered : $default;
}

/**
 * WhatsApp number shown in the floating action button.
 */
function mhs_rentals_whatsapp(): string
{
    $number = (string) get_option('mhs_rentals_whatsapp', '');

    if ($number === '') {
        $constants_file = trailingslashit(get_template_directory()) . 'inc/constants.php';

        if (is_readable($constants_file)) {
            $constants = include $constants_file;

            if (is_array($constants) && isset($constants['WA'])) {
                $number = (string) $constants['WA'];
            }
        }
    }

    return (string) apply_filters('mhs_rentals_whatsapp', $number);
}

/**
 * Interface strings. The theme ships the full English/Italian copy in
 * `inc/copy.php`; reuse it when available instead of duplicating 200 strings.
 *
 * @return array<string, array{en: string, it: string}>
 */
function mhs_rentals_ui_strings(): array
{
    $defaults = [
        'skip' => ['en' => 'Skip to content', 'it' => 'Vai al contenuto'],
        'homesN' => ['en' => 'homes', 'it' => 'alloggi'],
        'home1' => ['en' => 'home', 'it' => 'alloggio'],
        'from' => ['en' => 'from', 'it' => 'da'],
        'night' => ['en' => 'night', 'it' => 'notte'],
        'nights' => ['en' => 'nights', 'it' => 'notti'],
        'guestsN' => ['en' => 'guests', 'it' => 'ospiti'],
        'bedroom' => ['en' => 'bedroom', 'it' => 'camera'],
        'bedrooms' => ['en' => 'bedrooms', 'it' => 'camere'],
        'bathroom' => ['en' => 'bathroom', 'it' => 'bagno'],
        'bathrooms' => ['en' => 'bathrooms', 'it' => 'bagni'],
        'sqm' => ['en' => 'm²', 'it' => 'm²'],
        'avail' => ['en' => 'available', 'it' => 'disponibile'],
        'unavail' => ['en' => 'not available', 'it' => 'non disponibile'],
        'nAvail' => ['en' => 'Available', 'it' => 'Disponibile'],
        'nNot' => ['en' => 'Not available for these dates', 'it' => 'Non disponibile per queste date'],
        'fAll' => ['en' => 'All', 'it' => 'Tutte'],
        'fZone' => ['en' => 'Area', 'it' => 'Zona'],
        'fType' => ['en' => 'Type', 'it' => 'Tipo'],
        'fAny' => ['en' => 'Any', 'it' => 'Qualsiasi'],
        'fEmpty' => [
            'en' => 'No home matches these filters. Try fewer guests, other dates or another area.',
            'it' => 'Nessun alloggio corrisponde ai filtri. Prova con meno ospiti, altre date o un’altra zona.',
        ],
        'photoPrev' => ['en' => 'Previous photo', 'it' => 'Foto precedente'],
        'photoNext' => ['en' => 'Next photo', 'it' => 'Foto successiva'],
        'prev' => ['en' => 'Previous month', 'it' => 'Mese precedente'],
        'next' => ['en' => 'Next month', 'it' => 'Mese successivo'],
    ];

    $copy_file = trailingslashit(get_template_directory()) . 'inc/copy.php';
    $copy = [];

    // The theme loads its copy module during bootstrap, so a plain `include`
    // here would redeclare its functions and fatal the REST request.
    if (is_readable($copy_file)) {
        $loaded = include_once $copy_file;

        if (is_array($loaded) && isset($loaded['T']) && is_array($loaded['T'])) {
            $copy = $loaded['T'];
        }
    }

    // Preferred path: the theme exposes the same semantic keys the static
    // front-end uses, so the REST payload and data.js stay shape-compatible.
    if (!$copy && function_exists('sms_copy_ui')) {
        $copy = (array) sms_copy_ui();
    }

    $strings = $copy ? $copy : $defaults;
    $filtered = apply_filters('mhs_rentals_ui_strings', $strings);

    return is_array($filtered) ? $filtered : $strings;
}

/**
 * Drop the cached payload.
 */
function mhs_rentals_flush_cache(): void
{
    delete_transient(MHS_RENTALS_CACHE_KEY);
}

add_action('save_post_rental', 'mhs_rentals_flush_cache');
add_action('deleted_post', 'mhs_rentals_flush_cache');
add_action('created_zone', 'mhs_rentals_flush_cache');
add_action('edited_zone', 'mhs_rentals_flush_cache');
add_action('delete_zone', 'mhs_rentals_flush_cache');

/**
 * AJAX: fetch rental title by external ID for the featured homes metabox.
 */
add_action('wp_ajax_mhs_get_rental_title', 'mhs_ajax_get_rental_title');

function mhs_ajax_get_rental_title(): void
{
    check_ajax_referer('mhs_nonce', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(['message' => 'Forbidden'], 403);
        return;
    }

    $ext_id = sanitize_text_field(wp_unslash($_POST['external_id'] ?? ''));
    if ($ext_id === '') {
        wp_send_json_error(['message' => 'Missing external_id']);
        return;
    }

    if (!function_exists('mhs_rental_by_external_id')) {
        wp_send_json_error(['message' => 'Function not available']);
        return;
    }

    $post = mhs_rental_by_external_id($ext_id);
    if (!$post) {
        wp_send_json_error(['message' => 'Rental not found']);
        return;
    }

    $post_id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
    if ($post_id <= 0 || ('publish' !== get_post_status($post_id) && !current_user_can('read_post', $post_id))) {
        wp_send_json_error(['message' => 'Forbidden'], 403);
        return;
    }

    wp_send_json_success(['title' => get_the_title($post_id)]);
}