<?php
$pageTitle = 'Mural - FlowUp';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/helpers/auth_middleware.php';
require_once __DIR__ . '/functions/flowup.php';

$userId = flowup_user_id();
if ($userId === null) {
    header('Location: login/login.php');
    exit;
}

if (empty($_SESSION['mural_csrf'])) {
    $_SESSION['mural_csrf'] = bin2hex(random_bytes(32));
}
$muralCsrf = $_SESSION['mural_csrf'];

$notasStmt = $pdo->prepare(
    'SELECT id_nota, titulo, descricao, data_criacao
     FROM notas
     WHERE user_id = :user_id
     ORDER BY data_criacao DESC, id_nota DESC'
);
$notasStmt->execute(['user_id' => $userId]);
$notas = $notasStmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/css/mural.css">
<script src="assets/js/mural.js" defer></script>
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
                <a class="nav-link" href="index.php"><img src="assets/img/icons/dashboard-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Dashboard</a>
                <a class="nav-link" href="tarefa.php"><img src="assets/img/icons/tasks-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Tarefas</a>
                <a class="active" href="mural.php"><img src="assets/img/icons/mural-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Mural</a>
                <a class="nav-link" href="calendario.php"><img src="assets/img/icons/calendar-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Calendário</a>
                <a class="nav-link" href="personalizar.php"><img src="assets/img/icons/customize-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Personalizar</a>
                <a class="nav-link" href="resgatar.php"><img src="assets/img/icons/redeem-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Resgatar</a>
                <a class="nav-link" href="configuracoes.php"><img src="assets/img/icons/settings-icon.png" alt="" aria-hidden="true" class="sidebar-icon">Configurações</a>
            </nav>
        </aside>

        <div class="main-painel">
            <header class="topbar skeleton" aria-busy="true" data-skeleton-container>
                <div>
                    <p class="small-label">Mural</p>
                    <h1>Meus lembretes</h1>
                </div>
                <div class="topbar-actions points-actions" data-preferencia-inicio="pontos">
                    <span class="points-badge" aria-label="Pontos acumulados">
                        <?php echo number_format($pontosUsuario, 0, ',', '.'); ?> pts
                    </span>
                </div>
                <?php require __DIR__ . '/includes/profile_menu.php'; ?>
            </header>
            <main class="content">
                <div class="mural-actions">
                    <button class="btn btn-primary add-note-button" type="button" id="add-note-button" aria-label="Adicionar anotação" aria-haspopup="dialog" aria-controls="add-note-modal">
                        <img src="assets/img/icons/plus-icon.png" alt="" aria-hidden="true" class="add-task-icon">
                    </button>
                </div>
                <section class="mural-card" id="mural-card" aria-label="Quadro de anotações">
                    <?php if (!$notas): ?>
                        <p class="mural-empty-message" id="mural-empty-message">Seu quadro ainda está vazio. Adicione uma anotação.</p>
                    <?php else: ?>
                        <?php foreach ($notas as $nota): ?>
                            <article class="mural-note">
                                <h2><?php echo htmlspecialchars($nota['titulo'], ENT_QUOTES, 'UTF-8'); ?></h2>
                                <p><?php echo nl2br(htmlspecialchars($nota['descricao'], ENT_QUOTES, 'UTF-8')); ?></p>
                                <time datetime="<?php echo htmlspecialchars($nota['data_criacao'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($nota['data_criacao'])), ENT_QUOTES, 'UTF-8'); ?></time>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            </main>
    </div>
</div>
    <div class="logout-modal mural-note-modal" id="add-note-modal" role="dialog" aria-modal="true" aria-labelledby="add-note-title" hidden>
        <div class="logout-modal-backdrop" data-close-note-modal></div>
        <section class="logout-modal-card">
            <button class="logout-modal-close" type="button" aria-label="Fechar" data-close-note-modal>&times;</button>
            <p class="small-label">MURAL</p>
            <h2 id="add-note-title">Nova anotação</h2>
            <form id="add-note-form" data-endpoint="api/notas.php" data-csrf="<?php echo htmlspecialchars($muralCsrf, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="mural-note-field">
                    <label for="note-title">Título</label>
                    <input id="note-title" name="titulo" type="text" maxlength="150" required autocomplete="off">
                </div>
                <div class="mural-note-field">
                    <label for="note-description">Anotação</label>
                    <textarea id="note-description" name="descricao" rows="5" maxlength="5000" required></textarea>
                </div>
                <p class="mural-note-error" id="note-error" role="alert" hidden></p>
                <div class="logout-modal-actions">
                    <button class="btn-secundario" type="button" data-close-note-modal>Cancelar</button>
                    <button class="btn btn-primary" type="submit" id="save-note-button">Salvar anotação</button>
                </div>
            </form>
        </section>
    </div>
    <?php require_once __DIR__ . '/includes/footer.php'; ?>
