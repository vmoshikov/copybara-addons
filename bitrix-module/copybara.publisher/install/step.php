<?php
if (!check_bitrix_sessid()) {
    return;
}
echo CAdminMessage::ShowNote('Модуль copybara.publisher установлен. Откройте Настройки → Настройки продукта → Настройки модулей → Copybara Publisher.');
