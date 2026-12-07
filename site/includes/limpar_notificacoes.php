<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['sucesso' => false, 'mensagem' => 'Método não permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

define('FLOWUP_JSON_API_REQUEST', true);
require_once __DIR__ . '/../functions/flowup.php';

$userId = flowup_user_id();
if ($userId === null) {
    http_response_code(401);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Usuário não autenticado'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = $pdo->prepare('DELETE FROM notificacoes WHERE user_id = :user_id');
    $stmt->execute([':user_id' => $userId]);

    echo json_encode([
        'sucesso' => true,
        'apagadas' => $stmt->rowCount()
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log('Falha ao limpar notificações: ' . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'sucesso' => false, 
        'mensagem' => 'Não foi possível limpar as notificações no momento.'
    ]);
}