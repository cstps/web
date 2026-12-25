<?php

/**
 * 교사용 답 모아 보기. 질문마다 반 전체의 답을 한 화면에 보여 준다.
 */

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');

$view_title = 'Notebook 답 모아 보기';
$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$view_notebook = isset($_SESSION[$OJ_NAME . '_user_id']) && $activity_id > 0
    ? course_notebook_load($activity_id)
    : null;
$view_students = null;

if ($view_notebook !== null && course_notebook_access($view_notebook) === 'manager') {
    try {
        $view_questions = course_notebook_answer_cells((string)$view_notebook['content_json']);
        $view_students = course_notebook_class_answers(
            $activity_id,
            course_notebook_class_progress($activity_id, intval($view_notebook['course_id'])),
            array_column($view_questions, 'id')
        );
    } catch (Throwable $e) {
        error_log('[course_notebook_answers] ' . $e->getMessage());
        $view_students = null;
    }
}

if ($view_students === null) {
    http_response_code(403);
    $view_errors = '<h2>답을 볼 수 없습니다. 담당 교사 권한을 확인해 주세요.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_notebook_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_notebook_answers.php');
