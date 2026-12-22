<?php
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

$module_id = 'copybara.publisher';
Loader::includeModule($module_id);
Loc::loadMessages(__FILE__);

if ($APPLICATION->GetGroupRight($module_id) < 'W') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

$fields = [
    'iblock_id', 'lead_property', 'cover_property', 'tags_property', 'section_property',
    'author_property', 'type_property', 'default_author_id', 'default_type_id',
    'seo_enabled', 'default_status', 'allowed_section_ids', 'allowed_author_ids', 'allowed_type_ids',
    'allowed_iblock_ids',
    'set_preview_picture',
    'set_detail_picture', 'image_max_bytes', 'image_timeout', 'allowlist_url',
    'trusted_proxies', 'clients_json',
];

$checkboxes = ['seo_enabled', 'set_preview_picture', 'set_detail_picture'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) {
    foreach ($fields as $field) {
        if (in_array($field, $checkboxes, true)) {
            Option::set($module_id, $field, isset($_POST[$field]) ? 'Y' : 'N');
            continue;
        }
        if (isset($_POST[$field])) {
            Option::set($module_id, $field, trim((string) $_POST[$field]));
        }
    }
}

$tabControl = new CAdminTabControl('tabControl', [
    ['DIV' => 'edit1', 'TAB' => 'Инфоблок', 'TITLE' => 'Инфоблок и свойства'],
    ['DIV' => 'edit2', 'TAB' => 'Клиенты', 'TITLE' => 'Клиенты API'],
    ['DIV' => 'edit3', 'TAB' => 'Сеть', 'TITLE' => 'Allow-list и прокси'],
]);
?>
<form method="post" action="<?= $APPLICATION->GetCurPage() ?>?mid=<?= htmlspecialcharsbx($module_id) ?>&lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>
    <?php $tabControl->Begin(); ?>
    <?php $tabControl->BeginNextTab(); ?>
    <tr><td>ID инфоблока по умолчанию</td><td><input type="text" name="iblock_id" value="<?= htmlspecialcharsbx(Option::get($module_id, 'iblock_id', '0')) ?>"><br>Copybara может предложить другой инфоблок при подключении. Пусто или 0 — только выбор в кабинете.</td></tr>
    <tr><td>Разрешённые ID инфоблоков</td><td><input type="text" name="allowed_iblock_ids" value="<?= htmlspecialcharsbx(Option::get($module_id, 'allowed_iblock_ids', '')) ?>"><br>Пусто — любой активный инфоблок сайта.</td></tr>
    <tr><td>Свойство лида (код)</td><td><input type="text" name="lead_property" value="<?= htmlspecialcharsbx(Option::get($module_id, 'lead_property', '')) ?>"></td></tr>
    <tr><td>Свойство обложки (код)</td><td><input type="text" name="cover_property" value="<?= htmlspecialcharsbx(Option::get($module_id, 'cover_property', '')) ?>"></td></tr>
    <tr><td>Свойство тегов (код)</td><td><input type="text" name="tags_property" value="<?= htmlspecialcharsbx(Option::get($module_id, 'tags_property', '')) ?>"></td></tr>
    <tr><td>Свойство рубрики (код)</td><td><input type="text" name="section_property" value="<?= htmlspecialcharsbx(Option::get($module_id, 'section_property', '')) ?>"><br>Пусто — стандартные разделы инфоблока. Для привязки к элементам, например <code>rubrika</code>, список берётся из связанного инфоблока.</td></tr>
    <tr><td>Свойство автора (код)</td><td><input type="text" name="author_property" value="<?= htmlspecialcharsbx(Option::get($module_id, 'author_property', '')) ?>"><br>Пусто — автор не пишется. Иначе ID пользователя <code>b_user</code> или элемента связанного инфоблока.</td></tr>
    <tr><td>Свойство типа (код)</td><td><input type="text" name="type_property" value="<?= htmlspecialcharsbx(Option::get($module_id, 'type_property', '')) ?>"><br>Пусто — тип не пишется. Список, привязка к элементам или разделам.</td></tr>
    <tr><td>ID автора по умолчанию</td><td><input type="text" name="default_author_id" value="<?= htmlspecialcharsbx(Option::get($module_id, 'default_author_id', '0')) ?>"></td></tr>
    <tr><td>ID типа по умолчанию</td><td><input type="text" name="default_type_id" value="<?= htmlspecialcharsbx(Option::get($module_id, 'default_type_id', '0')) ?>"></td></tr>
    <tr><td>Разрешённые ID разделов или рубрик</td><td><input type="text" name="allowed_section_ids" value="<?= htmlspecialcharsbx(Option::get($module_id, 'allowed_section_ids', '')) ?>"><br>Пусто — все активные разделы инфоблока или все значения свойства рубрики.</td></tr>
    <tr><td>Разрешённые ID авторов</td><td><input type="text" name="allowed_author_ids" value="<?= htmlspecialcharsbx(Option::get($module_id, 'allowed_author_ids', '')) ?>"><br>Пусто — все авторы из справочника.</td></tr>
    <tr><td>Разрешённые ID типов</td><td><input type="text" name="allowed_type_ids" value="<?= htmlspecialcharsbx(Option::get($module_id, 'allowed_type_ids', '')) ?>"><br>Пусто — все типы из справочника.</td></tr>
    <tr><td>Статус по умолчанию</td><td>
        <select name="default_status">
            <option value="draft" <?= Option::get($module_id, 'default_status', 'draft') === 'draft' ? 'selected' : '' ?>>draft</option>
            <option value="published" <?= Option::get($module_id, 'default_status', 'draft') === 'published' ? 'selected' : '' ?>>published</option>
        </select>
    </td></tr>
    <tr><td>SEO-шаблоны элемента</td><td><input type="checkbox" name="seo_enabled" value="Y" <?= Option::get($module_id, 'seo_enabled', 'Y') === 'Y' ? 'checked' : '' ?>></td></tr>
    <tr><td>Писать PREVIEW_PICTURE</td><td><input type="checkbox" name="set_preview_picture" value="Y" <?= Option::get($module_id, 'set_preview_picture', 'Y') === 'Y' ? 'checked' : '' ?>></td></tr>
    <tr><td>Писать DETAIL_PICTURE</td><td><input type="checkbox" name="set_detail_picture" value="Y" <?= Option::get($module_id, 'set_detail_picture', 'Y') === 'Y' ? 'checked' : '' ?>></td></tr>
    <tr><td>Лимит картинки, байт</td><td><input type="text" name="image_max_bytes" value="<?= htmlspecialcharsbx(Option::get($module_id, 'image_max_bytes', '5242880')) ?>"></td></tr>
    <tr><td>Таймаут загрузки, сек</td><td><input type="text" name="image_timeout" value="<?= htmlspecialcharsbx(Option::get($module_id, 'image_timeout', '15')) ?>"></td></tr>
    <?php $tabControl->BeginNextTab(); ?>
    <tr><td colspan="2">
        JSON-массив клиентов: <code>[{"client_id":"copybara","token":"...","hmac_secret":"...","can_publish":false,"can_update":true,"enabled":true}]</code><br>
        Предпочтительнее хранить секреты в <code>.settings.php</code> ключом <code>copybara.publisher.clients</code>.
        <textarea name="clients_json" rows="10" cols="80"><?= htmlspecialcharsbx(Option::get($module_id, 'clients_json', '[]')) ?></textarea>
    </td></tr>
    <?php $tabControl->BeginNextTab(); ?>
    <tr><td>URL allow-list</td><td><input type="text" size="60" name="allowlist_url" value="<?= htmlspecialcharsbx(Option::get($module_id, 'allowlist_url', 'https://copybara.ai/.well-known/copybara-publisher.json')) ?>"></td></tr>
    <tr><td>Доверенные прокси (CIDR)</td><td><input type="text" size="60" name="trusted_proxies" value="<?= htmlspecialcharsbx(Option::get($module_id, 'trusted_proxies', '')) ?>"><br>X-Forwarded-For используется только если REMOTE_ADDR входит в этот список.</td></tr>
    <tr><td colspan="2">IP Copybara вручную не задаётся. Модуль скачивает актуальный список с well-known URL.</td></tr>
    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="save" value="Сохранить" class="adm-btn-save">
    <?php $tabControl->End(); ?>
</form>
