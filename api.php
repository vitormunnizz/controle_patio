<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function resposta(int $status, array $dados): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    resposta(405, ['ok' => false, 'mensagem' => 'Ação inválida.']);
}

try {
    $pdo = db();
    $acao = (string)($_GET['action'] ?? '');

    if ($acao === 'status') {
        $payload = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $veiculoId = filter_var($payload['veiculo_id'] ?? null, FILTER_VALIDATE_INT);
        $statusId = filter_var($payload['status_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$veiculoId || !$statusId) resposta(422, ['ok' => false, 'mensagem' => 'Confira a etapa escolhida.']);

        $atualizar = $pdo->prepare('UPDATE veiculos SET status_id = ? WHERE id = ?');
        $atualizar->execute([$statusId, $veiculoId]);
        if ($atualizar->rowCount() === 0) {
            $existe = $pdo->prepare('SELECT id FROM veiculos WHERE id = ? AND status_id = ?');
            $existe->execute([$veiculoId, $statusId]);
            if (!$existe->fetch()) resposta(404, ['ok' => false, 'mensagem' => 'Veículo não encontrado.']);
        }
        resposta(200, ['ok' => true]);
    }

    if ($acao === 'photo-upload') {
        $veiculoId = filter_var($_POST['veiculo_id'] ?? null, FILTER_VALIDATE_INT);
        $arquivo = $_FILES['foto'] ?? null;
        if (!$veiculoId || !$arquivo || $arquivo['error'] !== UPLOAD_ERR_OK) {
            resposta(422, ['ok' => false, 'mensagem' => 'Selecione uma foto válida.']);
        }
        if ((int)$arquivo['size'] <= 0 || (int)$arquivo['size'] > 2 * 1024 * 1024) {
            resposta(413, ['ok' => false, 'mensagem' => 'A foto deve ter até 2 MB depois da compressão.']);
        }
        $conteudo = file_get_contents($arquivo['tmp_name']);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($conteudo ?: '');
        if ($mime !== 'image/webp') resposta(415, ['ok' => false, 'mensagem' => 'Não foi possível preparar a foto.']);

        $veiculo = $pdo->prepare('SELECT id FROM veiculos WHERE id = ?');
        $veiculo->execute([$veiculoId]);
        if (!$veiculo->fetch()) resposta(404, ['ok' => false, 'mensagem' => 'Veículo não encontrado.']);

        $nome = 'VEICULO_' . $veiculoId . '_' . bin2hex(random_bytes(8)) . '.webp';
        $url = '/media/' . $nome;
        $inserir = $pdo->prepare('INSERT INTO fotos (veiculo_id, url, conteudo) VALUES (?, ?, ?)');
        $inserir->execute([$veiculoId, $url, base64_encode($conteudo)]);
        resposta(201, ['ok' => true]);
    }

    if ($acao === 'photo-delete') {
        $payload = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $fotoId = filter_var($payload['foto_id'] ?? null, FILTER_VALIDATE_INT);
        $veiculoId = filter_var($payload['veiculo_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$fotoId || !$veiculoId) resposta(422, ['ok' => false, 'mensagem' => 'Foto inválida.']);
        $excluir = $pdo->prepare('DELETE FROM fotos WHERE id = ? AND veiculo_id = ?');
        $excluir->execute([$fotoId, $veiculoId]);
        if (!$excluir->rowCount()) resposta(404, ['ok' => false, 'mensagem' => 'Foto não encontrada.']);
        resposta(200, ['ok' => true]);
    }

    resposta(404, ['ok' => false, 'mensagem' => 'Ação não encontrada.']);
} catch (Throwable $erro) {
    error_log('JC Pneus API: ' . $erro->getMessage());
    resposta(500, ['ok' => false, 'mensagem' => 'Não foi possível concluir agora. Tente novamente.']);
}
