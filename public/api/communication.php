<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    $authUser = requireAuthenticatedUser($pdo, ['ADMIN', 'MANAGER', 'GESTOR', 'CANDIDATE']);
    $authPublicId = (string) $authUser['publicId'];
    purgeLegacyAssistantMessages($pdo);

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $userId = $authPublicId;
        touchUserPresence($pdo, $userId);

        $conversationWith = trim((string) ($_GET['conversationWith'] ?? ''));
        if ($conversationWith !== '' && $conversationWith === $userId) {
            apiError('COMMUNICATION_INVALID_CONVERSATION', 'Conversa inválida.', 422);
        }
        if ($conversationWith !== '') {
            markConversationAsRead($pdo, $userId, $conversationWith);
            $messages = fetchConversationMessages($pdo, $userId, $conversationWith);
            jsonResponse(['messages' => $messages]);
        }

        $contacts = fetchCommunicationContacts($pdo, $userId);
        jsonResponse(['contacts' => $contacts]);
    }

    if ($method === 'POST') {
        $payload = readJsonInput();
        $senderId = $authPublicId;
        $recipientId = trim((string) ($payload['recipientId'] ?? ''));
        $messageText = trim((string) ($payload['text'] ?? ''));

        if ($recipientId === '' || $messageText === '') {
            apiError('COMMUNICATION_REQUIRED_FIELDS', 'recipientId e text são obrigatórios.', 422);
        }
        if ($recipientId === $senderId) {
            apiError('COMMUNICATION_SELF_MESSAGE_FORBIDDEN', 'Não pode enviar mensagem para si mesmo.', 422);
        }
        touchUserPresence($pdo, $senderId);

        $createdMessageIds = [];
        $createdMessageIds[] = createCommunicationMessage($pdo, $senderId, $recipientId, $messageText, 'sent');

        $messages = fetchMessagesById($pdo, $createdMessageIds);

        logAuditEvent(
            $pdo,
            'COMMUNICATION_SENT',
            'MESSAGE',
            $senderId . '->' . $recipientId,
            (int) $authUser['id'],
            null,
            ['message_length' => strlen($messageText)]
        );

        jsonResponse(['messages' => $messages], 201);
    }

    apiError('METHOD_NOT_ALLOWED', 'Método não permitido.', 405);
} catch (Throwable $exception) {
    error_log('communication.php error: ' . $exception->getMessage());
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}

function purgeLegacyAssistantMessages(PDO $pdo): void
{
    try {
        $stmt = $pdo->prepare(
            "DELETE FROM communication_messages
             WHERE sender_public_id = :assistant_id OR recipient_public_id = :assistant_id_2"
        );
        $stmt->execute([
            'assistant_id' => 'assistant-1',
            'assistant_id_2' => 'assistant-1',
        ]);
    } catch (Throwable $exception) {
        // Não bloquear a API de comunicação por falha de limpeza legada.
    }
}

function fetchCommunicationContacts(PDO $pdo, string $userId): array
{
    $hasCreatedAt = hasColumn($pdo, 'communication_messages', 'created_at');
    $hasId = hasColumn($pdo, 'communication_messages', 'id');
    $hasStatus = hasColumn($pdo, 'communication_messages', 'status');
    $createdAtExpr = $hasCreatedAt ? 'created_at' : 'NULL AS created_at';
    $orderBy = ($hasCreatedAt ? 'created_at' : ($hasId ? 'id' : 'sender_public_id')) . ' DESC'
        . ($hasId ? ', id DESC' : '');

    $historyStmt = $pdo->prepare(
        'SELECT sender_public_id, recipient_public_id, message_text, ' . $createdAtExpr . '
         FROM communication_messages
         WHERE sender_public_id = :user_id_sender OR recipient_public_id = :user_id_recipient
         ORDER BY ' . $orderBy
    );
    $historyStmt->execute([
        'user_id_sender' => $userId,
        'user_id_recipient' => $userId,
    ]);
    $historyRows = $historyStmt->fetchAll();

    $unreadBySender = [];
    $unreadQuery = "SELECT sender_public_id, COUNT(*) AS total
         FROM communication_messages
         WHERE recipient_public_id = :user_id";
    if ($hasStatus) {
        $unreadQuery .= " AND status <> 'read'";
    }
    $unreadQuery .= ' GROUP BY sender_public_id';
    $unreadStmt = $pdo->prepare($unreadQuery);
    $unreadStmt->execute(['user_id' => $userId]);
    foreach ($unreadStmt->fetchAll() as $row) {
        $sender = (string) ($row['sender_public_id'] ?? '');
        $total = (int) ($row['total'] ?? 0);
        if ($sender !== '' && $total > 0) {
            $unreadBySender[$sender] = $total;
        }
    }

    $contacts = [];
    foreach ($historyRows as $row) {
        $sender = (string) $row['sender_public_id'];
        $recipient = (string) $row['recipient_public_id'];
        $otherId = $sender === $userId ? $recipient : $sender;
        if ($otherId === '' || isset($contacts[$otherId])) {
            continue;
        }

        $contact = resolveContact($pdo, $otherId);
        $contact['lastMessage'] = (string) ($row['message_text'] ?? '');
        $contact['lastMessageTime'] = formatMessageTime((string) ($row['created_at'] ?? ''));
        $contact['_sortAt'] = (string) ($row['created_at'] ?? '');
        $contact['unreadCount'] = $unreadBySender[$otherId] ?? 0;
        $contacts[$otherId] = $contact;
    }

    $staffStmt = $pdo->query(
        "SELECT id, name, email, role
         FROM users
         WHERE role IN ('ADMIN', 'MANAGER')
         ORDER BY role ASC, name ASC"
    );
    foreach ($staffStmt->fetchAll() as $row) {
        $publicId = formatUserId($row);
        if ($publicId === $userId || isset($contacts[$publicId])) {
            continue;
        }

        $contact = resolveContact($pdo, $publicId);
        $contact['lastMessage'] = '';
        $contact['lastMessageTime'] = '';
        $contact['_sortAt'] = '';
        $contact['unreadCount'] = $unreadBySender[$publicId] ?? 0;
        $contacts[$publicId] = $contact;
    }

    usort($contacts, static function (array $left, array $right): int {
        $leftTime = (string) ($left['_sortAt'] ?? '');
        $rightTime = (string) ($right['_sortAt'] ?? '');
        if ($leftTime === $rightTime) {
            return strcmp((string) $left['name'], (string) $right['name']);
        }
        if ($leftTime === '') {
            return 1;
        }
        if ($rightTime === '') {
            return -1;
        }
        return strcmp($rightTime, $leftTime);
    });

    $normalized = [];
    foreach ($contacts as $contact) {
        unset($contact['_sortAt']);
        $normalized[] = $contact;
    }

    return $normalized;
}

function fetchConversationMessages(PDO $pdo, string $userId, string $otherUserId): array
{
    $hasCreatedAt = hasColumn($pdo, 'communication_messages', 'created_at');
    $hasId = hasColumn($pdo, 'communication_messages', 'id');
    $hasStatus = hasColumn($pdo, 'communication_messages', 'status');
    $createdAtExpr = $hasCreatedAt ? 'created_at' : 'NULL AS created_at';
    $idExpr = $hasId ? 'id' : '0 AS id';
    $statusExpr = $hasStatus ? 'status' : "'sent' AS status";
    $orderBy = ($hasCreatedAt ? 'created_at' : ($hasId ? 'id' : 'sender_public_id')) . ' ASC'
        . ($hasId ? ', id ASC' : '');

    $stmt = $pdo->prepare(
        'SELECT ' . $idExpr . ', sender_public_id, recipient_public_id, message_text, ' . $statusExpr . ', ' . $createdAtExpr . '
         FROM communication_messages
         WHERE
            (sender_public_id = :user_id_sender AND recipient_public_id = :other_user_id_recipient)
            OR
            (sender_public_id = :other_user_id_sender AND recipient_public_id = :user_id_recipient)
         ORDER BY ' . $orderBy . '
         LIMIT 800'
    );
    $stmt->execute([
        'user_id_sender' => $userId,
        'other_user_id_recipient' => $otherUserId,
        'other_user_id_sender' => $otherUserId,
        'user_id_recipient' => $userId,
    ]);

    $messages = [];
    foreach ($stmt->fetchAll() as $row) {
        $messages[] = formatCommunicationMessageRow($row);
    }

    return $messages;
}

function markConversationAsRead(PDO $pdo, string $userId, string $otherUserId): void
{
    if (!hasColumn($pdo, 'communication_messages', 'status')) {
        return;
    }

    $stmt = $pdo->prepare(
        "UPDATE communication_messages
         SET status = 'read'
         WHERE sender_public_id = :other_user_id
           AND recipient_public_id = :user_id
           AND status <> 'read'"
    );
    $stmt->execute([
        'user_id' => $userId,
        'other_user_id' => $otherUserId,
    ]);
}

function createCommunicationMessage(PDO $pdo, string $senderId, string $recipientId, string $text, string $status): int
{
    $hasStatus = hasColumn($pdo, 'communication_messages', 'status');
    $sql = $hasStatus
        ? 'INSERT INTO communication_messages (sender_public_id, recipient_public_id, message_text, status)
         VALUES (:sender_id, :recipient_id, :message_text, :status)'
        : 'INSERT INTO communication_messages (sender_public_id, recipient_public_id, message_text)
         VALUES (:sender_id, :recipient_id, :message_text)';

    $params = [
        'sender_id' => $senderId,
        'recipient_id' => $recipientId,
        'message_text' => $text,
    ];
    if ($hasStatus) {
        $params['status'] = $status;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $pdo->lastInsertId();
}

function fetchMessagesById(PDO $pdo, array $messageIds): array
{
    if ($messageIds === []) {
        return [];
    }

    $sanitizedIds = array_values(array_unique(array_map(static fn($id): int => (int) $id, $messageIds)));
    $hasCreatedAt = hasColumn($pdo, 'communication_messages', 'created_at');
    $hasId = hasColumn($pdo, 'communication_messages', 'id');
    $hasStatus = hasColumn($pdo, 'communication_messages', 'status');
    if (!$hasId) {
        return [];
    }
    $createdAtExpr = $hasCreatedAt ? 'created_at' : 'NULL AS created_at';
    $idExpr = $hasId ? 'id' : '0 AS id';
    $statusExpr = $hasStatus ? 'status' : "'sent' AS status";
    $orderBy = ($hasCreatedAt ? 'created_at' : ($hasId ? 'id' : 'sender_public_id')) . ' ASC'
        . ($hasId ? ', id ASC' : '');

    $placeholders = implode(', ', array_fill(0, count($sanitizedIds), '?'));
    $stmt = $pdo->prepare(
        'SELECT ' . $idExpr . ', sender_public_id, recipient_public_id, message_text, ' . $statusExpr . ', ' . $createdAtExpr . '
         FROM communication_messages
         WHERE id IN (' . $placeholders . ')
         ORDER BY ' . $orderBy
    );
    $stmt->execute($sanitizedIds);

    $messages = [];
    foreach ($stmt->fetchAll() as $row) {
        $messages[] = formatCommunicationMessageRow($row);
    }
    return $messages;
}

function resolveContact(PDO $pdo, string $publicId): array
{
    $numericId = parseNumericId($publicId);
    if ($numericId <= 0) {
        return [
            'id' => $publicId,
            'name' => $publicId,
            'role' => 'MANAGER',
            'avatar' => null,
            'online' => false,
        ];
    }

    $selectColumns = 'id, name, email, role';
    if (hasColumn($pdo, 'users', 'last_seen_at')) {
        $selectColumns .= ', last_seen_at';
    }

    $stmt = $pdo->prepare('SELECT ' . $selectColumns . ' FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $numericId]);
    $row = $stmt->fetch();

    if (!$row) {
        return [
            'id' => $publicId,
            'name' => $publicId,
            'role' => 'MANAGER',
            'avatar' => null,
            'online' => false,
        ];
    }

    $isOnline = false;
    if (isset($row['last_seen_at']) && trim((string) $row['last_seen_at']) !== '') {
        $lastSeenTs = strtotime((string) $row['last_seen_at']);
        if ($lastSeenTs !== false) {
            $isOnline = (time() - $lastSeenTs) <= 120;
        }
    }

    return [
        'id' => formatUserId($row),
        'name' => (string) ($row['name'] ?? $publicId),
        'role' => strtoupper((string) ($row['role'] ?? 'MANAGER')),
        'avatar' => null,
        'online' => $isOnline,
    ];
}

function touchUserPresence(PDO $pdo, string $publicId): void
{
    if (!hasColumn($pdo, 'users', 'last_seen_at')) {
        return;
    }

    $numericId = parseNumericId($publicId);
    if ($numericId <= 0) {
        return;
    }

    try {
        $stmt = $pdo->prepare('UPDATE users SET last_seen_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $numericId]);
    } catch (Throwable $exception) {
        // Não bloquear comunicação por falha de presença.
    }
}

function formatCommunicationMessageRow(array $row): array
{
    $createdAtRaw = (string) ($row['created_at'] ?? '');
    $time = formatMessageTime($createdAtRaw);
    $createdAt = $createdAtRaw !== '' ? date(DATE_ATOM, strtotime($createdAtRaw)) : date(DATE_ATOM);

    return [
        'id' => 'msg-' . (int) ($row['id'] ?? 0),
        'senderId' => (string) ($row['sender_public_id'] ?? ''),
        'recipientId' => (string) ($row['recipient_public_id'] ?? ''),
        'text' => (string) ($row['message_text'] ?? ''),
        'timestamp' => $time,
        'createdAt' => $createdAt,
        'status' => (string) ($row['status'] ?? 'sent'),
    ];
}

function formatMessageTime(string $rawTimestamp): string
{
    if ($rawTimestamp === '') {
        return '';
    }

    $timestamp = strtotime($rawTimestamp);
    if ($timestamp === false) {
        return '';
    }

    return date('H:i', $timestamp);
}
