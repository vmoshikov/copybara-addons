<?php
namespace Copybara\Publisher;

class HmacAuthenticator
{
    const MAX_SKEW = 300;

    /**
     * @param array $headers lowercase header names
     * @param string $rawBody
     * @param array $clients list of client records
     * @param int|null $now
     * @return array authenticated client
     */
    public static function authenticate(array $headers, $rawBody, array $clients, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $clientId = isset($headers['x-client-id']) ? trim((string) $headers['x-client-id']) : '';
        $auth = isset($headers['authorization']) ? trim((string) $headers['authorization']) : '';
        $timestamp = isset($headers['x-timestamp']) ? trim((string) $headers['x-timestamp']) : '';
        $signature = isset($headers['x-signature']) ? trim((string) $headers['x-signature']) : '';

        if ($clientId === '' || $auth === '' || $timestamp === '' || $signature === '') {
            throw new ApiException('Missing authentication headers', 401, 'unauthorized');
        }
        if (!preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
            throw new ApiException('Invalid Authorization header', 401, 'unauthorized');
        }
        $token = $m[1];
        if (!ctype_digit($timestamp)) {
            throw new ApiException('Invalid timestamp', 401, 'unauthorized');
        }
        $ts = (int) $timestamp;
        if (abs($now - $ts) > self::MAX_SKEW) {
            throw new ApiException('Timestamp skew too large', 401, 'unauthorized');
        }

        $client = null;
        foreach ($clients as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['client_id']) && hash_equals((string) $row['client_id'], $clientId)) {
                $client = $row;
                break;
            }
        }
        if ($client === null || empty($client['enabled'])) {
            throw new ApiException('Unknown or disabled client', 401, 'unauthorized');
        }
        $expectedToken = isset($client['token']) ? (string) $client['token'] : '';
        $secret = isset($client['hmac_secret']) ? (string) $client['hmac_secret'] : '';
        if ($expectedToken === '' || $secret === '') {
            throw new ApiException('Client is not configured', 401, 'unauthorized');
        }
        if (!hash_equals($expectedToken, $token)) {
            throw new ApiException('Invalid token', 401, 'unauthorized');
        }
        $expectedSig = hash_hmac('sha256', $timestamp . '.' . (string) $rawBody, $secret);
        if (!hash_equals($expectedSig, strtolower($signature)) && !hash_equals($expectedSig, $signature)) {
            throw new ApiException('Invalid signature', 401, 'unauthorized');
        }
        return $client;
    }

    public static function sign($secret, $timestamp, $rawBody)
    {
        return hash_hmac('sha256', (string) $timestamp . '.' . (string) $rawBody, (string) $secret);
    }
}
