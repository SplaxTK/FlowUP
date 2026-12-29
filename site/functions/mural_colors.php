<?php
declare(strict_types=1);

function flowup_mural_note_colors(): array
{
    return [
        '#FFF3B0', '#FFE0B2', '#FFD6A5', '#FBC4AB', '#FFADAD',
        '#FFC8DD', '#E7C6FF', '#CDB4DB', '#BDE0FE', '#A2D2FF',
        '#B9FBC0', '#98F5E1', '#D8F3DC', '#F1FA8C', '#E9EDC9',
        '#FAEDCD', '#F2E8CF', '#DDE5B6', '#D0F4DE', '#EAE4E9',
    ];
}

function flowup_mural_default_note_color(): string
{
    return flowup_mural_note_colors()[0];
}

function flowup_mural_prepare_note_colors_schema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS mural_cores (
            id_nota INT(11) NOT NULL,
            user_id INT(10) UNSIGNED NOT NULL,
            cor CHAR(7) NOT NULL DEFAULT \'#FFF3B0\',
            PRIMARY KEY (id_nota),
            KEY idx_mural_cores_user (user_id),
            CONSTRAINT fk_mural_cores_nota FOREIGN KEY (id_nota) REFERENCES notas (id_nota) ON DELETE CASCADE,
            CONSTRAINT fk_mural_cores_user FOREIGN KEY (user_id) REFERENCES usuarios (id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function flowup_mural_validate_note_color($value): string
{
    if (!is_string($value)) {
        throw new InvalidArgumentException('Escolha uma cor válida para a anotação.');
    }

    $color = strtoupper($value);
    if (!in_array($color, flowup_mural_note_colors(), true)) {
        throw new InvalidArgumentException('Escolha uma cor válida para a anotação.');
    }

    return $color;
}

function flowup_mural_save_note_color(PDO $pdo, int $userId, int $noteId, string $color): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO mural_cores (id_nota, user_id, cor)
         VALUES (:id_nota, :user_id, :cor)
         ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), cor = VALUES(cor)'
    );
    $stmt->execute([
        'id_nota' => $noteId,
        'user_id' => $userId,
        'cor' => $color,
    ]);
}

function flowup_mural_get_note_color(PDO $pdo, int $userId, int $noteId): string
{
    $stmt = $pdo->prepare(
        'SELECT cor
         FROM mural_cores
         WHERE id_nota = :id_nota AND user_id = :user_id'
    );
    $stmt->execute(['id_nota' => $noteId, 'user_id' => $userId]);
    $color = $stmt->fetchColumn();

    return $color === false ? flowup_mural_default_note_color() : (string) $color;
}
