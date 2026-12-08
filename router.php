<?php

declare(strict_types=1);

/**
 * Security router for PHP's built-in development server:
 *   php -S 127.0.0.1:8080 router.php
 *
 * Prevents direct HTTP access to known.met, dotfiles, internal PHP directories,
 * and CLI scripts, allowing only public assets and index.php.
 */

$uriPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$decodedPath = rawurldecode($uriPath);

// Block path traversal, dotfiles, .met files, and internal paths
$blockedPattern = '#(^|/)\.|(\.met$)|^/(src|lang|templates|tests)(/|$)|^/(cli|router)\.php$#i';
if (str_contains($decodedPath, '..') || preg_match($blockedPattern, $decodedPath) === 1) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden\n";
    exit;
}

// Serve static files under /assets/ directly
if (str_starts_with($decodedPath, '/assets/')) {
    $fullPath = realpath(__DIR__ . $decodedPath);
    $assetsDir = realpath(__DIR__ . '/assets');
    if ($fullPath !== false && $assetsDir !== false && str_starts_with($fullPath, $assetsDir . DIRECTORY_SEPARATOR) && is_file($fullPath)) {
        return false;
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 Not Found\n";
    exit;
}

// Only allow / and /index.php
if ($decodedPath === '/' || $decodedPath === '/index.php') {
    require __DIR__ . '/index.php';
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "404 Not Found\n";
exit;
