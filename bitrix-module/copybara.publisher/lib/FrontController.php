<?php
namespace Copybara\Publisher;

class FrontController
{
    public static function clientIp(array $server, array $trustedProxies = [])
    {
        $remote = isset($server['REMOTE_ADDR']) ? (string) $server['REMOTE_ADDR'] : '';
        if ($trustedProxies && Ip::inList($remote, $trustedProxies) && !empty($server['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string) $server['HTTP_X_FORWARDED_FOR']);
            $candidate = trim($parts[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }
        return $remote;
    }

    public static function headersFromServer(array $server)
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            }
        }
        if (isset($server['CONTENT_TYPE'])) {
            $headers['content-type'] = $server['CONTENT_TYPE'];
        }
        return $headers;
    }

    public static function routePath($requestUri)
    {
        $path = parse_url((string) $requestUri, PHP_URL_PATH);
        $path = $path ? $path : '/';
        $marker = '/api/copybara/v1';
        $pos = strpos($path, $marker);
        if ($pos === false) {
            return $path;
        }
        $rest = substr($path, $pos + strlen($marker));
        return $rest === '' ? '/' : $rest;
    }

    /**
     * Testable request pipeline.
     */
    public static function handle(array $request, array $deps)
    {
        $started = microtime(true);
        $logger = isset($deps['logger']) ? $deps['logger'] : new JsonLogger();
        $requestId = bin2hex(random_bytes(8));
        $http = 500;
        $errorCode = null;
        $clientId = null;
        $externalId = null;
        $elementId = null;
        $issuer = null;
        try {
            $headers = $request['headers'];
            $rawBody = isset($request['body']) ? (string) $request['body'] : '';
            $path = self::routePath($request['uri']);
            $method = $request['method'];

            if (!($path === '/health' && strtoupper($method) === 'GET')) {
                $client = HmacAuthenticator::authenticate($headers, $rawBody, $deps['clients'], isset($deps['now']) ? $deps['now'] : null);
                $clientId = $client['client_id'];
                $deps['allowList']->assertIpAllowed($request['ip']);
                $issuer = isset($headers['x-copybara-domain']) ? (string) $headers['x-copybara-domain'] : null;
            } else {
                $client = ['client_id' => null, 'can_publish' => false, 'can_update' => false];
            }

            $query = [];
            $queryString = parse_url((string) $request['uri'], PHP_URL_QUERY);
            if (is_string($queryString) && $queryString !== '') {
                parse_str($queryString, $query);
            }
            $result = $deps['controller']->dispatch($method, $path, $client, $rawBody, $headers, $query);
            $http = (int) $result['http'];
            $body = $result['body'];
            if (isset($body['external_id'])) {
                $externalId = $body['external_id'];
            }
            if (isset($body['element_id'])) {
                $elementId = $body['element_id'];
            }
        } catch (ApiException $e) {
            $http = $e->getHttpStatus();
            $errorCode = $e->getErrorCode();
            $body = ['status' => 'error', 'error_code' => $errorCode, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            $http = 500;
            $errorCode = 'internal_error';
            $body = ['status' => 'error', 'error_code' => $errorCode, 'message' => 'Internal error'];
        }

        $logger->log([
            'request_id' => $requestId,
            'client_id' => $clientId,
            'external_id' => $externalId,
            'element_id' => $elementId,
            'http_status' => $http,
            'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            'error_code' => $errorCode,
            'issuer' => $issuer,
        ]);

        return [
            'http' => $http,
            'headers' => [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store',
            ],
            'body' => $body,
            'request_id' => $requestId,
        ];
    }

    public static function runBitrix()
    {
        require_once COPYBARA_PUBLISHER_MODULE_DIR . '/include.php';
        $runtime = Bitrix\Runtime::boot();
        $server = $_SERVER;
        $raw = file_get_contents('php://input');
        $trusted = $runtime['trusted_proxies'];
        $response = self::handle([
            'method' => isset($server['REQUEST_METHOD']) ? $server['REQUEST_METHOD'] : 'GET',
            'uri' => isset($server['REQUEST_URI']) ? $server['REQUEST_URI'] : '/',
            'headers' => self::headersFromServer($server),
            'body' => $raw === false ? '' : $raw,
            'ip' => self::clientIp($server, $trusted),
        ], $runtime['deps']);

        http_response_code($response['http']);
        foreach ($response['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        echo json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
