<?php

require_once(__DIR__ . '/simulation_problem_submission_history.php');
require_once(dirname(__DIR__) . '/include/course_functions.inc.php');

class SimulationProblemSubmissionSourceNotFoundException extends RuntimeException
{
}

class SimulationProblemSubmissionSourceBlockedException extends RuntimeException
{
}

// 본인이 제출한 코드 한 건을 읽는다.
// 제출 이력과 같은 권한·수행모드 기준을 적용하고 다른 사용자의 제출은 찾지 않는다.
function simulation_problem_submission_source(
    PDO $connection,
    $problem_id,
    $submission_id,
    $expected_context
) {
    global $OJ_NAME;

    if ($connection->inTransaction()) {
        throw new RuntimeException('제출 코드는 트랜잭션 밖에서 조회해 주세요.');
    }

    $problem_id = simulation_problem_reader_positive_id($problem_id);
    $submission_id = simulation_problem_reader_positive_id($submission_id);
    $actor = simulation_problem_current_actor($connection);
    $user_id = $actor['user_id'];

    if ($user_id === '') {
        throw new UnexpectedValueException('로그인 후 제출 코드를 확인할 수 있습니다.');
    }

    $source_browser = isset($_SESSION[$OJ_NAME . '_source_browser']);

    // 일반 문제와 같이 수행모드, 차시별 평가, 사이트 전체 수행평가 모드에서는
    // 언제 제출했는지와 관계없이 코드를 보여 주지 않는다.
    if (
        !$source_browser &&
        !$actor['administrator'] &&
        (
            oj_site_exam_mode_on() ||
            course_should_hide_submitted_code($user_id)
        )
    ) {
        throw new SimulationProblemSubmissionSourceBlockedException(
            '수행평가 중에는 제출한 코드를 볼 수 없습니다.'
        );
    }

    simulation_problem_reader_latest($connection, $actor, $problem_id);

    $cutoff = simulation_performance_history_cutoff($user_id, $source_browser);
    simulation_assert_performance_context($expected_context, $cutoff);

    $scope_sql = '';
    $arguments = array($submission_id, $problem_id, $user_id);

    if ($cutoff !== null) {
        $scope_sql =
            ' AND s.performance_context = ? AND s.submitted_at >= ?';
        $arguments[] = $cutoff;
        $arguments[] = $cutoff;
    }

    $statement = simulation_problem_history_statement(
        $connection,
        'SELECT
            CAST(s.submission_id AS CHAR) AS submission_id,
            s.submission_no, s.submitted_at, s.source_code,
            v.version_no, v.source_language
         FROM simulation_problem_submission s
         INNER JOIN simulation_problem_version v
           ON v.version_id = s.version_id
         WHERE s.submission_id = ? AND v.problem_id = ? AND s.user_id = ?' .
         $scope_sql,
        $arguments
    );
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    $statement->closeCursor();

    // 없는 제출과 다른 사용자의 제출을 구별해 알리지 않는다.
    if (!$row) {
        throw new SimulationProblemSubmissionSourceNotFoundException(
            '제출한 코드를 찾을 수 없습니다.'
        );
    }

    // 조회 도중 수행모드가 바뀌었으면 코드를 돌려주지 않는다.
    simulation_checked_performance_context(
        $user_id,
        $cutoff ?? '',
        $source_browser
    );

    return array(
        'problem_id' => $problem_id,
        'submission_id' => (string)$row['submission_id'],
        'submission_no' => (string)$row['submission_no'],
        'version_no' => (string)$row['version_no'],
        'submitted_at' => (string)$row['submitted_at'],
        'source_language' => (string)$row['source_language'],
        'source_code' => (string)$row['source_code'],
    );
}
