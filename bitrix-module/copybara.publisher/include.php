<?php
/**
 * copybara.publisher — module bootstrap and PSR-like autoload.
 *
 * @package Copybara\Publisher
 * @license GPL-2.0-or-later
 */

if (!defined('COPYBARA_PUBLISHER_MODULE_DIR')) {
    define('COPYBARA_PUBLISHER_MODULE_DIR', __DIR__);
}

spl_autoload_register(static function ($class) {
    $prefix = 'Copybara\\Publisher\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = COPYBARA_PUBLISHER_MODULE_DIR . '/lib/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
