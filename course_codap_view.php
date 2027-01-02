<?php

/**
 * 데이터 시각화 활동 화면. 학생은 작업하고 제출하며, 교사는 학생 화면을 미리 본다.
 */

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_codap.inc.php');
require_once('./include/course_todo.inc.php');

exam_lock_enforce();

$view_title = '데이터 시각화';
$user_id = course_codap_user();
$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$view_codap = $user_id !== '' ? course_codap_load($activity_id) : null;
$view_access = $view_codap !== null ? course_codap_access($view_codap) : null;
$view_message = $user_id === '' ? '로그인이 필요합니다.'
    : '열 수 있는 활동이 없습니다. 공개 여부와 수강 상태를 확인해 주세요.';
$view_status = $user_id === '' ? 403 : 404;

try {
    $state = $view_access === 'student' ? course_codap_state($view_codap, $user_id) : null;

    if ($state !== null && $state['block'] !== '') {
        $view_access = null;
        $view_status = 403;
        $view_message = $state['block'];
    }

    if ($view_access !== null) {
        $draft = $view_access === 'student' ? course_codap_draft($activity_id, $user_id, $state['scope']) : null;
        $active = $view_access === 'student' && intval($view_codap['course_status']) === 1;
        $open = $active && !$state['over'];
        $submissions = $view_access === 'student'
            ? course_codap_student_submissions($view_codap, $user_id, $state['since']) : array();
        $view_data = array(
            'mode' => $view_access,
            'activity_id' => $activity_id,
            'token' => $open ? course_notebook_token() : '',
            'questions' => course_codap_questions($view_codap),
            'files' => course_codap_files($activity_id),
            'answers' => $draft !== null ? (object)json_decode($draft['answers_json'], true) : new stdClass(),
            'document' => $draft !== null && intval($draft['has_document']) === 1
                ? 'course_codap_document.php?activity_id=' . $activity_id : null,
            'revision' => $draft !== null ? $draft['revision'] : '0',
            'can_save' => $open,
            'can_submit' => $open && intval($view_codap['allow_submit']) === 1,
            'closed' => $active && !$open ? '끝난 평가라 저장되지 않습니다.' : '종료된 수업이라 저장되지 않습니다.',
            'submissions' => $submissions,
            // 저장한 내용을 모두 제출했는지. 평가가 끝날 때 같은 것을 또 제출하지 않게 한다.
            'submitted' => $draft === null || (isset($submissions[0]) && $submissions[0]['at'] >= $draft['updated_at']),
            'context' => $state['since'] ?? '',
            'exam' => !$open || $view_codap['exam_id'] === null ? null : array(
                'left' => course_notebook_exam_left($view_codap),
                'only_open' => intval($view_codap['only_open']) === 1,
                'lock_others' => intval($view_codap['lock_others']) === 1,
                'record' => intval($view_codap['record_leave']) === 1,
                'leave' => course_notebook_leave_summary($activity_id, $user_id)
            )
        );

        // 평가 중에는 예전 점수와 의견이 보이지 않으므로 본 것으로 기억하지 않는다.
        if ($view_access === 'student' && $state['since'] === null && !notebook_problem_is($view_codap)) {
            course_todo_seen($activity_id, $user_id);
        }
    }
} catch (Throwable $e) {
    error_log('[course_codap_view] ' . $e->getMessage());
    $view_access = null;
    $view_status = 500;
    $view_message = '활동을 불러오지 못했습니다. 잠시 뒤 다시 시도해 주세요.';
}

if ($view_access === null) {
    http_response_code($view_status);
    $view_errors = '<h2>' . $view_message . '</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

$view_can_edit = course_codap_can_edit($view_codap);

course_codap_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_codap_view.php');
