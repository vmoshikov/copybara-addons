<?php
namespace Copybara\Publisher;

class ArticleController
{
    /** @var ArticleService */
    private $articles;
    /** @var ReferenceService */
    private $references;
    /** @var SchemaService|null */
    private $schema;
    /** @var string */
    private $version;

    public function __construct(ArticleService $articles, ReferenceService $references, $version = '1.2.0', ?SchemaService $schema = null)
    {
        $this->articles = $articles;
        $this->references = $references;
        $this->schema = $schema;
        $this->version = $version;
    }

    public function dispatch($method, $path, $client, $rawBody, array $headers, array $query = [])
    {
        $method = strtoupper((string) $method);
        $path = '/' . trim((string) $path, '/');
        if ($path === '/health' && $method === 'GET') {
            return ['http' => 200, 'body' => ['status' => 'ok', 'module' => 'copybara.publisher', 'version' => $this->version]];
        }
        if ($path === '/schema' && $method === 'GET') {
            if (!$this->schema) {
                throw new ApiException('Schema discovery is unavailable', 500, 'not_configured');
            }
            return ['http' => 200, 'body' => ['status' => 'success'] + $this->schema->describe($query)];
        }
        if ($path === '/references' && $method === 'GET') {
            if ($this->schema && (!empty($query['iblock_id']) || !empty($query['section_property']) || !empty($query['section_mode']))) {
                $schema = $this->schema->describe($query);
                return ['http' => 200, 'body' => ['status' => 'success'] + $schema['references'] + ['mapping' => $schema['mapping']]];
            }
            return ['http' => 200, 'body' => ['status' => 'success'] + $this->references->list()];
        }

        $payload = [];
        if ($rawBody !== '' && $rawBody !== null) {
            $decoded = json_decode((string) $rawBody, true);
            if (!is_array($decoded)) {
                throw new ApiException('JSON body is required', 400, 'bad_request');
            }
            $payload = $decoded;
        }

        if ($path === '/articles' && $method === 'POST') {
            $idem = isset($headers['idempotency-key']) ? (string) $headers['idempotency-key'] : '';
            $result = $this->articles->create($client, $payload, $idem);
            return $result;
        }

        if (preg_match('#^/articles/([^/]+)$#', $path, $m)) {
            $externalId = rawurldecode($m[1]);
            if ($method === 'GET') {
                return $this->articles->get($client, $externalId);
            }
            if ($method === 'PATCH') {
                return $this->articles->update($client, $externalId, $payload);
            }
        }
        if (preg_match('#^/articles/([^/]+)/publish$#', $path, $m) && $method === 'POST') {
            return $this->articles->publish($client, rawurldecode($m[1]));
        }

        throw new ApiException('Not found', 404, 'not_found');
    }
}
