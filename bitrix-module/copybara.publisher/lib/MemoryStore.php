<?php
namespace Copybara\Publisher;

/**
 * In-memory catalog + article map for unit tests and local dry-runs.
 */
class MemoryStore
{
    public $iblockId = 2;
    public $sections = [];
    public $authors = [];
    public $types = [];
    public $properties = [];
    public $propertyMeta = [];
    public $iblocks = [];
    public $mapping = [];
    public $elements = [];
    public $map = [];
    public $nextId = 100;

    public function __construct()
    {
        $this->sections = [
            ['id' => 10, 'code' => 'news', 'name' => 'Новости', 'active' => true],
            ['id' => 11, 'code' => 'blog', 'name' => 'Блог', 'active' => true],
        ];
        $this->properties = [
            'LEAD' => 21,
            'COVER' => 22,
            'TAGS' => 23,
        ];
        $this->propertyMeta = [
            ['id' => 21, 'code' => 'LEAD', 'name' => 'Лид', 'type' => 'S', 'user_type' => '', 'link_iblock_id' => 0, 'multiple' => false],
            ['id' => 22, 'code' => 'COVER', 'name' => 'Обложка', 'type' => 'S', 'user_type' => '', 'link_iblock_id' => 0, 'multiple' => false],
            ['id' => 23, 'code' => 'TAGS', 'name' => 'Теги', 'type' => 'S', 'user_type' => '', 'link_iblock_id' => 0, 'multiple' => false],
        ];
        $this->iblocks = [
            [
                'id' => 2,
                'code' => 'news',
                'name' => 'Новости',
                'type' => 'news',
                'section_count' => 2,
                'properties' => $this->propertyMeta,
            ],
            [
                'id' => 8,
                'code' => 'catalog',
                'name' => 'Каталог',
                'type' => 'catalog',
                'section_count' => 0,
                'properties' => [
                    ['id' => 90, 'code' => 'PRICE', 'name' => 'Цена', 'type' => 'N', 'user_type' => '', 'link_iblock_id' => 0, 'multiple' => false],
                ],
            ],
        ];
        $this->mapping = [
            'iblock_id' => 2,
            'section_mode' => 'sections',
            'section_property' => '',
            'lead_property' => 'LEAD',
            'cover_property' => 'COVER',
            'tags_property' => 'TAGS',
            'author_property' => '',
            'type_property' => '',
        ];
    }

    public static function propertyCatalog()
    {
        $store = new self();
        $store->sections = [
            ['id' => 193275, 'code' => 'interesy', 'name' => 'Интересы', 'active' => true],
            ['id' => 237781, 'code' => 'novosti', 'name' => 'Новости', 'active' => true],
        ];
        $store->authors = [
            ['id' => 184, 'code' => 'editor', 'name' => 'Редактор', 'active' => true],
        ];
        $store->types = [
            ['id' => 32, 'code' => 'article', 'name' => 'Статья', 'active' => true],
            ['id' => 33, 'code' => 'news', 'name' => 'Новость', 'active' => true],
        ];
        $store->properties = [
            'LEAD' => 21,
            'COVER' => 22,
            'TAGS' => 23,
            'RUBRIKA' => 41,
            'AUTHOR' => 42,
            'TYPE' => 43,
            'SUBTITLE' => 44,
            'IMAGES' => 45,
        ];
        $store->propertyMeta = [
            ['id' => 44, 'code' => 'SUBTITLE', 'name' => 'Подзаголовок', 'type' => 'S', 'user_type' => '', 'link_iblock_id' => 0, 'multiple' => false],
            ['id' => 45, 'code' => 'IMAGES', 'name' => 'Картинка', 'type' => 'S', 'user_type' => '', 'link_iblock_id' => 0, 'multiple' => false],
            ['id' => 41, 'code' => 'RUBRIKA', 'name' => 'Рубрика', 'type' => 'E', 'user_type' => '', 'link_iblock_id' => 1, 'multiple' => false],
            ['id' => 42, 'code' => 'AUTHOR', 'name' => 'Автор', 'type' => 'S', 'user_type' => 'UserID', 'link_iblock_id' => 0, 'multiple' => false],
            ['id' => 43, 'code' => 'TYPE', 'name' => 'Тип', 'type' => 'L', 'user_type' => '', 'link_iblock_id' => 0, 'multiple' => false],
        ];
        $store->iblocks = [
            [
                'id' => 2,
                'code' => 'news',
                'name' => 'Новости',
                'type' => 'news',
                'section_count' => 0,
                'properties' => $store->propertyMeta,
            ],
        ];
        $store->mapping = [
            'iblock_id' => 2,
            'section_mode' => 'property',
            'section_property' => 'RUBRIKA',
            'lead_property' => 'SUBTITLE',
            'cover_property' => 'IMAGES',
            'tags_property' => '',
            'author_property' => 'AUTHOR',
            'type_property' => 'TYPE',
        ];
        return $store;
    }

    public function listIblocks()
    {
        return $this->iblocks;
    }

    public function describeIblock($iblockId)
    {
        foreach ($this->iblocks as $iblock) {
            if ((int) $iblock['id'] === (int) $iblockId) {
                return $iblock;
            }
        }
        return null;
    }

    public function applyMapping($iblockId, array $mapping)
    {
        $iblock = $this->describeIblock($iblockId > 0 ? $iblockId : $this->iblockId);
        if (!$iblock) {
            throw new ApiException('Unknown iblock', 422, 'invalid_iblock');
        }
        $known = [];
        foreach ($iblock['properties'] as $property) {
            $known[strtoupper($property['code'])] = (int) $property['id'];
        }
        foreach (['lead_property', 'cover_property', 'tags_property', 'section_property', 'author_property', 'type_property'] as $key) {
            if (!isset($mapping[$key])) {
                continue;
            }
            $code = strtoupper(trim((string) $mapping[$key]));
            if ($code !== '' && !isset($known[$code])) {
                throw new ApiException('Unknown property ' . $code, 422, 'invalid_property');
            }
        }
        $this->iblockId = (int) $iblock['id'];
        $this->properties = $known;
        $this->propertyMeta = $iblock['properties'];
        $next = $this->mapping;
        $next['iblock_id'] = $this->iblockId;
        foreach (['section_mode', 'section_property', 'lead_property', 'cover_property', 'tags_property', 'author_property', 'type_property'] as $key) {
            if (array_key_exists($key, $mapping)) {
                $next[$key] = $mapping[$key];
            }
        }
        if (isset($mapping['section_mode']) && $mapping['section_mode'] === 'sections') {
            $next['section_property'] = '';
        }
        $this->mapping = $next;
        return $next;
    }

    public function currentMapping()
    {
        return $this->mapping;
    }

    public function findMap($clientId, $externalId)
    {
        $key = $clientId . "\0" . $externalId;
        return isset($this->map[$key]) ? $this->map[$key] : null;
    }

    public function saveMap(array $row)
    {
        $key = $row['client_id'] . "\0" . $row['external_id'];
        $this->map[$key] = $row;
    }

    public function addElement(array $fields)
    {
        $id = $this->nextId++;
        $fields['ID'] = $id;
        $this->elements[$id] = $fields;
        return $id;
    }

    public function updateElement($id, array $fields)
    {
        if (!isset($this->elements[$id])) {
            throw new ApiException('Element not found', 404, 'not_found');
        }
        $this->elements[$id] = array_merge($this->elements[$id], $fields);
        $this->elements[$id]['ID'] = $id;
    }

    public function getElement($id)
    {
        return isset($this->elements[$id]) ? $this->elements[$id] : null;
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
}
