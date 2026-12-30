<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../site/config/config.php';
require_once __DIR__ . '/../site/functions/mural_reminders.php';

try {
    $processed = flowup_mural_process_due_reminders($pdo);
    fwrite(STDOUT, 'Processed ' . $processed . " mural reminder(s).\n");
} catch (Throwable $error) {
    error_log('Failed to process mural reminders: ' . $error->getMessage());
    fwrite(STDERR, "Could not process mural reminders.\n");
    exit(1);
}
