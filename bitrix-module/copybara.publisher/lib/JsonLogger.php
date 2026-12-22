<?php
namespace Copybara\Publisher;

class JsonLogger
{
    /** @var callable|null */
    private $writer;

    public function __construct($writer = null)
    {
        $this->writer = $writer;
    }

    public function log(array $row)
    {
        $safe = [
            'request_id' => isset($row['request_id']) ? $row['request_id'] : null,
            'client_id' => isset($row['client_id']) ? $row['client_id'] : null,
            'external_id' => isset($row['external_id']) ? $row['external_id'] : null,
            'element_id' => isset($row['element_id']) ? $row['element_id'] : null,
            'http_status' => isset($row['http_status']) ? $row['http_status'] : null,
            'latency_ms' => isset($row['latency_ms']) ? $row['latency_ms'] : null,
            'error_code' => isset($row['error_code']) ? $row['error_code'] : null,
            'issuer' => isset($row['issuer']) ? $row['issuer'] : null,
        ];
        $line = json_encode($safe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($this->writer) {
            call_user_func($this->writer, $line);
            return;
        }
        error_log('[copybara.publisher] ' . $line);
    }
}
