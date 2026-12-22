<?php
use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\UrlRewriter;

Loc::loadMessages(__FILE__);

class copybara_publisher extends CModule
{
    public $MODULE_ID = 'copybara.publisher';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME = 'Copybara';
    public $PARTNER_URI = 'https://copybara.ai';

    public function __construct()
    {
        $arModuleVersion = [];
        include __DIR__ . '/version.php';
        $this->MODULE_VERSION = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        $this->MODULE_NAME = Loc::getMessage('COPYBARA_PUBLISHER_MODULE_NAME') ?: 'Copybara Publisher';
        $this->MODULE_DESCRIPTION = Loc::getMessage('COPYBARA_PUBLISHER_MODULE_DESC')
            ?: 'Publish Copybara materials into a 1C-Bitrix iblock.';
    }

    public function DoInstall()
    {
        global $APPLICATION;
        ModuleManager::registerModule($this->MODULE_ID);
        $this->InstallDB();
        $this->InstallFiles();
        $this->InstallEvents();
        $APPLICATION->IncludeAdminFile(
            Loc::getMessage('COPYBARA_PUBLISHER_INSTALL_TITLE') ?: 'Install copybara.publisher',
            __DIR__ . '/step.php'
        );
    }

    public function DoUninstall()
    {
        global $APPLICATION;
        $this->UnInstallEvents();
        $this->UnInstallFiles();
        $this->UnInstallDB();
        ModuleManager::unRegisterModule($this->MODULE_ID);
        $APPLICATION->IncludeAdminFile(
            Loc::getMessage('COPYBARA_PUBLISHER_UNINSTALL_TITLE') ?: 'Uninstall copybara.publisher',
            __DIR__ . '/unstep.php'
        );
    }

    public function InstallDB()
    {
        Loader::includeModule($this->MODULE_ID);
        $connection = Application::getConnection();
        if (!$connection->isTableExists('b_copybara_articles')) {
            $connection->queryExecute(
                "CREATE TABLE b_copybara_articles (
                    ID INT NOT NULL AUTO_INCREMENT,
                    CLIENT_ID VARCHAR(64) NOT NULL,
                    EXTERNAL_ID VARCHAR(128) NOT NULL,
                    IBLOCK_ID INT NOT NULL,
                    ELEMENT_ID INT NOT NULL,
                    PAYLOAD_HASH CHAR(64) NOT NULL,
                    STATUS VARCHAR(16) NOT NULL,
                    CREATED_AT DATETIME NULL,
                    UPDATED_AT DATETIME NULL,
                    PRIMARY KEY (ID),
                    UNIQUE KEY ux_copybara_client_ext (CLIENT_ID, EXTERNAL_ID)
                )"
            );
        }
        return true;
    }

    public function UnInstallDB()
    {
        $connection = Application::getConnection();
        if ($connection->isTableExists('b_copybara_articles')) {
            $connection->dropTable('b_copybara_articles');
        }
        return true;
    }

    public function InstallFiles()
    {
        $docRoot = Application::getDocumentRoot();
        $src = __DIR__ . '/files/api/copybara';
        $dst = $docRoot . '/api/copybara';
        CheckDirPath($dst . '/');
        CopyDirFiles($src, $dst, true, true);
        UrlRewriter::add($siteId = SITE_ID ?: 's1', [
            'CONDITION' => '#^/api/copybara/v1/#',
            'RULE' => '',
            'ID' => 'copybara.publisher',
            'PATH' => '/api/copybara/index.php',
        ]);
        return true;
    }

    public function UnInstallFiles()
    {
        $docRoot = Application::getDocumentRoot();
        DeleteDirFilesEx('/api/copybara');
        UrlRewriter::delete($siteId = SITE_ID ?: 's1', ['ID' => 'copybara.publisher']);
        return true;
    }

    public function InstallEvents()
    {
        return true;
    }

    public function UnInstallEvents()
    {
        return true;
    }
}
