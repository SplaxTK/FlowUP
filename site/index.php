<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions/flowup.php';

$continuarSemLogin = ($_GET['continuar_sem_login'] ?? '') === '1';
$userId = flowup_user_id();
if ($userId === null && !$continuarSemLogin) {
    header('Location: login/login.php');
    exit;
}

$cookieLayoutNome = 'flowup_dashboard_layout_' . ($userId ?? 'visitante');

$dadosExistentes = json_decode($_COOKIE[$cookieLayoutNome] ?? '[]', true);
if (!is_array($dadosExistentes)) {
    $dadosExistentes = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_layout'])) {
    $layoutData = json_decode($_POST['layout'] ?? '', true);
    if (is_array($layoutData)) {
        $dadosAtualizados = array_merge($dadosExistentes, $layoutData);

        setcookie($cookieLayoutNome, json_encode($dadosAtualizados), [
            'expires' => time() + (86400 * 365),
            'path' => '/',
            'samesite' => 'Lax'
        ]);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok']);
        exit;
    }
}

$tarefasHoje = flowup_tarefas_hoje($pdo, $userId);
$metasHoje = flowup_metas_hoje($pdo, $userId);

$planejamentoTarefas = [];
$planejamentoConcluidas = [];
if ($userId !== null) {
    flowup_prepare_schema($pdo);
    $stmt = $pdo->prepare(
        'SELECT t.*
         FROM novas_tarefas AS t
         WHERE ' . flowup_user_filter($pdo, 'novas_tarefas', 't') . '
           AND t.status <> \'inativa\'
         ORDER BY FIELD(t.tipo, \'diaria\', \'semanal\', \'mensal\', \'meta\'), t.data_criacao DESC'
    );
    $stmt->execute(['user_id' => $userId]);
    $planejamentoTarefas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $planejamentoConcluidas = flowup_concluidas($pdo, $userId, $planejamentoTarefas);
}

$planejamentoTarefasDiarias = array_filter($planejamentoTarefas, static function ($tarefa) {
    return $tarefa['tipo'] === 'diaria';
});
$planejamentoConcluidasDiarias = 0;
$planejamentoPendentes = [];
foreach ($planejamentoTarefas as $tarefa) {
    $idTarefa = (int) $tarefa['id_tarefas'];
    if ($tarefa['tipo'] === 'diaria' && isset($planejamentoConcluidas[$idTarefa])) {
        $planejamentoConcluidasDiarias++;
    }
    if (!isset($planejamentoConcluidas[$idTarefa])) {
        $planejamentoPendentes[] = $tarefa;
    }
}
$planejamentoTotalDiarias = count($planejamentoTarefasDiarias);
$planejamentoPercentual = $planejamentoTotalDiarias > 0
    ? (int) round(($planejamentoConcluidasDiarias / $planejamentoTotalDiarias) * 100)
    : 0;
$planejamentoDestaques = array_slice($planejamentoPendentes, 0, 3);
$planejamentoTipos = [
    'diaria' => 'Diária',
    'semanal' => 'Semanal',
    'mensal' => 'Mensal',
    'meta' => 'Meta',
];

$planejamentoLista = '';
foreach ($planejamentoDestaques as $tarefa) {
    $descricaoTarefa = htmlspecialchars($tarefa['descricao'], ENT_QUOTES, 'UTF-8');
    $tipoTarefa = $planejamentoTipos[$tarefa['tipo']] ?? 'Tarefa';
    $pontosTarefa = number_format((int) $tarefa['qtd_pon_ganho'], 0, ',', '.');
    $planejamentoLista .= '
        <li class="planning-task-item">
            <div class="planning-task-main">
                <span class="planning-task-name">' . $descricaoTarefa . '</span>
                <span class="planning-task-type">' . $tipoTarefa . '</span>
            </div>
            <span class="planning-task-points">' . $pontosTarefa . ' pts</span>
        </li>';
}

$planejamentoResumo = $planejamentoTotalDiarias > 0
    ? $planejamentoConcluidasDiarias . ' de ' . $planejamentoTotalDiarias . ' tarefas diárias concluídas'
    : 'Nenhuma tarefa diária cadastrada.';
$planejamentoMensagemVazia = $userId === null
    ? 'Entre na sua conta para montar e acompanhar seu planejamento.'
    : (!$planejamentoTarefas
        ? 'Você ainda não tem tarefas na sua rotina.'
        : 'Sua rotina está em dia. Aproveite o restante do dia!');
$planejamentoAcaoVazia = $userId === null
    ? '<a class="planning-card-link" href="login/login.php">Entrar na minha conta</a>'
    : (!$planejamentoTarefas
        ? '<a class="planning-card-link" href="tarefa.php">Criar minha primeira tarefa</a>'
        : '<a class="planning-card-link" href="tarefa.php">Ver todas as tarefas</a>');

$dashboardSemanaInicio = new DateTimeImmutable('monday this week');
$dashboardMesInicio = new DateTimeImmutable('first day of this month');
$dashboardSemanaFim = $dashboardSemanaInicio->modify('+7 days');
$dashboardMesFim = $dashboardMesInicio->modify('first day of next month');
$dashboardDadosInicio = $dashboardSemanaInicio < $dashboardMesInicio
    ? $dashboardSemanaInicio
    : $dashboardMesInicio;
$dashboardDadosFim = $dashboardSemanaFim > $dashboardMesFim
    ? $dashboardSemanaFim
    : $dashboardMesFim;
$dashboardEstatisticas = [
    'concluidas' => [],
    'tipos' => [
        'diaria' => [],
        'semanal' => [],
        'mensal' => [],
        'meta' => [],
    ],
    'ganhos' => [],
    'gastos' => [],
];

if ($userId !== null) {
    $dashboardIntervalo = [
        'inicio' => $dashboardDadosInicio->format('Y-m-d 00:00:00'),
        'fim' => $dashboardDadosFim->format('Y-m-d 00:00:00'),
    ];

    $stmt = $pdo->prepare(
        'SELECT DATE(c.data_conclusao) AS dia, t.tipo, COUNT(*) AS total
         FROM conclusoes_tarefas AS c
         INNER JOIN novas_tarefas AS t ON t.id_tarefas = c.id_tarefas
         WHERE ' . flowup_user_filter($pdo, 'conclusoes_tarefas', 'c') . '
           AND c.data_conclusao >= :inicio
           AND c.data_conclusao < :fim
         GROUP BY DATE(c.data_conclusao), t.tipo'
    );
    $stmt->execute([
        'user_id' => $userId,
        'inicio' => $dashboardIntervalo['inicio'],
        'fim' => $dashboardIntervalo['fim'],
    ]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $registro) {
        $totalConcluidas = (int) $registro['total'];
        $dashboardEstatisticas['concluidas'][$registro['dia']] =
            ($dashboardEstatisticas['concluidas'][$registro['dia']] ?? 0) + $totalConcluidas;
        if (isset($dashboardEstatisticas['tipos'][$registro['tipo']])) {
            $dashboardEstatisticas['tipos'][$registro['tipo']][$registro['dia']] = $totalConcluidas;
        }
    }

    $stmt = $pdo->prepare(
        'SELECT DATE(h.data_alteracao) AS dia,
                SUM(CASE WHEN h.qtd_pontos_novo > h.qtd_pontos_anterior
                    THEN h.qtd_pontos_novo - h.qtd_pontos_anterior ELSE 0 END) AS ganhos,
                SUM(CASE WHEN h.qtd_pontos_novo < h.qtd_pontos_anterior
                    THEN h.qtd_pontos_anterior - h.qtd_pontos_novo ELSE 0 END) AS gastos
         FROM historico_pontos AS h
         INNER JOIN pontos AS p ON p.id_pontos = h.id_pontos
         WHERE ' . flowup_user_filter($pdo, 'pontos', 'p') . '
           AND h.data_alteracao >= :inicio
           AND h.data_alteracao < :fim
         GROUP BY DATE(h.data_alteracao)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'inicio' => $dashboardIntervalo['inicio'],
        'fim' => $dashboardIntervalo['fim'],
    ]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $registro) {
        $dashboardEstatisticas['ganhos'][$registro['dia']] = (int) $registro['ganhos'];
        $dashboardEstatisticas['gastos'][$registro['dia']] = (int) $registro['gastos'];
    }
}

$dashboardEstatisticasJson = htmlspecialchars(
    json_encode($dashboardEstatisticas, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
    ENT_QUOTES,
    'UTF-8'
);
$dashboardStatsConteudo = $userId === null
    ? '<p class="status-chart-message">Entre na sua conta para acompanhar tarefas concluídas e movimentações de pontos.</p><a class="status-chart-link" href="login/login.php">Entrar na minha conta</a>'
    : '
        <div class="status-chart-controls">
            <label class="status-chart-metric">
                <span>Indicador</span>
                <select id="dashboardChartMetric" data-chart-metric>
                    <option value="concluidas">Tarefas concluídas</option>
                    <option value="pontos">Pontos ganhos e gastos</option>
                </select>
            </label>
            <div class="status-chart-period-controls" role="group" aria-label="Período do gráfico">
                <span>Período</span>
                <div>
                    <button type="button" data-chart-period="semana" aria-pressed="true">Semana</button>
                    <button type="button" data-chart-period="mes" aria-pressed="false">Mês</button>
                </div>
            </div>
        </div>
        <div class="status-chart-summary" data-chart-summary aria-live="polite"></div>
        <p class="status-chart-range" data-chart-range-label>Esta semana</p>
        <div class="status-chart-mode-controls" role="group" aria-label="Visualização do gráfico">
            <div>
                <button type="button" data-chart-type="coluna" aria-pressed="true">Coluna</button>
                <button type="button" data-chart-type="pizza" aria-pressed="false">Pizza</button>
            </div>
        </div>
        <div class="status-chart-visual">
            <div class="status-chart-plot">
                <svg class="status-chart-svg" data-chart-svg viewBox="0 0 640 230" role="img" aria-label="Tarefas concluídas por dia nesta semana">
                    <title data-chart-title>Atividade da semana</title>
                </svg>
            </div>
            <div class="status-chart-legend" data-chart-legend></div>
        </div>
        <p class="status-chart-empty" data-chart-empty role="status" hidden>Sem dados para este indicador no período selecionado.</p>';

$calendarioWidgetClass = $userId === null ? 'card' : 'card skeleton';
$calendarioWidgetBusy = $userId === null ? 'false' : 'true';
$calendarioWidgetAttributes = $userId === null
    ? ''
    : ' data-dashboard-calendar data-events-url="api/calendar.php" data-skeleton-async';
$calendarioWidgetConteudo = $userId === null
    ? '<p class="dashboard-agenda-message">Entre na sua conta para consultar seus próximos compromissos.</p>'
    : '<div class="dashboard-agenda-content" data-calendar-content aria-live="polite"><p class="dashboard-agenda-loading" role="status">Carregando sua agenda...</p></div>';
$calendarioWidgetLink = $userId === null
    ? '<a class="dashboard-agenda-link" href="login/login.php">Entrar na minha conta</a>'
    : '<a class="dashboard-agenda-link" href="calendario.php">Ver calendário completo</a>';

$blocos = [
    'resumo' => '
        <article class="hero-card skeleton" data-preferencia-inicio="resumo" data-card-id="resumo" aria-busy="true" data-skeleton-container>
            <div class="hero-copy">
                <p class="small-label">Hoje</p>
                <h2>Organize sua rotina com mais clareza</h2>
            </div>
            <div class="hero-stats">
                <div class="stat-box">' . $tarefasHoje . ' tarefas</div>
                <div class="stat-box">' . $metasHoje . ' metas</div>
            </div>
        </article>',
    'planejamento' => '
        <article class="card large-card skeleton" data-preferencia-inicio="planejamento" data-card-id="planejamento" aria-busy="true" data-skeleton-container>
            <div class="planning-card-heading">
                <div>
                    <div class="card-title">Planejamento</div>
                    <p class="planning-card-description">Um passo de cada vez: acompanhe sua rotina.</p>
                </div>
                <span class="planning-today-label">Hoje</span>
            </div>
            <div class="planning-progress">
                <div class="planning-progress-copy">
                    <span>Progresso diário</span>
                    <strong>' . $planejamentoResumo . '</strong>
                </div>
                <div class="planning-progress-track" role="progressbar" aria-label="Progresso das tarefas diárias" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $planejamentoPercentual . '">
                    <span class="planning-progress-value" style="width: ' . $planejamentoPercentual . '%"></span>
                </div>
            </div>
            ' . ($planejamentoDestaques
                ? '<p class="planning-section-label">Próximos passos</p><ul class="planning-task-list">' . $planejamentoLista . '</ul>'
                    . (count($planejamentoPendentes) > count($planejamentoDestaques)
                        ? '<p class="planning-more-tasks">+' . (count($planejamentoPendentes) - count($planejamentoDestaques)) . ' tarefas pendentes</p>'
                        : '')
                : '<p class="planning-empty">' . $planejamentoMensagemVazia . '</p>')
            . '<div class="planning-card-footer">' . $planejamentoAcaoVazia . '</div>
        </article>',
    'calendario' => '
        <article class="' . $calendarioWidgetClass . '" data-preferencia-inicio="calendario" data-card-id="calendario" aria-busy="' . $calendarioWidgetBusy . '"' . $calendarioWidgetAttributes . '>
            <div class="dashboard-agenda-heading">
                <div>
                    <div class="card-title">Calendário</div>
                    <p class="dashboard-agenda-description">Seus próximos compromissos</p>
                </div>
                <span class="dashboard-agenda-period">7 dias</span>
            </div>
            ' . $calendarioWidgetConteudo . '
            <div class="dashboard-agenda-footer">' . $calendarioWidgetLink . '</div>
        </article>',
    'tarefas' => '
        <article class="card status-chart-card" data-preferencia-inicio="tarefas" data-card-id="tarefas" aria-busy="false"' . ($userId !== null ? ' data-dashboard-stats data-chart-data="' . $dashboardEstatisticasJson . '"' : '') . '>
            <div class="status-chart-heading">
                <div>
                    <div class="card-title">Status e pontos</div>
                    <p class="status-chart-description">Acompanhe sua atividade e seus pontos.</p>
                </div>
            </div>
            ' . $dashboardStatsConteudo . '
        </article>',
    'clima' => '
        <article class="clima_card" data-preferencia-inicio="clima" data-card-id="clima">
            <div id="widget-clima" class="widget-clima">
                Carregando clima...
            </div>
            <script src="./assets/js/clima.js"></script>
        </article>'
];

$ordemCardsGrid  = $dadosExistentes['cards-grid']  ?? ['resumo', 'planejamento', 'calendario'];
$ordemBottomGrid = $dadosExistentes['bottom-grid'] ?? ['tarefas', 'clima'];

if (!in_array('resumo', array_merge($ordemCardsGrid, $ordemBottomGrid), true)) {
    array_unshift($ordemCardsGrid, 'resumo');
}

$faltantes = array_diff(array_keys($blocos), array_merge($ordemCardsGrid, $ordemBottomGrid));
$ordemBottomGrid = array_merge($ordemBottomGrid, $faltantes);

require_once __DIR__ . '/includes/header.php';
?>

<body>
    <div class="app-shell">
        <aside class="sidebar skeleton" id="primarySidebar" aria-busy="true" data-skeleton-container>
            <div class="sidebar-header">
                <div class="logo"><span class="sidebar-logo-text">FlowUp</span></div>
                <button class="sidebar-toggle" id="sidebarToggle" type="button" aria-label="Recolher menu lateral" aria-expanded="true" aria-controls="primarySidebar">
                    <img class="sidebar-toggle-icon sidebar-toggle-icon-expanded" src="assets/img/icons/sidebar-left-icon.png" alt="" aria-hidden="true">
                    <img class="sidebar-toggle-icon sidebar-toggle-icon-collapsed" src="assets/img/icons/sidebar-right-icon.png" alt="" aria-hidden="true">
                </button>
            </div>
            <nav class="side-nav">
                <a class="active" href="index.php"><img src="assets/img/icons/dashboard-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Dashboard</a>
                <a class="nav-link" href="tarefa.php"><img src="assets/img/icons/tasks-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Tarefas</a>
                <a class="nav-link" href="calendario.php"><img src="assets/img/icons/calendar-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Calendário</a>
                <a class="nav-link" href="personalizar.php"><img src="assets/img/icons/customize-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Personalizar</a>
                <a class="nav-link" href="resgatar.php"><img src="assets/img/icons/redeem-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Resgatar</a>
                <a class="nav-link" href="configuracoes.php"><img src="assets/img/icons/settings-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Configurações</a>
            </nav>
        </aside>

        <div class="main-painel">
            <header class="topbar skeleton" aria-busy="true" data-skeleton-container>
                <div>
                    <p class="small-label">Dashboard</p>
                    <h1>Bem-vindo ao FlowUp</h1>
                </div>

                <div class="topbar-actions points-actions" data-preferencia-inicio="pontos">
                <span class="points-badge" aria-label="Pontos acumulados">
                <?php echo number_format($pontosUsuario, 0, ',', '.'); ?> pts
                </span>
                </div>
                <?php require __DIR__ . '/includes/profile_menu.php'; ?>
            </header>

            <button class="edit-dashbord-button" id="editDashboardButton" type="button" aria-label="Editar dashboard" aria-pressed="false" title="Editar dashboard">
                <img class="sidebar-icon" src="assets/img/icons/edit-icon.png" alt="" aria-hidden="true">
            </button>

            <main class="content">
                <section class="cards-grid" id="cardsGrid">
                    <?php foreach ($ordemCardsGrid as $id): ?>
                        <?php if (isset($blocos[$id])) echo $blocos[$id]; ?>
                    <?php endforeach; ?>
                </section>

                <section class="bottom-grid" id="bottomGrid">
                    <?php foreach ($ordemBottomGrid as $id): ?>
                        <?php if (isset($blocos[$id])) echo $blocos[$id]; ?>
                    <?php endforeach; ?>
                </section>
            </main>
        </div>
    </div>
    <link rel="stylesheet" href="./assets/css/clima.css">
    <script src="assets/js/dashboard.js?v=<?php echo filemtime(__DIR__ . '/assets/js/dashboard.js'); ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
