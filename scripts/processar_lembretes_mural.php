<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../site/config/config.php';
require_once __DIR__ . '/../site/functions/mural_reminders.php';

flowup_mural_prepare_reminders_schema($pdo);
$timezone = flowup_mural_timezone();
$now = new DateTimeImmutable('now', $timezone);
$nowValue = $now->format('Y-m-d H:i:s');
$processed = 0;

try {
    $pdo->beginTransaction();
    $due = $pdo->prepare(
        'SELECT r.id, r.user_id, r.modo, r.proxima_notificacao, r.fim_em, n.titulo
         FROM mural_lembretes AS r
         INNER JOIN notas AS n ON n.id_nota = r.id_nota AND n.user_id = r.user_id
         WHERE r.proxima_notificacao IS NOT NULL
           AND r.proxima_notificacao <= :now
           AND (r.modo <> \'hourly\' OR r.fim_em IS NULL OR r.fim_em >= :now_end)
           AND (r.modo <> \'hourly\' OR r.fim_em IS NULL OR r.proxima_notificacao <= r.fim_em)
         ORDER BY r.proxima_notificacao, r.id
         LIMIT 100
         FOR UPDATE'
    );
    $due->execute(['now' => $nowValue, 'now_end' => $nowValue]);
    $reminders = $due->fetchAll(PDO::FETCH_ASSOC);
    $insert = $pdo->prepare(
        'INSERT INTO notificacoes (user_id, titulo, mensagem)
         VALUES (:user_id, :titulo, :mensagem)'
    );
    $update = $pdo->prepare(
        'UPDATE mural_lembretes
         SET proxima_notificacao = :proxima_notificacao
         WHERE id = :id'
    );

    foreach ($reminders as $reminder) {
        $insert->execute([
            'user_id' => $reminder['user_id'],
            'titulo' => mb_substr('Lembrete: ' . $reminder['titulo'], 0, 150, 'UTF-8'),
            'mensagem' => 'Seu aviso do mural chegou.',
        ]);

        $nextNotification = null;
        if ($reminder['modo'] === 'hourly') {
            $previous = new DateTimeImmutable($reminder['proxima_notificacao'], $timezone);
            $hoursToAdvance = intdiv(max(0, $now->getTimestamp() - $previous->getTimestamp()), 3600) + 1;
            $next = $previous->setTimestamp($previous->getTimestamp() + ($hoursToAdvance * 3600));
            if ($reminder['fim_em'] === null || $next <= new DateTimeImmutable($reminder['fim_em'], $timezone)) {
                $nextNotification = $next->format('Y-m-d H:i:s');
            }
        }

        $update->execute([
            'proxima_notificacao' => $nextNotification,
            'id' => $reminder['id'],
        ]);
        $processed++;
    }

    $pdo->commit();
    fwrite(STDOUT, 'Processed ' . $processed . " mural reminder(s).\n");
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Failed to process mural reminders: ' . $error->getMessage());
    fwrite(STDERR, "Could not process mural reminders.\n");
    exit(1);
}
