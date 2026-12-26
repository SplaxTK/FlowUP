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

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    notas_reply(['error' => 'Os dados da anotação são inválidos.'], 400);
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
    $stmt = $pdo->prepare(
        'INSERT INTO notas (user_id, titulo, descricao)
         VALUES (:user_id, :titulo, :descricao)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'titulo' => $titulo,
        'descricao' => $descricao,
    ]);

    $nota = $pdo->prepare(
        'SELECT id_nota, titulo, descricao, data_criacao
         FROM notas
         WHERE id_nota = :id_nota AND user_id = :user_id'
    );
    $nota->execute([
        'id_nota' => $pdo->lastInsertId(),
        'user_id' => $userId,
    ]);

    notas_reply(['note' => $nota->fetch(PDO::FETCH_ASSOC)], 201);
} catch (PDOException $error) {
    error_log('Falha ao salvar anotação do mural: ' . $error->getMessage());
    notas_reply(['error' => 'Não foi possível salvar a anotação no momento.'], 500);
}
