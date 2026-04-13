<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Centralized plugin configuration helpers.
 */
class XML_Cleaner_Config
{
    /**
     * Resolve target post type for imports.
     *
     * @return string
     */
    public function get_target_post_type(): string
    {
        $default_post_type = post_type_exists('annonce') ? 'annonce' : 'post';
        $post_type = apply_filters('xml_cleaner_target_post_type', $default_post_type);

        if (!is_string($post_type) || $post_type === '' || !post_type_exists($post_type)) {
            return $default_post_type;
        }

        return $post_type;
    }

    /**
     * Return localized JS settings for the admin screen.
     *
     * @return array
     */
    public function get_admin_script_config(): array
    {
        return [
            'ajaxUrl' => esc_url_raw(admin_url('admin-ajax.php')),
            'batchSize' => 50,
            'messages' => [
                'uploading' => 'Téléversement du fichier XML...',
                'failed' => 'L\'import a échoué.',
                'started' => 'Import démarré : %d annonce(s) à traiter (type %s).',
                'waitingLogs' => 'Les étapes de traitement des annonces seront affichées ici.',
                'preparing' => 'Préparation de l’import...',
            ],
        ];
    }

    /**
     * Return asset version based on mtime.
     *
     * @param string $file_path Absolute path.
     * @return string
     */
    public function asset_version(string $file_path): string
    {
        if (!file_exists($file_path)) {
            return '1.0.0';
        }

        return (string) filemtime($file_path);
    }
}
