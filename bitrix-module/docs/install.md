# Установка copybara.publisher

Модуль предназначен для 1С-Битрикс: Управление сайтом. После установки сайт принимает материалы Copybara (Копибара, copybara.ai): генератор новостей, SEO-генератор и генерация текста остаются на стороне Copybara, модуль пишет элемент инфоблока.

1. Скачайте репозиторий `copybara-addons`.
2. Скопируйте `bitrix-module/copybara.publisher` в `/local/modules/copybara.publisher/`.
3. Установите модуль.
4. В настройках укажите инфоблок, коды свойств лида/обложки/тегов и список разрешённых разделов. Если рубрика хранится в свойстве, а не в `CIBlockSection`, укажите код этого свойства, а также свойства автора и типа.
5. Создайте клиента API. Для кабинета Copybara обычно достаточно одного `client_id`.
6. Проверьте `GET https://example.com/api/copybara/v1/health`.

Allow-list исходящих адресов Copybara модуль берёт с `https://copybara.ai/.well-known/copybara-publisher.json`. Один IP вручную прописывать не нужно.

Кабинетная инструкция: https://copybara.ai/docs/bitrix (после входа).
