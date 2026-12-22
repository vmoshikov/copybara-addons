<?php
namespace Copybara\Publisher\Bitrix;

use Copybara\Publisher\AllowList;
use Copybara\Publisher\ArticleController;
use Copybara\Publisher\ArticleService;
use Copybara\Publisher\JsonLogger;
use Copybara\Publisher\MediaFetcher;
use Copybara\Publisher\ReferenceService;

class Runtime
{
    public static function boot()
    {
        $config = Config::load();
        $store = new Store($config);
        $allowed = $config['allowed_section_ids'];
        $references = new ReferenceService($store, $allowed);
        $media = new MediaFetcher($config['image_max_bytes'], $config['image_timeout'], 3);
        $articles = new ArticleService($store, $references, $config, $media);
        $controller = new ArticleController($articles, $references, '1.0.0');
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
