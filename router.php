<?php
/**
 * Router for PHP's built-in development server:
 *   php -S localhost:8000 -t web router.php
 * Blocks internal folders (like the .htaccess rules do on Apache) and serves index.php for folders.
 */
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

if (preg_match('~^/(includes|data)(/|$)|/\.(?!well-known/)~', $path)) {
    http_response_code(404);
    exit('Not found');
}
if ($path === '/manifest.webmanifest') {
    header('Content-Type: application/manifest+json');
    readfile(__DIR__ . '/web/manifest.webmanifest');
    exit;
}
return false; // let the built-in server handle the file / directory index
