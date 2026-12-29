<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function notas_reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

define('FLOWUP_JSON_API_REQUEST', true);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../site/functions/flowup.php';
require_once __DIR__ . '/../site/functions/mural_reminders.php';
require_once __DIR__ . '/../site/functions/mural_colors.php';

$userId = flowup_user_id();
if ($userId === null) {
    notas_reply(['error' => 'Sua sessão expirou. Entre novamente.'], 401);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    notas_reply(['error' => 'Método não permitido.'], 405);
}

$csrfEsperado = $_SESSION['mural_csrf'] ?? '';
$csrfRecebido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($csrfEsperado) || $csrfEsperado === '' || !is_string($csrfRecebido) || !hash_equals($csrfEsperado, $csrfRecebido)) {
    notas_reply(['error' => 'Token de segurança inválido. Atualize a página e tente novamente.'], 403);
}

flowup_mural_prepare_reminders_schema($pdo);
flowup_mural_prepare_note_colors_schema($pdo);

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    notas_reply(['error' => 'Os dados da anotação são inválidos.'], 400);
}

$acao = is_string($payload['action'] ?? null) ? $payload['action'] : 'create';
if (!in_array($acao, ['create', 'update', 'delete'], true)) {
    notas_reply(['error' => 'Ação não encontrada.'], 404);
}

$idNota = filter_var($payload['id_nota'] ?? null, FILTER_VALIDATE_INT);
if ($acao !== 'create' && (!$idNota || $idNota < 1)) {
    notas_reply(['error' => 'Anotação inválida.'], 422);
}

if ($acao === 'delete') {
    try {
        $stmt = $pdo->prepare('DELETE FROM notas WHERE id_nota = :id_nota AND user_id = :user_id');
        $stmt->execute(['id_nota' => $idNota, 'user_id' => $userId]);
        if ($stmt->rowCount() === 0) {
            notas_reply(['error' => 'Anotação não encontrada.'], 404);
        }
        notas_reply(['message' => 'Anotação excluída.']);
    } catch (PDOException $error) {
        error_log('Falha ao excluir anotação do mural: ' . $error->getMessage());
        notas_reply(['error' => 'Não foi possível excluir a anotação no momento.'], 500);
    }
}

$titulo = is_string($payload['titulo'] ?? null) ? trim($payload['titulo']) : '';
$descricao = is_string($payload['descricao'] ?? null) ? trim($payload['descricao']) : '';
$tituloCaracteres = preg_match_all('/./us', $titulo, $matches);
$descricaoCaracteres = preg_match_all('/./us', $descricao, $matches);

if (
    $titulo === '' ||
    $descricao === '' ||
    $tituloCaracteres === false ||
    $tituloCaracteres > 150 ||
    $descricaoCaracteres === false ||
    $descricaoCaracteres > 5000
) {
    notas_reply(['error' => 'Informe um título de até 150 caracteres e uma anotação de até 5.000 caracteres.'], 422);
}

try {
    $lembrete = flowup_mural_validate_reminder($payload['reminder'] ?? ['enabled' => false]);
    $cor = flowup_mural_validate_note_color($payload['cor'] ?? flowup_mural_default_note_color());
} catch (InvalidArgumentException $error) {
    notas_reply(['error' => $error->getMessage()], 422);
}

try {
    $pdo->beginTransaction();
    if ($acao === 'update') {
        $existeStmt = $pdo->prepare('SELECT id_nota FROM notas WHERE id_nota = :id_nota AND user_id = :user_id');
        $existeStmt->execute(['id_nota' => $idNota, 'user_id' => $userId]);
        if (!$existeStmt->fetchColumn()) {
            $pdo->rollBack();
            notas_reply(['error' => 'Anotação não encontrada.'], 404);
        }

        $stmt = $pdo->prepare(
            'UPDATE notas
             SET titulo = :titulo, descricao = :descricao
             WHERE id_nota = :id_nota AND user_id = :user_id'
        );
        $stmt->execute([
            'titulo' => $titulo,
            'descricao' => $descricao,
            'id_nota' => $idNota,
            'user_id' => $userId,
        ]);
        flowup_mural_save_reminder($pdo, $userId, (int) $idNota, $lembrete);
        flowup_mural_save_note_color($pdo, $userId, (int) $idNota, $cor);

        $nota = $pdo->prepare(
            'SELECT id_nota, titulo, descricao, data_criacao
             FROM notas
             WHERE id_nota = :id_nota AND user_id = :user_id'
        );
        $nota->execute(['id_nota' => $idNota, 'user_id' => $userId]);
        $salva = $nota->fetch(PDO::FETCH_ASSOC);
        $salva['reminder'] = flowup_mural_get_reminder($pdo, (int) $idNota, $userId);
        $salva['cor'] = $cor;
        $pdo->commit();
        notas_reply(['note' => $salva]);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notas (user_id, titulo, descricao)
         VALUES (:user_id, :titulo, :descricao)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'titulo' => $titulo,
        'descricao' => $descricao,
    ]);
    $novoId = (int) $pdo->lastInsertId();
    flowup_mural_save_reminder($pdo, $userId, $novoId, $lembrete);
    flowup_mural_save_note_color($pdo, $userId, $novoId, $cor);

    $nota = $pdo->prepare(
        'SELECT id_nota, titulo, descricao, data_criacao
         FROM notas
         WHERE id_nota = :id_nota AND user_id = :user_id'
    );
    $nota->execute([
        'id_nota' => $novoId,
        'user_id' => $userId,
    ]);

    $salva = $nota->fetch(PDO::FETCH_ASSOC);
    $salva['reminder'] = flowup_mural_get_reminder($pdo, $novoId, $userId);
    $salva['cor'] = $cor;
    $pdo->commit();
    notas_reply(['note' => $salva], 201);
} catch (PDOException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Falha ao salvar anotação do mural: ' . $error->getMessage());
    notas_reply(['error' => 'Não foi possível salvar a anotação no momento.'], 500);
}
