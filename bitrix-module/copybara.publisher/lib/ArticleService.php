<?php
namespace Copybara\Publisher;

class ArticleService
{
    /** @var MemoryStore|object */
    private $store;
    /** @var ReferenceService */
    private $references;
    /** @var HtmlSanitizer */
    private $unused;
    /** @var MediaFetcher|null */
    private $media;
    /** @var array */
    private $config;

    public function __construct($store, ReferenceService $references, array $config = [], ?MediaFetcher $media = null)
    {
        $this->store = $store;
        $this->references = $references;
        $this->config = $config;
        $this->media = $media;
    }

    public function create($client, array $payload, $idempotencyKey = '')
    {
        $this->applyIncomingMap($payload);
        $externalId = $this->externalId($payload, $idempotencyKey);
        $normalized = $this->normalizePayload($payload, false);
        $this->assertPublishAllowed($client, $normalized);
        $hash = $this->payloadHash($normalized);
        $existing = $this->store->findMap($client['client_id'], $externalId);
        if ($existing) {
            if (hash_equals((string) $existing['payload_hash'], $hash)) {
                $element = $this->store->getElement($existing['element_id']);
                return $this->result($existing, $element, true, 200);
            }
            throw new ApiException('Article with this external_id already exists with a different payload', 409, 'conflict');
        }

        $elementId = $this->writeElement(null, $normalized);
        $row = [
            'client_id' => $client['client_id'],
            'external_id' => $externalId,
            'iblock_id' => (int) $this->store->iblockId,
            'element_id' => $elementId,
            'payload_hash' => $hash,
            'status' => $normalized['status'],
            'created_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
        ];
        $this->store->saveMap($row);
        return $this->result($row, $this->store->getElement($elementId), false, 201);
    }

    public function get($client, $externalId)
    {
        $row = $this->requireMap($client, $externalId);
        $element = $this->store->getElement($row['element_id']);
        if (!$element) {
            throw new ApiException('Article not found', 404, 'not_found');
        }
        return $this->result($row, $element, false, 200);
    }

    public function update($client, $externalId, array $payload)
    {
        if (empty($client['can_update'])) {
            throw new ApiException('Client cannot update articles', 403, 'forbidden');
        }
        $row = $this->requireMap($client, $externalId);
        if (empty($payload['iblock_id']) && !empty($row['iblock_id'])) {
            $payload['iblock_id'] = (int) $row['iblock_id'];
        }
        $this->applyIncomingMap($payload);
        $normalized = $this->normalizePayload($payload, true);
        $this->assertPublishAllowed($client, $normalized);
        $this->writeElement((int) $row['element_id'], $normalized);
        $row['payload_hash'] = $this->payloadHash($normalized);
        $row['status'] = $normalized['status'];
        $row['updated_at'] = gmdate('c');
        $this->store->saveMap($row);
        return $this->result($row, $this->store->getElement($row['element_id']), false, 200);
    }

    public function publish($client, $externalId)
    {
        if (empty($client['can_publish'])) {
            throw new ApiException('Client cannot publish articles', 403, 'forbidden');
        }
        $row = $this->requireMap($client, $externalId);
        $this->store->updateElement((int) $row['element_id'], [
            'ACTIVE' => 'Y',
            'STATUS' => 'published',
        ]);
        $row['status'] = 'published';
        $row['updated_at'] = gmdate('c');
        $this->store->saveMap($row);
        return $this->result($row, $this->store->getElement($row['element_id']), false, 200);
    }

    private function requireMap($client, $externalId)
    {
        $externalId = trim((string) $externalId);
        if ($externalId === '') {
            throw new ApiException('external_id is required', 400, 'bad_request');
        }
        $row = $this->store->findMap($client['client_id'], $externalId);
        if (!$row) {
            throw new ApiException('Article not found', 404, 'not_found');
        }
        return $row;
    }

    private function externalId(array $payload, $idempotencyKey)
    {
        $id = '';
        if (!empty($payload['external_id'])) {
            $id = trim((string) $payload['external_id']);
        } elseif ($idempotencyKey !== '') {
            $id = trim((string) $idempotencyKey);
        }
        if ($id === '') {
            throw new ApiException('external_id is required', 400, 'bad_request');
        }
        return $id;
    }

    private function normalizePayload(array $payload, $partial)
    {
        $title = isset($payload['title']) ? trim((string) $payload['title']) : '';
        if (!$partial && $title === '') {
            throw new ApiException('title is required', 422, 'validation_error');
        }
        $status = isset($payload['status']) ? strtolower(trim((string) $payload['status'])) : '';
        if ($status === '') {
            $status = isset($this->config['default_status']) ? $this->config['default_status'] : 'draft';
        }
        if (!in_array($status, ['draft', 'published'], true)) {
            throw new ApiException('status must be draft or published', 422, 'validation_error');
        }
        if ($status === 'published' && empty($payload['_client_can_publish']) && empty($this->config['_force_publish_check_skip'])) {
            // publish flag is checked by caller via client; keep draft unless client may publish
        }
        $sectionId = $this->payloadId($payload, ['section_id', 'rubric_id']);
        $section = null;
        if ($sectionId > 0) {
            $section = $this->references->requireSection($sectionId);
        } elseif (!$partial) {
            throw new ApiException('section_id is required', 422, 'validation_error');
        }

        $author = $this->resolveCatalogValue(
            $payload,
            ['author_id'],
            'author_property',
            'default_author_id',
            'requireAuthor',
            'author_id is required',
            $partial
        );
        $type = $this->resolveCatalogValue(
            $payload,
            ['type_id'],
            'type_property',
            'default_type_id',
            'requireType',
            'type_id is required',
            $partial
        );

        $html = isset($payload['detail_html']) ? (string) $payload['detail_html'] : (isset($payload['html']) ? (string) $payload['html'] : '');
        $html = HtmlSanitizer::sanitize($html);
        $lead = isset($payload['lead']) ? trim(strip_tags((string) $payload['lead'])) : '';
        $slugSrc = isset($payload['slug']) && trim((string) $payload['slug']) !== ''
            ? (string) $payload['slug']
            : $title;
        $publishAt = isset($payload['publish_at']) ? (string) $payload['publish_at'] : null;
        $code = $section ? SlugBuilder::build($section['code'], $slugSrc, $publishAt) : null;

        $coverUrl = isset($payload['cover_url']) ? trim((string) $payload['cover_url']) : '';
        $cover = null;
        if ($coverUrl !== '') {
            if ($this->media) {
                $cover = $this->media->fetch($coverUrl);
            } else {
                // Validate URL without downloading when media fetcher is not injected.
                $checker = new MediaFetcher();
                $checker->assertSafeUrl($coverUrl);
            }
        }

        $tags = [];
        if (!empty($payload['tags']) && is_array($payload['tags'])) {
            foreach ($payload['tags'] as $tag) {
                $tag = trim((string) $tag);
                if ($tag !== '') {
                    $tags[] = $tag;
                }
            }
        }

        $seo = [];
        if (!empty($payload['seo']) && is_array($payload['seo'])) {
            $seo = [
                'title' => isset($payload['seo']['title']) ? trim((string) $payload['seo']['title']) : '',
                'description' => isset($payload['seo']['description']) ? trim((string) $payload['seo']['description']) : '',
                'keywords' => isset($payload['seo']['keywords']) ? trim((string) $payload['seo']['keywords']) : '',
            ];
        }

        return [
            'title' => $title,
            'lead' => $lead,
            'detail_html' => $html,
            'section_id' => $section ? (int) $section['id'] : 0,
            'section_code' => $section ? (string) $section['code'] : '',
            'author_id' => $author ? (int) $author['id'] : 0,
            'type_id' => $type ? (int) $type['id'] : 0,
            'code' => $code,
            'status' => $status,
            'cover_url' => $coverUrl,
            'cover' => $cover,
            'cover_alt' => isset($payload['cover_alt']) ? trim((string) $payload['cover_alt']) : '',
            'tags' => $tags,
            'seo' => $seo,
            'publish_at' => $publishAt,
        ];
    }

    public function assertPublishAllowed($client, array $normalized)
    {
        if ($normalized['status'] === 'published' && empty($client['can_publish'])) {
            throw new ApiException('Client cannot publish articles', 403, 'forbidden');
        }
    }

    private function writeElement($elementId, array $normalized)
    {
        $mapper = new PropertyMapper(isset($this->store->properties) ? $this->store->properties : []);
        $symbolic = [];
        if (!empty($this->config['lead_property'])) {
            $symbolic[$this->config['lead_property']] = $normalized['lead'];
        } else {
            $symbolic['LEAD'] = $normalized['lead'];
        }
        if ($normalized['cover_url'] !== '') {
            $coverCode = !empty($this->config['cover_property']) ? $this->config['cover_property'] : 'COVER';
            $symbolic[$coverCode] = $normalized['cover_url'];
        }
        if ($normalized['tags']) {
            $tagsCode = !empty($this->config['tags_property']) ? $this->config['tags_property'] : 'TAGS';
            $symbolic[$tagsCode] = implode(',', $normalized['tags']);
        }
        $sectionProperty = $this->configCode('section_property');
        if ($sectionProperty !== '' && $normalized['section_id'] > 0) {
            $symbolic[$sectionProperty] = $normalized['section_id'];
        }
        $authorProperty = $this->configCode('author_property');
        if ($authorProperty !== '' && $normalized['author_id'] > 0) {
            $symbolic[$authorProperty] = $normalized['author_id'];
        }
        $typeProperty = $this->configCode('type_property');
        if ($typeProperty !== '' && $normalized['type_id'] > 0) {
            $symbolic[$typeProperty] = $normalized['type_id'];
        }
        $props = $mapper->mapValues($symbolic);
        $fields = [
            'NAME' => $normalized['title'] !== '' ? $normalized['title'] : null,
            'CODE' => $normalized['code'],
            'IBLOCK_ID' => (int) $this->store->iblockId,
            'IBLOCK_SECTION_ID' => $sectionProperty === '' ? ($normalized['section_id'] ?: null) : null,
            'DETAIL_TEXT' => $normalized['detail_html'],
            'DETAIL_TEXT_TYPE' => 'html',
            'PREVIEW_TEXT' => $normalized['lead'],
            'ACTIVE' => $normalized['status'] === 'published' ? 'Y' : 'N',
            'STATUS' => $normalized['status'],
            'PROPERTY_VALUES' => $props,
            'SEO' => $normalized['seo'],
            'COVER' => $normalized['cover'],
        ];
        $fields = array_filter($fields, function ($v) {
            return $v !== null;
        });
        if ($elementId) {
            $this->store->updateElement($elementId, $fields);
            return $elementId;
        }
        if (empty($fields['NAME'])) {
            throw new ApiException('title is required', 422, 'validation_error');
        }
        return $this->store->addElement($fields);
    }

    private function applyIncomingMap(array $payload)
    {
        $mapping = [];
        if (!empty($payload['mapping']) && is_array($payload['mapping'])) {
            $mapping = $payload['mapping'];
        }
        foreach (['section_mode', 'section_property', 'lead_property', 'cover_property', 'tags_property', 'author_property', 'type_property'] as $key) {
            if (isset($payload[$key])) {
                $mapping[$key] = $payload[$key];
            }
        }
        $iblockId = 0;
        if (!empty($payload['iblock_id'])) {
            $iblockId = (int) $payload['iblock_id'];
        } elseif (!empty($mapping['iblock_id'])) {
            $iblockId = (int) $mapping['iblock_id'];
        }
        if ($iblockId <= 0 && !$mapping) {
            return;
        }
        if (!method_exists($this->store, 'applyMapping')) {
            return;
        }
        $applied = $this->store->applyMapping($iblockId, $mapping);
        if (is_array($applied)) {
            foreach ($applied as $key => $value) {
                $this->config[$key] = $value;
            }
        }
    }

    private function payloadId(array $payload, array $keys)
    {
        foreach ($keys as $key) {
            if (isset($payload[$key]) && (int) $payload[$key] > 0) {
                return (int) $payload[$key];
            }
        }
        return 0;
    }

    private function configCode($key)
    {
        return isset($this->config[$key]) ? strtoupper(trim((string) $this->config[$key])) : '';
    }

    private function resolveCatalogValue(array $payload, array $keys, $propertyKey, $defaultKey, $requireMethod, $missingMessage, $partial)
    {
        if ($this->configCode($propertyKey) === '') {
            return null;
        }
        $id = $this->payloadId($payload, $keys);
        if ($id <= 0 && isset($this->config[$defaultKey])) {
            $id = (int) $this->config[$defaultKey];
        }
        if ($id <= 0) {
            if ($partial) {
                return null;
            }
            throw new ApiException($missingMessage, 422, 'validation_error');
        }
        return $this->references->{$requireMethod}($id);
    }

    private function payloadHash(array $normalized)
    {
        $copy = $normalized;
        unset($copy['cover']);
        return hash('sha256', json_encode($copy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function result(array $row, $element, $duplicate, $http)
    {
        $active = is_array($element) && isset($element['ACTIVE']) ? $element['ACTIVE'] : 'N';
        $code = is_array($element) && isset($element['CODE']) ? $element['CODE'] : '';
        return [
            'http' => $http,
            'body' => [
                'status' => 'success',
                'duplicate' => (bool) $duplicate,
                'external_id' => $row['external_id'],
                'element_id' => (int) $row['element_id'],
                'url' => $code !== '' ? '/' . $code . '/' : null,
                'active' => $active,
                'article_status' => $row['status'],
            ],
        ];
    }
}
