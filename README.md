# Copybara Add-ons

<div align="center">

![Copybara logo](assets/logo.svg)

**Official browser extension, WordPress, and 1C-Bitrix integrations for [Copybara](https://copybara.ai).**

[English](#english) · [Русский](#русский)

</div>

---

## English

### About Copybara

**Copybara** ([copybara.ai](https://copybara.ai)) is an AI-assisted content workspace and text generator. You can extract articles from the open web, rewrite them in an AI editor, prepare SEO titles and covers, and publish the result to your own channels—including WordPress and 1C-Bitrix—without leaving your usual workflow.

### What this repository contains

| Component | Description |
| --- | --- |
| [`browser-extension/`](browser-extension/) | Extension for **Chrome**, **Edge**, and **Firefox**: send the current page to the Copybara AI editor in one click. |
| [`wordpress-plugin/copybara-ai-integration/`](wordpress-plugin/copybara-ai-integration/) | **copybara.ai Integration** — publish/update posts via REST or admin-ajax; WordPress 7 AI provider (Copybara / OpenRouter proxy). |
| [`bitrix-module/copybara.publisher/`](bitrix-module/copybara.publisher/) | **copybara.publisher** — Copybara (Копибара) news/SEO generator output into 1C-Bitrix iblocks via HMAC JSON API `/api/copybara/v1`. |
| [`playwright-e2e/`](playwright-e2e/) | Standalone **Playwright E2E** smoke tests for local UI checks and service log collection. Not included in production deploy. |

### Presentation: what the add-ons do

- **Browser extension** — On any normal `http`/`https` page, open the popup and use **Parse** (or equivalent). A new tab opens the Copybara AI editor with the page URL; parsing starts in the product. No extra copy-paste of links.
- **WordPress** — After you install the plugin, Copybara can push generated posts to your site (title, HTML body, optional image as featured and/or in body). Re-publish updates the same post. On WordPress 7+, Copybara can appear in **Settings → Connectors** as an AI provider. In WordPress use **Settings → copybara.ai**; in Copybara use **Settings → Publishing**.
- **1C-Bitrix** — Install `copybara.publisher` into `/local/modules/`. Copybara (Копибара, copybara.ai) prepares news and SEO texts, then posts JSON to `/api/copybara/v1/articles` with HMAC. Draft or publish, re-send updates the same element. Docs: [`bitrix-module/docs/`](bitrix-module/docs/), public pages: [copybara.ai/bitrix](https://copybara.ai/bitrix).

### Download

| Method | Command / action |
| --- | --- |
| **Clone (HTTPS)** | `git clone https://github.com/vmoshikov/copybara-addons.git` |
| **Clone (SSH)** | `git clone git@github.com:vmoshikov/copybara-addons.git` |
| **ZIP (no Git)** | On GitHub: **Code → Download ZIP** |
| **Releases** | If [GitHub Releases](https://docs.github.com/en/repositories/releasing-projects-on-github/about-releases) are published, download the ZIP attached to a tag. |

Repository: [github.com/vmoshikov/copybara-addons](https://github.com/vmoshikov/copybara-addons).

### Use inside a larger monorepo (Git submodule)

From the Copybara monorepo root:

```bash
git submodule add https://github.com/vmoshikov/copybara-addons.git components/addons
git submodule update --init --recursive
```

### Installation (quick links)

- **Browser extension (load unpacked / development):** see [`browser-extension/README.md`](browser-extension/README.md).
- **Build a store ZIP:** from `browser-extension/`, run `./package.sh` (see the same README).
- **WordPress plugin:** upload the `wordpress-plugin/copybara-ai-integration/` folder or a ZIP of it via **Plugins → Add New → Upload Plugin**. Details: [`wordpress-plugin/copybara-ai-integration/README.md`](wordpress-plugin/copybara-ai-integration/README.md).
- **1C-Bitrix module:** copy `bitrix-module/copybara.publisher/` to `/local/modules/copybara.publisher/` and install it in the Bitrix admin. Details: [`bitrix-module/copybara.publisher/README.md`](bitrix-module/copybara.publisher/README.md).
- **Playwright E2E add-on:** run local smoke tests from [`playwright-e2e/README.md`](playwright-e2e/README.md).

### Documentation and support

- Product: [copybara.ai](https://copybara.ai)
- Publishing / WordPress: [copybara.ai/docs/publishing](https://copybara.ai/docs/publishing)
- 1C-Bitrix: [copybara.ai/bitrix](https://copybara.ai/bitrix)
- Extension store assets and policies: [`browser-extension/store/README.md`](browser-extension/store/README.md)

---

## Русский

### О сервисе Copybara

**Copybara** (Копибара, [copybara.ai](https://copybara.ai)) — рабочее пространство для работы с контентом с поддержкой ИИ: генератор новостей, SEO-генератор и генерация текста. Можно брать материалы с открытого веба, дорабатывать их в AI-редакторе и публиковать результат в ваши каналы — в том числе в WordPress и 1С-Битрикс — без лишних шагов.

### Что в этом репозитории

| Компонент | Описание |
| --- | --- |
| [`browser-extension/`](browser-extension/) | Расширение для **Chrome**, **Edge** и **Firefox**: отправить текущую страницу в AI-редактор Copybara одним кликом. |
| [`wordpress-plugin/copybara-ai-integration/`](wordpress-plugin/copybara-ai-integration/) | **copybara.ai Integration** (интеграция с copybara.ai): публикация/обновление постов; AI-провайдер WordPress 7 (прокси OpenRouter). |
| [`bitrix-module/copybara.publisher/`](bitrix-module/copybara.publisher/) | **copybara.publisher** — публикация и обновление элементов инфоблока 1С-Битрикс через HMAC JSON API `/api/copybara/v1`. |
| [`playwright-e2e/`](playwright-e2e/) | Отдельный набор **Playwright E2E** для локального smoke UI и сбора логов сервисов. В production-деплой не входит. |

### Презентация возможностей аддонов

- **Браузерное расширение** — на обычной странице `http`/`https` откройте всплывающее окно расширения и нажмите **«Спарсить»**. Откроется новая вкладка с AI-редактором Copybara с подставленным URL; парсинг запускается в продукте. Не нужно вручную копировать ссылку на статью.
- **WordPress** — после установки плагина Copybara может передавать сгенерированные посты на сайт (обложка и/или тело; повторная публикация обновляет ту же запись). На WordPress 7+ Copybara доступен в **Настройки → Connectors** как AI-провайдер. В WordPress: **Настройки → copybara.ai**; в Copybara: **Настройки → Публикация**.
- **1С-Битрикс** — установите `copybara.publisher` в `/local/modules/`. Copybara отправляет JSON на `/api/copybara/v1/articles` с HMAC. Черновик или публикация, повторная отправка обновляет тот же элемент. Документация: [`bitrix-module/docs/`](bitrix-module/docs/), публичные страницы: [copybara.ai/bitrix](https://copybara.ai/bitrix).

### Скачивание

| Способ | Команда / действие |
| --- | --- |
| **Клонирование (HTTPS)** | `git clone https://github.com/vmoshikov/copybara-addons.git` |
| **Клонирование (SSH)** | `git clone git@github.com:vmoshikov/copybara-addons.git` |
| **ZIP без Git** | На GitHub: **Code → Download ZIP** |
| **Релизы** | Если включены [GitHub Releases](https://docs.github.com/en/repositories/releasing-projects-on-github/about-releases), скачайте ZIP к выбранному тегу. |

Репозиторий: [github.com/vmoshikov/copybara-addons](https://github.com/vmoshikov/copybara-addons).

### Использование в монорепозитории (submodule)

Из корня монорепозитория Copybara:

```bash
git submodule add https://github.com/vmoshikov/copybara-addons.git components/addons
git submodule update --init --recursive
```

### Установка (куда смотреть)

- **Расширение (режим разработчика / распакованное):** [`browser-extension/README.md`](browser-extension/README.md).
- **Сборка ZIP для магазинов:** в каталоге `browser-extension/` выполните `./package.sh` (подробности в том же README).
- **Плагин WordPress:** загрузите папку `wordpress-plugin/copybara-ai-integration/` или ZIP с ней через **Плагины → Добавить новый → Загрузить**. Подробнее: [`wordpress-plugin/copybara-ai-integration/README.md`](wordpress-plugin/copybara-ai-integration/README.md).
- **Модуль 1С-Битрикс:** скопируйте `bitrix-module/copybara.publisher/` в `/local/modules/copybara.publisher/` и установите в админке. Подробнее: [`bitrix-module/copybara.publisher/README.md`](bitrix-module/copybara.publisher/README.md).
- **Playwright E2E аддон:** запуск локальных smoke-тестов в [`playwright-e2e/README.md`](playwright-e2e/README.md).

### Документация

- Сайт: [copybara.ai](https://copybara.ai)
- Публикация / WordPress: [copybara.ai/docs/publishing](https://copybara.ai/docs/publishing)
- 1С-Битрикс: [copybara.ai/bitrix](https://copybara.ai/bitrix)
- Материалы для магазинов расширений: [`browser-extension/store/README.md`](browser-extension/store/README.md)
