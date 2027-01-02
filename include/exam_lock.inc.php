<?php

/**
 * '이 활동만 열기'를 켠 활동별 평가 중에 다른 화면을 막는다.
 *
 * 학생이 지금 치르는 평가를 찾아, 평가 활동과 수업 목록 밖의 화면이면 안내만 보여 주고 끝낸다.
 *   - 화면: template/syzoj/header.php에서 모두 확인한다. 새 화면도 따로 넣지 않아도 막힌다.
 *   - 제출, 자동 저장, 내려받기처럼 공통 머리글을 쓰지 않는 요청: 각 파일에서 exam_lock_enforce()를 부른다.
 *
 * db_info.inc.php를 먼저 불러온 뒤 사용한다.
 */

require_once(__DIR__ . '/course_functions.inc.php');

// 평가 중에도 열 수 있는 화면. 평가 활동으로 가는 길과 로그인 관련 화면만 둔다.
const EXAM_LOCK_OPEN_PAGES = array(
    'index.php', 'my_course_list.php', 'my_course_view.php',
    'login.php', 'loginpage.php', 'logout.php', 'lostpassword.php', 'lostpassword2.php'
);

/**
 * 학생이 지금 치르고 있는, 다른 화면을 막는 평가 목록.
 * 활동과 차시가 공개된 평가만 본다. 없으면 빈 배열.
 */
function exam_lock_exams($user_id)
{
    $rows = pdo_query(
        "SELECT x.activity_id, a.activity_type, a.title, a.course_id
         FROM course_notebook_exam x
         INNER JOIN course_activity a
           ON a.activity_id = x.activity_id AND a.status = 1 AND a.visible = 1
         INNER JOIN course_lesson l
           ON l.lesson_id = a.lesson_id AND l.status = 1 AND l.visible = 1
         INNER JOIN course c
           ON c.course_id = a.course_id AND c.status = 1
         INNER JOIN course_student cs
           ON cs.course_id = a.course_id AND cs.user_id = ? AND cs.status = 1
         WHERE x.ends_at > NOW() AND x.lock_others = 1",
        $user_id
    );

    return is_array($rows) ? $rows : array();
}

function exam_lock_enforce()
{
    global $OJ_NAME;

    $user_id = $_SESSION[$OJ_NAME . '_user_id'] ?? null;
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));

    if (
        !is_string($user_id) || $user_id === '' ||
        isset($_SESSION[$OJ_NAME . '_administrator']) ||
        isset($_SESSION[$OJ_NAME . '_source_browser']) ||
        in_array($script, EXAM_LOCK_OPEN_PAGES, true)
    ) {
        return;
    }

    $exams = array_filter(exam_lock_exams($user_id), static function ($exam) {
        // 담당 교사가 학생으로도 등록된 경우에는 막지 않는다.
        $course_id = intval($exam['course_id']);
        return !(course_can_access($course_id) && course_can_manage_contests($course_id));
    });

    if (!$exams) {
        return;
    }

    if (preg_match('/^course_(simulation|notebook|codap)_/', $script) === 1) {
        $activity_id = $_POST['activity_id'] ?? $_GET['activity_id'] ?? '';
        if (is_string($activity_id) && in_array($activity_id, array_map('strval', array_column($exams, 'activity_id')), true)) {
            return;
        }
    }

    exam_lock_page($exams);
}

function exam_lock_page(array $exams)
{
    $message = '평가 중에는 다른 화면을 열 수 없습니다. 평가 화면으로 돌아가 주세요.';

    while (ob_get_level() > 0 && ob_end_clean()) {
        continue;
    }

    http_response_code(403);
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');

    if (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') === false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => false, 'code' => 'exam_locked', 'message' => $message), JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>평가 중입니다</title>
    <style>
        body { max-width: 560px; margin: 12vh auto 0; padding: 0 20px; color: #1f2933; font: 17px/1.65 system-ui, sans-serif; }
        h1 { font-size: 24px; }
        a { display: block; margin: 12px 0; padding: 12px 16px; border-radius: 8px; background: #0b6e99; color: #fff;
            font-weight: 700; text-align: center; text-decoration: none; }
    </style>
</head>
<body>
    <h1>평가 중입니다</h1>
    <p><?= $message ?></p>
    <?php foreach ($exams as $exam): ?>
        <a href="/<?= in_array($exam['activity_type'], array('notebook', 'codap'), true) ? 'course_' . $exam['activity_type'] . '_view' : 'course_simulation_view' ?>.php?activity_id=<?= intval($exam['activity_id']) ?>"><?=
            htmlspecialchars((string)$exam['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> 평가로 돌아가기</a>
    <?php endforeach; ?>
</body>
</html>
    <?php
    exit;
}
