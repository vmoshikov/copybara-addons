=== copybara.ai Integration ===

Contributors: vmoshikov
Tags: copybara, publishing, rest api, content, automation, ai
Requires at least: 5.8
Tested up to: 7.2
Stable tag: 1.1.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish posts from Copybara (Копибара, copybara.ai) into WordPress, and use Copybara as the site AI provider on WordPress 7.

== Description ==

**copybara.ai Integration** connects a WordPress site to [Copybara](https://copybara.ai) (Копибара). In Copybara you collect sources, rewrite or write the text, add a cover, then send the material here. The plugin creates the post or updates the one that already came from the same Copybara material.

On WordPress 7.0+, the plugin also registers **copybara.ai** as an AI Client provider under **Settings → Connectors**. Use a Copybara API key (`cbk_live_…`); usage is billed in Copybara tokens. The plugin publish key (`cb_…`) is separate and only for inbound publishing.

**Features:** API key authentication; post create/update by Copybara material id; image placement (featured, body, or both); REST API and admin-ajax; featured image via URL or Base64; WordPress 7 AI provider and editor rewrite metabox.

**Service:** [https://copybara.ai](https://copybara.ai)

The gettext text domain is `copybara-ai-integration` (same as the plugin slug).

== Installation ==

1. Upload the `copybara-ai-integration` folder to `wp-content/plugins/` (or install from the ZIP). Do not bundle WordPress.org directory banner or icon assets inside the plugin ZIP.
2. Activate the plugin under **Plugins**.
3. Open **Settings → copybara.ai** (page title: **copybara.ai Integration**).
4. Copy the API key (`cb_…`) and endpoint URL into the copybara.ai app (**Settings → Publishing**). Optionally set image placement there or in the plugin.
5. (WordPress 7+) Create a Copybara API key (`cbk_live_…`) and add it under **Settings → Connectors** for AI features.
6. **Apache:** if you get HTTP 401 with a valid key, add to `.htaccess`: `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1`

== Frequently Asked Questions ==

= Do I need a copybara.ai account? =

Yes. Publishing receives content from the Copybara app. AI features bill tokens on that account.

= Why two different API keys? =

`cb_…` (plugin settings) authenticates Copybara → WordPress publishing. `cbk_live_…` (Connectors) authenticates WordPress → Copybara AI. They are not interchangeable.

= Is the API key safe? =

Keys are stored in the WordPress database. Use them only in your copybara.ai account / Connectors settings and do not share them publicly.

= Can I try Copybara without paying? =

After registration on copybara.ai you get 500 tokens to try the editor. Paid plans continue generation and publishing.

== Screenshots ==

1. Settings page with API key and endpoint URL
2. Post type, status, and image placement options

== Changelog ==

= 1.1.2 =
* WordPress 7.2 compatibility: implement `createRequest()` on the AI text model.

= 1.1.1 =
* WordPress 7.2 compatibility: implement `hasModelMetadata()` on the AI model directory.
* Do not take down wp-admin if AI provider registration fails.

= 1.1.0 =
* Upsert posts by Copybara material id (`copybara_id`).
* Image placement: featured (default), body, or both (explicit opt-in); no unwanted duplication.
* WordPress 7 AI Client provider (Copybara as OpenRouter proxy) and editor rewrite metabox.
* Settings help for Connectors (`cbk_live_…`) vs publish key (`cb_…`).

= 1.0.0 =
* Initial public release: REST and admin-ajax, API key, post type and status, featured images. Admin scripts use `wp_enqueue_script` and `wp_add_inline_script`. Text domain matches plugin slug `copybara-ai-integration`.

== Upgrade Notice ==

= 1.1.2 =
Fixes a fatal error on WordPress 7.2 when the Copybara AI provider is registered.
