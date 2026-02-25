<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    $authUser = requireAuthenticatedUser($pdo, ['ADMIN']);
    $actorId = (int) $authUser['id'];

    $hasPasswordHash = hasColumn($pdo, 'users', 'password_hash');
    $hasLegacyPassword = hasColumn($pdo, 'users', 'password');
    $hasRole = hasColumn($pdo, 'users', 'role');
    $hasRoleId = hasColumn($pdo, 'users', 'role_id');
    $hasIsActive = hasColumn($pdo, 'users', 'is_active');
    $hasRestrictions = hasColumn($pdo, 'users', 'manager_restrictions_json');

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        if ($hasRole) {
            $sql = 'SELECT id, name, email, role' . ($hasRestrictions ? ', manager_restrictions_json' : '') .
                ($hasIsActive ? ', is_active' : '') . ' FROM users WHERE role = :role';
            if ($hasIsActive) {
                $sql .= ' AND is_active = 1';
            }
            $sql .= ' ORDER BY id DESC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['role' => 'MANAGER']);
        } elseif ($hasRoleId) {
            $sql = 'SELECT id, name, email, role_id' . ($hasRestrictions ? ', manager_restrictions_json' : '') .
                ($hasIsActive ? ', is_active' : '') . ' FROM users WHERE role_id = :role_id';
            if ($hasIsActive) {
                $sql .= ' AND is_active = 1';
            }
            $sql .= ' ORDER BY id DESC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['role_id' => 2]);
        } else {
            jsonResponse(['managers' => []]);
        }

        $rows = $stmt->fetchAll();
        $managers = array_map(static function (array $row) use ($hasRestrictions): array {
            return [
                'id' => 'mgr-' . (int) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'role' => 'MANAGER',
                'restrictions' => parseManagerRestrictions($hasRestrictions ? (string) ($row['manager_restrictions_json'] ?? '') : null),
            ];
        }, $rows);

        jsonResponse(['managers' => $managers]);
    }

    if ($method === 'POST') {
        $payload = readJsonInput();

        $name = trim((string) ($payload['name'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');
        $restrictions = $payload['restrictions'] ?? ['disabledModules' => []];

        if ($name === '' || $email === '' || $password === '') {
            apiError('MANAGER_CREATE_INVALID_FIELDS', 'name, email e password são obrigatórios.', 422);
        }

        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $checkStmt->execute(['email' => $email]);
        if ($checkStmt->fetch()) {
            apiError('MANAGER_EMAIL_EXISTS', 'Já existe utilizador com este email.', 409);
        }

        $columns = ['name', 'email'];
        if ($hasPasswordHash) {
            $columns[] = 'password_hash';
        }
        if ($hasLegacyPassword) {
            $columns[] = 'password';
        }
        if ($hasRole) {
            $columns[] = 'role';
        }
        if ($hasRoleId) {
            $columns[] = 'role_id';
        }
        if ($hasIsActive) {
            $columns[] = 'is_active';
        }
        if ($hasRestrictions) {
            $columns[] = 'manager_restrictions_json';
        }

        $placeholders = array_map(static fn(string $c): string => ':' . $c, $columns);
        $insertStmt = $pdo->prepare(
            'INSERT INTO users (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')'
        );

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $params = [
            'name' => $name,
            'email' => $email,
        ];
        if ($hasPasswordHash) {
            $params['password_hash'] = $passwordHash;
        }
        if ($hasLegacyPassword) {
            $params['password'] = $password;
        }
        if ($hasRole) {
            $params['role'] = 'MANAGER';
        }
        if ($hasRoleId) {
            $params['role_id'] = 2;
        }
        if ($hasIsActive) {
            $params['is_active'] = 1;
        }
        if ($hasRestrictions) {
            $params['manager_restrictions_json'] = json_encode($restrictions, JSON_UNESCAPED_UNICODE);
        }

        $insertStmt->execute($params);
        $managerId = (int) $pdo->lastInsertId();

        logAuditEvent(
            $pdo,
            'MANAGER_CREATED',
            'USER',
            (string) $managerId,
            $actorId,
            null,
            ['email' => $email, 'name' => $name]
        );

        jsonResponse([
            'manager' => [
                'id' => 'mgr-' . $managerId,
                'name' => $name,
                'email' => $email,
                'role' => 'MANAGER',
                'restrictions' => parseManagerRestrictions(json_encode($restrictions, JSON_UNESCAPED_UNICODE)),
            ],
        ], 201);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        $payload = readJsonInput();
        $managerId = parseNumericId((string) ($payload['id'] ?? ''));
        if ($managerId <= 0) {
            apiError('MANAGER_ID_REQUIRED', 'id do gestor é obrigatório.', 422);
        }

        $updates = [];
        $params = ['id' => $managerId];

        if (array_key_exists('name', $payload)) {
            $updates[] = 'name = :name';
            $params['name'] = trim((string) $payload['name']);
        }
        if (array_key_exists('email', $payload)) {
            $updates[] = 'email = :email';
            $params['email'] = strtolower(trim((string) $payload['email']));
        }
        if (array_key_exists('password', $payload) && trim((string) $payload['password']) !== '') {
            $newPassword = (string) $payload['password'];
            if ($hasPasswordHash) {
                $updates[] = 'password_hash = :password_hash';
                $params['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }
            if ($hasLegacyPassword) {
                $updates[] = 'password = :password';
                $params['password'] = $newPassword;
            }
        }
        if ($hasRestrictions && array_key_exists('restrictions', $payload) && is_array($payload['restrictions'])) {
            $updates[] = 'manager_restrictions_json = :manager_restrictions_json';
            $params['manager_restrictions_json'] = json_encode($payload['restrictions'], JSON_UNESCAPED_UNICODE);
        }

        if ($updates === []) {
            apiError('MANAGER_UPDATE_FIELDS_REQUIRED', 'Nenhum campo válido para atualizar.', 422);
        }

        $whereRole = '';
        if ($hasRole) {
            $whereRole = ' AND role = :role';
            $params['role'] = 'MANAGER';
        } elseif ($hasRoleId) {
            $whereRole = ' AND role_id = :role_id';
            $params['role_id'] = 2;
        }

        $updateStmt = $pdo->prepare('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = :id' . $whereRole);
        $updateStmt->execute($params);

        $selectSql = 'SELECT id, name, email' . ($hasRestrictions ? ', manager_restrictions_json' : '') . ' FROM users WHERE id = :id';
        if ($hasRole) {
            $selectSql .= ' AND role = :role';
        } elseif ($hasRoleId) {
            $selectSql .= ' AND role_id = :role_id';
        }
        $selectSql .= ' LIMIT 1';

        $selectParams = ['id' => $managerId];
        if ($hasRole) {
            $selectParams['role'] = 'MANAGER';
        } elseif ($hasRoleId) {
            $selectParams['role_id'] = 2;
        }

        $selectStmt = $pdo->prepare($selectSql);
        $selectStmt->execute($selectParams);
        $row = $selectStmt->fetch();

        if (!$row) {
            apiError('MANAGER_NOT_FOUND', 'Gestor não encontrado.', 404);
        }

        logAuditEvent(
            $pdo,
            'MANAGER_UPDATED',
            'USER',
            (string) $managerId,
            $actorId,
            null,
            ['updated_fields' => array_keys($payload)]
        );

        jsonResponse([
            'manager' => [
                'id' => 'mgr-' . (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'role' => 'MANAGER',
                'restrictions' => parseManagerRestrictions($hasRestrictions ? (string) ($row['manager_restrictions_json'] ?? '') : null),
            ],
        ]);
    }

    if ($method === 'DELETE') {
        $managerId = parseNumericId((string) ($_GET['id'] ?? ''));
        if ($managerId <= 0) {
            $payload = readJsonInput();
            $managerId = parseNumericId((string) ($payload['id'] ?? ''));
        }

        if ($managerId <= 0) {
            apiError('MANAGER_ID_REQUIRED', 'id do gestor é obrigatório.', 422);
        }

        // Reassign jobs created_by to admin/first user before delete when needed.
        if (hasColumn($pdo, 'jobs', 'created_by')) {
            $newOwner = resolveCreatorId($pdo);
            if ($newOwner !== null) {
                $reassignStmt = $pdo->prepare('UPDATE jobs SET created_by = :new_owner WHERE created_by = :manager_id');
                $reassignStmt->execute([
                    'new_owner' => $newOwner,
                    'manager_id' => $managerId,
                ]);
            }
        }

        $whereRole = '';
        $params = ['id' => $managerId];
        if ($hasRole) {
            $whereRole = ' AND role = :role';
            $params['role'] = 'MANAGER';
        } elseif ($hasRoleId) {
            $whereRole = ' AND role_id = :role_id';
            $params['role_id'] = 2;
        }

        $deleted = false;
        try {
            $deleteStmt = $pdo->prepare('DELETE FROM users WHERE id = :id' . $whereRole);
            $deleteStmt->execute($params);
            $deleted = $deleteStmt->rowCount() > 0;
        } catch (PDOException $exception) {
            if (!$hasIsActive) {
                throw $exception;
            }
        }

        // Fallback: soft delete when physical delete is blocked by FK constraints.
        if (!$deleted && $hasIsActive) {
            $softStmt = $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = :id' . $whereRole);
            $softStmt->execute($params);
        }

        logAuditEvent(
            $pdo,
            'MANAGER_DELETED',
            'USER',
            (string) $managerId,
            $actorId,
            null,
            ['soft_delete' => !$deleted]
        );

        jsonResponse(['success' => true]);
    }

    apiError('METHOD_NOT_ALLOWED', 'Método não permitido.', 405);
} catch (Throwable $exception) {
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
