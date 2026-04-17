<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Repository for asynchronous import job persistence.
 * It wraps WordPress transients behind a small storage API.
 * This keeps job storage concerns isolated from business logic.
 */
class XML_Cleaner_Import_Job_Repository
{
    /**
     * Retrieve one persisted import job by ID.
     * Returns an empty array when the transient is missing or invalid.
     *
     * @param string $job_id Import job ID.
     * @return array
     */
    public function get(string $job_id): array
    {
        $job = get_transient($this->build_key($job_id));
        
        return is_array($job) ? $job : [];
    }

    /**
     * Save or refresh an import job payload.
     * Jobs are intentionally short-lived because they represent in-flight processing state.
     *
     * @param string $job_id Import job ID.
     * @param array  $job Job data.
     */
    public function save(string $job_id, array $job): void
    {
        set_transient($this->build_key($job_id), $job, HOUR_IN_SECONDS);
    }

    /**
     * Delete a completed or abandoned import job.
     * Cleanup avoids stale transients and keeps state deterministic.
     *
     * @param string $job_id Import job ID.
     */
    public function clear(string $job_id): void
    {
        delete_transient($this->build_key($job_id));
    }

    /**
     * Build the transient key namespace for one job.
     * The ID is sanitized so storage keys remain safe and predictable.
     *
     * @param string $job_id Import job ID.
     * @return string
     */
    private function build_key(string $job_id): string
    {
        return 'xml_cleaner_import_' . sanitize_key($job_id);
    }
}
