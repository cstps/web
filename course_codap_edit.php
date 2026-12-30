<?php

/**
 * 데이터 시각화 활동 편집 (교사)
 *   GET   편집 화면
 *   POST  제목, 설명, 질문, 제출 허용 저장. JSON으로 답한다.
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_codap.inc.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $codap = course_codap_post();

    if ($codap === null || !course_codap_can_edit($codap)) {
        course_codap_fail(403, 'closed', '저장할 권한이 없거나 종료된 수업입니다.');
    }

    global $dbh;
    $activity_id = intval($codap['activity_id']);

    try {
        $title = course_codap_plain(trim(course_codap_text($_POST['title'] ?? null, 85, '제목')), '제목');
        $description = course_codap_plain(trim(course_codap_text($_POST['description'] ?? null, 5000, '안내')), '안내');
        $questions = course_codap_read_questions($_POST['questions'] ?? null);

        if ($title === '') {
            throw new CourseCodapException(400, 'request', '제목을 써 주세요.');
        }

        $dbh->beginTransaction();
        $lock = $dbh->prepare('SELECT CAST(revision AS CHAR) FROM course_codap WHERE activity_id = ? FOR UPDATE');
        $lock->execute(array($activity_id));
        $revision = (string)$lock->fetchColumn();
        $lock->closeCursor();

        if ($revision !== ($_POST['revision'] ?? null)) {
            throw new CourseCodapException(409, 'conflict', '다른 화면에서 먼저 저장했습니다. 고친 글을 복사해 둔 뒤 새로고침해 주세요.');
        }

        $dbh->prepare(
            'UPDATE course_codap SET questions_json = ?, allow_submit = ?, updated_by = ?, revision = revision + 1
             WHERE activity_id = ?'
        )->execute(array($questions, ($_POST['allow_submit'] ?? '') === '1' ? 1 : 0, course_codap_user(), $activity_id));
        $dbh->prepare(
            "UPDATE course_activity SET title = ?, description = ?
             WHERE activity_id = ? AND activity_type = 'codap' AND status = 1"
        )->execute(array($title, $description, $activity_id));
        $dbh->commit();
    } catch (Throwable $e) {
        course_codap_caught($e, 'course_codap_edit');
    }

    course_codap_json(array(
        'ok' => true, 'revision' => (string)(intval($revision) + 1), 'questions' => json_decode($questions)
    ));
}

$view_title = '데이터 시각화 편집';
$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$view_codap = course_codap_user() !== '' ? course_codap_load($activity_id) : null;
$view_files = null;

if ($view_codap !== null && course_codap_can_edit($view_codap)) {
    try {
        $view_files = course_codap_files($activity_id);
    } catch (Throwable $e) {
        error_log('[course_codap_edit] ' . $e->getMessage());
    }
}

ob_end_clean();

if ($view_files === null) {
    http_response_code(403);
    $view_errors = '<h2>편집할 수 있는 활동이 없습니다. 담당 교사 권한과 수업 상태를 확인해 주세요.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_codap_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_codap_edit.php');
