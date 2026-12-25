<?php

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    course_notebook_json(array('ok' => false, 'message' => '저장 요청만 허용합니다.'), 405);
}

if (!course_notebook_check_token($_POST['token'] ?? null)) {
    course_notebook_json(array(
        'ok' => false,
        'message' => '로그인 상태를 확인하지 못했습니다. ipynb로 내려받아 보관한 뒤 다시 로그인해 주세요.'
    ), 403);
}

$activity_id = course_notebook_id($_POST['activity_id'] ?? null);
$notebook = $activity_id > 0 ? course_notebook_load($activity_id) : null;

if ($notebook === null || !course_notebook_can_edit($notebook)) {
    course_notebook_json(array('ok' => false, 'message' => '저장할 권한이 없거나 종료된 수업입니다.'), 403);
}

$title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
$description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
$revision = $_POST['revision'] ?? null;

if (
    $title === '' || strlen($title) > 255 || strlen($description) > 65535 ||
    !is_string($revision) || preg_match('/^[1-9][0-9]{0,18}$/D', $revision) !== 1
) {
    course_notebook_json(array('ok' => false, 'message' => '제목을 확인해 주세요. 한글은 85자까지 쓸 수 있습니다.'), 400);
}

try {
    $content = course_notebook_normalize($_POST['content'] ?? null);
} catch (InvalidArgumentException $e) {
    course_notebook_json(array('ok' => false, 'message' => $e->getMessage()), 400);
}

global $dbh;

try {
    $dbh->beginTransaction();

    $lock = $dbh->prepare('SELECT revision FROM course_notebook WHERE activity_id = ? FOR UPDATE');
    $lock->execute(array($activity_id));
    $current = $lock->fetchColumn();
    $lock->closeCursor();

    if ((string)$current !== $revision) {
        $dbh->rollBack();
        course_notebook_json(array(
            'ok' => false,
            'message' => '다른 화면에서 먼저 저장했습니다. 지금 내용을 ipynb로 내려받은 뒤 새로고침해 주세요.'
        ), 409);
    }

    $update = $dbh->prepare(
        'UPDATE course_notebook
         SET content_json = ?, allow_submit = ?, updated_by = ?, revision = revision + 1
         WHERE activity_id = ?'
    );
    $update->execute(array(
        $content,
        ($_POST['allow_submit'] ?? '') === '1' ? 1 : 0,
        (string)$_SESSION[$OJ_NAME . '_user_id'],
        $activity_id
    ));

    $activity = $dbh->prepare(
        "UPDATE course_activity
         SET title = ?, description = ?
         WHERE activity_id = ? AND activity_type = 'notebook' AND status = 1"
    );
    $activity->execute(array($title, $description, $activity_id));

    $dbh->commit();
} catch (Throwable $e) {
    if ($dbh instanceof PDO && $dbh->inTransaction()) {
        $dbh->rollBack();
    }
    error_log('[course_notebook_save] ' . $e->getMessage());
    course_notebook_json(array('ok' => false, 'message' => '저장하지 못했습니다. 잠시 뒤 다시 시도해 주세요.'), 500);
}

course_notebook_json(array('ok' => true, 'revision' => (string)(intval($revision) + 1)));
