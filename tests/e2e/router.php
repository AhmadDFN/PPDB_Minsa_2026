<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/__e2e_storage_probe') {
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    header('Content-Type: text/plain');
    $storageMatches = str_replace('\\', '/', storage_path()) === str_replace('\\', '/', dirname(__FILE__).'/.runtime/storage');
    echo app()->environment('testing') && $storageMatches ? 'isolated' : 'unsafe env='.app()->environment().' storage='.$storageMatches.' variable='.(getenv('LARAVEL_STORAGE_PATH') !== false);

    return true;
}

$path = __DIR__.'/../../public'.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file($path)) {
    return false;
}

require dirname(__DIR__, 2).'/public/index.php';
