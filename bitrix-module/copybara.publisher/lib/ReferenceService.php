<?php
namespace Copybara\Publisher;

class ReferenceService
{
    /** @var MemoryStore|object */
    private $store;
    /** @var array */
    private $allowedSectionIds;

    public function __construct($store, array $allowedSectionIds = [])
    {
        $this->store = $store;
        $this->allowedSectionIds = array_map('intval', $allowedSectionIds);
    }

    public function list()
    {
        $sections = [];
        foreach ($this->store->sections as $section) {
            if (empty($section['active'])) {
                continue;
            }
            if ($this->allowedSectionIds && !in_array((int) $section['id'], $this->allowedSectionIds, true)) {
                continue;
            }
            $sections[] = [
                'id' => (int) $section['id'],
                'code' => (string) $section['code'],
                'name' => (string) $section['name'],
            ];
        }
        return [
            'iblock_id' => (int) $this->store->iblockId,
            'sections' => $sections,
            'properties' => $this->store->properties,
        ];
    }

    public function requireSection($sectionId)
    {
        $section = $this->store->sectionById($sectionId);
        if (!$section || empty($section['active'])) {
            throw new ApiException('Unknown or inactive section', 422, 'invalid_section');
        }
        if ($this->allowedSectionIds && !in_array((int) $section['id'], $this->allowedSectionIds, true)) {
            throw new ApiException('Section is not allowed', 422, 'invalid_section');
        }
        return $section;
    }
}
