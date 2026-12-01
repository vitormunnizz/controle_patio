<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$nome = (string)($_GET['filename'] ?? '');
if (!preg_match('/^[A-Za-z0-9_.-]+\.webp$/', $nome)) {
    http_response_code(404);
    exit;
}

try {
    $query = db()->prepare('SELECT conteudo FROM fotos WHERE url = ? LIMIT 1');
    $query->execute(['/media/' . $nome]);
    $foto = $query->fetch();
    if (!$foto) {
        http_response_code(404);
        exit;
    }
    $bytes = base64_decode((string)$foto['conteudo'], true);
    if ($bytes === false) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/webp');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: public, max-age=86400');
    echo $bytes;
} catch (Throwable $erro) {
    error_log('JC Pneus mídia: ' . $erro->getMessage());
    http_response_code(503);
}
