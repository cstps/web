<?php

/**
 * 차시와 학습 활동 공개 상태 바꾸기 (교사용).
 *
 *   POST target=lesson     lesson_id   visible : 차시만
 *   POST target=activity   activity_id visible : 활동만
 *   POST target=lesson_all lesson_id           : 차시와 그 안의 활동을 모두 공개
 *
 * 화면의 스크립트는 바뀐 상태를 JSON으로 받고, 스크립트를 쓸 수 없으면 수업 화면으로 돌아간다.
 */

$OJ_CACHE_SHARE = false;
$cache_time = 0;

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_visibility.inc.php');

$view_title = '공개 설정';
$wants_json = strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

function course_visibility_json(array $data, $status)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function course_visibility_fail($message, $status)
{
    global $wants_json, $OJ_TEMPLATE, $view_title, $view_errors;

    if ($wants_json) {
        course_visibility_json(array('ok' => false, 'message' => $message), $status);
    }

    http_response_code($status);
    $view_errors = '<h2>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

function course_visibility_number($name)
{
    $value = $_POST[$name] ?? null;

    return is_string($value) &&
        preg_match('/^[1-9][0-9]{0,9}$/D', $value) &&
        intval($value) <= 2147483647
            ? intval($value) : 0;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    course_visibility_fail('잘못된 요청입니다.', 405);
}

if (!isset($_SESSION[$OJ_NAME . '_user_id'])) {
    course_visibility_fail('로그인이 필요합니다. 다시 로그인한 뒤 바꿔 주세요.', 401);
}

if (!course_visibility_token_valid($_POST['token'] ?? null)) {
    course_visibility_fail('화면이 오래되었습니다. 새로고침한 뒤 다시 바꿔 주세요.', 403);
}

$course_id = course_visibility_number('course_id');
$target = $_POST['target'] ?? null;
$visible_raw = $target === 'lesson_all' ? '1' : ($_POST['visible'] ?? null);
$lesson_id = $target === 'activity' ? 0 : course_visibility_number('lesson_id');
$activity_id = $target === 'activity' ? course_visibility_number('activity_id') : 0;

if (
    $course_id <= 0 ||
    !in_array($target, array('lesson', 'activity', 'lesson_all'), true) ||
    !in_array($visible_raw, array('0', '1'), true) ||
    ($lesson_id <= 0 && $activity_id <= 0)
) {
    course_visibility_fail('잘못된 요청 정보입니다.', 400);
}

$visible = intval($visible_raw);

if (!course_can_access($course_id) || !course_can_manage_contests($course_id)) {
    course_visibility_fail('이 수업의 공개 상태를 바꿀 권한이 없습니다.', 403);
}

try {
    if ($activity_id > 0) {
        $rows = pdo_query(
            "SELECT lesson_id
             FROM course_activity
             WHERE activity_id = ? AND course_id = ? AND status = 1
             LIMIT 1",
            $activity_id,
            $course_id
        );

        $lesson_id = is_array($rows) && isset($rows[0])
            ? intval($rows[0]['lesson_id']) : 0;
    }

    $rows = pdo_query(
        "SELECT c.status AS course_status, cl.status AS lesson_status
         FROM course_lesson cl
         INNER JOIN course c ON c.course_id = cl.course_id
         WHERE cl.lesson_id = ? AND cl.course_id = ?
         LIMIT 1",
        $lesson_id,
        $course_id
    );

    if ($rows === false) {
        throw new RuntimeException('차시 조회 실패');
    }

    if (!isset($rows[0])) {
        course_visibility_fail('차시나 활동을 찾을 수 없습니다.', 404);
    }

    if (
        intval($rows[0]['course_status']) !== 1 ||
        intval($rows[0]['lesson_status']) !== 1
    ) {
        course_visibility_fail('종료된 수업이나 비활성 차시는 바꿀 수 없습니다.', 409);
    }

    if ($target === 'lesson') {
        course_visibility_set_lesson($course_id, $lesson_id, $visible);

    } else {
        // 활동을 먼저 공개하고 차시를 나중에 열어, 일부만 보이는 순간을 줄인다.
        foreach (course_visibility_activities($course_id, $lesson_id) as $activity) {
            if (
                $target === 'activity'
                    ? intval($activity['activity_id']) === $activity_id
                    : !course_activity_is_open($activity)
            ) {
                course_visibility_set_activity($course_id, $activity, $visible);
            }
        }

        if ($target === 'lesson_all') {
            course_visibility_set_lesson($course_id, $lesson_id, 1);
        }
    }

    $state = course_visibility_lesson_state($course_id, $lesson_id);

} catch (Throwable $exception) {
    error_log('[course_visibility] ' . $exception->getMessage());
    course_visibility_fail('공개 상태를 바꾸지 못했습니다. 새로고침해 지금 상태를 확인해 주세요.', 500);
}

if ($wants_json) {
    course_visibility_json(array('ok' => true, 'lesson' => $state), 200);
}

header('Location: course_view.php?course_id=' . $course_id . '#lesson-' . $lesson_id, true, 303);
exit;
