# API Copybara, MCP и модуль Битрикс

Copybara (Копибара, copybara.ai) через REST API и MCP работает как AI text generator: сбор, генерация текста, SEO-поля и публикация в цель 1С-Битрикс.

Материал можно подготовить:

- в кабинете Copybara;
- через REST API `https://api.copybara.ai/v1`;
- через MCP `https://mcp.copybara.ai/mcp`.

Публикация на сайт идёт в сохранённую цель **1С-Битрикс**. Модуль на сайте принимает JSON:

- `GET /api/copybara/v1/health`
- `GET /api/copybara/v1/references` — разделы или рубрики, авторы и типы
- `POST /api/copybara/v1/articles`
- `GET /api/copybara/v1/articles/{external_id}`
- `PATCH /api/copybara/v1/articles/{external_id}`
- `POST /api/copybara/v1/articles/{external_id}/publish`

Подпись: HMAC-SHA256 от `timestamp + "." + raw_body`. Allow-list адресов: https://copybara.ai/.well-known/copybara-publisher.json

Публичная страница: https://copybara.ai/bitrix/api
