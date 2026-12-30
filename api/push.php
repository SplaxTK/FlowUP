<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
define('FLOWUP_JSON_API_REQUEST', true);

function push_reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../site/functions/flowup.php';
require_once __DIR__ . '/../site/functions/push_notifications.php';

$userId = flowup_user_id();
if ($userId === null) {
    push_reply(['error' => 'Sua sessão expirou. Entre novamente.'], 401);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    if (($_GET['action'] ?? '') !== 'public-key') {
        push_reply(['error' => 'Ação não encontrada.'], 404);
    }
    if (!flowup_push_is_configured()) {
        push_reply(['error' => 'As notificações push ainda não estão configuradas no servidor.'], 503);
    }
    push_reply(['publicKey' => flowup_push_configuration()['publicKey']]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: GET, POST');
    push_reply(['error' => 'Método não permitido.'], 405);
}

$csrfExpected = $_SESSION['mural_csrf'] ?? '';
$csrfReceived = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (
    !is_string($csrfExpected) || $csrfExpected === '' ||
    !is_string($csrfReceived) || !hash_equals($csrfExpected, $csrfReceived)
) {
    push_reply(['error' => 'Token de segurança inválido. Atualize a página e tente novamente.'], 403);
}

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    push_reply(['error' => 'Os dados da inscrição são inválidos.'], 400);
}

$action = $payload['action'] ?? '';
if ($action === 'subscribe') {
    $subscription = $payload['subscription'] ?? null;
    if (!flowup_push_is_configured()) {
        push_reply(['error' => 'As notificações push ainda não estão configuradas no servidor.'], 503);
    }
    if (!flowup_push_subscription_is_valid($subscription)) {
        push_reply(['error' => 'A inscrição de notificações do dispositivo é inválida.'], 422);
    }

    try {
        flowup_push_prepare_schema($pdo);
        flowup_push_save_subscription($pdo, $userId, $subscription);
        push_reply(['message' => 'Notificações ativadas neste dispositivo.']);
    } catch (Throwable $error) {
        error_log('Falha ao salvar inscrição push: ' . $error->getMessage());
        push_reply(['error' => 'Não foi possível ativar as notificações neste momento.'], 500);
    }
}

if ($action === 'unsubscribe') {
    $endpoint = $payload['endpoint'] ?? null;
    if (!is_string($endpoint) || strlen($endpoint) > 4096) {
        push_reply(['error' => 'A inscrição de notificações é inválida.'], 422);
    }

    try {
        flowup_push_prepare_schema($pdo);
        flowup_push_remove_subscription($pdo, $userId, $endpoint);
        push_reply(['message' => 'Notificações desativadas neste dispositivo.']);
    } catch (Throwable $error) {
        error_log('Falha ao remover inscrição push: ' . $error->getMessage());
        push_reply(['error' => 'Não foi possível desativar as notificações neste momento.'], 500);
    }
}

push_reply(['error' => 'Ação não encontrada.'], 404);
