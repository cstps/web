<?php

/**
 * 교사용 Notebook 진행·제출 현황. format=json이면 자동 새로고침용 자료를 보낸다.
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');

$view_title = 'Notebook 제출 현황';
$as_json = ($_GET['format'] ?? '') === 'json';
$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$view_notebook = isset($_SESSION[$OJ_NAME . '_user_id']) && $activity_id > 0
    ? course_notebook_load($activity_id)
    : null;
$view_students = null;

if ($view_notebook !== null && course_notebook_access($view_notebook) === 'manager') {
    try {
        $view_students = course_notebook_class_progress($activity_id, intval($view_notebook['course_id']));
        $view_grading = course_notebook_grading($activity_id);
    } catch (Throwable $e) {
        error_log('[course_notebook_submissions] ' . $e->getMessage());
        if ($as_json) {
            course_notebook_json(array('ok' => false, 'message' => '현황을 불러오지 못했습니다.'), 500);
        }
    }
}

if ($as_json) {
    course_notebook_json(
        $view_students === null
            ? array('ok' => false, 'message' => '볼 권한이 없습니다. 다시 로그인해 주세요.')
            : array('ok' => true, 'students' => $view_students, 'grading' => $view_grading),
        $view_students === null ? 403 : 200
    );
}

ob_end_clean();

if ($view_students === null) {
    http_response_code(403);
    $view_errors = '<h2>제출 현황을 볼 수 없습니다. 담당 교사 권한을 확인해 주세요.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_notebook_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_notebook_submissions.php');
