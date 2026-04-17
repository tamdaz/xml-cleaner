<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persistent storage for import execution logs.
 * Logs are saved in options for UI display and mirrored to TXT archives.
 * This gives both quick admin visibility and durable traceability.
 */
class XML_Cleaner_Log_Store
{
    /**
     * Option key used to store import logs.
     */
    private const OPTION_NAME = 'xml_cleaner_processing_logs';

    /**
     * Maximum number of historical log entries to keep.
     */
    private const MAX_ENTRIES = 1000;

    /**
     * Append one batch of normalized log entries to persistent storage.
     * Entries are sanitized, bounded by retention limits, and mirrored to text archives.
     *
     * @param string $job_id Import job identifier.
     * @param array  $logs Batch logs from processing.
     */
    public function append_logs(string $job_id, array $logs): void
    {
        if (!$logs) {
            return;
        }

        $stored = get_option(self::OPTION_NAME, []);
        if (!is_array($stored)) {
            $stored = [];
        }

        $safe_job_id = sanitize_text_field($job_id);
        $sanitized_entries = [];

        foreach ($logs as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $type = isset($entry['type']) ? sanitize_key((string) $entry['type']) : 'info';
            if (!in_array($type, ['info', 'success', 'warning', 'error'], true)) {
                $type = 'info';
            }

            $message = isset($entry['message']) ? sanitize_text_field((string) $entry['message']) : '';
            if ($message === '') {
                continue;
            }

            $normalized_entry = [
                'job_id' => $safe_job_id,
                'type' => $type,
                'message' => $message,
                'created_at' => current_time('mysql'),
            ];

            $stored[] = $normalized_entry;
            $sanitized_entries[] = $normalized_entry;
        }

        if (count($stored) > self::MAX_ENTRIES) {
            $stored = array_slice($stored, -self::MAX_ENTRIES);
        }

        update_option(self::OPTION_NAME, $stored, false);
        $this->append_logs_to_txt_archive($sanitized_entries);
    }

    /**
     * Return the latest log entries for admin rendering.
     * A bounded limit is enforced to avoid loading excessive payloads in the UI.
     *
     * @param int $limit Maximum number of entries.
     * @return array
     */
    public function get_recent_logs(int $limit = 200): array
    {
        $logs = get_option(self::OPTION_NAME, []);

        if (!is_array($logs) || !$logs) {
            return [];
        }

        $limit = max(1, min(500, $limit));
        return array_slice($logs, -$limit);
    }

    /**
     * Archive sanitized log entries into daily and rolling TXT files.
     * The archive directory is resolved with a secure outside-webroot preference.
     *
     * @param array $entries Sanitized log entries.
     */
    private function append_logs_to_txt_archive(array $entries): void
    {
        if (!$entries) {
            return;
        }

        $log_dir = $this->resolve_log_archive_dir();

        if ($log_dir === '') {
            return;
        }

        if (!wp_mkdir_p($log_dir)) {
            return;
        }

        $this->create_directory_protection_files($log_dir);

        $buffer = '';
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $buffer .= $this->format_log_line($entry);
        }

        if ($buffer === '') {
            return;
        }

        $daily_file = trailingslashit($log_dir) . 'xml-cleaner-' . gmdate('Y-m-d') . '.log.txt';
        $latest_file = trailingslashit($log_dir) . 'xml-cleaner-latest.log.txt';

        file_put_contents($daily_file, $buffer, FILE_APPEND | LOCK_EX);
        file_put_contents($latest_file, $buffer, FILE_APPEND | LOCK_EX);
    }

    /**
     * Convert one structured log entry into one plain-text line.
     * This keeps TXT archives human-readable and consistent across log sources.
     *
     * @param array $entry One sanitized log entry.
     * @return string
     */
    private function format_log_line(array $entry): string
    {
        $created_at = isset($entry['created_at']) ? sanitize_text_field((string) $entry['created_at']) : current_time('mysql');
        $job_id = isset($entry['job_id']) ? sanitize_text_field((string) $entry['job_id']) : '';
        $type = isset($entry['type']) ? strtoupper(sanitize_key((string) $entry['type'])) : 'INFO';
        $message = isset($entry['message']) ? sanitize_text_field((string) $entry['message']) : '';

        return sprintf("[%s] [%s] [job:%s] %s\n", $created_at, $type, $job_id, $message);
    }

    /**
     * Resolve the archive directory with security-first fallbacks.
     * It prefers a location outside ABSPATH, then falls back to a protected content path.
     *
     * You can override it with the XML_CLEANER_LOG_DIR constant.
     *
     * @return string
     */
    private function resolve_log_archive_dir(): string
    {
        if (defined('XML_CLEANER_LOG_DIR') && is_string(XML_CLEANER_LOG_DIR) && XML_CLEANER_LOG_DIR !== '') {
            return rtrim(XML_CLEANER_LOG_DIR, '/\\');
        }

        $abspath = rtrim((string) ABSPATH, '/\\');
        $outside_webroot = dirname($abspath) . DIRECTORY_SEPARATOR . 'xml-cleaner-logs';

        if (
            ($this->is_directory_writable_or_creatable($outside_webroot))
            && !$this->path_is_inside_abspath($outside_webroot, $abspath)
        ) {
            return $outside_webroot;
        }

        if (!defined('WP_CONTENT_DIR') || !is_string(WP_CONTENT_DIR) || WP_CONTENT_DIR === '') {
            return '';
        }

        return rtrim(WP_CONTENT_DIR, '/\\') . DIRECTORY_SEPARATOR . 'xml-cleaner-logs-private';
    }

    /**
     * Create protection files when archive storage is inside web-accessible paths.
     * This reduces accidental direct access to archived log files.
     *
     * @param string $directory Absolute archive directory.
     */
    private function create_directory_protection_files(string $directory): void
    {
        $directory = rtrim($directory, '/\\');
        if ($directory === '') {
            return;
        }

        $index_php = $directory . DIRECTORY_SEPARATOR . 'index.php';
        
        if (!file_exists($index_php)) {
            file_put_contents($index_php, "<?php\nexit;\n");
        }

        $htaccess = $directory . DIRECTORY_SEPARATOR . '.htaccess';

        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Deny from all\n");
        }

        $web_config = $directory . DIRECTORY_SEPARATOR . 'web.config';

        if (!file_exists($web_config)) {
            file_put_contents($web_config, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <authorization>\n      <deny users=\"*\" />\n    </authorization>\n  </system.webServer>\n</configuration>\n");
        }
    }

    /**
     * Check whether a directory can be used for archive writes.
     * Either the directory is writable already, or its parent can create it.
     *
     * @param string $directory Absolute path.
     * @return bool
     */
    private function is_directory_writable_or_creatable(string $directory): bool
    {
        if (is_dir($directory)) {
            return is_writable($directory);
        }

        $parent = dirname($directory);
        return is_dir($parent) && is_writable($parent);
    }

    /**
     * Check whether a candidate path resides inside ABSPATH.
     * Used to avoid preferring insecure archive locations by default.
     *
     * @param string $path Absolute target path.
     * @param string $abspath ABSPATH value.
     * @return bool
     */
    private function path_is_inside_abspath(string $path, string $abspath): bool
    {
        $normalized_path = wp_normalize_path(rtrim($path, '/\\')) . '/';
        $normalized_root = wp_normalize_path(rtrim($abspath, '/\\')) . '/';
        return strpos($normalized_path, $normalized_root) === 0;
    }
}
