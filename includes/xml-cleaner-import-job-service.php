<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Service dedicated to asynchronous import jobs.
 * It creates job state, processes records in batches, and persists progress.
 * Transients are used for temporary job storage between AJAX requests.
 */
class XML_Cleaner_Import_Job_Service
{
    /**
     * @var XML_Cleaner_Config
     */
    private $config;

    /**
     * @var XML_Cleaner_Post_Processor
     */
    private $post_processor;

    /**
     * @var XML_Cleaner_Import_Job_Repository
     */
    private $job_repository;

    /**
     * @var XML_Cleaner_Log_Store
     */
    private $log_store;

    /**
     * @param XML_Cleaner_Config|null                $config Config dependency.
     * @param XML_Cleaner_Post_Processor|null        $post_processor Processor dependency.
     * @param XML_Cleaner_Import_Job_Repository|null $job_repository Job repository dependency.
     * @param XML_Cleaner_Log_Store|null             $log_store Log store dependency.
     */
    public function __construct($config = null, $post_processor = null, $job_repository = null, $log_store = null)
    {
        $this->config = $config instanceof XML_Cleaner_Config ? $config : new XML_Cleaner_Config();

        $this->post_processor = $post_processor instanceof XML_Cleaner_Post_Processor
            ? $post_processor
            : new XML_Cleaner_Post_Processor();

        $this->job_repository = $job_repository instanceof XML_Cleaner_Import_Job_Repository
            ? $job_repository
            : new XML_Cleaner_Import_Job_Repository();

        $this->log_store = $log_store instanceof XML_Cleaner_Log_Store
            ? $log_store
            : new XML_Cleaner_Log_Store();
    }

    /**
     * Create and persist a new asynchronous import job.
     * The initial job payload stores records, counters, and target post type context.
     *
     * @param array $records Parsed XML records.
     * @return array
     */
    public function start_import_job_from_records(array $records): array
    {
        $post_type = $this->config->get_target_post_type();
        $job_id = wp_generate_uuid4();
        $job = [
            'job_id' => $job_id,
            'records' => $records,
            'total' => count($records),
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
            'post_type' => $post_type,
        ];

        $this->job_repository->save($job_id, $job);
        $this->log_store->append_logs($job_id, [[
            'type' => 'info',
            'message' => sprintf(
                'Import démarré : %d annonce(s) à traiter pour le type "%s".',
                (int) $job['total'],
                $post_type
            ),
        ]]);

        return [
            'job_id' => $job_id,
            'total' => $job['total'],
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
            'post_type' => $post_type,
            'done' => false,
        ];
    }

    /**
     * Process one batch for a running asynchronous job.
     * Progress and logs are persisted after each batch until all records are consumed.
     *
     * @param string $job_id Import job ID.
     * @param int    $batch_size Number of records in this batch.
     * @return array|WP_Error
     */
    public function process_import_job(string $job_id, int $batch_size = 50)
    {
        $job = $this->job_repository->get($job_id);
        if (!$job) {
            return new WP_Error('xml_job_missing', 'Le traitement de l\'import est introuvable.');
        }

        $post_type = isset($job['post_type']) && is_string($job['post_type'])
            ? $job['post_type']
            : $this->config->get_target_post_type();

        if (empty($job['records'])) {
            $summary = $this->build_summary_log((int) ($job['imported'] ?? 0), (int) ($job['skipped'] ?? 0), (int) ($job['failed'] ?? 0));
            $this->log_store->append_logs($job_id, [$summary]);
            $this->job_repository->clear($job_id);

            return [
                'job_id' => $job_id,
                'total' => (int) ($job['total'] ?? 0),
                'imported' => (int) ($job['imported'] ?? 0),
                'skipped' => (int) ($job['skipped'] ?? 0),
                'failed' => (int) ($job['failed'] ?? 0),
                'processed' => (int) ($job['imported'] ?? 0) + (int) ($job['skipped'] ?? 0) + (int) ($job['failed'] ?? 0),
                'post_type' => $post_type,
                'logs' => [$summary],
                'done' => true,
                'redirect_url' => $this->build_redirect_url($job),
            ];
        }

        $processed = 0;
        $batch_logs = [];
        while ($processed < $batch_size && !empty($job['records'])) {
            $record = array_shift($job['records']);
            $step = $this->post_processor->process_import_record($record, $post_type);
            $job['imported'] += $step['imported'];
            $job['skipped'] += $step['skipped'];
            $job['failed'] += $step['failed'];
            if (isset($step['log']) && is_array($step['log'])) {
                $batch_logs[] = $step['log'];
            }
            $processed++;
        }

        if ($batch_logs) {
            $this->log_store->append_logs($job_id, $batch_logs);
        }

        $done = empty($job['records']);
        if ($done) {
            $summary = $this->build_summary_log((int) $job['imported'], (int) $job['skipped'], (int) $job['failed']);
            $batch_logs[] = $summary;
            $this->log_store->append_logs($job_id, [$summary]);
            $this->job_repository->clear($job_id);
        } else {
            $this->job_repository->save($job_id, $job);
        }

        return [
            'job_id' => $job_id,
            'total' => (int) $job['total'],
            'imported' => (int) $job['imported'],
            'skipped' => (int) $job['skipped'],
            'failed' => (int) $job['failed'],
            'processed' => (int) $job['imported'] + (int) $job['skipped'] + (int) $job['failed'],
            'post_type' => $post_type,
            'logs' => $batch_logs,
            'done' => $done,
            'redirect_url' => $done ? $this->build_redirect_url($job) : '',
        ];
    }

    /**
     * Build the admin redirect URL used when a job completes.
     * This carries final counters so the admin page can display a summary notice.
     *
     * @param array $result Final counters.
     * @return string
     */
    public function build_redirect_url(array $result): string
    {
        return add_query_arg([
            'page' => 'xml-cleaner',
            'status' => 'success',
            'imported' => (int) ($result['imported'] ?? 0),
            'skipped' => (int) ($result['skipped'] ?? 0),
            'failed' => (int) ($result['failed'] ?? 0),
        ], admin_url('admin.php'));
    }

    /**
     * Build a normalized summary log entry for the end of an import.
     * The final line gives imported, skipped, and failed totals in one message.
     *
     * @param int $imported Inserted count.
     * @param int $skipped Skipped count.
     * @param int $failed Failed count.
     * @return array
     */
    private function build_summary_log(int $imported, int $skipped, int $failed): array
    {
        return [
            'type' => 'success',
            'message' => sprintf(
                'Import terminé : %d insérée(s), %d ignorée(s), %d erreur(s).',
                $imported, $skipped, $failed
            ),
        ];
    }
}
