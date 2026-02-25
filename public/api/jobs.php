<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    $authUser = requireAuthenticatedUser($pdo, ['ADMIN', 'MANAGER', 'GESTOR', 'CANDIDATE']);
    $actorId = (int) $authUser['id'];
    $actorRole = normalizeAuthRole((string) $authUser['role']);
    $hasStatus = hasColumn($pdo, 'jobs', 'status');
    $hasIsActive = hasColumn($pdo, 'jobs', 'is_active');
    $hasCreatedAt = hasColumn($pdo, 'jobs', 'created_at');
    $hasDepartment = hasColumn($pdo, 'jobs', 'department');
    $hasLocation = hasColumn($pdo, 'jobs', 'location');
    $hasRequirements = hasColumn($pdo, 'jobs', 'requirements_json');
    $hasDeadline = hasColumn($pdo, 'jobs', 'deadline');
    $hasTestId = hasColumn($pdo, 'jobs', 'test_id');
    $hasCreatedBy = hasColumn($pdo, 'jobs', 'created_by');

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $orderColumn = $hasCreatedAt ? 'created_at' : 'id';
        $status = strtoupper(trim((string) ($_GET['status'] ?? '')));
        if ($status !== '' && $hasStatus) {
            $stmt = $pdo->prepare('SELECT * FROM jobs WHERE status = :status ORDER BY ' . $orderColumn . ' DESC');
            $stmt->execute(['status' => $status]);
        } elseif ($status === 'OPEN' && $hasIsActive) {
            $stmt = $pdo->prepare('SELECT * FROM jobs WHERE is_active = 1 ORDER BY ' . $orderColumn . ' DESC');
            $stmt->execute();
        } else {
            $stmt = $pdo->query('SELECT * FROM jobs ORDER BY ' . $orderColumn . ' DESC');
        }

        $jobs = array_map('formatJobRow', $stmt->fetchAll());
        jsonResponse(['jobs' => $jobs]);
    }

    if ($method === 'POST') {
        if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
            apiError('JOB_CREATE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem criar vagas.', 403);
        }
        $payload = readJsonInput();
        $title = trim((string) ($payload['title'] ?? ''));
        $department = trim((string) ($payload['department'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));

        if ($title === '' || $department === '' || $description === '') {
            apiError('JOB_CREATE_INVALID_FIELDS', 'title, department e description são obrigatórios.', 422);
        }

        $requirements = $payload['requirements'] ?? [];
        if (!is_array($requirements)) {
            $requirements = [];
        }

        $status = strtoupper((string) ($payload['status'] ?? 'OPEN'));
        if (!in_array($status, ['OPEN', 'PAUSED', 'ARCHIVED'], true)) {
            $status = 'OPEN';
        }

        $deadline = trim((string) ($payload['deadline'] ?? ''));
        $deadline = $deadline !== '' ? $deadline : null;
        $testId = trim((string) ($payload['testId'] ?? ''));
        $testId = $testId !== '' ? $testId : null;

        $columns = ['title', 'description'];
        if ($hasDepartment) {
            $columns[] = 'department';
        }
        if ($hasLocation) {
            $columns[] = 'location';
        }
        if ($hasRequirements) {
            $columns[] = 'requirements_json';
        }
        if ($hasStatus) {
            $columns[] = 'status';
        }
        if ($hasIsActive) {
            $columns[] = 'is_active';
        }
        if ($hasDeadline) {
            $columns[] = 'deadline';
        }
        if ($hasTestId) {
            $columns[] = 'test_id';
        }
        if ($hasCreatedBy) {
            $columns[] = 'created_by';
        }

        $placeholders = array_map(static fn(string $column): string => ':' . $column, $columns);
        $stmt = $pdo->prepare(
            'INSERT INTO jobs (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')'
        );

        $params = [
            'title' => $title,
            'description' => $description,
        ];
        if ($hasDepartment) {
            $params['department'] = $department;
        }
        if ($hasLocation) {
            $params['location'] = $department;
        }
        if ($hasRequirements) {
            $params['requirements_json'] = json_encode($requirements, JSON_UNESCAPED_UNICODE);
        }
        if ($hasStatus) {
            $params['status'] = $status;
        }
        if ($hasIsActive) {
            $params['is_active'] = $status === 'ARCHIVED' ? 0 : 1;
        }
        if ($hasDeadline) {
            $params['deadline'] = $deadline;
        }
        if ($hasTestId) {
            $params['test_id'] = $testId;
        }
        if ($hasCreatedBy) {
            $performedBy = parseNumericId((string) ($payload['performedBy'] ?? ''));
            $creatorId = $performedBy > 0 ? $performedBy : resolveCreatorId($pdo);
            if ($creatorId === null) {
                apiError('JOB_CREATE_CREATOR_NOT_FOUND', 'Não há utilizador válido para criar vagas (created_by).', 500);
            }
            $params['created_by'] = $creatorId;
        }

        $stmt->execute($params);

        $id = (int) $pdo->lastInsertId();
        logAuditEvent(
            $pdo,
            'JOB_CREATED',
            'JOB',
            (string) $id,
            $actorId,
            null,
            ['title' => $title, 'department' => $department]
        );

        $row = $pdo->query('SELECT * FROM jobs WHERE id = ' . $id . ' LIMIT 1')->fetch();
        jsonResponse(['job' => formatJobRow($row)], 201);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
            apiError('JOB_UPDATE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem editar vagas.', 403);
        }
        $payload = readJsonInput();
        $jobId = parseNumericId((string) ($payload['id'] ?? ''));
        if ($jobId <= 0) {
            apiError('JOB_ID_REQUIRED', 'id da vaga é obrigatório.', 422);
        }

        $allowedFields = [
            'title' => 'title',
            'description' => 'description',
        ];
        if ($hasDepartment) {
            $allowedFields['department'] = 'department';
        }
        if ($hasLocation) {
            $allowedFields['department'] = 'location';
        }
        if ($hasStatus) {
            $allowedFields['status'] = 'status';
        }
        if ($hasDeadline) {
            $allowedFields['deadline'] = 'deadline';
        }
        if ($hasTestId) {
            $allowedFields['testId'] = 'test_id';
        }

        $updates = [];
        $bindings = ['id' => $jobId];

        foreach ($allowedFields as $inputField => $column) {
            if (!array_key_exists($inputField, $payload)) {
                continue;
            }

            $value = $payload[$inputField];
            if ($inputField === 'status' && $hasStatus) {
                $value = strtoupper((string) $value);
                if (!in_array($value, ['OPEN', 'PAUSED', 'ARCHIVED'], true)) {
                    continue;
                }
            }

            if ($inputField === 'testId' || $inputField === 'deadline') {
                $value = trim((string) $value);
                $value = $value !== '' ? $value : null;
            }

            $bindingName = 'f_' . $column;
            $updates[] = $column . ' = :' . $bindingName;
            $bindings[$bindingName] = $value;
        }

        if ($hasRequirements && array_key_exists('requirements', $payload) && is_array($payload['requirements'])) {
            $updates[] = 'requirements_json = :requirements_json';
            $bindings['requirements_json'] = json_encode($payload['requirements'], JSON_UNESCAPED_UNICODE);
        }

        if ($hasIsActive && array_key_exists('status', $payload)) {
            $nextStatus = strtoupper((string) $payload['status']);
            $updates[] = 'is_active = :is_active';
            $bindings['is_active'] = $nextStatus === 'ARCHIVED' ? 0 : 1;
        }

        if ($updates === []) {
            apiError('JOB_UPDATE_FIELDS_REQUIRED', 'Nenhum campo válido enviado para atualização.', 422);
        }

        $stmt = $pdo->prepare('UPDATE jobs SET ' . implode(', ', $updates) . ' WHERE id = :id');
        $stmt->execute($bindings);

        $selectStmt = $pdo->prepare('SELECT * FROM jobs WHERE id = :id LIMIT 1');
        $selectStmt->execute(['id' => $jobId]);
        $row = $selectStmt->fetch();
        if (!$row) {
            apiError('JOB_NOT_FOUND', 'Vaga não encontrada.', 404);
        }

        logAuditEvent(
            $pdo,
            'JOB_UPDATED',
            'JOB',
            (string) $jobId,
            $actorId,
            null,
            ['updated_fields' => array_keys($payload)]
        );

        jsonResponse(['job' => formatJobRow($row)]);
    }

    if ($method === 'DELETE') {
        if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
            apiError('JOB_DELETE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem remover vagas.', 403);
        }
        $jobId = parseNumericId((string) ($_GET['id'] ?? ''));
        if ($jobId <= 0) {
            $payload = readJsonInput();
            $jobId = parseNumericId((string) ($payload['id'] ?? ''));
        }

        if ($jobId <= 0) {
            apiError('JOB_ID_REQUIRED', 'id da vaga é obrigatório.', 422);
        }

        $hasApplicationsJobId = hasColumn($pdo, 'applications', 'job_id');
        $hasApplicationsId = hasColumn($pdo, 'applications', 'id');
        $hasAppDocsTable = hasColumn($pdo, 'application_documents', 'id');
        $hasAppDocsApplicationId = hasColumn($pdo, 'application_documents', 'application_id');

        $pdo->beginTransaction();
        try {
            if ($hasAppDocsTable && $hasAppDocsApplicationId && $hasApplicationsId && $hasApplicationsJobId) {
                $cleanupDocsStmt = $pdo->prepare(
                    'DELETE ad FROM application_documents ad
                     INNER JOIN applications a ON a.id = ad.application_id
                     WHERE a.job_id = :job_id'
                );
                $cleanupDocsStmt->execute(['job_id' => $jobId]);
            }

            if ($hasApplicationsJobId) {
                $cleanupApplicationsStmt = $pdo->prepare('DELETE FROM applications WHERE job_id = :job_id');
                $cleanupApplicationsStmt->execute(['job_id' => $jobId]);
            }

            $stmt = $pdo->prepare('DELETE FROM jobs WHERE id = :id');
            $stmt->execute(['id' => $jobId]);
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                apiError('JOB_NOT_FOUND', 'Vaga não encontrada.', 404);
            }

            $pdo->commit();
        } catch (Throwable $deleteError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $deleteError;
        }

        logAuditEvent(
            $pdo,
            'JOB_DELETED',
            'JOB',
            (string) $jobId,
            $actorId
        );

        jsonResponse(['success' => true]);
    }

    apiError('METHOD_NOT_ALLOWED', 'Método não permitido.', 405);
} catch (Throwable $exception) {
    error_log('jobs.php error: ' . $exception->getMessage());
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
