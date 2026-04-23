<?php

if (! defined('ABSPATH')) {
    exit;
}

final class CTNFS_Plugin
{
    private const MENU_SLUG = 'ctnfs-settings';
    private const SETTINGS_GROUP = 'ctnfs_settings_group';

    private static ?self $instance = null;

    private CTNFS_Sync_Service $sync_service;

    public static function bootstrap(): void
    {
        if (self::$instance instanceof self) {
            return;
        }

        self::$instance = new self();
    }

    private function __construct()
    {
        $this->sync_service = new CTNFS_Sync_Service(new CTNFS_ChurchTools_Client());

        add_action('admin_menu', [$this, 'register_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_notices', [$this, 'render_admin_notices']);
        add_action('transition_post_status', [$this->sync_service, 'handle_transition'], 10, 3);
        add_action('save_post_post', [$this->sync_service, 'handle_save'], 20, 3);
    }

    public function register_admin_menu(): void
    {
        add_options_page(
            __('ChurchTools Newsfeed Sync', 'churchtools-newsfeed-sync'),
            __('ChurchTools Newsfeed Sync', 'churchtools-newsfeed-sync'),
            'manage_options',
            self::MENU_SLUG,
            [$this, 'render_settings_page']
        );
    }

    public function register_settings(): void
    {
        register_setting(
            self::SETTINGS_GROUP,
            CTNFS_OPTION_KEY,
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'default'           => $this->default_settings(),
            ]
        );

        add_settings_section(
            'ctnfs_general',
            __('Allgemein', 'churchtools-newsfeed-sync'),
            function (): void {
                echo '<p>' . esc_html__('Posts aus der gewählten WordPress-Kategorie werden beim Veröffentlichen automatisch in ChurchTools erstellt oder bei späteren Änderungen aktualisiert.', 'churchtools-newsfeed-sync') . '</p>';
            },
            self::MENU_SLUG
        );

        $fields = [
            'churchtools_url'   => __('ChurchTools URL', 'churchtools-newsfeed-sync'),
            'login_token'       => __('Login-Token', 'churchtools-newsfeed-sync'),
            'category_id'       => __('WordPress-Kategorie', 'churchtools-newsfeed-sync'),
            'group_id'          => __('ChurchTools-Gruppe', 'churchtools-newsfeed-sync'),
            'post_visibility'   => __('Sichtbarkeit', 'churchtools-newsfeed-sync'),
            'include_featured'  => __('Beitragsbild mitsenden', 'churchtools-newsfeed-sync'),
        ];

        foreach ($fields as $field => $label) {
            add_settings_field(
                $field,
                $label,
                [$this, 'render_field'],
                self::MENU_SLUG,
                'ctnfs_general',
                ['field' => $field]
            );
        }
    }

    public function sanitize_settings(array $input): array
    {
        $current = $this->read_settings();

        $settings = [
            'churchtools_url'  => isset($input['churchtools_url']) ? esc_url_raw(trim((string) $input['churchtools_url'])) : '',
            'login_token'      => isset($input['login_token']) ? trim(sanitize_text_field((string) $input['login_token'])) : '',
            'category_id'      => isset($input['category_id']) ? (int) $input['category_id'] : 0,
            'group_id'         => isset($input['group_id']) ? (int) $input['group_id'] : 0,
            'post_visibility'  => isset($input['post_visibility']) ? sanitize_key((string) $input['post_visibility']) : 'group_visible',
            'include_featured' => ! empty($input['include_featured']),
            'group_cache'      => $current['group_cache'] ?? [],
        ];

        if (! in_array($settings['post_visibility'], ['group_intern', 'group_visible'], true)) {
            $settings['post_visibility'] = 'group_visible';
        }

        if (! empty($settings['churchtools_url']) && ! empty($settings['login_token'])) {
            try {
                $client = new CTNFS_ChurchTools_Client($settings['churchtools_url'], $settings['login_token']);
                $settings['group_cache'] = $client->get_post_groups();
                add_settings_error('ctnfs_messages', 'ctnfs_groups_loaded', __('ChurchTools-Verbindung erfolgreich geprüft und Gruppenliste aktualisiert.', 'churchtools-newsfeed-sync'), 'updated');
            } catch (RuntimeException $exception) {
                add_settings_error('ctnfs_messages', 'ctnfs_groups_failed', sprintf(__('ChurchTools-Verbindung fehlgeschlagen: %s', 'churchtools-newsfeed-sync'), $exception->getMessage()));
            }
        }

        return $settings;
    }

    public function render_settings_page(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('ChurchTools Newsfeed Sync', 'churchtools-newsfeed-sync') . '</h1>';
        echo '<form action="options.php" method="post">';
        settings_fields(self::SETTINGS_GROUP);
        do_settings_sections(self::MENU_SLUG);
        submit_button();
        echo '</form>';
        echo '</div>';
    }

    public function render_admin_notices(): void
    {
        settings_errors('ctnfs_messages');
    }

    public function render_field(array $args): void
    {
        $settings = $this->read_settings();
        $field = $args['field'];
        $name = CTNFS_OPTION_KEY . '[' . $field . ']';

        switch ($field) {
            case 'churchtools_url':
                printf(
                    '<input type="url" class="regular-text" name="%1$s" value="%2$s" placeholder="https://example.church.tools" />',
                    esc_attr($name),
                    esc_attr((string) $settings['churchtools_url'])
                );
                break;

            case 'login_token':
                printf(
                    '<input type="password" class="regular-text" name="%1$s" value="%2$s" autocomplete="off" />',
                    esc_attr($name),
                    esc_attr((string) $settings['login_token'])
                );
                echo '<p class="description">' . esc_html__('Es wird ein ChurchTools Login-Token benötigt, nicht Benutzername/Passwort.', 'churchtools-newsfeed-sync') . '</p>';
                break;

            case 'category_id':
                $categories = get_categories(['hide_empty' => false]);
                echo '<select name="' . esc_attr($name) . '">';
                echo '<option value="0">' . esc_html__('Bitte wählen', 'churchtools-newsfeed-sync') . '</option>';
                foreach ($categories as $category) {
                    printf(
                        '<option value="%1$d" %2$s>%3$s</option>',
                        (int) $category->term_id,
                        selected((int) $settings['category_id'], (int) $category->term_id, false),
                        esc_html($category->name)
                    );
                }
                echo '</select>';
                break;

            case 'group_id':
                $groups = is_array($settings['group_cache']) ? $settings['group_cache'] : [];
                echo '<select name="' . esc_attr($name) . '">';
                echo '<option value="0">' . esc_html__('Bitte erst URL und Token speichern', 'churchtools-newsfeed-sync') . '</option>';
                foreach ($groups as $group) {
                    $group_id = (int) ($group['group']['domainIdentifier'] ?? 0);
                    $role = (string) ($group['roleName'] ?? '');
                    $title = (string) ($group['group']['title'] ?? '');
                    if ($group_id < 1 || $title === '') {
                        continue;
                    }

                    $label = $title;
                    if ($role !== '') {
                        $label .= ' (' . $role . ')';
                    }

                    printf(
                        '<option value="%1$d" %2$s>%3$s</option>',
                        $group_id,
                        selected((int) $settings['group_id'], $group_id, false),
                        esc_html($label)
                    );
                }
                echo '</select>';
                echo '<p class="description">' . esc_html__('Angezeigt werden die ChurchTools-Gruppen aus "Person kann in diesen Gruppen posten".', 'churchtools-newsfeed-sync') . '</p>';
                break;

            case 'post_visibility':
                echo '<select name="' . esc_attr($name) . '">';
                printf('<option value="group_visible" %s>%s</option>', selected($settings['post_visibility'], 'group_visible', false), esc_html__('Für Gruppenmitglieder sichtbar', 'churchtools-newsfeed-sync'));
                printf('<option value="group_intern" %s>%s</option>', selected($settings['post_visibility'], 'group_intern', false), esc_html__('Nur intern', 'churchtools-newsfeed-sync'));
                echo '</select>';
                break;

            case 'include_featured':
                printf(
                    '<label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>',
                    esc_attr($name),
                    checked(! empty($settings[$field]), true, false),
                    esc_html(__('Featured Image zusätzlich als Anhang berücksichtigen', 'churchtools-newsfeed-sync'))
                );
                break;
        }
    }

    private function read_settings(): array
    {
        return wp_parse_args(get_option(CTNFS_OPTION_KEY, []), $this->default_settings());
    }

    private function default_settings(): array
    {
        return [
            'churchtools_url'  => '',
            'login_token'      => '',
            'category_id'      => 0,
            'group_id'         => 0,
            'post_visibility'  => 'group_visible',
            'include_featured' => true,
            'group_cache'      => [],
        ];
    }
}
