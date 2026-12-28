<?php

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');

$view_title = 'Notebook 편집';

$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$view_notebook = isset($_SESSION[$OJ_NAME . '_user_id']) && $activity_id > 0
    ? course_notebook_load($activity_id)
    : null;

if ($view_notebook === null || !course_notebook_can_edit($view_notebook)) {
    http_response_code(403);
    $view_errors = '<h2>편집할 수 있는 Notebook이 없습니다. 담당 교사 권한과 수업 상태를 확인해 주세요.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

try {
    $view_files = course_notebook_files($activity_id);
} catch (Throwable $e) {
    error_log('[course_notebook_edit] ' . $e->getMessage());
    http_response_code(500);
    $view_errors = '<h2>수업 자료를 불러오지 못했습니다.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

$view_keeps = course_notebook_keeps($activity_id);
$view_token = course_notebook_token();

course_notebook_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_notebook_edit.php');
