<?php
namespace Copybara\Publisher\Bitrix;

use Copybara\Publisher\ApiException;
use Copybara\Publisher\PropertyMapper;

class Store
{
    public $iblockId;
    public $sections = [];
    public $authors = [];
    public $types = [];
    public $properties = [];
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->iblockId = (int) $config['iblock_id'];
        $this->loadSections();
        $this->loadAuthors();
        $this->loadTypes();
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

    public function listIblocks()
    {
        $items = [];
        if (!\Bitrix\Main\Loader::includeModule('iblock')) {
            return $items;
        }
        $res = \CIBlock::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], ['ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N']);
        while ($row = $res->Fetch()) {
            $id = (int) $row['ID'];
            if (!$this->iblockAllowed($id)) {
                continue;
            }
            $items[] = $this->describeIblock($id, $row);
        }
        return $items;
    }

    public function describeIblock($iblockId, $row = null)
    {
        $iblockId = (int) $iblockId;
        if (!$row) {
            $res = \CIBlock::GetByID($iblockId);
            $row = $res ? $res->Fetch() : null;
        }
        if (!$row) {
            return null;
        }
        return [
            'id' => $iblockId,
            'code' => (string) $row['CODE'],
            'name' => (string) $row['NAME'],
            'type' => (string) $row['IBLOCK_TYPE_ID'],
            'section_count' => $this->countSections($iblockId),
            'properties' => $this->listPropertyMeta($iblockId),
        ];
    }

    public function applyMapping($iblockId, array $mapping)
    {
        $iblockId = (int) $iblockId;
        if ($iblockId <= 0) {
            $iblockId = (int) $this->config['iblock_id'];
        }
        if ($iblockId <= 0) {
            throw new ApiException('iblock_id is required', 422, 'validation_error');
        }
        if (!$this->iblockAllowed($iblockId)) {
            throw new ApiException('Iblock is not allowed', 422, 'invalid_iblock');
        }
        if (\Bitrix\Main\Loader::includeModule('iblock')) {
            $iblock = $this->describeIblock($iblockId);
            if (!$iblock) {
                throw new ApiException('Unknown iblock', 422, 'invalid_iblock');
            }
            $known = [];
            foreach ($iblock['properties'] as $property) {
                $known[strtoupper($property['code'])] = true;
            }
            foreach (['lead_property', 'cover_property', 'tags_property', 'section_property', 'author_property', 'type_property'] as $key) {
                if (!isset($mapping[$key])) {
                    continue;
                }
                $code = strtoupper(trim((string) $mapping[$key]));
                if ($code !== '' && empty($known[$code])) {
                    throw new ApiException('Unknown property ' . $code, 422, 'invalid_property');
                }
            }
        }
        $this->iblockId = $iblockId;
        $this->config['iblock_id'] = $iblockId;
        foreach (['lead_property', 'cover_property', 'tags_property', 'section_property', 'author_property', 'type_property'] as $key) {
            if (array_key_exists($key, $mapping)) {
                $this->config[$key] = trim((string) $mapping[$key]);
            }
        }
        if (isset($mapping['section_mode']) && $mapping['section_mode'] === 'sections') {
            $this->config['section_property'] = '';
        }
        $this->loadSections();
        $this->loadAuthors();
        $this->loadTypes();
        $this->loadProperties();
        return $this->config;
    }

    public function currentMapping()
    {
        return [
            'iblock_id' => (int) $this->iblockId,
            'section_mode' => trim((string) $this->config['section_property']) === '' ? 'sections' : 'property',
            'section_property' => (string) $this->config['section_property'],
            'lead_property' => (string) $this->config['lead_property'],
            'cover_property' => (string) $this->config['cover_property'],
            'tags_property' => (string) $this->config['tags_property'],
            'author_property' => (string) $this->config['author_property'],
            'type_property' => (string) $this->config['type_property'],
        ];
    }

    public function sectionById($id)
    {
        return $this->catalogById($this->sections, $id);
    }

    public function authorById($id)
    {
        return $this->catalogById($this->authors, $id);
    }

    public function typeById($id)
    {
        return $this->catalogById($this->types, $id);
    }

    private function catalogById(array $items, $id)
    {
        foreach ($items as $item) {
            if ((int) $item['id'] === (int) $id) {
                return $item;
            }
        }
        return null;
    }

    private function iblockAllowed($iblockId)
    {
        $allowed = isset($this->config['allowed_iblock_ids']) && is_array($this->config['allowed_iblock_ids'])
            ? $this->config['allowed_iblock_ids']
            : [];
        if (!$allowed) {
            return true;
        }
        return in_array((int) $iblockId, array_map('intval', $allowed), true);
    }

    private function countSections($iblockId)
    {
        $count = 0;
        $res = \CIBlockSection::GetList([], ['IBLOCK_ID' => (int) $iblockId, 'ACTIVE' => 'Y'], false, ['ID']);
        while ($res->Fetch()) {
            $count++;
        }
        return $count;
    }

    private function listPropertyMeta($iblockId)
    {
        $items = [];
        $res = \CIBlockProperty::GetList(['SORT' => 'ASC'], ['IBLOCK_ID' => (int) $iblockId, 'ACTIVE' => 'Y']);
        while ($row = $res->Fetch()) {
            $items[] = [
                'id' => (int) $row['ID'],
                'code' => (string) $row['CODE'],
                'name' => (string) $row['NAME'],
                'type' => (string) $row['PROPERTY_TYPE'],
                'user_type' => isset($row['USER_TYPE']) ? (string) $row['USER_TYPE'] : '',
                'link_iblock_id' => (int) $row['LINK_IBLOCK_ID'],
                'multiple' => $row['MULTIPLE'] === 'Y',
            ];
        }
        return $items;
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
        $propertyCode = strtoupper(trim((string) (isset($this->config['section_property']) ? $this->config['section_property'] : '')));
        if ($propertyCode !== '') {
            $this->sections = $this->catalogFromProperty($propertyCode);
            return;
        }
        $this->sections = $this->sectionsCatalog($this->iblockId);
    }

    private function loadAuthors()
    {
        $this->authors = [];
        $propertyCode = strtoupper(trim((string) (isset($this->config['author_property']) ? $this->config['author_property'] : '')));
        if ($propertyCode === '' || $this->iblockId <= 0 || !\Bitrix\Main\Loader::includeModule('iblock')) {
            return;
        }
        $prop = $this->propertyByCode($propertyCode);
        if ($prop && $prop['PROPERTY_TYPE'] === 'E' && (int) $prop['LINK_IBLOCK_ID'] > 0) {
            $this->authors = $this->elementsCatalog((int) $prop['LINK_IBLOCK_ID']);
            return;
        }
        $this->authors = $this->usersCatalog();
    }

    private function loadTypes()
    {
        $this->types = [];
        $propertyCode = strtoupper(trim((string) (isset($this->config['type_property']) ? $this->config['type_property'] : '')));
        if ($propertyCode === '' || $this->iblockId <= 0 || !\Bitrix\Main\Loader::includeModule('iblock')) {
            return;
        }
        $this->types = $this->catalogFromProperty($propertyCode);
    }

    private function catalogFromProperty($code)
    {
        $prop = $this->propertyByCode($code);
        if (!$prop) {
            return [];
        }
        $type = (string) $prop['PROPERTY_TYPE'];
        $link = (int) $prop['LINK_IBLOCK_ID'];
        if ($type === 'E' && $link > 0) {
            return $this->elementsCatalog($link);
        }
        if ($type === 'G' && $link > 0) {
            return $this->sectionsCatalog($link);
        }
        if ($type === 'L') {
            return $this->enumCatalog((int) $prop['ID']);
        }
        return [];
    }

    private function propertyByCode($code)
    {
        $res = \CIBlockProperty::GetList([], [
            'IBLOCK_ID' => $this->iblockId,
            'CODE' => $code,
            'ACTIVE' => 'Y',
        ]);
        $row = $res ? $res->Fetch() : null;
        return is_array($row) ? $row : null;
    }

    private function sectionsCatalog($iblockId)
    {
        $items = [];
        $res = \CIBlockSection::GetList(
            ['SORT' => 'ASC'],
            ['IBLOCK_ID' => (int) $iblockId, 'ACTIVE' => 'Y'],
            false,
            ['ID', 'CODE', 'NAME', 'ACTIVE']
        );
        while ($row = $res->Fetch()) {
            $items[] = [
                'id' => (int) $row['ID'],
                'code' => $row['CODE'] !== '' && $row['CODE'] !== null ? $row['CODE'] : ('section' . $row['ID']),
                'name' => $row['NAME'],
                'active' => $row['ACTIVE'] === 'Y',
            ];
        }
        return $items;
    }

    private function elementsCatalog($iblockId)
    {
        $items = [];
        $res = \CIBlockElement::GetList(
            ['SORT' => 'ASC', 'NAME' => 'ASC'],
            ['IBLOCK_ID' => (int) $iblockId, 'ACTIVE' => 'Y'],
            false,
            false,
            ['ID', 'CODE', 'NAME', 'ACTIVE']
        );
        while ($row = $res->Fetch()) {
            $items[] = [
                'id' => (int) $row['ID'],
                'code' => $row['CODE'] !== '' && $row['CODE'] !== null ? $row['CODE'] : ('item' . $row['ID']),
                'name' => $row['NAME'],
                'active' => $row['ACTIVE'] === 'Y',
            ];
        }
        return $items;
    }

    private function enumCatalog($propertyId)
    {
        $items = [];
        $res = \CIBlockPropertyEnum::GetList(
            ['SORT' => 'ASC', 'VALUE' => 'ASC'],
            ['PROPERTY_ID' => (int) $propertyId]
        );
        while ($row = $res->Fetch()) {
            $xml = isset($row['XML_ID']) ? (string) $row['XML_ID'] : '';
            $items[] = [
                'id' => (int) $row['ID'],
                'code' => $xml !== '' ? $xml : ('enum' . $row['ID']),
                'name' => $row['VALUE'],
                'active' => true,
            ];
        }
        return $items;
    }

    private function usersCatalog()
    {
        $items = [];
        $by = 'ID';
        $order = 'ASC';
        $res = \CUser::GetList($by, $order, ['ACTIVE' => 'Y'], [
            'FIELDS' => ['ID', 'LOGIN', 'NAME', 'LAST_NAME', 'ACTIVE'],
        ]);
        while ($row = $res->Fetch()) {
            $name = trim((string) $row['NAME'] . ' ' . (string) $row['LAST_NAME']);
            if ($name === '') {
                $name = (string) $row['LOGIN'];
            }
            $items[] = [
                'id' => (int) $row['ID'],
                'code' => (string) $row['LOGIN'],
                'name' => $name,
                'active' => $row['ACTIVE'] === 'Y',
            ];
        }
        return $items;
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
