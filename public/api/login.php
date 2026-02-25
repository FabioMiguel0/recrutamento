<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod(['POST']);

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);

    $hasPasswordHash = hasColumn($pdo, 'users', 'password_hash');
    $hasLegacyPassword = hasColumn($pdo, 'users', 'password');
    $hasRoleId = hasColumn($pdo, 'users', 'role_id');
    $hasRole = hasColumn($pdo, 'users', 'role');
    $hasIsActive = hasColumn($pdo, 'users', 'is_active');
    $hasRestrictions = hasColumn($pdo, 'users', 'manager_restrictions_json');

    $payload = readJsonInput();
    $mode = strtoupper((string) ($payload['mode'] ?? 'LOGIN'));
    $email = strtolower(trim((string) ($payload['email'] ?? '')));
    $password = (string) ($payload['password'] ?? '');
    $name = trim((string) ($payload['name'] ?? ''));
    $phone = trim((string) ($payload['phone'] ?? ''));

    if ($email === '' || $password === '') {
        apiError('AUTH_MISSING_CREDENTIALS', 'Email e senha são obrigatórios.', 422);
    }

    if ($mode === 'REGISTER') {
        if ($name === '') {
            apiError('REGISTER_NAME_REQUIRED', 'Nome é obrigatório no cadastro.', 422);
        }
        if ($phone === '') {
            apiError('REGISTER_PHONE_REQUIRED', 'Telefone é obrigatório no cadastro.', 422);
        }

        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $checkStmt->execute(['email' => $email]);
        if ($checkStmt->fetch()) {
            apiError('REGISTER_EMAIL_EXISTS', 'Já existe uma conta com este email.', 409);
        }

        $columns = ['name', 'email'];
        if ($hasPasswordHash) {
            $columns[] = 'password_hash';
        }
        if ($hasRole) {
            $columns[] = 'role';
        }
        if ($hasLegacyPassword) {
            $columns[] = 'password';
        }
        if ($hasRoleId) {
            $columns[] = 'role_id';
        }
        if ($hasIsActive) {
            $columns[] = 'is_active';
        }
        if (hasColumn($pdo, 'users', 'phone')) {
            $columns[] = 'phone';
        }
        if (hasColumn($pdo, 'users', 'whatsapp_opt_in')) {
            $columns[] = 'whatsapp_opt_in';
        }
        if (hasColumn($pdo, 'users', 'in_app_notifications')) {
            $columns[] = 'in_app_notifications';
        }
        if (hasColumn($pdo, 'users', 'whatsapp_notifications')) {
            $columns[] = 'whatsapp_notifications';
        }

        $placeholders = array_map(static fn(string $column): string => ':' . $column, $columns);
        $insertStmt = $pdo->prepare('INSERT INTO users (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')');

        $params = [
            'name' => $name,
            'email' => $email,
        ];
        if ($hasPasswordHash) {
            $params['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        if ($hasRole) {
            $params['role'] = 'CANDIDATE';
        }
        if ($hasLegacyPassword) {
            $params['password'] = $password;
        }
        if ($hasRoleId) {
            $params['role_id'] = 3;
        }
        if ($hasIsActive) {
            $params['is_active'] = 1;
        }
        if (hasColumn($pdo, 'users', 'phone')) {
            $params['phone'] = $phone;
        }
        if (hasColumn($pdo, 'users', 'whatsapp_opt_in')) {
            $params['whatsapp_opt_in'] = 0;
        }
        if (hasColumn($pdo, 'users', 'in_app_notifications')) {
            $params['in_app_notifications'] = 1;
        }
        if (hasColumn($pdo, 'users', 'whatsapp_notifications')) {
            $params['whatsapp_notifications'] = 0;
        }

        $insertStmt->execute($params);

        $userId = (int) $pdo->lastInsertId();
        $issuedToken = issueAccessToken($pdo, $userId);
        logAuditEvent(
            $pdo,
            'CANDIDATE_REGISTERED',
            'USER',
            (string) $userId,
            $userId,
            $email,
            ['role' => 'CANDIDATE', 'email' => $email]
        );

        jsonResponse([
            'user' => [
                'id' => 'cand-' . $userId,
                'name' => $name,
                'email' => $email,
                'role' => 'CANDIDATE',
                'phone' => $phone,
                'whatsappOptIn' => false,
                'inAppNotifications' => true,
                'whatsappNotifications' => false,
                'avatar' => '',
                'cvFileName' => '',
                'hasCvPdf' => false,
            ],
            'token' => $issuedToken['token'],
            'tokenType' => 'Bearer',
            'expiresAt' => $issuedToken['expiresAt'],
        ], 201);
    }

    $passwordSelect = $hasLegacyPassword ? ', password' : '';
    $roleIdSelect = $hasRoleId ? ', role_id' : '';
    $isActiveSelect = $hasIsActive ? ', is_active' : '';
    $restrictionsSelect = $hasRestrictions ? ', manager_restrictions_json' : '';
    $phoneSelect = hasColumn($pdo, 'users', 'phone') ? ', phone' : '';
    $whatsappSelect = hasColumn($pdo, 'users', 'whatsapp_opt_in') ? ', whatsapp_opt_in' : '';
    $inAppSelect = hasColumn($pdo, 'users', 'in_app_notifications') ? ', in_app_notifications' : '';
    $whatsappNotifSelect = hasColumn($pdo, 'users', 'whatsapp_notifications') ? ', whatsapp_notifications' : '';
    $avatarSelect = hasColumn($pdo, 'users', 'avatar_data_url') ? ', avatar_data_url' : '';
    $cvNameSelect = hasColumn($pdo, 'users', 'cv_pdf_name') ? ', cv_pdf_name' : '';
    $cvDataSelect = hasColumn($pdo, 'users', 'cv_pdf_data') ? ', cv_pdf_data' : '';

    $baseSelect = 'SELECT id, name, email';
    if ($hasPasswordHash) {
        $baseSelect .= ', password_hash';
    }
    if ($hasRole) {
        $baseSelect .= ', role';
    }

    $stmt = $pdo->prepare(
        $baseSelect . $passwordSelect . $roleIdSelect . $isActiveSelect . $restrictionsSelect .
        $phoneSelect . $whatsappSelect . $inAppSelect . $whatsappNotifSelect . $avatarSelect . $cvNameSelect . $cvDataSelect .
        ' FROM users WHERE email = :email LIMIT 1'
    );
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    if (!$user) {
        logAuditEvent(
            $pdo,
            'LOGIN_FAILED',
            'USER',
            null,
            null,
            $email !== '' ? $email : null,
            ['reason' => 'user_not_found']
        );
        apiError('AUTH_INVALID_CREDENTIALS', 'Credenciais inválidas.', 401);
    }

    $isPasswordValid = false;
    if (
        isset($user['password_hash']) &&
        !empty($user['password_hash']) &&
        (password_verify($password, (string) $user['password_hash']) || hash_equals((string) $user['password_hash'], $password))
    ) {
        $isPasswordValid = true;
    } elseif (!empty($user['password'])) {
        $storedLegacy = (string) $user['password'];
        $isPasswordValid = password_verify($password, $storedLegacy) || hash_equals($storedLegacy, $password);
    }

    if (!$isPasswordValid) {
        logAuditEvent(
            $pdo,
            'LOGIN_FAILED',
            'USER',
            isset($user['id']) ? (string) ((int) $user['id']) : null,
            isset($user['id']) ? (int) $user['id'] : null,
            (string) ($user['email'] ?? $email),
            ['reason' => 'invalid_password']
        );
        apiError('AUTH_INVALID_CREDENTIALS', 'Credenciais inválidas.', 401);
    }

    if ($hasIsActive && isset($user['is_active']) && (int) $user['is_active'] !== 1) {
        logAuditEvent(
            $pdo,
            'LOGIN_BLOCKED',
            'USER',
            (string) ((int) $user['id']),
            (int) $user['id'],
            (string) $user['email'],
            ['reason' => 'inactive']
        );
        apiError('AUTH_ACCOUNT_INACTIVE', 'Conta desativada.', 403);
    }

    $role = 'CANDIDATE';
    if (!empty($user['role'])) {
        $role = strtoupper((string) $user['role']);
    } elseif ($hasRoleId && isset($user['role_id'])) {
        $role = match ((int) $user['role_id']) {
            1 => 'ADMIN',
            2 => 'MANAGER',
            default => 'CANDIDATE',
        };
    }

    $responseUser = [
        'id' => match ($role) {
            'ADMIN' => 'admin-' . (int) $user['id'],
            'MANAGER' => 'mgr-' . (int) $user['id'],
            default => 'cand-' . (int) $user['id'],
        },
        'name' => (string) $user['name'],
        'email' => (string) $user['email'],
        'role' => $role,
    ];

    if ($role === 'MANAGER') {
        $responseUser['restrictions'] = parseManagerRestrictions($hasRestrictions ? (string) ($user['manager_restrictions_json'] ?? '') : null);
    }

    $responseUser['phone'] = (string) ($user['phone'] ?? '');
    $responseUser['whatsappOptIn'] = isset($user['whatsapp_opt_in']) ? (int) $user['whatsapp_opt_in'] === 1 : false;
    $responseUser['inAppNotifications'] = isset($user['in_app_notifications']) ? (int) $user['in_app_notifications'] === 1 : true;
    $responseUser['whatsappNotifications'] = isset($user['whatsapp_notifications']) ? (int) $user['whatsapp_notifications'] === 1 : false;
    $responseUser['avatar'] = (string) ($user['avatar_data_url'] ?? '');
    $responseUser['cvFileName'] = (string) ($user['cv_pdf_name'] ?? '');
    $responseUser['hasCvPdf'] = !empty($user['cv_pdf_name']) || !empty($user['cv_pdf_data']);
    $issuedToken = issueAccessToken($pdo, (int) $user['id']);

    logAuditEvent(
        $pdo,
        'LOGIN_SUCCESS',
        'USER',
        (string) ((int) $user['id']),
        (int) $user['id'],
        (string) $user['email'],
        ['role' => $role]
    );

    if (hasColumn($pdo, 'users', 'last_seen_at')) {
        try {
            $touchStmt = $pdo->prepare('UPDATE users SET last_seen_at = NOW() WHERE id = :id');
            $touchStmt->execute(['id' => (int) $user['id']]);
        } catch (Throwable $exception) {
            // Não bloquear login por falha de atualização de presença.
        }
    }

    jsonResponse([
        'user' => $responseUser,
        'token' => $issuedToken['token'],
        'tokenType' => 'Bearer',
        'expiresAt' => $issuedToken['expiresAt'],
    ]);
} catch (Throwable $exception) {
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
