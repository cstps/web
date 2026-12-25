<?php

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');

$view_title = 'Notebook';

if (!isset($_SESSION[$OJ_NAME . '_user_id'])) {
    http_response_code(403);
    $view_errors = '<h2>로그인이 필요합니다.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$view_notebook = $activity_id > 0 ? course_notebook_load($activity_id) : null;
$view_access = $view_notebook !== null ? course_notebook_access($view_notebook) : null;

// 없는 활동과 권한이 없는 활동을 구분해서 알려 주지 않는다.
if ($view_access === null) {
    http_response_code(404);
    $view_errors = '<h2>열 수 있는 Notebook이 없습니다. 공개 여부와 수강 상태를 확인해 주세요.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

$view_can_edit = course_notebook_can_edit($view_notebook);

try {
    $view_files = course_notebook_files($activity_id);
} catch (Throwable $e) {
    error_log('[course_notebook_view] ' . $e->getMessage());
    http_response_code(500);
    $view_errors = '<h2>수업 자료를 불러오지 못했습니다.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_notebook_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_notebook_view.php');
