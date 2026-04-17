<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central place for plugin-level configuration decisions.
 * This class exposes small helpers used by the controller and services.
 * It keeps defaults and filterable values consistent across the plugin.
 */
class XML_Cleaner_Config
{
    /**
     * Resolve the post type where imported records will be stored.
     * It first selects a safe default, then allows overrides via a filter.
     * Invalid values are rejected to avoid broken imports.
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
     * Build the JS configuration injected into the admin import screen.
     * It includes the AJAX endpoint, UI batch size, and translated messages.
     * The frontend uses this payload to drive asynchronous import UX.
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
     * Return a cache-busting version for static assets.
     * When the file exists, its mtime is used so updates are loaded instantly.
     * A fixed fallback version is returned for missing files.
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
