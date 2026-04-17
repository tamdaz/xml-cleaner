<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Orchestrator for XML import workflows.
 * This service coordinates upload parsing, mapping, processing, and logging.
 * It exposes both synchronous and asynchronous execution paths.
 */
class XML_Cleaner_Import_Service
{
    /**
     * @var XML_Cleaner_Config
     */
    private $config;

    /**
     * @var XML_Cleaner_XML_Record_Mapper
     */
    private $record_mapper;

    /**
     * @var XML_Cleaner_Post_Processor
     */
    private $post_processor;

    /**
     * @var XML_Cleaner_Log_Store
     */
    private $log_store;

    /**
     * @var XML_Cleaner_Import_Job_Service
     */
    private $job_service;

    /**
     * @param XML_Cleaner_Config|null             $config Config dependency.
     * @param XML_Cleaner_XML_Record_Mapper|null  $record_mapper Mapper dependency.
     * @param XML_Cleaner_Post_Processor|null     $post_processor Processor dependency.
     * @param XML_Cleaner_Import_Job_Repository|null $job_repository Job repository dependency.
     * @param XML_Cleaner_Log_Store|null          $log_store Log store dependency.
     * @param XML_Cleaner_Import_Job_Service|null $job_service Async job service dependency.
     */
    public function __construct(
        $config = null,
        $record_mapper = null,
        $post_processor = null,
        $job_repository = null,
        $log_store = null,
        $job_service = null
    ) {
        $this->config = $config instanceof XML_Cleaner_Config ? $config : new XML_Cleaner_Config();

        $this->record_mapper = $record_mapper instanceof XML_Cleaner_XML_Record_Mapper
            ? $record_mapper
            : new XML_Cleaner_XML_Record_Mapper();
            
        $this->post_processor = $post_processor instanceof XML_Cleaner_Post_Processor
            ? $post_processor
            : new XML_Cleaner_Post_Processor($this->record_mapper, $this->config);

        $this->log_store = $log_store instanceof XML_Cleaner_Log_Store
            ? $log_store
            : new XML_Cleaner_Log_Store();

        $this->job_service = $job_service instanceof XML_Cleaner_Import_Job_Service
            ? $job_service
            : new XML_Cleaner_Import_Job_Service(
                $this->config,
                $this->post_processor,
                $job_repository instanceof XML_Cleaner_Import_Job_Repository ? $job_repository : new XML_Cleaner_Import_Job_Repository(),
                $this->log_store
            );
    }

    /**
     * Process the uploaded XML in one synchronous request.
     * Records are mapped then processed one by one, with aggregate counters returned.
     *
     * @return array|WP_Error
     */
    public function process_upload()
    {
        $dom = $this->load_uploaded_dom();

        if (is_wp_error($dom)) {
            return $dom;
        }

        $records = $this->record_mapper->prepare_import_records($dom);

        if (!$records) {
            return new WP_Error('xml_empty', 'Aucune annonce trouvée dans le fichier XML.');
        }

        $post_type = $this->config->get_target_post_type();
        $result = ['imported' => 0, 'skipped' => 0, 'failed' => 0];
        $sync_logs = [];

        foreach ($records as $record) {
            $step = $this->post_processor->process_import_record($record, $post_type);
            $result['imported'] += $step['imported'];
            $result['skipped'] += $step['skipped'];
            $result['failed'] += $step['failed'];
            
            if (isset($step['log']) && is_array($step['log'])) {
                $sync_logs[] = $step['log'];
            }
        }

        if ($sync_logs) {
            $this->log_store->append_logs('sync-' . wp_generate_uuid4(), $sync_logs);
        }

        return $result;
    }

    /**
     * Initialize an asynchronous import job from the uploaded XML.
     * The payload is validated and transformed before being handed to the job service.
     *
     * @return array|WP_Error
     */
    public function start_import_job()
    {
        $dom = $this->load_uploaded_dom();
        if (is_wp_error($dom)) {
            return $dom;
        }

        $records = $this->record_mapper->prepare_import_records($dom);
        if (!$records) {
            return new WP_Error('xml_empty', 'Aucune annonce trouvée dans le fichier XML.');
        }

        return $this->job_service->start_import_job_from_records($records);
    }

    /**
     * Process one asynchronous import batch.
     * This is called repeatedly by the admin frontend until completion.
     *
     * @param string $job_id Import job ID.
     * @param int    $batch_size Number of records in this batch.
     * @return array|WP_Error
     */
    public function process_import_job(string $job_id, int $batch_size = 50)
    {
        return $this->job_service->process_import_job($job_id, $batch_size);
    }

    /**
     * Return the resolved target post type for imports.
     * The value comes from config defaults plus any active filter override.
     *
     * @return string
     */
    public function get_target_post_type(): string
    {
        return $this->config->get_target_post_type();
    }

    /**
     * Build the admin redirect URL used after synchronous imports.
     * Counters are encoded as query parameters to display completion feedback.
     *
     * @param array $result Final counters.
     * @return string
     */
    public function build_redirect_url(array $result): string
    {
        return $this->job_service->build_redirect_url($result);
    }

    /**
     * Read the uploaded file and parse it into a DOMDocument.
     * Upload, I/O, and XML validation errors are converted to WP_Error objects.
     *
     * @return DOMDocument|WP_Error
     */
    private function load_uploaded_dom()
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

        return $dom;
    }
}
