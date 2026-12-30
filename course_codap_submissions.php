<?php

/**
 * 교사용 제출 현황.
 *   format=json                 : 자동 새로고침용 자료
 *   format=works                : 학생별 마지막 제출의 그래프 그림과 답 (모아 보기)
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_codap.inc.php');

$view_title = '시각화 제출 현황';
$format = $_GET['format'] ?? '';
$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$view_codap = course_codap_user() !== '' ? course_codap_load($activity_id) : null;
$view_students = null;

if ($view_codap !== null && course_codap_access($view_codap) === 'manager') {
    try {
        if ($format === 'works') {
            // 그림이 들어 있어 클 수 있으므로 필요한 제출 하나씩만 보낸다.
            $rows = pdo_query(
                'SELECT answers_json, images_json FROM course_codap_submission WHERE submission_id = ? AND activity_id = ? LIMIT 1',
                course_notebook_id($_GET['submission_id'] ?? null),
                $activity_id
            );
            if (!is_array($rows) || !isset($rows[0])) {
                course_codap_fail(404, 'closed', '제출을 찾을 수 없습니다.');
            }
            course_codap_json(array(
                'ok' => true, 'answers' => json_decode($rows[0]['answers_json']), 'images' => json_decode($rows[0]['images_json'])
            ));
        }
        $view_students = course_codap_class($view_codap);
    } catch (Throwable $e) {
        error_log('[course_codap_submissions] ' . $e->getMessage());
        if ($format !== '') {
            course_codap_fail(500, 'server', '현황을 불러오지 못했습니다.');
        }
    }
}

if ($view_students !== null) {
    $view_data = array(
        'ok' => true, 'activity_id' => $activity_id, 'students' => $view_students,
        'questions' => count(course_codap_questions($view_codap)),
        'grading' => array('max' => intval($view_codap['max_score']), 'released' => intval($view_codap['is_released']) === 1)
    );
}

if ($format !== '') {
    if ($view_students === null) {
        course_codap_fail(403, 'closed', '볼 권한이 없습니다. 다시 로그인해 주세요.');
    }
    course_codap_json($view_data);
}

ob_end_clean();

if ($view_students === null) {
    http_response_code(403);
    $view_errors = '<h2>제출 현황을 볼 수 없습니다. 담당 교사 권한을 확인해 주세요.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

$view_can_edit = course_codap_can_edit($view_codap);
$view_data['token'] = $view_can_edit ? course_notebook_token() : null;

course_codap_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_codap_submissions.php');
