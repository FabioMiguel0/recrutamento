<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    $user = requireAuthenticatedUser($pdo, ['ADMIN', 'MANAGER', 'GESTOR', 'CANDIDATE']);
    requireMethod(['POST']);

    revokeCurrentAccessToken($pdo);

    logAuditEvent(
        $pdo,
        'LOGOUT_SUCCESS',
        'USER',
        (string) $user['id'],
        (int) $user['id'],
        (string) $user['email']
    );

    jsonResponse(['ok' => true]);
} catch (Throwable $exception) {
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
