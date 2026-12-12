<?php
/**
 * Global "Nei Dintorni" admin page under Rentals.
 *
 * Allows managing shared nearby places once and attaching them to any rental.
 * Each place accepts a Google Maps link from which coordinates are extracted
 * automatically so distances are computed per rental.
 *
 * @package MHS_Rentals
 */

defined('ABSPATH') || exit;

/**
 * Redirect legacy ?page=mhs-nearby-places to ?page=mdeangelis-nearby-places.
 */
function mhs_rentals_places_legacy_redirect(): void
{
    if (!is_admin() || !current_user_can('manage_options')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
    if ('mhs-nearby-places' === $page) {
        wp_safe_redirect(admin_url('edit.php?post_type=rental&page=mdeangelis-nearby-places'));
        exit;
    }
}
add_action('admin_init', 'mhs_rentals_places_legacy_redirect', 1);

/**
 * Register the "Nei Dintorni" submenu under Rentals.
 */
function mhs_rentals_register_places_page(): void
{
    add_submenu_page(
        'edit.php?post_type=rental',
        __('Nei Dintorni', 'mhs-rentals'),
        __('Nei Dintorni', 'mhs-rentals'),
        'manage_options',
        'mdeangelis-nearby-places',
        'mhs_rentals_render_places_page'
    );
}
add_action('admin_menu', 'mhs_rentals_register_places_page');

/**
 * Municipal public transport lines operated by Cooperativa Tasso.
 *
 * @return array<int, array<string, mixed>>
 */
function mhs_rentals_cooperativa_tasso_places(): array
{
    $lines = [
        [
            'zone' => 'sorrento',
            'name' => 'Bus Comunale — Linea Sorrento – Casarlano',
            'nameEn' => 'Municipal Bus — Sorrento – Casarlano Line',
            'note' => 'Trasporto pubblico comunale Cooperativa Tasso (Piazza A. Lauro – Casarlano).',
            'noteEn' => 'Municipal public bus by Cooperativa Tasso (Piazza A. Lauro – Casarlano).',
            'url' => 'https://www.cooperativatasso.com/linea-piazza-a-lauro-frazione-casarlano/',
        ],
        [
            'zone' => 'sorrento',
            'name' => 'Bus Comunale — Linea Sorrento – Priora',
            'nameEn' => 'Municipal Bus — Sorrento – Priora Line',
            'note' => 'Trasporto pubblico comunale Cooperativa Tasso (Piazza A. Lauro – Priora).',
            'noteEn' => 'Municipal public bus by Cooperativa Tasso (Piazza A. Lauro – Priora).',
            'url' => 'https://www.cooperativatasso.com/linea-piazza-a-lauro-frazione-priora-crocevia/',
        ],
        [
            'zone' => 'sorrento',
            'name' => 'Bus Comunale — Linea Marina Grande',
            'nameEn' => 'Municipal Bus — Marina Grande Line',
            'note' => 'Collegamento urbano Cooperativa Tasso per Marina Grande.',
            'noteEn' => 'Local bus connection by Cooperativa Tasso to Marina Grande.',
            'url' => 'https://www.cooperativatasso.com/linea-marina-grande/',
        ],
        [
            'zone' => 'sorrento',
            'name' => 'Bus Comunale — Linea Sorrento Porto – Piazza Tasso',
            'nameEn' => 'Municipal Bus — Sorrento Port – Piazza Tasso Line',
            'note' => 'Linea pubblica riservata ai turisti (Porto di Sorrento – Piazza Tasso – Capo di Sorrento).',
            'noteEn' => 'Public tourist bus line (Sorrento Port – Piazza Tasso – Capo di Sorrento).',
            'url' => 'https://www.cooperativatasso.com/linea-capo-di-sorrento-porto-di-sorrento-e-viceversa/',
        ],
        [
            'zone' => 'sant-agnello',
            'name' => "Bus Comunale — Linea Mercato – Piazza Sant'Agnello – Colli di Fontanelle",
            'nameEn' => "Municipal Bus — Market – Piazza Sant'Agnello – Colli di Fontanelle",
            'note' => 'Trasporto pubblico comunale Cooperativa Tasso.',
            'noteEn' => 'Municipal public bus by Cooperativa Tasso.',
            'url' => 'https://www.cooperativatasso.com/linea-santagnello-colli-di-fontanelle/',
        ],
        [
            'zone' => 'sant-agnello',
            'name' => 'Bus Comunale — Linea Mercato – Piazza Municipio',
            'nameEn' => 'Municipal Bus — Market – Piazza Municipio Line',
            'note' => 'Trasporto pubblico comunale Cooperativa Tasso.',
            'noteEn' => 'Municipal public bus by Cooperativa Tasso.',
            'url' => 'https://www.cooperativatasso.com/linea-mercato-piazza-municipio-2/',
        ],
    ];

    $out = [];
    foreach ($lines as $line) {
        $out[] = [
            'id' => 'gp_' . substr(md5($line['url']), 0, 10),
            'zone' => $line['zone'],
            'cat' => 'move',
            'kind' => 'Autobus comunale',
            'kindEn' => 'Municipal bus',
            'name' => $line['name'],
            'nameEn' => $line['nameEn'],
            'note' => $line['note'],
            'noteEn' => $line['noteEn'],
            'url' => $line['url'],
            'maps_url' => '',
            'lat' => 0.0,
            'lng' => 0.0,
            'm' => 0,
        ];
    }

    return $out;
}

/**
 * Known coordinates for existing Peninsula Sorrentina & Capri places.
 *
 * @return array<string, array{lat: float, lng: float}>
 */
function mhs_rentals_known_place_coords(): array
{
    return [
        'alimuri · meta' => ['lat' => 40.644200, 'lng' => 14.409800],
        'bagni della regina giovanna · capo di sorrento' => ['lat' => 40.633100, 'lng' => 14.351400],
        'baia di ieranto · massa lubrense' => ['lat' => 40.572947, 'lng' => 14.341182],
        'capodichino airport' => ['lat' => 40.884002, 'lng' => 14.284555],
        'napoli airport' => ['lat' => 40.884002, 'lng' => 14.284555],
        'conad city' => ['lat' => 40.623898, 'lng' => 14.367592],
        'da filippo' => ['lat' => 40.620398, 'lng' => 14.383084],
        "deco'" => ['lat' => 40.625800, 'lng' => 14.374500],
        'la marinella · sant’agnello' => ['lat' => 40.634852, 'lng' => 14.389767],
        "la marinella · sant'agnello" => ['lat' => 40.634852, 'lng' => 14.389767],
        'la palette' => ['lat' => 40.624500, 'lng' => 14.374800],
        'la pignatella · puolo area' => ['lat' => 40.629500, 'lng' => 14.349000],
        'la ripetta' => ['lat' => 40.632955, 'lng' => 14.411311],
        'la solara · capo di sorrento' => ['lat' => 40.628756, 'lng' => 14.355199],
        'marina del cantone · nerano' => ['lat' => 40.583445, 'lng' => 14.355227],
        'marina di cassano · piano di sorrento' => ['lat' => 40.639515, 'lng' => 14.400831],
        'marina di meta · meta' => ['lat' => 40.643300, 'lng' => 14.407700],
        'marina di puolo · between sorrento and massa lubrense' => ['lat' => 40.626397, 'lng' => 14.345369],
        'marina grande' => ['lat' => 40.556249, 'lng' => 14.238793],
        'marina grande · sorrento' => ['lat' => 40.627499, 'lng' => 14.365627],
        'maya beach club · ex conca azzurra, massa lubrense' => ['lat' => 40.618646, 'lng' => 14.342626],
        'ospedale sorrento' => ['lat' => 40.624835, 'lng' => 14.368836],
        'sorrento hospital' => ['lat' => 40.624835, 'lng' => 14.368836],
        'piazzetta' => ['lat' => 40.550745, 'lng' => 14.242786],
        'relais regina giovanna · capo di sorrento' => ['lat' => 40.629863, 'lng' => 14.350693],
        'san francesco · marina piccola, sorrento' => ['lat' => 40.629146, 'lng' => 14.374468],
        "sant'agnello" => ['lat' => 40.630006, 'lng' => 14.397136],
        "sant'agnello station" => ['lat' => 40.631700, 'lng' => 14.398200],
        'selex via delle rose' => ['lat' => 40.633638, 'lng' => 14.407540],
        'sorrento' => ['lat' => 40.626171, 'lng' => 14.375812],
        'sorrento centro' => ['lat' => 40.626171, 'lng' => 14.375812],
        'sorrento centro (piazza tasso)' => ['lat' => 40.626171, 'lng' => 14.375812],
        'sorrento station' => ['lat' => 40.626037, 'lng' => 14.379326],
        'supermercato pollio' => ['lat' => 40.626802, 'lng' => 14.381711],
    ];
}

/**
 * Infer a zone slug from a place's name when none is set yet.
 */
function mhs_rentals_infer_place_zone(string $name, string $name_en = ''): string
{
    $text = mb_strtolower(trim($name . ' ' . $name_en));

    if (strpos($text, 'capri') !== false || strpos($text, 'piazzetta') !== false || $text === 'marina grande marina grande') {
        return 'capri';
    }
    if (strpos($text, "sant'agnello") !== false || strpos($text, 'sant’agnello') !== false || strpos($text, 'marinella') !== false) {
        return 'sant-agnello';
    }
    if (strpos($text, 'piano di sorrento') !== false || strpos($text, 'ripetta') !== false || strpos($text, 'selex') !== false || strpos($text, 'cassano') !== false) {
        return 'piano-di-sorrento';
    }
    if (strpos($text, 'meta') !== false || strpos($text, 'alimuri') !== false) {
        return 'meta';
    }
    if (strpos($text, 'massa lubrense') !== false || strpos($text, 'puolo') !== false || strpos($text, 'pignatella') !== false || strpos($text, 'nerano') !== false || strpos($text, 'cantone') !== false || strpos($text, 'ieranto') !== false || strpos($text, 'maya beach') !== false) {
        return 'massa-lubrense';
    }
    if (strpos($text, 'capodichino') !== false || strpos($text, 'napoli airport') !== false || strpos($text, 'curreri') !== false || strpos($text, 'marozzi') !== false || strpos($text, 'circumvesuviana') !== false || strpos($text, 'sita') !== false) {
        return '';
    }
    if (strpos($text, 'sorrento') !== false || strpos($text, 'san francesco') !== false || strpos($text, 'regina giovanna') !== false || strpos($text, 'solara') !== false || strpos($text, 'filippo') !== false || strpos($text, 'conad') !== false || strpos($text, 'deco') !== false || strpos($text, 'palette') !== false || strpos($text, 'pollio') !== false) {
        return 'sorrento';
    }

    return '';
}

/**
 * Import unique places from all rentals' `_mhs_places` meta into `mhs_global_places`
 * without duplicating entries that already exist by name, and fill missing Maps links/coords.
 */
function mhs_rentals_import_places_from_rentals(): int
{
    $existing = mhs_rentals_global_places();
    $known = mhs_rentals_known_place_coords();
    $seen = [];

    foreach ($existing as $idx => $item) {
        $key = mb_strtolower(trim((string) $item['name']));
        if ($key !== '') {
            $seen[$key] = true;
        }
        $key_en = mb_strtolower(trim((string) ($item['nameEn'] ?? '')));
        $coords = $known[$key] ?? ($known[$key_en] ?? null);
        if ($coords !== null && ((float) $item['lat'] === 0.0 || (float) $item['lng'] === 0.0)) {
            $existing[$idx]['lat'] = $coords['lat'];
            $existing[$idx]['lng'] = $coords['lng'];
            if ((string) $item['maps_url'] === '') {
                $existing[$idx]['maps_url'] = 'https://www.google.com/maps/search/?api=1&query=' . $coords['lat'] . ',' . $coords['lng'];
            }
        }
        if ((string) ($item['zone'] ?? '') === '') {
            $existing[$idx]['zone'] = mhs_rentals_infer_place_zone((string) $item['name'], (string) ($item['nameEn'] ?? ''));
        }
    }

    $rentals = get_posts([
        'post_type' => 'rental',
        'post_status' => 'any',
        'numberposts' => -1,
        'fields' => 'ids',
    ]);

    $added = 0;
    foreach ($rentals as $rental_id) {
        $places = mhs_rentals_places((string) get_post_meta((int) $rental_id, '_mhs_places', true));
        foreach ($places as $place) {
            $name = trim((string) ($place['name'] ?? ''));
            $name_en = trim((string) ($place['nameEn'] ?? ''));
            $key = mb_strtolower($name !== '' ? $name : $name_en);
            $key_en = mb_strtolower($name_en);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $coords = $known[$key] ?? ($known[$key_en] ?? null);
            $lat = $coords['lat'] ?? 0.0;
            $lng = $coords['lng'] ?? 0.0;
            $url = (string) ($place['url'] ?? '');
            $maps_url = (strpos($url, 'google.com/maps') !== false || strpos($url, 'maps.app.goo.gl') !== false)
                ? $url
                : ($lat !== 0.0 ? 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng : '');

            $existing[] = [
                'id' => 'gp_' . substr(md5($key), 0, 10),
                'zone' => mhs_rentals_infer_place_zone($name, $name_en),
                'cat' => (string) ($place['cat'] ?? ''),
                'kind' => (string) ($place['kind'] ?? ''),
                'kindEn' => (string) ($place['kindEn'] ?? ''),
                'name' => $name !== '' ? $name : $name_en,
                'nameEn' => $name_en !== '' ? $name_en : $name,
                'note' => (string) ($place['note'] ?? ''),
                'noteEn' => (string) ($place['noteEn'] ?? ''),
                'url' => $url,
                'maps_url' => $maps_url,
                'lat' => $lat,
                'lng' => $lng,
                'm' => 0,
            ];
            $added++;
        }
    }

    foreach (mhs_rentals_cooperativa_tasso_places() as $bus) {
        $key = mb_strtolower(trim((string) $bus['name']));
        if ($key !== '' && !isset($seen[$key])) {
            $seen[$key] = true;
            $existing[] = $bus;
            $added++;
        }
    }

    update_option('mhs_global_places', $existing, false);

    return $added;
}

/**
 * Automatically seed `mhs_global_places` and fill missing `_mhs_maps_url` on rentals.
 */
function mhs_rentals_maybe_seed_global_places(): void
{
    if (4 <= (int) get_option('mhs_global_places_seeded', 0)) {
        return;
    }

    mhs_rentals_import_places_from_rentals();

    $rentals = get_posts([
        'post_type' => 'rental',
        'post_status' => 'any',
        'numberposts' => -1,
        'fields' => 'ids',
    ]);

    foreach ($rentals as $rental_id) {
        $maps_url = (string) get_post_meta((int) $rental_id, '_mhs_maps_url', true);
        if ($maps_url === '') {
            $lat = (float) get_post_meta((int) $rental_id, '_mhs_lat', true);
            $lng = (float) get_post_meta((int) $rental_id, '_mhs_lng', true);
            if ($lat !== 0.0 && $lng !== 0.0) {
                update_post_meta(
                    (int) $rental_id,
                    '_mhs_maps_url',
                    'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng
                );
            }
        }
    }

    update_option('mhs_global_places_seeded', 4, false);
}
add_action('admin_init', 'mhs_rentals_maybe_seed_global_places', 5);

/**
 * Handle saving the global "Nei Dintorni" form.
 */
function mhs_rentals_handle_save_global_places(): void
{
    if (isset($_POST['mhs_global_places_import_nonce'])) {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to edit these settings.', 'mhs-rentals'));
        }
        check_admin_referer('mhs_global_places_import', 'mhs_global_places_import_nonce');
        $added = mhs_rentals_import_places_from_rentals();
        wp_safe_redirect(
            add_query_arg(
                ['post_type' => 'rental', 'page' => 'mdeangelis-nearby-places', 'imported' => (string) $added],
                admin_url('edit.php')
            )
        );
        exit;
    }

    if (!isset($_POST['mhs_global_places_nonce'])) {
        return;
    }

    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to edit these settings.', 'mhs-rentals'));
    }

    check_admin_referer('mhs_global_places_save', 'mhs_global_places_nonce');

    $in = isset($_POST['mhs_gp']) && is_array($_POST['mhs_gp']) ? wp_unslash($_POST['mhs_gp']) : [];
    $count = isset($in['name']) && is_array($in['name']) ? count($in['name']) : 0;
    $categories = mhs_rentals_place_categories();
    $clean = static fn ($v): string => sanitize_text_field((string) $v);

    $items = [];
    for ($i = 0; $i < $count; $i++) {
        $name = $clean($in['name'][$i] ?? '');
        $name_en = $clean($in['nameEn'][$i] ?? '');
        if ($name === '' && $name_en === '') {
            continue;
        }

        $id = sanitize_key((string) ($in['id'][$i] ?? ''));
        if ($id === '') {
            $id = 'gp_' . substr(md5(uniqid((string) $i, true)), 0, 10);
        }

        $cat = sanitize_key((string) ($in['cat'][$i] ?? ''));
        $maps_url = esc_url_raw((string) ($in['maps_url'][$i] ?? ''), ['http', 'https']);
        $lat = is_numeric($in['lat'][$i] ?? '') ? (float) $in['lat'][$i] : 0.0;
        $lng = is_numeric($in['lng'][$i] ?? '') ? (float) $in['lng'][$i] : 0.0;

        if ($maps_url !== '' && ($lat === 0.0 && $lng === 0.0)) {
            $parsed = mhs_rentals_parse_maps_url($maps_url, true);
            if ($parsed !== null) {
                $lat = $parsed['lat'];
                $lng = $parsed['lng'];
            }
        }

        $items[] = [
            'id' => $id,
            'zone' => sanitize_key((string) ($in['zone'][$i] ?? '')),
            'cat' => isset($categories[$cat]) ? $cat : '',
            'kind' => $clean($in['kind'][$i] ?? ''),
            'kindEn' => $clean($in['kindEn'][$i] ?? ''),
            'name' => $name,
            'nameEn' => $name_en !== '' ? $name_en : $name,
            'note' => $clean($in['note'][$i] ?? ''),
            'noteEn' => $clean($in['noteEn'][$i] ?? ''),
            'url' => esc_url_raw((string) ($in['url'][$i] ?? ''), ['http', 'https']),
            'maps_url' => $maps_url,
            'lat' => $lat,
            'lng' => $lng,
            'm' => max(0, (int) ($in['m'][$i] ?? 0)),
        ];
    }

    update_option('mhs_global_places', $items, false);

    if (defined('MHS_RENTALS_CACHE_KEY')) {
        delete_transient(MHS_RENTALS_CACHE_KEY);
    }

    wp_safe_redirect(
        add_query_arg(
            ['post_type' => 'rental', 'page' => 'mdeangelis-nearby-places', 'saved' => '1'],
            admin_url('edit.php')
        )
    );
    exit;
}
add_action('admin_init', 'mhs_rentals_handle_save_global_places');

/**
 * Render one row in the global "Nei Dintorni" editor.
 *
 * @param array<string, mixed> $item
 */
function mhs_rentals_global_place_row(array $item = [], bool $template = false): string
{
    $item = array_merge([
        'id' => '',
        'zone' => '',
        'cat' => '',
        'kind' => '',
        'kindEn' => '',
        'name' => '',
        'nameEn' => '',
        'note' => '',
        'noteEn' => '',
        'url' => '',
        'maps_url' => '',
        'lat' => 0.0,
        'lng' => 0.0,
        'm' => 0,
    ], $item);

    $lat_val = (float) $item['lat'] !== 0.0 ? (string) $item['lat'] : '';
    $lng_val = (float) $item['lng'] !== 0.0 ? (string) $item['lng'] : '';

    $html = '<div class="mhs-place mhs-gp-row" data-row' . ($template ? ' data-template hidden' : '') . '>';
    $html .= '<input type="hidden" name="mhs_gp[id][]" value="' . esc_attr((string) $item['id']) . '">';
    $html .= '<input type="hidden" name="mhs_gp[kind][]" value="' . esc_attr((string) $item['kind']) . '">';
    $html .= '<input type="hidden" name="mhs_gp[kindEn][]" value="' . esc_attr((string) $item['kindEn']) . '">';

    // Riga 1: Zona, Categoria, Nome IT, Nome EN, Distanza, Rimuovi
    $html .= '<div class="mhs-gp-row__top">';
    $html .= '<div class="mhs-gp-field">';
    $html .= '<select name="mhs_gp[zone][]" aria-label="Zona">';
    foreach (mhs_rentals_place_zones() as $z_slug => $z_label) {
        $html .= '<option value="' . esc_attr($z_slug) . '"' . selected((string) $item['zone'], $z_slug, false) . '>'
            . esc_html($z_label) . '</option>';
    }
    $html .= '</select>';
    $html .= '<span class="mhs-gp-hint">Zona</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<select name="mhs_gp[cat][]" aria-label="Categoria">';
    $html .= '<option value="">— Sezione —</option>';
    foreach (mhs_rentals_place_categories() as $key => $label) {
        $html .= '<option value="' . esc_attr($key) . '"' . selected((string) $item['cat'], $key, false) . '>'
            . esc_html($label) . '</option>';
    }
    $html .= '</select>';
    $html .= '<span class="mhs-gp-hint">Categoria</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="text" name="mhs_gp[name][]" value="' . esc_attr((string) $item['name']) . '" placeholder="Nome luogo">';
    $html .= '<span class="mhs-gp-hint mhs-gp-hint--it">Nome · Italiano</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="text" name="mhs_gp[nameEn][]" value="' . esc_attr((string) $item['nameEn']) . '" placeholder="Place name">';
    $html .= '<span class="mhs-gp-hint mhs-gp-hint--en">Nome · Inglese</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="number" min="0" step="10" name="mhs_gp[m][]" value="' . ((int) $item['m'] > 0 ? esc_attr((string) (int) $item['m']) : '') . '" placeholder="Auto">';
    $html .= '<span class="mhs-gp-hint">Dist. m (auto)</span>';
    $html .= '</div>';

    $html .= '<button type="button" class="mhs-place-del" data-mhs-gp-del aria-label="Rimuovi" title="Rimuovi luogo">&times;</button>';
    $html .= '</div>';

    // Riga 2: Nota IT, Nota EN, Link Google Maps, Lat, Lng, Sito web
    $html .= '<div class="mhs-gp-row__bottom">';
    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="text" name="mhs_gp[note][]" value="' . esc_attr((string) $item['note']) . '" placeholder="Nota breve">';
    $html .= '<span class="mhs-gp-hint mhs-gp-hint--it">Nota · Italiano</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="text" name="mhs_gp[noteEn][]" value="' . esc_attr((string) $item['noteEn']) . '" placeholder="Short note">';
    $html .= '<span class="mhs-gp-hint mhs-gp-hint--en">Nota · Inglese</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="url" class="mhs-gp__maps-input" data-mhs-maps-input name="mhs_gp[maps_url][]" value="' . esc_attr((string) $item['maps_url']) . '" placeholder="https://maps.app.goo.gl/...">';
    $html .= '<span class="mhs-gp-hint">Link Google Maps</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="text" data-mhs-lat name="mhs_gp[lat][]" value="' . esc_attr($lat_val) . '" placeholder="40.62">';
    $html .= '<span class="mhs-gp-hint">Lat</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="text" data-mhs-lng name="mhs_gp[lng][]" value="' . esc_attr($lng_val) . '" placeholder="14.37">';
    $html .= '<span class="mhs-gp-hint">Lng</span>';
    $html .= '</div>';

    $html .= '<div class="mhs-gp-field">';
    $html .= '<input type="url" name="mhs_gp[url][]" value="' . esc_attr((string) $item['url']) . '" placeholder="https://...">';
    $html .= '<span class="mhs-gp-hint">Sito web</span>';
    $html .= '</div>';
    $html .= '</div>';

    $html .= '</div>';

    return $html;
}

/**
 * Render the global "Nei Dintorni" admin page.
 */
function mhs_rentals_render_places_page(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to edit these settings.', 'mhs-rentals'));
    }

    $items = mhs_rentals_global_places();
    $zones = mhs_rentals_place_zones();
    $by_zone = [];
    foreach ($zones as $z_slug => $z_label) {
        $by_zone[$z_slug] = [];
    }
    foreach ($items as $item) {
        $z = (string) ($item['zone'] ?? '');
        if (!isset($by_zone[$z])) {
            $z = '';
        }
        $by_zone[$z][] = $item;
    }
    ?>
    <div class="wrap" id="mhs-global-places-page">
        <h1>Nei Dintorni (condivisi tra gli alloggi)</h1>
        <p class="description">
            Modifica qui i luoghi di interesse una sola volta, suddivisi per zona. Poi potrai selezionarli in ogni alloggio: se incolli il link di Google Maps sia qui che nell'alloggio, le distanze verranno calcolate automaticamente.
        </p>

        <?php if (!empty($_GET['saved'])) : ?>
            <div class="notice notice-success is-dismissible"><p>Luoghi salvati. Tutti gli alloggi collegati sono aggiornati.</p></div>
        <?php endif; ?>
        <?php if (isset($_GET['imported'])) : ?>
            <div class="notice notice-info is-dismissible"><p><?php echo esc_html((int) $_GET['imported']); ?> nuovi luoghi importati dagli alloggi.</p></div>
        <?php endif; ?>

        <form method="post" action="" style="margin-bottom: 12px;">
            <?php wp_nonce_field('mhs_global_places_import', 'mhs_global_places_import_nonce'); ?>
            <button type="submit" class="button">Importa luoghi mancanti dagli alloggi</button>
        </form>

        <form method="post" action="">
            <?php wp_nonce_field('mhs_global_places_save', 'mhs_global_places_nonce'); ?>

            <div class="mhs-gp-toolbar">
                <button type="submit" class="button button-primary">Salva Nei Dintorni</button>
                <button type="button" class="button" data-mhs-gp-add data-zone="">+ Aggiungi luogo</button>
            </div>

            <div class="mhs-places" id="mhs-gp-rows">
                <?php echo mhs_rentals_global_place_row([], true); ?>
                <?php
                $categories = mhs_rentals_place_categories();
                $categories[''] = 'Altro / Senza categoria';
                ?>
                <?php foreach ($zones as $z_slug => $z_label) : ?>
                    <?php
                    $by_cat = [];
                    foreach ($categories as $c_key => $c_label) {
                        $by_cat[$c_key] = [];
                    }
                    foreach ($by_zone[$z_slug] as $item) {
                        $c = (string) ($item['cat'] ?? '');
                        if (!isset($by_cat[$c])) {
                            $c = '';
                        }
                        $by_cat[$c][] = $item;
                    }
                    ?>
                    <details class="mhs-gp-zone" open data-zone-section="<?php echo esc_attr($z_slug); ?>">
                        <summary class="mhs-gp-zone__head">
                            <span><?php echo esc_html($z_label); ?></span>
                            <span class="mhs-count"><?php echo count($by_zone[$z_slug]); ?></span>
                        </summary>
                        <div class="mhs-gp-zone__body" data-zone-list="<?php echo esc_attr($z_slug); ?>">
                            <?php foreach ($categories as $c_key => $c_label) : ?>
                                <?php if (empty($by_cat[$c_key])) : continue; endif; ?>
                                <div class="mhs-gp-cat">
                                    <div class="mhs-gp-cat__head">
                                        <span><?php echo esc_html($c_label); ?></span>
                                        <span class="mhs-count"><?php echo count($by_cat[$c_key]); ?></span>
                                    </div>
                                    <?php
                                    foreach ($by_cat[$c_key] as $item) {
                                        echo mhs_rentals_global_place_row($item);
                                    }
                                    ?>
                                </div>
                            <?php endforeach; ?>
                            <p><button type="button" class="button button-small" data-mhs-gp-add data-zone="<?php echo esc_attr($z_slug); ?>">+ Aggiungi in <?php echo esc_html($z_label); ?></button></p>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>

            <p>
                <button type="button" class="button" data-mhs-gp-add data-zone="">+ Aggiungi luogo</button>
                <button type="submit" class="button button-primary">Salva Nei Dintorni</button>
            </p>
        </form>
    </div>
    <?php
}