<?php
namespace Copybara\Publisher\Bitrix;

use Copybara\Publisher\ApiException;
use Copybara\Publisher\PropertyMapper;

class Store
{
    public $iblockId;
    public $sections = [];
    public $properties = [];
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->iblockId = (int) $config['iblock_id'];
        $this->loadSections();
        $this->loadProperties();
    }

    public function findMap($clientId, $externalId)
    {
        $row = ArticleMapTable::getList([
            'filter' => [
                '=CLIENT_ID' => $clientId,
                '=EXTERNAL_ID' => $externalId,
            ],
            'limit' => 1,
        ])->fetch();
        if (!$row) {
            return null;
        }
        return [
            'client_id' => $row['CLIENT_ID'],
            'external_id' => $row['EXTERNAL_ID'],
            'iblock_id' => (int) $row['IBLOCK_ID'],
            'element_id' => (int) $row['ELEMENT_ID'],
            'payload_hash' => $row['PAYLOAD_HASH'],
            'status' => $row['STATUS'],
        ];
    }

    public function saveMap(array $row)
    {
        $existing = ArticleMapTable::getList([
            'filter' => [
                '=CLIENT_ID' => $row['client_id'],
                '=EXTERNAL_ID' => $row['external_id'],
            ],
            'limit' => 1,
        ])->fetch();
        $fields = [
            'CLIENT_ID' => $row['client_id'],
            'EXTERNAL_ID' => $row['external_id'],
            'IBLOCK_ID' => $this->iblockId,
            'ELEMENT_ID' => (int) $row['element_id'],
            'PAYLOAD_HASH' => $row['payload_hash'],
            'STATUS' => $row['status'],
            'UPDATED_AT' => new \Bitrix\Main\Type\DateTime(),
        ];
        if ($existing) {
            ArticleMapTable::update($existing['ID'], $fields);
            return;
        }
        $fields['CREATED_AT'] = new \Bitrix\Main\Type\DateTime();
        ArticleMapTable::add($fields);
    }

    public function addElement(array $fields)
    {
        $this->ensureIblock();
        $el = new \CIBlockElement();
        $payload = $this->toBitrixFields($fields);
        $id = $el->Add($payload);
        if (!$id) {
            throw new ApiException('Failed to create element: ' . $el->LAST_ERROR, 500, 'iblock_error');
        }
        $this->applySeo((int) $id, isset($fields['SEO']) ? $fields['SEO'] : []);
        return (int) $id;
    }

    public function updateElement($id, array $fields)
    {
        $this->ensureIblock();
        $el = new \CIBlockElement();
        $payload = $this->toBitrixFields($fields);
        if (!$el->Update((int) $id, $payload)) {
            throw new ApiException('Failed to update element: ' . $el->LAST_ERROR, 500, 'iblock_error');
        }
        if (!empty($fields['PROPERTY_VALUES']) && is_array($fields['PROPERTY_VALUES'])) {
            \CIBlockElement::SetPropertyValuesEx((int) $id, $this->iblockId, $fields['PROPERTY_VALUES']);
        }
        $this->applySeo((int) $id, isset($fields['SEO']) ? $fields['SEO'] : []);
    }

    public function getElement($id)
    {
        $res = \CIBlockElement::GetByID((int) $id);
        $row = $res ? $res->GetNext() : null;
        if (!$row) {
            return null;
        }
        return [
            'ID' => (int) $row['ID'],
            'CODE' => $row['CODE'],
            'ACTIVE' => $row['ACTIVE'],
            'NAME' => $row['NAME'],
        ];
    }

    public function sectionById($id)
    {
        foreach ($this->sections as $section) {
            if ((int) $section['id'] === (int) $id) {
                return $section;
            }
        }
        return null;
    }

    private function ensureIblock()
    {
        if ($this->iblockId <= 0) {
            throw new ApiException('iblock_id is not configured', 500, 'not_configured');
        }
        if (!\Bitrix\Main\Loader::includeModule('iblock')) {
            throw new ApiException('iblock module is required', 500, 'not_configured');
        }
    }

    private function toBitrixFields(array $fields)
    {
        $out = [
            'IBLOCK_ID' => $this->iblockId,
        ];
        foreach (['NAME', 'CODE', 'DETAIL_TEXT', 'DETAIL_TEXT_TYPE', 'PREVIEW_TEXT', 'ACTIVE', 'IBLOCK_SECTION_ID'] as $key) {
            if (array_key_exists($key, $fields) && $fields[$key] !== null && $fields[$key] !== '') {
                $out[$key] = $fields[$key];
            }
        }
        if (!empty($fields['PROPERTY_VALUES']) && is_array($fields['PROPERTY_VALUES'])) {
            $out['PROPERTY_VALUES'] = $fields['PROPERTY_VALUES'];
        }
        if (!empty($fields['COVER']['body'])) {
            $tmp = tempnam(sys_get_temp_dir(), 'cbcover');
            file_put_contents($tmp, $fields['COVER']['body']);
            $file = \CFile::MakeFileArray($tmp);
            if (is_array($file)) {
                $file['name'] = 'cover.' . $this->extFromMime($fields['COVER']['mime']);
                if (!empty($this->config['set_preview_picture'])) {
                    $out['PREVIEW_PICTURE'] = $file;
                }
                if (!empty($this->config['set_detail_picture'])) {
                    $out['DETAIL_PICTURE'] = $file;
                }
            }
        }
        return $out;
    }

    private function applySeo($elementId, array $seo)
    {
        if (empty($this->config['seo_enabled']) || !$seo) {
            return;
        }
        if (!class_exists('\\Bitrix\\Iblock\\InheritedProperty\\ElementTemplates')) {
            return;
        }
        $templates = new \Bitrix\Iblock\InheritedProperty\ElementTemplates($this->iblockId, $elementId);
        $set = [];
        if (!empty($seo['title'])) {
            $set['ELEMENT_META_TITLE'] = $seo['title'];
        }
        if (!empty($seo['description'])) {
            $set['ELEMENT_META_DESCRIPTION'] = $seo['description'];
        }
        if (!empty($seo['keywords'])) {
            $set['ELEMENT_META_KEYWORDS'] = $seo['keywords'];
        }
        if ($set) {
            $templates->set($set);
        }
    }

    private function loadSections()
    {
        $this->sections = [];
        if ($this->iblockId <= 0 || !\Bitrix\Main\Loader::includeModule('iblock')) {
            return;
        }
        $res = \CIBlockSection::GetList(
            ['SORT' => 'ASC'],
            ['IBLOCK_ID' => $this->iblockId, 'ACTIVE' => 'Y'],
            false,
            ['ID', 'CODE', 'NAME', 'ACTIVE']
        );
        while ($row = $res->GetNext()) {
            $this->sections[] = [
                'id' => (int) $row['ID'],
                'code' => $row['CODE'] !== '' ? $row['CODE'] : ('section' . $row['ID']),
                'name' => $row['NAME'],
                'active' => $row['ACTIVE'] === 'Y',
            ];
        }
    }

    private function loadProperties()
    {
        $this->properties = [];
        if ($this->iblockId <= 0 || !\Bitrix\Main\Loader::includeModule('iblock')) {
            return;
        }
        $res = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $this->iblockId, 'ACTIVE' => 'Y']);
        $byCode = [];
        while ($row = $res->Fetch()) {
            $byCode[strtoupper($row['CODE'])] = (int) $row['ID'];
        }
        foreach (['lead_property' => 'LEAD', 'cover_property' => 'COVER', 'tags_property' => 'TAGS'] as $opt => $fallback) {
            $code = strtoupper((string) $this->config[$opt]);
            if ($code !== '' && isset($byCode[$code])) {
                $this->properties[$code] = $byCode[$code];
            } elseif (isset($byCode[$fallback])) {
                $this->properties[$fallback] = $byCode[$fallback];
            }
        }
        $mapper = new PropertyMapper($byCode);
        unset($mapper);
        // Keep full code map so configured symbolic codes resolve to numeric IDs.
        $this->properties = $byCode;
    }

    private function extFromMime($mime)
    {
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        return isset($map[$mime]) ? $map[$mime] : 'jpg';
    }
}
