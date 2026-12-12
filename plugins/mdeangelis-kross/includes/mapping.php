<?php
/**
 * Link between a rental on this site and a property in Kross.
 *
 * The engine was imported with the old property names, so the slugs do not
 * follow the ones the theme uses. The link is one post meta per rental
 * (`_mhs_kross`), editable in the rental editor; the map below only seeds the
 * homes that were already matched, so a new rental still works with no code
 * change once the field is filled.
 *
 * @package MHS_Kross
 */

defined('ABSPATH') || exit;

/**
 * Meta key that holds the engine property slug.
 */
function mhs_kross_meta_key(): string
{
    return '_mhs_kross';
}

/**
 * Homes matched by hand when the field was introduced.
 *
 * @return array<string,string> Theme slug => engine slug.
 */
function mhs_kross_fallback_map(): array
{
    return (array) apply_filters(
        'mhs_kross_fallback_map',
        array(
            'my-home-sorrento' => 'my-home-sorrento',
            'sasa' => 'sasa-lilla-sorrento',
            'sasa-blu' => 'sasa-blu-sorrento',
            'sofi-suite-amalfi' => 'amalfi-sofi',
            'sofi-suite-positano' => 'positano-sofi',
            'sofi-suite-ravello' => 'ravello',
            'mariarosaria-suite-positano' => 'positano-maria-rosaria',
            'esters-home' => 'ester-s-home-sorrento',
            'terrazzino-villa-preziosa' => 'il-terrazzino-di-villa-preziosa',
            'veranda-villa-preziosa' => 'la-veranda-di-villa-preziosa',
        )
    );
}

/**
 * Engine property of a rental, or an empty string when it is not linked.
 *
 * @param int $post_id Rental post ID.
 */
function mhs_kross_slug(int $post_id): string
{
    if ($post_id <= 0) {
        return '';
    }

    $slug = (string) get_post_meta($post_id, mhs_kross_meta_key(), true);

    if ('' !== $slug) {
        return sanitize_title($slug);
    }

    $map = mhs_kross_fallback_map();
    $post_name = (string) get_post_field('post_name', $post_id);

    return (string) ($map[$post_name] ?? '');
}

/**
 * Engine properties, read from the engine sitemap.
 *
 * The sitemap lists one URL per property, which is also its slug. Cached for
 * half a day: the list changes when a home is added in Kross, not hourly.
 *
 * @return array<int,string>
 */
function mhs_kross_properties(): array
{
    $cached = get_transient('mhs_kross_properties');

    if (is_array($cached)) {
        return $cached;
    }

    $slugs = array();
    $xml = mhs_kross_get(mhs_kross_engine() . '/sitemap.xml');

    if ('' !== $xml && preg_match_all('/<loc>([^<]+)<\/loc>/', $xml, $rows)) {
        foreach ($rows[1] as $url) {
            $path = trim((string) wp_parse_url($url, PHP_URL_PATH), '/');

            // The sitemap also lists the home and the legal pages.
            if ('' === $path || str_contains($path, '/')) {
                continue;
            }

            $slugs[] = $path;
        }
    }

    $slugs = array_values(array_unique($slugs));

    set_transient('mhs_kross_properties', $slugs, 12 * HOUR_IN_SECONDS);

    return $slugs;
}

/**
 * Words that say nothing about which home it is.
 *
 * @return array<int,string>
 */
function mhs_kross_stop_words(): array
{
    return array('la', 'il', 'lo', 'le', 'gli', 'di', 'del', 'della', 'dei', 'degli', 'delle',
        'e', 'a', 'da', 'in', 'su', 'per', 'con', 'the', 'of', 'and', 'suite', 'resort', 'sorrento');
}

/**
 * Significant words of a string.
 *
 * @param string $text Raw text.
 * @return array<int,string>
 */
function mhs_kross_words(string $text): array
{
    $text = remove_accents(mb_strtolower($text));
    $text = (string) preg_replace('/[^a-z0-9]+/', ' ', $text);
    $out = array();

    foreach (explode(' ', $text) as $word) {
        if (strlen($word) < 2 || in_array($word, mhs_kross_stop_words(), true)) {
            continue;
        }

        $out[] = $word;
    }

    return array_values(array_unique($out));
}

/**
 * Engine properties that look like this rental, best first.
 *
 * A hint for the editor, never applied on its own: names on the two sides were
 * written years apart, so the person looking at the home decides.
 *
 * @param int $post_id Rental post ID.
 * @return array<int,array{slug:string,score:int}>
 */
function mhs_kross_suggestions(int $post_id): array
{
    $title = (string) get_the_title($post_id);
    $words = mhs_kross_words($title);

    if (!$words) {
        return array();
    }

    $out = array();

    foreach (mhs_kross_properties() as $slug) {
        $parts = explode('-', $slug);
        $clean = array();

        foreach ($parts as $part) {
            if (in_array($part, mhs_kross_stop_words(), true) || strlen($part) < 2) {
                continue;
            }
            $clean[] = $part;
        }

        if (!$clean) {
            continue;
        }

        $hit = count(array_intersect($clean, $words));
        $score = (int) round($hit / count($clean) * 100);

        if ($hit > 0) {
            $out[] = array('slug' => $slug, 'score' => $score);
        }
    }

    usort(
        $out,
        static function (array $a, array $b): int {
            return $b['score'] <=> $a['score'] ?: strcmp($a['slug'], $b['slug']);
        }
    );

    return array_slice($out, 0, 3);
}

/**
 * Fill the fields that were empty before the plugin existed.
 *
 * Two values used to live only in code or not at all: which engine property a
 * home is (the built-in list) and the "Book direct" link (built from the engine
 * on the fly). Writing them once means the rental editor shows the real value
 * in both boxes instead of an empty field, and a person can still override
 * either one by hand afterwards.
 */
function mhs_kross_seed(): void
{
    if ('done' === get_option('mhs_kross_seeded')) {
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

    foreach ($rentals as $post_id) {
        $slug = mhs_kross_slug((int) $post_id);

        if ('' === $slug) {
            continue;
        }

        if ('' === (string) get_post_meta((int) $post_id, mhs_kross_meta_key(), true)) {
            update_post_meta((int) $post_id, mhs_kross_meta_key(), $slug);
        }

        if ('' === (string) get_post_meta((int) $post_id, '_mhs_ota_direct', true)) {
            update_post_meta((int) $post_id, '_mhs_ota_direct', mhs_kross_property_url($slug));
        }
    }

    update_option('mhs_kross_seeded', 'done');
}
add_action('init', 'mhs_kross_seed', 20);

/**
 * Register the meta so it has one sanitizer and one capability.
 */
function mhs_kross_register_meta(): void
{
    register_post_meta(
        'rental',
        mhs_kross_meta_key(),
        array(
            'type' => 'string',
            'single' => true,
            'show_in_rest' => false,
            'sanitize_callback' => 'sanitize_title',
            'auth_callback' => static function (): bool {
                return current_user_can('edit_posts');
            },
        )
    );
}
add_action('init', 'mhs_kross_register_meta');

/**
 * Warm the property list when the plugin is activated.
 */
function mhs_kross_activate(): void
{
    delete_transient('mhs_kross_properties');
    mhs_kross_properties();

    delete_option('mhs_kross_seeded');
    mhs_kross_seed();
}