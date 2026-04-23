<?php

if (! defined('ABSPATH')) {
    exit;
}

final class CTNFS_Sync_Service
{
    private const META_CT_POST_ID = '_ctnfs_ct_post_id';
    private const META_LAST_SYNC_HASH = '_ctnfs_last_sync_hash';
    private const META_LAST_ERROR = '_ctnfs_last_error';
    private const META_SYNCED_IMAGES = '_ctnfs_synced_images';
    private const LOCK_PREFIX = 'ctnfs_sync_lock_';

    private CTNFS_ChurchTools_Client $client;
    private CTNFS_Markdown_Converter $markdown_converter;

    public function __construct(CTNFS_ChurchTools_Client $client)
    {
        $this->client = $client;
        $this->markdown_converter = new CTNFS_Markdown_Converter();
    }

    public function handle_transition(string $new_status, string $old_status, WP_Post $post): void
    {
        if ($new_status !== 'publish') {
            return;
        }

        if ($old_status === 'publish') {
            return;
        }

        $this->sync_post($post->ID);
    }

    public function handle_save(int $post_id, WP_Post $post, bool $update): void
    {
        if (! $update || $post->post_status !== 'publish') {
            return;
        }

        $this->sync_post($post_id);
    }

    private function sync_post(int $post_id): void
    {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        $post = get_post($post_id);
        if (! $post instanceof WP_Post || $post->post_type !== 'post') {
            return;
        }

        $settings = wp_parse_args(get_option(CTNFS_OPTION_KEY, []), [
            'category_id'      => 0,
            'group_id'         => 0,
            'post_visibility'  => 'group_visible',
            'include_featured' => true,
        ]);

        if (! $this->client->is_configured() || (int) $settings['category_id'] < 1 || (int) $settings['group_id'] < 1) {
            return;
        }

        if (! has_category((int) $settings['category_id'], $post)) {
            return;
        }

        $lock_key = self::LOCK_PREFIX . $post_id;
        if (get_transient($lock_key)) {
            return;
        }

        set_transient($lock_key, '1', 60);

        try {
            $this->perform_sync($post, $settings);
            delete_post_meta($post_id, self::META_LAST_ERROR);
        } catch (Throwable $throwable) {
            update_post_meta($post_id, self::META_LAST_ERROR, $throwable->getMessage());
            error_log('[CTNFS] Sync failed for post ' . $post_id . ': ' . $throwable->getMessage());
        } finally {
            delete_transient($lock_key);
        }
    }

    private function perform_sync(WP_Post $post, array $settings): void
    {
        $markdown = $this->build_markdown($post);
        $image_ids = $this->collect_or_upload_image_ids($post, ! empty($settings['include_featured']));
        $payload = [
            'title'          => wp_trim_words(html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8'), 20, '...'),
            'content'        => $markdown !== '' ? $markdown : null,
            'groupId'        => (int) $settings['group_id'],
            'visibility'     => (string) $settings['post_visibility'],
            'imageIds'       => $image_ids,
        ];

        $sync_hash = md5(wp_json_encode([
            'payload' => $payload,
        ]));

        $last_hash = (string) get_post_meta($post->ID, self::META_LAST_SYNC_HASH, true);
        $ct_post_id = (int) get_post_meta($post->ID, self::META_CT_POST_ID, true);

        if ($sync_hash === $last_hash && $ct_post_id > 0) {
            return;
        }

        if ($ct_post_id > 0) {
            $this->client->update_post($ct_post_id, $payload);
        } else {
            $response = $this->client->create_post($payload);
            $ct_post_id = (int) ($response['id'] ?? 0);
            if ($ct_post_id < 1) {
                throw new RuntimeException('ChurchTools hat keine Post-ID zurueckgegeben.');
            }
            update_post_meta($post->ID, self::META_CT_POST_ID, $ct_post_id);
        }

        update_post_meta($post->ID, self::META_LAST_SYNC_HASH, $sync_hash);
    }

    private function build_markdown(WP_Post $post): string
    {
        $content = apply_filters('the_content', $post->post_content);
        $markdown = $this->markdown_converter->convert($content);

        return $markdown;
    }

    private function collect_or_upload_image_ids(WP_Post $post, bool $include_featured): array
    {
        $image_sources = $this->collect_image_sources($post, $include_featured);
        if ($image_sources === []) {
            return [];
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $synced_images = get_post_meta($post->ID, self::META_SYNCED_IMAGES, true);
        if (! is_array($synced_images)) {
            $synced_images = [];
        }

        $image_ids = [];

        foreach ($image_sources as $image_source) {
            $url = $image_source['url'];
            if (isset($synced_images[$url]['id'])) {
                $image_ids[] = (int) $synced_images[$url]['id'];
                continue;
            }

            $temp_file = download_url($image_source['url'], 30);
            if (is_wp_error($temp_file)) {
                throw new RuntimeException('Bild konnte nicht geladen werden: ' . $temp_file->get_error_message());
            }

            try {
                $response = $this->client->upload_unknown_file($temp_file, $image_source['filename']);
                $uploaded = is_array($response['data'] ?? null) ? $response['data'] : [];
                $uploaded_file = $uploaded[0] ?? null;
                $image_id = (int) ($uploaded_file['id'] ?? 0);

                if ($image_id < 1) {
                    throw new RuntimeException('ChurchTools hat keine Bild-ID zurueckgegeben.');
                }

                $synced_images[$url] = [
                    'id'       => $image_id,
                    'filename' => $image_source['filename'],
                ];
                $image_ids[] = $image_id;
            } finally {
                wp_delete_file($temp_file);
            }
        }

        $current_urls = wp_list_pluck($image_sources, 'url');
        $synced_images = array_intersect_key($synced_images, array_flip($current_urls));
        update_post_meta($post->ID, self::META_SYNCED_IMAGES, $synced_images);

        return array_values(array_unique(array_filter(array_map('intval', $image_ids))));
    }

    private function collect_image_sources(WP_Post $post, bool $include_featured): array
    {
        $sources = [];
        $seen_urls = [];

        $content = apply_filters('the_content', $post->post_content);
        if (! is_string($content) || $content === '') {
            $content = (string) $post->post_content;
        }

        if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches)) {
            foreach ($matches[1] as $url) {
                $url = html_entity_decode((string) $url, ENT_QUOTES, 'UTF-8');
                if ($url === '' || in_array($url, $seen_urls, true)) {
                    continue;
                }

                $sources[] = [
                    'url'      => $url,
                    'filename' => $this->resolve_filename($url, null),
                ];
                $seen_urls[] = $url;
            }
        }

        if ($include_featured) {
            $thumbnail_id = get_post_thumbnail_id($post);
            if ($thumbnail_id) {
                $featured_url = wp_get_attachment_image_url($thumbnail_id, 'full');
                if ($featured_url && ! in_array($featured_url, $seen_urls, true)) {
                    $sources[] = [
                        'url'      => $featured_url,
                        'filename' => $this->resolve_filename($featured_url, $thumbnail_id),
                    ];
                    $seen_urls[] = $featured_url;
                }
            }
        }

        return $sources;
    }

    private function resolve_filename(string $url, ?int $attachment_id): string
    {
        if ($attachment_id) {
            $file = get_attached_file($attachment_id);
            if (is_string($file) && $file !== '') {
                return wp_basename($file);
            }
        }

        $path = wp_parse_url($url, PHP_URL_PATH);
        if (is_string($path) && $path !== '') {
            $basename = wp_basename($path);
            if ($basename !== '') {
                return sanitize_file_name($basename);
            }
        }

        return 'image-' . md5($url) . '.jpg';
    }
}
