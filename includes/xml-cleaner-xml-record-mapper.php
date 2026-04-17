<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Converts raw XML structures into normalized import records.
 * This class isolates XML parsing concerns from post creation logic.
 * It provides both batch extraction and per-record parsing.
 */
class XML_Cleaner_XML_Record_Mapper
{
    /**
     * XML node value helper.
     *
     * @var XML_Cleaner_XML_Value_Helper
     */
    private $value_helper;

    /**
     * @param XML_Cleaner_XML_Value_Helper|null $value_helper Value helper dependency.
     */
    public function __construct($value_helper = null)
    {
        $this->value_helper = $value_helper instanceof XML_Cleaner_XML_Value_Helper
            ? $value_helper
            : new XML_Cleaner_XML_Value_Helper();
    }

    /**
     * Extract candidate listing nodes and serialize them for async-safe storage.
     * Each record is kept as XML so jobs can resume without keeping DOM objects in memory.
     *
     * @param DOMDocument $dom Parsed XML document.
     * @return array
     */
    public function prepare_import_records(DOMDocument $dom): array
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
            
            $records[] = ['xml' => $xml];
        }

        return $records;
    }

    /**
     * Parse one serialized XML fragment into post-ready fields.
     * Required identifiers are validated and all meta/date information is normalized.
     *
     * @param array $record Serialized record payload.
     * @return array|WP_Error
     */
    public function parse_record(array $record)
    {
        if (empty($record['xml']) || !is_string($record['xml'])) {
            return new WP_Error('xml_record_invalid', 'Enregistrement XML invalide, annonce ignorée.');
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $loaded = $dom->loadXML('<root>' . $record['xml'] . '</root>', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (!$loaded || !$dom->documentElement) {
            return new WP_Error('xml_record_read_failed', 'Lecture XML impossible pour une annonce, entrée ignorée.');
        }

        $annonce = null;
        
        foreach ($dom->documentElement->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $annonce = $child;
                break;
            }
        }

        if (!$annonce instanceof DOMElement) {
            return new WP_Error('xml_record_empty', 'Aucune donnée annonce exploitable dans un enregistrement.');
        }

        $guid = trim($this->value_helper->first_value($annonce, ['guid', 'id', 'external_id']));
        $reference_number = trim($this->value_helper->first_value($annonce, ['referencenumber', 'reference_number', 'reference', 'ref']));
        $title = sanitize_text_field($this->value_helper->first_value($annonce, ['title', 'titre', 'name', 'headline']));
        $description = wp_kses_post(trim($this->value_helper->first_value($annonce, ['description', 'desc', 'content', 'body', 'summary', 'excerpt'])));
        $external_id = $guid !== '' ? $guid : $reference_number;

        if (empty($title) || $external_id === '') {
            return new WP_Error('xml_record_missing_fields', 'Annonce ignorée : titre ou identifiant externe manquant.');
        }

        return [
            'guid' => $guid,
            'reference_number' => $reference_number,
            'title' => $title,
            'description' => $description,
            'external_id' => $external_id,
            'entry_label' => $title . ' [' . $external_id . ']',
            'meta_input' => $this->value_helper->build_meta_input($annonce, $guid, $reference_number),
            'source_dates' => $this->value_helper->extract_source_post_dates($annonce),
            'meta_key' => $guid !== '' ? '_xml_guid' : '_xml_referencenumber',
        ];
    }

    /**
     * Locate listing nodes in heterogeneous XML feeds.
     * It first searches known node names, then falls back to heuristic title/body detection.
     *
     * @param DOMDocument $dom Parsed XML document.
     * @return DOMElement[]
     */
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

            if ($this->value_helper->has_child($node, $title_aliases) && $this->value_helper->has_child($node, $body_aliases)) {
                $nodes[spl_object_id($node)] = $node;
            }
        }

        return array_values($nodes);
    }
}
