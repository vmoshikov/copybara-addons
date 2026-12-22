<?php
namespace Copybara\Publisher;

class MediaFetcher
{
    /** @var int */
    private $maxBytes;
    /** @var int */
    private $timeout;
    /** @var int */
    private $maxRedirects;
    /** @var callable|null */
    private $resolver;
    /** @var callable|null */
    private $downloader;

    public function __construct($maxBytes = 5242880, $timeout = 15, $maxRedirects = 3, $resolver = null, $downloader = null)
    {
        $this->maxBytes = (int) $maxBytes;
        $this->timeout = (int) $timeout;
        $this->maxRedirects = min(3, max(0, (int) $maxRedirects));
        $this->resolver = $resolver;
        $this->downloader = $downloader;
    }

    public function fetch($url)
    {
        $url = trim((string) $url);
        $seen = [];
        for ($i = 0; $i <= $this->maxRedirects; $i++) {
            $safe = $this->assertSafeUrl($url);
            if (isset($seen[$url])) {
                throw new ApiException('Image redirect loop', 422, 'invalid_image');
            }
            $seen[$url] = true;
            $result = $this->download($safe['url'], $safe['ip'], $safe['host']);
            $status = (int) $result['status'];
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = isset($result['location']) ? trim((string) $result['location']) : '';
                if ($location === '') {
                    throw new ApiException('Image redirect without Location', 422, 'invalid_image');
                }
                $url = $this->absolutize($url, $location);
                continue;
            }
            if ($status !== 200) {
                throw new ApiException('Image download failed', 422, 'invalid_image');
            }
            $body = (string) $result['body'];
            if (strlen($body) > $this->maxBytes) {
                throw new ApiException('Image exceeds size limit', 422, 'invalid_image');
            }
            $mime = $this->detectMime($body, isset($result['content_type']) ? $result['content_type'] : '');
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                throw new ApiException('Unsupported image MIME', 422, 'invalid_image');
            }
            return [
                'body' => $body,
                'mime' => $mime,
                'url' => $safe['url'],
            ];
        }
        throw new ApiException('Too many image redirects', 422, 'invalid_image');
    }

    public function assertSafeUrl($url)
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https') {
            throw new ApiException('Only https image URLs are allowed', 422, 'invalid_image');
        }
        if (!empty($parts['user']) || !empty($parts['pass'])) {
            throw new ApiException('Image URL must not contain credentials', 422, 'invalid_image');
        }
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        if ($host === '' || $host === 'localhost' || substr($host, -6) === '.local') {
            throw new ApiException('Image host is not allowed', 422, 'invalid_image');
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (Ip::isBlocked($host)) {
                throw new ApiException('Image IP is not allowed', 422, 'invalid_image');
            }
            $ip = $host;
        } else {
            $ip = $this->resolve($host);
            if (Ip::isBlocked($ip)) {
                throw new ApiException('Image IP is not allowed', 422, 'invalid_image');
            }
        }
        return ['url' => $url, 'host' => $host, 'ip' => $ip];
    }

    private function resolve($host)
    {
        if ($this->resolver) {
            $ip = call_user_func($this->resolver, $host);
            if (!$ip) {
                throw new ApiException('Image host did not resolve', 422, 'invalid_image');
            }
            return $ip;
        }
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $row) {
                if (!empty($row['ip'])) {
                    return $row['ip'];
                }
                if (!empty($row['ipv6'])) {
                    return $row['ipv6'];
                }
            }
        }
        $ip = gethostbyname($host);
        if ($ip === $host) {
            throw new ApiException('Image host did not resolve', 422, 'invalid_image');
        }
        return $ip;
    }

    private function download($url, $ip, $host)
    {
        if ($this->downloader) {
            return call_user_func($this->downloader, $url, $ip, $host);
        }
        $ch = curl_init($url);
        $headers = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_RESOLVE => [$host . ':443:' . $ip],
            CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$headers) {
                $len = strlen($header);
                $parts = explode(':', $header, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($body === false) {
            throw new ApiException('Image download failed', 422, 'invalid_image');
        }
        if (strlen($body) > $this->maxBytes) {
            throw new ApiException('Image exceeds size limit', 422, 'invalid_image');
        }
        return [
            'status' => $status,
            'body' => $body,
            'content_type' => $ctype,
            'location' => isset($headers['location']) ? $headers['location'] : '',
        ];
    }

    private function detectMime($body, $declared)
    {
        if (class_exists('finfo')) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer($body);
            if (is_string($mime) && $mime !== '') {
                return strtolower($mime);
            }
        }
        $declared = strtolower(trim(explode(';', (string) $declared)[0]));
        return $declared;
    }

    private function absolutize($base, $location)
    {
        if (preg_match('#^https://#i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $scheme = 'https';
        $host = $parts['host'];
        if (strpos($location, '//') === 0) {
            return $scheme . ':' . $location;
        }
        if ($location[0] === '/') {
            return $scheme . '://' . $host . $location;
        }
        $path = isset($parts['path']) ? $parts['path'] : '/';
        $dir = preg_replace('#/[^/]*$#', '/', $path);
        return $scheme . '://' . $host . $dir . $location;
    }
}
