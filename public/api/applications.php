<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function buildApplicationsSelect(PDO $pdo, bool $includeCandidateFilter, bool $hasApplicationDocumentsTable): string
{
    $docSelect = ",
                    NULL AS doc_cv_url,
                    NULL AS doc_cv_file_name,
                    NULL AS doc_bi_url,
                    NULL AS doc_bi_file_name,
                    NULL AS doc_diploma_url,
                    NULL AS doc_diploma_file_name";
    if (
        $hasApplicationDocumentsTable &&
        hasColumn($pdo, 'application_documents', 'application_id') &&
        hasColumn($pdo, 'application_documents', 'document_type') &&
        hasColumn($pdo, 'application_documents', 'file_data') &&
        hasColumn($pdo, 'application_documents', 'file_name')
    ) {
        $docSelect = ",
                    (SELECT d.file_data FROM application_documents d WHERE d.application_id = applications.id AND d.document_type = 'CV' LIMIT 1) AS doc_cv_url,
                    (SELECT d.file_name FROM application_documents d WHERE d.application_id = applications.id AND d.document_type = 'CV' LIMIT 1) AS doc_cv_file_name,
                    (SELECT d.file_data FROM application_documents d WHERE d.application_id = applications.id AND d.document_type = 'BI' LIMIT 1) AS doc_bi_url,
                    (SELECT d.file_name FROM application_documents d WHERE d.application_id = applications.id AND d.document_type = 'BI' LIMIT 1) AS doc_bi_file_name,
                    (SELECT d.file_data FROM application_documents d WHERE d.application_id = applications.id AND d.document_type = 'DIPLOMA' LIMIT 1) AS doc_diploma_url,
                    (SELECT d.file_name FROM application_documents d WHERE d.application_id = applications.id AND d.document_type = 'DIPLOMA' LIMIT 1) AS doc_diploma_file_name";
    }

    $orderBy = hasColumn($pdo, 'applications', 'created_at')
        ? 'applications.created_at DESC'
        : 'applications.id DESC';

    return 'SELECT applications.*, users.name AS candidate_name, users.email AS candidate_email' . $docSelect . ' '
        . 'FROM applications '
        . 'LEFT JOIN users ON users.id = applications.candidate_id '
        . ($includeCandidateFilter ? 'WHERE applications.candidate_id = :candidate_id ' : '')
        . 'ORDER BY ' . $orderBy;
}

function snapshotApplicationDocuments(PDO $pdo, int $applicationId, int $candidateId): void
{
    if (!hasColumn($pdo, 'application_documents', 'id')) {
        return;
    }

    $selectParts = [];
    if (hasColumn($pdo, 'users', 'cv_pdf_data')) {
        $selectParts[] = 'cv_pdf_data';
    }
    if (hasColumn($pdo, 'users', 'cv_pdf_name')) {
        $selectParts[] = 'cv_pdf_name';
    }
    if (hasColumn($pdo, 'users', 'bi_pdf_data')) {
        $selectParts[] = 'bi_pdf_data';
    }
    if (hasColumn($pdo, 'users', 'bi_pdf_name')) {
        $selectParts[] = 'bi_pdf_name';
    }
    if (hasColumn($pdo, 'users', 'diploma_pdf_data')) {
        $selectParts[] = 'diploma_pdf_data';
    }
    if (hasColumn($pdo, 'users', 'diploma_pdf_name')) {
        $selectParts[] = 'diploma_pdf_name';
    }

    if ($selectParts === []) {
        return;
    }

    $stmt = $pdo->prepare('SELECT ' . implode(', ', $selectParts) . ' FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $candidateId]);
    $profile = $stmt->fetch();
    if (!$profile) {
        return;
    }

    $documents = [
        'CV' => [
            'data' => (string) ($profile['cv_pdf_data'] ?? ''),
            'name' => (string) ($profile['cv_pdf_name'] ?? 'curriculo.pdf'),
        ],
        'BI' => [
            'data' => (string) ($profile['bi_pdf_data'] ?? ''),
            'name' => (string) ($profile['bi_pdf_name'] ?? 'bi.pdf'),
        ],
        'DIPLOMA' => [
            'data' => (string) ($profile['diploma_pdf_data'] ?? ''),
            'name' => (string) ($profile['diploma_pdf_name'] ?? 'diploma.pdf'),
        ],
    ];

    $deleteStmt = $pdo->prepare('DELETE FROM application_documents WHERE application_id = :application_id');
    $deleteStmt->execute(['application_id' => $applicationId]);

    $insertStmt = $pdo->prepare(
        'INSERT INTO application_documents (application_id, document_type, file_name, file_data) '
        . 'VALUES (:application_id, :document_type, :file_name, :file_data)'
    );

    foreach ($documents as $type => $doc) {
        if ($doc['data'] === '' || !str_starts_with($doc['data'], 'data:application/pdf')) {
            continue;
        }

        validatePdfDataUrl(
            $doc['data'],
            $doc['name'] !== '' ? $doc['name'] : strtolower($type) . '.pdf',
            'Documento ' . $type
        );

        $insertStmt->execute([
            'application_id' => $applicationId,
            'document_type' => $type,
            'file_name' => $doc['name'] !== '' ? $doc['name'] : strtolower($type) . '.pdf',
            'file_data' => $doc['data'],
        ]);
    }
}

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    $authUser = requireAuthenticatedUser($pdo, ['ADMIN', 'MANAGER', 'GESTOR', 'CANDIDATE']);
    $actorId = (int) $authUser['id'];
    $actorRole = normalizeAuthRole((string) $authUser['role']);

    $hasCvUrl = hasColumn($pdo, 'applications', 'cv_url');
    $hasLegacyCv = hasColumn($pdo, 'applications', 'cv');
    $hasResumeUrl = hasColumn($pdo, 'applications', 'resume_url');
    $hasStatus = hasColumn($pdo, 'applications', 'status');
    $hasApplicationDocumentsTable = hasColumn($pdo, 'application_documents', 'id');
    $hasJobId = hasColumn($pdo, 'applications', 'job_id');
    $hasCandidateId = hasColumn($pdo, 'applications', 'candidate_id');

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        if (!$hasJobId || !$hasCandidateId) {
            jsonResponse(['applications' => []]);
        }
        $candidatePublicId = trim((string) ($_GET['candidateId'] ?? ''));
        if ($actorRole === 'CANDIDATE') {
            $candidatePublicId = (string) $authUser['publicId'];
        }

        if ($candidatePublicId !== '') {
            $candidateId = parseNumericId($candidatePublicId);
            $stmt = $pdo->prepare(buildApplicationsSelect($pdo, true, $hasApplicationDocumentsTable));
            $stmt->execute(['candidate_id' => $candidateId]);
        } else {
            $stmt = $pdo->query(buildApplicationsSelect($pdo, false, $hasApplicationDocumentsTable));
        }

        $applications = array_map('formatApplicationRow', $stmt->fetchAll());
        jsonResponse(['applications' => $applications]);
    }

    if ($method === 'POST') {
        if ($actorRole !== 'CANDIDATE') {
            apiError('APPLICATION_CANDIDATE_ONLY', 'Apenas candidatos podem submeter candidatura.', 403);
        }
        $payload = readJsonInput();
        $jobId = parseNumericId((string) ($payload['jobId'] ?? ''));
        $candidateId = $actorId;
        $cvUrl = trim((string) ($payload['cvUrl'] ?? ''));

        if ($jobId <= 0 || $candidateId <= 0) {
            apiError('APPLICATION_REQUIRED_FIELDS', 'jobId e candidateId são obrigatórios.', 422);
        }

        $jobStatus = 'OPEN';
        $jobExists = false;
        $jobHasTest = null;
        if (hasColumn($pdo, 'jobs', 'status')) {
            $selectCols = hasColumn($pdo, 'jobs', 'test_id') ? 'status, test_id' : 'status';
            $jobStmt = $pdo->prepare('SELECT ' . $selectCols . ' FROM jobs WHERE id = :id LIMIT 1');
            $jobStmt->execute(['id' => $jobId]);
            $jobRow = $jobStmt->fetch();
            if ($jobRow) {
                $jobExists = true;
                $jobStatus = strtoupper((string) ($jobRow['status'] ?? 'OPEN'));
                if (array_key_exists('test_id', $jobRow)) {
                    $jobHasTest = trim((string) ($jobRow['test_id'] ?? '')) !== '';
                }
            }
        } elseif (hasColumn($pdo, 'jobs', 'is_active')) {
            $selectCols = hasColumn($pdo, 'jobs', 'test_id') ? 'is_active, test_id' : 'is_active';
            $jobStmt = $pdo->prepare('SELECT ' . $selectCols . ' FROM jobs WHERE id = :id LIMIT 1');
            $jobStmt->execute(['id' => $jobId]);
            $jobRow = $jobStmt->fetch();
            if ($jobRow) {
                $jobExists = true;
                $jobStatus = ((int) ($jobRow['is_active'] ?? 0)) === 1 ? 'OPEN' : 'ARCHIVED';
                if (array_key_exists('test_id', $jobRow)) {
                    $jobHasTest = trim((string) ($jobRow['test_id'] ?? '')) !== '';
                }
            }
        } else {
            $jobStmt = $pdo->prepare('SELECT id FROM jobs WHERE id = :id LIMIT 1');
            $jobStmt->execute(['id' => $jobId]);
            $jobExists = (bool) $jobStmt->fetch();
        }

        if (!$jobExists) {
            apiError('APPLICATION_JOB_NOT_FOUND', 'Vaga não encontrada.', 404);
        }
        if ($jobStatus !== 'OPEN') {
            apiError('APPLICATION_JOB_CLOSED', 'Esta vaga já está fechada e não aceita novas candidaturas.', 409);
        }
        if ($jobHasTest === false) {
            apiError('APPLICATION_JOB_NO_TEST', 'Vaga indisponível: não existe teste associado a esta vaga.', 409);
        }

        if (hasColumn($pdo, 'users', 'cv_pdf_data')) {
            $profileStmt = $pdo->prepare('SELECT cv_pdf_data FROM users WHERE id = :id LIMIT 1');
            $profileStmt->execute(['id' => $candidateId]);
            $profile = $profileStmt->fetch();
            $profileCv = trim((string) ($profile['cv_pdf_data'] ?? ''));
            if ($profileCv !== '' && str_starts_with($profileCv, 'data:application/pdf')) {
                $cvUrl = $profileCv;
            }
        }

        if ($cvUrl === '' || !str_starts_with($cvUrl, 'data:application/pdf')) {
            apiError('APPLICATION_CV_REQUIRED', 'Currículo PDF não encontrado no perfil do candidato.', 422);
        }
        validatePdfDataUrl($cvUrl, 'curriculo.pdf', 'Currículo');

        $initialStatus = 'PENDING_CV';
        if (hasColumn($pdo, 'jobs', 'test_id')) {
            $testStmt = $pdo->prepare('SELECT test_id FROM jobs WHERE id = :id LIMIT 1');
            $testStmt->execute(['id' => $jobId]);
            $jobRow = $testStmt->fetch();
            $jobTestId = trim((string) ($jobRow['test_id'] ?? ''));
            if ($jobTestId !== '') {
                $initialStatus = 'PENDING_TEST';
            }
        }
        $statusValue = resolveApplicationStatusValue($pdo, $initialStatus);
        $stmt = $pdo->prepare(
            'INSERT INTO applications (' . implode(', ', array_filter([
                'job_id',
                'candidate_id',
                $hasStatus ? 'status' : null,
                $hasCvUrl ? 'cv_url' : null,
                !$hasCvUrl && $hasLegacyCv ? 'cv' : null,
                !$hasCvUrl && !$hasLegacyCv && $hasResumeUrl ? 'resume_url' : null,
            ])) . ') '
            . 'VALUES (' . implode(', ', array_filter([
                ':job_id',
                ':candidate_id',
                $hasStatus ? ':status' : null,
                $hasCvUrl ? ':cv_url' : null,
                !$hasCvUrl && $hasLegacyCv ? ':cv' : null,
                !$hasCvUrl && !$hasLegacyCv && $hasResumeUrl ? ':resume_url' : null,
            ])) . ')'
        );

        $params = [
            'job_id' => $jobId,
            'candidate_id' => $candidateId,
        ];
        if ($hasStatus) {
            $params['status'] = $statusValue;
        }
        if ($hasCvUrl) {
            $params['cv_url'] = $cvUrl;
        } elseif ($hasLegacyCv) {
            $params['cv'] = $cvUrl;
        } elseif ($hasResumeUrl) {
            $params['resume_url'] = $cvUrl;
        }

        try {
            $stmt->execute($params);
        } catch (PDOException $exception) {
            if ((int) $exception->getCode() === 23000) {
                apiError('APPLICATION_ALREADY_EXISTS', 'Você já se candidatou para esta vaga.', 409);
            }
            throw $exception;
        }

        $applicationId = (int) $pdo->lastInsertId();
        snapshotApplicationDocuments($pdo, $applicationId, $candidateId);

        $singleStmt = $pdo->prepare(
            preg_replace('/ORDER BY .+$/m', 'WHERE applications.id = :id', buildApplicationsSelect($pdo, false, $hasApplicationDocumentsTable))
            . ' LIMIT 1'
        );
        $singleStmt->execute(['id' => $applicationId]);
        $single = $singleStmt->fetch();

        logAuditEvent(
            $pdo,
            'APPLICATION_CREATED',
            'APPLICATION',
            (string) $applicationId,
            $actorId,
            null,
            ['job_id' => $jobId]
        );

        jsonResponse(['application' => formatApplicationRow($single)], 201);
    }

    if ($method === 'PATCH' || $method === 'PUT') {
        $payload = readJsonInput();
        $applicationId = parseNumericId((string) ($payload['id'] ?? ''));
        if ($applicationId <= 0) {
            apiError('APPLICATION_ID_REQUIRED', 'id da candidatura é obrigatório.', 422);
        }

        $updates = [];
        $bindings = ['id' => $applicationId];
        $requestedStatusForAudit = null;

        if (array_key_exists('status', $payload)) {
            if (!in_array($actorRole, ['ADMIN', 'MANAGER', 'CANDIDATE'], true)) {
                apiError('APPLICATION_STATUS_FORBIDDEN', 'Apenas ADMIN/GESTOR podem atualizar estado da candidatura.', 403);
            }
            $requestedStatus = normalizeApplicationWorkflowStatus((string) $payload['status']);
            $allowedStatus = getApplicationWorkflowStatuses();
            if (!in_array($requestedStatus, $allowedStatus, true)) {
                apiError('APPLICATION_STATUS_INVALID', 'Status inválido.', 422);
            }

            $currentStmt = $pdo->prepare('SELECT status FROM applications WHERE id = :id LIMIT 1');
            $currentStmt->execute(['id' => $applicationId]);
            $current = $currentStmt->fetch();
            if (!$current) {
                apiError('APPLICATION_NOT_FOUND', 'Candidatura não encontrada.', 404);
            }

            $currentStatus = normalizeApplicationWorkflowStatus((string) ($current['status'] ?? 'PENDING_CV'));
            if (!isAllowedApplicationTransition($currentStatus, $requestedStatus)) {
                apiError('APPLICATION_STATUS_TRANSITION_INVALID', 'Transição de estado inválida.', 422, ['from' => $currentStatus, 'to' => $requestedStatus]);
            }

            if ($actorRole === 'CANDIDATE') {
                $ownerStmt = $pdo->prepare('SELECT candidate_id FROM applications WHERE id = :id LIMIT 1');
                $ownerStmt->execute(['id' => $applicationId]);
                $ownerRow = $ownerStmt->fetch();
                if (!$ownerRow || (int) $ownerRow['candidate_id'] !== $actorId) {
                    apiError('APPLICATION_STATUS_OWNER_FORBIDDEN', 'Não pode atualizar candidatura de outro candidato.', 403);
                }
                if (!in_array($requestedStatus, ['TEST_IN_PROGRESS', 'PENDING_REVIEW'], true)) {
                    apiError('APPLICATION_STATUS_FORBIDDEN', 'Candidato não pode atualizar este estado.', 403);
                }
            }

            $updates[] = 'status = :status';
            $bindings['status'] = resolveApplicationStatusValue($pdo, $requestedStatus);
            $requestedStatusForAudit = $requestedStatus;
        }

        if (array_key_exists('testScore', $payload)) {
            if (!in_array($actorRole, ['ADMIN', 'MANAGER', 'CANDIDATE'], true)) {
                apiError('APPLICATION_TEST_SCORE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem lançar nota de teste.', 403);
            }
            if ($actorRole === 'CANDIDATE') {
                $ownerStmt = $pdo->prepare('SELECT candidate_id FROM applications WHERE id = :id LIMIT 1');
                $ownerStmt->execute(['id' => $applicationId]);
                $ownerRow = $ownerStmt->fetch();
                if (!$ownerRow || (int) $ownerRow['candidate_id'] !== $actorId) {
                    apiError('APPLICATION_TEST_SCORE_OWNER_FORBIDDEN', 'Não pode lançar nota em candidatura de outro candidato.', 403);
                }
            }
            $updates[] = 'test_score = :test_score';
            $bindings['test_score'] = $payload['testScore'] !== null ? (int) $payload['testScore'] : null;
        }

        if (array_key_exists('testCompletedAt', $payload)) {
            if (!in_array($actorRole, ['ADMIN', 'MANAGER', 'CANDIDATE'], true)) {
                apiError('APPLICATION_TEST_COMPLETION_FORBIDDEN', 'Apenas ADMIN/GESTOR podem concluir avaliação de teste.', 403);
            }
            if ($actorRole === 'CANDIDATE') {
                $ownerStmt = $pdo->prepare('SELECT candidate_id FROM applications WHERE id = :id LIMIT 1');
                $ownerStmt->execute(['id' => $applicationId]);
                $ownerRow = $ownerStmt->fetch();
                if (!$ownerRow || (int) $ownerRow['candidate_id'] !== $actorId) {
                    apiError('APPLICATION_TEST_COMPLETION_OWNER_FORBIDDEN', 'Não pode concluir teste de outro candidato.', 403);
                }
            }
            $updates[] = 'test_completed_at = :test_completed_at';
            $value = trim((string) $payload['testCompletedAt']);
            $bindings['test_completed_at'] = $value !== '' ? date('Y-m-d H:i:s', strtotime($value)) : null;
        }

        if (array_key_exists('interviewDate', $payload)) {
            if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
                apiError('APPLICATION_INTERVIEW_FORBIDDEN', 'Apenas ADMIN/GESTOR podem agendar entrevistas.', 403);
            }
            $updates[] = 'interview_date = :interview_date';
            $value = trim((string) $payload['interviewDate']);
            $bindings['interview_date'] = $value !== '' ? date('Y-m-d H:i:s', strtotime($value)) : null;
        }

        if (array_key_exists('feedback', $payload)) {
            if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
                apiError('APPLICATION_FEEDBACK_FORBIDDEN', 'Apenas ADMIN/GESTOR podem registrar feedback.', 403);
            }
            $updates[] = 'feedback = :feedback';
            $bindings['feedback'] = trim((string) $payload['feedback']);
        }

        if (array_key_exists('cvUrl', $payload)) {
            if ($actorRole === 'CANDIDATE') {
                $ownerStmt = $pdo->prepare('SELECT candidate_id FROM applications WHERE id = :id LIMIT 1');
                $ownerStmt->execute(['id' => $applicationId]);
                $ownerRow = $ownerStmt->fetch();
                if (!$ownerRow) {
                    apiError('APPLICATION_NOT_FOUND', 'Candidatura não encontrada.', 404);
                }
                if ((int) $ownerRow['candidate_id'] !== $actorId) {
                    apiError('APPLICATION_CV_OWNER_FORBIDDEN', 'Não pode atualizar CV de outra candidatura.', 403);
                }
            } elseif (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
                apiError('FORBIDDEN', 'Acesso negado.', 403);
            }
            $cvToSave = trim((string) $payload['cvUrl']);
            if ($cvToSave !== '') {
                validatePdfDataUrl($cvToSave, 'curriculo.pdf', 'Currículo');
            }
            if ($hasCvUrl) {
                $updates[] = 'cv_url = :cv_url';
                $bindings['cv_url'] = $cvToSave;
            } elseif ($hasLegacyCv) {
                $updates[] = 'cv = :cv';
                $bindings['cv'] = $cvToSave;
            } elseif ($hasResumeUrl) {
                $updates[] = 'resume_url = :resume_url';
                $bindings['resume_url'] = $cvToSave;
            }
        }

        if ($updates === []) {
            apiError('APPLICATION_UPDATE_FIELDS_REQUIRED', 'Nenhum campo válido enviado para atualização.', 422);
        }

        $stmt = $pdo->prepare('UPDATE applications SET ' . implode(', ', $updates) . ' WHERE id = :id');
        $stmt->execute($bindings);

        $singleStmt = $pdo->prepare(
            preg_replace('/ORDER BY .+$/m', 'WHERE applications.id = :id', buildApplicationsSelect($pdo, false, $hasApplicationDocumentsTable))
            . ' LIMIT 1'
        );
        $singleStmt->execute(['id' => $applicationId]);
        $row = $singleStmt->fetch();

        if (!$row) {
            apiError('APPLICATION_NOT_FOUND', 'Candidatura não encontrada.', 404);
        }

        logAuditEvent(
            $pdo,
            'APPLICATION_UPDATED',
            'APPLICATION',
            (string) $applicationId,
            $actorId,
            null,
            ['updated_fields' => array_keys($payload)]
        );
        if ($requestedStatusForAudit === 'DOCUMENTS_APPROVED') {
            logAuditEvent($pdo, 'APPLICATION_DOCUMENTS_APPROVED', 'APPLICATION', (string) $applicationId, $actorId);
        } elseif ($requestedStatusForAudit === 'DOCUMENTS_REJECTED') {
            logAuditEvent($pdo, 'APPLICATION_DOCUMENTS_REJECTED', 'APPLICATION', (string) $applicationId, $actorId);
        }

        jsonResponse(['application' => formatApplicationRow($row)]);
    }

    if ($method === 'DELETE') {
        if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
            apiError('APPLICATION_DELETE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem eliminar candidaturas.', 403);
        }
        $applicationId = parseNumericId((string) ($_GET['id'] ?? ''));
        if ($applicationId <= 0) {
            apiError('APPLICATION_ID_REQUIRED', 'id da candidatura é obrigatório.', 422);
        }

        $stmt = $pdo->prepare('DELETE FROM applications WHERE id = :id');
        $stmt->execute(['id' => $applicationId]);

        logAuditEvent(
            $pdo,
            'APPLICATION_DELETED',
            'APPLICATION',
            (string) $applicationId,
            $actorId,
            null,
            ['reason' => 'deleted_by_staff']
        );

        jsonResponse(['success' => true]);
    }

    apiError('METHOD_NOT_ALLOWED', 'Método não permitido.', 405);
} catch (Throwable $exception) {
    error_log('applications.php error: ' . $exception->getMessage());
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
