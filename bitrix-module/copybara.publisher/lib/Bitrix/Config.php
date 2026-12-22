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

        $allowed = [];
        foreach (preg_split('/[,\s]+/', (string) $get('allowed_section_ids', '')) as $id) {
            if ($id !== '' && ctype_digit($id)) {
                $allowed[] = (int) $id;
            }
        }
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
            'seo_enabled' => $get('seo_enabled', 'Y') === 'Y',
            'default_status' => (string) $get('default_status', 'draft'),
            'allowed_section_ids' => $allowed,
            'set_preview_picture' => $get('set_preview_picture', 'Y') === 'Y',
            'set_detail_picture' => $get('set_detail_picture', 'Y') === 'Y',
            'image_max_bytes' => (int) $get('image_max_bytes', '5242880'),
            'image_timeout' => (int) $get('image_timeout', '15'),
            'allowlist_url' => (string) $get('allowlist_url', 'https://copybara.ai/.well-known/copybara-publisher.json'),
            'trusted_proxies' => $proxies,
            'clients' => $clients,
        ];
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
