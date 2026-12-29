<?php

$draw_source_buffer_level = ob_get_level();
ob_start();

function drawproblem_submission_source_reply(array $data, $status)
{
    global $draw_source_buffer_level;

    while (ob_get_level() > $draw_source_buffer_level) {
        ob_end_clean();
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE |
        JSON_THROW_ON_ERROR
    );
    exit;
}

function drawproblem_submission_source_fail($message, $status)
{
    drawproblem_submission_source_reply(array(
        'ok' => false,
        'message' => $message,
    ), $status);
}

try {
    require_once(__DIR__ . '/include/db_info.inc.php');
    require_once(__DIR__ . '/include/exam_lock.inc.php');
    exam_lock_enforce();
    require_once(__DIR__ . '/scripts/simulation_problem_submission_source.php');

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        drawproblem_submission_source_fail('GET 요청만 허용됩니다.', 405);
    }

    $user_id = $_SESSION[$OJ_NAME . '_user_id'] ?? null;

    if (!is_string($user_id) || trim($user_id) === '') {
        drawproblem_submission_source_fail(
            '로그인 후 제출 코드를 확인할 수 있습니다.',
            401
        );
    }

    $context = $_GET['performance_context'] ?? null;

    if (!is_string($context)) {
        throw new InvalidArgumentException('화면의 수행 기준을 확인하지 못했습니다.');
    }

    if (
        pdo_query('SELECT 1') === false ||
        !isset($dbh) ||
        !($dbh instanceof PDO)
    ) {
        throw new RuntimeException('제출 코드 조회용 DB 연결 실패');
    }

    $submission = simulation_problem_submission_source(
        $dbh,
        $_GET['problem_id'] ?? null,
        $_GET['submission_id'] ?? null,
        $context
    );

    drawproblem_submission_source_reply(
        array('ok' => true) + $submission,
        200
    );

} catch (SimulationPerformanceContextException $exception) {
    drawproblem_submission_source_fail($exception->getMessage(), 409);

} catch (SimulationProblemSubmissionSourceBlockedException $exception) {
    drawproblem_submission_source_fail($exception->getMessage(), 403);

} catch (SimulationProblemSubmissionSourceNotFoundException $exception) {
    drawproblem_submission_source_fail($exception->getMessage(), 404);

} catch (SimulationProblemReaderNotFoundException $exception) {
    drawproblem_submission_source_fail(
        '문제를 찾을 수 없거나 공개되지 않은 문제입니다.',
        404
    );

} catch (UnexpectedValueException $exception) {
    drawproblem_submission_source_fail('제출 코드 조회 권한이 없습니다.', 403);

} catch (InvalidArgumentException $exception) {
    drawproblem_submission_source_fail('제출 번호가 올바르지 않습니다.', 400);

} catch (Throwable $exception) {
    error_log('[drawproblem_submission_source] ' . $exception->getMessage());
    drawproblem_submission_source_fail('제출 코드를 불러오지 못했습니다.', 500);
}
