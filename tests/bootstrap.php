<?php

$panel = getenv('HMM_PANEL_PATH') ?: dirname(__DIR__, 3);
if (!is_file($panel.'/vendor/autoload.php')) {
    throw new RuntimeException('Set HMM_PANEL_PATH to an isolated Pelican 1.0.0-rc.4 checkout with locked Composer dependencies installed.');
}
$loader = require $panel.'/vendor/autoload.php';
$loader->setPsr4('HytaleTools\\HytaleModManager\\', dirname(__DIR__).'/src');
$loader->setPsr4('HytaleTools\\HytaleModManager\\Tests\\', __DIR__);
define('HMM_TEST_PANEL', $panel);
