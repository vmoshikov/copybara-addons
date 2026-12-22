<?php
namespace Copybara\Publisher\Bitrix;

class Config
{
    public static function load()
    {
        $get = function ($name, $default = '') {
            if (class_exists('\\Bitrix\\Main\\Config\\Option')) {
                return \Bitrix\Main\Config\Option::get('copybara.publisher', $name, $default);
            }
            return $default;
        };

        $clients = [];
        if (class_exists('\\Bitrix\\Main\\Config\\Configuration')) {
            $cfg = \Bitrix\Main\Config\Configuration::getValue('copybara.publisher');
            if (is_array($cfg) && !empty($cfg['clients']) && is_array($cfg['clients'])) {
                foreach ($cfg['clients'] as $id => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $row['client_id'] = isset($row['client_id']) ? $row['client_id'] : (string) $id;
                    $clients[] = $row;
                }
            }
        }
        if (!$clients) {
            $decoded = json_decode((string) $get('clients_json', '[]'), true);
            if (is_array($decoded)) {
                $clients = $decoded;
            }
        }

        $allowed = self::idList($get('allowed_section_ids', ''));
        $allowedAuthors = self::idList($get('allowed_author_ids', ''));
        $allowedTypes = self::idList($get('allowed_type_ids', ''));
        $allowedIblocks = self::idList($get('allowed_iblock_ids', ''));
        $proxies = [];
        foreach (preg_split('/[,\s]+/', (string) $get('trusted_proxies', '')) as $cidr) {
            if ($cidr !== '') {
                $proxies[] = $cidr;
            }
        }

        return [
            'iblock_id' => (int) $get('iblock_id', '0'),
            'lead_property' => (string) $get('lead_property', ''),
            'cover_property' => (string) $get('cover_property', ''),
            'tags_property' => (string) $get('tags_property', ''),
            'section_property' => (string) $get('section_property', ''),
            'author_property' => (string) $get('author_property', ''),
            'type_property' => (string) $get('type_property', ''),
            'default_author_id' => (int) $get('default_author_id', '0'),
            'default_type_id' => (int) $get('default_type_id', '0'),
            'seo_enabled' => $get('seo_enabled', 'Y') === 'Y',
            'default_status' => (string) $get('default_status', 'draft'),
            'allowed_section_ids' => $allowed,
            'allowed_author_ids' => $allowedAuthors,
            'allowed_type_ids' => $allowedTypes,
            'allowed_iblock_ids' => $allowedIblocks,
            'set_preview_picture' => $get('set_preview_picture', 'Y') === 'Y',
            'set_detail_picture' => $get('set_detail_picture', 'Y') === 'Y',
            'image_max_bytes' => (int) $get('image_max_bytes', '5242880'),
            'image_timeout' => (int) $get('image_timeout', '15'),
            'allowlist_url' => (string) $get('allowlist_url', 'https://copybara.ai/.well-known/copybara-publisher.json'),
            'trusted_proxies' => $proxies,
            'clients' => $clients,
        ];
    }

    private static function idList($raw)
    {
        $ids = [];
        foreach (preg_split('/[,\s]+/', (string) $raw) as $id) {
            if ($id !== '' && ctype_digit($id)) {
                $ids[] = (int) $id;
            }
        }
        return $ids;
    }

    public static function readAllowListCache()
    {
        if (!class_exists('\\Bitrix\\Main\\Config\\Option')) {
            return null;
        }
        $raw = \Bitrix\Main\Config\Option::get('copybara.publisher', 'allowlist_cache', '');
        $data = json_decode((string) $raw, true);
        return is_array($data) ? $data : null;
    }

    public static function writeAllowListCache(array $record)
    {
        if (!class_exists('\\Bitrix\\Main\\Config\\Option')) {
            return;
        }
        \Bitrix\Main\Config\Option::set('copybara.publisher', 'allowlist_cache', json_encode($record));
    }
}
