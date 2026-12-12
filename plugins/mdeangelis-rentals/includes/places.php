<?php
/**
 * Nearby places: categories, normalized rows and the transport seed.
 *
 * The importer stores the places as a JSON list in `_mhs_places`. Each row is
 * `{kind, kindEn, name, nameEn, m}` and the page prints it as a flat list. The
 * editor now writes the same list with two extra keys: `cat` (the section the
 * row belongs to) and `note`/`noteEn` + `url` for transport lines and links.
 * Old rows keep working: when `cat` is missing the theme infers it from `kind`.
 *
 * @package MHS_Rentals
 */

defined('ABSPATH') || exit;

/**
 * Category keys and their (English) editor labels.
 *
 * The theme keeps its own labels for the front end, translated per page
 * language; these are only the editor choices.
 *
 * @return array<string, string>
 */
function mhs_rentals_place_categories(): array
{
    return array(
        'eat' => __('Restaurants and pizzerias', 'mhs-rentals'),
        'shop' => __('Shops and supermarkets', 'mhs-rentals'),
        'beach' => __('Beaches', 'mhs-rentals'),
        'see' => __('Places to see', 'mhs-rentals'),
        'move' => __('Getting around', 'mhs-rentals'),
        'service' => __('Services', 'mhs-rentals'),
    );
}

/**
 * Normalize the stored JSON list into rows the editor can re-save.
 *
 * @param string $json Raw `_mhs_places` meta.
 * @return array<int, array<string, mixed>>
 */
function mhs_rentals_places(string $json): array
{
    $rows = mhs_rentals_decode_list($json);
    $places = array();
    $categories = mhs_rentals_place_categories();

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $cat = (string) ($row['cat'] ?? '');
        $kind = trim((string) ($row['kind'] ?? ''));

        $places[] = array(
            'cat' => isset($categories[$cat]) ? $cat : '',
            'kind' => $kind,
            'kindEn' => trim((string) ($row['kindEn'] ?? $kind)),
            'name' => trim((string) ($row['name'] ?? '')),
            'nameEn' => trim((string) ($row['nameEn'] ?? $row['name'] ?? '')),
            'm' => max(0, (int) ($row['m'] ?? 0)),
            'note' => trim((string) ($row['note'] ?? '')),
            'noteEn' => trim((string) ($row['noteEn'] ?? $row['note'] ?? '')),
            'url' => (string) ($row['url'] ?? ''),
        );
    }

    return $places;
}

/**
 * Transport lines that hold for every home.
 *
 * These are operators, not venues: the shuttle, the Rome bus, the
 * Circumvesuviana and the coastal SITA lines. Names and links are stable, so
 * the seed writes them once into every rental that does not have them yet.
 * Distances stay empty: the operator is not a point on the map.
 *
 * @return array<int, array<string, mixed>>
 */
function mhs_rentals_transport_places(): array
{
    return array(
        array(
            'cat' => 'move',
            'kind' => 'Navetta aeroportuale',
            'kindEn' => 'Airport shuttle',
            'name' => 'Navetta aeroporto di Napoli — Curreri Viaggi',
            'nameEn' => 'Naples airport shuttle — Curreri Viaggi',
            'm' => 0,
            'note' => 'Collegamento diretto con l’aeroporto di Napoli Capodichino.',
            'noteEn' => 'Direct connection with Naples Capodichino airport.',
            'url' => 'https://www.curreriviaggi.it/it/navetta-aeroporto-di-napoli',
        ),
        array(
            'cat' => 'move',
            'kind' => 'Autobus per Roma',
            'kindEn' => 'Rome bus',
            'name' => 'Roma Tiburtina e Fiumicino — Marozzi',
            'nameEn' => 'Rome Tiburtina and Fiumicino — Marozzi',
            'm' => 0,
            'note' => 'Autobus a lunga percorrenza per Roma e per l’aeroporto di Fiumicino.',
            'noteEn' => 'Long-distance coach to Rome and Fiumicino airport.',
            'url' => 'https://www.marozzivt.it/',
        ),
        array(
            'cat' => 'move',
            'kind' => 'Treno',
            'kindEn' => 'Train',
            'name' => 'Circumvesuviana — Napoli e Pompei',
            'nameEn' => 'Circumvesuviana — Naples and Pompeii',
            'm' => 0,
            'note' => 'Linea Napoli–Sorrento, fermate urbane e per gli scavi.',
            'noteEn' => 'Naples–Sorrento line, stops in town and at the ruins.',
            'url' => 'https://www.eavsrl.it/',
        ),
        array(
            'cat' => 'move',
            'kind' => 'Autobus di linea',
            'kindEn' => 'Bus line',
            'name' => 'SITA — Positano, Amalfi e Ravello',
            'nameEn' => 'SITA — Positano, Amalfi and Ravello',
            'm' => 0,
            'note' => 'Autobus di linea lungo la costiera amalfitana.',
            'noteEn' => 'Coastal coach along the Amalfi coast.',
            'url' => 'https://www.sitasudtrasporti.it/',
        ),
    );
}

/**
 * Add the transport lines once to every rental, then keep their labels current.
 *
 * Runs on `init` and is guarded by an option, so it touches the database only
 * after a plugin update. A row already linking one of the operators is updated
 * in place: the section and the labels follow the code, while the name, the
 * note and the link stay as the owner wrote them. Bump the option value when
 * the transport labels change.
 */
function mhs_rentals_seed_transport(): void
{
    if (2 <= (int) get_option('mhs_places_seed', 0)) {
        return;
    }

    $rentals = get_posts(
        array(
            'post_type' => 'rental',
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
        )
    );

    foreach ($rentals as $rental_id) {
        $places = mhs_rentals_places((string) get_post_meta((int) $rental_id, '_mhs_places', true));
        $changed = false;

        foreach (mhs_rentals_transport_places() as $transport) {
            $found = false;

            foreach ($places as $index => $place) {
                if ((string) $place['url'] !== (string) $transport['url']) {
                    continue;
                }

                $places[$index]['cat'] = $transport['cat'];
                $places[$index]['kind'] = $transport['kind'];
                $places[$index]['kindEn'] = $transport['kindEn'];
                $found = true;
                $changed = true;
                break;
            }

            if (!$found) {
                $places[] = $transport;
                $changed = true;
            }
        }

        if ($changed) {
            update_post_meta(
                (int) $rental_id,
                '_mhs_places',
                mhs_rentals_encode_details($places)
            );
        }
    }

    update_option('mhs_places_seed', 2, false);
}
add_action('init', 'mhs_rentals_seed_transport', 25);

/**
 * Extract latitude and longitude from a Google Maps URL.
 *
 * Supports full Maps URLs (`!3d...!4d...`, `@lat,lng`, `?q=lat,lng`, `?ll=lat,lng`)
 * and, when `$resolve_short` is true, follows redirects on short links
 * (`maps.app.goo.gl`, `goo.gl`, `g.co`).
 *
 * @return array{lat: float, lng: float}|null
 */
function mhs_rentals_parse_maps_url(string $url, bool $resolve_short = true): ?array
{
    $url = trim($url);

    if ($url === '') {
        return null;
    }

    $extract = static function (string $target): ?array {
        $patterns = [
            '/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/',
            '/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/',
            '/[?&](?:q|ll|query|center)=(-?\d+(?:\.\d+)?)(?:,|%2C)\s*(-?\d+(?:\.\d+)?)/i',
            '/\/search\/(-?\d+(?:\.\d+)?),\+?(-?\d+(?:\.\d+)?)/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $target, $m)) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];

                if ($lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0 && ($lat !== 0.0 || $lng !== 0.0)) {
                    return [
                        'lat' => round($lat, 6),
                        'lng' => round($lng, 6),
                    ];
                }
            }
        }

        return null;
    };

    $coords = $extract($url);
    if ($coords !== null || !$resolve_short) {
        return $coords;
    }

    $short_hosts = ['maps.app.goo.gl', 'goo.gl', 'g.co'];
    $allowed_hosts = ['maps.app.goo.gl', 'goo.gl', 'g.co', 'maps.google.com', 'www.google.com', 'google.com'];

    $is_allowed_maps_url = static function (string $candidate, array $hosts): bool {
        $parts = wp_parse_url($candidate);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        if ($scheme !== 'https' || !in_array($host, $hosts, true)) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if ($port !== null && $port !== 443) {
            return false;
        }

        return true;
    };

    if (!$is_allowed_maps_url($url, $short_hosts)) {
        return null;
    }

    $current = $url;
    for ($hop = 0; $hop < 5; $hop++) {
        if (!$is_allowed_maps_url($current, $allowed_hosts)) {
            break;
        }

        $response = wp_safe_remote_head($current, ['redirection' => 0, 'timeout' => 5]);
        if (is_wp_error($response)) {
            break;
        }

        $location = trim((string) wp_remote_retrieve_header($response, 'location'));
        if ($location === '') {
            break;
        }

        if (str_starts_with($location, '//')) {
            $location = 'https:' . $location;
        } elseif (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $location)) {
            if (class_exists('WP_Http')) {
                $location = WP_Http::make_absolute_url($location, $current);
            } else {
                $cur_parts = wp_parse_url($current);
                $cur_host = is_array($cur_parts) ? (string) ($cur_parts['host'] ?? '') : '';
                if ($cur_host === '' || !str_starts_with($location, '/')) {
                    break;
                }
                $location = 'https://' . $cur_host . $location;
            }
        }

        if (!$is_allowed_maps_url($location, $allowed_hosts)) {
            break;
        }

        $coords = $extract($location);
        if ($coords !== null) {
            return $coords;
        }

        $current = $location;
    }

    return null;
}

/**
 * Great-circle distance between two coordinates in meters, rounded to 10 m.
 */
function mhs_rentals_distance_m(float $lat1, float $lng1, float $lat2, float $lng2): int
{
    if (($lat1 === 0.0 && $lng1 === 0.0) || ($lat2 === 0.0 && $lng2 === 0.0)) {
        return 0;
    }

    $earth_radius = 6371000.0;
    $d_lat = deg2rad($lat2 - $lat1);
    $d_lng = deg2rad($lng2 - $lng1);

    $a = sin($d_lat / 2) * sin($d_lat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
        * sin($d_lng / 2) * sin($d_lng / 2);

    $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
    $meters = $earth_radius * $c;

    if ($meters < 1.0) {
        return 0;
    }

    return max(10, (int) (round($meters / 10) * 10));
}

/**
 * Global reusable "Nei Dintorni" places stored in `mhs_global_places`.
 *
 * @return array<int, array<string, mixed>>
 */
function mhs_rentals_global_places(): array
{
    $raw = get_option('mhs_global_places', []);
    if (!is_array($raw)) {
        return [];
    }

    $categories = mhs_rentals_place_categories();
    $out = [];

    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }

        $id = sanitize_key((string) ($row['id'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));
        $name_en = trim((string) ($row['nameEn'] ?? $name));

        if ($id === '' || ($name === '' && $name_en === '')) {
            continue;
        }

        $cat = (string) ($row['cat'] ?? '');
        $kind = trim((string) ($row['kind'] ?? ''));

        $out[] = [
            'id' => $id,
            'zone' => sanitize_key((string) ($row['zone'] ?? '')),
            'cat' => isset($categories[$cat]) ? $cat : '',
            'kind' => $kind,
            'kindEn' => trim((string) ($row['kindEn'] ?? $kind)),
            'name' => $name,
            'nameEn' => $name_en !== '' ? $name_en : $name,
            'note' => trim((string) ($row['note'] ?? '')),
            'noteEn' => trim((string) ($row['noteEn'] ?? $row['note'] ?? '')),
            'url' => (string) ($row['url'] ?? ''),
            'maps_url' => (string) ($row['maps_url'] ?? ''),
            'lat' => (float) ($row['lat'] ?? 0),
            'lng' => (float) ($row['lng'] ?? 0),
            'm' => max(0, (int) ($row['m'] ?? 0)),
        ];
    }

    return $out;
}

/**
 * Zone choices for grouping global "Nei Dintorni" places.
 *
 * @return array<string, string>
 */
function mhs_rentals_place_zones(): array
{
    $zones = [
        'sorrento' => 'Sorrento',
        'sant-agnello' => "Sant'Agnello",
        'piano-di-sorrento' => 'Piano di Sorrento',
        'meta' => 'Meta',
        'massa-lubrense' => 'Massa Lubrense',
        'capri' => 'Capri',
    ];

    $terms = get_terms([
        'taxonomy' => 'zone',
        'hide_empty' => false,
    ]);

    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            if (!isset($zones[$term->slug])) {
                $zones[$term->slug] = $term->name;
            }
        }
    }

    $zones[''] = 'Generale / Tutte le zone';

    return $zones;
}

/**
 * Combined places for a rental: selected global places + per-rental places,
 * with distances calculated automatically from coordinates when available.
 *
 * @return array<int, array<string, mixed>>
 */
function mhs_rentals_resolve_places(int $post_id, float $rental_lat = 0.0, float $rental_lng = 0.0): array
{
    $selected_ids = get_post_meta($post_id, '_mhs_global_places', true);
    $selected_ids = is_array($selected_ids) ? array_map('sanitize_key', $selected_ids) : [];

    $resolved = [];

    if ($selected_ids) {
        $global_by_id = [];
        foreach (mhs_rentals_global_places() as $gplace) {
            $global_by_id[$gplace['id']] = $gplace;
        }

        foreach ($selected_ids as $gid) {
            if (!isset($global_by_id[$gid])) {
                continue;
            }

            $gp = $global_by_id[$gid];
            $m = (int) $gp['m'];

            if ($m <= 0 && $rental_lat !== 0.0 && $rental_lng !== 0.0 && $gp['lat'] !== 0.0 && $gp['lng'] !== 0.0) {
                $m = mhs_rentals_distance_m($rental_lat, $rental_lng, (float) $gp['lat'], (float) $gp['lng']);
            }

            $resolved[] = [
                'cat' => $gp['cat'],
                'kind' => $gp['kind'],
                'kindEn' => $gp['kindEn'],
                'name' => $gp['name'],
                'nameEn' => $gp['nameEn'],
                'm' => $m,
                'note' => $gp['note'],
                'noteEn' => $gp['noteEn'],
                'url' => $gp['url'] !== '' ? $gp['url'] : $gp['maps_url'],
            ];
        }
    }

    $local = mhs_rentals_places((string) get_post_meta($post_id, '_mhs_places', true));
    foreach ($local as $row) {
        $resolved[] = $row;
    }

    return $resolved;
}