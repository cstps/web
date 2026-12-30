<?php

/**
 * 수업 제출물 내려받기 (담당 교사, 관리자).
 *   GET  course_id [user_id] : 범위 고르기와 최근 기록
 *   POST                     : 고른 범위의 제출물을 압축 파일로 보낸다
 *
 * 받은 사람과 범위를 course_work_export 테이블에 먼저 남긴 뒤 보낸다.
 */

require_once('./include/db_info.inc.php');
require_once(__DIR__ . '/include/exam_lock.inc.php');
exam_lock_enforce();
require_once('./include/const.inc.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_work_export.inc.php');

$view_title = '제출물 내려받기';
header('Cache-Control: private, no-store');

function course_work_export_stop($message, $status)
{
    global $OJ_TEMPLATE, $OJ_NAME, $view_errors, $view_title;
    http_response_code($status);
    $view_errors = '<h2>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

$is_post = $_SERVER['REQUEST_METHOD'] === 'POST';
$input = $is_post ? $_POST : $_GET;
$course_id = course_notebook_id($input['course_id'] ?? null);
$user = (string)($_SESSION[$OJ_NAME . '_user_id'] ?? '');

if ($user === '') {
    course_work_export_stop('로그인이 필요합니다.', 403);
}
if ($course_id <= 0 || !course_can_access($course_id) || !course_can_manage_contests($course_id)) {
    course_work_export_stop('제출물을 내려받을 권한이 없습니다.', 403);
}

$view_error = '';

try {
    $course = course_work_query('SELECT course_name FROM course WHERE course_id = ? LIMIT 1', $course_id);
    if (!isset($course[0])) {
        course_work_export_stop('수업을 찾을 수 없습니다.', 404);
    }
    $view_course_name = (string)$course[0]['course_name'];
    $view_lessons = array();
    foreach (course_work_activities($course_id) + course_work_contests($course_id) as $activity) {
        $view_lessons[$activity['lesson_no']] = $activity['lesson_no'];
    }
    sort($view_lessons);
    $view_students = course_work_query(
        'SELECT cs.user_id, cs.student_no, u.nick FROM course_student cs LEFT JOIN users u ON u.user_id = cs.user_id
         WHERE cs.course_id = ? AND cs.status = 1', $course_id);
    usort($view_students, static function ($a, $b) {
        return strnatcasecmp((string)$a['student_no'], (string)$b['student_no']) ?: strnatcasecmp($a['user_id'], $b['user_id']);
    });

    $view_scope = array(
        'student' => is_string($input['user_id'] ?? null) ? $input['user_id'] : '',
        'from' => is_string($input['from'] ?? null) ? intval($input['from']) : ($view_lessons[0] ?? 0),
        'to' => is_string($input['to'] ?? null) ? intval($input['to']) : ($view_lessons ? end($view_lessons) : 0),
        'types' => array_values(array_intersect(array_keys(COURSE_EXPORT_TYPES),
            $is_post ? (is_array($_POST['types'] ?? null) ? $_POST['types'] : array()) : array_keys(COURSE_EXPORT_TYPES))),
        'all' => ($input['all'] ?? '') === '1'
    );
    $picked = null;
    foreach ($view_students as $student) {
        if (strcasecmp($student['user_id'], $view_scope['student']) === 0) {
            $picked = $student;
        }
    }

    if ($is_post) {
        if (!course_notebook_check_token($_POST['token'] ?? null)) {
            course_work_export_stop('로그인 상태가 바뀌었습니다. 화면을 다시 열어 주세요.', 403);
        }
        if ($view_scope['student'] !== '' && $picked === null) {
            throw new InvalidArgumentException('이 수업의 활성 수강생이 아닙니다.');
        }
        if (!$view_scope['types']) {
            throw new InvalidArgumentException('활동 종류를 하나 이상 골라 주세요.');
        }
        if ($view_scope['from'] > $view_scope['to']) {
            throw new InvalidArgumentException('시작 차시가 끝 차시보다 뒤에 있습니다.');
        }

        $plan = course_export_plan($course_id, $view_scope);
        if ($plan['count'] === 0) {
            throw new InvalidArgumentException('고른 범위에 제출물이 없습니다.');
        }
        if ($plan['count'] > COURSE_EXPORT_MAX_FILES || $plan['bytes'] > COURSE_EXPORT_MAX_BYTES) {
            throw new InvalidArgumentException('한 번에 받기에는 너무 큽니다(제출 ' . number_format($plan['count']) . '개, 약 ' .
                number_format($plan['bytes'] / 1048576) . 'MB). 차시를 나누거나 학생을 골라 주세요.');
        }

        // 같은 사람이 동시에 두 번 받지 않게 한다. DB 연결이 이어질 수 있으므로 끝날 때 반드시 푼다.
        $lock = 'course_export_' . md5($user);
        if (intval(course_work_query('SELECT GET_LOCK(?, 0) AS ok', $lock)[0]['ok'] ?? 0) !== 1) {
            throw new InvalidArgumentException('이미 내려받는 중입니다. 끝난 뒤 다시 시도해 주세요.');
        }
        register_shutdown_function(static function () use ($lock) {
            pdo_query('SELECT RELEASE_LOCK(?)', $lock);
        });

        $scope_text = ($picked === null ? '학생 전체 ' . count($plan['students']) . '명'
                : trim($picked['student_no'] . ' ' . $picked['nick'])) . ', ' .
            $view_scope['from'] . '~' . $view_scope['to'] . '차시, ' .
            implode('·', array_intersect_key(COURSE_EXPORT_TYPES, array_flip($view_scope['types']))) . ', ' .
            ($view_scope['all'] ? '모든 제출' : '마지막 제출');
        $dbh->prepare('INSERT INTO course_work_export (course_id, user_id, student_id, scope) VALUES (?, ?, ?, ?)')
            ->execute(array($course_id, $user, $picked['user_id'] ?? null, mb_substr($scope_text, 0, 200, 'UTF-8')));
        $export_id = intval($dbh->lastInsertId());

        // 받는 동안 같은 사람의 다른 화면이 멈추지 않게 세션을 먼저 닫는다.
        session_write_close();
        set_time_limit(0);
        ini_set('display_errors', '0');
        ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $name = course_export_name($view_course_name) . '_' .
            ($picked === null ? '제출물' : course_export_name($picked['student_no'] . ' ' . $picked['nick'])) . '_' . date('Y-m-d') . '.zip';
        header('Content-Type: application/zip');
        header('X-Content-Type-Options: nosniff');
        // Nginx가 큰 파일을 서버에 모아 두지 않고 바로 보내게 한다.
        header('X-Accel-Buffering: no');
        header('Content-Disposition: attachment; filename="course-' . $course_id . '.zip"; filename*=UTF-8\'\'' . rawurlencode($name));

        try {
            $count = course_export_send($plan, $view_scope, $view_course_name, $scope_text);
            $dbh->prepare('UPDATE course_work_export SET file_count = ?, finished_at = NOW() WHERE export_id = ?')
                ->execute(array($count, $export_id));
        } catch (Throwable $e) {
            // 이미 보내기 시작했으므로 오류 화면을 붙이지 않는다. 덜 받은 압축 파일은 열리지 않는다.
            error_log('[course_work_export] ' . $e->getMessage());
        }
        exit;
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $view_error = $e->getMessage();
} catch (Throwable $e) {
    error_log('[course_work_export] ' . $e->getMessage());
    course_work_export_stop('제출물을 모으지 못했습니다. 잠시 후 다시 시도해 주세요.', 500);
}

try {
    $view_exports = course_work_query('SELECT user_id, scope, file_count, started_at, finished_at
        FROM course_work_export WHERE course_id = ? ORDER BY export_id DESC LIMIT 20', $course_id);
} catch (Throwable $e) {
    course_work_export_stop('내려받기 기록 테이블이 없습니다. SQL을 먼저 적용해 주세요.', 500);
}
$view_token = course_notebook_token();

require('template/' . $OJ_TEMPLATE . '/course_work_export.php');
