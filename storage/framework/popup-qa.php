<?php
if (PHP_SAPI !== 'cli-server') exit;
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/(build|img|fonts|images|assets)/~', $path) && is_file($root.'/public'.$path)) return false;
define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->afterResolving(Illuminate\Foundation\Vite::class, fn ($vite) => $vite->useHotFile(__DIR__.'/qa-disabled-hot'));
$app->handleRequest(Illuminate\Http\Request::capture());
