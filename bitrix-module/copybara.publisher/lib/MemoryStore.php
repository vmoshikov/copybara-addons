<?php
namespace Copybara\Publisher;

/**
 * In-memory catalog + article map for unit tests and local dry-runs.
 */
class MemoryStore
{
    public $iblockId = 2;
    public $sections = [];
    public $properties = [];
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
        foreach ($this->sections as $section) {
            if ((int) $section['id'] === (int) $id) {
                return $section;
            }
        }
        return null;
    }
}
