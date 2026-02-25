<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
$frontendOrigin = getenv('APP_FRONTEND_ORIGIN') ?: '*';
header('Access-Control-Allow-Origin: ' . $frontendOrigin);
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../app/config/Database.php';

loadEnvFile(__DIR__ . '/../../app/.env');

function jsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function apiError(string $code, string $message, int $statusCode = 400, array $details = []): never
{
    $payload = [
        'ok' => false,
        'error' => [
            'code' => strtoupper(trim($code)),
            'message' => $message,
        ],
    ];

    if ($details !== []) {
        $payload['error']['details'] = $details;
    }

    jsonResponse($payload, $statusCode);
}

function loadEnvFile(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $trimmed, 2);
        $key = trim($key);
        $value = trim($value);

        if ($key === '') {
            continue;
        }

        $_ENV[$key] = $value;
        putenv($key . '=' . $value);
    }
}

function readJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        apiError('INVALID_JSON', 'JSON inválido.', 400);
    }

    return $data;
}

function requireMethod(array $allowedMethods): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowedMethods, true)) {
        apiError('METHOD_NOT_ALLOWED', 'Método não permitido.', 405);
    }
}

function formatUserId(array $user): string
{
    $role = strtoupper((string) ($user['role'] ?? 'CANDIDATE'));
    $id = (int) ($user['id'] ?? 0);

    return match ($role) {
        'ADMIN' => 'admin-' . $id,
        'MANAGER' => 'mgr-' . $id,
        default => 'cand-' . $id,
    };
}

function parseNumericId(string $publicId): int
{
    if (preg_match('/(\d+)$/', $publicId, $matches) === 1) {
        return (int) $matches[1];
    }

    return (int) $publicId;
}

function formatJobRow(array $row): array
{
    $requirements = [];
    if (!empty($row['requirements_json'])) {
        $decoded = json_decode((string) $row['requirements_json'], true);
        if (is_array($decoded)) {
            $requirements = $decoded;
        }
    }

    $legacyIsActive = isset($row['is_active']) ? (int) $row['is_active'] : null;
    $resolvedStatus = isset($row['status'])
        ? (string) $row['status']
        : ($legacyIsActive === 1 ? 'OPEN' : 'ARCHIVED');

    return [
        'id' => 'job-' . (int) ($row['id'] ?? 0),
        'title' => (string) ($row['title'] ?? 'Sem título'),
        'department' => (string) ($row['department'] ?? ($row['location'] ?? 'Geral')),
        'description' => (string) ($row['description'] ?? ''),
        'requirements' => $requirements,
        'status' => $resolvedStatus,
        'createdAt' => isset($row['created_at']) ? date(DATE_ATOM, strtotime((string) $row['created_at'])) : date(DATE_ATOM),
        'deadline' => (string) ($row['deadline'] ?? ''),
        'testId' => (string) ($row['test_id'] ?? ''),
    ];
}

function formatApplicationRow(array $row): array
{
    $cvValue = '';
    if (!empty($row['doc_cv_url'])) {
        $cvValue = (string) $row['doc_cv_url'];
    } elseif (isset($row['cv_url'])) {
        $cvValue = (string) $row['cv_url'];
    } elseif (isset($row['cv'])) {
        $cvValue = (string) $row['cv'];
    } elseif (isset($row['resume_url'])) {
        $cvValue = (string) $row['resume_url'];
    }
    if (
        (!str_starts_with($cvValue, 'data:application/pdf') || $cvValue === '') &&
        isset($row['candidate_cv_pdf_data']) &&
        str_starts_with((string) $row['candidate_cv_pdf_data'], 'data:application/pdf')
    ) {
        $cvValue = (string) $row['candidate_cv_pdf_data'];
    }

    return [
        'id' => 'app-' . (int) $row['id'],
        'jobId' => 'job-' . (int) $row['job_id'],
        'candidateId' => 'cand-' . (int) $row['candidate_id'],
        'candidateName' => isset($row['candidate_name']) ? (string) $row['candidate_name'] : null,
        'candidateEmail' => isset($row['candidate_email']) ? (string) $row['candidate_email'] : null,
        'status' => isset($row['status']) ? (string) $row['status'] : 'PENDING_CV',
        'appliedAt' => !empty($row['created_at']) ? date(DATE_ATOM, strtotime((string) $row['created_at'])) : date(DATE_ATOM),
        'cvUrl' => $cvValue,
        'cvFileName' => isset($row['doc_cv_file_name']) ? (string) $row['doc_cv_file_name'] : null,
        'biUrl' => isset($row['doc_bi_url']) ? (string) $row['doc_bi_url'] : null,
        'biFileName' => isset($row['doc_bi_file_name']) ? (string) $row['doc_bi_file_name'] : null,
        'diplomaUrl' => isset($row['doc_diploma_url']) ? (string) $row['doc_diploma_url'] : null,
        'diplomaFileName' => isset($row['doc_diploma_file_name']) ? (string) $row['doc_diploma_file_name'] : null,
        'testScore' => isset($row['test_score']) ? (int) $row['test_score'] : null,
        'testCompletedAt' => !empty($row['test_completed_at']) ? date(DATE_ATOM, strtotime((string) $row['test_completed_at'])) : null,
        'interviewDate' => !empty($row['interview_date']) ? date(DATE_ATOM, strtotime((string) $row['interview_date'])) : null,
        'feedback' => isset($row['feedback']) ? (string) $row['feedback'] : null,
    ];
}

function formatAuditLogRow(array $row): array
{
    $actorName = trim((string) ($row['actor_name'] ?? ''));
    if ($actorName === '') {
        $actorName = trim((string) ($row['actor_email'] ?? ''));
    }
    if ($actorName === '') {
        $actorName = 'Sistema';
    }

    return [
        'id' => 'log-' . (int) ($row['id'] ?? 0),
        'actorId' => isset($row['actor_user_id']) ? (int) $row['actor_user_id'] : null,
        'actorName' => $actorName,
        'action' => (string) ($row['action'] ?? ''),
        'entityType' => (string) ($row['entity_type'] ?? ''),
        'entityId' => (string) ($row['entity_id'] ?? ''),
        'details' => (string) ($row['details_json'] ?? ''),
        'createdAt' => isset($row['created_at']) ? date(DATE_ATOM, strtotime((string) $row['created_at'])) : date(DATE_ATOM),
    ];
}

function initializeDatabase(PDO $pdo): void
{
    try {
        $usersIdType = getColumnTypeDefinition($pdo, 'users', 'id') ?? 'BIGINT UNSIGNED';
        $applicationsIdType = getColumnTypeDefinition($pdo, 'applications', 'id') ?? 'BIGINT UNSIGNED';

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('ADMIN','MANAGER','CANDIDATE') NOT NULL DEFAULT 'CANDIDATE',
            manager_restrictions_json TEXT NULL,
            phone VARCHAR(40) NULL,
            whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0,
            in_app_notifications TINYINT(1) NOT NULL DEFAULT 1,
            whatsapp_notifications TINYINT(1) NOT NULL DEFAULT 0,
            avatar_data_url LONGTEXT NULL,
            cv_pdf_name VARCHAR(255) NULL,
            cv_pdf_data LONGTEXT NULL,
            bi_pdf_name VARCHAR(255) NULL,
            bi_pdf_data LONGTEXT NULL,
            diploma_pdf_name VARCHAR(255) NULL,
            diploma_pdf_data LONGTEXT NULL,
            last_seen_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    if (!hasColumn($pdo, 'users', 'manager_restrictions_json')) {
        try {
            $pdo->exec('ALTER TABLE users ADD COLUMN manager_restrictions_json TEXT NULL');
        } catch (Throwable $exception) {
            // Legacy schemas may block ALTER with restrictive permissions.
        }
    }

    // Legacy compatibility: some old schemas used short columns and break registration/login.
    try {
        if (hasColumn($pdo, 'users', 'email')) {
            $pdo->exec('ALTER TABLE users MODIFY COLUMN email VARCHAR(190) NOT NULL');
        }
        if (hasColumn($pdo, 'users', 'name')) {
            $pdo->exec('ALTER TABLE users MODIFY COLUMN name VARCHAR(150) NOT NULL');
        }
        if (hasColumn($pdo, 'users', 'password')) {
            $pdo->exec('ALTER TABLE users MODIFY COLUMN password VARCHAR(255) NULL');
        }
        if (hasColumn($pdo, 'users', 'password_hash')) {
            $pdo->exec('ALTER TABLE users MODIFY COLUMN password_hash VARCHAR(255) NOT NULL');
        }
        if (!hasColumn($pdo, 'users', 'phone')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN phone VARCHAR(40) NULL');
        }
        if (!hasColumn($pdo, 'users', 'whatsapp_opt_in')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!hasColumn($pdo, 'users', 'in_app_notifications')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN in_app_notifications TINYINT(1) NOT NULL DEFAULT 1');
        }
        if (!hasColumn($pdo, 'users', 'whatsapp_notifications')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN whatsapp_notifications TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!hasColumn($pdo, 'users', 'avatar_data_url')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN avatar_data_url LONGTEXT NULL');
        }
        if (!hasColumn($pdo, 'users', 'cv_pdf_name')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN cv_pdf_name VARCHAR(255) NULL');
        }
        if (!hasColumn($pdo, 'users', 'cv_pdf_data')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN cv_pdf_data LONGTEXT NULL');
        }
        if (!hasColumn($pdo, 'users', 'bi_pdf_name')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN bi_pdf_name VARCHAR(255) NULL');
        }
        if (!hasColumn($pdo, 'users', 'bi_pdf_data')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN bi_pdf_data LONGTEXT NULL');
        }
        if (!hasColumn($pdo, 'users', 'diploma_pdf_name')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN diploma_pdf_name VARCHAR(255) NULL');
        }
        if (!hasColumn($pdo, 'users', 'diploma_pdf_data')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN diploma_pdf_data LONGTEXT NULL');
        }
        if (!hasColumn($pdo, 'users', 'last_seen_at')) {
            $pdo->exec('ALTER TABLE users ADD COLUMN last_seen_at DATETIME NULL');
        }
    } catch (Throwable $exception) {
        // Keep API operational even if user has no ALTER privilege.
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS jobs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(190) NOT NULL,
            department VARCHAR(190) NOT NULL,
            description TEXT NOT NULL,
            requirements_json TEXT NULL,
            status ENUM('OPEN','PAUSED','ARCHIVED') NOT NULL DEFAULT 'OPEN',
            deadline DATE NULL,
            test_id VARCHAR(64) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS applications (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            job_id BIGINT UNSIGNED NOT NULL,
            candidate_id BIGINT UNSIGNED NOT NULL,
            status ENUM('PENDING_CV','DOCUMENTS_APPROVED','DOCUMENTS_REJECTED','PENDING_TEST','TEST_IN_PROGRESS','PENDING_REVIEW','APPROVED_FOR_INTERVIEW','INTERVIEWED','REJECTED','HIRED') NOT NULL DEFAULT 'PENDING_CV',
            cv_url LONGTEXT NOT NULL,
            test_score INT NULL,
            test_completed_at DATETIME NULL,
            interview_date DATETIME NULL,
            feedback TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_candidate_per_job (job_id, candidate_id),
            CONSTRAINT fk_application_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
            CONSTRAINT fk_application_candidate FOREIGN KEY (candidate_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS online_tests (
            id VARCHAR(64) PRIMARY KEY,
            title VARCHAR(190) NOT NULL,
            time_limit_minutes INT NOT NULL,
            min_pass_score INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS application_documents (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            application_id {$applicationsIdType} NOT NULL,
            document_type ENUM('CV','BI','DIPLOMA','OTHER') NOT NULL,
            file_name VARCHAR(255) NULL,
            file_data LONGTEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_application_documents_application (application_id),
            UNIQUE KEY uniq_application_document_type (application_id, document_type),
            CONSTRAINT fk_application_documents_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS online_test_questions (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                test_id VARCHAR(64) NOT NULL,
                public_id VARCHAR(64) NOT NULL,
                question_order INT NOT NULL DEFAULT 0,
                question_text TEXT NOT NULL,
                question_type ENUM('MULTIPLE_CHOICE','TRUE_FALSE','DISCURSIVE') NOT NULL DEFAULT 'TRUE_FALSE',
                options_json TEXT NULL,
                correct_answer VARCHAR(255) NULL,
                points INT NOT NULL DEFAULT 10,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_test_questions_test (test_id),
                FOREIGN KEY (test_id) REFERENCES online_tests(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $exception) {
        // Ambientes legados podem ter conflito de nome de FK nesta criação.
        // Não interromper inicialização do restante sistema.
    }

    // Legacy compatibility for applications table variants.
    try {
        if (!hasColumn($pdo, 'applications', 'created_at')) {
            $pdo->exec('ALTER TABLE applications ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
        }
        if (!hasColumn($pdo, 'applications', 'updated_at')) {
            $pdo->exec('ALTER TABLE applications ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
        }
        if (!hasColumn($pdo, 'applications', 'cv_url')) {
            $pdo->exec('ALTER TABLE applications ADD COLUMN cv_url LONGTEXT NULL');
        } else {
            $pdo->exec('ALTER TABLE applications MODIFY COLUMN cv_url LONGTEXT NULL');
        }
        if (!hasColumn($pdo, 'applications', 'status')) {
            $pdo->exec("ALTER TABLE applications ADD COLUMN status VARCHAR(64) NOT NULL DEFAULT 'PENDING_CV'");
        }
        if (hasColumn($pdo, 'applications', 'status')) {
            $pdo->exec("ALTER TABLE applications MODIFY COLUMN status ENUM('PENDING_CV','DOCUMENTS_APPROVED','DOCUMENTS_REJECTED','PENDING_TEST','TEST_IN_PROGRESS','PENDING_REVIEW','APPROVED_FOR_INTERVIEW','INTERVIEWED','REJECTED','HIRED') NOT NULL DEFAULT 'PENDING_CV'");
        }
        if (!hasColumn($pdo, 'applications', 'test_score')) {
            $pdo->exec('ALTER TABLE applications ADD COLUMN test_score INT NULL');
        }
        if (!hasColumn($pdo, 'applications', 'test_completed_at')) {
            $pdo->exec('ALTER TABLE applications ADD COLUMN test_completed_at DATETIME NULL');
        }
        if (!hasColumn($pdo, 'applications', 'interview_date')) {
            $pdo->exec('ALTER TABLE applications ADD COLUMN interview_date DATETIME NULL');
        }
        if (!hasColumn($pdo, 'applications', 'feedback')) {
            $pdo->exec('ALTER TABLE applications ADD COLUMN feedback TEXT NULL');
        }
    } catch (Throwable $exception) {
        // Keep API operational even if user has no ALTER privilege.
    }

    // Legacy compatibility: align FK column types before (re)creating constraints.
    try {
        if (hasColumn($pdo, 'application_documents', 'id') && !hasColumn($pdo, 'application_documents', 'application_id')) {
            $pdo->exec('ALTER TABLE application_documents ADD COLUMN application_id ' . $applicationsIdType . ' NULL');
        }
        if (hasColumn($pdo, 'application_documents', 'id') && !hasColumn($pdo, 'application_documents', 'document_type')) {
            $pdo->exec("ALTER TABLE application_documents ADD COLUMN document_type ENUM('CV','BI','DIPLOMA','OTHER') NOT NULL DEFAULT 'OTHER'");
        }
        if (hasColumn($pdo, 'application_documents', 'id') && !hasColumn($pdo, 'application_documents', 'file_name')) {
            $pdo->exec('ALTER TABLE application_documents ADD COLUMN file_name VARCHAR(255) NULL');
        }
        if (hasColumn($pdo, 'application_documents', 'id') && !hasColumn($pdo, 'application_documents', 'file_data')) {
            $pdo->exec('ALTER TABLE application_documents ADD COLUMN file_data LONGTEXT NULL');
        }
        if (hasColumn($pdo, 'application_documents', 'id') && !hasColumn($pdo, 'application_documents', 'created_at')) {
            $pdo->exec('ALTER TABLE application_documents ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
        }

        if (hasColumn($pdo, 'application_documents', 'application_id')) {
            $applicationIdType = getColumnTypeDefinition($pdo, 'applications', 'id');
            if ($applicationIdType !== null) {
                if (foreignKeyExists($pdo, 'application_documents', 'fk_application_documents_application')) {
                    $pdo->exec('ALTER TABLE application_documents DROP FOREIGN KEY fk_application_documents_application');
                }
                $pdo->exec('ALTER TABLE application_documents MODIFY COLUMN application_id ' . $applicationIdType . ' NOT NULL');
                if (!indexExists($pdo, 'application_documents', 'idx_application_documents_application')) {
                    $pdo->exec('ALTER TABLE application_documents ADD INDEX idx_application_documents_application (application_id)');
                }
                if (!indexExists($pdo, 'application_documents', 'uniq_application_document_type')) {
                    $pdo->exec('ALTER TABLE application_documents ADD UNIQUE KEY uniq_application_document_type (application_id, document_type)');
                }
                $pdo->exec(
                    'ALTER TABLE application_documents
                     ADD CONSTRAINT fk_application_documents_application
                     FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE'
                );
            }
        }
    } catch (Throwable $exception) {
        // Keep API operational even if schema permissions are limited.
    }

    try {
        if (hasColumn($pdo, 'api_access_tokens', 'user_id')) {
            $userIdType = getColumnTypeDefinition($pdo, 'users', 'id');
            if ($userIdType !== null) {
                if (foreignKeyExists($pdo, 'api_access_tokens', 'fk_api_tokens_user')) {
                    $pdo->exec('ALTER TABLE api_access_tokens DROP FOREIGN KEY fk_api_tokens_user');
                }
                $pdo->exec('ALTER TABLE api_access_tokens MODIFY COLUMN user_id ' . $userIdType . ' NOT NULL');
                $pdo->exec(
                    'ALTER TABLE api_access_tokens
                     ADD CONSTRAINT fk_api_tokens_user
                     FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE'
                );
            }
        }
    } catch (Throwable $exception) {
        // Keep API operational even if schema permissions are limited.
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            actor_user_id BIGINT UNSIGNED NULL,
            actor_email VARCHAR(190) NULL,
            action VARCHAR(80) NOT NULL,
            entity_type VARCHAR(80) NOT NULL,
            entity_id VARCHAR(80) NULL,
            details_json TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_audit_created_at (created_at),
            KEY idx_audit_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS communication_messages (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sender_public_id VARCHAR(64) NOT NULL,
            recipient_public_id VARCHAR(64) NOT NULL,
            message_text TEXT NOT NULL,
            status ENUM('sent','delivered','read') NOT NULL DEFAULT 'sent',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_comm_sender (sender_public_id),
            KEY idx_comm_recipient (recipient_public_id),
            KEY idx_comm_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS api_access_tokens (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id {$usersIdType} NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            last_used_at DATETIME NULL,
            revoked_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_api_token_hash (token_hash),
            KEY idx_api_tokens_user_id (user_id),
            KEY idx_api_tokens_expires_at (expires_at),
            CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $pdo->exec("DELETE FROM api_access_tokens WHERE revoked_at IS NOT NULL OR expires_at < NOW()");
    } catch (Throwable $exception) {
        // Não bloquear API por limpeza de tokens.
    }

        try {
            seedUsers($pdo);
        } catch (Throwable $exception) {
            // Keep API up even if legacy schema blocks automatic seed.
        }
    } catch (Throwable $exception) {
        error_log('initializeDatabase warning: ' . $exception->getMessage());
    }
}

function seedUsers(PDO $pdo): void
{
    $users = [
        ['Administrador Darcan', 'admin@darcan.com', '123456', 'ADMIN'],
    ];

    $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $hasPasswordHash = hasColumn($pdo, 'users', 'password_hash');
    $hasRole = hasColumn($pdo, 'users', 'role');
    $hasLegacyPassword = hasColumn($pdo, 'users', 'password');
    $hasRoleId = hasColumn($pdo, 'users', 'role_id');
    $hasIsActive = hasColumn($pdo, 'users', 'is_active');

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

    $placeholders = array_map(static fn(string $c): string => ':' . $c, $columns);
    $insertStmt = $pdo->prepare(
        'INSERT INTO users (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')'
    );

    foreach ($users as [$name, $email, $password, $role]) {
        $checkStmt->execute(['email' => $email]);
        $exists = $checkStmt->fetch();
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        if ($exists) {
            $updates = ['name = :name'];
            $updateParams = ['name' => $name, 'id' => (int) $exists['id']];

            if ($hasPasswordHash) {
                $updates[] = 'password_hash = :password_hash';
                $updateParams['password_hash'] = $passwordHash;
            }
            if ($hasLegacyPassword) {
                $updates[] = 'password = :password';
                $updateParams['password'] = $password;
            }
            if ($hasRole) {
                $updates[] = 'role = :role';
                $updateParams['role'] = $role;
            }
            if ($hasRoleId) {
                $updates[] = 'role_id = :role_id';
                $updateParams['role_id'] = match ($role) {
                    'ADMIN' => 1,
                    'MANAGER' => 2,
                    default => 3,
                };
            }
            if ($hasIsActive) {
                $updates[] = 'is_active = :is_active';
                $updateParams['is_active'] = 1;
            }

            if ($updates !== []) {
                $updateStmt = $pdo->prepare('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = :id');
                $updateStmt->execute($updateParams);
            }
            continue;
        }

        $insertParams = [
            'name' => $name,
            'email' => $email,
        ];
        if ($hasPasswordHash) {
            $insertParams['password_hash'] = $passwordHash;
        }
        if ($hasRole) {
            $insertParams['role'] = $role;
        }
        if ($hasLegacyPassword) {
            $insertParams['password'] = $password;
        }
        if ($hasRoleId) {
            $insertParams['role_id'] = match ($role) {
                'ADMIN' => 1,
                'MANAGER' => 2,
                default => 3,
            };
        }
        if ($hasIsActive) {
            $insertParams['is_active'] = 1;
        }

        $insertStmt->execute($insertParams);
    }
}

function logAuditEvent(
    PDO $pdo,
    string $action,
    string $entityType,
    ?string $entityId = null,
    ?int $actorUserId = null,
    ?string $actorEmail = null,
    ?array $details = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (actor_user_id, actor_email, action, entity_type, entity_id, details_json)
             VALUES (:actor_user_id, :actor_email, :action, :entity_type, :entity_id, :details_json)'
        );
        $stmt->execute([
            'actor_user_id' => $actorUserId,
            'actor_email' => $actorEmail,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'details_json' => $details !== null ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ]);
    } catch (Throwable $exception) {
        // Logs should never break primary API actions.
    }
}

function normalizeAuthRole(string $role): string
{
    $value = strtoupper(trim($role));
    if ($value === 'GESTOR') {
        return 'MANAGER';
    }
    return $value;
}

function getBearerTokenFromRequest(): ?string
{
    $headerValue = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $headerValue = (string) $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $headerValue = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (function_exists('getallheaders')) {
        $headers = getallheaders();
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'authorization') {
                $headerValue = (string) $value;
                break;
            }
        }
    }

    if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $headerValue, $matches) === 1) {
        $token = trim((string) ($matches[1] ?? ''));
        return $token !== '' ? $token : null;
    }

    return null;
}

function getAccessTokenTtlSeconds(): int
{
    $raw = trim((string) (getenv('ACCESS_TOKEN_TTL_SECONDS') ?: ($_ENV['ACCESS_TOKEN_TTL_SECONDS'] ?? '86400')));
    if ($raw === '' || !ctype_digit($raw)) {
        return 86400;
    }
    $ttl = (int) $raw;
    if ($ttl < 300) {
        return 300;
    }
    if ($ttl > 2592000) {
        return 2592000;
    }
    return $ttl;
}

function issueAccessToken(PDO $pdo, int $userId, ?int $ttlSeconds = null): array
{
    $ttl = $ttlSeconds ?? getAccessTokenTtlSeconds();
    $plainToken = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    $tokenHash = hash('sha256', $plainToken);
    $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

    $stmt = $pdo->prepare(
        'INSERT INTO api_access_tokens (user_id, token_hash, expires_at, last_used_at)
         VALUES (:user_id, :token_hash, :expires_at, NOW())'
    );
    $stmt->execute([
        'user_id' => $userId,
        'token_hash' => $tokenHash,
        'expires_at' => $expiresAt,
    ]);

    return [
        'token' => $plainToken,
        'expiresAt' => date(DATE_ATOM, strtotime($expiresAt)),
    ];
}

function authenticateFromBearerToken(PDO $pdo): ?array
{
    $token = getBearerTokenFromRequest();
    if ($token === null) {
        return null;
    }

    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        'SELECT u.id, u.name, u.email, u.role, t.id AS token_id
         FROM api_access_tokens t
         INNER JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = :token_hash
           AND t.revoked_at IS NULL
           AND t.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute(['token_hash' => $tokenHash]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    try {
        $touch = $pdo->prepare('UPDATE api_access_tokens SET last_used_at = NOW() WHERE id = :id');
        $touch->execute(['id' => (int) $row['token_id']]);
    } catch (Throwable $exception) {
        // Não bloquear request por falha de atualização de last_used_at.
    }

    return [
        'id' => (int) $row['id'],
        'name' => (string) ($row['name'] ?? ''),
        'email' => (string) ($row['email'] ?? ''),
        'role' => normalizeAuthRole((string) ($row['role'] ?? 'CANDIDATE')),
        'publicId' => formatUserId($row),
        'tokenId' => (int) $row['token_id'],
    ];
}

function revokeCurrentAccessToken(PDO $pdo): bool
{
    $token = getBearerTokenFromRequest();
    if ($token === null) {
        return false;
    }

    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        'UPDATE api_access_tokens
         SET revoked_at = NOW()
         WHERE token_hash = :token_hash AND revoked_at IS NULL'
    );
    $stmt->execute(['token_hash' => $tokenHash]);

    return $stmt->rowCount() > 0;
}

function requireAuthenticatedUser(PDO $pdo, array $allowedRoles = []): array
{
    $user = authenticateFromBearerToken($pdo);
    if ($user === null) {
        apiError('AUTH_REQUIRED', 'Não autenticado.', 401);
    }

    if ($allowedRoles !== []) {
        $normalizedAllowed = array_map(static fn(string $role): string => normalizeAuthRole($role), $allowedRoles);
        if (!in_array($user['role'], $normalizedAllowed, true)) {
            apiError('FORBIDDEN_ROLE', 'Acesso negado para este perfil.', 403);
        }
    }

    return $user;
}

function hasColumn(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];

    $cacheKey = $table . '.' . $column;
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS total
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
    );
    $stmt->execute([
        'table_name' => $table,
        'column_name' => $column,
    ]);

    $exists = ((int) ($stmt->fetch()['total'] ?? 0)) > 0;
    $cache[$cacheKey] = $exists;

    return $exists;
}

function isUnsignedColumn(PDO $pdo, string $table, string $column): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COLUMN_TYPE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name
             LIMIT 1'
        );
        $stmt->execute([
            'table_name' => $table,
            'column_name' => $column,
        ]);
        $columnType = strtolower((string) ($stmt->fetch()['COLUMN_TYPE'] ?? ''));
        if ($columnType === '') {
            return true;
        }
        return str_contains($columnType, 'unsigned');
    } catch (Throwable $exception) {
        return true;
    }
}

function getColumnTypeDefinition(PDO $pdo, string $table, string $column): ?string
{
    try {
        $stmt = $pdo->prepare(
            'SELECT DATA_TYPE, COLUMN_TYPE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name
             LIMIT 1'
        );
        $stmt->execute([
            'table_name' => $table,
            'column_name' => $column,
        ]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $dataType = strtoupper((string) ($row['DATA_TYPE'] ?? ''));
        $columnType = strtolower((string) ($row['COLUMN_TYPE'] ?? ''));
        if ($dataType === '') {
            return null;
        }

        return str_contains($columnType, 'unsigned') ? ($dataType . ' UNSIGNED') : $dataType;
    } catch (Throwable $exception) {
        return null;
    }
}

function foreignKeyExists(PDO $pdo, string $table, string $constraintName): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total
             FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND CONSTRAINT_NAME = :constraint_name
               AND CONSTRAINT_TYPE = \'FOREIGN KEY\''
        );
        $stmt->execute([
            'table_name' => $table,
            'constraint_name' => $constraintName,
        ]);
        return ((int) ($stmt->fetch()['total'] ?? 0)) > 0;
    } catch (Throwable $exception) {
        return false;
    }
}

function indexExists(PDO $pdo, string $table, string $indexName): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND INDEX_NAME = :index_name'
        );
        $stmt->execute([
            'table_name' => $table,
            'index_name' => $indexName,
        ]);
        return ((int) ($stmt->fetch()['total'] ?? 0)) > 0;
    } catch (Throwable $exception) {
        return false;
    }
}

function resolveCreatorId(PDO $pdo): ?int
{
    // Prefer seeded admin account, fallback to first available user.
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => 'admin@darcan.com']);
    $row = $stmt->fetch();
    if ($row && isset($row['id'])) {
        return (int) $row['id'];
    }

    $fallback = $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetch();
    if ($fallback && isset($fallback['id'])) {
        return (int) $fallback['id'];
    }

    return null;
}

function parseManagerRestrictions(?string $raw): array
{
    if ($raw === null || trim($raw) === '') {
        return ['disabledModules' => []];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['disabledModules' => []];
    }

    $disabledModules = $decoded['disabledModules'] ?? [];
    if (!is_array($disabledModules)) {
        $disabledModules = [];
    }

    return [
        'disabledModules' => array_values(array_map('strval', $disabledModules)),
    ];
}

function getEnumValues(PDO $pdo, string $table, string $column): array
{
    static $cache = [];
    $cacheKey = $table . '.' . $column;
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    $stmt = $pdo->prepare(
        'SELECT COLUMN_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name
         LIMIT 1'
    );
    $stmt->execute([
        'table_name' => $table,
        'column_name' => $column,
    ]);

    $columnType = (string) ($stmt->fetch()['COLUMN_TYPE'] ?? '');
    if (!str_starts_with(strtolower($columnType), 'enum(')) {
        $cache[$cacheKey] = [];
        return [];
    }

    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $columnType, $matches);
    $values = [];
    foreach (($matches[1] ?? []) as $raw) {
        $values[] = stripcslashes($raw);
    }

    $cache[$cacheKey] = $values;
    return $values;
}

function resolveApplicationStatusValue(PDO $pdo, string $requested): string
{
    $allowed = getEnumValues($pdo, 'applications', 'status');
    if ($allowed === []) {
        return $requested;
    }
    if (in_array($requested, $allowed, true)) {
        return $requested;
    }

    $aliases = [
        'PENDING_CV' => ['PENDING_CV', 'PENDING', 'APPLIED', 'NEW'],
        'DOCUMENTS_APPROVED' => ['DOCUMENTS_APPROVED', 'DOCS_APPROVED', 'CV_APPROVED', 'PENDING_TEST'],
        'DOCUMENTS_REJECTED' => ['DOCUMENTS_REJECTED', 'DOCS_REJECTED', 'CV_REJECTED', 'REJECTED'],
        'PENDING_TEST' => ['PENDING_TEST', 'TEST_PENDING', 'WAITING_TEST', 'UNDER_TEST'],
        'TEST_IN_PROGRESS' => ['TEST_IN_PROGRESS', 'IN_TEST', 'TESTING'],
        'PENDING_REVIEW' => ['PENDING_REVIEW', 'UNDER_REVIEW', 'REVIEW'],
        'APPROVED_FOR_INTERVIEW' => ['APPROVED_FOR_INTERVIEW', 'INTERVIEW', 'APPROVED'],
        'INTERVIEWED' => ['INTERVIEWED', 'INTERVIEW_DONE'],
        'REJECTED' => ['REJECTED', 'DECLINED'],
        'HIRED' => ['HIRED', 'APPROVED_HIRED'],
    ];

    $upperAllowed = [];
    foreach ($allowed as $value) {
        $upperAllowed[strtoupper($value)] = $value;
    }

    foreach (($aliases[$requested] ?? [$requested]) as $candidate) {
        $upper = strtoupper($candidate);
        if (isset($upperAllowed[$upper])) {
            return $upperAllowed[$upper];
        }
    }

    return (string) $allowed[0];
}

function normalizeApplicationWorkflowStatus(string $status): string
{
    $value = strtoupper(trim($status));
    $aliases = [
        'PENDING' => 'PENDING_CV',
        'APPLIED' => 'PENDING_CV',
        'NEW' => 'PENDING_CV',
        'DOCS_APPROVED' => 'DOCUMENTS_APPROVED',
        'CV_APPROVED' => 'DOCUMENTS_APPROVED',
        'DOCS_REJECTED' => 'DOCUMENTS_REJECTED',
        'CV_REJECTED' => 'DOCUMENTS_REJECTED',
        'TEST_PENDING' => 'PENDING_TEST',
        'WAITING_TEST' => 'PENDING_TEST',
        'UNDER_TEST' => 'PENDING_TEST',
        'IN_TEST' => 'TEST_IN_PROGRESS',
        'TESTING' => 'TEST_IN_PROGRESS',
        'UNDER_REVIEW' => 'PENDING_REVIEW',
        'REVIEW' => 'PENDING_REVIEW',
        'INTERVIEW' => 'APPROVED_FOR_INTERVIEW',
        'APPROVED' => 'APPROVED_FOR_INTERVIEW',
        'INTERVIEW_DONE' => 'INTERVIEWED',
        'DECLINED' => 'REJECTED',
        'APPROVED_HIRED' => 'HIRED',
    ];

    return $aliases[$value] ?? $value;
}

function getApplicationWorkflowStatuses(): array
{
    return [
        'PENDING_CV',
        'DOCUMENTS_APPROVED',
        'DOCUMENTS_REJECTED',
        'PENDING_TEST',
        'TEST_IN_PROGRESS',
        'PENDING_REVIEW',
        'APPROVED_FOR_INTERVIEW',
        'INTERVIEWED',
        'REJECTED',
        'HIRED',
    ];
}

function isAllowedApplicationTransition(string $currentStatus, string $nextStatus): bool
{
    $current = normalizeApplicationWorkflowStatus($currentStatus);
    $next = normalizeApplicationWorkflowStatus($nextStatus);

    if ($current === $next) {
        return true;
    }

    $transitions = [
        'PENDING_CV' => ['DOCUMENTS_APPROVED', 'DOCUMENTS_REJECTED', 'REJECTED'],
        'DOCUMENTS_APPROVED' => ['PENDING_TEST', 'REJECTED'],
        'DOCUMENTS_REJECTED' => ['PENDING_CV', 'REJECTED'],
        'PENDING_TEST' => ['TEST_IN_PROGRESS', 'PENDING_REVIEW', 'REJECTED'],
        'TEST_IN_PROGRESS' => ['PENDING_REVIEW', 'REJECTED'],
        'PENDING_REVIEW' => ['APPROVED_FOR_INTERVIEW', 'REJECTED'],
        'APPROVED_FOR_INTERVIEW' => ['INTERVIEWED', 'HIRED', 'REJECTED'],
        'INTERVIEWED' => ['HIRED', 'REJECTED'],
        'HIRED' => [],
        'REJECTED' => [],
    ];

    return in_array($next, $transitions[$current] ?? [], true);
}

function getPdfUploadMaxBytes(): int
{
    $raw = trim((string) (getenv('PDF_MAX_SIZE_BYTES') ?: ($_ENV['PDF_MAX_SIZE_BYTES'] ?? '10485760')));
    if ($raw === '' || !ctype_digit($raw)) {
        return 10 * 1024 * 1024;
    }

    $bytes = (int) $raw;
    if ($bytes <= 0) {
        return 10 * 1024 * 1024;
    }

    return $bytes;
}

function validatePdfDataUrl(string $dataUrl, string $fileName, string $fieldLabel, ?int $maxBytes = null): void
{
    $trimmed = trim($dataUrl);
    if ($trimmed === '') {
        apiError('PDF_REQUIRED', $fieldLabel . ' é obrigatório.', 422);
    }

    if (!preg_match('/^data:([a-z0-9.+\/-]+);base64,(.+)$/i', $trimmed, $matches)) {
        apiError('PDF_DATAURL_INVALID', $fieldLabel . ' inválido. Envie em formato data URL base64.', 422);
    }

    $declaredMime = strtolower((string) ($matches[1] ?? ''));
    $allowedMimes = ['application/pdf', 'application/x-pdf'];
    if (!in_array($declaredMime, $allowedMimes, true)) {
        apiError('PDF_MIME_INVALID', $fieldLabel . ' deve ser PDF.', 422);
    }

    $base64Payload = preg_replace('/\s+/', '', (string) ($matches[2] ?? ''));
    $binary = base64_decode($base64Payload ?? '', true);
    if ($binary === false) {
        apiError('PDF_BASE64_INVALID', $fieldLabel . ' inválido. Base64 corrompido.', 422);
    }

    $max = $maxBytes ?? getPdfUploadMaxBytes();
    $size = strlen($binary);
    if ($size <= 0) {
        apiError('PDF_EMPTY', $fieldLabel . ' está vazio.', 422);
    }
    if ($size > $max) {
        apiError('PDF_TOO_LARGE', $fieldLabel . ' excede o tamanho máximo permitido.', 422);
    }

    if (strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== 'pdf') {
        apiError('PDF_EXTENSION_INVALID', $fieldLabel . ' deve ter extensão .pdf.', 422);
    }

    if (!str_starts_with($binary, '%PDF-')) {
        apiError('PDF_SIGNATURE_INVALID', $fieldLabel . ' não é um PDF válido.', 422);
    }

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detectedMime = strtolower((string) finfo_buffer($finfo, $binary));
            finfo_close($finfo);
            if (!in_array($detectedMime, $allowedMimes, true)) {
                apiError('PDF_MIME_REAL_INVALID', $fieldLabel . ' com MIME inválido.', 422);
            }
        }
    }
}
