# copybara.publisher

Модуль 1С-Битрикс: Управление сайтом для публикации материалов [Copybara](https://copybara.ai) (Копибара) в инфоблок. Copybara на copybara.ai готовит текст как генератор новостей и SEO-генератор для сайта, модуль записывает черновик или публикацию.

- Версия: 1.2.0
- PHP: 7.4+
- API: `/api/copybara/v1`

## Установка

1. Скопируйте каталог `copybara.publisher` в `/local/modules/copybara.publisher/`.
2. Установите модуль в админке.
3. Укажите ID инфоблока и символьные коды свойств.
4. Создайте клиента: `client_id`, `token`, `hmac_secret`, флаги `can_publish` и `can_update`.
5. Проверьте `GET /api/copybara/v1/health`.

В Copybara: **Настройки → Публикация → 1С-Битрикс**.

## Авторизация

Заголовки:

- `X-Client-Id`
- `Authorization: Bearer <token>`
- `X-Timestamp` (±300 с)
- `X-Signature` = HMAC-SHA256(`hmac_secret`, `timestamp + "." + raw_body`)
- `Idempotency-Key` для `POST /articles`
- `X-Copybara-Domain` — только журнал, доступ не открывает

Секреты храните в настройках модуля или в `.settings.php` (`copybara.publisher.clients`), не в git.

## Allow-list

Модуль не хранит один фиксированный IP Copybara. Актуальный список:

`https://copybara.ai/.well-known/copybara-publisher.json`

Модуль скачивает список по HTTPS, кеширует его и сверяет `REMOTE_ADDR`. `X-Forwarded-For` используется только если `REMOTE_ADDR` входит в список доверенных прокси.

## Эндпоинты

| Метод | Путь | Назначение |
| --- | --- | --- |
| GET | `/health` | Живость и версия |
| GET | `/schema` | Инфоблоки сайта и предложенное сопоставление полей |
| GET | `/references` | Разделы инфоблока или рубрики из свойства, авторы и типы |
| POST | `/articles` | Создать материал идемпотентно |
| GET | `/articles/{external_id}` | Статус |
| PATCH | `/articles/{external_id}` | Обновить при `can_update` |
| POST | `/articles/{external_id}/publish` | Опубликовать при `can_publish` |

Повторный `POST` с тем же `external_id` и тем же телом возвращает существующий элемент. Другое тело — `409`.

## Поля статьи

`external_id`, `title`, `slug`, `lead`, `detail_html`, `section_id` (или `rubric_id`), `author_id`, `type_id`, `status` (`draft`/`published`), `cover_url`, `cover_alt`, `tags`, `seo`, `publish_at`.

Если задано свойство рубрики, `section_id` — ID значения этого свойства, а не `IBLOCK_SECTION_ID`. Автор и тип пишутся в настроенные свойства; если в запросе их нет, модуль берёт ID по умолчанию из настроек.

`CODE` собирается как `<код_раздела_или_рубрики>_YYYY_MM_DD_<slug>`. Свойства пишутся по числовым ID, которые модуль резолвит из символьных кодов.

Картинки: только HTTPS, запрет private/loopback/metadata IP, лимит размера, проверка MIME.

## Тесты ядра

Без Bitrix runtime:

```bash
php tests/run.php
```

Документация: [`../docs/`](../docs/). Публичные страницы: [copybara.ai/bitrix](https://copybara.ai/bitrix).
