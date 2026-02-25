<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    requireAuthenticatedUser($pdo, ['ADMIN']);
    requireMethod(['GET']);

    $limit = (int) ($_GET['limit'] ?? 100);
    if ($limit <= 0) {
        $limit = 100;
    }
    if ($limit > 500) {
        $limit = 500;
    }

    $stmt = $pdo->prepare(
        'SELECT l.*, u.name AS actor_name
         FROM audit_logs l
         LEFT JOIN users u ON u.id = l.actor_user_id
         ORDER BY l.created_at DESC, l.id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $logs = array_map('formatAuditLogRow', $stmt->fetchAll());

    jsonResponse(['logs' => $logs]);
} catch (Throwable $exception) {
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
