<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Utility methods for reading and flattening XML nodes.
 */
class XML_Cleaner_XML_Value_Helper
{
    /**
     * Build sanitized post meta payload from an announcement node.
     *
     * @param DOMElement $annonce XML listing node.
     * @param string     $guid External GUID.
     * @param string     $reference_number External reference.
     * @return array
     */
    public function build_meta_input(DOMElement $annonce, string $guid, string $reference_number): array
    {
        $meta = [
            '_xml_guid' => $guid,
            '_xml_referencenumber' => $reference_number,
            '_xml_url' => esc_url_raw($this->first_value($annonce, ['url', 'link', 'permalink', 'website', 'official_website'])),
            '_xml_region' => sanitize_text_field($this->first_value($annonce, ['region', 'area', 'location'])),
        ];

        foreach ($this->collect_meta_pairs($annonce) as $key => $value) {
            if ($value !== '') {
                $meta[$key] = $value;
            }
        }

        return $meta;
    }

    /**
     * Extract source publication dates from known aliases.
     *
     * @param DOMElement $annonce XML listing node.
     * @return array
     */
    public function extract_source_post_dates(DOMElement $annonce): array
    {
        $raw_date = trim($this->first_value($annonce, [
            'date',
            'created_at',
            'created',
            'publication_date',
            'publicationdate',
            'published_at',
            'publish_date',
            'pubdate',
            'start_date',
            'posted_at',
        ]));

        if ($raw_date === '') {
            return ['post_date' => '', 'post_date_gmt' => ''];
        }

        $timestamp = strtotime($raw_date);
        if ($timestamp === false) {
            return ['post_date' => '', 'post_date_gmt' => ''];
        }

        $post_date_gmt = gmdate('Y-m-d H:i:s', $timestamp);
        return [
            'post_date' => get_date_from_gmt($post_date_gmt),
            'post_date_gmt' => $post_date_gmt,
        ];
    }

    /**
     * Return first non-empty child value among aliases.
     *
     * @param DOMElement $node XML parent node.
     * @param array      $keys Child aliases.
     * @return string
     */
    public function first_value(DOMElement $node, array $keys): string
    {
        foreach ($keys as $key) {
            $value = $this->child_value($node, $key);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Return one direct child value by local-name (case-insensitive).
     *
     * @param DOMElement $node XML parent node.
     * @param string     $name Child local-name.
     * @return string
     */
    public function child_value(DOMElement $node, string $name): string
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strcasecmp($child->localName, $name) === 0) {
                return trim($child->textContent);
            }
        }
        return '';
    }

    /**
     * Check if node has at least one non-empty child from aliases.
     *
     * @param DOMElement $node XML parent node.
     * @param array      $names Child aliases.
     * @return bool
     */
    public function has_child(DOMElement $node, array $names): bool
    {
        foreach ($names as $name) {
            if ($this->child_value($node, $name) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Flatten node attributes and nested children into meta key/value pairs.
     *
     * @param DOMElement $node XML node.
     * @param string     $prefix Meta key prefix.
     * @return array
     */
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
            } else {
                $meta[$key] = sanitize_text_field($value);
            }

            foreach ($this->collect_meta_pairs($child, $prefix . $this->normalize_meta_key($child->localName) . '_') as $nested_key => $nested_value) {
                if ($nested_value !== '') {
                    $meta[$nested_key] = $nested_value;
                }
            }
        }

        return $meta;
    }

    /**
     * Normalize arbitrary key names into valid meta key fragments.
     *
     * @param string $key Raw key fragment.
     * @return string
     */
    private function normalize_meta_key(string $key): string
    {
        $key = strtolower($key);
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key);
        return trim($key, '_');
    }
}
