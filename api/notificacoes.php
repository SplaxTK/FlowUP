<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
define('FLOWUP_JSON_API_REQUEST', true);

function notificacoes_reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../site/functions/flowup.php';

$userId = flowup_user_id();
if ($userId === null) {
    notificacoes_reply(['error' => 'Sua sessão expirou. Entre novamente.'], 401);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    notificacoes_reply(['error' => 'Método não permitido.'], 405);
}

$after = filter_var($_GET['after'] ?? 0, FILTER_VALIDATE_INT);
if ($after === false || $after < 0) {
    notificacoes_reply(['error' => 'O identificador da notificação é inválido.'], 422);
}

$stmt = $pdo->prepare(
    'SELECT id_notificacao, titulo, mensagem, dt_criacao, dt_leitura
     FROM notificacoes
     WHERE user_id = :user_id AND id_notificacao > :after
     ORDER BY id_notificacao ASC
     LIMIT 100'
);
$stmt->execute(['user_id' => $userId, 'after' => $after]);
$items = array_map(static function (array $item): array {
    return [
        'id' => (int) $item['id_notificacao'],
        'title' => $item['titulo'],
        'message' => $item['mensagem'],
        'createdAt' => str_replace(' ', 'T', $item['dt_criacao']),
        'read' => $item['dt_leitura'] !== null,
    ];
}, $stmt->fetchAll(PDO::FETCH_ASSOC));

notificacoes_reply(['items' => $items]);
