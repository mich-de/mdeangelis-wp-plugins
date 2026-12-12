<?php
/**
 * Native Gutenberg bilingual (EN + IT) editor for Articoli (post), 100% compatible with sorrento-modern/inc/i18n.php.
 *
 * Uses a private, non-public Gutenberg shadow post type (`mhs_post_it`) linked 1:1 to each English `post`:
 * - Clicking "Modifica IT" (or the IT badge / sidebar button) opens the real WordPress Gutenberg Block Editor
 *   with full List View, Outline, Headings, Paragraphs, Lists, Details FAQ blocks, and Revisions.
 * - Saving in Gutenberg automatically syncs title, content, excerpt, slug IT, and solo-IT flag into the
 *   parent post's `_mhs_i18n['it']`, `_mhs_slug_it`, and `_mhs_lang_only` metadata.
 * - Stored as `private` + `public => false` so it never creates public duplicate URLs or unauthenticated REST leaks.
 *
 * @package MHS_Rentals
 * @author  mdeangelis <mic.deangelis@gmail.com>
 * @link    https://mdeangelis.me
 */

defined('ABSPATH') || exit;

/**
 * Register the private Gutenberg-enabled shadow CPT for Italian article versions.
 */
function mdeangelis_register_post_it_cpt(): void
{
    register_post_type(
        'mhs_post_it',
        array(
            'labels' => array(
                'name' => __('Articoli (Italiano)', 'mhs-rentals'),
                'singular_name' => __('Articolo (Italiano)', 'mhs-rentals'),
                'edit_item' => __('Modifica articolo (Italiano)', 'mhs-rentals'),
                'item_updated' => __('Versione Italiana salvata e pubblicata su /it/blog/.', 'mhs-rentals'),
                'item_published' => __('Versione Italiana salvata e pubblicata su /it/blog/.', 'mhs-rentals'),
            ),
            'public' => false,
            'publicly_queryable' => false,
            'exclude_from_search' => true,
            'show_ui' => true,
            'show_in_menu' => false,
            'show_in_nav_menus' => false,
            'show_in_admin_bar' => false,
            'show_in_rest' => true,
            'rest_base' => 'mhs-post-it',
            'capability_type' => 'post',
            'map_meta_cap' => true,
            'hierarchical' => false,
            'rewrite' => false,
            'query_var' => false,
            'supports' => array('title', 'editor', 'excerpt', 'thumbnail', 'revisions'),
        )
    );
}
add_action('init', 'mdeangelis_register_post_it_cpt', 8);

/**
 * Block unauthenticated access to the shadow CPT REST endpoints as defense-in-depth.
 *
 * @param WP_Error|bool|null $result Current authentication result.
 * @return WP_Error|bool|null
 */
function mdeangelis_post_it_rest_guard($result)
{
    if (!empty($result)) {
        return $result;
    }

    $uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
    if (false !== strpos($uri, '/wp/v2/mhs-post-it') && !current_user_can('edit_posts')) {
        return new WP_Error('rest_forbidden', __('Accesso riservato agli editor.', 'mhs-rentals'), array('status' => 403));
    }

    return $result;
}
add_filter('rest_authentication_errors', 'mdeangelis_post_it_rest_guard', 20);

/**
 * Action URL that prepares/syncs the Italian Gutenberg post and opens it directly in Gutenberg.
 *
 * @param int $en_post_id Parent English post ID.
 * @return string
 */
function mdeangelis_post_it_editor_url(int $en_post_id): string
{
    return wp_nonce_url(
        add_query_arg(
            array(
                'action' => 'mdeangelis_open_post_it',
                'post' => $en_post_id,
            ),
            admin_url('admin-post.php')
        ),
        'mdeangelis_open_it_' . $en_post_id
    );
}

/**
 * Compute a stable hash of the Italian i18n payload to detect external imports/updates.
 *
 * @param array<string,string> $it Italian fields array.
 * @return string
 */
function mdeangelis_post_it_hash(array $it): string
{
    return substr(
        hash(
            'sha256',
            (string) ($it['title'] ?? '') . "\n" . (string) ($it['content'] ?? '') . "\n" . (string) ($it['excerpt'] ?? '')
        ),
        0,
        16
    );
}

/**
 * Ensure a linked private `mhs_post_it` Gutenberg post exists for an English `post`,
 * syncing from `_mhs_i18n['it']` when newly created or updated externally (e.g. XML import).
 *
 * @param int $en_post_id Parent English post ID.
 * @return int Shadow Italian post ID, or 0 on failure.
 */
function mdeangelis_ensure_post_it(int $en_post_id): int
{
    $en_post = get_post($en_post_id);
    if (!$en_post instanceof WP_Post || 'post' !== $en_post->post_type) {
        return 0;
    }

    $i18n = get_post_meta($en_post_id, '_mhs_i18n', true);
    $it = (is_array($i18n) && isset($i18n['it']) && is_array($i18n['it'])) ? $i18n['it'] : array();
    $title_it = (string) ($it['title'] ?? '');
    $excerpt_it = (string) ($it['excerpt'] ?? '');
    $content_it = (string) ($it['content'] ?? '');
    $blocks_it = '' !== trim($content_it) ? mdeangelis_upgrade_content_blocks($content_it) : '';
    $meta_hash = mdeangelis_post_it_hash($it);

    $it_post_id = (int) get_post_meta($en_post_id, '_mhs_it_post_id', true);
    $it_post = $it_post_id > 0 ? get_post($it_post_id) : null;

    // Also keep the Italian shadow post clean when opened.
    if ($it_post instanceof WP_Post && 'mhs_post_it' === $it_post->post_type && 'trash' !== $it_post->post_status) {
        $synced_hash = (string) get_post_meta($it_post_id, '_mhs_i18n_hash', true);
        // Only overwrite the shadow post if _mhs_i18n was updated outside Gutenberg (e.g. XML import).
        if ('' !== $meta_hash && $synced_hash !== $meta_hash && '' !== trim($content_it)) {
            $GLOBALS['mdeangelis_syncing_it'] = true;
            kses_remove_filters();
            wp_update_post(
                wp_slash(
                    array(
                        'ID' => $it_post_id,
                        'post_title' => $title_it,
                        'post_content' => $blocks_it,
                        'post_excerpt' => $excerpt_it,
                        'post_status' => 'private',
                    )
                )
            );
            kses_init_filters();
            update_post_meta($it_post_id, '_mhs_i18n_hash', $meta_hash);
            $GLOBALS['mdeangelis_syncing_it'] = false;
        } elseif ('' !== trim((string) $it_post->post_content)) {
            $converted = mdeangelis_upgrade_content_blocks((string) $it_post->post_content);
            if ($converted !== (string) $it_post->post_content) {
                $GLOBALS['mdeangelis_syncing_it'] = true;
                kses_remove_filters();
                wp_update_post(
                    wp_slash(
                        array(
                            'ID' => $it_post_id,
                            'post_content' => $converted,
                        )
                    )
                );
                kses_init_filters();
                $GLOBALS['mdeangelis_syncing_it'] = false;
            }
        }
        // Keep thumbnail synced from parent EN post when opening the Italian editor.
        $en_thumb = (int) get_post_thumbnail_id($en_post_id);
        $it_thumb = (int) get_post_thumbnail_id($it_post_id);
        if ($en_thumb !== $it_thumb) {
            if ($en_thumb > 0) {
                set_post_thumbnail($it_post_id, $en_thumb);
            } else {
                delete_post_thumbnail($it_post_id);
            }
        }
        return $it_post_id;
    }

    $GLOBALS['mdeangelis_syncing_it'] = true;
    kses_remove_filters();
    $new_id = wp_insert_post(
        wp_slash(
            array(
                'post_type' => 'mhs_post_it',
                'post_status' => 'private',
                'post_title' => '' !== $title_it ? $title_it : (string) $en_post->post_title . ' (IT)',
                'post_content' => $blocks_it,
                'post_excerpt' => $excerpt_it,
                'post_author' => (int) $en_post->post_author > 0 ? (int) $en_post->post_author : get_current_user_id(),
            )
        ),
        true
    );
    kses_init_filters();
    $GLOBALS['mdeangelis_syncing_it'] = false;

    if (is_wp_error($new_id) || (int) $new_id <= 0) {
        return 0;
    }

    $it_post_id = (int) $new_id;
    update_post_meta($en_post_id, '_mhs_it_post_id', $it_post_id);
    update_post_meta($it_post_id, '_mhs_en_post_id', $en_post_id);
    update_post_meta($it_post_id, '_mhs_i18n_hash', $meta_hash);

    $en_thumb = (int) get_post_thumbnail_id($en_post_id);
    if ($en_thumb > 0) {
        set_post_thumbnail($it_post_id, $en_thumb);
    }

    return $it_post_id;
}

/**
 * Handler: open the native Gutenberg editor for the Italian version of an article.
 */
function mdeangelis_handle_open_post_it(): void
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately below.
    $en_id = isset($_GET['post']) ? absint(wp_unslash((string) $_GET['post'])) : 0;
    check_admin_referer('mdeangelis_open_it_' . $en_id);

    if ($en_id <= 0 || 'post' !== get_post_type($en_id) || !current_user_can('edit_post', $en_id)) {
        wp_die(esc_html__('Permessi insufficienti per modificare questo articolo.', 'mhs-rentals'), 403);
    }

    $it_id = mdeangelis_ensure_post_it($en_id);
    if ($it_id <= 0) {
        wp_die(esc_html__('Impossibile preparare l’editor Gutenberg Italiano.', 'mhs-rentals'), 500);
    }

    wp_safe_redirect(admin_url('post.php?post=' . $it_id . '&action=edit'));
    exit;
}
add_action('admin_post_mdeangelis_open_post_it', 'mdeangelis_handle_open_post_it');

/**
 * Sync edits saved in the Italian Gutenberg editor (`mhs_post_it`) back to the parent EN post's `_mhs_i18n['it']`.
 *
 * Fires on both Gutenberg REST API saves and classic metabox saves.
 *
 * @param int     $it_post_id Saved `mhs_post_it` ID.
 * @param WP_Post $post       Saved post object.
 */
function mdeangelis_sync_post_it_to_parent(int $it_post_id, WP_Post $post): void
{
    if (!empty($GLOBALS['mdeangelis_syncing_it'])) {
        return;
    }
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($it_post_id) || wp_is_post_autosave($it_post_id)) {
        return;
    }

    $en_id = (int) get_post_meta($it_post_id, '_mhs_en_post_id', true);
    if ($en_id <= 0 || 'post' !== get_post_type($en_id) || !current_user_can('edit_post', $en_id)) {
        return;
    }

    // Keep shadow post private so it never becomes publicly routable.
    if ('private' !== $post->post_status && 'trash' !== $post->post_status) {
        $GLOBALS['mdeangelis_syncing_it'] = true;
        wp_update_post(
            array(
                'ID' => $it_post_id,
                'post_status' => 'private',
            )
        );
        $GLOBALS['mdeangelis_syncing_it'] = false;
    }

    $title_it = sanitize_text_field((string) $post->post_title);
    $excerpt_it = sanitize_textarea_field((string) $post->post_excerpt);
    $content_it = (string) $post->post_content;

    $existing = get_post_meta($en_id, '_mhs_i18n', true);
    $existing = is_array($existing) ? $existing : array();

    if ('' === $title_it && '' === $excerpt_it && '' === trim($content_it)) {
        unset($existing['it']);
        $new_hash = '';
    } else {
        $existing['it'] = array(
            'title' => $title_it,
            'content' => $content_it,
            'excerpt' => $excerpt_it,
        );
        $new_hash = mdeangelis_post_it_hash($existing['it']);
    }

    if (empty($existing)) {
        delete_post_meta($en_id, '_mhs_i18n');
    } else {
        update_post_meta($en_id, '_mhs_i18n', $existing);
    }

    update_post_meta($it_post_id, '_mhs_i18n_hash', $new_hash);

    // Sync Featured Image (Immagine in evidenza) from IT shadow post back to parent EN post.
    $it_thumb = (int) get_post_thumbnail_id($it_post_id);
    $en_thumb = (int) get_post_thumbnail_id($en_id);
    if ($it_thumb !== $en_thumb) {
        if ($it_thumb > 0) {
            set_post_thumbnail($en_id, $it_thumb);
        } else {
            delete_post_thumbnail($en_id);
        }
    }

    // Optional Italian slug & solo-IT flag submitted from the side metabox.
    if (isset($_POST['mdeangelis_it_meta_nonce'])) {
        $nonce = sanitize_text_field((string) wp_unslash($_POST['mdeangelis_it_meta_nonce']));
        if (wp_verify_nonce($nonce, 'mdeangelis_it_meta_save_' . $it_post_id)) {
            $slug_it = isset($_POST['mdeangelis_it_slug'])
                ? sanitize_title((string) wp_unslash($_POST['mdeangelis_it_slug']))
                : '';
            $it_only = !empty($_POST['mdeangelis_it_only']);

            if ('' !== $slug_it) {
                update_post_meta($en_id, '_mhs_slug_it', $slug_it);
            } else {
                delete_post_meta($en_id, '_mhs_slug_it');
            }

            if ($it_only) {
                update_post_meta($en_id, '_mhs_lang_only', 'it');
            } else {
                delete_post_meta($en_id, '_mhs_lang_only');
            }
        }
    }
}
add_action('save_post_mhs_post_it', 'mdeangelis_sync_post_it_to_parent', 20, 2);

/**
 * Clean up linked `mhs_post_it` shadow post if the parent English post is permanently deleted.
 *
 * @param int $post_id Deleted post ID.
 */
function mdeangelis_cleanup_post_it_on_delete(int $post_id): void
{
    if ('post' !== get_post_type($post_id)) {
        return;
    }

    $it_id = (int) get_post_meta($post_id, '_mhs_it_post_id', true);
    if ($it_id > 0 && 'mhs_post_it' === get_post_type($it_id)) {
        wp_delete_post($it_id, true);
    }
}
add_action('before_delete_post', 'mdeangelis_cleanup_post_it_on_delete');

/**
 * Register side metaboxes on `post` (EN), `mhs_post_it` (IT), and `page`.
 */
function mdeangelis_post_bilingual_add_box(): void
{
    add_meta_box(
        'mdeangelis_post_it_shortcut',
        __('Versione Italiana (/it/blog/)', 'mhs-rentals'),
        'mdeangelis_post_it_shortcut_render_box',
        'post',
        'side',
        'high'
    );

    add_meta_box(
        'mdeangelis_post_outline',
        __('Struttura dell’articolo (EN & IT)', 'mhs-rentals'),
        'mdeangelis_post_outline_render_box',
        'post',
        'side',
        'default'
    );
}
add_action('add_meta_boxes_post', 'mdeangelis_post_bilingual_add_box');

/**
 * Register the side metabox inside the Italian Gutenberg editor (`mhs_post_it`).
 */
function mdeangelis_post_it_add_boxes(): void
{
    add_meta_box(
        'mdeangelis_post_it_nav',
        __('Lingua: ITALIANO (/it/blog/)', 'mhs-rentals'),
        'mdeangelis_post_it_nav_render_box',
        'mhs_post_it',
        'side',
        'high'
    );
}
add_action('add_meta_boxes_mhs_post_it', 'mdeangelis_post_it_add_boxes');

/**
 * Render the side metabox inside the Italian Gutenberg editor (`mhs_post_it`):
 * switch back to English, view live /it/blog/ URL, edit Italian slug & solo-IT, and see English reference title/outline.
 *
 * @param WP_Post $post Current `mhs_post_it` post.
 */
function mdeangelis_post_it_nav_render_box(WP_Post $post): void
{
    $en_id = (int) get_post_meta($post->ID, '_mhs_en_post_id', true);
    $en_post = $en_id > 0 ? get_post($en_id) : null;
    $slug_it = $en_id > 0 ? (string) get_post_meta($en_id, '_mhs_slug_it', true) : '';
    $lang_only = $en_id > 0 ? (string) get_post_meta($en_id, '_mhs_lang_only', true) : '';
    $it_url = ($en_post instanceof WP_Post && '' !== (string) $en_post->post_name)
        ? home_url('/it/blog/' . $en_post->post_name . '/')
        : '';
    $en_edit_url = $en_id > 0 ? admin_url('post.php?post=' . $en_id . '&action=edit') : admin_url('edit.php');
    $en_heads = $en_post instanceof WP_Post ? mdeangelis_extract_headings((string) $en_post->post_content) : array();

    wp_nonce_field('mdeangelis_it_meta_save_' . $post->ID, 'mdeangelis_it_meta_nonce');
    ?>
    <div style="font-size:12.5px;line-height:1.45;">
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:8px 10px;margin:0 0 10px;color:#166534;">
            <strong><?php esc_html_e('Stai modificando la versione ITALIANA con Gutenberg.', 'mhs-rentals'); ?></strong><br>
            <?php esc_html_e('Quando premi Salva/Aggiorna, il testo si aggiorna automaticamente su /it/blog/.', 'mhs-rentals'); ?>
        </div>

        <p style="margin:0 0 8px;">
            <a class="button" style="width:100%;text-align:center;" href="<?php echo esc_url($en_edit_url); ?>">
                &larr; <?php esc_html_e('Passa alla versione Inglese (EN)', 'mhs-rentals'); ?>
            </a>
        </p>

        <?php if ('' !== $it_url) : ?>
            <p style="margin:0 0 12px;">
                <a class="button button-secondary" style="width:100%;text-align:center;" href="<?php echo esc_url($it_url); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('Vedi articolo live /it/blog/', 'mhs-rentals'); ?> &#8599;
                </a>
            </p>
        <?php endif; ?>

        <p style="margin:0 0 8px;">
            <label for="mdeangelis_it_slug" style="display:block;font-weight:600;margin-bottom:3px;">
                <?php esc_html_e('Slug Italiano (opzionale)', 'mhs-rentals'); ?>
            </label>
            <input
                type="text"
                id="mdeangelis_it_slug"
                name="mdeangelis_it_slug"
                class="widefat"
                value="<?php echo esc_attr($slug_it); ?>"
                placeholder="<?php esc_attr_e('es. dove-dormire-sorrento', 'mhs-rentals'); ?>"
            >
        </p>

        <p style="margin:0 0 12px;">
            <label>
                <input type="checkbox" name="mdeangelis_it_only" value="1" <?php checked('it' === $lang_only); ?>>
                <?php esc_html_e('Solo Italiano (nascondi da /blog/ EN)', 'mhs-rentals'); ?>
            </label>
        </p>

        <?php if ($en_post instanceof WP_Post) : ?>
            <div style="border-top:1px solid #e2e8f0;padding-top:10px;margin-top:6px;">
                <p style="margin:0 0 4px;font-weight:700;color:#475569;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;">
                    <?php esc_html_e('Riferimento Inglese (EN)', 'mhs-rentals'); ?>
                </p>
                <p style="margin:0 0 6px;font-weight:600;color:#0f172a;">
                    <?php echo esc_html((string) $en_post->post_title); ?>
                </p>
                <?php if (!empty($en_heads)) : ?>
                    <ol style="margin:0;padding-left:18px;font-size:12px;color:#475569;">
                        <?php foreach ($en_heads as $h) : ?>
                            <li style="margin:2px 0;"><?php echo esc_html($h['text']); ?></li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Render the compact side shortcut box inside the English Gutenberg editor (`post`).
 *
 * @param WP_Post $post Current post object.
 */
function mdeangelis_post_it_shortcut_render_box(WP_Post $post): void
{
    $i18n = get_post_meta($post->ID, '_mhs_i18n', true);
    $it = (is_array($i18n) && isset($i18n['it']) && is_array($i18n['it'])) ? $i18n['it'] : array();
    $title_it = (string) ($it['title'] ?? '');
    $has_it = !empty($it['content']);
    $it_url = '' !== (string) $post->post_name ? home_url('/it/blog/' . $post->post_name . '/') : '';
    ?>
    <div style="font-size:12.5px;line-height:1.45;">
        <p style="margin:0 0 8px;">
            <strong><?php esc_html_e('Stato IT:', 'mhs-rentals'); ?></strong>
            <?php if ($has_it) : ?>
                <span style="color:#166534;font-weight:700;"><?php esc_html_e('Tradotto', 'mhs-rentals'); ?></span>
            <?php else : ?>
                <span style="color:#92400e;font-weight:700;"><?php esc_html_e('Da tradurre', 'mhs-rentals'); ?></span>
            <?php endif; ?>
        </p>

        <?php if ('' !== $title_it) : ?>
            <p style="margin:0 0 10px;color:#334155;">
                <em><?php echo esc_html($title_it); ?></em>
            </p>
        <?php endif; ?>

        <?php if ('auto-draft' === $post->post_status) : ?>
            <p class="description" style="margin:0;">
                <?php esc_html_e('Salva prima la bozza in Inglese, poi clicca qui per modificare l’Italiano in Gutenberg.', 'mhs-rentals'); ?>
            </p>
        <?php else : ?>
            <p style="margin:0 0 8px;">
                <a class="button button-primary" style="width:100%;text-align:center;" href="<?php echo esc_url(mdeangelis_post_it_editor_url((int) $post->ID)); ?>">
                    <?php esc_html_e('Modifica Italiano →', 'mhs-rentals'); ?>
                </a>
            </p>
            <?php if ('' !== $it_url && $has_it) : ?>
                <p style="margin:0;">
                    <a href="<?php echo esc_url($it_url); ?>" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('Apri pagina live /it/blog/', 'mhs-rentals'); ?> &#8599;
                    </a>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Whether a page uses a dedicated structured metabox instead of the Gutenberg block editor.
 *
 * @param WP_Post $post Page object.
 * @return bool
 */
function mdeangelis_page_uses_structured_editor(WP_Post $post): bool
{
    if ('page' !== $post->post_type) {
        return false;
    }
    if (function_exists('sms_is_destinations_page') && sms_is_destinations_page($post)) {
        return true;
    }
    $tpl = function_exists('get_page_template_slug') ? (string) get_page_template_slug($post) : '';
    if ('page-templates/destinations.php' === $tpl) {
        return true;
    }

    return in_array((string) $post->post_name, array('destinations', 'destinazioni'), true);
}

/**
 * Also show the "Struttura & Conversione Gutenberg" box on standard Gutenberg Pages
 * (skipping structured pages like About / Chi Siamo and Destinations).
 */
function mdeangelis_page_outline_add_box(): void
{
    $post = get_post();
    if ($post instanceof WP_Post && mdeangelis_page_uses_structured_editor($post)) {
        return;
    }

    add_meta_box(
        'mdeangelis_post_outline',
        __('Struttura della pagina', 'mhs-rentals'),
        'mdeangelis_post_outline_render_box',
        'page',
        'side',
        'high'
    );
}
add_action('add_meta_boxes_page', 'mdeangelis_page_outline_add_box');

/**
 * Convert raw HTML content into native WordPress Gutenberg blocks
 * so WordPress Document Overview / List View / Outline works natively.
 *
 * @param string $html Raw HTML string.
 * @return string Gutenberg block markup.
 */
function mdeangelis_html_to_gutenberg_blocks(string $html): string
{
    $trimmed = trim($html);
    if ('' === $trimmed || false !== strpos($trimmed, '<!-- wp:')) {
        return $html;
    }

    if (!class_exists('DOMDocument')) {
        return $html;
    }

    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $wrapped = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $trimmed . '</body></html>';
    $loaded = $doc->loadHTML($wrapped, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    if (!$loaded) {
        return $html;
    }

    $bodies = $doc->getElementsByTagName('body');
    $root = $bodies->length > 0 ? $bodies->item(0) : null;
    if (!$root) {
        return $html;
    }

    $inner_html = static function (DOMNode $node) use ($doc): string {
        $buf = '';
        foreach ($node->childNodes as $child) {
            $buf .= $doc->saveHTML($child);
        }
        return trim($buf);
    };

    $convert_children = null;
    $convert_children = static function (DOMNode $container) use (&$convert_children, $doc, $inner_html): array {
        $blocks = array();
        foreach ($container->childNodes as $child) {
            if (XML_TEXT_NODE === $child->nodeType) {
                $text = trim((string) $child->textContent);
                if ('' !== $text) {
                    $blocks[] = "<!-- wp:paragraph -->\n<p>" . esc_html($text) . "</p>\n<!-- /wp:paragraph -->";
                }
                continue;
            }

            if (XML_ELEMENT_NODE !== $child->nodeType) {
                continue;
            }

            $tag = strtolower($child->nodeName);
            if (in_array($tag, array('div', 'section', 'article', 'main', 'aside'), true)) {
                $nested = $convert_children($child);
                if (!empty($nested)) {
                    $blocks = array_merge($blocks, $nested);
                }
            } elseif (preg_match('/^h([2-6])$/', $tag, $hm)) {
                $lvl = (int) $hm[1];
                $attr = 2 === $lvl ? '' : ' {"level":' . $lvl . '}';
                $blocks[] = sprintf(
                    "<!-- wp:heading%s -->\n<h%d class=\"wp-block-heading\">%s</h%d>\n<!-- /wp:heading -->",
                    $attr,
                    $lvl,
                    $inner_html($child),
                    $lvl
                );
            } elseif ('p' === $tag) {
                $content = $inner_html($child);
                if ('' !== $content) {
                    $blocks[] = "<!-- wp:paragraph -->\n<p>" . $content . "</p>\n<!-- /wp:paragraph -->";
                }
            } elseif ('ul' === $tag || 'ol' === $tag) {
                $attr = 'ol' === $tag ? ' {"ordered":true}' : '';
                $li_blocks = array();
                foreach ($child->childNodes as $li) {
                    if (XML_ELEMENT_NODE === $li->nodeType && 'li' === strtolower($li->nodeName)) {
                        $li_blocks[] = "<!-- wp:list-item -->\n<li>" . $inner_html($li) . "</li>\n<!-- /wp:list-item -->";
                    }
                }
                if (!empty($li_blocks)) {
                    $blocks[] = sprintf(
                        "<!-- wp:list%s -->\n<%s class=\"wp-block-list\">\n%s\n</%s>\n<!-- /wp:list -->",
                        $attr,
                        $tag,
                        implode("\n", $li_blocks),
                        $tag
                    );
                }
            } elseif ('blockquote' === $tag) {
                $blocks[] = "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . $inner_html($child) . "</blockquote>\n<!-- /wp:quote -->";
            } elseif ('details' === $tag) {
                $blocks[] = mdeangelis_details_node_to_block($child, $doc);
            } elseif ('hr' === $tag) {
                $blocks[] = "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->";
            } else {
                $raw_node = trim((string) $doc->saveHTML($child));
                if ('' !== $raw_node) {
                    $blocks[] = "<!-- wp:paragraph -->\n<p>" . wp_kses_post($raw_node) . "</p>\n<!-- /wp:paragraph -->";
                }
            }
        }
        return $blocks;
    };

    $blocks = $convert_children($root);

    return !empty($blocks) ? implode("\n\n", $blocks) : $html;
}

/**
 * Convert a single <details> DOMElement into a native WordPress core/details block.
 *
 * @param DOMElement  $node The <details> element.
 * @param DOMDocument $doc  Owning DOMDocument.
 * @return string
 */
function mdeangelis_details_node_to_block(DOMElement $node, DOMDocument $doc): string
{
    $summary_html = '';
    $body_blocks = array();

    $inner_html = static function (DOMNode $el) use ($doc): string {
        $buf = '';
        foreach ($el->childNodes as $c) {
            $buf .= $doc->saveHTML($c);
        }
        return trim($buf);
    };

    foreach ($node->childNodes as $child) {
        if (XML_ELEMENT_NODE === $child->nodeType && 'summary' === strtolower($child->nodeName)) {
            $summary_html = $inner_html($child);
            continue;
        }
        if (XML_TEXT_NODE === $child->nodeType) {
            $t = trim((string) $child->textContent);
            if ('' !== $t) {
                $body_blocks[] = "<!-- wp:paragraph -->\n<p>" . esc_html($t) . "</p>\n<!-- /wp:paragraph -->";
            }
            continue;
        }
        if (XML_ELEMENT_NODE !== $child->nodeType) {
            continue;
        }
        $tag = strtolower($child->nodeName);
        if ('p' === $tag) {
            $txt = $inner_html($child);
            if ('' !== $txt) {
                $body_blocks[] = "<!-- wp:paragraph -->\n<p>" . $txt . "</p>\n<!-- /wp:paragraph -->";
            }
        } else {
            $raw = trim((string) $doc->saveHTML($child));
            if ('' !== $raw) {
                $body_blocks[] = "<!-- wp:html -->\n" . $raw . "\n<!-- /wp:html -->";
            }
        }
    }

    if (empty($body_blocks)) {
        $body_blocks[] = "<!-- wp:paragraph {\"placeholder\":\"Scrivi / per aggiungere un blocco\"} -->\n<p></p>\n<!-- /wp:paragraph -->";
    }

    return sprintf(
        "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>%s</summary>%s</details>\n<!-- /wp:details -->",
        $summary_html,
        implode("\n", $body_blocks)
    );
}

/**
 * Upgrade existing wp:html blocks wrapping a <details> FAQ into native core/details blocks.
 *
 * @param string $content Post content (may already contain Gutenberg blocks).
 * @return string
 */
function mdeangelis_upgrade_content_blocks(string $content): string
{
    if (false === strpos($content, '<!-- wp:')) {
        return mdeangelis_html_to_gutenberg_blocks($content);
    }

    if (!preg_match('/<!--\s*wp:html\s*-->/i', $content)) {
        return $content;
    }

    $updated = preg_replace_callback(
        '/<!--\s*wp:html\s*-->\s*([\s\S]*?)\s*<!--\s*\/wp:html\s*-->/i',
        static function (array $m): string {
            $inner = trim((string) $m[1]);
            // Keep intentional scripts/iframes/forms as wp:html; unwrap prose/FAQ/CTA wrappers cleanly.
            if (preg_match('/<(iframe|script|style|form|svg)\b/i', $inner)) {
                return $m[0];
            }
            return mdeangelis_html_to_gutenberg_blocks($inner);
        },
        $content
    );

    return is_string($updated) ? $updated : $content;
}

/**
 * Extract H2/H3/H4 headings from HTML for the editor outline box.
 *
 * @param string $html Post HTML content.
 * @return array<int,array{level:int,text:string}>
 */
function mdeangelis_extract_headings(string $html): array
{
    $out = array();
    if (preg_match_all('/<h([2-4])[^>]*>(.*?)<\/h\1>/is', $html, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $txt = trim(wp_strip_all_tags((string) $m[2]));
            if ('' !== $txt) {
                $out[] = array(
                    'level' => (int) $m[1],
                    'text' => $txt,
                );
            }
        }
    }
    return $out;
}

/**
 * Render the side metabox "Struttura dell'articolo (EN & IT)" with 1-click Gutenberg conversion.
 *
 * @param WP_Post $post Current post object.
 */
function mdeangelis_post_outline_render_box(WP_Post $post): void
{
    $content_en = (string) $post->post_content;
    $has_blocks = false !== strpos($content_en, '<!-- wp:');
    $has_raw_html_block = (bool) preg_match('/<!--\s*wp:html\s*-->/i', $content_en);
    $needs_convert = ('' !== trim($content_en) && (!$has_blocks || $has_raw_html_block));
    $en_heads = mdeangelis_extract_headings($content_en);

    $i18n = get_post_meta($post->ID, '_mhs_i18n', true);
    $content_it = (is_array($i18n) && !empty($i18n['it']['content'])) ? (string) $i18n['it']['content'] : '';
    $it_heads = '' !== $content_it ? mdeangelis_extract_headings($content_it) : array();

    $plain_en = trim(wp_strip_all_tags(strip_shortcodes($content_en)));
    $words_en = '' !== $plain_en ? count(preg_split('/\s+/u', $plain_en, -1, PREG_SPLIT_NO_EMPTY)) : 0;
    $mins_en = max(1, (int) ceil($words_en / 200));

    $convert_url = wp_nonce_url(
        add_query_arg(
            array(
                'action' => 'mdeangelis_convert_post_blocks',
                'post_id' => (int) $post->ID,
            ),
            admin_url('admin-post.php')
        ),
        'mdeangelis_convert_blocks_' . (int) $post->ID
    );
    ?>
    <div style="font-size:12.5px;line-height:1.45;">
        <p style="margin:0 0 8px;">
            <strong><?php esc_html_e('Parole:', 'mhs-rentals'); ?></strong> <?php echo esc_html((string) $words_en); ?>
            · <strong><?php esc_html_e('Lettura:', 'mhs-rentals'); ?></strong> ~<?php echo esc_html((string) $mins_en); ?> min
        </p>

        <p style="margin:0 0 10px;">
            <strong><?php esc_html_e('Formato editor:', 'mhs-rentals'); ?></strong>
            <?php if ($has_blocks && !$has_raw_html_block) : ?>
                <span style="color:#166534;font-weight:600;"><?php esc_html_e('Blocchi Gutenberg', 'mhs-rentals'); ?></span>
            <?php else : ?>
                <span style="color:#92400e;font-weight:600;"><?php echo esc_html($has_raw_html_block ? __('Contiene blocchi HTML personalizzato', 'mhs-rentals') : __('HTML classico', 'mhs-rentals')); ?></span>
            <?php endif; ?>
        </p>

        <?php if ($needs_convert) : ?>
            <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:8px 10px;margin:0 0 12px;">
                <p style="margin:0 0 6px;font-size:12px;color:#78350f;">
                    <?php
                    echo esc_html(
                        $has_raw_html_block
                            ? __('Trovati blocchi "HTML personalizzato" (es. FAQ/CTA in <div>): clicca per trasformarli in normali blocchi Titolo e Paragrafo di Gutenberg.', 'mhs-rentals')
                            : __('Questo contenuto è in HTML classico: convertilo in blocchi per vedere tutti i titoli H2/H3 anche nella "Vista elenco / Struttura" nativa di Gutenberg.', 'mhs-rentals')
                    );
                    ?>
                </p>
                <a class="button button-small button-primary" href="<?php echo esc_url($convert_url); ?>">
                    <?php echo esc_html($has_raw_html_block ? __('Rimuovi HTML personalizzato', 'mhs-rentals') : __('Converti in blocchi Gutenberg', 'mhs-rentals')); ?>
                </a>
            </div>
        <?php endif; ?>

        <p style="margin:0 0 4px;font-weight:700;color:#0f172a;">
            <?php esc_html_e('Indice EN (H2 / H3)', 'mhs-rentals'); ?> (<?php echo esc_html((string) count($en_heads)); ?>)
        </p>
        <?php if (empty($en_heads)) : ?>
            <p class="description" style="margin:0 0 10px;"><?php esc_html_e('Nessun titolo H2/H3 presente.', 'mhs-rentals'); ?></p>
        <?php else : ?>
            <ol style="margin:0 0 12px;padding-left:18px;">
                <?php foreach ($en_heads as $h) : ?>
                    <li style="margin:2px 0;padding-left:<?php echo esc_attr((string) (($h['level'] - 2) * 10)); ?>px;">
                        <code style="font-size:10px;color:#64748b;">H<?php echo esc_html((string) $h['level']); ?></code>
                        <?php echo esc_html($h['text']); ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <?php if ('post' === $post->post_type) : ?>
            <p style="margin:0 0 4px;font-weight:700;color:#0f172a;">
                <?php esc_html_e('Indice IT (H2 / H3)', 'mhs-rentals'); ?> (<?php echo esc_html((string) count($it_heads)); ?>)
            </p>
            <?php if (empty($it_heads)) : ?>
                <p class="description" style="margin:0;"><?php esc_html_e('Nessun titolo H2/H3 italiano.', 'mhs-rentals'); ?></p>
            <?php else : ?>
                <ol style="margin:0;padding-left:18px;">
                    <?php foreach ($it_heads as $h) : ?>
                        <li style="margin:2px 0;padding-left:<?php echo esc_attr((string) (($h['level'] - 2) * 10)); ?>px;">
                            <code style="font-size:10px;color:#64748b;">H<?php echo esc_html((string) $h['level']); ?></code>
                            <?php echo esc_html($h['text']); ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Handle 1-click conversion of a single post/page's raw HTML content into native Gutenberg blocks.
 */
function mdeangelis_handle_convert_post_blocks(): void
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately below.
    $post_id = isset($_GET['post_id']) ? absint(wp_unslash((string) $_GET['post_id'])) : 0;
    check_admin_referer('mdeangelis_convert_blocks_' . $post_id);

    $ptype = $post_id > 0 ? (string) get_post_type($post_id) : '';
    if ($post_id <= 0 || !in_array($ptype, array('post', 'page'), true) || !current_user_can('edit_post', $post_id)) {
        wp_die(esc_html__('Permessi insufficienti.', 'mhs-rentals'), 403);
    }

    $post = get_post($post_id);
    if ($post instanceof WP_Post && !mdeangelis_page_uses_structured_editor($post)) {
        $converted = mdeangelis_upgrade_content_blocks((string) $post->post_content);
        if ($converted !== (string) $post->post_content) {
            kses_remove_filters();
            wp_update_post(
                wp_slash(
                    array(
                        'ID' => $post_id,
                        'post_content' => $converted,
                    )
                )
            );
            kses_init_filters();
        }
    }

    wp_safe_redirect(admin_url('post.php?post=' . $post_id . '&action=edit'));
    exit;
}
add_action('admin_post_mdeangelis_convert_post_blocks', 'mdeangelis_handle_convert_post_blocks');

/**
 * Show a 1-click "Pulisci vecchi testi e converti in Gutenberg" box on About Us / Chi Siamo pages.
 */
function mdeangelis_about_cleanup_add_box(): void
{
    $post = get_post();
    if (!$post instanceof WP_Post || 'page' !== $post->post_type) {
        return;
    }
    if (!in_array((string) $post->post_name, array('about-us', 'chi-siamo'), true)) {
        return;
    }
    add_meta_box(
        'mdeangelis_about_cleanup',
        __('Chi Siamo / About — Pulizia & Foto', 'mhs-rentals'),
        'mdeangelis_about_cleanup_render_box',
        'page',
        'side',
        'high'
    );
}
add_action('add_meta_boxes_page', 'mdeangelis_about_cleanup_add_box');

/**
 * Render the About Us / Chi Siamo cleanup & image help box.
 *
 * @param WP_Post $post Current page.
 */
function mdeangelis_about_cleanup_render_box(WP_Post $post): void
{
    $url = wp_nonce_url(
        add_query_arg(
            array(
                'action' => 'mdeangelis_cleanup_about_page',
                'post_id' => (int) $post->ID,
            ),
            admin_url('admin-post.php')
        ),
        'mdeangelis_cleanup_about_' . (int) $post->ID
    );
    $has_legacy = (bool) preg_match('/Sofi Sorrento Suite:|Message on WhatsApp|Scrivi su WhatsApp|sleeve-label|pill-solid/i', (string) $post->post_content);
    ?>
    <div style="font-size:12.5px;line-height:1.45;">
        <p style="margin:0 0 8px;">
            <strong><?php esc_html_e('Foto della pagina:', 'mhs-rentals'); ?></strong>
            <?php esc_html_e('imposta l’Immagine in evidenza qui sotto nella barra destra (oppure inserisci un blocco Immagine nel testo).', 'mhs-rentals'); ?>
        </p>
        <?php if ($has_legacy) : ?>
            <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:8px 10px;margin:0;">
                <p style="margin:0 0 6px;color:#78350f;">
                    <?php esc_html_e('Rilevati vecchi testi importati ("Sofi Sorrento Suite", "Message on WhatsApp", ecc.). Clicca per ripulire e aggiornare in blocchi Gutenberg puliti:', 'mhs-rentals'); ?>
                </p>
                <a class="button button-primary button-small" href="<?php echo esc_url($url); ?>">
                    <?php esc_html_e('Pulisci vecchi dettagli ora', 'mhs-rentals'); ?>
                </a>
            </div>
        <?php else : ?>
            <p style="margin:0;color:#166534;font-weight:600;">
                <?php esc_html_e('✓ Testo pulito in blocchi Gutenberg.', 'mhs-rentals'); ?>
            </p>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Handle 1-click cleanup of legacy scraped fragments on About Us / Chi Siamo.
 */
function mdeangelis_handle_cleanup_about_page(): void
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately below.
    $post_id = isset($_GET['post_id']) ? absint(wp_unslash((string) $_GET['post_id'])) : 0;
    check_admin_referer('mdeangelis_cleanup_about_' . $post_id);

    $post = $post_id > 0 ? get_post($post_id) : null;
    if (!$post instanceof WP_Post || 'page' !== $post->post_type || !current_user_can('edit_post', $post_id)) {
        wp_die(esc_html__('Permessi insufficienti.', 'mhs-rentals'), 403);
    }

    $slug = (string) $post->post_name;
    if ('about-us' === $slug) {
        $clean_blocks = "<!-- wp:paragraph -->\n<p>Since 2016 we have personally welcomed guests visiting Sorrento, Sant’Agnello and Capri. We care for a curated collection of handpicked holiday apartments, homes and villas across the Sorrento Peninsula, ensuring every stay feels effortless and authentic.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>We look after every detail directly—from local tips before arrival to 24/7 assistance during your stay—with no call centres or middlemen.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Why choose My Home Sorrento for your holiday?</h2>\n<!-- /wp:heading -->\n\n<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li><strong>Curated Homes &amp; Villas</strong>We guarantee that every photo, amenity and description matches reality, because we personally manage each property from check-in to check-out.</li>\n<!-- /wp:list-item -->\n<!-- wp:list-item -->\n<li><strong>24/7 Direct Assistance</strong>Need airport transfers, boat trips to Capri or local restaurant advice? Our local team is always reachable on WhatsApp and phone throughout your stay.</li>\n<!-- /wp:list-item -->\n<!-- wp:list-item -->\n<li><strong>Best Direct Rates</strong>Booking directly on myhomesorrento.com eliminates OTA platform commissions, giving you the best available rate and direct contact with your hosts.</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->";
    } elseif ('chi-siamo' === $slug) {
        $clean_blocks = "<!-- wp:paragraph -->\n<p>Dal 2016 accogliamo personalmente gli ospiti che scelgono Sorrento, Sant’Agnello e Capri. Seguiamo una selezione curata di appartamenti, case vacanza e ville in Penisola Sorrentina, occupandoci di ogni dettaglio per rendere il soggiorno semplice e autentico.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Gestiamo tutto in prima persona—dai consigli locali prima dell’arrivo all’assistenza diretta 24/7 durante la vacanza—senza call center né intermediari.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Perché scegliere My Home Sorrento per la tua vacanza?</h2>\n<!-- /wp:heading -->\n\n<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li><strong>Appartamenti e Ville Selezionate</strong>Garantiamo che foto, servizi e descrizioni corrispondano al 100% alla realtà, perché curiamo personalmente ogni alloggio dal check-in al check-out.</li>\n<!-- /wp:list-item -->\n<!-- wp:list-item -->\n<li><strong>Assistenza Diretta 24/7</strong>Hai bisogno di transfer, gite a Capri o consigli sui ristoranti locali? Il nostro team è sempre raggiungibile su WhatsApp e telefono per tutta la durata del soggiorno.</li>\n<!-- /wp:list-item -->\n<!-- wp:list-item -->\n<li><strong>Miglior Tariffa Diretta</strong>Prenotando su myhomesorrento.com eviti le commissioni dei portali, ottenendo sempre le condizioni migliori e un contatto diretto con gli host.</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->";
    } else {
        wp_safe_redirect(admin_url('post.php?post=' . $post_id . '&action=edit'));
        exit;
    }

    kses_remove_filters();
    wp_update_post(
        wp_slash(
            array(
                'ID' => $post_id,
                'post_content' => $clean_blocks,
            )
        )
    );
    kses_init_filters();

    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
    if (function_exists('do_action')) {
        do_action('litespeed_purge_all');
    }

    wp_safe_redirect(admin_url('post.php?post=' . $post_id . '&action=edit'));
    exit;
}
add_action('admin_post_mdeangelis_cleanup_about_page', 'mdeangelis_handle_cleanup_about_page');

/**
 * Add "Lingue" column to the Articoli (edit.php) list table.
 *
 * @param array<string,string> $columns Existing table columns.
 * @return array<string,string>
 */
function mdeangelis_post_bilingual_columns(array $columns): array
{
    $out = array();
    foreach ($columns as $key => $label) {
        if ('title' === $key) {
            $out['mdeangelis_cover'] = __('Copertina', 'mhs-rentals');
        }
        $out[$key] = $label;
        if ('title' === $key) {
            $out['mdeangelis_langs'] = __('Lingue', 'mhs-rentals');
        }
    }
    return $out;
}
add_filter('manage_post_posts_columns', 'mdeangelis_post_bilingual_columns');

/**
 * Render Cover preview and clickable EN / IT badges in edit.php columns.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 */
function mdeangelis_post_bilingual_column_content(string $column, int $post_id): void
{
    if ('mdeangelis_cover' === $column) {
        $thumb_id = (int) get_post_thumbnail_id($post_id);
        $edit_url = admin_url('post.php?post=' . $post_id . '&action=edit');
        if ($thumb_id > 0) {
            $img = wp_get_attachment_image(
                $thumb_id,
                'thumbnail',
                false,
                array(
                    'style' => 'width:56px;height:38px;object-fit:cover;border-radius:5px;display:block;border:1px solid #cbd5e1;',
                )
            );
            if ('' !== $img) {
                echo '<a href="' . esc_url($edit_url) . '" title="Modifica immagine in evidenza">' . wp_kses_post($img) . '</a>';
                return;
            }
        }
        echo '<a href="' . esc_url($edit_url) . '" title="Usa placeholder My Home Sorrento — clicca per allegare una foto" style="display:inline-flex;align-items:center;justify-content:center;width:56px;height:38px;border-radius:5px;background:linear-gradient(135deg,#0b2239,#00519e);color:#fff;font-size:9px;font-weight:700;letter-spacing:0.04em;text-decoration:none;text-align:center;line-height:1.15;">MHS<br>AUTO</a>';
        return;
    }

    if ('mdeangelis_langs' !== $column) {
        return;
    }

    $i18n = get_post_meta($post_id, '_mhs_i18n', true);
    $has_it = is_array($i18n) && !empty($i18n['it']['content']);
    $it_only = 'it' === (string) get_post_meta($post_id, '_mhs_lang_only', true);
    $en_url = admin_url('post.php?post=' . $post_id . '&action=edit');
    $it_url = mdeangelis_post_it_editor_url($post_id);

    if (!$it_only) {
        echo '<a href="' . esc_url($en_url) . '" title="Modifica Inglese (Gutenberg)" style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#e0f2fe;color:#075985;margin-right:4px;text-decoration:none;">EN</a>';
    }

    if ($has_it || $it_only) {
        echo '<a href="' . esc_url($it_url) . '" title="Modifica Italiano (Gutenberg)" style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#dcfce7;color:#166534;text-decoration:none;">IT</a>';
    } else {
        echo '<a href="' . esc_url($it_url) . '" title="Crea traduzione Italiana in Gutenberg" style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;text-decoration:none;">+ IT</a>';
    }
}
add_action('manage_post_posts_custom_column', 'mdeangelis_post_bilingual_column_content', 10, 2);

/**
 * Keep the "Copertina" column compact in the Posts list table.
 */
function mdeangelis_post_cover_column_css(): void
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || 'edit-post' !== $screen->id) {
        return;
    }
    echo '<style>.column-mdeangelis_cover{width:70px;}</style>';
}
add_action('admin_head-edit.php', 'mdeangelis_post_cover_column_css');

/**
 * Keep Featured Image synced from EN post -> IT shadow post on save.
 *
 * @param int $post_id Saved English post ID.
 */
function mdeangelis_sync_en_thumbnail_to_it(int $post_id): void
{
    if (!empty($GLOBALS['mdeangelis_syncing_it']) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
        return;
    }
    $it_id = (int) get_post_meta($post_id, '_mhs_it_post_id', true);
    if ($it_id <= 0 || 'mhs_post_it' !== get_post_type($it_id)) {
        return;
    }
    $en_thumb = (int) get_post_thumbnail_id($post_id);
    $it_thumb = (int) get_post_thumbnail_id($it_id);
    if ($en_thumb !== $it_thumb) {
        $GLOBALS['mdeangelis_syncing_it'] = true;
        if ($en_thumb > 0) {
            set_post_thumbnail($it_id, $en_thumb);
        } else {
            delete_post_thumbnail($it_id);
        }
        $GLOBALS['mdeangelis_syncing_it'] = false;
    }
}
add_action('save_post_post', 'mdeangelis_sync_en_thumbnail_to_it', 20);

/**
 * Helper: fetch Italian field for a post on frontend /it/ views.
 *
 * @param int    $post_id Post ID.
 * @param string $field   One of 'title', 'content', 'excerpt'.
 * @return string
 */
function mdeangelis_post_bilingual_front_field(int $post_id, string $field): string
{
    if (is_admin() || $post_id <= 0 || 'post' !== get_post_type($post_id)) {
        return '';
    }
    if (!function_exists('sms_lang') || 'it' !== sms_lang()) {
        return '';
    }

    $i18n = get_post_meta($post_id, '_mhs_i18n', true);
    if (!is_array($i18n) || empty($i18n['it'][$field])) {
        return '';
    }

    return (string) $i18n['it'][$field];
}

/**
 * Swap post title to Italian on frontend /it/ views.
 *
 * @param string $title   Default title.
 * @param int    $post_id Post ID.
 * @return string
 */
function mdeangelis_post_bilingual_filter_title(string $title, int $post_id = 0): string
{
    $it = mdeangelis_post_bilingual_front_field($post_id, 'title');
    return '' !== $it ? $it : $title;
}
add_filter('the_title', 'mdeangelis_post_bilingual_filter_title', 10, 2);

/**
 * Swap post content to Italian on frontend /it/ views (runs before do_blocks & wpautop at priority 5).
 *
 * @param string $content Default content.
 * @return string
 */
function mdeangelis_post_bilingual_filter_content(string $content): string
{
    if (!in_the_loop() && !is_singular('post')) {
        return $content;
    }

    $post_id = (int) get_the_ID();
    $it = mdeangelis_post_bilingual_front_field($post_id, 'content');
    return '' !== $it ? $it : $content;
}
add_filter('the_content', 'mdeangelis_post_bilingual_filter_content', 5);

/**
 * Swap post excerpt to Italian on frontend /it/ views.
 *
 * @param string           $excerpt Default excerpt.
 * @param WP_Post|int|null $post    Post object or ID.
 * @return string
 */
function mdeangelis_post_bilingual_filter_excerpt(string $excerpt, $post = null): string
{
    $post_id = $post instanceof WP_Post ? (int) $post->ID : (int) ($post ?: get_the_ID());
    $it = mdeangelis_post_bilingual_front_field($post_id, 'excerpt');
    return '' !== $it ? $it : $excerpt;
}
add_filter('get_the_excerpt', 'mdeangelis_post_bilingual_filter_excerpt', 10, 2);