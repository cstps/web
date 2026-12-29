<?php

/**
 * 학생의 그림 활동 평가 화면이 쓰는 요청. 모두 POST이며 JSON으로 답한다.
 *   action=time               평가의 남은 시간 확인
 *   action=begin, leave, back 평가 시작 확인, 화면 이탈과 복귀 기록
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_simulation_exam.inc.php');

function simulation_exam_fail($status, $reason, $message)
{
    course_notebook_json(array('ok' => false, 'reason' => $reason, 'message' => $message), $status);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    simulation_exam_fail(405, 'request', '잘못된 요청입니다.');
}

if (!course_notebook_check_token($_POST['token'] ?? null)) {
    simulation_exam_fail(403, 'login', '로그인이 끊겼습니다. 새 창에서 다시 로그인한 뒤 이 화면을 새로고침해 주세요.');
}

$user_id = (string)$_SESSION[$OJ_NAME . '_user_id'];
$activity_id = course_notebook_id($_POST['activity_id'] ?? null);
$action = $_POST['action'] ?? '';

session_write_close();

if (!in_array($action, array('time', 'begin', 'leave', 'back'), true)) {
    simulation_exam_fail(400, 'request', '지원하지 않는 요청입니다.');
}

try {
    $activity = $activity_id > 0 ? course_simulation_exam_load($activity_id) : null;

    if ($activity === null || !course_notebook_is_student($activity) || intval($activity['course_status']) !== 1) {
        simulation_exam_fail(403, 'closed', '열 수 없는 활동입니다.');
    }

    $exam_left = course_notebook_exam_left($activity);

    if ($action !== 'time' && $exam_left > 0 && intval($activity['record_leave']) === 1) {
        course_notebook_store_leave($activity_id, $user_id, $action, $_POST);
    }

    $answer = array('ok' => true, 'exam_left' => $exam_left);
    if ($action !== 'time') {
        $answer['leave'] = course_notebook_leave_summary($activity_id, $user_id);
    }
} catch (Throwable $e) {
    error_log('[course_simulation_exam_work] ' . $e->getMessage());
    simulation_exam_fail(500, 'server', '기록하지 못했습니다.');
}

course_notebook_json($answer);
