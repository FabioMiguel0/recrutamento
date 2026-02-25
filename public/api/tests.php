<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function ensureOnlineTestQuestionsTable(PDO $pdo): void
{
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
                KEY idx_test_questions_test (test_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $exception) {
        // Não bloquear a criação do teste se o schema legado não aceitar FK/DDL.
    }
}

function mapTestRows(array $testRows, array $questionRows): array
{
    $questionsByTest = [];
    foreach ($questionRows as $row) {
        $testId = (string) ($row['test_id'] ?? '');
        if ($testId === '') {
            continue;
        }

        $options = [];
        if (!empty($row['options_json'])) {
            $decoded = json_decode((string) $row['options_json'], true);
            if (is_array($decoded)) {
                $options = array_values(array_map('strval', $decoded));
            }
        }

        $question = [
            'id' => (string) ($row['public_id'] ?? ''),
            'text' => (string) ($row['question_text'] ?? ''),
            'type' => (string) ($row['question_type'] ?? 'TRUE_FALSE'),
            'correctAnswer' => (string) ($row['correct_answer'] ?? ''),
            'points' => (int) ($row['points'] ?? 10),
        ];

        if ($options !== []) {
            $question['options'] = $options;
        }

        $questionsByTest[$testId][] = $question;
    }

    $tests = [];
    foreach ($testRows as $row) {
        $id = (string) ($row['id'] ?? '');
        if ($id === '') {
            continue;
        }

        $tests[] = [
            'id' => $id,
            'title' => (string) ($row['title'] ?? ''),
            'timeLimitMinutes' => (int) ($row['time_limit_minutes'] ?? 30),
            'minPassScore' => (int) ($row['min_pass_score'] ?? 70),
            'questions' => $questionsByTest[$id] ?? [],
        ];
    }

    return $tests;
}

function normalizeQuestions(mixed $raw): array
{
    if (!is_array($raw)) {
        return [];
    }

    $normalized = [];
    foreach ($raw as $index => $question) {
        if (!is_array($question)) {
            continue;
        }

        $text = trim((string) ($question['text'] ?? ''));
        if ($text === '') {
            continue;
        }

        $type = strtoupper(trim((string) ($question['type'] ?? 'TRUE_FALSE')));
        if (!in_array($type, ['TRUE_FALSE', 'MULTIPLE_CHOICE', 'DISCURSIVE'], true)) {
            $type = 'TRUE_FALSE';
        }

        $options = [];
        if (isset($question['options']) && is_array($question['options'])) {
            $options = array_values(array_filter(array_map(
                static fn($item): string => trim((string) $item),
                $question['options']
            ), static fn(string $item): bool => $item !== ''));
        }

        $normalized[] = [
            'id' => trim((string) ($question['id'] ?? ('q-' . uniqid('', true)))),
            'text' => $text,
            'type' => $type,
            'correctAnswer' => trim((string) ($question['correctAnswer'] ?? '')),
            'points' => max(1, (int) ($question['points'] ?? 10)),
            'options' => $options,
            'order' => (int) $index,
        ];
    }

    return $normalized;
}

try {
    $pdo = Database::getConnection();
    initializeDatabase($pdo);
    ensureOnlineTestQuestionsTable($pdo);
    $authUser = requireAuthenticatedUser($pdo, ['ADMIN', 'MANAGER', 'GESTOR', 'CANDIDATE']);
    $actorId = (int) $authUser['id'];
    $actorRole = normalizeAuthRole((string) $authUser['role']);

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $testsStmt = $pdo->query('SELECT id, title, time_limit_minutes, min_pass_score FROM online_tests ORDER BY created_at DESC, id DESC');
        $testRows = $testsStmt->fetchAll();

        $questionStmt = $pdo->query(
            'SELECT test_id, public_id, question_text, question_type, options_json, correct_answer, points
             FROM online_test_questions
             ORDER BY question_order ASC, id ASC'
        );
        $questionRows = $questionStmt->fetchAll();

        jsonResponse(['tests' => mapTestRows($testRows, $questionRows)]);
    }

    if ($method === 'POST') {
        if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
            apiError('TEST_CREATE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem criar testes.', 403);
        }
        $payload = readJsonInput();
        $title = trim((string) ($payload['title'] ?? ''));
        $timeLimitMinutes = (int) ($payload['timeLimitMinutes'] ?? 0);
        $minPassScore = (int) ($payload['minPassScore'] ?? 0);
        $questions = normalizeQuestions($payload['questions'] ?? []);
        $providedId = trim((string) ($payload['id'] ?? ''));

        if ($title === '' || $timeLimitMinutes <= 0 || $minPassScore <= 0) {
            apiError('TEST_CREATE_INVALID_FIELDS', 'Campos obrigatórios inválidos para criar teste.', 422);
        }

        if ($questions === []) {
            apiError('TEST_CREATE_QUESTIONS_REQUIRED', 'O teste precisa de pelo menos uma questão válida.', 422);
        }

        $testId = $providedId !== '' ? $providedId : ('test-' . time());

        $pdo->beginTransaction();
        try {
            $insertTest = $pdo->prepare(
                'INSERT INTO online_tests (id, title, time_limit_minutes, min_pass_score)
                 VALUES (:id, :title, :time_limit_minutes, :min_pass_score)'
            );
            $insertTest->execute([
                'id' => $testId,
                'title' => $title,
                'time_limit_minutes' => $timeLimitMinutes,
                'min_pass_score' => $minPassScore,
            ]);

            $insertQuestion = $pdo->prepare(
                'INSERT INTO online_test_questions
                 (test_id, public_id, question_order, question_text, question_type, options_json, correct_answer, points)
                 VALUES
                 (:test_id, :public_id, :question_order, :question_text, :question_type, :options_json, :correct_answer, :points)'
            );

            foreach ($questions as $question) {
                $insertQuestion->execute([
                    'test_id' => $testId,
                    'public_id' => $question['id'] !== '' ? $question['id'] : ('q-' . uniqid('', true)),
                    'question_order' => $question['order'],
                    'question_text' => $question['text'],
                    'question_type' => $question['type'],
                    'options_json' => $question['options'] !== [] ? json_encode($question['options'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    'correct_answer' => $question['correctAnswer'] !== '' ? $question['correctAnswer'] : null,
                    'points' => $question['points'],
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        $testsStmt = $pdo->prepare('SELECT id, title, time_limit_minutes, min_pass_score FROM online_tests WHERE id = :id LIMIT 1');
        $testsStmt->execute(['id' => $testId]);
        $testRows = $testsStmt->fetchAll();
        $questionStmt = $pdo->prepare(
            'SELECT test_id, public_id, question_text, question_type, options_json, correct_answer, points
             FROM online_test_questions
             WHERE test_id = :id
             ORDER BY question_order ASC, id ASC'
        );
        $questionStmt->execute(['id' => $testId]);

        $tests = mapTestRows($testRows, $questionStmt->fetchAll());
        logAuditEvent(
            $pdo,
            'TEST_CREATED',
            'TEST',
            $testId,
            $actorId,
            null,
            ['title' => $title, 'questions' => count($questions)]
        );
        jsonResponse(['test' => $tests[0] ?? null], 201);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
            apiError('TEST_UPDATE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem editar testes.', 403);
        }
        $payload = readJsonInput();
        $testId = trim((string) ($payload['id'] ?? ''));
        $title = trim((string) ($payload['title'] ?? ''));
        $timeLimitMinutes = (int) ($payload['timeLimitMinutes'] ?? 0);
        $minPassScore = (int) ($payload['minPassScore'] ?? 0);
        $questions = normalizeQuestions($payload['questions'] ?? []);

        if ($testId === '' || $title === '' || $timeLimitMinutes <= 0 || $minPassScore <= 0) {
            apiError('TEST_UPDATE_INVALID_FIELDS', 'Campos obrigatórios inválidos para atualizar teste.', 422);
        }

        if ($questions === []) {
            apiError('TEST_UPDATE_QUESTIONS_REQUIRED', 'O teste precisa de pelo menos uma questão válida.', 422);
        }

        $pdo->beginTransaction();
        try {
            $updateStmt = $pdo->prepare(
                'UPDATE online_tests
                 SET title = :title, time_limit_minutes = :time_limit_minutes, min_pass_score = :min_pass_score
                 WHERE id = :id'
            );
            $updateStmt->execute([
                'id' => $testId,
                'title' => $title,
                'time_limit_minutes' => $timeLimitMinutes,
                'min_pass_score' => $minPassScore,
            ]);

            if ($updateStmt->rowCount() === 0) {
                $existsStmt = $pdo->prepare('SELECT id FROM online_tests WHERE id = :id LIMIT 1');
                $existsStmt->execute(['id' => $testId]);
                if (!$existsStmt->fetch()) {
                    throw new RuntimeException('Teste não encontrado.');
                }
            }

            $deleteQuestions = $pdo->prepare('DELETE FROM online_test_questions WHERE test_id = :id');
            $deleteQuestions->execute(['id' => $testId]);

            $insertQuestion = $pdo->prepare(
                'INSERT INTO online_test_questions
                 (test_id, public_id, question_order, question_text, question_type, options_json, correct_answer, points)
                 VALUES
                 (:test_id, :public_id, :question_order, :question_text, :question_type, :options_json, :correct_answer, :points)'
            );

            foreach ($questions as $question) {
                $insertQuestion->execute([
                    'test_id' => $testId,
                    'public_id' => $question['id'] !== '' ? $question['id'] : ('q-' . uniqid('', true)),
                    'question_order' => $question['order'],
                    'question_text' => $question['text'],
                    'question_type' => $question['type'],
                    'options_json' => $question['options'] !== [] ? json_encode($question['options'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    'correct_answer' => $question['correctAnswer'] !== '' ? $question['correctAnswer'] : null,
                    'points' => $question['points'],
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof RuntimeException) {
                apiError('TEST_NOT_FOUND', $exception->getMessage(), 404);
            }
            throw $exception;
        }

        $testsStmt = $pdo->prepare('SELECT id, title, time_limit_minutes, min_pass_score FROM online_tests WHERE id = :id LIMIT 1');
        $testsStmt->execute(['id' => $testId]);
        $testRows = $testsStmt->fetchAll();
        $questionStmt = $pdo->prepare(
            'SELECT test_id, public_id, question_text, question_type, options_json, correct_answer, points
             FROM online_test_questions
             WHERE test_id = :id
             ORDER BY question_order ASC, id ASC'
        );
        $questionStmt->execute(['id' => $testId]);

        $tests = mapTestRows($testRows, $questionStmt->fetchAll());
        logAuditEvent(
            $pdo,
            'TEST_UPDATED',
            'TEST',
            $testId,
            $actorId,
            null,
            ['title' => $title, 'questions' => count($questions)]
        );
        jsonResponse(['test' => $tests[0] ?? null]);
    }

    if ($method === 'DELETE') {
        if (!in_array($actorRole, ['ADMIN', 'MANAGER'], true)) {
            apiError('TEST_DELETE_FORBIDDEN', 'Apenas ADMIN/GESTOR podem eliminar testes.', 403);
        }
        $testId = trim((string) ($_GET['id'] ?? ''));
        if ($testId === '') {
            apiError('TEST_ID_REQUIRED', 'id do teste é obrigatório.', 422);
        }

        $stmt = $pdo->prepare('DELETE FROM online_tests WHERE id = :id');
        $stmt->execute(['id' => $testId]);
        logAuditEvent(
            $pdo,
            'TEST_DELETED',
            'TEST',
            $testId,
            $actorId
        );

        jsonResponse(['success' => true]);
    }

    apiError('METHOD_NOT_ALLOWED', 'Método não permitido.', 405);
} catch (Throwable $exception) {
    error_log('tests.php error: ' . $exception->getMessage());
    apiError('INTERNAL_SERVER_ERROR', 'Erro no servidor.', 500, ['detail' => $exception->getMessage()]);
}
