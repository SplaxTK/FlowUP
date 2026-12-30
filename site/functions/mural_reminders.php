<?php
declare(strict_types=1);

require_once __DIR__ . '/push_notifications.php';

function flowup_mural_timezone(): DateTimeZone
{
    $timezoneName = trim((string) (getenv('APP_TIMEZONE') ?: 'America/Sao_Paulo'));
    try {
        return new DateTimeZone($timezoneName);
    } catch (Throwable $error) {
        error_log('Invalid APP_TIMEZONE configuration for mural reminders; using America/Sao_Paulo.');
        return new DateTimeZone('America/Sao_Paulo');
    }
}

function flowup_mural_prepare_reminders_schema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS mural_lembretes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_nota INT(11) NOT NULL,
            user_id INT(10) UNSIGNED NOT NULL,
            modo ENUM(\'hourly\', \'before\', \'fixed\', \'none\') NOT NULL,
            horario_em DATETIME NULL,
            antecedencia_minutos SMALLINT UNSIGNED NULL,
            fim_modo ENUM(\'date\', \'disabled\') NULL,
            fim_em DATETIME NULL,
            proxima_notificacao DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_mural_lembretes_nota (id_nota),
            KEY idx_mural_lembretes_proxima (proxima_notificacao),
            CONSTRAINT fk_mural_lembretes_nota FOREIGN KEY (id_nota) REFERENCES notas (id_nota) ON DELETE CASCADE,
            CONSTRAINT fk_mural_lembretes_user FOREIGN KEY (user_id) REFERENCES usuarios (id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function flowup_mural_parse_datetime($value, string $field): ?DateTimeImmutable
{
    if (!is_string($value) || $value === '') {
        throw new InvalidArgumentException('Informe uma data e hora válidas para ' . $field . '.');
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, flowup_mural_timezone());
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d\TH:i') !== $value) {
        throw new InvalidArgumentException('Informe uma data e hora válidas para ' . $field . '.');
    }

    return $date;
}

function flowup_mural_validate_reminder($value): array
{
    if (!is_array($value)) {
        throw new InvalidArgumentException('As configurações do horário são inválidas.');
    }

    $enabled = $value['enabled'] ?? false;
    if (!is_bool($enabled)) {
        throw new InvalidArgumentException('O estado do horário é inválido.');
    }
    if (!$enabled) {
        return ['enabled' => false, 'mode' => 'none'];
    }

    $mode = $value['mode'] ?? '';
    if (!in_array($mode, ['hourly', 'before', 'fixed', 'none'], true)) {
        throw new InvalidArgumentException('Escolha uma forma válida de aviso.');
    }
    if ($mode === 'none') {
        return [
            'enabled' => true,
            'mode' => 'none',
            'scheduledAt' => null,
            'beforeMinutes' => null,
            'endMode' => null,
            'endsAt' => null,
        ];
    }

    $scheduledAt = flowup_mural_parse_datetime($value['scheduledAt'] ?? null, 'data e hora');
    $reminder = [
        'enabled' => true,
        'mode' => $mode,
        'scheduledAt' => $scheduledAt->format('Y-m-d H:i:s'),
        'beforeMinutes' => null,
        'endMode' => null,
        'endsAt' => null,
    ];

    if ($mode === 'before') {
        $beforeMinutes = filter_var($value['beforeMinutes'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($beforeMinutes, [15, 30, 60, 1440], true)) {
            throw new InvalidArgumentException('Escolha um intervalo de aviso válido.');
        }
        $reminder['beforeMinutes'] = $beforeMinutes;
    } elseif ($mode === 'hourly') {
        $endMode = $value['endMode'] ?? '';
        if (!in_array($endMode, ['date', 'disabled'], true)) {
            throw new InvalidArgumentException('Escolha quando os avisos repetidos devem parar.');
        }
        $reminder['endMode'] = $endMode;
        if ($endMode === 'date') {
            $endsAt = flowup_mural_parse_datetime($value['endsAt'] ?? null, 'data final');
            if ($endsAt <= $scheduledAt) {
                throw new InvalidArgumentException('A data final deve ser posterior ao início dos avisos.');
            }
            $reminder['endsAt'] = $endsAt->format('Y-m-d H:i:s');
        }
    }

    return $reminder;
}

function flowup_mural_save_reminder(PDO $pdo, int $userId, int $noteId, array $reminder): void
{
    if (!$reminder['enabled']) {
        $stmt = $pdo->prepare('DELETE FROM mural_lembretes WHERE id_nota = :id_nota AND user_id = :user_id');
        $stmt->execute(['id_nota' => $noteId, 'user_id' => $userId]);
        return;
    }

    $mode = $reminder['mode'];
    $scheduledAt = $reminder['scheduledAt'] ?? null;
    $nextNotification = $scheduledAt;
    if ($mode === 'before') {
        $scheduled = new DateTimeImmutable($scheduledAt, flowup_mural_timezone());
        $nextNotification = $scheduled->modify('-' . (int) $reminder['beforeMinutes'] . ' minutes')->format('Y-m-d H:i:s');
    } elseif ($mode === 'none') {
        $scheduledAt = null;
        $nextNotification = null;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO mural_lembretes
            (id_nota, user_id, modo, horario_em, antecedencia_minutos, fim_modo, fim_em, proxima_notificacao)
         VALUES
            (:id_nota, :user_id, :modo, :horario_em, :antecedencia_minutos, :fim_modo, :fim_em, :proxima_notificacao)
         ON DUPLICATE KEY UPDATE
            user_id = VALUES(user_id),
            modo = VALUES(modo),
            horario_em = VALUES(horario_em),
            antecedencia_minutos = VALUES(antecedencia_minutos),
            fim_modo = VALUES(fim_modo),
            fim_em = VALUES(fim_em),
            proxima_notificacao = VALUES(proxima_notificacao)'
    );
    $stmt->execute([
        'id_nota' => $noteId,
        'user_id' => $userId,
        'modo' => $mode,
        'horario_em' => $scheduledAt,
        'antecedencia_minutos' => $reminder['beforeMinutes'],
        'fim_modo' => $reminder['endMode'],
        'fim_em' => $reminder['endsAt'],
        'proxima_notificacao' => $nextNotification,
    ]);
}

function flowup_mural_reminder_payload(?array $row): array
{
    if (!$row) {
        return ['enabled' => false, 'mode' => 'none'];
    }

    return [
        'enabled' => true,
        'mode' => $row['modo'],
        'scheduledAt' => $row['horario_em'] ? str_replace(' ', 'T', substr($row['horario_em'], 0, 16)) : '',
        'beforeMinutes' => $row['antecedencia_minutos'] === null ? '' : (int) $row['antecedencia_minutos'],
        'endMode' => $row['fim_modo'] ?? 'disabled',
        'endsAt' => $row['fim_em'] ? str_replace(' ', 'T', substr($row['fim_em'], 0, 16)) : '',
    ];
}

function flowup_mural_get_reminder(PDO $pdo, int $noteId, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT modo, horario_em, antecedencia_minutos, fim_modo, fim_em
         FROM mural_lembretes
         WHERE id_nota = :id_nota AND user_id = :user_id'
    );
    $stmt->execute(['id_nota' => $noteId, 'user_id' => $userId]);

    return flowup_mural_reminder_payload($stmt->fetch(PDO::FETCH_ASSOC) ?: null);
}

function flowup_mural_process_due_reminders(PDO $pdo): int
{
    flowup_mural_prepare_reminders_schema($pdo);
    flowup_push_prepare_schema($pdo);
    $timezone = flowup_mural_timezone();
    $now = new DateTimeImmutable('now', $timezone);
    $nowValue = $now->format('Y-m-d H:i:s');
    $pushNotifications = [];

    $pdo->beginTransaction();
    try {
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
            $title = mb_substr('Lembrete: ' . $reminder['titulo'], 0, 150, 'UTF-8');
            $message = 'Seu aviso do mural chegou.';
            $insert->execute([
                'user_id' => $reminder['user_id'],
                'titulo' => $title,
                'mensagem' => $message,
            ]);
            $pushNotifications[] = [
                'user_id' => (int) $reminder['user_id'],
                'title' => $title,
                'message' => $message,
            ];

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
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    foreach ($pushNotifications as $notification) {
        try {
            flowup_push_send_to_user(
                $pdo,
                $notification['user_id'],
                $notification['title'],
                $notification['message']
            );
        } catch (Throwable $error) {
            error_log('Failed to send push for a mural reminder: ' . $error->getMessage());
        }
    }

    return count($pushNotifications);
}
