<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc !== 2 || !is_dir($argv[1])) {
    echo "Usage: php preflight.php /absolute/path/to/pelican\n";
    exit(2);
}
require_once __DIR__.'/src/Support/Preflight.php';
$manifest = json_decode(file_get_contents(__DIR__.'/plugin.json'), true, flags: JSON_THROW_ON_ERROR);
$result = (new HytaleTools\HytaleModManager\Support\Preflight())->inspect(realpath($argv[1]), $manifest['panel_version']);
if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 90000) {
    $result['errors'][] = 'Use a PHP version supported by the panel (8.4/8.5).';
}
foreach (['curl', 'zip', 'openssl', 'fileinfo', 'intl', 'mbstring', 'pdo'] as $extension) {
    if (!extension_loaded($extension)) {
        $result['errors'][] = 'Missing CLI PHP extension: '.$extension;
    }
}
echo 'Hytale Mod Manager '.$manifest['version'].' / target Pelican '.$manifest['panel_version'].PHP_EOL;
echo 'Panel source: '.$result['version'].' / CLI PHP: '.PHP_VERSION.PHP_EOL;
foreach ($result['errors'] as $message) { echo '[STOP] '.$message.PHP_EOL; }
foreach ($result['notes'] as $message) { echo '[NOTE] '.$message.PHP_EOL; }
echo $result['errors'] ? "STOP: no changes made. Resolve findings before installation.\n" : "Static checks passed; staging and live acceptance are still required. No changes made.\n";
exit($result['errors'] ? 2 : 0);
