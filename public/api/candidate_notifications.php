<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    $authUser = requireAuthenticatedUser($pdo, ['ADMIN', 'MANAGER', 'GESTOR', 'CANDIDATE']);
    $actorId = (int) $authUser['id'];
    $actorRole = normalizeAuthRole((string) $authUser['role']);
    requireMethod(['GET']);

    $candidateId = parseNumericId((string) ($_GET['candidateId'] ?? ''));
    if ($candidateId <= 0) {
        apiError('NOTIFICATIONS_CANDIDATE_ID_REQUIRED', 'candidateId é obrigatório.', 422);
    }
    if ($actorRole === 'CANDIDATE' && $candidateId !== $actorId) {
        apiError('NOTIFICATIONS_FORBIDDEN', 'Acesso negado às notificações de outro candidato.', 403);
    }

    $hasUpdatedAt = hasColumn($pdo, 'applications', 'updated_at');
    $hasInterviewDate = hasColumn($pdo, 'applications', 'interview_date');
    $hasStatus = hasColumn($pdo, 'applications', 'status');
    $timeColumn = $hasUpdatedAt ? 'a.updated_at' : (hasColumn($pdo, 'applications', 'created_at') ? 'a.created_at' : 'NOW()');
    $interviewSelect = $hasInterviewDate ? 'a.interview_date' : 'NULL AS interview_date';
    $statusSelect = $hasStatus ? 'a.status' : "'PENDING_CV' AS status";
    $whatsappEnabled = false;
    if (hasColumn($pdo, 'users', 'whatsapp_opt_in') && hasColumn($pdo, 'users', 'whatsapp_notifications')) {
        $prefStmt = $pdo->prepare('SELECT whatsapp_opt_in, whatsapp_notifications FROM users WHERE id = :id LIMIT 1');
        $prefStmt->execute(['id' => $candidateId]);
        $pref = $prefStmt->fetch();
        if ($pref) {
            $whatsappEnabled = ((int) ($pref['whatsapp_opt_in'] ?? 0) === 1) && ((int) ($pref['whatsapp_notifications'] ?? 0) === 1);
        }
    }

    $stmt = $pdo->prepare(
        'SELECT a.id, ' . $statusSelect . ', ' . $timeColumn . ' AS event_at, ' . $interviewSelect . ', j.title
         FROM applications a
         LEFT JOIN jobs j ON j.id = a.job_id
         WHERE a.candidate_id = :candidate_id
         ORDER BY event_at DESC, a.id DESC'
    );
    $stmt->execute(['candidate_id' => $candidateId]);
    $rows = $stmt->fetchAll();

    $notifications = [];
    foreach ($rows as $row) {
        $status = strtoupper((string) ($row['status'] ?? ''));
        $title = 'Atualização na candidatura';
        $message = 'Houve atualização na sua candidatura.';
        if ($status === 'PENDING_TEST' || $status === 'TEST_IN_PROGRESS') {
            $title = 'Teste disponível';
            $message = 'Seu teste foi disponibilizado. Pode iniciar no portal.';
        } elseif ($status === 'PENDING_REVIEW') {
            $title = 'Teste enviado';
            $message = 'Seu teste foi enviado e está em avaliação.';
        } elseif ($status === 'APPROVED_FOR_INTERVIEW') {
            $title = 'Entrevista agendada';
            $when = !empty($row['interview_date']) ? date('d/m/Y H:i', strtotime((string) $row['interview_date'])) : 'em breve';
            $message = 'Parabéns! Você foi selecionado para entrevista (' . $when . ').';
        } elseif ($status === 'HIRED') {
            $title = 'Candidatura aprovada';
            $message = 'Parabéns! Você foi selecionado para a vaga.';
        } elseif ($status === 'REJECTED') {
            $title = 'Resultado da candidatura';
            $message = 'Seu processo foi concluído. Confira o estado no portal.';
        }

        $notifications[] = [
            'id' => 'cand-notif-' . (int) $row['id'] . '-' . strtolower($status),
            'title' => $title,
            'message' => $message . ' Vaga: ' . (string) ($row['title'] ?? 'N/D'),
            'timestamp' => isset($row['event_at']) ? date(DATE_ATOM, strtotime((string) $row['event_at'])) : date(DATE_ATOM),
            'type' => 'INFO',
            'read' => false,
            'channel' => 'IN_APP',
        ];
        if ($whatsappEnabled && in_array($status, ['APPROVED_FOR_INTERVIEW', 'HIRED', 'PENDING_TEST'], true)) {
            $notifications[] = [
                'id' => 'cand-notif-wa-' . (int) $row['id'] . '-' . strtolower($status),
                'title' => $title,
                'message' => $message . ' Vaga: ' . (string) ($row['title'] ?? 'N/D'),
                'timestamp' => isset($row['event_at']) ? date(DATE_ATOM, strtotime((string) $row['event_at'])) : date(DATE_ATOM),
                'type' => 'INFO',
                'read' => false,
                'channel' => 'WHATSAPP',
            ];
        }
    }

    jsonResponse(['notifications' => $notifications]);
} catch (Throwable $exception) {
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
