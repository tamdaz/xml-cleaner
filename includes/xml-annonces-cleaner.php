<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main plugin controller for the WordPress integration layer.
 * It wires hooks, renders the admin page, and exposes AJAX entry points.
 * Business logic stays delegated to dedicated service classes.
 */
class XML_Annonces_Cleaner
{
    /**
     * Config helper.
     *
     * @var XML_Cleaner_Config
     */
    private $config;

    /**
     * Import service.
     *
     * @var XML_Cleaner_Import_Service
     */
    private $import_service;

    /**
     * Persistent log repository.
     *
     * @var XML_Cleaner_Log_Store
     */
    private $log_store;

    /**
     * @param XML_Cleaner_Config|null         $config Config dependency.
     * @param XML_Cleaner_Import_Service|null $import_service Import service dependency.
     * @param XML_Cleaner_Log_Store|null      $log_store Log store dependency.
     */
    public function __construct($config = null, $import_service = null, $log_store = null)
    {
        $this->config = $config instanceof XML_Cleaner_Config ? $config : new XML_Cleaner_Config();
        
        $this->log_store = $log_store instanceof XML_Cleaner_Log_Store ? $log_store : new XML_Cleaner_Log_Store();
        
        $this->import_service = $import_service instanceof XML_Cleaner_Import_Service
            ? $import_service
            : new XML_Cleaner_Import_Service($this->config, null, null, null, $this->log_store);

        add_action('admin_menu', [$this, 'menu_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_post_upload_xml', [$this, 'handle_upload']);
        add_action('wp_ajax_xml_cleaner_upload', [$this, 'handle_ajax_upload']);
        add_action('wp_ajax_xml_cleaner_process_import', [$this, 'handle_ajax_process_import']);
        add_filter('the_content', [$this, 'append_official_site_button']);
    }

    /**
     * Register the plugin admin menu entry.
     * This creates a single top-level page where users upload XML and follow logs.
     */
    public function menu_page(): void
    {
        add_menu_page(
            'XML Cleaner',
            'XML Cleaner',
            'manage_options',
            'xml-cleaner',
            [$this, 'admin_page']
        );
    }

    /**
     * Load CSS/JS assets only on the plugin page.
     * Restricting enqueue scope avoids leaking scripts into unrelated admin screens.
     *
     * @param string $hook_suffix Current admin page hook.
     */
    public function enqueue_admin_assets(string $hook_suffix): void
    {
        if ($hook_suffix !== 'toplevel_page_xml-cleaner') {
            return;
        }

        $style_relative = 'assets/admin.css';
        $script_relative = 'assets/admin.js';
        $style_path = XML_CLEANER_PLUGIN_DIR . $style_relative;
        $script_path = XML_CLEANER_PLUGIN_DIR . $script_relative;

        wp_enqueue_style(
            'xml-cleaner-admin',
            XML_CLEANER_PLUGIN_URL . $style_relative,
            [],
            $this->config->asset_version($style_path)
        );

        wp_enqueue_script(
            'xml-cleaner-admin',
            XML_CLEANER_PLUGIN_URL . $script_relative,
            [],
            $this->config->asset_version($script_path),
            true
        );

        wp_localize_script('xml-cleaner-admin', 'xmlCleanerAdminConfig', $this->config->get_admin_script_config());
    }

    /**
     * Render the admin interface and provide view data.
     * The controller gathers request state and recent logs, then delegates HTML to the view.
     */
    public function admin_page(): void
    {
        $imported = $this->request_int('imported');
        $skipped = $this->request_int('skipped');
        $failed = $this->request_int('failed');
        $status = $this->request_text('status');
        $message = $this->request_text('message');
        $recent_logs = $this->log_store->get_recent_logs(200);
        $target_post_type = $this->import_service->get_target_post_type();

        $view_file = XML_CLEANER_PLUGIN_DIR . 'views/admin-page.php';
        if (!file_exists($view_file)) {
            echo <<<HTML
<div class="notice notice-error">
    <p>Vue admin introuvable.</p>
</div>
HTML;
            return;
        }

        include $view_file;
    }

    /**
     * Handle the legacy synchronous upload endpoint.
     * This path processes the whole file in one request and redirects with counters.
     */
    public function handle_upload(): void
    {
        $result = $this->import_service->process_upload();

        if (is_wp_error($result)) {
            wp_die($result->get_error_message());
        }

        wp_safe_redirect($this->import_service->build_redirect_url($result));
        exit;
    }

    /**
     * Start an asynchronous import job via AJAX.
     * It validates security first, then returns the job identifier and initial stats.
     */
    public function handle_ajax_upload(): void
    {
        if (!$this->is_valid_admin_ajax_request()) {
            return;
        }

        $result = $this->import_service->start_import_job();

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success($result);
    }

    /**
     * Process one asynchronous batch for an existing job.
     * The frontend calls this repeatedly until all records are consumed.
     */
    public function handle_ajax_process_import(): void
    {
        if (!$this->is_valid_admin_ajax_request()) {
            return;
        }

        $job_id = isset($_POST['job_id']) ? sanitize_text_field(wp_unslash($_POST['job_id'])) : '';

        if ($job_id === '') {
            wp_send_json_error(['message' => 'Missing import job id'], 400);
        }

        $batch_size = isset($_POST['batch_size']) ? absint($_POST['batch_size']) : 50;
        $batch_size = max(1, min(50, $batch_size));

        $result = $this->import_service->process_import_job($job_id, $batch_size);
        
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success($result);
    }

    /**
     * Append a CTA button to the imported single post content.
     * The button is rendered only when the `_xml_url` metadata is available.
     *
     * @param string $content Original post content.
     * @return string
     */
    public function append_official_site_button(string $content): string
    {
        if (!is_singular($this->import_service->get_target_post_type()) || !in_the_loop() || !is_main_query()) {
            return $content;
        }

        $url = get_post_meta(get_the_ID(), '_xml_url', true);
        if ($url === '') {
            return $content;
        }

        $button_template = <<<HTML
<p>
    <a class="button xml-official-site-button" href="%s" target="_blank" rel="noopener noreferrer">
        Voir le site officiel
    </a>
</p>
HTML;
        $button = sprintf($button_template, esc_url($url));

        return $content . $button;
    }

    /**
     * Validate AJAX permissions and nonce integrity.
     * On failure, the method returns a JSON error response and stops the flow.
     *
     * @return bool
     */
    private function is_valid_admin_ajax_request(): bool
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
            return false;
        }

        $nonce = isset($_POST['upload_xml_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['upload_xml_nonce']))
            : '';

        if ($nonce === '' || !wp_verify_nonce($nonce, 'upload_xml_action')) {
            wp_send_json_error(['message' => 'Invalid request'], 403);
            return false;
        }

        return true;
    }

    /**
     * Read and sanitize one integer from query parameters.
     * Missing keys are normalized to zero for predictable rendering logic.
     *
     * @param string $key Query parameter key.
     * @return int
     */
    private function request_int(string $key): int
    {
        if (!isset($_GET[$key])) {
            return 0;
        }

        return absint(wp_unslash($_GET[$key]));
    }

    /**
     * Read and sanitize one string from query parameters.
     * Missing keys are normalized to an empty string for simpler condition checks.
     *
     * @param string $key Query parameter key.
     * @return string
     */
    private function request_text(string $key): string
    {
        if (!isset($_GET[$key])) {
            return '';
        }

        return sanitize_text_field(wp_unslash($_GET[$key]));
    }
}
