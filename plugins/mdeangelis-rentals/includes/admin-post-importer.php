<?php
/**
 * Admin Posts Importer under Articoli -> Importa articoli (edit.php?page=mdeangelis-import-posts).
 *
 * Adds both a submenu under Posts (edit.php) and a quick "Importa articoli" button
 * on the Posts list header. Supports WordPress WXR XML (.xml) and JSON (.json) files,
 * including bilingual _mhs_i18n and _mhs_slug_it metadata, dry-run preview, duplicate
 * handling, and safe XXE-free / Object-Injection-free parsing.
 *
 * @package MHS_Rentals
 * @author  mdeangelis <mic.deangelis@gmail.com>
 * @link    https://mdeangelis.me
 */

defined('ABSPATH') || exit;

/**
 * Register submenu under Articoli (Posts).
 */
function mdeangelis_post_importer_menu(): void
{
    add_submenu_page(
        'edit.php',
        __('Importa articoli', 'mhs-rentals'),
        __('Importa articoli', 'mhs-rentals'),
        'publish_posts',
        'mdeangelis-import-posts',
        'mdeangelis_post_importer_render_page'
    );
}
add_action('admin_menu', 'mdeangelis_post_importer_menu');

/**
 * Add an "Importa articoli" button right next to "Aggiungi articolo" on edit.php (post).
 */
function mdeangelis_post_importer_edit_button(): void
{
    if (!current_user_can('publish_posts')) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || !in_array($screen->id, array('edit-post', 'edit-page'), true)) {
        return;
    }

    $url = admin_url('edit.php?page=mdeangelis-import-posts');
    ?>
    <script>
    (function () {
        var anchor = document.querySelector('.wrap .page-title-action');
        if (!anchor) { return; }
        var link = document.createElement('a');
        link.className = 'page-title-action';
        link.href = <?php echo wp_json_encode($url); ?>;
        link.textContent = <?php echo wp_json_encode(__('Importa articoli', 'mhs-rentals')); ?>;
        anchor.insertAdjacentElement('afterend', link);
    })();
    </script>
    <?php
}
add_action('admin_footer-edit.php', 'mdeangelis_post_importer_edit_button');

/**
 * Add 1-click "Pubblica" and "Imposta come bozza" bulk actions to Articoli (edit.php).
 *
 * @param array<string,string> $bulk_actions Existing bulk actions.
 * @return array<string,string>
 */
function mdeangelis_posts_register_bulk_actions(array $bulk_actions): array
{
    if (current_user_can('publish_posts')) {
        $bulk_actions['mdeangelis_bulk_publish'] = __('Pubblica', 'mhs-rentals');
    }
    if (current_user_can('edit_posts')) {
        $bulk_actions['mdeangelis_bulk_draft'] = __('Imposta come bozza', 'mhs-rentals');
        $bulk_actions['mdeangelis_bulk_blocks'] = __('Converti in blocchi Gutenberg', 'mhs-rentals');
    }

    return $bulk_actions;
}
add_filter('bulk_actions-edit-post', 'mdeangelis_posts_register_bulk_actions');
add_filter('bulk_actions-edit-page', 'mdeangelis_posts_register_bulk_actions');

/**
 * Handle "Pubblica" and "Imposta come bozza" bulk actions on Articoli (edit.php).
 *
 * @param string        $redirect_to Redirect URL.
 * @param string        $doaction    Selected bulk action.
 * @param array<int,int> $post_ids   Selected post IDs.
 * @return string
 */
function mdeangelis_posts_handle_bulk_actions(string $redirect_to, string $doaction, array $post_ids): string
{
    if (!in_array($doaction, array('mdeangelis_bulk_publish', 'mdeangelis_bulk_draft', 'mdeangelis_bulk_blocks'), true)) {
        return $redirect_to;
    }

    if ('mdeangelis_bulk_blocks' === $doaction) {
        $converted_count = 0;
        foreach ($post_ids as $raw_id) {
            $post_id = absint($raw_id);
            $ptype = $post_id > 0 ? (string) get_post_type($post_id) : '';
            if ($post_id <= 0 || !in_array($ptype, array('post', 'page'), true) || !current_user_can('edit_post', $post_id)) {
                continue;
            }
            $post = get_post($post_id);
            if (!$post instanceof WP_Post || !function_exists('mdeangelis_upgrade_content_blocks')) {
                continue;
            }
            if (function_exists('mdeangelis_page_uses_structured_editor') && mdeangelis_page_uses_structured_editor($post)) {
                continue;
            }
            $converted = mdeangelis_upgrade_content_blocks((string) $post->post_content);
            if ($converted === (string) $post->post_content) {
                continue;
            }
            kses_remove_filters();
            $res = wp_update_post(
                wp_slash(
                    array(
                        'ID' => $post_id,
                        'post_content' => $converted,
                    )
                ),
                true
            );
            kses_init_filters();
            if (!is_wp_error($res) && (int) $res > 0) {
                ++$converted_count;
            }
        }
        $redirect_to = remove_query_arg(array('mdeangelis_bulk_published', 'mdeangelis_bulk_drafted', 'mdeangelis_bulk_converted'), $redirect_to);
        return add_query_arg('mdeangelis_bulk_converted', $converted_count, $redirect_to);
    }

    $target_status = 'mdeangelis_bulk_publish' === $doaction ? 'publish' : 'draft';
    if ('publish' === $target_status && !current_user_can('publish_posts')) {
        return $redirect_to;
    }

    $updated = 0;
    foreach ($post_ids as $raw_id) {
        $post_id = absint($raw_id);
        $ptype = $post_id > 0 ? (string) get_post_type($post_id) : '';
        if (
            $post_id <= 0
            || !in_array($ptype, array('post', 'page'), true)
            || !current_user_can('edit_post', $post_id)
            || $target_status === get_post_status($post_id)
        ) {
            continue;
        }

        $res = wp_update_post(
            array(
                'ID' => $post_id,
                'post_status' => $target_status,
            ),
            true
        );

        if (!is_wp_error($res) && (int) $res > 0) {
            ++$updated;
        }
    }

    $redirect_to = remove_query_arg(array('mdeangelis_bulk_published', 'mdeangelis_bulk_drafted'), $redirect_to);
    $arg_key = 'publish' === $target_status ? 'mdeangelis_bulk_published' : 'mdeangelis_bulk_drafted';

    return add_query_arg($arg_key, $updated, $redirect_to);
}
add_filter('handle_bulk_actions-edit-post', 'mdeangelis_posts_handle_bulk_actions', 10, 3);
add_filter('handle_bulk_actions-edit-page', 'mdeangelis_posts_handle_bulk_actions', 10, 3);

/**
 * Show confirmation notice after bulk publishing or drafting posts.
 */
function mdeangelis_posts_bulk_action_notice(): void
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || !in_array($screen->id, array('edit-post', 'edit-page'), true)) {
        return;
    }

    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect status counter.
    if (isset($_GET['mdeangelis_bulk_published'])) {
        $count = absint(wp_unslash((string) $_GET['mdeangelis_bulk_published']));
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: %d: number of published posts. */
                    _n('%d articolo pubblicato.', '%d articoli pubblicati.', $count, 'mhs-rentals'),
                    $count
                )
            )
        );
    } elseif (isset($_GET['mdeangelis_bulk_drafted'])) {
        $count = absint(wp_unslash((string) $_GET['mdeangelis_bulk_drafted']));
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: %d: number of drafted posts. */
                    _n('%d articolo impostato come bozza.', '%d articoli impostati come bozza.', $count, 'mhs-rentals'),
                    $count
                )
            )
        );
    } elseif (isset($_GET['mdeangelis_bulk_converted'])) {
        $count = absint(wp_unslash((string) $_GET['mdeangelis_bulk_converted']));
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: %d: number of posts converted to Gutenberg blocks. */
                    _n('%d articolo convertito in blocchi Gutenberg.', '%d articoli convertiti in blocchi Gutenberg.', $count, 'mhs-rentals'),
                    $count
                )
            )
        );
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
}
add_action('admin_notices', 'mdeangelis_posts_bulk_action_notice');

/**
 * Safely unserialize a WXR postmeta value with allowed_classes => false.
 *
 * Handles CRLF/LF line-ending differences that can shift PHP serialized string byte lengths.
 *
 * @param string $raw Raw meta value string.
 * @return mixed
 */
function mdeangelis_post_importer_safe_unserialize(string $raw)
{
    $trimmed = trim($raw);
    if ('' === $trimmed || !is_serialized($trimmed)) {
        return $raw;
    }

    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Strictly disallowed classes for safe WXR meta import.
    $val = @unserialize($trimmed, array('allowed_classes' => false));
    if (false !== $val || 'b:0;' === $trimmed) {
        return $val;
    }

    // Retry after normalizing CRLF -> LF (common when XML files are transferred via Windows).
    $lf = str_replace("\r\n", "\n", $trimmed);
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Strictly disallowed classes.
    $val = @unserialize($lf, array('allowed_classes' => false));
    if (false !== $val) {
        return $val;
    }

    // Last-resort safe length repair for s:N:"..."; tokens inside serialized arrays.
    $repaired = preg_replace_callback(
        '/s:(\d+):"(.*?)";/s',
        static function (array $m): string {
            return 's:' . strlen($m[2]) . ':"' . $m[2] . '";';
        },
        $lf
    );
    if (is_string($repaired)) {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Strictly disallowed classes.
        $val = @unserialize($repaired, array('allowed_classes' => false));
        if (false !== $val) {
            return $val;
        }
    }

    return $raw;
}

/**
 * Sanitize allowed bilingual _mhs_i18n array recursively.
 *
 * @param mixed $value Unserialized _mhs_i18n value.
 * @return array<string,array<string,string>>
 */
function mdeangelis_post_importer_sanitize_i18n($value): array
{
    if (!is_array($value)) {
        return array();
    }

    $clean = array();
    foreach ($value as $lang => $fields) {
        $lang_key = sanitize_key((string) $lang);
        if ('' === $lang_key || !is_array($fields)) {
            continue;
        }
        $clean[$lang_key] = array();
        if (isset($fields['title'])) {
            $clean[$lang_key]['title'] = sanitize_text_field((string) $fields['title']);
        }
        if (isset($fields['content'])) {
            $clean[$lang_key]['content'] = wp_kses_post((string) $fields['content']);
        }
        if (isset($fields['excerpt'])) {
            $clean[$lang_key]['excerpt'] = sanitize_textarea_field((string) $fields['excerpt']);
        }
    }

    return $clean;
}

/**
 * Parse a WordPress WXR XML string into normalized post items.
 *
 * @param string $xml_raw Raw XML contents.
 * @return array{ok:bool,error:string,items:array<int,array<string,mixed>>}
 */
function mdeangelis_post_importer_parse_wxr(string $xml_raw): array
{
    if (!function_exists('simplexml_load_string')) {
        return array(
            'ok' => false,
            'error' => __('Estensione PHP SimpleXML non disponibile sul server.', 'mhs-rentals'),
            'items' => array(),
        );
    }

    $prev = libxml_use_internal_errors(true);
    libxml_clear_errors();
    $xml = simplexml_load_string($xml_raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    $errs = libxml_get_errors();
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    if (false === $xml || !isset($xml->channel)) {
        $msg = !empty($errs) ? trim((string) $errs[0]->message) : __('Struttura XML WXR non valida.', 'mhs-rentals');
        return array(
            'ok' => false,
            'error' => sprintf('Errore parsing XML: %s', $msg),
            'items' => array(),
        );
    }

    $ns = $xml->getNamespaces(true);
    $wp_ns = $ns['wp'] ?? 'http://wordpress.org/export/1.2/';
    $content_ns = $ns['content'] ?? 'http://purl.org/rss/1.0/modules/content/';
    $excerpt_ns = $ns['excerpt'] ?? 'http://wordpress.org/export/1.2/excerpt/';

    $items = array();
    foreach ($xml->channel->item as $node) {
        $wp = $node->children($wp_ns);
        $content = $node->children($content_ns);
        $excerpt = $node->children($excerpt_ns);

        $post_type = sanitize_key((string) ($wp->post_type ?? 'post'));
        if ('' === $post_type) {
            $post_type = 'post';
        }
        if ('post' !== $post_type) {
            continue;
        }

        $categories = array();
        $tags = array();
        foreach ($node->category as $cat_node) {
            $attrs = $cat_node->attributes();
            $domain = isset($attrs['domain']) ? (string) $attrs['domain'] : 'category';
            $slug = isset($attrs['nicename']) ? sanitize_title((string) $attrs['nicename']) : '';
            $name = sanitize_text_field((string) $cat_node);
            if ('' === $name) {
                continue;
            }
            if ('post_tag' === $domain) {
                $tags[] = $name;
            } elseif ('category' === $domain) {
                $categories[] = array(
                    'name' => $name,
                    'slug' => '' !== $slug ? $slug : sanitize_title($name),
                );
            }
        }

        $meta = array();
        if (isset($wp->postmeta)) {
            foreach ($wp->postmeta as $pm) {
                $k = trim((string) ($pm->meta_key ?? ''));
                $v = (string) ($pm->meta_value ?? '');
                if ('' !== $k) {
                    $meta[$k] = $v;
                }
            }
        }

        $items[] = array(
            'title' => sanitize_text_field((string) $node->title),
            'slug' => sanitize_title((string) ($wp->post_name ?? '')),
            'content' => (string) ($content->encoded ?? ''),
            'excerpt' => (string) ($excerpt->encoded ?? ''),
            'status' => sanitize_key((string) ($wp->status ?? 'draft')),
            'date' => sanitize_text_field((string) ($wp->post_date ?? '')),
            'categories' => $categories,
            'tags' => $tags,
            'meta' => $meta,
        );
    }

    return array(
        'ok' => true,
        'error' => '',
        'items' => $items,
    );
}

/**
 * Parse a JSON array/object export of articles into normalized post items.
 *
 * @param string $json_raw Raw JSON contents.
 * @return array{ok:bool,error:string,items:array<int,array<string,mixed>>}
 */
function mdeangelis_post_importer_parse_json(string $json_raw): array
{
    $clean = trim($json_raw);
    // Strip UTF-8 BOM if present.
    $clean = (string) preg_replace('/^\xEF\xBB\xBF/', '', $clean);
    // Strip optional Markdown code fences (```json ... ```).
    if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $clean, $m)) {
        $clean = trim($m[1]);
    }
    // Strip accidental outer double/single quotes wrapping a pasted JSON object.
    if (strlen($clean) >= 2 && (('"' === $clean[0] && '"' === $clean[strlen($clean) - 1]) || ("'" === $clean[0] && "'" === $clean[strlen($clean) - 1]))) {
        $inner = trim(substr($clean, 1, -1));
        if ('' !== $inner && ('{' === $inner[0] || '[' === $inner[0])) {
            $clean = $inner;
        }
    }

    $decoded = json_decode($clean, true);
    if (!is_array($decoded)) {
        $err = function_exists('json_last_error_msg') ? json_last_error_msg() : '';
        return array(
            'ok' => false,
            'error' => '' !== $err
                ? sprintf(__('JSON non valido (%s). Verifica virgolette e parentesi.', 'mhs-rentals'), $err)
                : __('JSON non valido.', 'mhs-rentals'),
            'items' => array(),
        );
    }

    if (isset($decoded['posts']) && is_array($decoded['posts'])) {
        $rows = $decoded['posts'];
    } elseif (isset($decoded['items']) && is_array($decoded['items'])) {
        $rows = $decoded['items'];
    } elseif (isset($decoded['title']) && is_string($decoded['title'])) {
        // Single post JSON object pasted directly.
        $rows = array($decoded);
    } else {
        $rows = $decoded;
    }

    $items = array();
    foreach ($rows as $row) {
        if (!is_array($row) || empty($row['title'])) {
            continue;
        }
        $cats = array();
        if (!empty($row['categories']) && is_array($row['categories'])) {
            foreach ($row['categories'] as $c) {
                if (is_string($c) && '' !== trim($c)) {
                    $cats[] = array('name' => sanitize_text_field($c), 'slug' => sanitize_title($c));
                } elseif (is_array($c) && !empty($c['name'])) {
                    $cats[] = array(
                        'name' => sanitize_text_field((string) $c['name']),
                        'slug' => sanitize_title((string) ($c['slug'] ?? $c['name'])),
                    );
                }
            }
        }
        $tags = array();
        if (!empty($row['tags']) && is_array($row['tags'])) {
            foreach ($row['tags'] as $t) {
                if (is_string($t) && '' !== trim($t)) {
                    $tags[] = sanitize_text_field($t);
                }
            }
        }
        $items[] = array(
            'title' => sanitize_text_field((string) $row['title']),
            'slug' => sanitize_title((string) ($row['slug'] ?? $row['title'])),
            'content' => (string) ($row['content'] ?? ''),
            'excerpt' => (string) ($row['excerpt'] ?? ''),
            'status' => sanitize_key((string) ($row['status'] ?? 'draft')),
            'date' => sanitize_text_field((string) ($row['date'] ?? '')),
            'categories' => $cats,
            'tags' => $tags,
            'meta' => isset($row['meta']) && is_array($row['meta']) ? $row['meta'] : array(),
            'featured_image' => esc_url_raw((string) ($row['featured_image'] ?? $row['image'] ?? '')),
        );
    }

    return array(
        'ok' => true,
        'error' => '',
        'items' => $items,
    );
}

/**
 * Import normalized post items into WordPress (or preview in dry-run mode).
 *
 * @param array<int,array<string,mixed>> $items   Parsed article items.
 * @param array<string,mixed>            $options Import options.
 * @return array<string,mixed>
 */
function mdeangelis_post_importer_execute(array $items, array $options): array
{
    $dry_run = !empty($options['dry_run']);
    $status_mode = (string) ($options['status_mode'] ?? 'file');
    $on_duplicate = (string) ($options['on_duplicate'] ?? 'skip');
    $author_id = max(1, (int) ($options['author_id'] ?? get_current_user_id()));
    $allowed_statuses = array('publish', 'draft', 'pending', 'private');

    $summary = array(
        'dry_run' => $dry_run,
        'created' => 0,
        'updated' => 0,
        'skipped' => 0,
        'errors' => 0,
        'rows' => array(),
    );

    foreach ($items as $item) {
        $title = trim((string) ($item['title'] ?? ''));
        $slug = sanitize_title((string) ($item['slug'] ?? ''));
        if ('' === $slug && '' !== $title) {
            $slug = sanitize_title($title);
        }
        if ('' === $title) {
            ++$summary['errors'];
            continue;
        }

        $target_status = (string) ($item['status'] ?? 'draft');
        if (in_array($status_mode, array('draft', 'publish'), true)) {
            $target_status = $status_mode;
        }
        if (!in_array($target_status, $allowed_statuses, true)) {
            $target_status = 'draft';
        }

        $existing = '' !== $slug ? get_page_by_path($slug, OBJECT, 'post') : null;
        $existing_id = ($existing instanceof WP_Post) ? (int) $existing->ID : 0;

        $meta_in = is_array($item['meta'] ?? null) ? $item['meta'] : array();
        $i18n_data = array();
        if (isset($meta_in['_mhs_i18n'])) {
            $raw_i18n = is_string($meta_in['_mhs_i18n'])
                ? mdeangelis_post_importer_safe_unserialize($meta_in['_mhs_i18n'])
                : $meta_in['_mhs_i18n'];
            $i18n_data = mdeangelis_post_importer_sanitize_i18n($raw_i18n);
        }
        $it_title = (string) ($i18n_data['it']['title'] ?? '');

        if ($existing_id > 0 && 'skip' === $on_duplicate) {
            ++$summary['skipped'];
            $summary['rows'][] = array(
                'action' => 'skip',
                'post_id' => $existing_id,
                'title' => $title,
                'it_title' => $it_title,
                'slug' => $slug,
                'status' => $target_status,
                'note' => __('Già presente (saltato)', 'mhs-rentals'),
            );
            continue;
        }

        $action_label = $existing_id > 0 ? 'update' : 'create';

        if ($dry_run) {
            if ('update' === $action_label) {
                ++$summary['updated'];
            } else {
                ++$summary['created'];
            }
            $summary['rows'][] = array(
                'action' => $action_label,
                'post_id' => $existing_id,
                'title' => $title,
                'it_title' => $it_title,
                'slug' => $slug,
                'status' => $target_status,
                'note' => 'update' === $action_label
                    ? __('Verrà aggiornato (anteprima)', 'mhs-rentals')
                    : __('Verrà creato (anteprima)', 'mhs-rentals'),
            );
            continue;
        }

        $clean_content = wp_kses_post((string) ($item['content'] ?? ''));
        if (function_exists('mdeangelis_upgrade_content_blocks') && '' !== trim($clean_content)) {
            $clean_content = mdeangelis_upgrade_content_blocks($clean_content);
        } elseif (function_exists('mdeangelis_html_to_gutenberg_blocks') && false === strpos($clean_content, '<!-- wp:')) {
            $clean_content = mdeangelis_html_to_gutenberg_blocks($clean_content);
        }

        if (!empty($i18n_data['it']['content'])) {
            $it_c = (string) $i18n_data['it']['content'];
            if (function_exists('mdeangelis_upgrade_content_blocks') && '' !== trim($it_c)) {
                $i18n_data['it']['content'] = mdeangelis_upgrade_content_blocks($it_c);
            } elseif (function_exists('mdeangelis_html_to_gutenberg_blocks') && false === strpos($it_c, '<!-- wp:')) {
                $i18n_data['it']['content'] = mdeangelis_html_to_gutenberg_blocks($it_c);
            }
        }

        $post_arr = array(
            'post_type' => 'post',
            'post_title' => $title,
            'post_name' => $slug,
            'post_content' => $clean_content,
            'post_excerpt' => sanitize_textarea_field((string) ($item['excerpt'] ?? '')),
            'post_status' => $target_status,
            'post_author' => $author_id,
        );

        $date_str = (string) ($item['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}:\d{2}$/', $date_str)) {
            $post_arr['post_date'] = $date_str;
        }

        // Preserve Gutenberg block comment delimiters (content was already sanitized via wp_kses_post above).
        kses_remove_filters();
        if ($existing_id > 0) {
            $post_arr['ID'] = $existing_id;
            $result_id = wp_update_post(wp_slash($post_arr), true);
        } else {
            $result_id = wp_insert_post(wp_slash($post_arr), true);
        }
        kses_init_filters();

        if (is_wp_error($result_id)) {
            ++$summary['errors'];
            $summary['rows'][] = array(
                'action' => 'error',
                'post_id' => $existing_id,
                'title' => $title,
                'it_title' => $it_title,
                'slug' => $slug,
                'status' => $target_status,
                'note' => $result_id->get_error_message(),
            );
            continue;
        }

        $post_id = (int) $result_id;

        // Featured image / locandina: sideload from URL, set as thumbnail and
        // prepend as first image block in the content (JSON field featured_image).
        $featured_image = esc_url_raw((string) ($item['featured_image'] ?? ''));
        if ('' !== $featured_image) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $attachment_id = media_sideload_image($featured_image, $post_id, $title, 'id');
            if (!is_wp_error($attachment_id) && (int) $attachment_id > 0) {
                set_post_thumbnail($post_id, (int) $attachment_id);
                $img_url = wp_get_attachment_url((int) $attachment_id);
                $current = (string) get_post_field('post_content', $post_id);
                if ($img_url && false === strpos($current, $img_url)) {
                    $block = '<!-- wp:image {"id":' . (int) $attachment_id . ',"sizeSlug":"large"} -->'
                        . '<figure class="wp-block-image size-large"><img src="' . esc_url($img_url) . '" alt="' . esc_attr($title) . '" class="wp-image-' . (int) $attachment_id . '"/></figure>'
                        . '<!-- /wp:image -->' . "\n\n";
                    kses_remove_filters();
                    wp_update_post(wp_slash(array('ID' => $post_id, 'post_content' => $block . $current)));
                    kses_init_filters();
                }
            }
        }

        // Categories.
        if (!empty($item['categories']) && is_array($item['categories'])) {
            $cat_ids = array();
            foreach ($item['categories'] as $cat) {
                $term = get_term_by('slug', (string) $cat['slug'], 'category');
                if (!$term) {
                    $term = get_term_by('name', (string) $cat['name'], 'category');
                }
                if ($term && !is_wp_error($term)) {
                    $cat_ids[] = (int) $term->term_id;
                } else {
                    $created_term = wp_insert_term((string) $cat['name'], 'category', array('slug' => (string) $cat['slug']));
                    if (!is_wp_error($created_term) && isset($created_term['term_id'])) {
                        $cat_ids[] = (int) $created_term['term_id'];
                    }
                }
            }
            if (!empty($cat_ids)) {
                wp_set_post_categories($post_id, $cat_ids, false);
            }
        }

        // Tags.
        if (!empty($item['tags']) && is_array($item['tags'])) {
            wp_set_post_tags($post_id, $item['tags'], false);
        }

        // Safe whitelisted postmeta (_mhs_i18n, _mhs_slug_it, _mhs_source).
        if (!empty($i18n_data)) {
            update_post_meta($post_id, '_mhs_i18n', $i18n_data);
            $shadow_id = (int) get_post_meta($post_id, '_mhs_it_post_id', true);
            if ($shadow_id > 0) {
                delete_post_meta($shadow_id, '_mhs_i18n_hash');
            }
        }
        $slug_it = '';
        if (!empty($meta_in['_mhs_slug_it'])) {
            $slug_it = sanitize_title((string) $meta_in['_mhs_slug_it']);
        } elseif (isset($meta_in['_mhs_i18n']) && is_array($meta_in['_mhs_i18n']) && !empty($meta_in['_mhs_i18n']['it']['slug'])) {
            $slug_it = sanitize_title((string) $meta_in['_mhs_i18n']['it']['slug']);
        }
        if ('' !== $slug_it) {
            update_post_meta($post_id, '_mhs_slug_it', $slug_it);
        }
        if (isset($meta_in['_mhs_source'])) {
            update_post_meta($post_id, '_mhs_source', sanitize_text_field((string) $meta_in['_mhs_source']));
        }

        if ('update' === $action_label) {
            ++$summary['updated'];
        } else {
            ++$summary['created'];
        }

        $summary['rows'][] = array(
            'action' => $action_label,
            'post_id' => $post_id,
            'title' => $title,
            'it_title' => $it_title,
            'slug' => $slug,
            'status' => $target_status,
            'note' => 'update' === $action_label ? __('Aggiornato', 'mhs-rentals') : __('Creato', 'mhs-rentals'),
        );
    }

    return $summary;
}

/**
 * Static definition of the known split EN+IT transport pairs and duplicate posts to clean up.
 *
 * @return array{
 *   pairs: array<int, array{en_slug:string, en_id:int, it_slug:string, it_id:int}>,
 *   trash_duplicates: array<int, array{slug:string, id:int, reason:string}>
 * }
 */
function mdeangelis_post_duplicate_plan(): array
{
    return array(
        'pairs' => array(
            array(
                'en_slug' => 'salerno-airport-and-the-amalfi-coast',
                'en_id' => 5072,
                'it_slug' => 'aeroporto-di-salerno-e-costiera-amalfitana',
                'it_id' => 5071,
            ),
            array(
                'en_slug' => 'shuttle-between-sorrento-and-naples-airport',
                'en_id' => 5070,
                'it_slug' => 'navetta-tra-sorrento-e-aeroporto-di-napoli',
                'it_id' => 5069,
            ),
            array(
                'en_slug' => 'travelling-from-sorrento-to-rome-by-coach',
                'en_id' => 5068,
                'it_slug' => 'da-sorrento-a-roma-in-pullman',
                'it_id' => 5067,
            ),
            array(
                'en_slug' => 'buses-on-the-sorrento-peninsula',
                'en_id' => 5066,
                'it_slug' => 'autobus-nella-penisola-sorrentina',
                'it_id' => 5065,
            ),
        ),
        'trash_duplicates' => array(
            array(
                'slug' => 'where-to-stay-sorrento-centre-or-sant-agnello',
                'id' => 5074,
                'reason' => __('Doppione EN dell’articolo #5032 (Where to Stay on the Sorrento Coast)', 'mhs-rentals'),
            ),
            array(
                'slug' => 'dove-dormire-sorrento-centro-o-sant-agnello',
                'id' => 5073,
                'reason' => __('Doppione IT dell’articolo #5032 (Dove dormire in Costiera Sorrentina)', 'mhs-rentals'),
            ),
        ),
    );
}

/**
 * Resolve a post defensively by slug first, then by fallback post ID.
 *
 * @param string $slug        Expected post slug.
 * @param int    $fallback_id Known post ID fallback.
 * @return WP_Post|null
 */
function mdeangelis_resolve_post_by_slug_or_id(string $slug, int $fallback_id): ?WP_Post
{
    if ('' !== $slug) {
        $by_slug = get_page_by_path($slug, OBJECT, 'post');
        if ($by_slug instanceof WP_Post && 'post' === $by_slug->post_type) {
            return $by_slug;
        }
    }

    if ($fallback_id > 0) {
        $by_id = get_post($fallback_id);
        if ($by_id instanceof WP_Post && 'post' === $by_id->post_type) {
            return $by_id;
        }
    }

    return null;
}

/**
 * Inspect the current status of the split EN+IT pairs and redundant duplicate posts.
 *
 * @return array{
 *   pending: int,
 *   pairs: array<int, array<string, mixed>>,
 *   trash_duplicates: array<int, array<string, mixed>>
 * }
 */
function mdeangelis_merge_duplicate_posts_inspect(): array
{
    $plan = mdeangelis_post_duplicate_plan();
    $pending = 0;
    $pairs_info = array();

    foreach ($plan['pairs'] as $pair) {
        $en_post = mdeangelis_resolve_post_by_slug_or_id($pair['en_slug'], $pair['en_id']);
        $it_post = mdeangelis_resolve_post_by_slug_or_id($pair['it_slug'], $pair['it_id']);

        $en_active = ($en_post instanceof WP_Post && 'trash' !== $en_post->post_status);
        $it_active = ($it_post instanceof WP_Post && 'trash' !== $it_post->post_status);

        $en_has_it = false;
        if ($en_active) {
            $i18n = get_post_meta((int) $en_post->ID, '_mhs_i18n', true);
            $en_has_it = is_array($i18n) && !empty($i18n['it']['content']);
        }

        if ($en_active && $it_active) {
            $state = 'pending';
            $state_label = __('Da unire (IT verrà fuso in EN e poi spostato nel Cestino)', 'mhs-rentals');
            ++$pending;
        } elseif ($en_active && $en_has_it && !$it_active) {
            $state = 'done';
            $state_label = __('Già unito (bilingue EN + IT)', 'mhs-rentals');
        } elseif ($it_active && !$en_active) {
            $state = 'warning';
            $state_label = __('Post EN non trovato o cestinato', 'mhs-rentals');
        } else {
            $state = 'done';
            $state_label = __('Nessuna azione necessaria', 'mhs-rentals');
        }

        $pairs_info[] = array(
            'en_post' => $en_post,
            'it_post' => $it_post,
            'en_fallback_id' => $pair['en_id'],
            'it_fallback_id' => $pair['it_id'],
            'en_slug' => $pair['en_slug'],
            'it_slug' => $pair['it_slug'],
            'state' => $state,
            'state_label' => $state_label,
        );
    }

    $trash_info = array();
    foreach ($plan['trash_duplicates'] as $dup) {
        $post = mdeangelis_resolve_post_by_slug_or_id($dup['slug'], $dup['id']);
        $active = ($post instanceof WP_Post && 'trash' !== $post->post_status);
        if ($active) {
            $state = 'pending';
            $state_label = __('Da spostare nel Cestino', 'mhs-rentals');
            ++$pending;
        } else {
            $state = 'done';
            $state_label = __('Già nel Cestino / non presente', 'mhs-rentals');
        }

        $trash_info[] = array(
            'post' => $post,
            'fallback_id' => $dup['id'],
            'slug' => $dup['slug'],
            'reason' => $dup['reason'],
            'state' => $state,
            'state_label' => $state_label,
        );
    }

    return array(
        'pending' => $pending,
        'pairs' => $pairs_info,
        'trash_duplicates' => $trash_info,
    );
}

/**
 * Execute the 1-click merge of the 4 EN+IT transport pairs and move redundant duplicates to Trash.
 *
 * Non-destructive: old duplicate posts are moved to Trash via wp_trash_post(), never permanently deleted.
 *
 * @return array{merged:int, trashed:int, skipped:int, messages:array<int,string>}
 */
function mdeangelis_merge_duplicate_posts_execute(): array
{
    $plan = mdeangelis_post_duplicate_plan();
    $result = array(
        'merged' => 0,
        'trashed' => 0,
        'skipped' => 0,
        'messages' => array(),
    );

    foreach ($plan['pairs'] as $pair) {
        $en_post = mdeangelis_resolve_post_by_slug_or_id($pair['en_slug'], $pair['en_id']);
        $it_post = mdeangelis_resolve_post_by_slug_or_id($pair['it_slug'], $pair['it_id']);

        if (
            !$en_post instanceof WP_Post || 'trash' === $en_post->post_status
            || !$it_post instanceof WP_Post || 'trash' === $it_post->post_status
        ) {
            ++$result['skipped'];
            continue;
        }

        $en_id = (int) $en_post->ID;
        $it_id = (int) $it_post->ID;

        $it_content = (string) $it_post->post_content;
        if (function_exists('mdeangelis_upgrade_content_blocks') && '' !== trim($it_content)) {
            $it_content = mdeangelis_upgrade_content_blocks($it_content);
        }

        $existing_i18n = get_post_meta($en_id, '_mhs_i18n', true);
        if (!is_array($existing_i18n)) {
            $existing_i18n = array();
        }

        $existing_i18n['it'] = array(
            'title' => sanitize_text_field((string) $it_post->post_title),
            'content' => wp_kses_post($it_content),
            'excerpt' => sanitize_textarea_field((string) $it_post->post_excerpt),
        );

        update_post_meta($en_id, '_mhs_i18n', $existing_i18n);
        if ('' !== trim((string) $it_post->post_name)) {
            update_post_meta($en_id, '_mhs_slug_it', sanitize_title((string) $it_post->post_name));
        }
        delete_post_meta($en_id, '_mhs_lang_only');

        // Ensure any existing Gutenberg IT shadow post re-syncs from the newly merged _mhs_i18n['it'].
        $shadow_id = (int) get_post_meta($en_id, '_mhs_it_post_id', true);
        if ($shadow_id > 0) {
            delete_post_meta($shadow_id, '_mhs_i18n_hash');
        }

        // Upgrade EN post content to clean Gutenberg blocks too if needed.
        if (function_exists('mdeangelis_upgrade_content_blocks') && '' !== trim((string) $en_post->post_content)) {
            $en_upgraded = mdeangelis_upgrade_content_blocks((string) $en_post->post_content);
            if ($en_upgraded !== (string) $en_post->post_content) {
                kses_remove_filters();
                wp_update_post(
                    wp_slash(
                        array(
                            'ID' => $en_id,
                            'post_content' => $en_upgraded,
                        )
                    )
                );
                kses_init_filters();
            }
        }

        $trashed_it = wp_trash_post($it_id);
        ++$result['merged'];
        if ($trashed_it) {
            ++$result['trashed'];
        }

        $result['messages'][] = sprintf(
            /* translators: 1: EN ID, 2: EN title, 3: IT ID. */
            __('Unito #%1$d (%2$s) con la traduzione IT di #%3$d (post #%3$d spostato nel Cestino).', 'mhs-rentals'),
            $en_id,
            (string) $en_post->post_title,
            $it_id
        );
    }

    foreach ($plan['trash_duplicates'] as $dup) {
        $post = mdeangelis_resolve_post_by_slug_or_id($dup['slug'], $dup['id']);
        if (!$post instanceof WP_Post || 'trash' === $post->post_status) {
            ++$result['skipped'];
            continue;
        }

        $pid = (int) $post->ID;
        if (wp_trash_post($pid)) {
            ++$result['trashed'];
            $result['messages'][] = sprintf(
                /* translators: 1: post ID, 2: post title. */
                __('Spostato nel Cestino il doppione #%1$d (%2$s).', 'mhs-rentals'),
                $pid,
                (string) $post->post_title
            );
        }
    }

    // Flush caches so /blog/ and /it/blog/ immediately show the cleaned-up articles.
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
    if (function_exists('do_action')) {
        do_action('litespeed_purge_all');
    }

    return $result;
}

/**
 * Show a non-intrusive reminder on Tutti gli articoli (edit.php) only while known duplicate pairs exist.
 */
function mdeangelis_posts_duplicate_cleanup_notice(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || 'edit-post' !== $screen->id) {
        return;
    }

    $inspect = mdeangelis_merge_duplicate_posts_inspect();
    if ($inspect['pending'] <= 0) {
        return;
    }

    $url = admin_url('edit.php?page=mdeangelis-import-posts#mdeangelis-merge-duplicates');
    ?>
    <div class="notice notice-warning">
        <p>
            <strong><?php esc_html_e('Articoli duplicati EN/IT rilevati:', 'mhs-rentals'); ?></strong>
            <?php
            printf(
                /* translators: %d: number of pending duplicate cleanup actions. */
                esc_html__('ci sono ancora %d voci duplicate o divise EN/IT che fanno comparire articoli italiani dentro /blog/.', 'mhs-rentals'),
                (int) $inspect['pending']
            );
            ?>
            <a href="<?php echo esc_url($url); ?>" class="button button-primary button-small" style="margin-left:8px;">
                <?php esc_html_e('Unisci e pulisci in 1 click →', 'mhs-rentals'); ?>
            </a>
        </p>
    </div>
    <?php
}
add_action('admin_notices', 'mdeangelis_posts_duplicate_cleanup_notice');

/**
 * Render the Articoli -> Importa articoli admin page.
 */
function mdeangelis_post_importer_render_page(): void
{
    if (!current_user_can('publish_posts')) {
        wp_die(esc_html__('Permessi insufficienti per importare articoli.', 'mhs-rentals'), 403);
    }

    $error = '';
    $summary = null;
    $merge_result = null;
    $pasted_json = '';
    $status_mode = 'file';
    $on_duplicate = 'skip';
    $dry_run = false;
    $author_id = get_current_user_id();

    if (isset($_POST['mdeangelis_merge_duplicates_submit']) && current_user_can('manage_options')) {
        check_admin_referer('mdeangelis_merge_duplicate_posts', 'mdeangelis_merge_nonce');
        $merge_result = mdeangelis_merge_duplicate_posts_execute();
    }

    if (isset($_POST['mdeangelis_import_posts_submit'])) {
        check_admin_referer('mdeangelis_import_posts', 'mdeangelis_import_posts_nonce');

        $status_raw = isset($_POST['status_mode']) ? sanitize_key((string) wp_unslash($_POST['status_mode'])) : 'file';
        $status_mode = in_array($status_raw, array('file', 'draft', 'publish'), true) ? $status_raw : 'file';

        $dup_raw = isset($_POST['on_duplicate']) ? sanitize_key((string) wp_unslash($_POST['on_duplicate'])) : 'skip';
        $on_duplicate = in_array($dup_raw, array('skip', 'update'), true) ? $dup_raw : 'skip';

        $dry_run = !empty($_POST['dry_run']);
        $author_id = isset($_POST['author_id']) ? absint(wp_unslash((string) $_POST['author_id'])) : get_current_user_id();
        if ($author_id <= 0 || !get_userdata($author_id)) {
            $author_id = get_current_user_id();
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw JSON parsed & sanitized field-by-field by mdeangelis_post_importer_parse_json/execute.
        $pasted_raw = isset($_POST['import_json_text']) ? trim((string) wp_unslash($_POST['import_json_text'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below (upload error, size, extension, real tmp file).
        $file = isset($_FILES['import_file']) && is_array($_FILES['import_file']) ? $_FILES['import_file'] : null;
        $has_file = ($file && !empty($file['tmp_name']) && UPLOAD_ERR_OK === (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE));

        $parsed = null;
        if ('' !== $pasted_raw) {
            if (strlen($pasted_raw) > 5 * MB_IN_BYTES) {
                $error = __('Il testo JSON incollato supera il limite massimo di 5 MB.', 'mhs-rentals');
                $pasted_json = $pasted_raw;
            } else {
                $parsed = mdeangelis_post_importer_parse_json($pasted_raw);
                if (empty($parsed['ok']) || $dry_run) {
                    $pasted_json = $pasted_raw;
                }
            }
        } elseif ($has_file) {
            if ((int) ($file['size'] ?? 0) > 5 * MB_IN_BYTES) {
                $error = __('Il file supera il limite massimo di 5 MB.', 'mhs-rentals');
            } elseif (!is_uploaded_file((string) $file['tmp_name'])) {
                $error = __('Caricamento file non valido.', 'mhs-rentals');
            } else {
                $orig_name = sanitize_file_name((string) ($file['name'] ?? ''));
                $ext = strtolower((string) pathinfo($orig_name, PATHINFO_EXTENSION));
                $raw = (string) file_get_contents((string) $file['tmp_name']);

                if ('xml' === $ext) {
                    $parsed = mdeangelis_post_importer_parse_wxr($raw);
                } elseif ('json' === $ext) {
                    $parsed = mdeangelis_post_importer_parse_json($raw);
                } else {
                    $parsed = array(
                        'ok' => false,
                        'error' => __('Formato non supportato: carica un file .xml (WXR) oppure .json.', 'mhs-rentals'),
                        'items' => array(),
                    );
                }
            }
        } else {
            $error = __('Incolla il JSON generato dall’AI nel riquadro oppure carica un file .xml / .json.', 'mhs-rentals');
        }

        if ('' === $error && is_array($parsed)) {
            if (empty($parsed['ok'])) {
                $error = (string) ($parsed['error'] ?? __('Errore nella lettura del contenuto.', 'mhs-rentals'));
            } elseif (empty($parsed['items'])) {
                $error = __('Nessun articolo trovato nel JSON o file fornito.', 'mhs-rentals');
            } else {
                $summary = mdeangelis_post_importer_execute(
                    $parsed['items'],
                    array(
                        'dry_run' => $dry_run,
                        'status_mode' => $status_mode,
                        'on_duplicate' => $on_duplicate,
                        'author_id' => $author_id,
                    )
                );
                if (!$dry_run && ((int) $summary['created'] > 0 || (int) $summary['updated'] > 0)) {
                    if (function_exists('wp_cache_flush')) {
                        wp_cache_flush();
                    }
                    if (function_exists('do_action')) {
                        do_action('litespeed_purge_all');
                    }
                }
            }
        }
    }

    $dup_inspect = mdeangelis_merge_duplicate_posts_inspect();

    $authors = get_users(
        array(
            'capability__in' => array('edit_posts'),
            'fields' => array('ID', 'display_name', 'user_login'),
        )
    );
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline"><?php esc_html_e('Importa articoli', 'mhs-rentals'); ?></h1>
        <a href="<?php echo esc_url(admin_url('edit.php')); ?>" class="page-title-action">
            <?php esc_html_e('Torna a Tutti gli articoli', 'mhs-rentals'); ?>
        </a>
        <hr class="wp-header-end">

        <?php if (is_array($merge_result)) : ?>
            <div class="notice notice-success">
                <p>
                    <strong><?php esc_html_e('Pulizia e unione articoli bilingui completata!', 'mhs-rentals'); ?></strong>
                    <?php
                    printf(
                        /* translators: 1: merged pairs, 2: trashed posts. */
                        esc_html__('Coppie EN+IT unite: %1$d | Duplicati spostati nel Cestino: %2$d.', 'mhs-rentals'),
                        (int) $merge_result['merged'],
                        (int) $merge_result['trashed']
                    );
                    ?>
                </p>
                <?php if (!empty($merge_result['messages'])) : ?>
                    <ul style="margin:6px 0 6px 18px;list-style:disc;">
                        <?php foreach ($merge_result['messages'] as $msg) : ?>
                            <li><?php echo esc_html($msg); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p>
                    <a href="<?php echo esc_url(home_url('/blog/')); ?>" target="_blank" rel="noopener" class="button button-small">
                        <?php esc_html_e('Verifica /blog/ (EN) ↗', 'mhs-rentals'); ?>
                    </a>
                    <a href="<?php echo esc_url(home_url('/it/blog/')); ?>" target="_blank" rel="noopener" class="button button-small" style="margin-left:6px;">
                        <?php esc_html_e('Verifica /it/blog/ (IT) ↗', 'mhs-rentals'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('edit.php?post_status=trash&post_type=post')); ?>" class="button button-small" style="margin-left:6px;">
                        <?php esc_html_e('Apri Cestino (recuperabile)', 'mhs-rentals'); ?>
                    </a>
                </p>
            </div>
        <?php endif; ?>

        <?php if ($dup_inspect['pending'] > 0 && current_user_can('manage_options')) : ?>
        <div id="mdeangelis-merge-duplicates" class="card" style="max-width:68rem;padding:16px 20px;margin:14px 0 20px;border-left:4px solid #d63638;">
            <h2 style="margin-top:0;">
                <?php esc_html_e('Unisci articoli duplicati EN + IT (1-click)', 'mhs-rentals'); ?>
            </h2>
            <p style="max-width:78ch;">
                <?php esc_html_e('Unisce automaticamente le 4 coppie di guide trasporti (copiando la traduzione Italiana dentro il post Inglese in blocchi Gutenberg e spostando i vecchi post IT nel Cestino) e sposta nel Cestino il doppione #5074/#5073 (mantenendo #5032). Nessun articolo viene eliminato definitivamente: tutti i duplicati restano recuperabili nel Cestino.', 'mhs-rentals'); ?>
            </p>
            <table class="widefat striped" style="margin:10px 0 14px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Articolo principale (EN)', 'mhs-rentals'); ?></th>
                        <th><?php esc_html_e('Post IT da unire / Cestinare', 'mhs-rentals'); ?></th>
                        <th><?php esc_html_e('Stato attuale', 'mhs-rentals'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dup_inspect['pairs'] as $row) : ?>
                        <?php
                        $en_p = $row['en_post'];
                        $it_p = $row['it_post'];
                        $badge_color = 'pending' === $row['state'] ? '#b32d2e' : ('done' === $row['state'] ? '#007017' : '#996800');
                        ?>
                        <tr>
                            <td>
                                <strong>#<?php echo esc_html((string) ($en_p instanceof WP_Post ? $en_p->ID : $row['en_fallback_id'])); ?></strong>
                                — <?php echo esc_html($en_p instanceof WP_Post ? (string) $en_p->post_title : (string) $row['en_slug']); ?>
                            </td>
                            <td>
                                <strong>#<?php echo esc_html((string) ($it_p instanceof WP_Post ? $it_p->ID : $row['it_fallback_id'])); ?></strong>
                                — <?php echo esc_html($it_p instanceof WP_Post ? (string) $it_p->post_title : (string) $row['it_slug']); ?>
                            </td>
                            <td style="color:<?php echo esc_attr($badge_color); ?>;font-weight:600;">
                                <?php echo esc_html((string) $row['state_label']); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($dup_inspect['trash_duplicates'] as $dup_row) : ?>
                        <?php
                        $dp = $dup_row['post'];
                        $badge_color = 'pending' === $dup_row['state'] ? '#b32d2e' : '#007017';
                        ?>
                        <tr>
                            <td>
                                <strong>#<?php echo esc_html((string) ($dp instanceof WP_Post ? $dp->ID : $dup_row['fallback_id'])); ?></strong>
                                — <?php echo esc_html($dp instanceof WP_Post ? (string) $dp->post_title : (string) $dup_row['slug']); ?>
                            </td>
                            <td><?php echo esc_html((string) $dup_row['reason']); ?></td>
                            <td style="color:<?php echo esc_attr($badge_color); ?>;font-weight:600;">
                                <?php echo esc_html((string) $dup_row['state_label']); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post">
                <?php wp_nonce_field('mdeangelis_merge_duplicate_posts', 'mdeangelis_merge_nonce'); ?>
                <button type="submit" name="mdeangelis_merge_duplicates_submit" value="1" class="button button-primary button-large">
                    <?php esc_html_e('Unisci le 4 coppie EN+IT e sposta i doppioni nel Cestino', 'mhs-rentals'); ?>
                </button>
            </form>
        </div>
        <?php endif; ?>

        <p style="max-width:76ch;">
            <?php esc_html_e('Incolla direttamente il JSON generato dall’AI (ChatGPT / Claude / Gemini) oppure carica un file .xml (WordPress WXR) o .json. L’importer crea automaticamente articoli bilingui EN + IT in blocchi Gutenberg WordPress 7.2.', 'mhs-rentals'); ?>
        </p>

        <?php if ('' !== $error) : ?>
            <div class="notice notice-error">
                <p><?php echo esc_html($error); ?></p>
            </div>
        <?php endif; ?>

        <?php if (is_array($summary)) : ?>
            <div class="notice notice-<?php echo (int) $summary['errors'] > 0 ? 'warning' : 'success'; ?>">
                <p>
                    <strong><?php echo !empty($summary['dry_run']) ? esc_html__('Anteprima (Dry run — nessuna modifica salvata):', 'mhs-rentals') : esc_html__('Importazione completata:', 'mhs-rentals'); ?></strong>
                    <?php
                    printf(
                        /* translators: 1: created, 2: updated, 3: skipped, 4: errors. */
                        esc_html__('Creati: %1$d | Aggiornati: %2$d | Saltati: %3$d | Errori: %4$d', 'mhs-rentals'),
                        (int) $summary['created'],
                        (int) $summary['updated'],
                        (int) $summary['skipped'],
                        (int) $summary['errors']
                    );
                    ?>
                </p>
            </div>

            <?php if (!empty($summary['rows'])) : ?>
                <table class="widefat striped" style="max-width:68rem;margin:12px 0 20px;">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Azione', 'mhs-rentals'); ?></th>
                            <th><?php esc_html_e('Titolo (EN)', 'mhs-rentals'); ?></th>
                            <th><?php esc_html_e('Titolo (IT — _mhs_i18n)', 'mhs-rentals'); ?></th>
                            <th><?php esc_html_e('Slug', 'mhs-rentals'); ?></th>
                            <th><?php esc_html_e('Stato', 'mhs-rentals'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary['rows'] as $row) : ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) $row['note']); ?></strong></td>
                                <td>
                                    <?php if (!empty($row['post_id']) && empty($summary['dry_run'])) : ?>
                                        <a href="<?php echo esc_url(get_edit_post_link((int) $row['post_id'], 'raw')); ?>">
                                            <?php echo esc_html((string) $row['title']); ?>
                                        </a>
                                    <?php else : ?>
                                        <?php echo esc_html((string) $row['title']); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html('' !== (string) $row['it_title'] ? (string) $row['it_title'] : '—'); ?></td>
                                <td><code><?php echo esc_html((string) $row['slug']); ?></code></td>
                                <td><code><?php echo esc_html((string) $row['status']); ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>

        <div class="card" style="max-width:68rem;padding:16px 20px;">
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('mdeangelis_import_posts', 'mdeangelis_import_posts_nonce'); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="mdeangelis-import-json"><?php esc_html_e('Incolla JSON dall’AI', 'mhs-rentals'); ?></label>
                            </th>
                            <td>
                                <textarea
                                    id="mdeangelis-import-json"
                                    name="import_json_text"
                                    rows="10"
                                    class="large-text code"
                                    placeholder='{"posts":[{"title":"English title","slug":"english-slug","status":"draft","categories":["Guide trasporti"],"excerpt":"...","content":"<p>...</p>","meta":{"_mhs_slug_it":"slug-it","_mhs_i18n":{"it":{"title":"Titolo IT","excerpt":"...","content":"<p>...</p>"}}}}]}'
                                ><?php echo esc_textarea($pasted_json); ?></textarea>
                                <p class="description">
                                    <?php esc_html_e('Copia e incolla qui il JSON generato da ChatGPT, Claude o Gemini (anche se racchiuso tra ```json ... ```). Supporta sia {"posts":[...]} che un singolo articolo {...}.', 'mhs-rentals'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="mdeangelis-import-file"><?php esc_html_e('Oppure carica file (.xml / .json)', 'mhs-rentals'); ?></label>
                            </th>
                            <td>
                                <input type="file" id="mdeangelis-import-file" name="import_file" accept=".xml,.json,application/xml,text/xml,application/json">
                                <p class="description"><?php esc_html_e('Usato se il riquadro JSON sopra è vuoto. Supporta WordPress WXR 1.2 (.xml) e file .json (max 5 MB).', 'mhs-rentals'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="mdeangelis-status-mode"><?php esc_html_e('Stato pubblicazione', 'mhs-rentals'); ?></label>
                            </th>
                            <td>
                                <select id="mdeangelis-status-mode" name="status_mode">
                                    <option value="file" <?php selected($status_mode, 'file'); ?>><?php esc_html_e('Mantieni lo stato indicato nel file', 'mhs-rentals'); ?></option>
                                    <option value="draft" <?php selected($status_mode, 'draft'); ?>><?php esc_html_e('Importa tutti come Bozza', 'mhs-rentals'); ?></option>
                                    <option value="publish" <?php selected($status_mode, 'publish'); ?>><?php esc_html_e('Pubblica subito tutti gli articoli', 'mhs-rentals'); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="mdeangelis-on-duplicate"><?php esc_html_e('Se lo slug esiste già', 'mhs-rentals'); ?></label>
                            </th>
                            <td>
                                <select id="mdeangelis-on-duplicate" name="on_duplicate">
                                    <option value="skip" <?php selected($on_duplicate, 'skip'); ?>><?php esc_html_e('Salta (non sovrascrivere gli articoli esistenti)', 'mhs-rentals'); ?></option>
                                    <option value="update" <?php selected($on_duplicate, 'update'); ?>><?php esc_html_e('Aggiorna titolo, contenuto e traduzioni IT', 'mhs-rentals'); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="mdeangelis-author-id"><?php esc_html_e('Autore articoli', 'mhs-rentals'); ?></label>
                            </th>
                            <td>
                                <select id="mdeangelis-author-id" name="author_id">
                                    <?php foreach ($authors as $u) : ?>
                                        <option value="<?php echo esc_attr((string) $u->ID); ?>" <?php selected($author_id, (int) $u->ID); ?>>
                                            <?php echo esc_html($u->display_name . ' (' . $u->user_login . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Modalità anteprima', 'mhs-rentals'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="dry_run" value="1" <?php checked($dry_run); ?>>
                                    <?php esc_html_e('Esegui prima un’anteprima (Dry run) senza salvare nulla nel database', 'mhs-rentals'); ?>
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p>
                    <button type="submit" name="mdeangelis_import_posts_submit" value="1" class="button button-primary button-large">
                        <?php esc_html_e('Avvia importazione articoli', 'mhs-rentals'); ?>
                    </button>
                    <a href="<?php echo esc_url(admin_url('admin.php?import=wordpress')); ?>" class="button" style="margin-left:8px;">
                        <?php esc_html_e('Apri WordPress Importer classico', 'mhs-rentals'); ?>
                    </a>
                </p>
            </form>
        </div>

        <?php
        $ai_prompt = "Agisci come redattore editoriale e SEO specialist per https://www.myhomesorrento.com/ (case vacanza gestite direttamente da host locali a Sorrento, Sant'Agnello e Capri).\n\n"
            . "Scrivi l'articolo richiesto in formato JSON valido compatibile con l'importer bilingue di myhomesorrento.com.\n\n"
            . "REGOLE OBBLIGATORIE:\n"
            . "1. 1 solo oggetto per articolo (MAI separare EN e IT in due post diversi): title, slug, excerpt e content principali sono in Inglese (EN); la traduzione completa in Italiano va dentro meta._mhs_i18n.it (title, excerpt, content) + meta._mhs_slug_it.\n"
            . "2. NON aggiungere tag lingua (Italiano/English).\n"
            . "3. Usa SOLO HTML semantico pulito: <p>, <h2>, <h3>, <ul><li>, <ol><li>, <strong>, <a href=\"...\">, <blockquote><p>...</p></blockquote> (niente <div> o CSS inline).\n"
            . "4. Organizza il testo con 4-7 sezioni <h2> chiare (usate nell'indice) e usa link interni canonici https://www.myhomesorrento.com/rentals/ (EN) e https://www.myhomesorrento.com/it/affitti/ (IT).\n"
            . "5. Imposta \"status\": \"draft\" e restituisci SOLO JSON valido pronto da copiare e incollare.\n\n"
            . "SCHEMA JSON:\n"
            . "{\n"
            . "  \"posts\": [\n"
            . "    {\n"
            . "      \"title\": \"English SEO title\",\n"
            . "      \"slug\": \"english-url-slug\",\n"
            . "      \"status\": \"draft\",\n"
            . "      \"categories\": [\"Guide trasporti\"],\n"
            . "      \"excerpt\": \"Short English summary (140-160 chars).\",\n"
            . "      \"content\": \"<p>English intro...</p><h2>First section</h2><p>...</p>\",\n"
            . "      \"meta\": {\n"
            . "        \"_mhs_slug_it\": \"slug-italiano\",\n"
            . "        \"_mhs_i18n\": {\n"
            . "          \"it\": {\n"
            . "            \"title\": \"Titolo SEO in italiano\",\n"
            . "            \"excerpt\": \"Riassunto breve in italiano (140-160 caratteri).\",\n"
            . "            \"content\": \"<p>Introduzione in italiano...</p><h2>Prima sezione</h2><p>...</p>\"\n"
            . "          }\n"
            . "        }\n"
            . "      }\n"
            . "    }\n"
            . "  ]\n"
            . "}\n\n"
            . "ARGOMENTO DA SCRIVERE:\n[Inserisci qui l'argomento]";
        ?>
        <details class="card" style="max-width:68rem;padding:14px 20px;margin-top:18px;">
            <summary style="cursor:pointer;font-weight:700;font-size:14px;">
                <?php esc_html_e('Prompt pronto da dare all’AI (ChatGPT / Claude / Gemini) — clicca per aprire e copiare', 'mhs-rentals'); ?>
            </summary>
            <p style="margin:10px 0 8px;">
                <button type="button" class="button button-secondary" id="mdeangelis-copy-ai-prompt">
                    <?php esc_html_e('Copia prompt AI', 'mhs-rentals'); ?>
                </button>
                <span id="mdeangelis-copy-ai-status" style="margin-left:8px;color:#007017;font-weight:600;"></span>
            </p>
            <textarea id="mdeangelis-ai-prompt-box" rows="12" readonly class="large-text code"><?php echo esc_textarea($ai_prompt); ?></textarea>
        </details>
        <script>
        (function () {
            var btn = document.getElementById('mdeangelis-copy-ai-prompt');
            var box = document.getElementById('mdeangelis-ai-prompt-box');
            var status = document.getElementById('mdeangelis-copy-ai-status');
            if (!btn || !box) { return; }
            btn.addEventListener('click', function () {
                var txt = box.value || '';
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(txt).then(function () {
                        if (status) { status.textContent = 'Prompt copiato negli appunti!'; }
                    });
                } else {
                    box.select();
                    document.execCommand('copy');
                    if (status) { status.textContent = 'Prompt copiato negli appunti!'; }
                }
            });
        })();
        </script>
    </div>
    <?php
}