<?php
/**
 * Sync the details of a home from its Kross property page.
 *
 * The site keeps licence, registration code, check-in/out, occupancy and the
 * amenity list in the rental meta. Kross is where they are edited, so the sync
 * reads the public property page (Italian and English) and writes what it
 * finds. It never deletes curated text: by default only empty fields are
 * filled and new amenities are appended.
 *
 * Kross also exposes a JSON availability endpoint used by its own calendar
 * (`/details/get-availability2/idrt/<id>`): twelve months of min/max stay and
 * closed dates per property, without parsing the results page.
 *
 * @package MHS_Kross
 */

defined('ABSPATH') || exit;

/**
 * Internal Kross property id ("idrt") from the property page.
 *
 * @param string $html Property page markup.
 */
function mhs_kross_property_idrt(string $html): string
{
    if (preg_match('~get-availability2/idrt/(\d+)~', $html, $match)) {
        return (string) $match[1];
    }

    return '';
}

/**
 * Fetch a property page and keep it for a few hours.
 *
 * @param string $slug Engine property slug.
 * @param string $lang `it` or `en` (Kross switches with `?lang=en`).
 */
function mhs_kross_property_html(string $slug, string $lang = 'it'): string
{
    $slug = sanitize_title($slug);

    if ('' === $slug) {
        return '';
    }

    $key = 'mhs_kross_prop_' . $lang . '_' . md5($slug);
    $cached = get_transient($key);

    if (is_string($cached)) {
        return $cached;
    }

    $url = mhs_kross_property_url($slug);

    if ('en' === $lang) {
        $url = add_query_arg('lang', 'en', $url);
    }

    $response = wp_safe_remote_get(
        $url,
        array(
            'timeout' => 20,
            'headers' => array('Accept' => 'text/html'),
        )
    );

    if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
        return '';
    }

    $html = (string) wp_remote_retrieve_body($response);

    if ('' === $html) {
        return '';
    }

    set_transient($key, $html, 6 * HOUR_IN_SECONDS);

    return $html;
}

/**
 * One section of the property page: the markup between its heading and the
 * next section, so a label in another block cannot be mixed in.
 *
 * @param string $html Property page markup.
 * @param string $name Section suffix, e.g. `caratteristiche` or `dotazioni`.
 */
function mhs_kross_property_section(string $html, string $name): string
{
    $marker = 'apt-detail-section-' . $name;
    $start = strpos($html, $marker);

    if (false === $start) {
        return '';
    }

    $next = strpos($html, 'apt-detail-section-', $start + strlen($marker));

    return substr($html, $start, false === $next ? null : $next - $start);
}

/**
 * Readable text from a fragment: tags off, entities decoded, spaces collapsed.
 *
 * @param string $html Markup fragment.
 */
function mhs_kross_text(string $html): string
{
    $text = wp_strip_all_tags($html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim((string) $text);
}

/**
 * Value of a "label : value" line of the features section.
 *
 * @param string $section Section markup.
 * @param list<string> $labels Labels to look for, Italian and English.
 */
function mhs_kross_feature_value(string $section, array $labels): string
{
    foreach ($labels as $label) {
        $pattern = '~<b>\s*' . preg_quote($label, '~') . '\s*</b>\s*:\s*([^<]*)~iu';

        if (preg_match($pattern, $section, $match)) {
            $value = mhs_kross_text($match[1]);

            if ('' !== $value) {
                return $value;
            }
        }
    }

    return '';
}

/**
 * Everything the property page says about the home.
 *
 * @param string $html Property page markup.
 * @return array<string,mixed>
 */
function mhs_kross_parse_property(string $html): array
{
    $description = mhs_kross_property_section($html, 'descrizione');
    $features = mhs_kross_property_section($html, 'caratteristiche');
    $amenities_html = mhs_kross_property_section($html, 'dotazioni');

    $licence = '';
    $rnn = '';

    if (preg_match('~id="description-license"[^>]*>(.*?)</div>~s', $html, $match)) {
        $licence = (string) preg_replace('/^[^:]*:\s*/u', '', mhs_kross_text($match[1]));
    }

    if (preg_match('~id="description-license-cin"[^>]*>(.*?)</div>~s', $html, $match)) {
        $rnn = (string) preg_replace('/^[^:]*:\s*/u', '', mhs_kross_text($match[1]));
    }

    $checkin = mhs_kross_feature_value($features, array('Check-in'));
    $checkout = mhs_kross_feature_value($features, array('Check-out'));
    $late_checkin = '';

    if (preg_match_all('~(?<!Late )Check-(in|out)\s*:\s*([0-9]{1,2}:[0-9]{2}[^<]*)~iu', $description, $badges, PREG_SET_ORDER)) {
        foreach ($badges as $badge) {
            $kind = strtolower($badge[1]);
            $value = mhs_kross_text($badge[2]);

            if ('in' === $kind && '' === $checkin) {
                $checkin = $value;
            } elseif ('out' === $kind && '' === $checkout) {
                $checkout = $value;
            }
        }
    }

    if (preg_match('~Late Check-in\s*:\s*([0-9]{1,2}:[0-9]{2}[^<]*)~iu', $description, $match)) {
        $late_checkin = mhs_kross_text($match[1]);
    }

    $guests = mhs_kross_feature_value($features, array('Occupazione max.', 'Occupazione max', 'Max occupancy'));

    if ('' === $guests) {
        $guests = mhs_kross_feature_value($features, array('Occupazione standard', 'Standard occupancy'));
    }

    $bedrooms = '';
    $bathrooms = '';
    $area = '';

    if (preg_match('~kbfont-bed[^>]*></i>\s*<span>([^<]*)~iu', $html, $match)) {
        $bedrooms = mhs_kross_text($match[1]);
    }

    if (preg_match('~kbfont-bath[^>]*></i>\s*<span>([^<]*)~iu', $html, $match)) {
        $bathrooms = mhs_kross_text($match[1]);
    }

    if (preg_match('~kbfont-square[^>]*></i>\s*<span>([\d\.,]+)\s*m~iu', $html, $match)) {
        $area = str_replace(',', '.', (string) $match[1]);
    }

    $amenities = array();

    if (preg_match_all('~<div class="apt-amenity[^"]*"[^>]*>(.*?)</div>~s', $amenities_html, $matches)) {
        foreach ($matches[1] as $item) {
            $name = mhs_kross_text($item);

            if ('' !== $name) {
                $amenities[$name] = $name;
            }
        }
    }

    return array(
        'licence' => $licence,
        'rnn' => $rnn,
        'checkin' => $checkin,
        'checkout' => $checkout,
        'late_checkin' => $late_checkin,
        'guests' => (int) $guests,
        'bedrooms' => (int) $bedrooms,
        'bathrooms' => (int) $bathrooms,
        'area' => '' !== $area ? (float) $area : 0.0,
        'amenities' => array_values($amenities),
    );
}

/**
 * Merge the engine amenities into a details JSON group.
 *
 * @param string $json  Stored details JSON.
 * @param list<string> $items Names from the property page.
 * @param bool   $replace Replace the group instead of adding what is missing.
 * @return array{json:string,written:int}
 */
function mhs_kross_merge_amenities(string $json, array $items, bool $replace): array
{
    $decoded = '' !== $json ? json_decode($json, true) : null;
    $details = is_array($decoded) ? $decoded : array();

    $current = isset($details['general']) && is_array($details['general']) ? array_values(array_map('strval', $details['general'])) : array();
    $before = $current;

    if ($replace) {
        $current = $items;
    } else {
        foreach ($items as $item) {
            if (!in_array($item, $current, true)) {
                $current[] = $item;
            }
        }
    }

    $details['general'] = array_values($current);

    $written = count(array_diff($current, $before));

    return array(
        'json' => (string) wp_json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'written' => $written,
    );
}

/**
 * Sync one rental from its Kross property page.
 *
 * @param int  $post_id   Rental post ID.
 * @param bool $overwrite Also replace fields that already have a value.
 * @return array{ok:bool,message:string,written:list<string>,found:array<string,mixed>}
 */
function mhs_kross_sync_rental(int $post_id, bool $overwrite = false): array
{
    $slug = mhs_kross_slug($post_id);

    if ('' === $slug) {
        return array(
            'ok' => false,
            'message' => __('This home is not linked to a Kross property.', 'mhs-kross'),
            'written' => array(),
            'found' => array(),
        );
    }

    $it = mhs_kross_parse_property(mhs_kross_property_html($slug, 'it'));
    $en = mhs_kross_parse_property(mhs_kross_property_html($slug, 'en'));

    if (empty($it['licence']) && empty($it['checkin']) && empty($it['amenities'])) {
        return array(
            'ok' => false,
            'message' => __('The Kross property page could not be read.', 'mhs-kross'),
            'written' => array(),
            'found' => array(),
        );
    }

    $written = array();
    $text_fields = array(
        '_mhs_reg' => $it['licence'],
        '_mhs_cin' => $it['rnn'],
    );

    foreach ($text_fields as $key => $value) {
        $value = (string) $value;

        if ('' === $value) {
            continue;
        }

        $current = (string) get_post_meta($post_id, $key, true);

        if ('' === $current || $overwrite) {
            update_post_meta($post_id, $key, $value);
            $written[] = $key;
        }
    }

    $number_fields = array(
        '_mhs_guests' => (int) $it['guests'],
        '_mhs_bedrooms' => (int) $it['bedrooms'],
        '_mhs_bathrooms' => (int) $it['bathrooms'],
    );

    foreach ($number_fields as $key => $value) {
        if ($value <= 0) {
            continue;
        }

        $current = (int) get_post_meta($post_id, $key, true);

        if ($current <= 0 || $overwrite) {
            update_post_meta($post_id, $key, (string) $value);
            $written[] = $key;
        }
    }

    if ($it['area'] > 0) {
        $current = (float) get_post_meta($post_id, '_mhs_area', true);

        if ($current <= 0 || $overwrite) {
            update_post_meta($post_id, '_mhs_area', (string) $it['area']);
            $written[] = '_mhs_area';
        }
    }

    // Check-in and check-out belong to the stay, not to the language.
    foreach (array('it' => $it, 'en' => $en) as $lang => $data) {
        $meta_key = '_mhs_details_' . $lang;
        $stored = (string) get_post_meta($post_id, $meta_key, true);
        $decoded = '' !== $stored ? json_decode($stored, true) : null;
        $details = is_array($decoded) ? $decoded : array();
        $schedules = isset($details['schedules']) && is_array($details['schedules']) ? $details['schedules'] : array('in' => '', 'out' => '');
        $changed = false;

        foreach (array('in' => 'checkin', 'out' => 'checkout') as $slot => $source) {
            $value = (string) $data[$source];
            $current = trim((string) ($schedules[$slot] ?? ''));

            if ('' === $value) {
                continue;
            }

            if ('' === $current || $overwrite) {
                $schedules[$slot] = $value;
                $changed = true;
            }
        }

        if ($changed) {
            $details['schedules'] = $schedules;
            $stored = (string) wp_json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            update_post_meta($post_id, $meta_key, $stored);
            $written[] = $meta_key;
        }

        $amenities = 'it' === $lang ? $it['amenities'] : $en['amenities'];

        if (!$amenities) {
            continue;
        }

        $merged = mhs_kross_merge_amenities($stored, $amenities, $overwrite);

        if ($merged['written'] > 0) {
            update_post_meta($post_id, $meta_key, $merged['json']);
            $written[] = $meta_key . ' (amenities)';
        }
    }

    // Nothing depends on the language: one note on the page is enough.
    if ('' !== $it['late_checkin']) {
        update_post_meta($post_id, '_mhs_kross_late_checkin', $it['late_checkin']);
    }

    $written = array_values(array_unique($written));

    return array(
        'ok' => true,
        'message' => $written
            ? sprintf(
                /* translators: %d: number of fields written. */
                _n('Synced from Kross: %d field updated.', 'Synced from Kross: %d fields updated.', count($written), 'mhs-kross'),
                count($written)
            )
            : __('Synced from Kross: nothing new, every field was already filled.', 'mhs-kross'),
        'written' => $written,
        'found' => array(
            'licence' => $it['licence'],
            'rnn' => $it['rnn'],
            'checkin' => $it['checkin'],
            'checkout' => $it['checkout'],
            'guests' => $it['guests'],
            'amenities' => count($it['amenities']),
        ),
    );
}

/**
 * Sync every linked rental.
 *
 * @param bool $overwrite Replace the values that are already filled.
 * @return array{count:int,written:int,failed:int}
 */
function mhs_kross_sync_all(bool $overwrite = false): array
{
    $rentals = get_posts(
        array(
            'post_type' => 'rental',
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
        )
    );

    $count = 0;
    $written = 0;
    $failed = 0;

    foreach ($rentals as $post_id) {
        if ('' === mhs_kross_slug((int) $post_id)) {
            continue;
        }

        $result = mhs_kross_sync_rental((int) $post_id, $overwrite);
        $count++;

        if (!$result['ok']) {
            $failed++;
            continue;
        }

        if ($result['written']) {
            $written++;
        }
    }

    return array('count' => $count, 'written' => $written, 'failed' => $failed);
}

/* -------------------------------------------------------------------------
 * Availability JSON (same data the Kross calendar uses)
 * ---------------------------------------------------------------------- */

/**
 * The open days of the next twelve months, straight from the engine.
 *
 * Kross answers with the days a stay can start, each carrying the minimum and
 * maximum stay. A day that is not in the list is closed or already taken, so
 * "missing" is the unavailable signal: the endpoint has no closed flag of its
 * own.
 *
 * @param int $post_id Rental post ID.
 * @return array<string,array{min:int,max:int}>|null
 */
function mhs_kross_availability(int $post_id): ?array
{
    $slug = mhs_kross_slug($post_id);

    if ('' === $slug) {
        return null;
    }

    $html = mhs_kross_property_html($slug, 'it');
    $idrt = mhs_kross_property_idrt($html);

    if ('' === $idrt) {
        return null;
    }

    $key = 'mhs_kross_ava_' . $idrt;
    $cached = get_transient($key);

    if (is_array($cached)) {
        return $cached;
    }

    $response = wp_safe_remote_get(
        mhs_kross_engine() . '/details/get-availability2/idrt/' . $idrt,
        array('timeout' => 20)
    );

    if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
        return null;
    }

    $data = json_decode((string) wp_remote_retrieve_body($response), true);

    if (!is_array($data['availability'] ?? null)) {
        return null;
    }

    $days = array();

    foreach ($data['availability'] as $date => $row) {
        if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $date) || !is_array($row)) {
            continue;
        }

        $days[(string) $date] = array(
            'min' => (int) ($row['mi'] ?? 0),
            'max' => (int) ($row['ma'] ?? 0),
        );
    }

    set_transient($key, $days, HOUR_IN_SECONDS);

    return $days;
}

/* -------------------------------------------------------------------------
 * Admin actions
 * ---------------------------------------------------------------------- */

/**
 * Sync one rental from the editor box.
 */
function mhs_kross_handle_sync(): void
{
    $post_id = isset($_REQUEST['post_id']) ? (int) $_REQUEST['post_id'] : 0;

    if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
        wp_die(esc_html__('You are not allowed to edit this home.', 'mhs-kross'));
    }

    check_admin_referer('mhs_kross_sync_' . $post_id);

    $result = mhs_kross_sync_rental($post_id, !empty($_REQUEST['overwrite']));

    set_transient('mhs_kross_sync_report_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS);

    wp_safe_redirect(admin_url('post.php?post=' . $post_id . '&action=edit'));
    exit;
}
add_action('admin_post_mhs_kross_sync', 'mhs_kross_handle_sync');

/**
 * Sync every linked rental from Settings → Kross Booking.
 */
function mhs_kross_handle_sync_all(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You are not allowed to do this.', 'mhs-kross'));
    }

    check_admin_referer('mhs_kross_sync_all');

    $result = mhs_kross_sync_all(!empty($_POST['mhs_kross_overwrite']));

    set_transient(
        'mhs_kross_sync_report_' . get_current_user_id(),
        array(
            'ok' => true,
            'message' => sprintf(
                /* translators: 1: homes read, 2: homes changed, 3: failures. */
                __('Synced %1$d homes: %2$d changed, %3$d could not be read.', 'mhs-kross'),
                (int) $result['count'],
                (int) $result['written'],
                (int) $result['failed']
            ),
            'written' => array(),
            'found' => array(),
        ),
        5 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect(admin_url('admin.php?page=mdeangelis-kross'));
    exit;
}
add_action('admin_post_mhs_kross_sync_all', 'mhs_kross_handle_sync_all');