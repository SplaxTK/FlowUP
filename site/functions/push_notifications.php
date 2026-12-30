<?php
declare(strict_types=1);

function flowup_push_prepare_schema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS push_subscriptions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT(10) UNSIGNED NOT NULL,
            endpoint_hash CHAR(64) NOT NULL,
            endpoint TEXT NOT NULL,
            public_key VARCHAR(255) NOT NULL,
            auth_token VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_push_subscription_endpoint (endpoint_hash),
            KEY idx_push_subscription_user (user_id),
            CONSTRAINT fk_push_subscription_user FOREIGN KEY (user_id) REFERENCES usuarios (id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function flowup_push_configuration(): array
{
    return [
        'publicKey' => trim((string) getenv('VAPID_PUBLIC_KEY')),
        'privateKey' => trim((string) getenv('VAPID_PRIVATE_KEY')),
        'subject' => trim((string) getenv('VAPID_SUBJECT')),
    ];
}

function flowup_push_is_configured(): bool
{
    $configuration = flowup_push_configuration();
    return $configuration['publicKey'] !== ''
        && $configuration['privateKey'] !== ''
        && $configuration['subject'] !== '';
}

function flowup_push_subscription_is_valid($subscription): bool
{
    if (!is_array($subscription) || !is_array($subscription['keys'] ?? null)) {
        return false;
    }

    $endpoint = $subscription['endpoint'] ?? null;
    $publicKey = $subscription['keys']['p256dh'] ?? null;
    $authToken = $subscription['keys']['auth'] ?? null;
    if (
        !is_string($endpoint) || strlen($endpoint) > 4096 ||
        !is_string($publicKey) || strlen($publicKey) > 255 ||
        !is_string($authToken) || strlen($authToken) > 255
    ) {
        return false;
    }

    $parts = parse_url($endpoint);
    if (
        !is_array($parts) ||
        strtolower((string) ($parts['scheme'] ?? '')) !== 'https' ||
        empty($parts['host']) ||
        isset($parts['user']) ||
        isset($parts['pass']) ||
        (isset($parts['port']) && (int) $parts['port'] !== 443) ||
        filter_var($publicKey, FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^[A-Za-z0-9_-]+={0,2}$/']]) === false ||
        filter_var($authToken, FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^[A-Za-z0-9_-]+={0,2}$/']]) === false
    ) {
        return false;
    }

    $host = strtolower((string) $parts['host']);
    $allowedHosts = ['fcm.googleapis.com', 'push.apple.com', 'push.services.mozilla.com', 'notify.windows.com'];
    foreach ($allowedHosts as $allowedHost) {
        if ($host === $allowedHost || str_ends_with($host, '.' . $allowedHost)) {
            return true;
        }
    }

    return false;
}

function flowup_push_save_subscription(PDO $pdo, int $userId, array $subscription): void
{
    $endpoint = $subscription['endpoint'];
    $stmt = $pdo->prepare(
        'INSERT INTO push_subscriptions (user_id, endpoint_hash, endpoint, public_key, auth_token)
         VALUES (:user_id, :endpoint_hash, :endpoint, :public_key, :auth_token)
         ON DUPLICATE KEY UPDATE
            user_id = VALUES(user_id),
            endpoint = VALUES(endpoint),
            public_key = VALUES(public_key),
            auth_token = VALUES(auth_token)'
    );
    $stmt->execute([
        'user_id' => $userId,
        'endpoint_hash' => hash('sha256', $endpoint),
        'endpoint' => $endpoint,
        'public_key' => $subscription['keys']['p256dh'],
        'auth_token' => $subscription['keys']['auth'],
    ]);
}

function flowup_push_remove_subscription(PDO $pdo, int $userId, string $endpoint): void
{
    $stmt = $pdo->prepare(
        'DELETE FROM push_subscriptions
         WHERE user_id = :user_id AND endpoint_hash = :endpoint_hash'
    );
    $stmt->execute([
        'user_id' => $userId,
        'endpoint_hash' => hash('sha256', $endpoint),
    ]);
}

function flowup_push_send_to_user(PDO $pdo, int $userId, string $title, string $message): void
{
    flowup_push_prepare_schema($pdo);
    $stmt = $pdo->prepare(
        'SELECT endpoint_hash, endpoint, public_key, auth_token
         FROM push_subscriptions
         WHERE user_id = :user_id'
    );
    $stmt->execute(['user_id' => $userId]);
    $subscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$subscriptions) {
        return;
    }

    $autoloadPath = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (!flowup_push_is_configured() || !is_file($autoloadPath)) {
        throw new RuntimeException('Web Push is not configured on this server.');
    }

    require_once $autoloadPath;
    $configuration = flowup_push_configuration();
    $webPush = new \Minishlink\WebPush\WebPush([
        'VAPID' => [
            'subject' => $configuration['subject'],
            'publicKey' => $configuration['publicKey'],
            'privateKey' => $configuration['privateKey'],
        ],
    ], ['TTL' => 86400, 'urgency' => 'high']);

    $payload = json_encode([
        'title' => $title,
        'body' => $message,
        'url' => 'mural.php',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        throw new RuntimeException('Could not encode the Web Push payload.');
    }

    foreach ($subscriptions as $storedSubscription) {
        $subscription = \Minishlink\WebPush\Subscription::create([
            'endpoint' => $storedSubscription['endpoint'],
            'keys' => [
                'p256dh' => $storedSubscription['public_key'],
                'auth' => $storedSubscription['auth_token'],
            ],
        ]);

        $report = $webPush->sendOneNotification($subscription, $payload);
        if ($report->isSubscriptionExpired()) {
            $delete = $pdo->prepare(
                'DELETE FROM push_subscriptions
                 WHERE endpoint_hash = :endpoint_hash'
            );
            $delete->execute(['endpoint_hash' => $storedSubscription['endpoint_hash']]);
        } elseif (!$report->isSuccess()) {
            error_log('Web Push delivery failed for a mural reminder: ' . $report->getReason());
        }
    }
}
