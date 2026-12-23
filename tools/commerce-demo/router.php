<?php

if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(404);
    exit;
}
require __DIR__.'/Runtime.php';
use Illuminate\Http\Request;
use WBalance\CommerceDemo\Runtime;

$settings = json_decode(file_get_contents(Runtime::directory().'/runtime.json'), true, flags: JSON_THROW_ON_ERROR);
if (($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:'.$settings['port']
    || ! hash_equals($settings['token'], getenv('WBALANCE_COMMERCE_DEMO_TOKEN') ?: 'missing')) {
    http_response_code(404);
    exit;
}
$public = realpath(Runtime::root().'/public');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$asset = realpath($public.'/'.ltrim(rawurldecode($path), '/'));
$types = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp',
    'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2'];
if ($asset && str_starts_with($asset, $public.DIRECTORY_SEPARATOR) && is_file($asset)
    && isset($types[strtolower(pathinfo($asset, PATHINFO_EXTENSION))])) {
    header('Content-Type: '.$types[strtolower(pathinfo($asset, PATHINFO_EXTENSION))]);
    header('X-Content-Type-Options: nosniff');
    readfile($asset);
    exit;
}
if ($asset && is_file($asset)) {
    http_response_code(404);
    exit;
}
require Runtime::root().'/vendor/autoload.php';
$app = Runtime::application($settings);
header('X-WBalance-Demo: isolated-commerce-sqlite');
$app->handleRequest(Request::capture());
