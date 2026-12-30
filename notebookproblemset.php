<?php

/**
 * 데이터 과학·인공지능·데이터 시각화 문제 목록. 누구나 볼 수 있고, 풀려면 로그인해야 한다.
 */

$OJ_CACHE_SHARE = false;
$cache_time = 0;

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./scripts/simulation_problem_permissions.php');

header('Cache-Control: private, no-store');
header('Vary: Cookie', false);

$view_field = is_string($_GET['field'] ?? null) && isset(NOTEBOOK_PROBLEM_FIELDS[$_GET['field']])
    ? $_GET['field'] : 'data';
$view_title = NOTEBOOK_PROBLEM_FIELDS[$view_field] . ' 문제';
$view_user = notebook_problem_user();

$view_problems = pdo_query(
    "SELECT p.activity_id, p.topic, p.level, p.answer_key <> '' AS auto_graded, a.title, a.description
     FROM notebook_problem p
     INNER JOIN course_activity a ON a.activity_id = p.activity_id
     WHERE p.field = ? AND a.visible = 1 AND a.status = 1
     ORDER BY p.level, p.topic, p.activity_id",
    $view_field
);
$progress = $view_user === '' ? array() : pdo_query(
    "SELECT s.activity_id, MAX(g.score) AS best, MAX(r.max_score) AS max_score
     FROM course_notebook_submission s
     INNER JOIN notebook_problem p ON p.activity_id = s.activity_id
     LEFT JOIN course_notebook_grade g ON g.submission_id = s.submission_id
     LEFT JOIN course_notebook_grading r ON r.activity_id = s.activity_id AND r.is_released = 1
     WHERE s.user_id = ?
     GROUP BY s.activity_id
     UNION ALL
     SELECT s.activity_id, MAX(g.score), MAX(IF(r.is_released = 1, r.max_score, NULL))
     FROM course_codap_submission s
     INNER JOIN notebook_problem p ON p.activity_id = s.activity_id
     INNER JOIN course_codap r ON r.activity_id = s.activity_id
     LEFT JOIN course_codap_grade g ON g.submission_id = s.submission_id
     WHERE s.user_id = ?
     GROUP BY s.activity_id",
    $view_user,
    $view_user
);

if ($view_problems === false || $progress === false) {
    http_response_code(500);
    $view_errors = '<h2>문제 목록을 불러오지 못했습니다.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

// 내 상태: 만점이면 통과, 점수가 있으면 점수, 채점 전이면 제출함
$view_status = array();

foreach ($progress as $row) {
    $best = $row['max_score'] === null ? null : notebook_problem_best($row['best']);
    $view_status[$row['activity_id']] = array(
        'passed' => $best !== null && (float)$best >= (float)$row['max_score'],
        'text' => $best === null ? '제출함' : $best . ' / ' . intval($row['max_score']) . '점'
    );
}

try {
    $view_can_manage = $view_user !== '' && pdo_query('SELECT 1') !== false &&
        simulation_problem_can_create(simulation_problem_current_actor($dbh));
} catch (Throwable $e) {
    error_log('[notebookproblemset] ' . $e->getMessage());
    $view_can_manage = false;
}

require('template/' . $OJ_TEMPLATE . '/notebookproblemset.php');

function notebook_problem_best($value)
{
    return $value === null ? null : (string)(float)$value;
}
