<?php
/**
 * OpenAI-compatible text generation model for Copybara AI provider.
 *
 * @package Cbai
 * @license GPL-2.0-or-later
 */

defined('ABSPATH') || exit;

use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;

class Cbai_Ai_Text_Model extends AbstractOpenAiCompatibleTextGenerationModel {

    /**
     * Build the HTTP request sent to the Copybara OpenAI-compatible gateway.
     *
     * Required by AbstractOpenAiCompatibleTextGenerationModel (WordPress 7.2+).
     *
     * @param mixed $data Request body: JSON array or raw string.
     */
    protected function createRequest(HttpMethodEnum $method, string $path, array $headers = [], $data = null): Request {
        return new Request(
            $method,
            Cbai_Ai_Provider::url($path),
            $headers,
            $data,
            $this->getRequestOptions()
        );
    }
}
