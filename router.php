<?php
declare(strict_types=1);

// Router para o servidor embutido do PHP durante testes locais.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$arquivo = __DIR__ . $path;

if ($path !== '/' && is_file($arquivo)) {
    return false;
}

if (preg_match('#^/api/([a-z-]+)$#', $path, $matches)) {
    $_GET['action'] = $matches[1];
    require __DIR__ . '/api.php';
    exit;
}

if (preg_match('#^/media/([^/]+)$#', $path, $matches)) {
    $_GET['filename'] = $matches[1];
    require __DIR__ . '/media.php';
    exit;
}

require __DIR__ . '/index.php';
