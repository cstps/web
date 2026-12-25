<?php

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');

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
$view_content = (string)$view_notebook['content_json'];
$view_work = null;

try {
    $view_files = course_notebook_files($activity_id);

    // 학생에게는 저장한 작업을 이어서 보여 준다. 교사는 원본을 미리 본다.
    if ($view_access === 'student') {
        $user_id = (string)$_SESSION[$OJ_NAME . '_user_id'];
        $context = course_notebook_context($user_id);
        $draft = course_notebook_draft($activity_id, $user_id, $context);
        $open = intval($view_notebook['course_status']) === 1;

        if ($draft !== null) {
            $view_content = course_notebook_apply_locks($draft['content_json'], $view_content);
        }

        $view_work = array(
            'activity_id' => $activity_id,
            'token' => course_notebook_token(),
            'context' => $context,
            'revision' => $draft !== null ? $draft['revision'] : '0',
            'base_revision' => $draft !== null ? $draft['base_revision'] : (string)$view_notebook['revision'],
            'original_revision' => (string)$view_notebook['revision'],
            'backup_key' => 'nb-' . $activity_id . '-' . substr(hash('sha256', $user_id . '|' . $context), 0, 16),
            'can_save' => $open,
            'can_submit' => $open && intval($view_notebook['allow_submit']) === 1,
            'block_clipboard' => course_notebook_blocks_clipboard($view_notebook, $context),
            'answers' => course_notebook_answer_cells((string)$view_notebook['content_json']),
            'submissions' => course_notebook_with_grades(
                course_notebook_submissions($activity_id, $user_id, $context), $activity_id, $user_id
            )
        );
    }
} catch (Throwable $e) {
    error_log('[course_notebook_view] ' . $e->getMessage());
    http_response_code(500);
    $view_errors = '<h2>수업 자료를 불러오지 못했습니다.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_notebook_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_notebook_view.php');
