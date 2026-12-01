<?php
declare(strict_types=1);

const ITENS_CHECKLIST = [
    'Exterior' => [
        'retrovisor_direito' => 'Retrovisor direito',
        'retrovisor_esquerdo' => 'Retrovisor esquerdo',
        'retrovisor_interno' => 'Retrovisor interno',
        'farois' => 'Faróis',
        'farol_milha' => 'Farol de milha',
    ],
    'Acessórios' => [
        'radio' => 'Rádio',
        'alto_falante' => 'Alto-falante',
        'antena' => 'Antena',
        'painel_console' => 'Painel / console',
        'tapete' => 'Tapetes',
        'tampao_traseiro' => 'Tampão traseiro',
        'documentos' => 'Documentos',
    ],
    'Interior' => [
        'banco_dianteiro_direito' => 'Banco dianteiro direito',
        'banco_dianteiro_esquerdo' => 'Banco dianteiro esquerdo',
        'banco_traseiro' => 'Banco traseiro',
        'alarme' => 'Alarme',
        'ar_condicionado' => 'Ar-condicionado',
    ],
    'Rodas e pneus' => [
        'roda_liga_leve' => 'Roda de liga leve',
        'roda_aco' => 'Roda de aço',
        'calotas' => 'Calotas',
        'pneus' => 'Pneus',
        'estepe' => 'Estepe',
        'macaco' => 'Macaco',
        'chave_roda' => 'Chave de roda',
    ],
    'Mecânica e segurança' => [
        'suspensao' => 'Suspensão',
        'triangulo' => 'Triângulo',
        'extintor' => 'Extintor',
    ],
    'Documentos e chaves' => [
        'manual' => 'Manual',
        'chave_veiculo' => 'Chave do veículo',
        'chave_reserva' => 'Chave reserva',
        'tacografo' => 'Tacógrafo',
    ],
];

function h(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $configFile = dirname(__DIR__) . '/config.php';
    if (!is_file($configFile)) {
        throw new RuntimeException('Configure o banco copiando config.example.php para config.php e preenchendo os dados do cPanel.');
    }

    $config = require $configFile;
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['host'],
        (int)$config['port'],
        $config['database'],
        $config['charset'] ?? 'utf8mb4',
    );

    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function normalizarTextoBanco(string $texto): string
{
    // Corrige registros que foram gravados como UTF-8 interpretado em CP437.
    return strtr($texto, [
        "\u{251C}\u{00BA}" => 'ç',
        "\u{251C}\u{00FA}" => 'ã',
        "\u{251C}\u{00E7}" => 'Ç',
        "\u{251C}\u{00E2}" => 'Ã',
    ]);
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function buscarStatus(): array
{
    return db()->query('SELECT id, nome, ordem FROM status ORDER BY ordem')->fetchAll();
}

function buscarVeiculo(int $id): ?array
{
    $query = db()->prepare('SELECT v.*, s.nome AS status_nome FROM veiculos v JOIN status s ON s.id = v.status_id WHERE v.id = ? LIMIT 1');
    $query->execute([$id]);
    $veiculo = $query->fetch();
    return $veiculo ?: null;
}

function buscarFotos(int $veiculoId): array
{
    $query = db()->prepare('SELECT id, veiculo_id, url, created_at FROM fotos WHERE veiculo_id = ? ORDER BY id');
    $query->execute([$veiculoId]);
    return $query->fetchAll();
}

function buscarChecklist(int $veiculoId): array
{
    $query = db()->prepare('SELECT itens FROM checklist_tecnico WHERE veiculo_id = ? LIMIT 1');
    $query->execute([$veiculoId]);
    $row = $query->fetch();
    if (!$row) return [];
    $itens = json_decode((string)$row['itens'], true);
    return is_array($itens) ? $itens : [];
}

function formatarData(?string $data): string
{
    if (!$data) return 'Não informada';
    $timestamp = strtotime(substr($data, 0, 10));
    return $timestamp ? date('d/m/Y', $timestamp) : 'Não informada';
}

function urlVeiculo(int $id): string
{
    return '/veiculos/' . $id;
}

function statusClasses(string $nome): array
{
    $nome = normalizarTextoBanco($nome);
    return match ($nome) {
        'Recebido' => ['bg-blue-50', 'border-blue-100', 'text-[#0047BB]', 'bg-[#0047BB]'],
        'Aguardando orçamento' => ['bg-orange-50', 'border-orange-100', 'text-orange-700', 'bg-orange-500'],
        'Aguardando aprovação' => ['bg-purple-50', 'border-purple-100', 'text-purple-700', 'bg-purple-500'],
        'Aguardando peças' => ['bg-red-50', 'border-red-100', 'text-red-700', 'bg-red-500'],
        'Em manutenção' => ['bg-yellow-50', 'border-yellow-200', 'text-yellow-800', 'bg-[#FFD700]'],
        'Finalizado' => ['bg-green-50', 'border-green-100', 'text-green-700', 'bg-green-500'],
        'Aguardando nota fiscal' => ['bg-cyan-50', 'border-cyan-100', 'text-cyan-800', 'bg-cyan-500'],
        'Entregue' => ['bg-slate-100', 'border-slate-200', 'text-slate-900', 'bg-slate-900'],
        default => ['bg-blue-50', 'border-blue-100', 'text-[#0047BB]', 'bg-[#0047BB]'],
    };
}

function cabecalho(string $titulo, string $subtitulo = '', string $voltar = '/', string $acoes = ''): void
{
    ?>
    <header class="page-header">
      <div class="page-header-main">
        <a class="page-header-back" href="<?= h($voltar) ?>" aria-label="Voltar">
          <svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5m7 7-7-7 7-7"/></svg>
        </a>
        <div class="page-header-copy">
          <h1 class="page-header-title"><?= h($titulo) ?></h1>
          <?php if ($subtitulo !== ''): ?><p class="page-header-subtitle"><?= h($subtitulo) ?></p><?php endif; ?>
        </div>
      </div>
      <?php if ($acoes !== ''): ?><div class="page-header-actions"><?= $acoes ?></div><?php endif; ?>
    </header>
    <?php
}

function inicioHtml(string $titulo): void
{
    ?>
    <!doctype html>
    <html lang="pt-BR">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <meta name="theme-color" content="#0047bb">
      <title><?= h($titulo) ?> · JC Pneus</title>
      <link rel="stylesheet" href="/assets/site.css">
      <link rel="stylesheet" href="/assets/php-site.css">
    </head>
    <body class="bg-slate-50 font-sans antialiased">
    <?php
}

function fimHtml(): void
{
    ?>
      <script src="/assets/app.js" defer></script>
    </body>
    </html>
    <?php
}

function mensagemErro(string $mensagem): void
{
    echo '<p role="alert" class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm font-semibold text-red-700">' . h($mensagem) . '</p>';
}
