<?php

/**
 * Plugin Name: XML Annonces Cleaner
 * Description: Plugin pour nettoyer et insérer des annonces depuis un fichier XML.
 * Version: 1.0
 * Author: Tayeb K., Zohir T.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('XML_CLEANER_PLUGIN_FILE')) {
    define('XML_CLEANER_PLUGIN_FILE', __FILE__);
}

if (!defined('XML_CLEANER_PLUGIN_DIR')) {
    define('XML_CLEANER_PLUGIN_DIR', plugin_dir_path(__FILE__));
}

if (!defined('XML_CLEANER_PLUGIN_URL')) {
    define('XML_CLEANER_PLUGIN_URL', plugin_dir_url(__FILE__));
}

require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-log-store.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-config.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-import-job-repository.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-xml-value-helper.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-xml-record-mapper.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-post-processor.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-import-job-service.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-cleaner-import-service.php';
require_once XML_CLEANER_PLUGIN_DIR . 'includes/xml-annonces-cleaner.php';

/**
 * Build and wire all plugin services in one place.
 */

$xml_cleaner_config = new XML_Cleaner_Config();

$xml_cleaner_log_store = new XML_Cleaner_Log_Store();

$xml_cleaner_value_helper = new XML_Cleaner_XML_Value_Helper();

$xml_cleaner_record_mapper = new XML_Cleaner_XML_Record_Mapper($xml_cleaner_value_helper);

$xml_cleaner_post_processor = new XML_Cleaner_Post_Processor($xml_cleaner_record_mapper, $xml_cleaner_config);

$xml_cleaner_job_repository = new XML_Cleaner_Import_Job_Repository();

$xml_cleaner_import_job_service = new XML_Cleaner_Import_Job_Service(
    $xml_cleaner_config,
    $xml_cleaner_post_processor,
    $xml_cleaner_job_repository,
    $xml_cleaner_log_store
);

$xml_cleaner_import_service = new XML_Cleaner_Import_Service(
    $xml_cleaner_config,
    $xml_cleaner_record_mapper,
    $xml_cleaner_post_processor,
    $xml_cleaner_job_repository,
    $xml_cleaner_log_store,
    $xml_cleaner_import_job_service
);

new XML_Annonces_Cleaner(
    $xml_cleaner_config, $xml_cleaner_import_service, $xml_cleaner_log_store
);
