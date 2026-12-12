<?php
/**
 * Rental editor: one metabox with tabs for text, photos, amenities, rates and
 * links.
 *
 * The importer fills every field once; from then on the owner edits the listing
 * here. The repeatable rows of the amenities tab are stored back into the
 * `_mhs_details_*` JSON blobs (the same shape the importer and the theme read),
 * while rates and availability become the `_mhs_rates` / `_mhs_availability`
 * arrays that build `window.MHS` and the availability check on /rentals/.
 */

defined('ABSPATH') || exit;

/**
 * Rentals are a data form, not a block document: the page is rendered from the
 * Rental data metabox, so the block editor would hide that box behind its
 * "Meta Boxes" panel and expose a content field the theme never reads.
 *
 * @param bool   $use       Whether to use the block editor.
 * @param string $post_type Post type being edited.
 */
function mhs_rentals_use_classic_editor(bool $use, string $post_type): bool
{
    return $post_type === 'rental' ? false : $use;
}
add_filter('use_block_editor_for_post_type', 'mhs_rentals_use_classic_editor', 10, 2);

/**
 * The zone select lives in the metabox; the zone tag box in the sidebar only
 * duplicates it. Features keep their box: they drive the archive filters, so
 * the owner ticks them here.
 */
function mhs_rentals_remove_duplicate_boxes(): void
{
    remove_meta_box('tagsdiv-zone', 'rental', 'side');
}
add_action('add_meta_boxes_rental', 'mhs_rentals_remove_duplicate_boxes', 20);

/**
 * Amenity groups of the details JSON, in display order.
 *
 * `notSupplied` is kept in the data but not shown by the theme; it stays in the
 * editor so a re-save never drops it.
 *
 * @return array<string, string>
 */
function mhs_rentals_detail_groups(): array
{
    return [
        'mainFeatures' => 'Dotazioni principali',
        'kitchen' => 'Cucina',
        'bathroomItems' => 'Bagno',
        'general' => 'Generale',
        'mandatory' => 'Servizi obbligatori',
        'optional' => 'Servizi opzionali',
        'notSupplied' => 'Non fornito',
        'comments' => 'Regole della casa',
    ];
}

/**
 * Load the editor assets on the rental screens only.
 *
 * @param string $hook Current admin page.
 */
function mhs_rentals_editor_assets(string $hook): void
{
    $is_places_page = ($hook === 'rental_page_mdeangelis-nearby-places' || $hook === 'rental_page_mhs-nearby-places');
    if (!$is_places_page && !in_array($hook, ['post.php', 'post-new.php'], true)) {
        return;
    }

    $screen = get_current_screen();

    if (!$is_places_page && (!$screen || $screen->post_type !== 'rental')) {
        return;
    }

    if (!$is_places_page) {
        wp_enqueue_media();
    }
    wp_enqueue_style('mhs-rentals-admin', MHS_RENTALS_URL . 'assets/admin.css', [], MHS_RENTALS_VERSION);
    wp_enqueue_script('mhs-rentals-admin', MHS_RENTALS_URL . 'assets/admin.js', $is_places_page ? [] : ['media-views'], MHS_RENTALS_VERSION, true);
    wp_localize_script('mhs-rentals-admin', 'mhsRentalsL10n', [
        'makeCover' => 'Imposta copertina',
        'cover' => 'Copertina',
        'removePhoto' => 'Rimuovi foto',
        'photos' => 'Foto',
        'usePhotos' => 'Usa foto',
    ]);
}
add_action('admin_enqueue_scripts', 'mhs_rentals_editor_assets');

/**
 * Register the metabox.
 */
function mhs_rentals_register_editor(): void
{
    add_meta_box(
        'mhs-rentals-editor',
        __('Rental data', 'mhs-rentals'),
        'mhs_rentals_render_editor',
        'rental',
        'normal',
        'high'
    );
}
add_action('add_meta_boxes_rental', 'mhs_rentals_register_editor');

/* -------------------------------------------------------------------------
 * Markup helpers
 * ---------------------------------------------------------------------- */

/**
 * Text-like field.
 *
 * @param string $name  Input name.
 * @param string $label Label.
 * @param string $value Current value.
 * @param string $type  Input type.
 * @param string $desc  Help text.
 */
function mhs_rentals_field(string $name, string $label, string $value, string $type = 'text', string $desc = ''): string
{
    $id = 'mhs-' . sanitize_html_class(str_replace(['[', ']'], '-', $name));
    $html = '<div class="mhs-field"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
    $html .= '<input type="' . esc_attr($type) . '" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';

    if ($desc !== '') {
        $html .= '<p class="description">' . esc_html($desc) . '</p>';
    }

    return $html . '</div>';
}

/**
 * Textarea field.
 *
 * @param string $name  Input name.
 * @param string $label Label.
 * @param string $value Current value.
 * @param int    $rows  Rows.
 * @param string $desc  Help text.
 */
function mhs_rentals_field_textarea(string $name, string $label, string $value, int $rows = 5, string $desc = ''): string
{
    $id = 'mhs-' . sanitize_html_class(str_replace(['[', ']'], '-', $name));
    $html = '<div class="mhs-field"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
    $html .= '<textarea rows="' . (int) $rows . '" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '">'
        . esc_textarea($value) . '</textarea>';

    if ($desc !== '') {
        $html .= '<p class="description">' . esc_html($desc) . '</p>';
    }

    return $html . '</div>';
}

/**
 * Select field.
 *
 * @param string                $name    Input name.
 * @param string                $label   Label.
 * @param string                $value   Current value.
 * @param array<string, string> $choices Value => label.
 * @param string                $desc    Help text.
 */
function mhs_rentals_field_select(string $name, string $label, string $value, array $choices, string $desc = ''): string
{
    $id = 'mhs-' . sanitize_html_class(str_replace(['[', ']'], '-', $name));
    $html = '<div class="mhs-field"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
    $html .= '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '">';

    foreach ($choices as $key => $text) {
        $html .= '<option value="' . esc_attr((string) $key) . '"' . selected($value, (string) $key, false) . '>'
            . esc_html($text) . '</option>';
    }

    $html .= '</select>';

    if ($desc !== '') {
        $html .= '<p class="description">' . esc_html($desc) . '</p>';
    }

    return $html . '</div>';
}

/**
 * Repeatable list of single-line values.
 *
 * @param string   $name        Input base name, e.g. `mhs[details][it][kitchen]`.
 * @param string[] $values      Current values.
 * @param string   $placeholder Placeholder.
 * @param string   $add         Add button label.
 */
function mhs_rentals_repeater(string $name, array $values, string $placeholder, string $add): string
{
    $values = array_values(array_map('strval', $values));

    if (!$values) {
        $values = [''];
    }

    $html = '<div class="mhs-rows" data-mhs-rows="' . esc_attr($name) . '">';

    foreach ($values as $value) {
        $html .= '<div class="mhs-row"><input type="text" name="' . esc_attr($name . '[]') . '" value="'
            . esc_attr($value) . '" placeholder="' . esc_attr($placeholder) . '">'
            . '<button type="button" class="mhs-row-del" aria-label="' . esc_attr__('Remove row', 'mhs-rentals') . '">&times;</button></div>';
    }

    $html .= '</div><p><button type="button" class="button button-small" data-mhs-add="[data-mhs-rows=\'' . esc_attr($name) . '\']">'
        . esc_html($add) . '</button></p>';

    return $html;
}

/**
 * One row of the Nearby places editor.
 *
 * `kind`/`kindEn` are the old importer labels ("Train", "Beach"): they stay in
 * the row as hidden fields, so a re-save never drops them. New rows have no
 * kind and the page uses the section label instead.
 *
 * @param array<string, mixed> $place Row values.
 * @param bool                 $template Print a hidden row for the add button.
 */
function mhs_rentals_place_row(array $place = array(), bool $template = false): string
{
    $place = array_merge(
        array('cat' => '', 'kind' => '', 'kindEn' => '', 'name' => '', 'nameEn' => '', 'm' => 0, 'note' => '', 'noteEn' => '', 'url' => ''),
        $place
    );

    $html = '<div class="mhs-place" data-row' . ($template ? ' data-template hidden' : '') . '>';
    $html .= '<div class="mhs-place__main">';
    $html .= '<select name="mhs[places][cat][]" aria-label="Categoria">';
    $html .= '<option value="">— Categoria —</option>';

    foreach (mhs_rentals_place_categories() as $key => $label) {
        $html .= '<option value="' . esc_attr($key) . '"' . selected((string) $place['cat'], $key, false) . '>'
            . esc_html($label) . '</option>';
    }

    $html .= '</select>';
    $html .= '<input type="hidden" name="mhs[places][kind][]" value="' . esc_attr((string) $place['kind']) . '">';
    $html .= '<input type="hidden" name="mhs[places][kind_en][]" value="' . esc_attr((string) $place['kindEn']) . '">';
    $html .= '<input type="text" name="mhs[places][name_it][]" value="' . esc_attr((string) $place['name']) . '" placeholder="Nome (IT)">';
    $html .= '<input type="text" name="mhs[places][name_en][]" value="' . esc_attr((string) $place['nameEn']) . '" placeholder="Nome (EN)">';
    $html .= '<input type="number" min="0" step="10" name="mhs[places][m][]" value="' . ((int) $place['m'] > 0 ? esc_attr((string) (int) $place['m']) : '') . '" placeholder="m">';
    $html .= '<button type="button" class="mhs-place-del" data-mhs-place-del aria-label="Rimuovi">&times;</button>';
    $html .= '</div>';
    $html .= '<div class="mhs-place__more">';
    $html .= '<input type="text" name="mhs[places][note_it][]" value="' . esc_attr((string) $place['note']) . '" placeholder="Nota (IT)">';
    $html .= '<input type="text" name="mhs[places][note_en][]" value="' . esc_attr((string) $place['noteEn']) . '" placeholder="Nota (EN)">';
    $html .= '<input type="url" name="mhs[places][url][]" value="' . esc_attr((string) $place['url']) . '" placeholder="https://">';
    $html .= '</div></div>';

    return $html;
}

/* -------------------------------------------------------------------------
 * Metabox
 * ---------------------------------------------------------------------- */

/**
 * Print the metabox.
 *
 * @param WP_Post $post Current post.
 */
function mhs_rentals_render_editor(WP_Post $post): void
{
    wp_nonce_field('mhs_rentals_editor', 'mhs_rentals_editor_nonce');

    $raw_meta = static function (string $key) {
        return get_post_meta((int) get_the_ID(), $key, true);
    };

    $meta = static function (string $key) use ($raw_meta): string {
        return (string) $raw_meta($key);
    };

    $details = [
        'it' => mhs_rentals_decode_details($meta('_mhs_details_it')),
        'en' => mhs_rentals_decode_details($meta('_mhs_details_en')),
    ];

    $zones = get_terms(['taxonomy' => 'zone', 'hide_empty' => false]);
    $zone_choices = ['' => __('— Select —', 'mhs-rentals')];

    if (!is_wp_error($zones)) {
        foreach ($zones as $zone) {
            $zone_choices[$zone->slug] = $zone->name;
        }
    }

    $zone_current = '';
    $zone_terms = get_the_terms((int) $post->ID, 'zone');

    if (is_array($zone_terms)) {
        foreach ($zone_terms as $term) {
            $zone_current = $term->slug;
            break;
        }
    }

    // The first photo is the cover: the importer stores the attachments in order.
    // These four metas are saved as PHP arrays, so they need the raw values:
    // casting an array to string would hand the sanitizers the literal "Array".
    $photo_ids = mhs_rentals_sanitize_id_list($raw_meta('_mhs_photos'));
    $photo_indices = mhs_rentals_sanitize_index_list($raw_meta('_mhs_photo_indices'));

    if (count($photo_indices) !== count($photo_ids)) {
        $photo_indices = array_slice(array_merge($photo_indices, range(0, max(0, count($photo_ids) - 1))), 0, count($photo_ids));
    }

    $rates = mhs_rentals_sanitize_rates($raw_meta('_mhs_rates'));
    $availability = mhs_rentals_sanitize_availability($raw_meta('_mhs_availability'));
    $kind = $meta('_mhs_kind');

    // One-line price summary for the Rates panel: the period in force today,
    // otherwise the next one, otherwise the last one on record.
    $rate_hint = '';
    $today = (string) current_time('Y-m-d');
    $now_rate = null;
    $next_rate = null;
    $last_rate = null;

    foreach ($rates as $rate) {
        $from = (string) ($rate['from'] ?? '');
        $to = (string) ($rate['to'] ?? '');

        if ($from === '' || $to === '') {
            continue;
        }

        $last_rate = $rate;

        if ($from <= $today && $today <= $to) {
            $now_rate = $rate;
        }

        if ($from > $today && ($next_rate === null || $from < (string) $next_rate['from'])) {
            $next_rate = $rate;
        }
    }

    $shown_rate = $now_rate ?: ($next_rate ?: $last_rate);

    if ($shown_rate && (float) ($shown_rate['weekly'] ?? 0) > 0) {
        if ($now_rate) {
            $price_prefix = 'Attuale';
        } elseif ($next_rate) {
            $price_prefix = sprintf('Dal %s', date_i18n('j M', strtotime((string) $next_rate['from'])));
        } else {
            $price_prefix = 'Ultima';
        }

        $rate_hint = sprintf(
            '%1$s: %2$s / settimana · %3$s / notte',
            $price_prefix,
            '€' . number_format_i18n((float) $shown_rate['weekly'], 0),
            '€' . number_format_i18n((float) round((float) $shown_rate['weekly'] / 7), 0)
        );
    }

    echo '<div id="mhs-rental-form">';
    $slug = (string) $post->post_name;
    $preview_it = $slug !== '' ? home_url('/it/affitti/' . $slug . '/') : '';
    $preview_en = (string) get_permalink($post);
    echo '<p class="description mhs-help">Modifica i dati dell\'alloggio e clicca <strong>Aggiorna</strong>. Le sezioni secondarie sono compresse per tenere la pagina ordinata: clicca sul titolo per aprirle.';
    if ($preview_it !== '' || $preview_en !== '') {
        echo ' &nbsp;|&nbsp; ';
        if ($preview_it !== '') {
            echo '<a href="' . esc_url($preview_it) . '" target="_blank" rel="noopener">Anteprima IT &nearr;</a>';
        }
        if ($preview_it !== '' && $preview_en !== '') {
            echo ' · ';
        }
        if ($preview_en !== '') {
            echo '<a href="' . esc_url($preview_en) . '" target="_blank" rel="noopener">Anteprima EN &nearr;</a>';
        }
    }
    echo '</p>';

    /* ---------- 1. Testi e Foto ---------- */
    echo '<details class="mhs-panel" open>';
    echo '<summary><span class="mhs-panel-title">Testi e Foto</span><span class="mhs-panel-hint">Nome, località, descrizione, tipo, zona e galleria (' . count($photo_ids) . ' foto)</span></summary>';
    echo '<div class="mhs-panel-body">';
    echo '<div class="mhs-grid">';

    foreach (['it' => 'Italiano', 'en' => 'Inglese'] as $lang => $lang_label) {
        echo '<div>';
        echo '<h3 class="mhs-lang">' . esc_html($lang_label) . '</h3>';
        echo mhs_rentals_field(
            'mhs[name_' . $lang . ']',
            'Nome alloggio',
            $meta('_mhs_name_' . $lang),
            'text',
            $lang === 'en' ? 'Usato anche come titolo WordPress della scheda.' : ''
        );
        echo mhs_rentals_field('mhs[town_' . $lang . ']', 'Località', $meta('_mhs_town_' . $lang));
        echo mhs_rentals_field_textarea('mhs[description_' . $lang . ']', 'Descrizione', $meta('_mhs_description_' . $lang), 6);
        echo '</div>';
    }

    echo '</div>';

    echo '<div class="mhs-grid">';
    echo mhs_rentals_field_select('mhs[kind]', 'Tipologia', $kind, [
        'apartment' => 'Appartamento',
        'house' => 'Casa / Villa',
        'room' => 'Camera',
    ]);
    echo mhs_rentals_field_select('mhs[zone]', 'Zona', $zone_current, $zone_choices);
    echo '</div>';

    echo '<div class="mhs-section"><h3>Foto <span class="mhs-count">' . count($photo_ids) . '</span></h3>';
    echo '<p class="description">Trascina per riordinare. La prima foto è la copertina.</p>';
    echo '<input type="hidden" name="mhs[photos_set]" value="1">';
    echo '<p class="mhs-empty" id="mhs-photo-empty"' . ($photo_ids ? ' hidden' : '') . '>Nessuna foto caricata.</p>';
    echo '<div id="mhs-photo-list">';

    foreach ($photo_ids as $position => $attachment_id) {
        $url = (string) wp_get_attachment_image_url($attachment_id, 'thumbnail');
        $index = (int) ($photo_indices[$position] ?? $position);
        echo '<figure class="mhs-photo' . ($position === 0 ? ' is-cover' : '') . '" draggable="true" data-id="' . esc_attr((string) $attachment_id) . '">';
        echo '<input type="hidden" name="mhs[photos][]" value="' . esc_attr($attachment_id . ':' . $index) . '">';
        echo '<img src="' . esc_url($url) . '" alt="">';
        echo '<button type="button" class="mhs-make-cover"' . ($position === 0 ? ' hidden' : '') . '>Imposta copertina</button>';
        echo '<button type="button" class="mhs-remove" aria-label="Rimuovi foto">&times;</button>';
        echo '<span class="mhs-cover-badge"' . ($position === 0 ? '' : ' hidden') . '>Copertina</span>';
        echo '</figure>';
    }

    echo '</div>';
    $media_term = mhs_rentals_media_term((int) get_the_ID());
    $media_group = $media_term > 0 ? get_term($media_term, 'media_rental') : null;
    $media_slug = $media_group instanceof WP_Term ? (string) $media_group->slug : '';
    echo '<p><button type="button" class="button" id="mhs-add-photos" data-title="Foto" data-button="Usa foto selezionate" data-group="' . esc_attr($media_slug) . '">'
        . 'Aggiungi foto</button>';
    if ($media_slug !== '') {
        echo ' <label class="mhs-photos-all"><input type="checkbox" id="mhs-photos-all"> Mostra tutti i media</label>';
    }
    echo ' <span class="description">' . sprintf(
        '%1$d importate, %2$d visibili.',
        (int) $raw_meta('_mhs_photo_count'),
        count($photo_ids)
    ) . '</span></p>';
    echo '</div>';

    echo '<details class="mhs-subpanel"><summary>Testi elenco (opzionali)</summary><div class="mhs-subpanel-body">';
    echo '<div class="mhs-grid">';
    echo '<div>';
    echo mhs_rentals_field('mhs[kind_label_it]', 'Etichetta tipo (IT)', (string) ($details['it']['kindLabel'] ?? ''), 'text', 'Mostrata nelle card e nella pagina (es. "Casa"). Se vuota usa la tipologia.');
    echo '</div>';
    echo '<div>';
    echo mhs_rentals_field('mhs[kind_label_en]', 'Etichetta tipo (EN)', (string) ($details['en']['kindLabel'] ?? ''));
    echo '</div>';
    echo '</div>';
    echo mhs_rentals_field_textarea('mhs[ix_desc_it]', 'Anteprima in /it/affitti/', $meta('_mhs_ix_desc_it'), 3, 'Testo breve sotto il titolo nell\'elenco. Se vuoto viene estratto dalla descrizione italiana.');
    echo '</div></details>';

    echo '</div></details>';

    /* ---------- 2. Caratteristiche, Posizione e Link ---------- */
    echo '<details class="mhs-panel" open>';
    echo '<summary><span class="mhs-panel-title">Caratteristiche, Posizione e Link</span><span class="mhs-panel-hint">Ospiti, camere, indirizzo, Google Maps, prenotazioni e codici</span></summary>';
    echo '<div class="mhs-panel-body">';
    echo '<div class="mhs-grid">';
    echo mhs_rentals_field('mhs[guests]', 'Ospiti', $meta('_mhs_guests'), 'number');
    echo mhs_rentals_field('mhs[bedrooms]', 'Camere da letto', $meta('_mhs_bedrooms'), 'number');
    echo mhs_rentals_field('mhs[bathrooms]', 'Bagni', $meta('_mhs_bathrooms'), 'number');
    echo mhs_rentals_field('mhs[beds]', 'Posti letto', $meta('_mhs_beds'), 'number');
    echo mhs_rentals_field('mhs[area]', 'Superficie (m²)', $meta('_mhs_area'), 'number');
    echo mhs_rentals_field('mhs[nightly_from]', 'Prezzo a notte da (€)', $meta('_mhs_nightly_from'), 'number');
    echo '</div>';

    echo '<div class="mhs-section"><h3>Posizione e Mappa</h3>';
    echo '<div class="mhs-grid">';
    echo mhs_rentals_field('mhs[address]', 'Indirizzo', $meta('_mhs_address'));
    echo mhs_rentals_field('mhs[maps_url]', 'Link Google Maps', $meta('_mhs_maps_url'), 'url', 'Incolla il link Google Maps: latitudine, longitudine e distanze Nei Dintorni si aggiornano in automatico.');
    echo mhs_rentals_field('mhs[lat]', 'Latitudine', $meta('_mhs_lat'));
    echo mhs_rentals_field('mhs[lng]', 'Longitudine', $meta('_mhs_lng'));
    echo '</div></div>';

    echo '<div class="mhs-section"><h3>Link di prenotazione</h3>';
    echo '<p class="description">Lascia vuoto per usare l\'URL globale del profilo.</p>';
    echo '<div class="mhs-grid">';
    echo mhs_rentals_field('mhs[ota_direct]', 'Prenotazione diretta (KrossBooking)', $meta('_mhs_ota_direct'), 'url');
    echo mhs_rentals_field('mhs[ota_booking]', 'Booking.com', $meta('_mhs_ota_booking'), 'url');
    echo mhs_rentals_field('mhs[ota_airbnb]', 'Airbnb', $meta('_mhs_ota_airbnb'), 'url');
    echo '</div></div>';

    echo '<details class="mhs-subpanel"><summary>Codici identificativi e ordine (CIN, ID)</summary><div class="mhs-subpanel-body">';
    echo '<div class="mhs-grid">';
    echo mhs_rentals_field('mhs[cin]', 'CIN', $meta('_mhs_cin'));
    echo mhs_rentals_field('mhs[reg]', 'Codice regionale (CUSR)', $meta('_mhs_reg'));
    echo mhs_rentals_field('mhs[external_id]', 'ID esterno', $meta('_mhs_external_id'), 'text', 'ID prenotazioni usato dall\'importer e dalle API REST.');
    echo mhs_rentals_field('mhs[order_ix]', 'Posizione in elenco', $meta('_mhs_order_ix'), 'number', 'Ordine predefinito in /rentals/ (più basso = prima).');
    echo '</div></div></details>';

    echo '</div></details>';

    /* ---------- 3. Prezzi e Disponibilità ---------- */
    echo '<details class="mhs-panel">';
    echo '<summary><span class="mhs-panel-title">Prezzi e Disponibilità</span><span class="mhs-panel-hint">'
        . ($rate_hint !== '' ? esc_html($rate_hint) . ' · ' : '')
        . count($rates) . ' tariffe / ' . count($availability) . ' periodi occupati</span></summary>';
    echo '<div class="mhs-panel-body">';
    echo '<input type="hidden" name="mhs[rates_set]" value="1">';
    echo '<input type="hidden" name="mhs[availability_set]" value="1">';
    echo '<div class="mhs-grid mhs-grid--prices">';
    echo '<div class="mhs-price-col"><h3>Tariffe settimanali</h3>';
    echo '<p class="description">Un periodo per riga (l\'elenco mostra il prezzo diviso 7).</p>';
    echo '<div class="mhs-scroll">';
    echo '<table class="widefat striped mhs-table" data-mhs-table="mhs-rates"><thead><tr>'
        . '<th>Dal</th>'
        . '<th>Al</th>'
        . '<th>Settimanale (€)</th>'
        . '<th class="mhs-col-tight">A partire da</th>'
        . '<th class="mhs-col-tight"></th></tr></thead><tbody id="mhs-rates">';

    if (!$rates) {
        $rates = [['from' => '', 'to' => '', 'weekly' => '', 'fromPrice' => false]];
    }

    foreach ($rates as $rate) {
        echo '<tr data-row>'
            . '<td><input type="date" name="mhs[rates][from][]" value="' . esc_attr((string) $rate['from']) . '"></td>'
            . '<td><input type="date" name="mhs[rates][to][]" value="' . esc_attr((string) $rate['to']) . '"></td>'
            . '<td><input type="number" min="0" step="1" name="mhs[rates][weekly][]" value="' . esc_attr((string) $rate['weekly']) . '"></td>'
            . '<td class="mhs-col-tight"><select name="mhs[rates][fromPrice][]">'
            . '<option value="0"' . (empty($rate['fromPrice']) ? ' selected' : '') . '>—</option>'
            . '<option value="1"' . (empty($rate['fromPrice']) ? '' : ' selected') . '>da</option>'
            . '</select></td>'
            . '<td class="mhs-col-tight"><button type="button" class="button-link" data-mhs-table-del aria-label="Rimuovi riga">&times;</button></td>'
            . '</tr>';
    }

    echo '</tbody></table>';
    echo '</div>';
    echo '<p><button type="button" class="button button-small" data-mhs-table-add="#mhs-rates">+ Aggiungi tariffa</button></p>';
    echo '</div>';

    echo '<div class="mhs-price-col"><h3>Date non disponibili</h3>';
    echo '<p class="description">Notti occupate (check-out escluso).</p>';
    echo '<div class="mhs-scroll">';
    echo '<table class="widefat striped mhs-table"><thead><tr>'
        . '<th>Dal</th>'
        . '<th>Al</th>'
        . '<th class="mhs-col-tight"></th></tr></thead><tbody id="mhs-availability">';

    if (!$availability) {
        $availability = [['', '']];
    }

    foreach ($availability as $range) {
        echo '<tr data-row>'
            . '<td><input type="date" name="mhs[availability][from][]" value="' . esc_attr((string) $range[0]) . '"></td>'
            . '<td><input type="date" name="mhs[availability][to][]" value="' . esc_attr((string) $range[1]) . '"></td>'
            . '<td class="mhs-col-tight"><button type="button" class="button-link" data-mhs-table-del aria-label="Rimuovi riga">&times;</button></td>'
            . '</tr>';
    }

    echo '</tbody></table>';
    echo '</div>';
    echo '<p><button type="button" class="button button-small" data-mhs-table-add="#mhs-availability">+ Aggiungi periodo</button></p>';
    echo '</div>';
    echo '</div>';
    echo '</div></details>';

    /* ---------- 4. Dotazioni e Regole ---------- */
    $amenity_total = 0;

    foreach (array_keys(mhs_rentals_detail_groups()) as $group) {
        foreach (['it', 'en'] as $lang) {
            $amenity_total += count((array) ($details[$lang][$group] ?? []));
        }
    }

    echo '<details class="mhs-panel" id="mhs-amenities">';
    echo '<summary><span class="mhs-panel-title">Dotazioni, Orari e Regole</span><span class="mhs-panel-hint"><span class="mhs-count" data-mhs-amenity-total>' . $amenity_total . '</span> voci configurate</span></summary>';
    echo '<div class="mhs-panel-body">';
    echo '<input type="hidden" name="mhs[details_set]" value="1">';

    /* stay details first: check-in, check-out and bedrooms */
    echo '<details class="mhs-amenity mhs-amenity--wide" open><summary><span>Check-in, check-out e camere da letto</span></summary><div class="mhs-amenity-body"><div class="mhs-grid">';

    foreach (['it' => 'Italiano', 'en' => 'Inglese'] as $lang => $tag) {
        echo '<div class="mhs-amenity-col">';
        echo '<label class="mhs-lang-tag">' . esc_html($tag) . '</label>';
        echo mhs_rentals_field(
            'mhs[details][' . $lang . '][schedules][in]',
            'Orario Check-in',
            (string) ($details[$lang]['schedules']['in'] ?? '')
        );
        echo mhs_rentals_field(
            'mhs[details][' . $lang . '][schedules][out]',
            'Orario Check-out',
            (string) ($details[$lang]['schedules']['out'] ?? '')
        );

        echo '<div class="mhs-rows" data-mhs-rows="mhs[details][' . $lang . '][bedroomsDetail]">';

        $rooms = (array) ($details[$lang]['bedroomsDetail'] ?? []);

        if (!$rooms) {
            $rooms = [['room' => '', 'beds' => []]];
        }

        foreach ($rooms as $room) {
            $room_name = (string) ($room['room'] ?? '');
            $beds = implode(', ', array_map('strval', (array) ($room['beds'] ?? [])));
            echo '<div class="mhs-row">'
                . '<input type="text" name="mhs[details][' . $lang . '][bedroomsDetail][room][]" value="' . esc_attr($room_name) . '" placeholder="Camera">'
                . '<input type="text" name="mhs[details][' . $lang . '][bedroomsDetail][beds][]" value="' . esc_attr($beds) . '" placeholder="Letti (separati da virgola)">'
                . '<button type="button" class="mhs-row-del" aria-label="Rimuovi riga">&times;</button>'
                . '</div>';
        }

        echo '</div><p><button type="button" class="button button-small" data-mhs-add="[data-mhs-rows=\'mhs[details][' . $lang . '][bedroomsDetail]\']">'
            . '+ Aggiungi camera</button></p>';
        echo '</div>';
    }

    echo '</div></div></details>';

    echo '<div class="mhs-amenity-bar">';
    echo '<span class="description">Una voce per riga (stesso ordine tra Italiano e Inglese).</span>';
    echo '<span class="mhs-amenity-bar__btns">';
    echo '<button type="button" class="button button-small" data-mhs-amenities-open>Espandi tutte</button> ';
    echo '<button type="button" class="button button-small" data-mhs-amenities-close>Comprimi tutte</button>';
    echo '</span></div>';

    echo '<div class="mhs-amenity-grid">';
    foreach (mhs_rentals_detail_groups() as $group => $label) {
        $counts = [];

        foreach (['it', 'en'] as $lang) {
            $counts[$lang] = count((array) ($details[$lang][$group] ?? []));
        }

        echo '<details class="mhs-amenity" data-mhs-amenity>';
        echo '<summary><span>' . esc_html($label) . '</span><span class="mhs-amenity-counts">'
            . '<span>IT <b data-mhs-count="it">' . $counts['it'] . '</b></span>'
            . '<span aria-hidden="true">·</span>'
            . '<span>EN <b data-mhs-count="en">' . $counts['en'] . '</b></span>'
            . '</span></summary>';
        echo '<div class="mhs-amenity-body"><div class="mhs-grid">';

        $rows = max(3, min(7, max($counts['it'], $counts['en']) + 1));

        foreach (['it' => 'Italiano', 'en' => 'Inglese'] as $lang => $tag) {
            $lines = implode("\n", array_map('strval', (array) ($details[$lang][$group] ?? [])));
            $id = 'mhs-amenity-' . $lang . '-' . $group;
            echo '<div class="mhs-amenity-col">';
            echo '<label class="mhs-lang-tag" for="' . esc_attr($id) . '">' . esc_html($tag) . '</label>';
            echo '<textarea rows="' . $rows . '" id="' . esc_attr($id) . '" data-lang="' . esc_attr($lang) . '"'
                . ' name="mhs[details][' . esc_attr($lang) . '][' . esc_attr($group) . ']"'
                . ' aria-label="' . esc_attr($label . ' ' . $tag) . '">' . esc_textarea($lines) . '</textarea>';
            echo '</div>';
        }

        echo '</div>';

        if ($group === 'kitchen') {
            echo '<div class="mhs-grid">';
            echo mhs_rentals_field(
                'mhs[details][it][kitchenTitle]',
                'Titolo sezione cucina (IT)',
                (string) ($details['it']['kitchenTitle'] ?? '')
            );
            echo mhs_rentals_field(
                'mhs[details][en][kitchenTitle]',
                'Titolo sezione cucina (EN)',
                (string) ($details['en']['kitchenTitle'] ?? '')
            );
            echo '</div>';
        }

        echo '</div></details>';
    }
    echo '</div>';
    echo '</div></details>';

    /* ---------- 5. Nei Dintorni ---------- */
    $global_places = mhs_rentals_global_places();
    $selected_global = $raw_meta('_mhs_global_places');
    $selected_global = is_array($selected_global) ? array_map('sanitize_key', $selected_global) : [];
    $rental_lat = (float) $meta('_mhs_lat');
    $rental_lng = (float) $meta('_mhs_lng');
    $categories = mhs_rentals_place_categories();

    $places = mhs_rentals_places((string) $meta('_mhs_places'));
    echo '<details class="mhs-panel" id="mhs-places">';
    echo '<summary><span class="mhs-panel-title">Nei Dintorni</span><span class="mhs-panel-hint"><span class="mhs-count" data-mhs-place-count>' . (count($places) + count($selected_global)) . '</span> luoghi (' . count($selected_global) . ' condivisi, ' . count($places) . ' specifici)</span></summary>';
    echo '<div class="mhs-panel-body">';

    $rental_zone_terms = wp_get_object_terms($post->ID, 'zone', ['fields' => 'slugs']);
    $rental_zone = (is_array($rental_zone_terms) && $rental_zone_terms) ? (string) $rental_zone_terms[0] : (string) $meta('_mhs_zone');

    echo '<div class="mhs-gp-picker">';
    echo '<input type="hidden" name="mhs[global_places_set]" value="1">';
    echo '<div class="mhs-gp-picker__head">';
    echo '<strong>Nei Dintorni condivisi</strong>';
    echo '<span class="mhs-gp-picker__summary" data-mhs-gp-summary>' . count($selected_global) . ' selezionati</span>';
    if ($global_places) {
        echo '<input type="search" class="mhs-gp-picker__search" data-mhs-gp-search placeholder="Filtra luogo...">';
        echo '<button type="button" class="button button-small" data-mhs-gp-all>Seleziona tutti</button>';
        echo '<button type="button" class="button button-small" data-mhs-gp-none>Deseleziona tutti</button>';
    }
    if (current_user_can('manage_options')) {
        echo '<a class="mhs-gp-picker__edit-link" href="' . esc_url(admin_url('edit.php?post_type=rental&page=mdeangelis-nearby-places')) . '" target="_blank">Modifica elenco &rarr;</a>';
    }
    echo '</div>';
    if ($global_places) {
        $gp_zones = mhs_rentals_place_zones();
        $gp_by_zone = [];
        foreach ($gp_zones as $z_slug => $z_label) {
            $gp_by_zone[$z_slug] = [];
        }
        foreach ($global_places as $gp) {
            $z = (string) ($gp['zone'] ?? '');
            if (!isset($gp_by_zone[$z])) {
                $z = '';
            }
            $gp_by_zone[$z][] = $gp;
        }

        foreach ($gp_zones as $z_slug => $z_label) {
            if (empty($gp_by_zone[$z_slug])) {
                continue;
            }
            $gp_cats = $categories;
            $gp_cats[''] = 'Altro';
            $by_cat = [];
            foreach ($gp_cats as $c_key => $c_label) {
                $by_cat[$c_key] = [];
            }
            $zone_selected = 0;
            foreach ($gp_by_zone[$z_slug] as $gp) {
                $c = (string) ($gp['cat'] ?? '');
                $by_cat[isset($by_cat[$c]) ? $c : ''][] = $gp;
                if (in_array($gp['id'], $selected_global, true)) {
                    $zone_selected++;
                }
            }

            $is_open = ($z_slug === $rental_zone || $zone_selected > 0);
            echo '<details class="mhs-gp-picker__zone"' . ($is_open ? ' open' : '') . ' data-mhs-gp-zone>';
            echo '<summary class="mhs-gp-picker__zone-head">';
            echo '<span class="mhs-gp-picker__zone-title">' . esc_html($z_label) . '</span>';
            echo '<span class="mhs-gp-picker__zone-count" data-mhs-gp-zone-count>' . $zone_selected . ' / ' . count($gp_by_zone[$z_slug]) . '</span>';
            echo '<span class="mhs-gp-picker__zone-actions">';
            echo '<button type="button" class="button-link" data-mhs-gp-zone-all>Tutti</button> · ';
            echo '<button type="button" class="button-link" data-mhs-gp-zone-none>Nessuno</button>';
            echo '</span>';
            echo '</summary>';
            echo '<div class="mhs-gp-picker__zone-body">';
            foreach ($gp_cats as $c_key => $c_label) {
                if (empty($by_cat[$c_key])) {
                    continue;
                }
                echo '<div class="mhs-gp-picker__cat">';
                echo '<span class="mhs-gp-picker__cat-label">' . esc_html($c_label) . '</span>';
                echo '<div class="mhs-gp-picker__list">';
                foreach ($by_cat[$c_key] as $gp) {
                    $checked = in_array($gp['id'], $selected_global, true);
                    $dist_label = '';
                    if ((int) $gp['m'] > 0) {
                        $dist_label = (int) $gp['m'] . ' m';
                    } elseif ($rental_lat !== 0.0 && $rental_lng !== 0.0 && (float) $gp['lat'] !== 0.0 && (float) $gp['lng'] !== 0.0) {
                        $dist_label = '~' . mhs_rentals_distance_m($rental_lat, $rental_lng, (float) $gp['lat'], (float) $gp['lng']) . ' m';
                    }
                    echo '<label class="mhs-gp-chip" data-mhs-gp-item data-name="' . esc_attr(mb_strtolower((string) $gp['name'])) . '">';
                    echo '<input type="checkbox" name="mhs[global_places][]" value="' . esc_attr((string) $gp['id']) . '"' . checked($checked, true, false) . '>';
                    echo '<span class="mhs-gp-chip__name">' . esc_html((string) $gp['name']) . '</span>';
                    if ($dist_label !== '') {
                        echo '<span class="mhs-gp-chip__dist">' . esc_html($dist_label) . '</span>';
                    }
                    echo '</label>';
                }
                echo '</div></div>';
            }
            echo '</div></details>';
        }
    } else {
        if (current_user_can('manage_options')) {
            echo '<p class="description">Nessun luogo condiviso ancora creato. <a href="' . esc_url(admin_url('edit.php?post_type=rental&page=mdeangelis-nearby-places')) . '">Aggiungi luoghi in Alloggi &rarr; Nei Dintorni</a>.</p>';
        } else {
            echo '<p class="description">Nessun luogo condiviso ancora creato.</p>';
        }
    }
    echo '</div>';

    echo '<details class="mhs-subpanel"><summary>Luoghi specifici di questo alloggio <span class="mhs-count">' . count($places) . '</span></summary><div class="mhs-subpanel-body">';
    echo '<input type="hidden" name="mhs[places_set]" value="1">';
    echo '<p class="description">Eventuali luoghi validi solo per questo alloggio (in aggiunta a quelli condivisi sopra).</p>';
    echo '<div class="mhs-places" id="mhs-places-rows">';

    foreach ($places as $place) {
        echo mhs_rentals_place_row($place);
    }

    echo mhs_rentals_place_row(array(), true);
    echo '</div>';
    echo '<p><button type="button" class="button button-small" data-mhs-place-add>+ Aggiungi luogo specifico</button></p>';
    echo '</div></details>';

    echo '</div></details>';
    echo '</div>';
}

/* -------------------------------------------------------------------------
 * Save
 * ---------------------------------------------------------------------- */

/**
 * Save the metabox.
 *
 * @param int $post_id Post being saved.
 */
function mhs_rentals_save_editor(int $post_id): void
{
    if (!isset($_POST['mhs_rentals_editor_nonce'])) {
        return;
    }

    $nonce = sanitize_text_field(wp_unslash((string) $_POST['mhs_rentals_editor_nonce']));

    if (!wp_verify_nonce($nonce, 'mhs_rentals_editor')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    /** @var array<string, mixed> $raw */
    $raw = isset($_POST['mhs']) && is_array($_POST['mhs']) ? wp_unslash($_POST['mhs']) : [];

    $text = static function ($value): string {
        return is_scalar($value) ? sanitize_text_field((string) $value) : '';
    };

    /* ---------- scalars ---------- */
    $scalars = [
        'name_en' => '_mhs_name_en',
        'name_it' => '_mhs_name_it',
        'town_en' => '_mhs_town_en',
        'town_it' => '_mhs_town_it',
        'description_en' => '_mhs_description_en',
        'description_it' => '_mhs_description_it',
        'ix_desc_it' => '_mhs_ix_desc_it',
        'external_id' => '_mhs_external_id',
        'order_ix' => '_mhs_order_ix',
        'kind' => '_mhs_kind',
        'guests' => '_mhs_guests',
        'beds' => '_mhs_beds',
        'bedrooms' => '_mhs_bedrooms',
        'bathrooms' => '_mhs_bathrooms',
        'area' => '_mhs_area',
        'nightly_from' => '_mhs_nightly_from',
        'address' => '_mhs_address',
        'maps_url' => '_mhs_maps_url',
        'lat' => '_mhs_lat',
        'lng' => '_mhs_lng',
        'reg' => '_mhs_reg',
        'cin' => '_mhs_cin',
        'ota_direct' => '_mhs_ota_direct',
        'ota_booking' => '_mhs_ota_booking',
        'ota_airbnb' => '_mhs_ota_airbnb',
    ];

    foreach ($scalars as $input => $key) {
        if (!array_key_exists($input, $raw)) {
            continue;
        }

        $value = mhs_rentals_sanitize_meta($raw[$input], $key);

        if ($value === '' || $value === 0 || $value === 0.0 || $value === []) {
            delete_post_meta($post_id, $key);
            continue;
        }

        update_post_meta($post_id, $key, $value);
    }

    $maps_url = (string) get_post_meta($post_id, '_mhs_maps_url', true);
    $cur_lat = (float) get_post_meta($post_id, '_mhs_lat', true);
    $cur_lng = (float) get_post_meta($post_id, '_mhs_lng', true);
    if ($maps_url !== '' && ($cur_lat === 0.0 || $cur_lng === 0.0)) {
        $parsed = mhs_rentals_parse_maps_url($maps_url, true);
        if ($parsed !== null) {
            update_post_meta($post_id, '_mhs_lat', $parsed['lat']);
            update_post_meta($post_id, '_mhs_lng', $parsed['lng']);
        }
    }

    if (!empty($raw['global_places_set'])) {
        $gp_in = isset($raw['global_places']) && is_array($raw['global_places'])
            ? array_values(array_unique(array_filter(array_map('sanitize_key', $raw['global_places']))))
            : [];
        if ($gp_in) {
            update_post_meta($post_id, '_mhs_global_places', $gp_in);
        } else {
            delete_post_meta($post_id, '_mhs_global_places');
        }
    }

    /* ---------- zone ---------- */
    $zone = isset($raw['zone']) ? sanitize_key((string) $raw['zone']) : '';

    if ($zone !== '' && get_term_by('slug', $zone, 'zone') instanceof WP_Term) {
        wp_set_object_terms($post_id, [$zone], 'zone', false);
        update_post_meta($post_id, '_mhs_zone', $zone);
    }

    /* ---------- photos ---------- */
    $pairs = isset($raw['photos']) && is_array($raw['photos']) ? $raw['photos'] : [];
    $photo_ids = [];
    $photo_indices = [];
    $pending = [];

    // First pass: keep the existing pairs and remember where the new photos sit.
    foreach ($pairs as $pair) {
        if (!preg_match('/^(\d+):(-?\d+)$/', (string) $pair, $matches)) {
            continue;
        }

        $attachment_id = absint($matches[1]);

        if ($attachment_id <= 0 || get_post_type($attachment_id) !== 'attachment') {
            continue;
        }

        if (in_array($attachment_id, $photo_ids, true)) {
            continue;
        }

        $index = (int) $matches[2];

        if ($index < 0) {
            $photo_ids[] = $attachment_id;
            $photo_indices[] = -1;
            $pending[] = count($photo_indices) - 1;
            continue;
        }

        if (in_array($index, $photo_indices, true)) {
            continue;
        }

        $photo_ids[] = $attachment_id;
        $photo_indices[] = $index;
    }

    // Second pass: new photos take the next free source index, so the bundle
    // URLs of the existing photos never change.
    if ($pending) {
        $next = $photo_indices ? max($photo_indices) + 1 : 0;

        foreach ($pending as $position) {
            while (in_array($next, $photo_indices, true)) {
                $next++;
            }

            $photo_indices[$position] = $next;
            $next++;
        }
    }

    if (!empty($raw['photos_set'])) {
        if ($photo_ids) {
            update_post_meta($post_id, '_mhs_photos', $photo_ids);
            update_post_meta($post_id, '_mhs_photo_indices', $photo_indices);
            update_post_meta($post_id, '_mhs_cover', (int) $photo_indices[0]);
            update_post_meta($post_id, '_mhs_photo_count', max(count($photo_ids), (int) get_post_meta($post_id, '_mhs_photo_count', true)));

            // Photos picked from the library join the media group of this rental.
            // A photo that already belongs to another rental keeps its folder.
            foreach ($photo_ids as $attachment_id) {
                $existing = wp_get_object_terms((int) $attachment_id, 'media_rental', ['fields' => 'ids']);

                if (is_wp_error($existing) || !$existing) {
                    mhs_rentals_assign_media((int) $attachment_id, $post_id);
                }
            }
        } else {
            delete_post_meta($post_id, '_mhs_photos');
            delete_post_meta($post_id, '_mhs_photo_indices');
        }
    }

    /* ---------- amenities (details JSON) ---------- */
    foreach (['it', 'en'] as $lang) {
        if (empty($raw['details_set'])) {
            // The tab was not part of the request: keep the stored JSON.
            continue;
        }

        $key = '_mhs_details_' . $lang;
        $details = mhs_rentals_decode_details((string) get_post_meta($post_id, $key, true));
        $incoming = isset($raw['details'][$lang]) && is_array($raw['details'][$lang]) ? $raw['details'][$lang] : [];

        $details['kitchenTitle'] = $text($incoming['kitchenTitle'] ?? '');

        foreach (array_keys(mhs_rentals_detail_groups()) as $group) {
            // The editor posts one textarea per group: one amenity per line.
            $items = $incoming[$group] ?? [];

            if (is_string($items)) {
                $items = preg_split('/\r\n|\r|\n/', $items);
            }

            $items = is_array($items) ? $items : [];
            $clean = [];

            foreach ($items as $item) {
                $item = trim($text($item));

                if ($item !== '') {
                    $clean[] = $item;
                }
            }

            // A pasted list often repeats a line: keep the first occurrence.
            $details[$group] = array_values(array_unique($clean));
        }

        $details['schedules'] = [
            'in' => $text($incoming['schedules']['in'] ?? ''),
            'out' => $text($incoming['schedules']['out'] ?? ''),
        ];

        $rooms = [];
        $room_names = isset($incoming['bedroomsDetail']['room']) && is_array($incoming['bedroomsDetail']['room'])
            ? $incoming['bedroomsDetail']['room']
            : [];
        $room_beds = isset($incoming['bedroomsDetail']['beds']) && is_array($incoming['bedroomsDetail']['beds'])
            ? $incoming['bedroomsDetail']['beds']
            : [];

        foreach ($room_names as $i => $room_name) {
            $room_name = $text($room_name);
            $beds = array_filter(array_map('trim', explode(',', (string) ($room_beds[$i] ?? ''))));

            if ($room_name === '' && !$beds) {
                continue;
            }

            $rooms[] = [
                'room' => $room_name,
                'beds' => array_values(array_map('strval', $beds)),
            ];
        }

        $details['bedroomsDetail'] = $rooms;
        $details['kindLabel'] = $text($incoming['kindLabel'] ?? $raw['kind_label_' . $lang] ?? '');

        update_post_meta($post_id, $key, mhs_rentals_encode_details($details));
    }

    /* ---------- rates ---------- */
    $rate_rows = [];
    $rates_in = isset($raw['rates']) && is_array($raw['rates']) ? $raw['rates'] : [];
    $rate_count = isset($rates_in['from']) && is_array($rates_in['from']) ? count($rates_in['from']) : 0;

    for ($i = 0; $i < $rate_count; $i++) {
        $rate_rows[] = [
            'from' => (string) ($rates_in['from'][$i] ?? ''),
            'to' => (string) ($rates_in['to'][$i] ?? ''),
            'weekly' => (int) ($rates_in['weekly'][$i] ?? 0),
            'fromPrice' => (int) ($rates_in['fromPrice'][$i] ?? 0) === 1,
        ];
    }

    $rates = mhs_rentals_sanitize_rates($rate_rows);

    if (!empty($raw['rates_set'])) {
        if ($rates) {
            update_post_meta($post_id, '_mhs_rates', $rates);
        } else {
            delete_post_meta($post_id, '_mhs_rates');
        }
    }

    /* ---------- availability ---------- */
    $availability_rows = [];
    $availability_in = isset($raw['availability']) && is_array($raw['availability']) ? $raw['availability'] : [];
    $availability_count = isset($availability_in['from']) && is_array($availability_in['from'])
        ? count($availability_in['from'])
        : 0;

    for ($i = 0; $i < $availability_count; $i++) {
        $availability_rows[] = [
            (string) ($availability_in['from'][$i] ?? ''),
            (string) ($availability_in['to'][$i] ?? ''),
        ];
    }

    $availability = mhs_rentals_sanitize_availability($availability_rows);

    if (!empty($raw['availability_set'])) {
        if ($availability) {
            update_post_meta($post_id, '_mhs_availability', $availability);
        } else {
            delete_post_meta($post_id, '_mhs_availability');
        }
    }

    /* ---------- nearby places ---------- */
    if (!empty($raw['places_set'])) {
        $places_in = isset($raw['places']) && is_array($raw['places']) ? $raw['places'] : array();
        $place_count = isset($places_in['cat']) && is_array($places_in['cat']) ? count($places_in['cat']) : 0;
        $categories = mhs_rentals_place_categories();
        $places = array();

        for ($i = 0; $i < $place_count; $i++) {
            $cat = sanitize_key((string) ($places_in['cat'][$i] ?? ''));
            $kind = $text($places_in['kind'][$i] ?? '');
            $name_it = $text($places_in['name_it'][$i] ?? '');
            $name_en = $text($places_in['name_en'][$i] ?? '');
            $note_it = $text($places_in['note_it'][$i] ?? '');
            $note_en = $text($places_in['note_en'][$i] ?? '');

            if ('' === $name_it && '' === $name_en) {
                continue;
            }

            $places[] = array(
                'cat' => isset($categories[$cat]) ? $cat : '',
                'kind' => $kind,
                'kindEn' => $text($places_in['kind_en'][$i] ?? $kind),
                'name' => $name_it,
                'nameEn' => '' !== $name_en ? $name_en : $name_it,
                'm' => max(0, (int) ($places_in['m'][$i] ?? 0)),
                'note' => $note_it,
                'noteEn' => '' !== $note_en ? $note_en : $note_it,
                'url' => esc_url_raw((string) ($places_in['url'][$i] ?? ''), ['http', 'https']),
            );
        }

        if ($places) {
            update_post_meta($post_id, '_mhs_places', mhs_rentals_encode_details($places));
        } else {
            delete_post_meta($post_id, '_mhs_places');
        }
    }

    /* ---------- post title follows the English name ---------- */
    $name_en = (string) get_post_meta($post_id, '_mhs_name_en', true);

    if ($name_en !== '' && $name_en !== get_the_title($post_id) && !wp_is_post_revision($post_id)) {
        static $syncing = false;

        if (!$syncing) {
            $syncing = true;
            wp_update_post([
                'ID' => $post_id,
                'post_title' => $name_en,
            ]);
            $syncing = false;
        }
    }
}
add_action('save_post_rental', 'mhs_rentals_save_editor');

// The REST payload (rest.php) clears its transient on the same action, so the
// list and the rental page show an edit immediately.