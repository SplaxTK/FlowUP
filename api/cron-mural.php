<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Método não permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../site/helpers/senha_helper.php';
$secret = trim((string) (flowup_env('CRON_SECRET') ?? ''));
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($secret === '' || !hash_equals('Bearer ' . $secret, $authorization)) {
    http_response_code($secret === '' ? 503 : 401);
    echo json_encode(['error' => 'Agendador não autorizado ou não configurado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

define('FLOWUP_JSON_API_REQUEST', true);
require_once __DIR__ . '/../site/config/config.php';
require_once __DIR__ . '/../site/functions/mural_reminders.php';

try {
    $processed = flowup_mural_process_due_reminders($pdo);
    echo json_encode(['processed' => $processed], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    error_log('Failed to process scheduled mural reminders: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Não foi possível processar os alarmes.'], JSON_UNESCAPED_UNICODE);
}
