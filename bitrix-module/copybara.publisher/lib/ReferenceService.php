<?php
namespace Copybara\Publisher;

class ReferenceService
{
    /** @var MemoryStore|object */
    private $store;
    /** @var array */
    private $allowedSectionIds;
    /** @var array */
    private $allowedAuthorIds;
    /** @var array */
    private $allowedTypeIds;

    public function __construct($store, array $allowedSectionIds = [], array $allowedAuthorIds = [], array $allowedTypeIds = [])
    {
        $this->store = $store;
        $this->allowedSectionIds = array_map('intval', $allowedSectionIds);
        $this->allowedAuthorIds = array_map('intval', $allowedAuthorIds);
        $this->allowedTypeIds = array_map('intval', $allowedTypeIds);
    }

    public function list()
    {
        return [
            'iblock_id' => (int) $this->store->iblockId,
            'sections' => $this->publicCatalog($this->store->sections, $this->allowedSectionIds),
            'authors' => $this->publicCatalog(isset($this->store->authors) ? $this->store->authors : [], $this->allowedAuthorIds),
            'types' => $this->publicCatalog(isset($this->store->types) ? $this->store->types : [], $this->allowedTypeIds),
            'properties' => $this->store->properties,
        ];
    }

    public function requireSection($sectionId)
    {
        return $this->requireCatalogItem(
            $this->lookup($this->store, 'sectionById', isset($this->store->sections) ? $this->store->sections : [], $sectionId),
            $this->allowedSectionIds,
            'Unknown or inactive section',
            'Section is not allowed'
        );
    }

    public function requireAuthor($authorId)
    {
        return $this->requireCatalogItem(
            $this->lookup($this->store, 'authorById', isset($this->store->authors) ? $this->store->authors : [], $authorId),
            $this->allowedAuthorIds,
            'Unknown or inactive author',
            'Author is not allowed',
            'invalid_author'
        );
    }

    public function requireType($typeId)
    {
        return $this->requireCatalogItem(
            $this->lookup($this->store, 'typeById', isset($this->store->types) ? $this->store->types : [], $typeId),
            $this->allowedTypeIds,
            'Unknown or inactive type',
            'Type is not allowed',
            'invalid_type'
        );
    }

    private function publicCatalog($items, array $allowed)
    {
        $out = [];
        if (!is_array($items)) {
            return $out;
        }
        foreach ($items as $item) {
            if (empty($item['active'])) {
                continue;
            }
            if ($allowed && !in_array((int) $item['id'], $allowed, true)) {
                continue;
            }
            $out[] = [
                'id' => (int) $item['id'],
                'code' => (string) $item['code'],
                'name' => (string) $item['name'],
            ];
        }
        return $out;
    }

    private function lookup($store, $method, array $fallback, $id)
    {
        if (is_object($store) && method_exists($store, $method)) {
            return $store->{$method}($id);
        }
        foreach ($fallback as $item) {
            if ((int) $item['id'] === (int) $id) {
                return $item;
            }
        }
        return null;
    }

    private function requireCatalogItem($item, array $allowed, $missing, $denied, $code = 'invalid_section')
    {
        if (!$item || empty($item['active'])) {
            throw new ApiException($missing, 422, $code);
        }
        if ($allowed && !in_array((int) $item['id'], $allowed, true)) {
            throw new ApiException($denied, 422, $code);
        }
        return $item;
    }
}
