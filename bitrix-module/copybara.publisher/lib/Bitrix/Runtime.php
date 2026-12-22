<?php
namespace Copybara\Publisher\Bitrix;

use Copybara\Publisher\AllowList;
use Copybara\Publisher\ArticleController;
use Copybara\Publisher\ArticleService;
use Copybara\Publisher\JsonLogger;
use Copybara\Publisher\MediaFetcher;
use Copybara\Publisher\ReferenceService;
use Copybara\Publisher\SchemaService;

class Runtime
{
    public static function boot()
    {
        $config = Config::load();
        $store = new Store($config);
        $references = new ReferenceService(
            $store,
            $config['allowed_section_ids'],
            isset($config['allowed_author_ids']) ? $config['allowed_author_ids'] : [],
            isset($config['allowed_type_ids']) ? $config['allowed_type_ids'] : []
        );
        $media = new MediaFetcher($config['image_max_bytes'], $config['image_timeout'], 3);
        $articles = new ArticleService($store, $references, $config, $media);
        $schema = new SchemaService($store, $references);
        $version = '1.2.0';
        $versionFile = dirname(__DIR__, 2) . '/install/version.php';
        if (is_file($versionFile)) {
            $arModuleVersion = [];
            include $versionFile;
            if (!empty($arModuleVersion['VERSION'])) {
                $version = (string) $arModuleVersion['VERSION'];
            }
        }
        $controller = new ArticleController($articles, $references, $version, $schema);
        $allowList = new AllowList(
            $config['allowlist_url'],
            ['Copybara\\Publisher\\AllowList', 'defaultFetcher'],
            null,
            function () {
                return Config::readAllowListCache();
            },
            function ($record) {
                Config::writeAllowListCache($record);
            }
        );

        return [
            'trusted_proxies' => $config['trusted_proxies'],
            'deps' => [
                'clients' => $config['clients'],
                'allowList' => $allowList,
                'controller' => $controller,
                'logger' => new JsonLogger(),
            ],
        ];
    }
}
