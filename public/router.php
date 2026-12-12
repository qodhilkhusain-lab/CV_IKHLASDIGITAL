<?php
// Router untuk `php -S` (pengembangan). Produksi: lihat docs/nginx.conf
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($uri, '/api/v1')) { require __DIR__ . '/../app/api.php'; return true; }
$f = __DIR__ . $uri;
if ($uri !== '/' && is_file($f)) return false;   // file statis
readfile(__DIR__ . '/index.html');
