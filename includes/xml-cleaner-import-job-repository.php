<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles persistence for import jobs using transients.
 */
class XML_Cleaner_Import_Job_Repository
{
    /**
     * Retrieve one import job payload.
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
     * Save import job payload.
     *
     * @param string $job_id Import job ID.
     * @param array  $job Job data.
     */
    public function save(string $job_id, array $job): void
    {
        set_transient($this->build_key($job_id), $job, HOUR_IN_SECONDS);
    }

    /**
     * Delete import job payload.
     *
     * @param string $job_id Import job ID.
     */
    public function clear(string $job_id): void
    {
        delete_transient($this->build_key($job_id));
    }

    /**
     * Build transient key for one import job.
     *
     * @param string $job_id Import job ID.
     * @return string
     */
    private function build_key(string $job_id): string
    {
        return 'xml_cleaner_import_' . sanitize_key($job_id);
    }
}
