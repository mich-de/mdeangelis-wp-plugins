<?php
/**
 * Bundle importer: admin page under Settings plus a reusable service class.
 *
 * Expected bundle layout (usually wp-content/uploads/mhs-bundle):
 *
 *   content.json
 *   media/<external_id>/<index>-800.webp
 *
 * content.json:
 *   {
 *     "listings": [ ...entries shaped like site-mockup/_src/data/listings.json... ],
 *     "pages": [ {"slug","title_en","content_en","title_it","content_it","parent"} ],
 *     "posts": [ {"slug","title_en","content_en","date","title_it","content_it"} ]
 *   }
 *
 * Behaviour:
 * - listings are upserted by `_mhs_external_id`, pages and posts by slug;
 * - English copy goes to post_title/post_content, Italian copy to `_mhs_i18n`;
 * - up to N images per listing are sideloaded into the media library, alt text
 *   included; already imported images are skipped, so a run can be repeated or
 *   resumed after a timeout without duplicating attachments;
 * - dry run reports what would happen and writes nothing.
 */

defined('ABSPATH') || exit;

/**
 * Resolve a bundle path: absolute paths are used as-is, relative paths are
 * resolved against the WordPress root (so "wp-content/uploads/mhs-bundle" works).
 *
 * @param string $raw User supplied path.
 * @return string Normalized absolute path, '' when it does not exist.
 */
function mhs_rentals_bundle_path(string $raw): string
{
    $raw = trim($raw);

    if ($raw === '') {
        return '';
    }

    $is_absolute = (bool) preg_match('#^(?:[A-Za-z]:[\\\\/]|/|\\\\\\\\)#', $raw);
    $candidate = $is_absolute ? $raw : ABSPATH . ltrim(str_replace('\\', '/', $raw), '/');
    $real = realpath($candidate);

    if ($real === false || !is_dir($real)) {
        return '';
    }

    $normalized = untrailingslashit(wp_normalize_path($real));

    if (!defined('WP_CLI') || !WP_CLI) {
        $allowed_roots = [];
        $uploads = wp_upload_dir(null, false);

        if (!empty($uploads['basedir'])) {
            $allowed_roots[] = (string) $uploads['basedir'];
        }
        if (defined('WP_CONTENT_DIR')) {
            $allowed_roots[] = (string) WP_CONTENT_DIR;
        }

        $abspath_real = realpath(ABSPATH);
        $abspath_norm = $abspath_real !== false ? untrailingslashit(wp_normalize_path($abspath_real)) : '';

        $in_allowed = false;
        foreach ($allowed_roots as $root) {
            $root_real = realpath($root);
            if ($root_real === false) {
                continue;
            }
            $root_norm = untrailingslashit(wp_normalize_path($root_real));
            if ($abspath_norm !== '' && $root_norm !== $abspath_norm && !str_starts_with($root_norm, $abspath_norm . '/')) {
                continue;
            }
            if ($normalized === $root_norm || str_starts_with($normalized, $root_norm . '/')) {
                $in_allowed = true;
                break;
            }
        }

        if (!$in_allowed) {
            return '';
        }
    }

    return $normalized;
}

/**
 * Find a rental post by external id, including drafts and trashed entries.
 *
 * @param string $external_id Booking.com style id.
 */
function mhs_rentals_find_rental_by_external_id(string $external_id): int
{
    if ($external_id === '') {
        return 0;
    }

    $query = new WP_Query([
        'post_type' => 'rental',
        'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'meta_key' => '_mhs_external_id',
        'meta_value' => $external_id,
    ]);

    return $query->posts ? (int) $query->posts[0] : 0;
}

/**
 * Write every listing meta value from one listings.json entry.
 *
 * @param int                  $post_id    Rental post ID.
 * @param array<string, mixed> $row        Source entry.
 * @param int[]                $photo_ids  Imported attachment IDs.
 * @param string               $legacy_base Base URL for the legacy photo pattern.
 * @param array<int, array{0: string, 1: string}> $availability Occupied nights.
 */
function mhs_rentals_apply_listing_meta(int $post_id, array $row, array $photo_ids, string $legacy_base, array $availability = []): void
{
    $text = static fn ($value): string => is_scalar($value) ? (string) $value : '';
    $number = static fn ($value): int => is_numeric($value) ? (int) $value : 0;
    $decimal = static fn ($value): float => is_numeric($value) ? (float) $value : 0.0;

    // Never assume the bundle is perfectly shaped.
    $name = isset($row['name']) && is_array($row['name']) ? $row['name'] : [];
    $town = isset($row['town']) && is_array($row['town']) ? $row['town'] : [];
    $en = isset($row['en']) && is_array($row['en']) ? $row['en'] : [];
    $it = isset($row['it']) && is_array($row['it']) ? $row['it'] : [];
    $ota = isset($row['ota']) && is_array($row['ota']) ? $row['ota'] : [];

    $meta = [
        '_mhs_external_id' => $text($row['id'] ?? ''),
        '_mhs_zone' => sanitize_key((string) ($row['zone'] ?? '')),
        '_mhs_cover' => $number($row['cover'] ?? 0),
        '_mhs_order_ix' => $number($row['ix_order'] ?? 999),
        '_mhs_photo_count' => $number($row['photos'] ?? count($photo_ids)),
        '_mhs_kind' => sanitize_key((string) ($row['kind'] ?? '')),
        '_mhs_guests' => $number($row['guests'] ?? 0),
        '_mhs_beds' => $number($row['beds'] ?? 0),
        '_mhs_bedrooms' => $number($row['bedrooms'] ?? 0),
        '_mhs_bathrooms' => $number($row['bathrooms'] ?? 0),
        '_mhs_area' => $number($row['area'] ?? 0),
        '_mhs_nightly_from' => $number($row['nightlyFrom'] ?? 0),
        '_mhs_address' => $text($row['address'] ?? ''),
        '_mhs_lat' => $decimal($row['lat'] ?? 0),
        '_mhs_lng' => $decimal($row['lng'] ?? 0),
        '_mhs_reg' => $text($row['reg'] ?? ''),
        '_mhs_cin' => $text($row['cin'] ?? ''),
        '_mhs_places' => mhs_rentals_encode_details(isset($row['places']) && is_array($row['places']) ? $row['places'] : []),
        '_mhs_places_source' => sanitize_key((string) ($row['places_source'] ?? '')),
        '_mhs_name_en' => $text($name['en'] ?? ''),
        '_mhs_name_it' => $text($name['it'] ?? ''),
        '_mhs_town_en' => $text($town['en'] ?? ''),
        '_mhs_town_it' => $text($town['it'] ?? ''),
        '_mhs_description_en' => $text($en['description'] ?? ''),
        '_mhs_description_it' => $text($it['description'] ?? ''),
        '_mhs_photos' => array_values(array_filter(array_map('intval', $photo_ids))),
        '_mhs_ota_direct' => esc_url_raw($text($ota['direct'] ?? ''), ['http', 'https']),
        '_mhs_ota_booking' => esc_url_raw($text($ota['booking'] ?? ''), ['http', 'https']),
        '_mhs_ota_airbnb' => esc_url_raw($text($ota['airbnb'] ?? ''), ['http', 'https']),
        '_mhs_rates' => mhs_rentals_sanitize_rates(isset($row['rates']) && is_array($row['rates']) ? $row['rates'] : []),
        '_mhs_availability' => mhs_rentals_sanitize_availability($availability),
        '_mhs_ix_amen' => mhs_rentals_sanitize_meta(isset($row['ix_amen']) && is_array($row['ix_amen']) ? $row['ix_amen'] : [], '_mhs_ix_amen'),
        '_mhs_ix_desc_it' => $text($row['ix_desc_it'] ?? ''),
        '_mhs_photos_legacy_base' => $legacy_base,
    ];

    // Details blobs: everything except the description, which has its own meta.
    $details_en = $en;
    $details_it = $it;
    unset($details_en['description'], $details_it['description']);

    $meta['_mhs_details_en'] = mhs_rentals_encode_details($details_en);
    $meta['_mhs_details_it'] = mhs_rentals_encode_details($details_it);

    $meta['_mhs_i18n'] = [
        'en' => [
            'title' => $text($name['en'] ?? ''),
            'content' => $text($en['description'] ?? ''),
            'excerpt' => wp_trim_words($text($en['description'] ?? ''), 40),
        ],
        'it' => [
            'title' => $text($name['it'] ?? ''),
            'content' => $text($it['description'] ?? ''),
            'excerpt' => wp_trim_words($text($it['description'] ?? ''), 40),
        ],
    ];

    foreach ($meta as $key => $value) {
        update_post_meta($post_id, $key, $value);
    }
}

/**
 * Import service. One instance per run.
 */
final class MHS_Rentals_Importer
{
    private string $bundle = '';
    private bool $dry_run = false;
    private int $max_photos = 0;

    /** @var array<string, array<string, int>> */
    private array $counts = [
        'listings' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
        'zones' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
        'pages' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
        'posts' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
        'images' => ['imported' => 0, 'skipped' => 0],
        'reviews' => ['imported' => 0, 'skipped' => 0],
    ];

    /** @var string[] */
    private array $errors = [];

    /** @var array<string, array<int, array{0: string, 1: string}>> */
    private array $availability = [];

    /**
     * Run the import.
     *
     * @param array{bundle?: string, dry_run?: bool, max_photos?: int} $options Options.
     * @return array{counts: array<string, array<string, int>>, errors: string[], dry_run: bool, bundle: string}
     *
     * @throws RuntimeException When the bundle or content.json is missing.
     */
    public function run(array $options = []): array
    {
        $this->bundle = mhs_rentals_bundle_path((string) ($options['bundle'] ?? ''));
        $this->dry_run = !empty($options['dry_run']);
        $this->max_photos = max(0, (int) ($options['max_photos'] ?? 0));

        if ($this->bundle === '') {
            throw new RuntimeException(__('The bundle directory does not exist.', 'mhs-rentals'));
        }

        $manifest_file = $this->bundle . '/content.json';

        if (!is_readable($manifest_file)) {
            throw new RuntimeException(sprintf(
                /* translators: %s: expected file path. */
                __('content.json not found in the bundle (%s).', 'mhs-rentals'),
                $manifest_file
            ));
        }

        $raw = file_get_contents($manifest_file);
        $manifest = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($manifest)) {
            throw new RuntimeException(__('content.json is not valid JSON.', 'mhs-rentals'));
        }

        // Zone terms may have been removed since activation; the seed is idempotent.
        if (!$this->dry_run && function_exists('mhs_rentals_register_zones')) {
            mhs_rentals_register_zones();
        }

        $this->import_zones(isset($manifest['zones']) && is_array($manifest['zones']) ? $manifest['zones'] : []);
        $this->import_reviews(isset($manifest['reviews']) && is_array($manifest['reviews']) ? $manifest['reviews'] : []);

        $calendars = isset($manifest['availability']['listings']) && is_array($manifest['availability']['listings'])
            ? $manifest['availability']['listings']
            : [];
        $this->availability = $calendars;

        foreach (['listings', 'pages', 'posts'] as $section) {
            $items = isset($manifest[$section]) && is_array($manifest[$section]) ? $manifest[$section] : [];

            foreach ($items as $index => $row) {
                if (!is_array($row)) {
                    $this->errors[] = sprintf('%s[%s]: not an object', $section, (string) $index);
                    continue;
                }

                $outcome = match ($section) {
                    'listings' => $this->import_listing($row, (int) $index),
                    'pages' => $this->import_page($row),
                    default => $this->import_post($row),
                };

                $this->counts[$section][$outcome]++;
            }
        }

        // New pages and posts bring new permalinks: rebuild the rewrite table once.
        if (!$this->dry_run) {
            flush_rewrite_rules(false);
        }

        return [
            'counts' => $this->counts,
            'errors' => $this->errors,
            'dry_run' => $this->dry_run,
            'bundle' => $this->bundle,
        ];
    }

    /**
     * Upsert one rental and its photos.
     *
     * @param array<string, mixed> $row Source entry.
     * @param int                  $order Position inside content.json.
     * @return string 'created' | 'updated' | 'skipped'
     */
    private function import_listing(array $row, int $order): string
    {
        $name = isset($row['name']) && is_array($row['name']) ? $row['name'] : [];
        $en = isset($row['en']) && is_array($row['en']) ? $row['en'] : [];

        $external_id = isset($row['id']) && is_scalar($row['id']) ? (string) $row['id'] : '';
        $title = isset($name['en']) && is_scalar($name['en']) ? (string) $name['en'] : '';
        $description_en = isset($en['description']) && is_scalar($en['description']) ? (string) $en['description'] : '';
        $slug = sanitize_title(isset($row['slug']) && is_scalar($row['slug']) ? (string) $row['slug'] : $title);

        if ($external_id === '' || $slug === '') {
            $this->errors[] = sprintf('listing%s: missing id or slug', $order ? ' ' . $order : '');

            return 'skipped';
        }

        $existing_id = mhs_rentals_find_rental_by_external_id($external_id);
        $outcome = $existing_id > 0 ? 'updated' : 'created';

        if ($this->dry_run) {
            return $outcome;
        }

        $postarr = [
            'post_type' => 'rental',
            'post_status' => 'publish',
            'post_title' => $title !== '' ? $title : $slug,
            'post_name' => $slug,
            'post_content' => $description_en,
            'post_excerpt' => wp_trim_words($description_en, 40),
            'menu_order' => $order,
        ];

        if ($existing_id > 0) {
            $postarr['ID'] = $existing_id;
            $post_id = wp_update_post($postarr, true);
        } else {
            $zone_slug = sanitize_key((string) ($row['zone'] ?? ''));
            if ($zone_slug !== '' && get_term_by('slug', $zone_slug, 'zone') instanceof WP_Term) {
                $postarr['tax_input'] = ['zone' => [$zone_slug]];
            }
            $post_id = wp_insert_post($postarr, true);
        }

        if (is_wp_error($post_id) || !$post_id) {
            $this->errors[] = sprintf(
                'listing %s: %s',
                $external_id,
                is_wp_error($post_id) ? $post_id->get_error_message() : 'insert failed'
            );

            return 'skipped';
        }

        $post_id = (int) $post_id;

        $zone = sanitize_key((string) ($row['zone'] ?? ''));

        if ($zone !== '' && get_term_by('slug', $zone, 'zone') instanceof WP_Term) {
            wp_set_object_terms($post_id, [$zone], 'zone', false);
        }

        $photo_ids = $this->import_photos($post_id, $row);
        $legacy_base = $this->legacy_photo_base($external_id);
        $availability = isset($this->availability[$external_id]) && is_array($this->availability[$external_id])
            ? $this->availability[$external_id]
            : [];

        mhs_rentals_apply_listing_meta($post_id, $row, $photo_ids, $legacy_base, $availability);

        // Drop the cached REST payload so the next request rebuilds it.
        if (function_exists('mhs_rentals_flush_cache')) {
            mhs_rentals_flush_cache();
        }

        return $outcome;
    }

    /**
     * Import (or reuse) up to max_photos images for a listing.
     *
     * Imported indices are remembered in `_mhs_imported_photos` (index => attachment
     * ID) and every attachment carries `_mhs_import_key` = "<external_id>:<index>",
     * so an interrupted run resumes without duplicates.
     *
     * @param int                  $post_id Rental post ID.
     * @param array<string, mixed> $row     Source entry.
     * @return int[] Attachment IDs in photo order.
     */
    private function import_photos(int $post_id, array $row): array
    {
        $name = isset($row['name']) && is_array($row['name']) ? $row['name'] : [];

        $external_id = isset($row['id']) && is_scalar($row['id']) ? (string) $row['id'] : '';
        $title = isset($name['en']) && is_scalar($name['en']) ? (string) $name['en'] : $external_id;
        $dir = $this->bundle . '/media/' . $external_id;

        $known = get_post_meta($post_id, '_mhs_imported_photos', true);
        $known = is_array($known) ? $known : [];

        $ids = [];
        $indices = [];

        // No media folder this time (for example a re-run without the images):
        // keep whatever was imported before instead of wiping the gallery.
        if (!is_dir($dir)) {
            foreach ($known as $index => $attachment_id) {
                if ((int) $attachment_id > 0) {
                    $ids[(int) $index] = (int) $attachment_id;
                }
            }

            ksort($ids);

            $kept = array_keys($ids);
            update_post_meta($post_id, '_mhs_photo_indices', $kept);

            return array_values($ids);
        }

        foreach ($this->photo_order($dir) as $index) {
            $file = $dir . '/' . $index . '-800.webp';

            if (!is_readable($file)) {
                continue;
            }

            $attachment_id = isset($known[$index]) ? (int) $known[$index] : 0;

            if ($attachment_id <= 0) {
                $attachment_id = $this->find_attachment($external_id . ':' . $index);
            }

            // The database can outlive the uploads folder (a restart without a
            // persistent uploads mount, a copied database). A record without
            // its file is an orphan: drop it and import the photo again.
            if ($attachment_id > 0 && !$this->attachment_has_file($attachment_id)) {
                wp_delete_attachment($attachment_id, true);
                $attachment_id = 0;
            }

            if ($attachment_id > 0) {
                $known[$index] = $attachment_id;
                $ids[] = $attachment_id;
                $indices[] = $index;
                $this->counts['images']['skipped']++;
                continue;
            }

            if ($this->dry_run) {
                $this->counts['images']['imported']++;
                continue;
            }

            $attachment_id = $this->sideload($file, $post_id, $title, $index);

            if ($attachment_id > 0) {
                $known[$index] = $attachment_id;
                $ids[] = $attachment_id;
                $indices[] = $index;
                update_post_meta($attachment_id, '_mhs_import_key', $external_id . ':' . $index);
                $this->counts['images']['imported']++;
            }
        }

        if ($this->dry_run) {
            return $ids;
        }

        update_post_meta($post_id, '_mhs_imported_photos', $known);
        update_post_meta($post_id, '_mhs_photos', array_values($ids));
        update_post_meta($post_id, '_mhs_photo_indices', array_values($indices));

        // Keep the media group of the rental complete: reused attachments are
        // assigned too, so an interrupted import repairs itself on the next run.
        foreach ($ids as $attachment_id) {
            mhs_rentals_assign_media((int) $attachment_id, $post_id);
        }

        if ($ids && !has_post_thumbnail($post_id)) {
            set_post_thumbnail($post_id, $ids[0]);
        }

        return $ids;
    }

    /**
     * Source photo indices to import, cover first.
     *
     * The bundle writes `index.json` (original indices, cover first) next to the
     * images; bundles without it fall back to 0..max_photos-1.
     *
     * @param string $dir Listing media directory.
     * @return int[]
     */
    private function photo_order(string $dir): array
    {
        $manifest = $dir . '/index.json';

        if (is_readable($manifest)) {
            $raw = file_get_contents($manifest);
            $list = is_string($raw) ? json_decode($raw, true) : null;

            if (is_array($list)) {
                $list = mhs_rentals_sanitize_index_list($list);

                return $this->max_photos > 0 ? array_slice($list, 0, $this->max_photos) : $list;
            }
        }

        $files = glob($dir . '/*-800.webp') ?: [];
        $indices = [];

        foreach ($files as $file) {
            $name = basename($file, '-800.webp');

            if (ctype_digit($name)) {
                $indices[] = (int) $name;
            }
        }

        sort($indices);

        return $this->max_photos > 0 ? array_slice($indices, 0, $this->max_photos) : $indices;
    }

    /**
     * Look up an attachment previously imported with the same key.
     *
     * @param string $key "<external_id>:<index>".
     */
    private function find_attachment(string $key): int
    {        $query = new WP_Query([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_key' => '_mhs_import_key',
            'meta_value' => $key,
        ]);

        return $query->posts ? (int) $query->posts[0] : 0;
    }

    /**
     * Whether an attachment still has its file on disk.
     *
     * @param int $attachment_id Attachment id.
     */
    private function attachment_has_file(int $attachment_id): bool
    {
        $file = get_attached_file($attachment_id, true);

        return is_string($file) && '' !== $file && is_readable($file);
    }

    /**
     * Copy a bundle file into a temp path and hand it to media_handle_sideload().
     *
     * @param string $file    Source file.
     * @param int    $post_id Parent post.
     * @param string $title   Listing name, used for the filename and alt text.
     * @param int    $index   Photo index.
     */
    private function sideload(string $file, int $post_id, string $title, int $index): int
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = wp_tempnam(basename($file));

        if (!$tmp || !@copy($file, $tmp)) {
            $this->errors[] = sprintf('photo %s: cannot stage the file', $file);

            return 0;
        }

        $name = sanitize_title($title) . '-' . $index . '.webp';

        $attachment_id = media_handle_sideload(
            ['name' => $name, 'tmp_name' => $tmp],
            $post_id,
            $title . ' - photo ' . ($index + 1)
        );

        if (is_wp_error($attachment_id)) {
            @unlink($tmp);
            $this->errors[] = sprintf('photo %s: %s', $file, $attachment_id->get_error_message());

            return 0;
        }

        update_post_meta((int) $attachment_id, '_wp_attachment_image_alt', $title);
        update_post_meta((int) $attachment_id, '_mhs_source_index', $index);

        return (int) $attachment_id;
    }

    /**
     * Base URL for the legacy "<base><index>-800.webp" pattern: the bundle media
     * folder when it lives inside uploads, the plugin `img/` folder otherwise.
     *
     * @param string $external_id Listing id.
     */
    private function legacy_photo_base(string $external_id): string
    {
        $uploads = wp_upload_dir(null, false);
        $base_dir = trailingslashit(wp_normalize_path((string) ($uploads['basedir'] ?? '')));
        $bundle = trailingslashit(wp_normalize_path($this->bundle));

        if ($base_dir !== '/' && str_starts_with($bundle, $base_dir)) {
            $relative = ltrim(substr($bundle, strlen($base_dir)), '/');

            return trailingslashit((string) ($uploads['baseurl'] ?? '')) . $relative . 'media/' . $external_id . '/';
        }

        return MHS_RENTALS_URL . 'img/' . $external_id . '/';
    }

    /**
     * Import the zone photos and keep the term meta in sync.
     *
     * The bundle ships one 800px JPEG/WebP per zone under media/zones/. Each
     * becomes a media library attachment, and the term meta `image` points at
     * it; the theme falls back to the legacy static tree when it is missing.
     *
     * @param array<int|string, mixed> $zones Bundle zone entries.
     */
    private function import_zones(array $zones): void
    {
        foreach ($zones as $zone) {
            if (!is_array($zone)) {
                continue;
            }

            $slug = sanitize_title((string) ($zone['slug'] ?? ''));
            $term = $slug !== '' ? get_term_by('slug', $slug, 'zone') : null;

            if (!$term instanceof WP_Term) {
                $this->counts['zones']['skipped']++;
                continue;
            }

            $name = isset($zone['name']) && is_array($zone['name'])
                ? (string) ($zone['name']['en'] ?? $slug)
                : $slug;

            $name_it = isset($zone['name']) && is_array($zone['name']) && isset($zone['name']['it'])
                ? (string) $zone['name']['it']
                : '';

            $outcome = (int) get_term_meta($term->term_id, 'image', true) > 0 ? 'updated' : 'created';

            if ($this->dry_run) {
                $this->counts['zones'][$outcome]++;
                continue;
            }

            $file = $this->bundle . '/media/zones/' . $slug . '-800.webp';

            if (is_readable($file)) {
                $attachment_id = $this->find_attachment('zone:' . $slug);

                // Same as the listing photos: a record without its file is an orphan.
                if ($attachment_id > 0 && !$this->attachment_has_file($attachment_id)) {
                    wp_delete_attachment($attachment_id, true);
                    $attachment_id = 0;
                }

                if ($attachment_id <= 0) {
                    $attachment_id = $this->sideload($file, 0, $name . ' zone', 0);
                }

                if ($attachment_id > 0) {
                    update_post_meta($attachment_id, '_mhs_import_key', 'zone:' . $slug);
                    update_term_meta($term->term_id, 'image', $attachment_id);
                } else {
                    $this->errors[] = sprintf('zone %s: photo not imported', $slug);
                }
            }

            update_term_meta($term->term_id, 'ground', sanitize_key((string) ($zone['ground'] ?? 'blue')));
            if ($name_it !== '') {
                update_term_meta($term->term_id, 'name_it', $name_it);
            }
            $this->counts['zones'][$outcome]++;
        }
    }

    /**
     * Public review totals and cards for the home band and the JSON-LD.
     *
     * They are page furniture (one option), not editorial content: the static
     * build regenerated them from reviews.json on every build.
     *
     * @param array<string, mixed> $reviews Bundle reviews entry.
     */
    private function import_reviews(array $reviews): void
    {
        if (!$reviews) {
            $this->counts['reviews']['skipped']++;
            return;
        }

        if ($this->dry_run) {
            $this->counts['reviews']['imported']++;
            return;
        }

        update_option('mhs_reviews', $reviews, false);
        $this->counts['reviews']['imported']++;
    }

    /**
     * Upsert a page at a slash separated path, creating the Italian tree.
     *
     * @param array<string, mixed> $row Source entry.
     * @return string 'created' | 'updated' | 'skipped'
     */
    private function import_page(array $row): string
    {
        $slug = trim((string) ($row['slug'] ?? ''), '/');

        if ($slug === '') {
            $this->errors[] = 'page: missing slug';

            return 'skipped';
        }

        $en = $this->upsert_page(
            $slug,
            [
                'title' => (string) ($row['title_en'] ?? ''),
                'content' => (string) ($row['content_en'] ?? ''),
                'excerpt' => (string) ($row['excerpt_en'] ?? ''),
            ],
            $row
        );

        if ($en['id'] <= 0) {
            return 'skipped';
        }

        // The Italian counterpart is a real page under /it/, so the normal
        // page hierarchy serves it and nothing has to be translated at runtime.
        $it_path = trim((string) ($row['slug_it'] ?? ''), '/');
        $it_id = 0;

        if ($it_path !== '' && $it_path !== $slug) {
            $it = $this->upsert_page(
                $it_path,
                [
                    'title' => (string) ($row['title_it'] ?? ''),
                    'content' => (string) ($row['content_it'] ?? ''),
                    'excerpt' => (string) ($row['excerpt_it'] ?? ''),
                ],
                $row
            );

            $it_id = $it['id'];
        }

        if ($it_id > 0) {
            update_post_meta($en['id'], '_mhs_translation', $it_id);
            update_post_meta($it_id, '_mhs_translation', $en['id']);
        }

        return $en['outcome'] === 'created' ? 'created' : 'updated';
    }

    /**
     * Create or update a page at a slash separated path, creating ancestors.
     *
     * "it/chi-siamo" becomes a page with slug chi-siamo whose parent is the
     * page "it", which is how the Italian tree keeps the /it/ URLs.
     *
     * @param string               $path Path such as "about-us" or "it/chi-siamo".
     * @param array{title: string, content: string, excerpt: string} $data Text.
     * @param array<string, mixed> $row  Source entry (template, layout, ground).
     * @return array{id: int, outcome: string}
     */
    private function upsert_page(string $path, array $data, array $row): array
    {
        $segments = array_values(array_filter(explode('/', $path), static fn ($part): bool => $part !== ''));

        if (!$segments) {
            return ['id' => 0, 'outcome' => 'skipped'];
        }

        $parent = 0;
        $walked = [];
        $last = count($segments) - 1;

        for ($i = 0; $i < $last; $i++) {
            $walked[] = $segments[$i];
            $ancestor_path = implode('/', $walked);
            $ancestor = get_page_by_path($ancestor_path, OBJECT, 'page');

            if ($ancestor instanceof WP_Post) {
                $parent = (int) $ancestor->ID;
                continue;
            }

            $created = wp_insert_post([
                'post_type' => 'page',
                'post_status' => 'publish',
                'post_title' => $segments[$i] === 'it' ? 'Italiano' : ucfirst(str_replace('-', ' ', $segments[$i])),
                'post_name' => $segments[$i],
                'post_parent' => $parent,
            ], true);

            if (is_wp_error($created) || !$created) {
                $this->errors[] = sprintf('page %s: cannot create the parent %s', $path, $ancestor_path);

                return ['id' => 0, 'outcome' => 'skipped'];
            }

            $parent = (int) $created;
        }

        $leaf = $segments[$last];
        $existing = get_page_by_path($path, OBJECT, 'page');
        $outcome = $existing instanceof WP_Post ? 'updated' : 'created';

        $postarr = [
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => $data['title'] !== '' ? $data['title'] : $leaf,
            'post_name' => $leaf,
            'post_content' => $this->normalize_content($data['content'], $path),
            'post_excerpt' => $data['excerpt'],
            'post_parent' => $parent,
        ];

        if ($existing instanceof WP_Post) {
            $postarr['ID'] = $existing->ID;
            $post_id = wp_update_post($postarr, true);
        } else {
            $post_id = wp_insert_post($postarr, true);
        }

        if (is_wp_error($post_id) || !$post_id) {
            $this->errors[] = sprintf('page %s: %s', $path, is_wp_error($post_id) ? $post_id->get_error_message() : 'insert failed');

            return ['id' => 0, 'outcome' => 'skipped'];
        }

        $post_id = (int) $post_id;
        $template = isset($row['template']) && is_scalar($row['template'])
            ? sanitize_text_field((string) $row['template'])
            : '';

        if ($template !== '') {
            $allowed_templates = array_keys(wp_get_theme()->get_page_templates(get_post($post_id), 'page'));
            $allowed_templates[] = 'default';
            if (validate_file($template) === 0 && in_array($template, $allowed_templates, true)) {
                update_post_meta($post_id, '_wp_page_template', $template);
            } else {
                delete_post_meta($post_id, '_wp_page_template');
            }
        } else {
            delete_post_meta($post_id, '_wp_page_template');
        }

        update_post_meta($post_id, '_mhs_layout', sanitize_key((string) ($row['layout'] ?? 'default')));
        update_post_meta($post_id, '_mhs_ground', sanitize_key((string) ($row['ground'] ?? 'light')));
        update_post_meta($post_id, '_mhs_source', 'bundle');
        return ['id' => $post_id, 'outcome' => $outcome];
    }

    /**
     * Rewrite the static site's relative links to WordPress permalinks.
     *
     * The bundle content comes from the generated static pages, where links
     * point at files: "../../it/affitti/index.html". On WordPress those paths
     * 404, because the same page lives at /it/affitti/. Resolve every relative
     * href/src against the path of the page being imported and drop the
     * index.html suffix.
     *
     * @param string $html Page or post content.
     * @param string $path Slash separated path of the post, e.g. "it/offerte".
     */
    private function normalize_content(string $html, string $path): string
    {
        // Media first: the photo swap has to see the relative path, and the
        // absolute media URL it returns is then left alone by the link pass.
        return $this->normalize_links($this->normalize_media($html), $path);
    }

    /**
     * Resolve relative href/src values, dropping the index.html suffix.
     *
     * @param string $html Page or post content.
     * @param string $path Slash separated path of the post.
     */
    private function normalize_links(string $html, string $path): string
    {
        if ($html === '') {
            return $html;
        }

        return (string) preg_replace_callback(
            '/\b(href|src)="([^"]*)"/i',
            function (array $matches) use ($path): string {
                return $matches[1] . '="' . $this->static_to_wp_url($matches[2], $path) . '"';
            },
            $html
        );
    }

    /**
     * Point the legacy photo paths at the imported attachments.
     *
     * The static pages link photos as /assets/img/<id>/<index>-800.webp, a tree
     * the theme does not ship (photos live in the media library). When the same
     * rental has already been imported, swap in its attachment.
     *
     * @param string $html Page or post content.
     */
    private function normalize_media(string $html): string
    {
        if ($html === '' || !str_contains($html, '/assets/img/')) {
            return $html;
        }

        return (string) preg_replace_callback(
            '~(?:(?:\.\./)*|/)assets/img/([A-Za-z0-9_-]+)/(\d+)-\d+\.webp~',
            function (array $matches): string {
                $attachment = $this->listing_attachment((string) $matches[1], (int) $matches[2]);

                if ($attachment <= 0) {
                    return $matches[0];
                }

                $src = wp_get_attachment_image_src($attachment, 'mhs-card');

                return $src ? (string) $src[0] : $matches[0];
            },
            $html
        );
    }

    /**
     * Attachment id of one photo of a rental, by external id and index.
     *
     * @param string $external_id Bookings id of the static site.
     * @param int    $index       Photo index.
     */
    private function listing_attachment(string $external_id, int $index): int
    {
        $query = new WP_Query([
            'post_type' => 'rental',
            'post_status' => 'any',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_key' => '_mhs_external_id',
            'meta_value' => $external_id,
        ]);

        if (!$query->posts) {
            return 0;
        }

        $known = get_post_meta((int) $query->posts[0], '_mhs_imported_photos', true);

        return is_array($known) && isset($known[$index]) ? (int) $known[$index] : 0;
    }

    /**
     * Resolve one URL against the path of the page being imported.
     *
     * @param string $url  Value of the href/src attribute.
     * @param string $path Slash separated path of the post.
     */
    private function static_to_wp_url(string $url, string $path): string
    {
        // Fragments, protocol relative and absolute URLs, mailto:, tel: and
        // paths that are already site absolute stay untouched.
        if (
            $url === ''
            || '#' === $url[0]
            || str_starts_with($url, '//')
            || str_starts_with($url, '/')
            || preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url)
        ) {
            return $url;
        }

        $suffix = '';
        $cut = strcspn($url, '?#');

        if ($cut < strlen($url)) {
            $suffix = substr($url, $cut);
            $url = substr($url, 0, $cut);
        }

        $parts = array_values(array_filter(
            explode('/', trim($path, '/')),
            static fn ($part): bool => $part !== ''
        ));

        foreach (explode('/', $url) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        // A directory ending in index.html is a page: /it/affitti/index.html
        // becomes /it/affitti/.
        if ($parts && end($parts) === 'index.html') {
            array_pop($parts);
            return home_url('/' . implode('/', $parts) . '/') . $suffix;
        }

        return home_url('/' . implode('/', $parts)) . $suffix;
    }

    /**
     * Upsert a blog post by slug.
     *
     * @param array<string, mixed> $row Source entry.
     * @return string 'created' | 'updated' | 'skipped'
     */
    private function import_post(array $row): string
    {
        $slug = sanitize_title((string) ($row['slug'] ?? ''));

        if ($slug === '') {
            $this->errors[] = 'post: missing slug';

            return 'skipped';
        }

        $existing = get_page_by_path($slug, OBJECT, 'post');
        $outcome = $existing instanceof WP_Post ? 'updated' : 'created';

        if ($this->dry_run) {
            return $outcome;
        }

        $date = isset($row['date']) && is_scalar($row['date']) ? trim((string) $row['date']) : '';
        $timestamp = $date !== '' ? strtotime($date) : false;

        $postarr = [
            'post_type' => 'post',
            'post_status' => 'publish',
            'post_title' => (string) ($row['title_en'] ?? $slug),
            'post_name' => $slug,
            'post_content' => $this->normalize_content((string) ($row['content_en'] ?? ''), 'blog/' . $slug),
        ];

        if ($timestamp !== false) {
            $postarr['post_date'] = gmdate('Y-m-d H:i:s', $timestamp);
        }

        if ($existing instanceof WP_Post) {
            $postarr['ID'] = $existing->ID;
            $post_id = wp_update_post($postarr, true);
        } else {
            $post_id = wp_insert_post($postarr, true);
        }

        if (is_wp_error($post_id) || !$post_id) {
            $this->errors[] = sprintf('post %s: %s', $slug, is_wp_error($post_id) ? $post_id->get_error_message() : 'insert failed');

            return 'skipped';
        }

        $slug_it = sanitize_title((string) ($row['slug_it'] ?? ''));

        update_post_meta((int) $post_id, '_mhs_i18n', [
            'it' => [
                'title' => (string) ($row['title_it'] ?? ''),
                'content' => $this->normalize_content((string) ($row['content_it'] ?? ''), 'it/blog/' . ($slug_it !== '' ? $slug_it : $slug)),
                'excerpt' => (string) ($row['excerpt_it'] ?? ''),
            ],
        ]);

        update_post_meta((int) $post_id, '_mhs_source', 'bundle');

        if ($slug_it !== '') {
            update_post_meta((int) $post_id, '_mhs_slug_it', $slug_it);
        } else {
            delete_post_meta((int) $post_id, '_mhs_slug_it');
        }

        $lang_only = sanitize_key((string) ($row['lang_only'] ?? ''));

        if ($lang_only !== '') {
            update_post_meta((int) $post_id, '_mhs_lang_only', $lang_only);
        } else {
            delete_post_meta((int) $post_id, '_mhs_lang_only');
        }

        return $outcome;
    }
}

/* -------------------------------------------------------------------------
 * Admin page: Settings → My Home importer
 * ---------------------------------------------------------------------- */

/**
 * Redirect legacy ?page=mhs-rentals to ?page=mdeangelis-rentals.
 */
function mhs_rentals_importer_legacy_redirect(): void
{
    if (!is_admin() || !current_user_can('manage_options')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $page = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
    if ('mhs-rentals' === $page) {
        wp_safe_redirect(admin_url('admin.php?page=mdeangelis-rentals'));
        exit;
    }
}
add_action('admin_init', 'mhs_rentals_importer_legacy_redirect', 1);

/**
 * Register the settings page.
 */
function mhs_rentals_importer_menu(): void
{
    add_menu_page(
        __('My Home importer', 'mhs-rentals'),
        __('My Home importer', 'mhs-rentals'),
        'manage_options',
        'mdeangelis-rentals',
        'mhs_rentals_importer_page',
        'dashicons-database-import',
        64
    );
}
add_action('admin_menu', 'mhs_rentals_importer_menu');

/**
 * Render the importer form and, on POST, the run summary.
 */
function mhs_rentals_importer_page(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You are not allowed to import content.', 'mhs-rentals'));
    }

    $bundle = 'wp-content/uploads/mhs-bundle';
    $max_photos = 0;
    $dry_run = false;
    $summary = null;
    $error = '';

    if (isset($_POST['mhs_rentals_import'])) {
        check_admin_referer('mhs_rentals_import', 'mhs_rentals_import_nonce');

        $bundle = isset($_POST['mhs_bundle']) ? sanitize_text_field(wp_unslash((string) $_POST['mhs_bundle'])) : $bundle;
        $max_photos = isset($_POST['mhs_max_photos']) ? absint(wp_unslash((string) $_POST['mhs_max_photos'])) : $max_photos;
        $dry_run = !empty($_POST['mhs_dry_run']);

        try {
            $summary = (new MHS_Rentals_Importer())->run([
                'bundle' => $bundle,
                'dry_run' => $dry_run,
                'max_photos' => $max_photos,
            ]);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }

    ?>
    <div class="wrap">
        <h1><?php esc_html_e('My Home importer', 'mhs-rentals'); ?></h1>
        <p><?php esc_html_e('Reads content.json plus the media folder of a bundle and upserts rentals, pages and posts. Running it twice is safe.', 'mhs-rentals'); ?></p>

        <?php if ($error !== '') : ?>
            <div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div>
        <?php endif; ?>

        <form method="post" action="">
            <?php wp_nonce_field('mhs_rentals_import', 'mhs_rentals_import_nonce'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="mhs-bundle"><?php esc_html_e('Bundle directory', 'mhs-rentals'); ?></label></th>
                    <td>
                        <input class="regular-text code" type="text" id="mhs-bundle" name="mhs_bundle" value="<?php echo esc_attr($bundle); ?>">
                        <p class="description"><?php esc_html_e('Absolute path, or a path relative to the WordPress root.', 'mhs-rentals'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mhs-max-photos"><?php esc_html_e('Max photos per listing', 'mhs-rentals'); ?></label></th>
                    <td>
                        <input type="number" min="0" max="200" step="1" id="mhs-max-photos" name="mhs_max_photos" value="<?php echo esc_attr((string) $max_photos); ?>">
                        <p class="description"><?php esc_html_e('0 imports every photo in the bundle.', 'mhs-rentals'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Dry run', 'mhs-rentals'); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="mhs_dry_run" value="1" <?php checked($dry_run); ?>>
                            <?php esc_html_e('Report what would change without writing anything.', 'mhs-rentals'); ?>
                        </label>
                    </td>
                </tr>
            </table>
            <p class="submit">
                <button type="submit" class="button button-primary" name="mhs_rentals_import" value="1">
                    <?php esc_html_e('Run import', 'mhs-rentals'); ?>
                </button>
            </p>
        </form>

        <?php if (is_array($summary)) : ?>
            <?php mhs_rentals_render_import_summary($summary); ?>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Print the run summary table.
 *
 * @param array{counts: array<string, array<string, int>>, errors: string[], dry_run: bool, bundle: string} $summary Result.
 */
function mhs_rentals_render_import_summary(array $summary): void
{
    $sections = [
        'listings' => __('Rentals', 'mhs-rentals'),
        'zones' => __('Zones', 'mhs-rentals'),
        'pages' => __('Pages', 'mhs-rentals'),
        'posts' => __('Posts', 'mhs-rentals'),
        'images' => __('Images', 'mhs-rentals'),
        'reviews' => __('Reviews', 'mhs-rentals'),
    ];

    $columns = [
        'created' => __('Created', 'mhs-rentals'),
        'updated' => __('Updated', 'mhs-rentals'),
        'skipped' => __('Skipped', 'mhs-rentals'),
        'imported' => __('Imported', 'mhs-rentals'),
    ];

    echo '<h2>' . esc_html__('Import summary', 'mhs-rentals') . '</h2>';

    if (!empty($summary['dry_run'])) {
        echo '<div class="notice notice-warning inline"><p>'
            . esc_html__('Dry run: nothing was written. Counts show what would happen.', 'mhs-rentals')
            . '</p></div>';
    }

    echo '<p><code>' . esc_html((string) $summary['bundle']) . '</code></p>';
    echo '<table class="widefat striped" style="max-width:720px"><thead><tr>';
    echo '<th scope="col">' . esc_html__('Content', 'mhs-rentals') . '</th>';

    foreach ($columns as $label) {
        echo '<th scope="col">' . esc_html($label) . '</th>';
    }

    echo '</tr></thead><tbody>';

    foreach ($summary['counts'] as $section => $counts) {
        echo '<tr><th scope="row">' . esc_html($sections[$section] ?? $section) . '</th>';

        foreach ($columns as $key => $label) {
            echo '<td>' . (isset($counts[$key]) ? esc_html((string) (int) $counts[$key]) : '&mdash;') . '</td>';
        }

        echo '</tr>';
    }

    echo '</tbody></table>';

    if (!empty($summary['errors'])) {
        echo '<h3>' . esc_html__('Errors', 'mhs-rentals') . '</h3><ul class="ul-disc">';

        foreach ($summary['errors'] as $error) {
            echo '<li>' . esc_html((string) $error) . '</li>';
        }

        echo '</ul>';
    }

    if (empty($summary['dry_run'])) {
        echo '<p class="description">' . esc_html__('The cached REST payload was cleared.', 'mhs-rentals') . '</p>';
    }
}