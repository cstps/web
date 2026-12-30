<?php

/**
 * 학생 한 명이 Notebook 답 칸과 데이터 시각화 질문에 쓴 글을 모아 JSON으로 돌려준다 (수업 담당자용, GET).
 * 제출본을 모두 읽으므로 학생 학습현황 화면에서 단추를 눌렀을 때만 부른다.
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_work_record.inc.php');

$course_id = course_notebook_id($_GET['course_id'] ?? null);
$user_id = $_GET['user_id'] ?? '';

if (!isset($_SESSION[$OJ_NAME . '_user_id'])) {
    course_notebook_json(array('ok' => false, 'message' => '로그인이 필요합니다.'), 403);
}
if ($course_id <= 0 || !is_string($user_id) || $user_id === '' || strlen($user_id) > 48) {
    course_notebook_json(array('ok' => false, 'message' => '잘못된 요청입니다.'), 400);
}
if (!course_can_view_student_records($course_id)) {
    course_notebook_json(array('ok' => false, 'message' => '학생 기록을 볼 권한이 없습니다.'), 403);
}

session_write_close();

try {
    // 이 수업에 등록된 학생의 기록만 보여 준다.
    $rows = course_work_query('SELECT user_id FROM course_student WHERE course_id = ? AND user_id = ? LIMIT 1', $course_id, $user_id);
    if (!$rows) {
        course_notebook_json(array('ok' => false, 'message' => '이 수업에 등록되지 않은 학생입니다.'), 404);
    }
    $answers = course_work_answers(course_work_student($course_id, $rows[0]['user_id']));
} catch (Throwable $e) {
    error_log('[course_student_answers] ' . $e->getMessage());
    course_notebook_json(array('ok' => false, 'message' => '학생이 쓴 글을 불러오지 못했습니다.'), 500);
}

course_notebook_json(array('ok' => true, 'count' => count($answers), 'text' => implode("\n\n", $answers)));
