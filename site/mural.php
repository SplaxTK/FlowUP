<?php
$pageTitle = 'Mural - FlowUp';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/helpers/auth_middleware.php';
require_once __DIR__ . '/functions/flowup.php';
require_once __DIR__ . '/functions/mural_reminders.php';
require_once __DIR__ . '/functions/mural_colors.php';

$userId = flowup_user_id();
if ($userId === null) {
    header('Location: login/login.php');
    exit;
}

if (empty($_SESSION['mural_csrf'])) {
    $_SESSION['mural_csrf'] = bin2hex(random_bytes(32));
}
$muralCsrf = $_SESSION['mural_csrf'];

flowup_mural_prepare_reminders_schema($pdo);
flowup_mural_prepare_note_colors_schema($pdo);
$notasStmt = $pdo->prepare(
    'SELECT n.id_nota, n.titulo, n.descricao, n.data_criacao,
            c.cor AS cor_nota,
            r.modo AS lembrete_modo, r.horario_em AS lembrete_horario_em,
            r.antecedencia_minutos AS lembrete_antecedencia_minutos,
            r.fim_modo AS lembrete_fim_modo, r.fim_em AS lembrete_fim_em
     FROM notas AS n
     LEFT JOIN mural_cores AS c ON c.id_nota = n.id_nota AND c.user_id = n.user_id
     LEFT JOIN mural_lembretes AS r ON r.id_nota = n.id_nota AND r.user_id = n.user_id
     WHERE n.user_id = :user_id
     ORDER BY n.data_criacao DESC, n.id_nota DESC'
);
$notasStmt->execute(['user_id' => $userId]);
$notas = $notasStmt->fetchAll(PDO::FETCH_ASSOC);
$notas = array_map(static function (array $nota): array {
    $nota['lembrete'] = flowup_mural_reminder_payload(
        $nota['lembrete_modo'] === null
            ? null
            : [
                'modo' => $nota['lembrete_modo'],
                'horario_em' => $nota['lembrete_horario_em'],
                'antecedencia_minutos' => $nota['lembrete_antecedencia_minutos'],
                'fim_modo' => $nota['lembrete_fim_modo'],
                'fim_em' => $nota['lembrete_fim_em'],
            ]
    );
    $nota['cor'] = $nota['cor_nota'] ?? flowup_mural_default_note_color();
    return $nota;
}, $notas);
$muralNoteColors = flowup_mural_note_colors();

require_once __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/css/mural.css?v=<?php echo filemtime(__DIR__ . '/assets/css/mural.css'); ?>">
<script src="assets/js/mural.js?v=<?php echo filemtime(__DIR__ . '/assets/js/mural.js'); ?>" defer></script>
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
                    <h1>Mural de anotações</h1>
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
                    <h1>Meu quadro de anotações</h1>
                    <button class="btn btn-primary add-note-button" type="button" id="add-note-button" aria-label="Adicionar anotação" aria-haspopup="dialog" aria-controls="add-note-modal">
                        <img src="assets/img/icons/plus-icon.png" alt="" aria-hidden="true" class="add-task-icon">
                    </button>
                </div>
                <section class="mural-card" id="mural-card" aria-label="Quadro de anotações">
                    <?php if (!$notas): ?>
                        <p class="mural-empty-message" id="mural-empty-message">Seu quadro ainda está vazio. Adicione uma anotação.</p>
                    <?php else: ?>
                        <?php foreach ($notas as $nota): ?>
                            <?php
                            $lembreteAtivo = $nota['lembrete']['enabled'] && $nota['lembrete']['mode'] !== 'none';
                            $dataAgendada = $lembreteAtivo
                                ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $nota['lembrete']['scheduledAt'], flowup_mural_timezone())
                                : false;
                            ?>
                            <article class="mural-note" data-note-id="<?php echo (int) $nota['id_nota']; ?>" data-note-color="<?php echo htmlspecialchars($nota['cor'], ENT_QUOTES, 'UTF-8'); ?>" data-note-reminder="<?php echo htmlspecialchars(json_encode($nota['lembrete'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>" style="--mural-note-color: <?php echo htmlspecialchars($nota['cor'], ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="mural-note-actions">
                                    <button class="mural-note-action" type="button" data-note-action="edit" aria-label="Editar anotação">
                                        <img src="assets/img/icons/edit-icon.png" alt="" aria-hidden="true">
                                    </button>
                                    <button class="mural-note-action" type="button" data-note-action="delete" aria-label="Excluir anotação">
                                        <img src="assets/img/icons/trash-icon.png" alt="" aria-hidden="true">
                                    </button>
                                </div>
                                <h2><?php echo htmlspecialchars($nota['titulo'], ENT_QUOTES, 'UTF-8'); ?></h2>
                                <p><?php echo nl2br(htmlspecialchars($nota['descricao'], ENT_QUOTES, 'UTF-8')); ?></p>
                                <div class="mural-note-reminder">
                                    <?php if ($lembreteAtivo && $dataAgendada): ?>
                                        <time datetime="<?php echo htmlspecialchars($nota['lembrete']['scheduledAt'], ENT_QUOTES, 'UTF-8'); ?>">Agendado em: <?php echo htmlspecialchars($dataAgendada->format('d/m/Y') . ' às ' . $dataAgendada->format('H:i'), ENT_QUOTES, 'UTF-8'); ?></time>
                                    <?php endif; ?>
                                    <span class="mural-note-reminder-status <?php echo $lembreteAtivo ? 'has-reminder' : 'no-reminder'; ?>" aria-label="<?php echo $lembreteAtivo ? 'Aviso ativo' : 'Sem aviso'; ?>" title="<?php echo $lembreteAtivo ? 'Aviso ativo' : 'Sem aviso'; ?>">
                                        <img src="assets/img/icons/bell-notfi-icon.png" alt="" aria-hidden="true">
                                    </span>
                                </div>
                                <time datetime="<?php echo htmlspecialchars($nota['data_criacao'], ENT_QUOTES, 'UTF-8'); ?>">Criado em: <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($nota['data_criacao'])), ENT_QUOTES, 'UTF-8'); ?></time>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
                <div class="mural-notification-settings">
                    <button
                        class="mural-push-toggle"
                        id="mural-push-toggle"
                        type="button"
                        aria-label="Ativar notificações"
                        aria-pressed="false"
                        data-endpoint="<?php echo htmlspecialchars($siteUrl . '/api/push.php', ENT_QUOTES, 'UTF-8'); ?>"
                        data-csrf="<?php echo htmlspecialchars($muralCsrf, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                        <img src="assets/img/icons/bell-notfi-icon.png" alt="" aria-hidden="true">
                    </button>
                    <p id="mural-push-status" role="status" aria-live="polite">Notificações desligadas</p>
                </div>
            </main>
    </div>
</div>
    <div class="logout-modal mural-note-modal" id="add-note-modal" role="dialog" aria-modal="true" aria-labelledby="add-note-title" hidden>
        <div class="logout-modal-backdrop" data-close-note-modal></div>
        <section class="logout-modal-card">
            <button class="logout-modal-close" type="button" aria-label="Fechar" data-close-note-modal>&times;</button>
            <p class="small-label">MURAL</p>
            <div class="mural-note-heading-row">
                <h2 id="add-note-title">Nova anotação</h2>
                <div
                    class="mural-note-color-picker"
                    id="note-color-picker"
                    data-colors="<?php echo htmlspecialchars(json_encode($muralNoteColors, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>"
                >
                    <input id="note-color" name="cor" type="hidden" value="<?php echo htmlspecialchars(flowup_mural_default_note_color(), ENT_QUOTES, 'UTF-8'); ?>">
                    <button
                        class="mural-note-color-trigger"
                        id="note-color-trigger"
                        type="button"
                        aria-label="Escolher cor da nota"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-controls="note-color-palette"
                        style="--note-color: <?php echo htmlspecialchars(flowup_mural_default_note_color(), ENT_QUOTES, 'UTF-8'); ?>"
                    ></button>
                    <div class="mural-note-color-palette" id="note-color-palette" role="group" aria-label="Cores da nota" hidden></div>
                </div>
            </div>
            <form id="add-note-form" data-endpoint="api/notas.php" data-csrf="<?php echo htmlspecialchars($muralCsrf, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="mural-note-field">
                    <label for="note-title">Título</label>
                    <input id="note-title" name="titulo" type="text" maxlength="150" required autocomplete="off">
                </div>
                <div class="mural-note-field">
                    <label for="note-description">Anotação</label>
                    <textarea id="note-description" name="descricao" rows="5" maxlength="5000" required></textarea>
                </div>
                <div class="mural-reminder-toggle">
                    <span class="mural-reminder-label">Horário</span>
                    <label class="mural-switch">
                        <input id="note-reminder-enabled" type="checkbox" role="switch" aria-label="Horário" aria-controls="note-reminder-options">
                        <span class="mural-switch-track" aria-hidden="true"><span></span></span>
                    </label>
                    <span class="mural-switch-status" id="note-reminder-status">OFF</span>
                </div>
                <div class="mural-reminder-options" id="note-reminder-options" hidden>
                    <div class="mural-note-field">
                        <label for="note-reminder-mode">Avisar</label>
                        <select id="note-reminder-mode">
                            <option value="hourly">Hora em hora</option>
                            <option value="before">Um tempo antes</option>
                            <option value="fixed">Horário fixo</option>
                            <option value="none">Não avisar</option>
                        </select>
                    </div>
                    <div class="mural-note-field" id="note-reminder-schedule-field">
                        <label for="note-reminder-at">Data e hora</label>
                        <input id="note-reminder-at" type="datetime-local">
                    </div>
                    <div class="mural-note-field" id="note-reminder-before-field" hidden>
                        <label for="note-reminder-before">Antecedência</label>
                        <select id="note-reminder-before">
                            <option value="15">15 minutos antes</option>
                            <option value="30">30 minutos antes</option>
                            <option value="60">1 hora antes</option>
                            <option value="1440">1 dia antes</option>
                        </select>
                    </div>
                    <div class="mural-note-field" id="note-reminder-end-field" hidden>
                        <label for="note-reminder-end-mode">Repetir até</label>
                        <select id="note-reminder-end-mode">
                            <option value="date">Uma data e hora</option>
                            <option value="disabled">Eu desativar o aviso</option>
                        </select>
                    </div>
                    <div class="mural-note-field" id="note-reminder-end-date-field" hidden>
                        <label for="note-reminder-end-at">Data e hora final</label>
                        <input id="note-reminder-end-at" type="datetime-local">
                    </div>
                </div>
                <p class="mural-note-error" id="note-error" role="alert" hidden></p>
                <div class="logout-modal-actions">
                    <button class="btn-secundario" type="button" data-close-note-modal>Cancelar</button>
                    <button class="btn btn-primary" type="submit" id="save-note-button">Salvar anotação</button>
                </div>
            </form>
        </section>
    </div>
    <div class="logout-modal task-confirm-modal mural-confirm-modal" id="mural-confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="mural-confirm-title" aria-describedby="mural-confirm-message" hidden>
        <div class="logout-modal-backdrop"></div>
        <div class="logout-modal-card">
            <h2 id="mural-confirm-title">Excluir anotação?</h2>
            <p id="mural-confirm-message">A anotação será removida permanentemente. Deseja continuar?</p>
            <div class="logout-modal-actions">
                <button class="btn-secundario" type="button" id="mural-confirm-cancel">Cancelar</button>
                <button class="task-confirm-accept task-confirm-danger" type="button" id="mural-confirm-accept">Excluir anotação</button>
            </div>
        </div>
    </div>
    <div class="logout-modal unsaved-preferences-modal mural-unsaved-modal" id="mural-unsaved-modal" role="alertdialog" aria-modal="true" aria-labelledby="mural-unsaved-title" aria-describedby="mural-unsaved-message" hidden>
        <div class="logout-modal-backdrop"></div>
        <div class="logout-modal-card">
            <h2 id="mural-unsaved-title">Sair sem salvar?</h2>
            <p id="mural-unsaved-message">As alterações da anotação não foram salvas. Deseja sair mesmo assim?</p>
            <div class="logout-modal-actions">
                <button class="btn-secundario" type="button" id="mural-stay-editing">Continuar editando</button>
                <button class="btn-sair" type="button" id="mural-leave-unsaved">Sair sem salvar</button>
            </div>
        </div>
    </div>
    <?php require_once __DIR__ . '/includes/footer.php'; ?>
