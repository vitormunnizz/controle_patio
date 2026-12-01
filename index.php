<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$path = trim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '/');
$segmentos = $path === '' ? [] : explode('/', $path);

function carregarEntrada(): array
{
    $placa = strtoupper(trim((string)($_POST['placa'] ?? '')));
    $modelo = trim((string)($_POST['modelo'] ?? ''));
    $cliente = trim((string)($_POST['cliente'] ?? ''));
    $dataEntrada = trim((string)($_POST['data_entrada'] ?? ''));
    $dataPrevista = trim((string)($_POST['data_prevista_entrega'] ?? ''));
    $statusId = filter_var($_POST['status_id'] ?? null, FILTER_VALIDATE_INT);
    if ($placa === '' || $modelo === '' || $cliente === '' || !$statusId || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataEntrada)) {
        throw new InvalidArgumentException('Preencha placa, modelo, cliente, status e data de entrada.');
    }
    return [
        'placa' => mb_substr($placa, 0, 10),
        'modelo' => mb_substr($modelo, 0, 100),
        'cliente' => mb_substr($cliente, 0, 150),
        'status_id' => $statusId,
        'data_entrada' => $dataEntrada,
        'data_prevista_entrega' => $dataPrevista !== '' ? $dataPrevista : null,
        'observacoes' => trim((string)($_POST['observacoes'] ?? '')),
    ];
}

function processarFormulario(PDO $pdo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    $acao = (string)($_POST['form_action'] ?? '');

    try {
        if ($acao === 'create-vehicle') {
            $dados = carregarEntrada();
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO veiculos (placa, modelo, cliente, status_id, data_entrada, data_prevista_entrega, observacoes) VALUES (:placa, :modelo, :cliente, :status_id, :data_entrada, :data_prevista_entrega, :observacoes)');
            $insert->execute($dados);
            $id = (int)$pdo->lastInsertId();
            $itens = [];
            foreach (ITENS_CHECKLIST as $grupo) foreach ($grupo as $key => $_) $itens[$key] = false;
            $check = $pdo->prepare('INSERT INTO checklist_tecnico (veiculo_id, itens) VALUES (?, ?)');
            $check->execute([$id, json_encode($itens, JSON_UNESCAPED_UNICODE)]);
            $pdo->commit();
            redirect(urlVeiculo($id) . (!empty($_POST['abrir_checklist']) ? '/checklist' : ''));
        }

        if ($acao === 'update-vehicle') {
            $id = filter_var($_POST['veiculo_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) throw new InvalidArgumentException('Veículo inválido.');
            $dados = carregarEntrada();
            $dados['id'] = $id;
            $update = $pdo->prepare('UPDATE veiculos SET placa=:placa, modelo=:modelo, cliente=:cliente, status_id=:status_id, data_entrada=:data_entrada, data_prevista_entrega=:data_prevista_entrega, observacoes=:observacoes, updated_at=CURRENT_TIMESTAMP WHERE id=:id');
            $update->execute($dados);
            redirect(urlVeiculo($id) . '?salvo=1');
        }

        if ($acao === 'save-checklist') {
            $id = filter_var($_POST['veiculo_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || !buscarVeiculo($id)) throw new InvalidArgumentException('Veículo não encontrado.');
            $itens = [];
            foreach (ITENS_CHECKLIST as $grupo) foreach ($grupo as $key => $_) $itens[$key] = isset($_POST['itens'][$key]) && $_POST['itens'][$key] === 'sim';
            $stmt = $pdo->prepare('INSERT INTO checklist_tecnico (veiculo_id, itens) VALUES (?, ?) ON DUPLICATE KEY UPDATE itens=VALUES(itens), updated_at=CURRENT_TIMESTAMP');
            $stmt->execute([$id, json_encode($itens, JSON_UNESCAPED_UNICODE)]);
            redirect(urlVeiculo($id) . '?checklist=salvo');
        }

        if ($acao === 'delete-vehicle') {
            $id = filter_var($_POST['veiculo_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) throw new InvalidArgumentException('Veículo inválido.');
            $stmt = $pdo->prepare('DELETE FROM veiculos WHERE id = ?');
            $stmt->execute([$id]);
            redirect('/');
        }
    } catch (InvalidArgumentException $erro) {
        $retorno = (string)($_POST['return_to'] ?? '/');
        if (!preg_match('#^/(?!/)#', $retorno) || str_contains($retorno, "\r") || str_contains($retorno, "\n")) $retorno = '/';
        redirect($retorno . (str_contains($retorno, '?') ? '&' : '?') . 'erro=' . rawurlencode($erro->getMessage()));
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('JC Pneus formulário: ' . $erro->getMessage());
        $retorno = (string)($_POST['return_to'] ?? '/');
        if (!preg_match('#^/(?!/)#', $retorno) || str_contains($retorno, "\r") || str_contains($retorno, "\n")) $retorno = '/';
        redirect($retorno . (str_contains($retorno, '?') ? '&' : '?') . 'erro=salvar');
    }
}

function opcoesStatus(array $statuses, int $selecionado = 0): void
{
    foreach ($statuses as $status) {
        $id = (int)$status['id'];
        echo '<option value="' . $id . '"' . ($id === $selecionado ? ' selected' : '') . '>' . h(normalizarTextoBanco($status['nome'])) . '</option>';
    }
}

function campo(string $id, string $titulo, string $name, string $value = '', string $tipo = 'text', bool $obrigatorio = false): void
{
    ?>
    <div class="space-y-1 min-w-0">
      <label for="<?= h($id) ?>" class="page-field-label block truncate ml-1 text-slate-500 uppercase tracking-wide"><?= h($titulo) ?></label>
      <input id="<?= h($id) ?>" name="<?= h($name) ?>" type="<?= h($tipo) ?>" value="<?= h($value) ?>" <?= $obrigatorio ? 'required' : '' ?> class="w-full border border-slate-200 bg-white shadow-sm p-2.5 rounded-xl font-semibold text-slate-700 text-sm outline-none focus:border-jc-blue">
    </div>
    <?php
}

function desenharFotos(array $fotos, int $veiculoId): void
{
    if (!$fotos) {
        echo '<div class="single-empty-photos"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h-4L8 7H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/></svg><span>Sem fotos</span></div>';
        return;
    }
    echo '<div class="single-photo-grid">';
    foreach ($fotos as $foto) {
        $url = (string)$foto['url'];
        $fotoId = (int)$foto['id'];
        ?>
        <div class="single-photo-card" data-photo-card>
          <button type="button" class="single-photo-preview" data-zoom-src="<?= h($url) ?>" aria-label="Ampliar foto"><img src="<?= h($url) ?>" alt="Foto do veículo <?= h($fotoId) ?>"></button>
          <a class="single-photo-action single-photo-download" href="<?= h($url) ?>" download="veiculo-<?= $veiculoId ?>-foto-<?= $fotoId ?>.webp" aria-label="Baixar foto"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5"/><path d="M5 17v4h14v-4"/></svg></a>
          <button type="button" class="single-photo-action single-photo-delete" data-delete-photo data-photo-id="<?= $fotoId ?>" data-vehicle-id="<?= $veiculoId ?>" aria-label="Excluir foto"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
        </div>
        <?php
    }
    echo '</div>';
}

function renderizarChecklist(array $salvos, bool $somenteLeitura = false): void
{
    echo '<div class="single-checklist-grid">';
    foreach (ITENS_CHECKLIST as $grupo => $itens) {
        echo '<fieldset class="single-checklist-group"><legend>' . h($grupo) . '</legend><div class="single-checklist-items">';
        foreach ($itens as $id => $label) {
            $marcado = ($salvos[$id] ?? false) === true;
            if ($somenteLeitura) {
                echo '<div class="single-check-row"><span class="single-check-mark ' . ($marcado ? 'checked' : '') . '">' . ($marcado ? '✓' : '') . '</span><span>' . h($label) . '</span></div>';
            } else {
                echo '<label class="single-check-row"><input type="checkbox" name="itens[' . h($id) . ']" value="sim" ' . ($marcado ? 'checked' : '') . '><span>' . h($label) . '</span></label>';
            }
        }
        echo '</div></fieldset>';
    }
    echo '</div>';
}

try {
    $pdo = db();
    processarFormulario($pdo);
    $statuses = buscarStatus();
    $page = 'home';
    $vehicleId = 0;
    if (($segmentos[0] ?? '') === 'dashboard') $page = 'dashboard';
    elseif (($segmentos[0] ?? '') === 'veiculos' && ($segmentos[1] ?? '') === 'novo') $page = 'new';
    elseif (($segmentos[0] ?? '') === 'veiculos' && isset($segmentos[1]) && ctype_digit($segmentos[1])) {
        $vehicleId = (int)$segmentos[1];
        $page = match ($segmentos[2] ?? '') {
            'checklist' => 'checklist',
            'pdf' => 'pdf',
            default => 'edit',
        };
    }

    $title = match ($page) {
        'dashboard' => 'Dashboard',
        'new' => 'Cadastro de veículo',
        'edit' => 'Ficha técnica',
        'checklist' => 'Checklist do veículo',
        'pdf' => 'Ficha do veículo',
        default => 'JC Pneus · Gestão',
    };
    inicioHtml($title);

    if ($page === 'home') renderHome($pdo, $statuses);
    elseif ($page === 'dashboard') renderDashboard($pdo);
    elseif ($page === 'new') renderNewVehicle($statuses);
    elseif (in_array($page, ['edit', 'checklist', 'pdf'], true)) {
        $veiculo = buscarVeiculo($vehicleId);
        if (!$veiculo) {
            http_response_code(404);
            echo '<main class="page-main app-background"><section class="single-error"><h1>Veículo não encontrado</h1><a href="/">Voltar para a oficina</a></section></main>';
        } elseif ($page === 'edit') renderEditVehicle($veiculo, $statuses);
        elseif ($page === 'checklist') renderChecklistPage($veiculo);
        else renderPdfPage($veiculo);
    } else {
        http_response_code(404);
        echo '<main class="page-main app-background"><section class="single-error"><h1>Página não encontrada</h1><a href="/">Voltar para a oficina</a></section></main>';
    }
    fimHtml();
} catch (Throwable $erro) {
    error_log('JC Pneus página: ' . $erro->getMessage());
    http_response_code(503);
    inicioHtml('Configuração necessária');
    $mensagemBanco = is_file(__DIR__ . '/config.php')
        ? 'Não conseguimos conectar ao banco. Confira os dados do MySQL no config.php e tente novamente.'
        : 'Copie config.example.php para config.php e preencha os dados do MySQL exibidos no cPanel.';
    ?>
    <main class="app-background page-main"><section class="single-error"><h1>Banco de dados indisponível</h1><p><?= h($mensagemBanco) ?></p><p class="page-caption">Confirme também que schema.sql foi importado pelo phpMyAdmin e atualize a página.</p></section></main>
    <?php
    fimHtml();
}

function renderHome(PDO $pdo, array $statuses): void
{
    $busca = trim((string)($_GET['q'] ?? ''));
    if ($busca !== '') {
        $stmt = $pdo->prepare('SELECT v.*, s.nome AS status_nome FROM veiculos v JOIN status s ON s.id=v.status_id WHERE v.placa LIKE ? OR v.modelo LIKE ? OR v.cliente LIKE ? ORDER BY v.id DESC');
        $like = '%' . $busca . '%';
        $stmt->execute([$like, $like, $like]);
    } else {
        $stmt = $pdo->query('SELECT v.*, s.nome AS status_nome FROM veiculos v JOIN status s ON s.id=v.status_id ORDER BY v.id DESC');
    }
    $veiculos = $stmt->fetchAll();
    $porStatus = [];
    foreach ($statuses as $status) $porStatus[(int)$status['id']] = [];
    foreach ($veiculos as $veiculo) $porStatus[(int)$veiculo['status_id']][] = $veiculo;
    ?>
    <main class="app-background page-main text-slate-900">
      <div class="page-container page-stack">
        <header class="page-header single-home-header">
          <div class="page-header-main"><img src="/assets/jc.png" alt="JC Pneus" class="single-logo"><div class="page-header-copy"><h1 class="page-header-title">JC Pneus</h1><p class="page-header-subtitle">Gestão da oficina</p></div></div>
          <div class="page-header-actions"><a class="page-header-action" href="/dashboard">Dashboard</a><a class="page-header-action page-header-action-primary" href="/veiculos/novo">+ Novo veículo</a></div>
        </header>

        <section class="single-kanban-section">
          <div class="single-section-heading"><h2 class="page-section-title uppercase">Fluxo de oficina</h2><p class="page-caption" data-kanban-hint>Arraste os cartões para mudar de etapa</p></div>
          <div class="single-kanban-grid">
            <?php foreach ($statuses as $status): [$bg, $border, $text] = statusClasses($status['nome']); $sid = (int)$status['id']; ?>
            <section class="single-kanban-column" data-kanban-column data-column-id="<?= $sid ?>">
              <header class="single-kanban-title <?= h($bg . ' ' . $border) ?>"><span class="<?= h($text) ?>"><?= h(normalizarTextoBanco($status['nome'])) ?></span><span class="single-count" data-column-count><?= count($porStatus[$sid] ?? []) ?></span></header>
              <div class="single-kanban-cards" data-column-cards>
                <?php foreach ($porStatus[$sid] ?? [] as $veiculo): ?>
                <article class="single-kanban-card" draggable="true" data-kanban-card data-vehicle-id="<?= (int)$veiculo['id'] ?>" data-status-id="<?= $sid ?>">
                  <div class="single-card-plate"><svg class="ui-icon single-card-grip" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><circle cx="4" cy="3" r="1.25"/><circle cx="12" cy="3" r="1.25"/><circle cx="4" cy="8" r="1.25"/><circle cx="12" cy="8" r="1.25"/><circle cx="4" cy="13" r="1.25"/><circle cx="12" cy="13" r="1.25"/></svg><strong><a class="single-plate-link" href="<?= h(urlVeiculo((int)$veiculo['id'])) ?>"><?= h($veiculo['placa']) ?></a></strong></div>
                  <div class="single-card-info"><strong><?= h($veiculo['modelo']) ?></strong><span><?= h($veiculo['cliente']) ?></span></div>
                  <select class="single-quick-status" data-quick-status aria-label="Mudar etapa do veículo"><?php foreach ($statuses as $statusOpcao): ?><option value="<?= (int)$statusOpcao['id'] ?>" <?= (int)$statusOpcao['id'] === $sid ? 'selected' : '' ?>><?= h(normalizarTextoBanco($statusOpcao['nome'])) ?></option><?php endforeach; ?></select>
                  <div class="single-card-footer"><span><?= h(date('d/m', strtotime($veiculo['data_entrada']))) ?></span><a href="<?= h(urlVeiculo((int)$veiculo['id'])) ?>">Editar</a></div>
                </article>
                <?php endforeach; ?>
                <?php if (empty($porStatus[$sid])): ?><p class="single-kanban-empty" data-kanban-empty>Nenhum veículo nesta etapa</p><?php endif; ?>
              </div>
            </section>
            <?php endforeach; ?>
          </div>
        </section>

        <section class="single-recent-section">
          <div class="single-section-heading"><div><h2 class="page-section-title uppercase"><?= $busca !== '' ? 'Resultado da busca' : 'Últimos veículos' ?></h2><p class="page-caption"><?= count($veiculos) ?> veículos</p></div>
            <form class="single-search" method="get" action="/"><input name="q" value="<?= h($busca) ?>" placeholder="Buscar placa, modelo ou cliente"><button type="submit">Buscar</button><?php if ($busca !== ''): ?><a href="/">Limpar</a><?php endif; ?></form>
          </div>
          <?php if (!$veiculos): ?><p class="single-empty-list">Nenhum veículo encontrado. Cadastre um veículo para iniciar.</p><?php else: ?>
          <div class="single-mobile-recent-list">
            <?php foreach (array_slice($veiculos, 0, 25) as $veiculo): [$bg, $border, $text, $dot] = statusClasses($veiculo['status_nome']); ?>
            <article class="single-mobile-recent-card">
              <div class="single-mobile-recent-top"><strong><a class="single-plate-link" href="<?= h(urlVeiculo((int)$veiculo['id'])) ?>"><?= h($veiculo['placa']) ?></a></strong><span class="single-status-pill <?= h($bg . ' ' . $border . ' ' . $text) ?>"><i class="<?= h($dot) ?>"></i><?= h(normalizarTextoBanco($veiculo['status_nome'])) ?></span></div>
              <strong class="single-mobile-recent-model"><?= h($veiculo['modelo']) ?></strong>
              <div class="single-mobile-recent-meta"><span><?= h($veiculo['cliente']) ?> · <?= h(formatarData($veiculo['data_entrada'])) ?></span><a href="<?= h(urlVeiculo((int)$veiculo['id'])) ?>">Editar</a></div>
            </article>
            <?php endforeach; ?>
          </div>
          <div class="single-table-wrap"><table class="single-table"><thead><tr><th>Placa</th><th>Modelo</th><th>Cliente</th><th>Status</th><th>Entrada</th></tr></thead><tbody>
            <?php foreach (array_slice($veiculos, 0, 25) as $veiculo): [$bg, $border, $text, $dot] = statusClasses($veiculo['status_nome']); ?>
            <tr><td class="font-black text-jc-blue"><a class="single-plate-link" href="<?= h(urlVeiculo((int)$veiculo['id'])) ?>"><?= h($veiculo['placa']) ?></a></td><td><?= h($veiculo['modelo']) ?></td><td><?= h($veiculo['cliente']) ?></td><td><span class="single-status-pill <?= h($bg . ' ' . $border . ' ' . $text) ?>"><i class="<?= h($dot) ?>"></i><?= h(normalizarTextoBanco($veiculo['status_nome'])) ?></span></td><td><?= h(formatarData($veiculo['data_entrada'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody></table></div>
          <?php endif; ?>
        </section>
      </div>
    </main>
    <?php
}

function renderNewVehicle(array $statuses): void
{
    $error = (string)($_GET['erro'] ?? '');
    ?>
    <main class="app-background page-main"><div class="page-container page-stack">
      <?php cabecalho('Cadastro de veículo', '', '/'); ?>
      <section class="single-form-card"><header><h2 class="page-section-title uppercase">Informações gerais</h2></header><form method="post" action="/veiculos/novo" class="single-form">
        <input type="hidden" name="form_action" value="create-vehicle"><input type="hidden" name="return_to" value="/veiculos/novo">
        <?php if ($error !== '') mensagemErro($error === 'salvar' ? 'Não conseguimos cadastrar o veículo. Confira os dados e tente novamente.' : $error); ?>
        <div class="single-fields-grid">
          <?php campo('placa', 'Placa', 'placa', '', 'text', true); campo('modelo', 'Modelo / marca', 'modelo', '', 'text', true); campo('cliente', 'Cliente', 'cliente', '', 'text', true); campo('entrada', 'Data de entrada', 'data_entrada', date('Y-m-d'), 'date', true); campo('previsao', 'Previsão de entrega', 'data_prevista_entrega', '', 'date'); ?>
          <div class="space-y-1"><label for="status" class="page-field-label block ml-1 text-slate-500 uppercase tracking-wide">Status inicial</label><select id="status" name="status_id" required class="w-full border border-slate-200 bg-white shadow-sm p-2.5 rounded-xl font-bold text-slate-700 text-sm"><?php opcoesStatus($statuses, (int)($statuses[0]['id'] ?? 0)); ?></select></div>
          <div class="single-field-wide"><label for="observacoes" class="page-field-label block ml-1 text-slate-500 uppercase tracking-wide">Observações técnicas</label><textarea id="observacoes" name="observacoes" rows="3" class="w-full border border-slate-200 bg-white shadow-sm p-3 rounded-xl resize-y text-sm"></textarea></div>
        </div>
        <div class="single-form-actions"><button class="single-primary-button" type="submit">Cadastrar veículo</button><button class="single-secondary-button" type="submit" name="abrir_checklist" value="1">Cadastrar e abrir checklist</button></div>
      </form></section>
    </div></main>
    <?php
}

function renderDashboard(PDO $pdo): void
{
    $hoje = date('Y-m-d');
    $fim = (string)($_GET['to'] ?? $hoje);
    $inicio = (string)($_GET['from'] ?? date('Y-m-d', strtotime($hoje . ' -29 days')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio)) $inicio = date('Y-m-d', strtotime($hoje . ' -29 days'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) $fim = $hoje;
    $valido = $inicio <= $fim;
    $query = $pdo->prepare('SELECT s.id, s.nome, s.ordem, COUNT(v.id) AS total FROM status s LEFT JOIN veiculos v ON v.status_id=s.id AND v.data_entrada BETWEEN ? AND ? GROUP BY s.id, s.nome, s.ordem ORDER BY s.ordem');
    $query->execute([$inicio, $fim]);
    $status = $query->fetchAll();
    $total = array_sum(array_map(static fn($item) => (int)$item['total'], $status));
    $finalizados = 0;
    foreach ($status as $item) if (in_array(normalizarTextoBanco($item['nome']), ['Finalizado', 'Aguardando nota fiscal', 'Entregue'], true)) $finalizados += (int)$item['total'];
    $taxa = $total ? (int)round($finalizados * 100 / $total) : 0;
    $dias = $valido ? (int)floor((strtotime($fim) - strtotime($inicio)) / 86400) + 1 : 0;
    ?>
    <main class="app-background page-main single-dashboard-page"><div class="page-container page-stack">
      <?php cabecalho('Dashboard', 'Visão geral da oficina', '/'); ?>
      <form class="single-filter-panel" method="get" action="/dashboard"><strong>Período da análise</strong><div class="single-filter-fields"><label><input type="date" name="from" aria-label="Data inicial" value="<?= h($inicio) ?>"></label><label><input type="date" name="to" aria-label="Data final" value="<?= h($fim) ?>"></label><button type="submit">Filtrar</button><a href="/dashboard">Limpar</a></div></form>
      <?php if (!$valido): ?><p class="single-error-banner">A data inicial precisa ser anterior à data final.</p><?php endif; ?>
      <section class="single-metrics-grid">
        <article class="single-metric"><span class="single-metric-icon metric-icon-blue"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 13h2l2-5h10l3 5h1v6h-2a2 2 0 0 1-4 0h-6a2 2 0 0 1-4 0H3z"/><circle cx="6" cy="18" r="1"/><circle cx="17" cy="18" r="1"/></svg></span><span>Entradas</span><strong><?= $total ?></strong><small>veículos no período</small></article>
        <article class="single-metric"><span class="single-metric-icon metric-icon-green"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg></span><span>Finalizados</span><strong><?= $finalizados ?></strong><small>concluídos, aguardando NF ou entregues</small></article>
        <article class="single-metric"><span class="single-metric-icon metric-icon-purple"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 16 6-6 4 4 8-9"/><path d="M15 5h6v6"/></svg></span><span>Taxa de finalização</span><strong><?= $taxa ?><small>%</small></strong><small>do total de entradas</small></article>
        <article class="single-metric"><span class="single-metric-icon metric-icon-slate"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><span>Período</span><strong><?= $dias ?><small> dias</small></strong><small>intervalo selecionado</small></article>
      </section>
      <section class="single-dashboard-panel">
        <div class="single-section-heading"><div><p class="single-kicker">Fluxo de trabalho</p><h2 class="page-section-title">Veículos por etapa</h2></div><span><?= $total ?> <?= $total === 1 ? 'veículo encontrado' : 'veículos encontrados' ?></span></div>
        <?php if (!$valido || $total === 0): ?><div class="single-empty-dashboard"><strong><?= $valido ? 'Nenhum veículo neste período' : 'Confira as datas selecionadas' ?></strong><span><?= $valido ? 'Tente ampliar o intervalo para ver o movimento da oficina.' : 'A data inicial precisa ser anterior à data final.' ?></span></div><?php else: ?>
        <div class="single-flow-list"><?php foreach ($status as $item): $count=(int)$item['total']; $pct=$total ? round($count*100/$total) : 0; [$bg,$border,$text,$dot]=statusClasses($item['nome']); ?>
          <div class="single-flow-row"><span class="single-status-pill <?= h($bg.' '.$border.' '.$text) ?>"><i class="<?= h($dot) ?>"></i><?= h(normalizarTextoBanco($item['nome'])) ?></span><div class="single-flow-bar"><span style="width: <?= $pct ?>%"></span></div><strong><?= $count ?></strong><small><?= $pct ?>%</small></div>
        <?php endforeach; ?></div><?php endif; ?>
      </section>
    </div></main>
    <?php
}

function renderEditVehicle(array $veiculo, array $statuses): void
{
    $id = (int)$veiculo['id'];
    $fotos = buscarFotos($id);
    $error = (string)($_GET['erro'] ?? '');
    $checklistSalvo = (string)($_GET['checklist'] ?? '') === 'salvo';
    ?>
    <main class="app-background page-main single-edit-page"><div class="page-container page-stack">
      <?php cabecalho('Ficha técnica', '', '/', '<a class="page-header-action" href="' . h(urlVeiculo($id) . '/pdf') . '"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M12 12v6m-3-3 3 3 3-3"/></svg><span>Gerar PDF</span></a><span class="page-header-badge">' . h($veiculo['placa']) . '</span>'); ?>
      <?php if ($checklistSalvo): ?><p data-flash role="status" class="single-success-banner">Checklist salvo.</p><?php endif; ?>
      <?php if ($error !== ''): ?><p class="single-error-banner"><?= $error === 'salvar' ? 'Não conseguimos salvar as alterações. Confira os dados e tente novamente.' : h($error) ?></p><?php endif; ?>
      <div class="single-edit-layout">
        <section class="single-form-card"><header><h2 class="page-section-title uppercase">Informações gerais</h2></header><form method="post" action="<?= h(urlVeiculo($id)) ?>" class="single-form">
          <input type="hidden" name="form_action" value="update-vehicle"><input type="hidden" name="veiculo_id" value="<?= $id ?>"><input type="hidden" name="return_to" value="<?= h(urlVeiculo($id)) ?>">
          <div class="single-fields-grid">
            <?php campo('placa', 'Placa', 'placa', $veiculo['placa'], 'text', true); ?>
            <div class="space-y-1"><label for="status" class="page-field-label block ml-1 text-slate-500 uppercase tracking-wide">Status</label><select id="status" name="status_id" required class="w-full border border-slate-200 bg-white shadow-sm p-2.5 rounded-xl font-bold text-slate-700 text-sm"><?php opcoesStatus($statuses, (int)$veiculo['status_id']); ?></select></div>
            <?php campo('modelo', 'Modelo', 'modelo', $veiculo['modelo'], 'text', true); campo('cliente', 'Cliente', 'cliente', $veiculo['cliente'], 'text', true); campo('entrada', 'Entrada', 'data_entrada', (string)$veiculo['data_entrada'], 'date', true); campo('previsao', 'Previsão', 'data_prevista_entrega', (string)($veiculo['data_prevista_entrega'] ?? ''), 'date'); ?>
            <div class="single-field-wide"><a class="single-checklist-button" href="<?= h(urlVeiculo($id) . '/checklist') ?>"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5h6M8.5 12l2 2 5-5"/></svg><span>Abrir checklist</span></a></div>
            <div class="single-field-wide"><label for="observacoes" class="page-field-label block ml-1 text-slate-500 uppercase tracking-wide">Observações técnicas</label><textarea id="observacoes" name="observacoes" rows="3" class="w-full border border-slate-200 bg-white shadow-sm p-3 rounded-xl resize-y text-sm"><?= h($veiculo['observacoes']) ?></textarea></div>
          </div>
          <div class="single-form-actions"><button class="single-primary-button" type="submit">Salvar alterações</button></div>
        </form><form method="post" action="<?= h(urlVeiculo($id)) ?>" class="single-delete-form"><input type="hidden" name="form_action" value="delete-vehicle"><input type="hidden" name="veiculo_id" value="<?= $id ?>"><button class="single-danger-button" type="button" data-delete-vehicle>Excluir veículo</button></form></section>

        <details class="single-photo-panel"><summary>Fotos do veículo <span><?= count($fotos) ?></span></summary><div class="single-photo-panel-content">
          <div data-upload-wrap class="single-upload-wrap"><input id="foto-<?= $id ?>" type="file" accept="image/*" capture="environment" data-photo-input data-vehicle-id="<?= $id ?>"><label for="foto-<?= $id ?>" data-upload-label><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h-4L8 7H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/></svg><span>Adicionar foto</span></label></div>
          <?php desenharFotos($fotos, $id); ?>
        </div></details>
      </div>
      <div class="single-photo-zoom" data-photo-zoom hidden><button type="button" data-close-zoom aria-label="Fechar">×</button><img src="" alt="Foto ampliada"></div>
    </div></main>
    <?php
}

function renderChecklistPage(array $veiculo): void
{
    $id = (int)$veiculo['id'];
    $salvos = buscarChecklist($id);
    ?>
    <main class="app-background page-main"><div class="page-container page-stack">
      <?php cabecalho('Checklist do veículo', $veiculo['placa'] . ' · ' . $veiculo['modelo'], urlVeiculo($id)); ?>
      <form method="post" action="<?= h(urlVeiculo($id) . '/checklist') ?>" class="single-checklist-form"><input type="hidden" name="form_action" value="save-checklist"><input type="hidden" name="veiculo_id" value="<?= $id ?>"><input type="hidden" name="return_to" value="<?= h(urlVeiculo($id) . '/checklist') ?>">
        <?php renderizarChecklist($salvos); ?>
        <button type="submit" class="single-primary-button">Salvar checklist</button>
      </form>
    </div></main>
    <?php
}

function renderPdfPage(array $veiculo): void
{
    $id = (int)$veiculo['id'];
    $fotos = buscarFotos($id);
    $salvos = buscarChecklist($id);
    ?>
    <main class="app-background page-main page-main-pdf"><div class="page-container page-stack">
      <?php cabecalho('Ficha do veículo', '', urlVeiculo($id), '<button class="page-header-action" type="button" onclick="window.print()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-4a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v4a2 2 0 0 1-2 2h-2"/><path d="M7 14h10v7H7z"/></svg><span>Salvar como PDF</span></button>'); ?>
      <article class="single-pdf-page"><header class="single-pdf-title"><div><p>JC Pneus · Ficha do veículo</p><h1><?= h($veiculo['placa']) ?></h1><strong><?= h($veiculo['modelo']) ?></strong></div><span class="single-status-pill"><?= h(normalizarTextoBanco($veiculo['status_nome'])) ?></span></header>
        <section class="single-pdf-section"><h2>Informações do veículo</h2><dl class="single-pdf-info"><div><dt>Cliente</dt><dd><?= h($veiculo['cliente']) ?></dd></div><div><dt>Placa</dt><dd><?= h($veiculo['placa']) ?></dd></div><div><dt>Data de entrada</dt><dd><?= h(formatarData($veiculo['data_entrada'])) ?></dd></div><div><dt>Previsão de entrega</dt><dd><?= h(formatarData($veiculo['data_prevista_entrega'])) ?></dd></div></dl></section>
        <section class="single-pdf-notes"><h2>Observações técnicas</h2><p><?= nl2br(h(trim((string)$veiculo['observacoes']) ?: 'Nenhuma observação registrada.')) ?></p></section>
        <?php if ($fotos): ?><section class="single-pdf-section"><h2>Fotos do veículo</h2><div class="single-pdf-photos"><?php foreach ($fotos as $index => $foto): ?><figure><img src="<?= h($foto['url']) ?>" alt="Foto <?= $index + 1 ?> do veículo"></figure><?php endforeach; ?></div></section><?php endif; ?>
        <section class="single-pdf-section"><h2>Checklist do veículo</h2><?php renderizarChecklist($salvos, true); ?></section>
        <footer class="single-signature"><div><div class="single-signature-heading"><h2>Assinatura / conferência</h2><button type="button" data-clear-signature>Limpar</button></div><p>Assine abaixo usando o mouse ou a tela de toque.</p><canvas width="1200" height="400" data-signature aria-label="Área para assinatura"></canvas><small>A assinatura é opcional.</small></div><time>Emitido em <?= h(date('d/m/Y')) ?></time></footer>
      </article>
    </div></main>
    <?php
}
