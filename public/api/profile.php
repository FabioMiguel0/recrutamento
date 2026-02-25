<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function mapUserPublic(array $row): array
{
    $role = !empty($row['role'])
        ? strtoupper((string) $row['role'])
        : (
            isset($row['role_id'])
                ? match ((int) $row['role_id']) {
                    1 => 'ADMIN',
                    2 => 'MANAGER',
                    default => 'CANDIDATE',
                }
                : 'CANDIDATE'
        );

    return [
        'id' => match ($role) {
            'ADMIN' => 'admin-' . (int) $row['id'],
            'MANAGER' => 'mgr-' . (int) $row['id'],
            default => 'cand-' . (int) $row['id'],
        },
        'name' => (string) ($row['name'] ?? ''),
        'email' => (string) ($row['email'] ?? ''),
        'role' => $role,
        'phone' => (string) ($row['phone'] ?? ''),
        'whatsappOptIn' => isset($row['whatsapp_opt_in']) ? (int) $row['whatsapp_opt_in'] === 1 : false,
        'inAppNotifications' => isset($row['in_app_notifications']) ? (int) $row['in_app_notifications'] === 1 : true,
        'whatsappNotifications' => isset($row['whatsapp_notifications']) ? (int) $row['whatsapp_notifications'] === 1 : false,
        'avatar' => (string) ($row['avatar_data_url'] ?? ''),
        'cvFileName' => (string) ($row['cv_pdf_name'] ?? ''),
        'hasCvPdf' => !empty($row['cv_pdf_name']) || !empty($row['cv_pdf_data']),
        'cvPdfData' => (string) ($row['cv_pdf_data'] ?? ''),
        'biFileName' => (string) ($row['bi_pdf_name'] ?? ''),
        'hasBiPdf' => !empty($row['bi_pdf_name']) || !empty($row['bi_pdf_data']),
        'biPdfData' => (string) ($row['bi_pdf_data'] ?? ''),
        'diplomaFileName' => (string) ($row['diploma_pdf_name'] ?? ''),
        'hasDiplomaPdf' => !empty($row['diploma_pdf_name']) || !empty($row['diploma_pdf_data']),
        'diplomaPdfData' => (string) ($row['diploma_pdf_data'] ?? ''),
    ];
}

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    $authUser = requireAuthenticatedUser($pdo, ['ADMIN', 'MANAGER', 'GESTOR', 'CANDIDATE']);
    $actorId = (int) $authUser['id'];
    $actorRole = normalizeAuthRole((string) $authUser['role']);

    $hasPhone = hasColumn($pdo, 'users', 'phone');
    $hasWhatsapp = hasColumn($pdo, 'users', 'whatsapp_opt_in');
    $hasInApp = hasColumn($pdo, 'users', 'in_app_notifications');
    $hasWhatsappNotifications = hasColumn($pdo, 'users', 'whatsapp_notifications');
    $hasAvatar = hasColumn($pdo, 'users', 'avatar_data_url');
    $hasCvName = hasColumn($pdo, 'users', 'cv_pdf_name');
    $hasCvData = hasColumn($pdo, 'users', 'cv_pdf_data');
    $hasBiName = hasColumn($pdo, 'users', 'bi_pdf_name');
    $hasBiData = hasColumn($pdo, 'users', 'bi_pdf_data');
    $hasDiplomaName = hasColumn($pdo, 'users', 'diploma_pdf_name');
    $hasDiplomaData = hasColumn($pdo, 'users', 'diploma_pdf_data');
    $hasRole = hasColumn($pdo, 'users', 'role');
    $hasRoleId = hasColumn($pdo, 'users', 'role_id');

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $id = parseNumericId((string) ($_GET['id'] ?? ''));
        if ($id <= 0) {
            apiError('PROFILE_ID_REQUIRED', 'id é obrigatório.', 422);
        }
        if ($actorRole !== 'ADMIN' && $id !== $actorId) {
            apiError('PROFILE_READ_FORBIDDEN', 'Acesso negado ao perfil solicitado.', 403);
        }

        $columns = ['id', 'name', 'email'];
        if ($hasRole) {
            $columns[] = 'role';
        }
        if ($hasRoleId) {
            $columns[] = 'role_id';
        }
        if ($hasPhone) {
            $columns[] = 'phone';
        }
        if ($hasWhatsapp) {
            $columns[] = 'whatsapp_opt_in';
        }
        if ($hasInApp) {
            $columns[] = 'in_app_notifications';
        }
        if ($hasWhatsappNotifications) {
            $columns[] = 'whatsapp_notifications';
        }
        if ($hasAvatar) {
            $columns[] = 'avatar_data_url';
        }
        if ($hasCvName) {
            $columns[] = 'cv_pdf_name';
        }
        if ($hasCvData) {
            $columns[] = 'cv_pdf_data';
        }
        if ($hasBiName) {
            $columns[] = 'bi_pdf_name';
        }
        if ($hasBiData) {
            $columns[] = 'bi_pdf_data';
        }
        if ($hasDiplomaName) {
            $columns[] = 'diploma_pdf_name';
        }
        if ($hasDiplomaData) {
            $columns[] = 'diploma_pdf_data';
        }

        $stmt = $pdo->prepare('SELECT ' . implode(', ', $columns) . ' FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if (!$row) {
            apiError('USER_NOT_FOUND', 'Utilizador não encontrado.', 404);
        }

        jsonResponse(['user' => mapUserPublic($row)]);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        $payload = readJsonInput();
        $id = parseNumericId((string) ($payload['id'] ?? ''));
        if ($id <= 0) {
            apiError('PROFILE_ID_REQUIRED', 'id é obrigatório.', 422);
        }
        if ($actorRole !== 'ADMIN' && $id !== $actorId) {
            apiError('PROFILE_UPDATE_FORBIDDEN', 'Acesso negado para editar este perfil.', 403);
        }

        $updates = [];
        $params = ['id' => $id];

        if (array_key_exists('name', $payload)) {
            $updates[] = 'name = :name';
            $params['name'] = trim((string) $payload['name']);
        }
        if (array_key_exists('email', $payload)) {
            $updates[] = 'email = :email';
            $params['email'] = strtolower(trim((string) $payload['email']));
        }
        if ($hasPhone && array_key_exists('phone', $payload)) {
            $updates[] = 'phone = :phone';
            $params['phone'] = trim((string) $payload['phone']);
        }
        if ($hasWhatsapp && array_key_exists('whatsappOptIn', $payload)) {
            $updates[] = 'whatsapp_opt_in = :whatsapp_opt_in';
            $params['whatsapp_opt_in'] = !empty($payload['whatsappOptIn']) ? 1 : 0;
        }
        if ($hasInApp && array_key_exists('inAppNotifications', $payload)) {
            $updates[] = 'in_app_notifications = :in_app_notifications';
            $params['in_app_notifications'] = !empty($payload['inAppNotifications']) ? 1 : 0;
        }
        if ($hasWhatsappNotifications && array_key_exists('whatsappNotifications', $payload)) {
            $updates[] = 'whatsapp_notifications = :whatsapp_notifications';
            $params['whatsapp_notifications'] = !empty($payload['whatsappNotifications']) ? 1 : 0;
        }
        if ($hasAvatar && array_key_exists('avatar', $payload)) {
            $avatar = trim((string) $payload['avatar']);
            if ($avatar !== '' && !str_starts_with($avatar, 'data:image/')) {
                apiError('PROFILE_AVATAR_INVALID', 'Formato de imagem inválido para avatar.', 422);
            }
            $updates[] = 'avatar_data_url = :avatar_data_url';
            $params['avatar_data_url'] = $avatar !== '' ? $avatar : null;
        }
        if (($hasCvData || $hasCvName) && array_key_exists('cvPdfDataUrl', $payload)) {
            $cvData = trim((string) $payload['cvPdfDataUrl']);
            $cvName = trim((string) ($payload['cvPdfName'] ?? 'curriculo.pdf'));
            if ($cvData !== '') {
                validatePdfDataUrl(
                    $cvData,
                    $cvName !== '' ? $cvName : 'curriculo.pdf',
                    'Currículo'
                );
            }
            if ($hasCvData) {
                $updates[] = 'cv_pdf_data = :cv_pdf_data';
                $params['cv_pdf_data'] = $cvData !== '' ? $cvData : null;
            }
            if ($hasCvName) {
                $updates[] = 'cv_pdf_name = :cv_pdf_name';
                $params['cv_pdf_name'] = $cvData !== '' ? ($cvName !== '' ? $cvName : 'curriculo.pdf') : null;
            }
        }
        if (($hasBiData || $hasBiName) && array_key_exists('biPdfDataUrl', $payload)) {
            $biData = trim((string) $payload['biPdfDataUrl']);
            $biName = trim((string) ($payload['biPdfName'] ?? 'bi.pdf'));
            if ($biData !== '') {
                validatePdfDataUrl(
                    $biData,
                    $biName !== '' ? $biName : 'bi.pdf',
                    'Documento BI'
                );
            }
            if ($hasBiData) {
                $updates[] = 'bi_pdf_data = :bi_pdf_data';
                $params['bi_pdf_data'] = $biData !== '' ? $biData : null;
            }
            if ($hasBiName) {
                $updates[] = 'bi_pdf_name = :bi_pdf_name';
                $params['bi_pdf_name'] = $biData !== '' ? ($biName !== '' ? $biName : 'bi.pdf') : null;
            }
        }
        if (($hasDiplomaData || $hasDiplomaName) && array_key_exists('diplomaPdfDataUrl', $payload)) {
            $diplomaData = trim((string) $payload['diplomaPdfDataUrl']);
            $diplomaName = trim((string) ($payload['diplomaPdfName'] ?? 'diploma.pdf'));
            if ($diplomaData !== '') {
                validatePdfDataUrl(
                    $diplomaData,
                    $diplomaName !== '' ? $diplomaName : 'diploma.pdf',
                    'Certificado'
                );
            }
            if ($hasDiplomaData) {
                $updates[] = 'diploma_pdf_data = :diploma_pdf_data';
                $params['diploma_pdf_data'] = $diplomaData !== '' ? $diplomaData : null;
            }
            if ($hasDiplomaName) {
                $updates[] = 'diploma_pdf_name = :diploma_pdf_name';
                $params['diploma_pdf_name'] = $diplomaData !== '' ? ($diplomaName !== '' ? $diplomaName : 'diploma.pdf') : null;
            }
        }

        if ($updates === []) {
            apiError('PROFILE_UPDATE_FIELDS_REQUIRED', 'Nenhum campo válido enviado.', 422);
        }

        $stmt = $pdo->prepare('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = :id');
        $stmt->execute($params);

        $columns = ['id', 'name', 'email'];
        if ($hasRole) {
            $columns[] = 'role';
        }
        if ($hasRoleId) {
            $columns[] = 'role_id';
        }
        if ($hasPhone) {
            $columns[] = 'phone';
        }
        if ($hasWhatsapp) {
            $columns[] = 'whatsapp_opt_in';
        }
        if ($hasInApp) {
            $columns[] = 'in_app_notifications';
        }
        if ($hasWhatsappNotifications) {
            $columns[] = 'whatsapp_notifications';
        }
        if ($hasAvatar) {
            $columns[] = 'avatar_data_url';
        }
        if ($hasCvName) {
            $columns[] = 'cv_pdf_name';
        }
        if ($hasCvData) {
            $columns[] = 'cv_pdf_data';
        }
        if ($hasBiName) {
            $columns[] = 'bi_pdf_name';
        }
        if ($hasBiData) {
            $columns[] = 'bi_pdf_data';
        }
        if ($hasDiplomaName) {
            $columns[] = 'diploma_pdf_name';
        }
        if ($hasDiplomaData) {
            $columns[] = 'diploma_pdf_data';
        }

        $select = $pdo->prepare('SELECT ' . implode(', ', $columns) . ' FROM users WHERE id = :id LIMIT 1');
        $select->execute(['id' => $id]);
        $row = $select->fetch();

        if (!$row) {
            apiError('USER_NOT_FOUND', 'Utilizador não encontrado.', 404);
        }

        logAuditEvent(
            $pdo,
            'CANDIDATE_PROFILE_UPDATED',
            'USER',
            (string) $id,
            $actorId
        );

        jsonResponse(['user' => mapUserPublic($row)]);
    }

    apiError('METHOD_NOT_ALLOWED', 'Método não permitido.', 405);
} catch (Throwable $exception) {
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
