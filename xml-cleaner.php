<?php

/*
Plugin Name: XML Annonces Cleaner
Description: Plugin pour nettoyer et insérer des annonces depuis un fichier XML.
Version: 1.0
Author: Tayeb K., Zohir T.
*/

if (!defined('ABSPATH')) exit;

class XML_Annonces_Cleaner
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'menu_page']);
        add_action('admin_post_upload_xml', [$this, 'handle_upload']);
        add_action('wp_ajax_xml_cleaner_upload', [$this, 'handle_ajax_upload']);
        add_action('wp_ajax_xml_cleaner_process_import', [$this, 'handle_ajax_process_import']);
        add_filter('the_content', [$this, 'append_official_site_button']);
    }

    public function menu_page()
    {
        add_menu_page(
            'XML Cleaner',
            'XML Cleaner',
            'manage_options',
            'xml-cleaner',
            [$this, 'admin_page']
        );
    }

    public function admin_page()
    {
        $imported = isset($_GET['imported']) ? absint($_GET['imported']) : 0;
        $skipped = isset($_GET['skipped']) ? absint($_GET['skipped']) : 0;
        $failed = isset($_GET['failed']) ? absint($_GET['failed']) : 0;
        $status = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
        $message = isset($_GET['message']) ? sanitize_text_field(wp_unslash($_GET['message'])) : '';
        echo '<div class="wrap">';
        echo '<h1>XML Annonces Cleaner</h1>';
        echo '<style>
            .xml-cleaner-dropzone{border:2px dashed #c3c4c7;border-radius:12px;padding:28px;text-align:center;background:#fff;margin:20px 0;transition:all .2s ease}
            .xml-cleaner-dropzone.is-dragover{border-color:#2271b1;background:#f0f6fc}
            .xml-cleaner-dropzone input[type=file]{display:none}
            .xml-cleaner-dropzone .button{margin-top:12px}
            .xml-cleaner-progress{display:none;margin-top:18px}
            .xml-cleaner-progress-bar{height:12px;background:#e5e5e5;border-radius:999px;overflow:hidden}
            .xml-cleaner-progress-bar > span{display:block;height:100%;width:0;background:#2271b1;transition:width .15s ease}
            .xml-cleaner-progress-label{margin-top:8px;font-weight:600}
            .xml-cleaner-filename{margin-top:10px;color:#50575e}
        </style>';

        if ($status === 'success') {
            echo '<div class="notice notice-success is-dismissible"><p>'
                . 'Import terminé : ' . esc_html($imported) . ' annonce(s) insérée(s), '
                . esc_html($skipped) . ' ignorée(s), '
                . esc_html($failed) . ' erreur(s).'
                . '</p></div>';
        } elseif ($status === 'error') {
            echo '<div class="notice notice-error is-dismissible"><p>'
                . esc_html($message !== '' ? $message : 'L\'import XML a échoué.')
                . '</p></div>';
        }

        echo '<form id="xml-cleaner-form" method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<div id="xml-cleaner-dropzone" class="xml-cleaner-dropzone">';
        echo '<p><strong>Glissez-déposez votre fichier XML ici</strong></p>';
        echo '<p>ou choisissez un fichier depuis votre ordinateur.</p>';
        echo '<input id="xml-cleaner-input" type="file" name="xml_file" accept=".xml,text/xml,application/xml" required>';
        echo '<button type="button" class="button" id="xml-cleaner-choose">Choisir un fichier</button>';
        echo '<div id="xml-cleaner-filename" class="xml-cleaner-filename"></div>';
        echo '</div>';
        echo '<input type="hidden" name="action" value="upload_xml">';
        wp_nonce_field('upload_xml_action', 'upload_xml_nonce');
        echo '<button type="submit" class="button button-primary" id="xml-cleaner-submit">Upload XML</button>';
        echo '<div id="xml-cleaner-progress" class="xml-cleaner-progress" aria-live="polite">';
        echo '<div class="xml-cleaner-progress-bar"><span id="xml-cleaner-progress-fill"></span></div>';
        echo '<div id="xml-cleaner-progress-label" class="xml-cleaner-progress-label">0%</div>';
        echo '</div>';
        echo '<div id="xml-cleaner-status" aria-live="polite"></div>';
        echo '</form>';
        echo '<script>
            (function() {
                const form = document.getElementById("xml-cleaner-form");
                const input = document.getElementById("xml-cleaner-input");
                const choose = document.getElementById("xml-cleaner-choose");
                const dropzone = document.getElementById("xml-cleaner-dropzone");
                const progress = document.getElementById("xml-cleaner-progress");
                const progressFill = document.getElementById("xml-cleaner-progress-fill");
                const progressLabel = document.getElementById("xml-cleaner-progress-label");
                const fileName = document.getElementById("xml-cleaner-filename");
                const status = document.getElementById("xml-cleaner-status");
                const submit = document.getElementById("xml-cleaner-submit");

                if (!form || !input || !choose || !dropzone) {
                    return;
                }

                let importJob = null;

                const setFileLabel = () => {
                    fileName.textContent = input.files && input.files[0] ? input.files[0].name : "";
                };

                const setProgress = (imported, total) => {
                    const percent = total > 0 ? Math.min(100, Math.round((imported / total) * 100)) : 0;
                    progressFill.style.width = percent + "%";
                    progressLabel.textContent = percent + "%";
                };

                const finishImport = (response) => {
                    progressFill.style.width = "100%";
                    progressLabel.textContent = "100%";
                    window.location.href = response.redirect_url;
                };

                const processNextBatch = () => {
                    const data = new FormData();
                    data.append("action", "xml_cleaner_process_import");
                    data.append("upload_xml_nonce", form.querySelector("input[name=\'upload_xml_nonce\']").value);
                    data.append("job_id", importJob.job_id);
                    data.append("batch_size", "50");

                    const xhr = new XMLHttpRequest();
                    xhr.open("POST", "' . esc_url(admin_url('admin-ajax.php')) . '", true);
                    xhr.responseType = "json";

                    xhr.addEventListener("load", function() {
                        if (xhr.status < 200 || xhr.status >= 300 || !xhr.response) {
                            submit.disabled = false;
                            status.innerHTML = "<div class=\"notice notice-error inline\"><p>L\'import a échoué.</p></div>";
                            return;
                        }

                        if (!xhr.response.success) {
                            submit.disabled = false;
                            const message = xhr.response.data && xhr.response.data.message ? xhr.response.data.message : "L\'import a échoué.";
                            status.innerHTML = "<div class=\"notice notice-error inline\"><p>" + message + "</p></div>";
                            return;
                        }

                        const data = xhr.response.data;
                        importJob.imported = data.imported;
                        importJob.skipped = data.skipped;
                        importJob.failed = data.failed;
                        importJob.total = data.total;

                        setProgress(data.imported, data.total);

                        if (data.done) {
                            finishImport(data);
                            return;
                        }

                        processNextBatch();
                    });

                    xhr.addEventListener("error", function() {
                        submit.disabled = false;
                        status.innerHTML = "<div class=\"notice notice-error inline\"><p>L\'import a échoué.</p></div>";
                    });

                    xhr.send(data);
                };

                choose.addEventListener("click", function() {
                    input.click();
                });

                input.addEventListener("change", setFileLabel);

                ["dragenter", "dragover"].forEach(function(eventName) {
                    dropzone.addEventListener(eventName, function(event) {
                        event.preventDefault();
                        event.stopPropagation();
                        dropzone.classList.add("is-dragover");
                    });
                });

                ["dragleave", "drop"].forEach(function(eventName) {
                    dropzone.addEventListener(eventName, function(event) {
                        event.preventDefault();
                        event.stopPropagation();
                        dropzone.classList.remove("is-dragover");
                    });
                });

                dropzone.addEventListener("drop", function(event) {
                    if (event.dataTransfer.files && event.dataTransfer.files.length) {
                        input.files = event.dataTransfer.files;
                        setFileLabel();
                    }
                });

                form.addEventListener("submit", function(event) {
                    if (!input.files || !input.files[0]) {
                        return;
                    }

                    event.preventDefault();

                    const data = new FormData();
                    data.append("action", "xml_cleaner_upload");
                    data.append("upload_xml_nonce", form.querySelector("input[name=\'upload_xml_nonce\']").value);
                    data.append("xml_file", input.files[0]);

                    const xhr = new XMLHttpRequest();
                    xhr.open("POST", "' . esc_url(admin_url('admin-ajax.php')) . '", true);
                    xhr.responseType = "json";

                    progress.style.display = "block";
                    submit.disabled = true;
                    status.innerHTML = "";
                    progressFill.style.width = "0%";
                    progressLabel.textContent = "0%";

                    xhr.upload.addEventListener("progress", function(event) {
                        if (!event.lengthComputable) {
                            return;
                        }
                        const percent = Math.round((event.loaded / event.total) * 100);
                        progressFill.style.width = percent + "%";
                        progressLabel.textContent = percent + "%";
                    });

                    xhr.addEventListener("load", function() {
                        if (xhr.status < 200 || xhr.status >= 300 || !xhr.response) {
                            submit.disabled = false;
                            status.innerHTML = "<div class=\"notice notice-error inline\"><p>L\'import a échoué.</p></div>";
                            return;
                        }

                        if (xhr.response.success) {
                            importJob = xhr.response.data;
                            progressFill.style.width = "0%";
                            progressLabel.textContent = "0%";
                            processNextBatch();
                        } else {
                            const message = xhr.response.data && xhr.response.data.message ? xhr.response.data.message : "L\'import a échoué.";
                            status.innerHTML = "<div class=\"notice notice-error inline\"><p>" + message + "</p></div>";
                            submit.disabled = false;
                        }
                    });

                    xhr.addEventListener("error", function() {
                        submit.disabled = false;
                        status.innerHTML = "<div class=\"notice notice-error inline\"><p>L\'import a échoué.</p></div>";
                    });

                    xhr.send(data);
                });
            })();
        </script>';
        echo '</div>';
    }

    public function handle_upload()
    {
        $result = $this->process_upload();
        if (is_wp_error($result)) {
            wp_die($result->get_error_message());
        }

        wp_safe_redirect($this->build_redirect_url($result));
        exit;
    }

    public function handle_ajax_upload()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
        }

        if (!isset($_POST['upload_xml_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['upload_xml_nonce'])), 'upload_xml_action')) {
            wp_send_json_error(['message' => 'Invalid request'], 403);
        }

        $result = $this->start_import_job();
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success($result);
    }

    public function handle_ajax_process_import()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied'], 403);
        }

        if (!isset($_POST['upload_xml_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['upload_xml_nonce'])), 'upload_xml_action')) {
            wp_send_json_error(['message' => 'Invalid request'], 403);
        }

        $job_id = isset($_POST['job_id']) ? sanitize_text_field(wp_unslash($_POST['job_id'])) : '';
        if ($job_id === '') {
            wp_send_json_error(['message' => 'Missing import job id'], 400);
        }

        $batch_size = isset($_POST['batch_size']) ? absint($_POST['batch_size']) : 50;
        $batch_size = max(1, min(50, $batch_size));

        $result = $this->process_import_job($job_id, $batch_size);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success($result);
    }

    private function process_upload()
    {
        if (!isset($_FILES['xml_file']) || $_FILES['xml_file']['error'] !== UPLOAD_ERR_OK) {
            return new WP_Error('xml_upload_failed', 'Erreur upload fichier XML');
        }

        $xml_file = $_FILES['xml_file']['tmp_name'];
        $xml_content = file_get_contents($xml_file);
        if ($xml_content === false) {
            return new WP_Error('xml_read_failed', 'Impossible de lire le fichier XML');
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml_content, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (!$loaded) {
            return new WP_Error('xml_invalid', 'XML invalide');
        }

        $records = $this->prepare_import_records($dom);
        if (!$records) {
            return new WP_Error('xml_empty', 'Aucune annonce trouvée dans le fichier XML.');
        }

        $result = [
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        foreach ($records as $record) {
            $step = $this->process_import_record($record);
            $result['imported'] += $step['imported'];
            $result['skipped'] += $step['skipped'];
            $result['failed'] += $step['failed'];
        }

        return $result;
    }

    private function start_import_job()
    {
        if (!isset($_FILES['xml_file']) || $_FILES['xml_file']['error'] !== UPLOAD_ERR_OK) {
            return new WP_Error('xml_upload_failed', 'Erreur upload fichier XML');
        }

        $xml_file = $_FILES['xml_file']['tmp_name'];
        $xml_content = file_get_contents($xml_file);
        if ($xml_content === false) {
            return new WP_Error('xml_read_failed', 'Impossible de lire le fichier XML');
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml_content, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (!$loaded) {
            return new WP_Error('xml_invalid', 'XML invalide');
        }

        $records = $this->prepare_import_records($dom);
        if (!$records) {
            return new WP_Error('xml_empty', 'Aucune annonce trouvée dans le fichier XML.');
        }

        $job_id = wp_generate_uuid4();
        $job = [
            'job_id' => $job_id,
            'records' => $records,
            'total' => count($records),
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        $this->save_import_job($job_id, $job);

        return [
            'job_id' => $job_id,
            'total' => $job['total'],
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
            'done' => false,
        ];
    }

    private function process_import_job(string $job_id, int $batch_size = 10)
    {
        $job = $this->get_import_job($job_id);
        if (!$job) {
            return new WP_Error('xml_job_missing', 'Le traitement de l\'import est introuvable.');
        }

        if (empty($job['records'])) {
            $result = [
                'job_id' => $job_id,
                'total' => (int) ($job['total'] ?? 0),
                'imported' => (int) ($job['imported'] ?? 0),
                'skipped' => (int) ($job['skipped'] ?? 0),
                'failed' => (int) ($job['failed'] ?? 0),
                'done' => true,
                'redirect_url' => $this->build_redirect_url($job),
            ];
            $this->clear_import_job($job_id);
            return $result;
        }

        $processed = 0;
        while ($processed < $batch_size && !empty($job['records'])) {
            $record = array_shift($job['records']);
            $result = $this->process_import_record($record);
            $job['imported'] += $result['imported'];
            $job['skipped'] += $result['skipped'];
            $job['failed'] += $result['failed'];
            $processed++;
        }

        $this->save_import_job($job_id, $job);

        $done = empty($job['records']);
        if ($done) {
            $this->clear_import_job($job_id);
        }

        return [
            'job_id' => $job_id,
            'total' => (int) $job['total'],
            'imported' => (int) $job['imported'],
            'skipped' => (int) $job['skipped'],
            'failed' => (int) $job['failed'],
            'done' => $done,
            'redirect_url' => $done ? $this->build_redirect_url($job) : '',
        ];
    }

    private function prepare_import_records(DOMDocument $dom): array
    {
        $annonces = $this->extract_annonces($dom);
        if (!$annonces) {
            return [];
        }

        $records = [];
        foreach ($annonces as $annonce) {
            $xml = $dom->saveXML($annonce);
            if ($xml === false || trim($xml) === '') {
                continue;
            }

            $records[] = [
                'xml' => $xml,
            ];
        }

        return $records;
    }

    private function process_import_record(array $record): array
    {
        if (empty($record['xml']) || !is_string($record['xml'])) {
            return [
                'imported' => 0,
                'skipped' => 0,
                'failed' => 1,
            ];
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $loaded = $dom->loadXML('<root>' . $record['xml'] . '</root>', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (!$loaded || !$dom->documentElement) {
            return [
                'imported' => 0,
                'skipped' => 0,
                'failed' => 1,
            ];
        }

        $annonce = null;
        foreach ($dom->documentElement->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $annonce = $child;
                break;
            }
        }

        if (!$annonce instanceof DOMElement) {
            return [
                'imported' => 0,
                'skipped' => 0,
                'failed' => 1,
            ];
        }

        $guid = trim($this->first_value($annonce, ['guid', 'id', 'external_id']));
        $reference_number = trim($this->first_value($annonce, ['referencenumber', 'reference_number', 'reference', 'ref']));
        $title = sanitize_text_field($this->first_value($annonce, ['title', 'titre', 'name', 'headline']));
        $description = wp_kses_post(trim($this->first_value($annonce, ['description', 'desc', 'content', 'body', 'summary', 'excerpt'])));
        $external_id = $guid !== '' ? $guid : $reference_number;

        if (empty($title) || $external_id === '') {
            return [
                'imported' => 0,
                'skipped' => 0,
                'failed' => 1,
            ];
        }

        $existing = get_posts([
            'post_type' => 'post',
            'post_status' => 'any',
            'meta_key' => $guid !== '' ? '_xml_guid' : '_xml_referencenumber',
            'meta_value' => $external_id,
            'fields' => 'ids',
            'posts_per_page' => 1,
        ]);

        if ($existing) {
            return [
                'imported' => 0,
                'skipped' => 1,
                'failed' => 0,
            ];
        }

        $post_id = wp_insert_post([
            'post_title' => $title,
            'post_content' => $description,
            'post_status' => 'publish',
            'post_type' => 'post', // annonce à la place de post
            'meta_input' => $this->build_meta_input($annonce, $guid, $reference_number),
        ]);

        if ($post_id) {
            return [
                'imported' => 1,
                'skipped' => 0,
                'failed' => 0,
            ];
        }

        return [
            'imported' => 0,
            'skipped' => 0,
            'failed' => 1,
        ];
    }

    private function get_import_job(string $job_id): array
    {
        $job = get_transient($this->build_import_job_key($job_id));
        return is_array($job) ? $job : [];
    }

    private function save_import_job(string $job_id, array $job): void
    {
        set_transient($this->build_import_job_key($job_id), $job, HOUR_IN_SECONDS);
    }

    private function clear_import_job(string $job_id): void
    {
        delete_transient($this->build_import_job_key($job_id));
    }

    private function build_import_job_key(string $job_id): string
    {
        return 'xml_cleaner_import_' . sanitize_key($job_id);
    }

    private function build_redirect_url(array $result): string
    {
        return add_query_arg([
            'page' => 'xml-cleaner',
            'status' => 'success',
            'imported' => $result['imported'],
            'skipped' => $result['skipped'],
            'failed' => $result['failed'],
        ], admin_url('admin.php'));
    }

    private function extract_annonces(DOMDocument $dom): array
    {
        $xpath = new DOMXPath($dom);
        $nodes = [];
        $record_names = ['annonce', 'item', 'post', 'listing', 'job', 'advertisement'];

        foreach ($record_names as $name) {
            foreach ($xpath->query('//*[local-name()="' . $name . '"]') as $node) {
                if ($node instanceof DOMElement) {
                    $nodes[spl_object_id($node)] = $node;
                }
            }
        }

        if ($nodes) {
            return array_values($nodes);
        }

        $title_aliases = ['title', 'titre', 'name', 'headline'];
        $body_aliases = ['description', 'desc', 'content', 'body', 'summary', 'excerpt'];

        foreach ($xpath->query('//*') as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }

            if ($this->has_child($node, $title_aliases) && $this->has_child($node, $body_aliases)) {
                $nodes[spl_object_id($node)] = $node;
            }
        }

        return array_values($nodes);
    }

    private function build_meta_input(DOMElement $annonce, string $guid, string $reference_number): array
    {
        $meta = [
            '_xml_guid' => $guid,
            '_xml_referencenumber' => $reference_number,
            '_xml_url' => esc_url_raw($this->first_value($annonce, ['url', 'link', 'permalink', 'website', 'official_website'])),
            '_xml_region' => sanitize_text_field($this->first_value($annonce, ['region', 'area', 'location'])),
        ];

        foreach ($this->collect_meta_pairs($annonce) as $key => $value) {
            if ($value === '') {
                continue;
            }

            $meta[$key] = $value;
        }

        return $meta;
    }

    private function collect_meta_pairs(DOMElement $node, string $prefix = '_xml_'): array
    {
        $meta = [];

        foreach ($node->attributes ?? [] as $attribute) {
            if (!$attribute instanceof DOMAttr) {
                continue;
            }

            $key = $prefix . $this->normalize_meta_key($attribute->localName);
            $meta[$key] = sanitize_text_field(trim($attribute->value));
        }

        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $key = $prefix . $this->normalize_meta_key($child->localName);
            $value = trim($child->textContent);

            if ($value === '') {
                continue;
            }

            if (isset($meta[$key]) && $meta[$key] !== $value) {
                $meta[$key] = $meta[$key] . ' | ' . sanitize_text_field($value);
                continue;
            }

            $meta[$key] = sanitize_text_field($value);

            foreach ($this->collect_meta_pairs($child, $prefix . $this->normalize_meta_key($child->localName) . '_') as $nested_key => $nested_value) {
                if ($nested_value !== '') {
                    $meta[$nested_key] = $nested_value;
                }
            }
        }

        return $meta;
    }

    private function normalize_meta_key(string $key): string
    {
        $key = strtolower($key);
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key);
        return trim($key, '_');
    }

    private function first_value(DOMElement $node, array $keys): string
    {
        foreach ($keys as $key) {
            $value = $this->child_value($node, $key);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function child_value(DOMElement $node, string $name): string
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strcasecmp($child->localName, $name) === 0) {
                return trim($child->textContent);
            }
        }

        return '';
    }

    private function has_child(DOMElement $node, array $names): bool
    {
        foreach ($names as $name) {
            if ($this->child_value($node, $name) !== '') {
                return true;
            }
        }

        return false;
    }

    public function append_official_site_button(string $content): string
    {
        if (!is_singular('post') || !in_the_loop() || !is_main_query()) {
            return $content;
        }

        $url = get_post_meta(get_the_ID(), '_xml_url', true);
        if ($url === '') {
            return $content;
        }

        $button = sprintf(
            '<p><a class="button xml-official-site-button" href="%1$s" target="_blank" rel="noopener noreferrer">Voir le site officiel</a></p>',
            esc_url($url)
        );

        return $content . $button;
    }
}

new XML_Annonces_Cleaner();