<?php
namespace Copybara\Publisher;

class AllowList
{
    const DEFAULT_URL = 'https://copybara.ai/.well-known/copybara-publisher.json';
    const ALLOWED_HOSTS = ['copybara.ai', 'www.copybara.ai'];

    /** @var string */
    private $url;
    /** @var callable */
    private $fetcher;
    /** @var callable */
    private $clock;
    /** @var array|null */
    private $cache;
    /** @var callable|null */
    private $cacheReader;
    /** @var callable|null */
    private $cacheWriter;

    public function __construct($url, $fetcher, $clock = null, $cacheReader = null, $cacheWriter = null)
    {
        $this->url = $url ? (string) $url : self::DEFAULT_URL;
        $this->fetcher = $fetcher;
        $this->clock = $clock ?: function () {
            return time();
        };
        $this->cacheReader = $cacheReader;
        $this->cacheWriter = $cacheWriter;
        $this->cache = null;
    }

    public function assertUrlAllowed($url = null)
    {
        $url = $url === null ? $this->url : (string) $url;
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https') {
            throw new ApiException('Allow-list URL must be HTTPS', 500, 'allowlist_config');
        }
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        if (!in_array($host, self::ALLOWED_HOSTS, true)) {
            throw new ApiException('Allow-list host is not allowed', 500, 'allowlist_config');
        }
    }

    public function currentCidrs()
    {
        $now = (int) call_user_func($this->clock);
        $cached = $this->readCache();
        $ttl = 300;
        if (is_array($cached) && isset($cached['ttl_seconds'])) {
            $ttl = max(30, (int) $cached['ttl_seconds']);
        }
        $fresh = is_array($cached)
            && isset($cached['fetched_at'], $cached['cidrs'])
            && ($now - (int) $cached['fetched_at']) <= $ttl;

        if ($fresh) {
            return $cached['cidrs'];
        }

        try {
            $downloaded = $this->download();
            $record = [
                'fetched_at' => $now,
                'ttl_seconds' => isset($downloaded['ttl_seconds']) ? (int) $downloaded['ttl_seconds'] : 300,
                'cidrs' => $downloaded['cidrs'],
                'updated_at' => isset($downloaded['updated_at']) ? $downloaded['updated_at'] : null,
            ];
            $this->writeCache($record);
            return $record['cidrs'];
        } catch (\Exception $e) {
            if (is_array($cached) && !empty($cached['cidrs']) && isset($cached['fetched_at'])) {
                $age = $now - (int) $cached['fetched_at'];
                $cachedTtl = isset($cached['ttl_seconds']) ? (int) $cached['ttl_seconds'] : 300;
                if ($age <= $cachedTtl) {
                    return $cached['cidrs'];
                }
            }
            throw new ApiException('Publisher allow-list is unavailable', 503, 'allowlist_unavailable');
        }
    }

    public function assertIpAllowed($ip)
    {
        $cidrs = $this->currentCidrs();
        if (!Ip::inList($ip, $cidrs)) {
            throw new ApiException('Client IP is not allowed', 403, 'ip_forbidden');
        }
    }

    private function download()
    {
        $this->assertUrlAllowed();
        $raw = call_user_func($this->fetcher, $this->url);
        if (!is_string($raw) || $raw === '') {
            throw new \RuntimeException('empty allow-list');
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['cidrs']) || !is_array($data['cidrs'])) {
            throw new \RuntimeException('invalid allow-list');
        }
        $cidrs = [];
        foreach ($data['cidrs'] as $cidr) {
            $cidr = trim((string) $cidr);
            if ($cidr !== '') {
                $cidrs[] = $cidr;
            }
        }
        if (!$cidrs) {
            throw new \RuntimeException('empty cidrs');
        }
        $data['cidrs'] = $cidrs;
        return $data;
    }

    private function readCache()
    {
        if (is_array($this->cache)) {
            return $this->cache;
        }
        if ($this->cacheReader) {
            $cached = call_user_func($this->cacheReader);
            if (is_array($cached)) {
                $this->cache = $cached;
                return $cached;
            }
        }
        return null;
    }

    private function writeCache(array $record)
    {
        $this->cache = $record;
        if ($this->cacheWriter) {
            call_user_func($this->cacheWriter, $record);
        }
    }

    public static function defaultFetcher($url)
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('curl required');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'copybara.publisher/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code !== 200) {
            throw new \RuntimeException('allow-list fetch failed');
        }
        return $body;
    }
}
