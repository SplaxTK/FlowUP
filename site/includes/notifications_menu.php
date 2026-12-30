<div
    class="notifications-container"
    data-notifications
    data-notifications-user="<?php echo htmlspecialchars((string) (flowup_user_id() ?? 'visitante'), ENT_QUOTES, 'UTF-8'); ?>"
    <?php if (flowup_user_id() !== null): ?>
        data-notifications-endpoint="<?php echo htmlspecialchars($siteUrl . '/api/notificacoes.php', ENT_QUOTES, 'UTF-8'); ?>"
    <?php endif; ?>
>
    <button class="topbar-actions notifications-actions" type="button" aria-label="Notificações" aria-expanded="false" aria-controls="notificationsPanel" data-notifications-button>
        <img class="notifications-icon" src="assets/img/icons/bell-notfi-icon.png" alt="" aria-hidden="true">
        <span class="notifications-badge" data-notifications-badge hidden></span>
    </button>
    <section class="notifications-panel" id="notificationsPanel" aria-label="Notificações recentes" hidden>
        <div class="notifications-panel-header">
            <h2>Notificações</h2>
            <?php if (flowup_user_id() !== null): ?>
                <button
                    class="notifications-clear-button"
                    type="button"
                    aria-label="Limpar notificações"
                    data-notifications-clear
                    data-endpoint="<?php echo htmlspecialchars($siteUrl . '/includes/limpar_notificacoes.php', ENT_QUOTES, 'UTF-8'); ?>"
                >Limpar notificações</button>
            <?php endif; ?>
        </div>
        <div class="notifications-list">
            <?php foreach ($notificacoes as $notificacao): ?>
                <article class="notification-item<?php echo $notificacao['dt_leitura'] === null ? ' notification-unread' : ''; ?>" data-notification-id="<?php echo (int) $notificacao['id_notificacao']; ?>">
                    <h3><?php echo htmlspecialchars($notificacao['titulo'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <p><?php echo htmlspecialchars($notificacao['mensagem'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <time datetime="<?php echo date('Y-m-d\TH:i:s', strtotime($notificacao['dt_criacao'])); ?>">
                        <?php echo date('d/m/Y H:i', strtotime($notificacao['dt_criacao'])); ?>
                    </time>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="notifications-empty"<?php echo $notificacoes ? ' hidden' : ''; ?>>Você não tem notificações.</p>
    </section>
</div>