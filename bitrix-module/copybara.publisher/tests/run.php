<?php
/**
 * Unit tests for copybara.publisher core (no Bitrix runtime required).
 *
 *   php tests/run.php
 */

require dirname(__DIR__) . '/include.php';

use Copybara\Publisher\AllowList;
use Copybara\Publisher\ApiException;
use Copybara\Publisher\ArticleController;
use Copybara\Publisher\ArticleService;
use Copybara\Publisher\FrontController;
use Copybara\Publisher\HmacAuthenticator;
use Copybara\Publisher\HtmlSanitizer;
use Copybara\Publisher\Ip;
use Copybara\Publisher\MappingSuggester;
use Copybara\Publisher\MediaFetcher;
use Copybara\Publisher\MemoryStore;
use Copybara\Publisher\PropertyMapper;
use Copybara\Publisher\ReferenceService;
use Copybara\Publisher\SchemaService;
use Copybara\Publisher\SlugBuilder;

$failed = 0;
$passed = 0;

function t_assert($cond, $message)
{
    global $failed, $passed;
    if ($cond) {
        $passed++;
        echo "OK  $message\n";
        return;
    }
    $failed++;
    echo "FAIL  $message\n";
}

function t_throws($fn, $class, $message)
{
    try {
        $fn();
        t_assert(false, $message . ' (no exception)');
    } catch (Exception $e) {
        t_assert($e instanceof $class, $message . ' (' . get_class($e) . ': ' . $e->getMessage() . ')');
        return $e;
    }
    return null;
}

$client = [
    'client_id' => 'copybara',
    'token' => 'tok_live',
    'hmac_secret' => 'hmac_secret',
    'can_publish' => true,
    'can_update' => true,
    'enabled' => true,
];

// --- auth ---
$body = '{"hello":"world"}';
$ts = (string) time();
$headers = [
    'x-client-id' => 'copybara',
    'authorization' => 'Bearer tok_live',
    'x-timestamp' => $ts,
    'x-signature' => HmacAuthenticator::sign('hmac_secret', $ts, $body),
];
$auth = HmacAuthenticator::authenticate($headers, $body, [$client], (int) $ts);
t_assert($auth['client_id'] === 'copybara', 'HMAC accepts a valid signature');

$bad = $headers;
$bad['x-signature'] = 'deadbeef';
t_throws(function () use ($bad, $body, $client, $ts) {
    HmacAuthenticator::authenticate($bad, $body, [$client], (int) $ts);
}, ApiException::class, 'HMAC rejects a bad signature');

$stale = $headers;
$stale['x-timestamp'] = (string) ((int) $ts - 1000);
$stale['x-signature'] = HmacAuthenticator::sign('hmac_secret', $stale['x-timestamp'], $body);
t_throws(function () use ($stale, $body, $client, $ts) {
    HmacAuthenticator::authenticate($stale, $body, [$client], (int) $ts);
}, ApiException::class, 'HMAC rejects a stale timestamp');

// --- slug ---
t_assert(SlugBuilder::slugify('Привет мир') === 'privet-mir', 'slugify transliterates Cyrillic');
$code = SlugBuilder::build('news', 'hello-world', '2026-12-22T10:00:00Z');
t_assert($code === 'news_2026_12_22_hello-world', 'SlugBuilder prefixes section and date: ' . $code);

// --- sanitizer ---
$clean = HtmlSanitizer::sanitize('<p>Hi<script>alert(1)</script><a href="javascript:alert(1)">x</a><a href="https://copybara.ai">ok</a><a href="turbo://x">t</a></p>');
t_assert(strpos($clean, '<script>') === false, 'sanitizer drops script tags');
t_assert(strpos($clean, 'javascript:') === false, 'sanitizer drops javascript href');
t_assert(strpos($clean, 'https://copybara.ai') !== false, 'sanitizer keeps https links');
t_assert(strpos($clean, 'turbo:') === false, 'sanitizer drops turbo links');

// --- properties ---
$mapper = new PropertyMapper(['LEAD' => 21, 'COVER' => 22]);
$mapped = $mapper->mapValues(['LEAD' => 'abc', 'UNKNOWN' => 'x']);
t_assert(isset($mapped[21]) && $mapped[21] === 'abc' && !isset($mapped['LEAD']), 'PropertyMapper writes numeric IDs');

// --- SSRF ---
$media = new MediaFetcher(1024, 5, 3, function ($host) {
    if ($host === 'evil.example') {
        return '127.0.0.1';
    }
    if ($host === 'cdn.example') {
        return '1.1.1.1';
    }
    return '8.8.8.8';
});
t_throws(function () use ($media) {
    $media->assertSafeUrl('http://cdn.example/a.jpg');
}, ApiException::class, 'MediaFetcher rejects http');
t_throws(function () use ($media) {
    $media->assertSafeUrl('https://evil.example/a.jpg');
}, ApiException::class, 'MediaFetcher rejects loopback after DNS');
t_throws(function () use ($media) {
    $media->assertSafeUrl('https://169.254.169.254/latest');
}, ApiException::class, 'MediaFetcher rejects metadata IP');
$okUrl = $media->assertSafeUrl('https://cdn.example/cover.jpg');
t_assert($okUrl['ip'] === '1.1.1.1', 'MediaFetcher accepts a public https host');

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwADhQGAWJ/kWQAAAABJRU5ErkJggg==');
$mediaOk = new MediaFetcher(1024, 5, 3, function () {
    return '1.1.1.1';
}, function () use ($png) {
    return ['status' => 200, 'body' => $png, 'content_type' => 'image/png', 'location' => ''];
});
$fetched = $mediaOk->fetch('https://cdn.example/cover.png');
t_assert($fetched['mime'] === 'image/png', 'MediaFetcher accepts a real PNG');

$mediaRedir = new MediaFetcher(1024, 5, 3, function ($host) {
    return $host === 'internal.example' ? '10.0.0.5' : '1.1.1.1';
}, function ($url) {
    if (strpos($url, 'cdn.example') !== false) {
        return ['status' => 302, 'body' => '', 'content_type' => '', 'location' => 'https://internal.example/secret'];
    }
    return ['status' => 200, 'body' => 'nope', 'content_type' => 'text/plain', 'location' => ''];
});
t_throws(function () use ($mediaRedir) {
    $mediaRedir->fetch('https://cdn.example/cover.png');
}, ApiException::class, 'MediaFetcher blocks redirect to a private IP');

// --- allow-list ---
$now = 1_700_000_000;
$cache = null;
$payloads = [
    json_encode(['updated_at' => '2026-12-22T00:00:00Z', 'ttl_seconds' => 60, 'cidrs' => ['147.45.167.7/32'], 'issuers' => ['copybara.ai']]),
    json_encode(['updated_at' => '2026-12-22T01:00:00Z', 'ttl_seconds' => 60, 'cidrs' => ['185.200.241.190/32'], 'issuers' => ['copybara.ai']]),
];
$fetches = 0;
$allow = new AllowList(
    'https://copybara.ai/.well-known/copybara-publisher.json',
    function () use (&$fetches, $payloads) {
        $i = min($fetches, count($payloads) - 1);
        $fetches++;
        return $payloads[$i];
    },
    function () use (&$now) {
        return $now;
    },
    function () use (&$cache) {
        return $cache;
    },
    function ($record) use (&$cache) {
        $cache = $record;
    }
);
$allow->assertIpAllowed('147.45.167.7');
t_assert(true, 'Allow-list accepts an IP from the published CIDR');
t_throws(function () use ($allow) {
    $allow->assertIpAllowed('8.8.8.8');
}, ApiException::class, 'Allow-list rejects an IP outside the list');
$now += 120;
$allow2 = new AllowList(
    'https://copybara.ai/.well-known/copybara-publisher.json',
    function () use (&$fetches, $payloads) {
        $i = min($fetches, count($payloads) - 1);
        $fetches++;
        return $payloads[$i];
    },
    function () use (&$now) {
        return $now;
    },
    function () use (&$cache) {
        return $cache;
    },
    function ($record) use (&$cache) {
        $cache = $record;
    }
);
$allow2->assertIpAllowed('185.200.241.190');
t_assert(true, 'Allow-list refreshes after TTL and accepts the new IP');
t_throws(function () {
    $bad = new AllowList('https://evil.example/list.json', function () {
        return '{}';
    });
    $bad->currentCidrs();
}, ApiException::class, 'Allow-list refuses a non-copybara host');

$emptyCache = null;
$down = new AllowList(
    'https://copybara.ai/.well-known/copybara-publisher.json',
    function () {
        throw new RuntimeException('network');
    },
    function () {
        return time();
    },
    function () use (&$emptyCache) {
        return $emptyCache;
    }
);
t_throws(function () use ($down) {
    $down->currentCidrs();
}, ApiException::class, 'Allow-list fails closed when there is no cache');

t_assert(Ip::inCidr('147.45.167.7', '147.45.167.0/24'), 'IPv4 CIDR match');
t_assert(FrontController::clientIp(['REMOTE_ADDR' => '1.1.1.1', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8'], []) === '1.1.1.1', 'X-Forwarded-For ignored without trusted proxy');
t_assert(FrontController::clientIp(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8'], ['10.0.0.1']) === '8.8.8.8', 'X-Forwarded-For used for trusted proxy');

// --- articles / idempotency / validation ---
$store = new MemoryStore();
$refs = new ReferenceService($store);
$service = new ArticleService($store, $refs, ['default_status' => 'draft']);
$controller = new ArticleController($service, $refs);

$created = $service->create($client, [
    'external_id' => 'uuid-1',
    'title' => 'Тест',
    'slug' => 'test',
    'lead' => 'Лид',
    'detail_html' => '<p>Текст</p>',
    'section_id' => 10,
    'status' => 'draft',
]);
t_assert($created['http'] === 201 && $created['body']['element_id'] > 0, 'Create returns 201');
t_assert(strpos($store->getElement($created['body']['element_id'])['CODE'], 'news_') === 0, 'Created CODE keeps section prefix');
t_assert(isset($store->getElement($created['body']['element_id'])['PROPERTY_VALUES'][21]), 'Lead is stored by numeric property ID');

$dup = $service->create($client, [
    'external_id' => 'uuid-1',
    'title' => 'Тест',
    'slug' => 'test',
    'lead' => 'Лид',
    'detail_html' => '<p>Текст</p>',
    'section_id' => 10,
    'status' => 'draft',
]);
t_assert($dup['http'] === 200 && !empty($dup['body']['duplicate']), 'Repeat POST with same payload is idempotent');

$conflict = t_throws(function () use ($service, $client) {
    $service->create($client, [
        'external_id' => 'uuid-1',
        'title' => 'Другой заголовок',
        'section_id' => 10,
        'detail_html' => '<p>Другое</p>',
    ]);
}, ApiException::class, 'Repeat POST with a different payload conflicts');
if ($conflict) {
    t_assert($conflict->getHttpStatus() === 409, 'Conflict uses HTTP 409');
}

$badSection = t_throws(function () use ($service, $client) {
    $service->create($client, [
        'external_id' => 'uuid-2',
        'title' => 'Нет раздела',
        'section_id' => 999,
        'detail_html' => '<p>x</p>',
    ]);
}, ApiException::class, 'Unknown section is rejected');
if ($badSection) {
    t_assert($badSection->getHttpStatus() === 422, 'Unknown section uses HTTP 422');
}

$reader = $client;
$reader['can_publish'] = false;
$reader['can_update'] = false;
t_throws(function () use ($service, $reader) {
    $service->publish($reader, 'uuid-1');
}, ApiException::class, 'Publish requires can_publish');
t_throws(function () use ($service, $reader) {
    $service->update($reader, 'uuid-1', ['title' => 'X', 'section_id' => 10, 'detail_html' => '<p>y</p>']);
}, ApiException::class, 'Update requires can_update');

$published = $service->publish($client, 'uuid-1');
t_assert($published['body']['article_status'] === 'published', 'Publish flips status');

// --- front controller ---
$store2 = new MemoryStore();
$refs2 = new ReferenceService($store2);
$svc2 = new ArticleService($store2, $refs2, ['default_status' => 'draft']);
$schema2 = new SchemaService($store2, $refs2);
$ctrl2 = new ArticleController($svc2, $refs2, '1.2.0', $schema2);
$allowOk = new AllowList(
    'https://copybara.ai/.well-known/copybara-publisher.json',
    function () {
        return json_encode(['ttl_seconds' => 300, 'cidrs' => ['147.45.167.7/32']]);
    }
);
$raw = json_encode([
    'external_id' => 'uuid-front',
    'title' => 'Front',
    'section_id' => 10,
    'detail_html' => '<p>Hi</p>',
    'status' => 'draft',
]);
$ts2 = (string) time();
$frontHeaders = [
    'x-client-id' => 'copybara',
    'authorization' => 'Bearer tok_live',
    'x-timestamp' => $ts2,
    'x-signature' => HmacAuthenticator::sign('hmac_secret', $ts2, $raw),
    'x-copybara-domain' => 'copybara.ai',
];
$okResp = FrontController::handle([
    'method' => 'POST',
    'uri' => '/api/copybara/v1/articles',
    'headers' => $frontHeaders,
    'body' => $raw,
    'ip' => '147.45.167.7',
], [
    'clients' => [$client],
    'allowList' => $allowOk,
    'controller' => $ctrl2,
    'logger' => new Copybara\Publisher\JsonLogger(function () {}),
    'now' => (int) $ts2,
]);
t_assert($okResp['http'] === 201, 'Front controller accepts an allow-listed publisher IP');

$deny = FrontController::handle([
    'method' => 'POST',
    'uri' => '/api/copybara/v1/articles',
    'headers' => $frontHeaders,
    'body' => $raw,
    'ip' => '8.8.8.8',
], [
    'clients' => [$client],
    'allowList' => $allowOk,
    'controller' => $ctrl2,
    'logger' => new Copybara\Publisher\JsonLogger(function () {}),
    'now' => (int) $ts2,
]);
t_assert($deny['http'] === 403, 'Front controller rejects an IP outside the allow-list');

$health = FrontController::handle([
    'method' => 'GET',
    'uri' => '/api/copybara/v1/health',
    'headers' => [],
    'body' => '',
    'ip' => '8.8.8.8',
], [
    'clients' => [$client],
    'allowList' => $allowOk,
    'controller' => $ctrl2,
    'logger' => new Copybara\Publisher\JsonLogger(function () {}),
]);
t_assert($health['http'] === 200 && $health['body']['version'] === '1.2.0', 'Health is public');

// --- property catalogs instead of iblock sections ---
$propStore = MemoryStore::propertyCatalog();
$propRefs = new ReferenceService($propStore);
$propList = $propRefs->list();
t_assert(count($propList['sections']) === 2 && $propList['sections'][0]['id'] === 193275, 'References list rubric elements when sections are properties');
t_assert(count($propList['authors']) === 1 && $propList['authors'][0]['id'] === 184, 'References list authors');
t_assert(count($propList['types']) === 2 && $propList['types'][1]['id'] === 33, 'References list types');

$propService = new ArticleService($propStore, $propRefs, [
    'default_status' => 'draft',
    'section_property' => 'rubrika',
    'author_property' => 'author',
    'type_property' => 'type',
]);
$missingType = t_throws(function () use ($propService, $client) {
    $propService->create($client, [
        'external_id' => 'uuid-prop-missing',
        'title' => 'Без типа',
        'section_id' => 237781,
        'author_id' => 184,
        'detail_html' => '<p>x</p>',
    ]);
}, ApiException::class, 'Configured type property requires type_id or a default');
if ($missingType) {
    t_assert($missingType->getHttpStatus() === 422, 'Missing type uses HTTP 422');
}

$propCreated = $propService->create($client, [
    'external_id' => 'uuid-prop-1',
    'title' => 'Рубрика',
    'slug' => 'rubrika-test',
    'lead' => 'Лид',
    'detail_html' => '<p>Текст</p>',
    'rubric_id' => 237781,
    'author_id' => 184,
    'type_id' => 32,
    'status' => 'draft',
]);
$propElement = $propStore->getElement($propCreated['body']['element_id']);
t_assert($propCreated['http'] === 201, 'Property-mode create returns 201');
t_assert(empty($propElement['IBLOCK_SECTION_ID']), 'Property-mode create does not write IBLOCK_SECTION_ID');
t_assert(isset($propElement['PROPERTY_VALUES'][41]) && (int) $propElement['PROPERTY_VALUES'][41] === 237781, 'Rubric is stored by numeric property ID');
t_assert(isset($propElement['PROPERTY_VALUES'][42]) && (int) $propElement['PROPERTY_VALUES'][42] === 184, 'Author is stored by numeric property ID');
t_assert(isset($propElement['PROPERTY_VALUES'][43]) && (int) $propElement['PROPERTY_VALUES'][43] === 32, 'Type is stored by numeric property ID');
t_assert(strpos($propElement['CODE'], 'novosti_') === 0, 'Created CODE keeps rubric code prefix');

$defaultStore = MemoryStore::propertyCatalog();
$defaultRefs = new ReferenceService($defaultStore);
$defaultService = new ArticleService($defaultStore, $defaultRefs, [
    'default_status' => 'draft',
    'section_property' => 'rubrika',
    'author_property' => 'author',
    'type_property' => 'type',
    'default_author_id' => 184,
    'default_type_id' => 33,
]);
$defaultCreated = $defaultService->create($client, [
    'external_id' => 'uuid-prop-default',
    'title' => 'Дефолты',
    'section_id' => 193275,
    'detail_html' => '<p>x</p>',
]);
$defaultElement = $defaultStore->getElement($defaultCreated['body']['element_id']);
t_assert((int) $defaultElement['PROPERTY_VALUES'][42] === 184 && (int) $defaultElement['PROPERTY_VALUES'][43] === 33, 'Default author and type are applied');

$unknownRubric = t_throws(function () use ($propService, $client) {
    $propService->create($client, [
        'external_id' => 'uuid-prop-bad',
        'title' => 'Нет рубрики',
        'section_id' => 10,
        'author_id' => 184,
        'type_id' => 32,
        'detail_html' => '<p>x</p>',
    ]);
}, ApiException::class, 'Unknown rubric element is rejected');
if ($unknownRubric) {
    t_assert($unknownRubric->getHttpStatus() === 422, 'Unknown rubric uses HTTP 422');
}

// --- schema discovery and mapping ---
$schemaStore = MemoryStore::propertyCatalog();
$schemaRefs = new ReferenceService($schemaStore);
$schema = new SchemaService($schemaStore, $schemaRefs);
$suggested = MappingSuggester::suggest($schemaStore->listIblocks());
t_assert((int) $suggested['iblock_id'] === 2, 'Suggester picks the news iblock');
t_assert($suggested['section_mode'] === 'property' && $suggested['section_property'] === 'RUBRIKA', 'Suggester maps rubric property when iblock has no sections');
t_assert($suggested['lead_property'] === 'SUBTITLE' && $suggested['cover_property'] === 'IMAGES', 'Suggester maps lead and cover properties');
t_assert($suggested['author_property'] === 'AUTHOR' && $suggested['type_property'] === 'TYPE', 'Suggester maps author and type properties');

$described = $schema->describe([]);
t_assert(count($described['iblocks']) === 1 && (int) $described['suggested']['iblock_id'] === 2, 'Schema lists site iblocks and a suggested mapping');
t_assert(count($described['references']['sections']) === 2, 'Schema loads catalogs for the suggested mapping');

$plainStore = new MemoryStore();
$plainSuggest = MappingSuggester::suggest($plainStore->listIblocks());
t_assert((int) $plainSuggest['iblock_id'] === 2 && $plainSuggest['section_mode'] === 'sections', 'Suggester prefers a news iblock with sections over a catalog');

$mapStore = MemoryStore::propertyCatalog();
$mapRefs = new ReferenceService($mapStore);
$mapService = new ArticleService($mapStore, $mapRefs, ['default_status' => 'draft']);
$mapCreated = $mapService->create($client, [
    'external_id' => 'uuid-map-1',
    'title' => 'Маппинг',
    'slug' => 'mapping',
    'lead' => 'Лид',
    'detail_html' => '<p>Текст</p>',
    'section_id' => 237781,
    'author_id' => 184,
    'type_id' => 32,
    'status' => 'draft',
    'iblock_id' => 2,
    'mapping' => [
        'section_mode' => 'property',
        'section_property' => 'RUBRIKA',
        'lead_property' => 'SUBTITLE',
        'cover_property' => 'IMAGES',
        'author_property' => 'AUTHOR',
        'type_property' => 'TYPE',
    ],
]);
$mapElement = $mapStore->getElement($mapCreated['body']['element_id']);
t_assert($mapCreated['http'] === 201, 'Mapped create returns 201');
t_assert(isset($mapElement['PROPERTY_VALUES'][44]), 'Mapped lead is written to SUBTITLE');
t_assert(isset($mapElement['PROPERTY_VALUES'][41]) && (int) $mapElement['PROPERTY_VALUES'][41] === 237781, 'Mapped rubric is written to RUBRIKA');

$badMap = t_throws(function () use ($mapService, $client) {
    $mapService->create($client, [
        'external_id' => 'uuid-map-bad',
        'title' => 'Чужое свойство',
        'section_id' => 237781,
        'detail_html' => '<p>x</p>',
        'iblock_id' => 2,
        'mapping' => ['lead_property' => 'NOPE'],
    ]);
}, ApiException::class, 'Unknown mapped property is rejected');
if ($badMap) {
    t_assert($badMap->getHttpStatus() === 422, 'Unknown mapped property uses HTTP 422');
}

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
