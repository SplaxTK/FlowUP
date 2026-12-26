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
            <div class="card-title">Planejamento</div>
        </article>',
    'calendario' => '
        <article class="card skeleton" data-preferencia-inicio="calendario" data-card-id="calendario" aria-busy="true" data-skeleton-container>
            <div class="card-title">Calendário</div>
        </article>',
    'tarefas' => '
        <article class="card skeleton" data-preferencia-inicio="tarefas" data-card-id="tarefas" aria-busy="true" data-skeleton-container>
            <div class="card-title">Lista de tarefas</div>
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
                <a class="nav-link" href="mural.php"><img src="assets/img/icons/mural-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Mural</a>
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
