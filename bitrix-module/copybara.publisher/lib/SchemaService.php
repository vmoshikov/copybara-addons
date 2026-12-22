<?php
namespace Copybara\Publisher;

class SchemaService
{
    /** @var MemoryStore|object */
    private $store;
    /** @var ReferenceService */
    private $references;

    public function __construct($store, ReferenceService $references)
    {
        $this->store = $store;
        $this->references = $references;
    }

    public function describe(array $query = [])
    {
        $iblocks = method_exists($this->store, 'listIblocks') ? $this->store->listIblocks() : [];
        $suggested = MappingSuggester::suggest($iblocks);
        $iblockId = isset($query['iblock_id']) ? (int) $query['iblock_id'] : (int) $suggested['iblock_id'];
        $mapping = $suggested;
        foreach (['section_mode', 'section_property', 'lead_property', 'cover_property', 'tags_property', 'author_property', 'type_property'] as $key) {
            if (isset($query[$key]) && trim((string) $query[$key]) !== '') {
                $mapping[$key] = trim((string) $query[$key]);
            }
        }
        if ($iblockId > 0 && method_exists($this->store, 'applyMapping')) {
            $this->store->applyMapping($iblockId, $mapping);
        }
        $selected = null;
        foreach ($iblocks as $iblock) {
            if ((int) $iblock['id'] === $iblockId) {
                $selected = $iblock;
                break;
            }
        }
        if ($iblockId > 0 && !$selected && method_exists($this->store, 'describeIblock')) {
            $selected = $this->store->describeIblock($iblockId);
        }
        if ($iblockId > 0 && $selected) {
            $mapping = MappingSuggester::mappingFor($selected);
            foreach (['section_mode', 'section_property', 'lead_property', 'cover_property', 'tags_property', 'author_property', 'type_property'] as $key) {
                if (isset($query[$key]) && trim((string) $query[$key]) !== '') {
                    $mapping[$key] = trim((string) $query[$key]);
                }
            }
            $mapping['iblock_id'] = $iblockId;
        }

        return [
            'iblocks' => $this->publicIblocks($iblocks),
            'suggested' => $suggested,
            'iblock' => $selected,
            'mapping' => $mapping,
            'references' => $this->references->list(),
        ];
    }

    private function publicIblocks(array $iblocks)
    {
        $out = [];
        foreach ($iblocks as $iblock) {
            $out[] = [
                'id' => (int) $iblock['id'],
                'code' => (string) $iblock['code'],
                'name' => (string) $iblock['name'],
                'type' => (string) $iblock['type'],
                'section_count' => isset($iblock['section_count']) ? (int) $iblock['section_count'] : 0,
                'properties' => isset($iblock['properties']) ? $iblock['properties'] : [],
            ];
        }
        return $out;
    }
}
