<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Applies record-level import rules.
 * For each mapped record, it decides whether to insert, skip, or update an existing post.
 * It also returns standardized counters and a structured log entry.
 */
class XML_Cleaner_Post_Processor
{
    /**
     * XML record mapping helper.
     *
     * @var XML_Cleaner_XML_Record_Mapper
     */
    private $record_mapper;

    /**
     * Plugin config helper.
     *
     * @var XML_Cleaner_Config
     */
    private $config;

    /**
     * @param XML_Cleaner_XML_Record_Mapper|null $record_mapper XML mapper dependency.
     * @param XML_Cleaner_Config|null            $config Config dependency.
     */
    public function __construct($record_mapper = null, $config = null)
    {
        $this->record_mapper = $record_mapper instanceof XML_Cleaner_XML_Record_Mapper
            ? $record_mapper
            : new XML_Cleaner_XML_Record_Mapper();

        $this->config = $config instanceof XML_Cleaner_Config
            ? $config
            : new XML_Cleaner_Config();
    }

    /**
     * Process one normalized record into WordPress.
     * The method resolves duplicates, writes post/meta when needed, and reports one step result.
     *
     * @param array  $record Serialized record payload.
     * @param string $post_type Target post type.
     * @return array
     */
    public function process_import_record(array $record, string $post_type = ''): array
    {
        $resolved_post_type = $post_type !== '' && post_type_exists($post_type)
            ? $post_type
            : $this->config->get_target_post_type();

        $parsed = $this->record_mapper->parse_record($record);
        
        if (is_wp_error($parsed)) {
            return $this->failed_result($parsed->get_error_message());
        }

        $existing = get_posts([
            'post_type' => $resolved_post_type,
            'post_status' => 'any',
            'meta_key' => $parsed['meta_key'],
            'meta_value' => $parsed['external_id'],
            'fields' => 'ids',
            'posts_per_page' => 1,
        ]);

        if ($existing) {
            return $this->handle_existing_post((int) $existing[0], $parsed['entry_label']);
        }

        $post_args = [
            'post_title' => $parsed['title'],
            'post_content' => $parsed['description'],
            'post_status' => 'publish',
            'post_type' => $resolved_post_type,
            'meta_input' => $parsed['meta_input'],
        ];

        if (
            !empty($parsed['source_dates']['post_date'])
            && !empty($parsed['source_dates']['post_date_gmt'])
        ) {
            $post_args['post_date'] = $parsed['source_dates']['post_date'];
            $post_args['post_date_gmt'] = $parsed['source_dates']['post_date_gmt'];
        }

        $post_id = wp_insert_post($post_args, true);
        if ($post_id instanceof WP_Error || (int) $post_id <= 0) {
            return $this->failed_result('Insertion échouée : ' . sanitize_text_field($parsed['entry_label']));
        }

        return [
            'imported' => 1,
            'skipped' => 0,
            'failed' => 0,
            'log' => [
                'type' => 'success',
                'message' => 'Annonce insérée : ' . sanitize_text_field($parsed['entry_label']),
            ],
        ];
    }

    /**
     * Handle duplicate records already present in WordPress.
     * Old entries can be switched to `private`, while recent duplicates are simply skipped.
     *
     * @param int    $existing_post_id Existing post ID.
     * @param string $entry_label Human-readable record label.
     * @return array
     */
    private function handle_existing_post(int $existing_post_id, string $entry_label): array
    {
        $existing_post_time = (int) get_post_time('U', true, $existing_post_id);
        if ($existing_post_time > 0 && (time() - $existing_post_time) >= 30 * DAY_IN_SECONDS) {
            if (get_post_status($existing_post_id) !== 'private') {
                $updated = wp_update_post([
                    'ID' => $existing_post_id,
                    'post_status' => 'private',
                ], true);

                if (is_wp_error($updated)) {
                    return $this->failed_result(
                        'Annonce existante non mise à jour en privé : ' . sanitize_text_field($entry_label)
                    );
                }
            }

            return [
                'imported' => 0,
                'skipped' => 1,
                'failed' => 0,
                'log' => [
                    'type' => 'warning',
                    'message' => 'Annonce existante (>30 jours) marquée privée : ' . sanitize_text_field($entry_label),
                ],
            ];
        }

        return [
            'imported' => 0,
            'skipped' => 1,
            'failed' => 0,
            'log' => [
                'type' => 'info',
                'message' => 'Annonce ignorée (déjà existante) : ' . sanitize_text_field($entry_label),
            ],
        ];
    }

    /**
     * Build a standardized failure payload for one record.
     * Keeping this shape consistent simplifies counters and frontend log rendering.
     *
     * @param string $message Failure log message.
     * @return array
     */
    private function failed_result(string $message): array
    {
        return [
            'imported' => 0,
            'skipped' => 0,
            'failed' => 1,
            'log' => [
                'type' => 'error',
                'message' => sanitize_text_field($message),
            ],
        ];
    }
}
