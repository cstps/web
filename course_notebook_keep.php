<?php

/**
 * 학생이 보관하는 Notebook 파일. 수업과 학생마다 따로 보관하므로 여러 차시에서 이어서 쓸 수 있다.
 *   GET  activity_id, file_id                  : 내려받기 (본인, 담당 교사)
 *   POST action=save, activity_id, data_file   : 보관. 같은 이름이 있으면 새 내용으로 바꾼다 (본인)
 *   POST action=delete, activity_id, file_id   : 삭제 (본인)
 *   POST action=switch, activity_id, on        : 이 Notebook에서 보관 기능 켜고 끄기 (교사)
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');

function notebook_keep_fail($status, $message)
{
    course_notebook_json(array('ok' => false, 'message' => $message), $status);
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
$storage = course_notebook_storage_dir();
$user_id = (string)($_SESSION[$OJ_NAME . '_user_id'] ?? '');

if ($method === 'GET') {
    $activity_id = course_notebook_id($_GET['activity_id'] ?? null);
    $file_id = course_notebook_id($_GET['file_id'] ?? null);
    $notebook = $user_id !== '' && $activity_id > 0 ? course_notebook_load($activity_id) : null;
    $access = $notebook !== null ? course_notebook_access($notebook) : null;
    $rows = $access !== null && $file_id > 0
        ? pdo_query(
            'SELECT user_id, original_name, stored_name, file_size
             FROM course_notebook_student_file WHERE file_id = ? AND course_id = ? LIMIT 1',
            $file_id,
            intval($notebook['course_id'])
        )
        : array();
    $file = is_array($rows) && isset($rows[0]) ? $rows[0] : null;

    if (
        $file === null ||
        ($access === 'student' && (
            strcasecmp($user_id, (string)$file['user_id']) !== 0 || !course_notebook_keeps($activity_id)
        ))
    ) {
        notebook_keep_fail(404, '받을 수 있는 파일이 없습니다.');
    }

    $path = $storage . '/' . $file['stored_name'];

    if (
        preg_match('/^[a-f0-9]{64}$/D', (string)$file['stored_name']) !== 1 ||
        is_link($path) || !is_file($path) || filesize($path) !== intval($file['file_size'])
    ) {
        error_log('[course_notebook_keep] 저장 파일 확인 실패: ' . $file_id);
        notebook_keep_fail(500, '저장된 파일을 찾을 수 없습니다.');
    }

    // 큰 파일을 보내는 동안 같은 사용자의 다른 요청이 세션을 기다리지 않게 한다.
    session_write_close();
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="data"; filename*=UTF-8\'\'' .
        rawurlencode((string)$file['original_name']));
    header('Content-Length: ' . intval($file['file_size']));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    notebook_keep_fail(405, '지원하지 않는 요청입니다.');
}

// 서버 한도를 넘으면 PHP가 내용을 모두 비운다.
if (empty($_POST) && intval($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    notebook_keep_fail(413, '파일이 너무 큽니다. 모두 합쳐 20MB까지 보관할 수 있습니다.');
}

if (!course_notebook_check_token($_POST['token'] ?? null)) {
    notebook_keep_fail(403, '로그인이 끊겼습니다. 다시 로그인한 뒤 이 화면을 새로고침해 주세요.');
}

$activity_id = course_notebook_id($_POST['activity_id'] ?? null);
$notebook = $activity_id > 0 ? course_notebook_load($activity_id) : null;
$action = $_POST['action'] ?? '';

global $dbh;

if ($action === 'switch') {
    if ($notebook === null || !course_notebook_can_edit($notebook)) {
        notebook_keep_fail(403, '설정을 바꿀 권한이 없거나 종료된 수업입니다.');
    }

    try {
        $on = ($_POST['on'] ?? '') === '1';
        $change = $dbh->prepare($on
            ? 'INSERT INTO course_notebook_keep (activity_id, updated_by) VALUES (?, ?)
               ON DUPLICATE KEY UPDATE updated_by = VALUES(updated_by)'
            : 'DELETE FROM course_notebook_keep WHERE activity_id = ?');
        $change->execute($on ? array($activity_id, $user_id) : array($activity_id));
    } catch (Throwable $e) {
        error_log('[course_notebook_keep] ' . $e->getMessage());
        notebook_keep_fail(500, '설정을 바꾸지 못했습니다. 잠시 뒤 다시 시도해 주세요.');
    }

    course_notebook_json(array('ok' => true, 'on' => $on));
}

$created = null;
$removed = array();

try {
    // 보관은 공개된 Notebook에서 본인만, 수행모드가 아닐 때 할 수 있다.
    if (
        $notebook === null ||
        course_notebook_access($notebook) !== 'student' ||
        intval($notebook['course_status']) !== 1 ||
        !course_notebook_keeps($activity_id) ||
        course_notebook_context($user_id) !== ''
    ) {
        notebook_keep_fail(403, '지금은 이 Notebook에서 파일을 보관할 수 없습니다.');
    }

    $upload = $action === 'save' ? course_notebook_check_upload($_FILES['data_file'] ?? null) : null;

    if ($upload === null && $action !== 'delete') {
        throw new InvalidArgumentException('지원하지 않는 요청입니다.');
    }

    if (!is_dir($storage) || is_link($storage) || !is_writable($storage)) {
        throw new RuntimeException('파일 저장소를 사용할 수 없음');
    }

    $course_id = intval($notebook['course_id']);
    session_write_close();
    $dbh->beginTransaction();

    // 같은 학생의 요청을 차례로 처리한다.
    $lock = $dbh->prepare('SELECT user_id FROM course_student WHERE course_id = ? AND user_id = ? FOR UPDATE');
    $lock->execute(array($course_id, $user_id));
    $lock->fetchAll();

    $select = $dbh->prepare(
        'SELECT file_id, original_name, stored_name, file_size
         FROM course_notebook_student_file WHERE course_id = ? AND user_id = ?'
    );
    $select->execute(array($course_id, $user_id));
    $kept = $select->fetchAll(PDO::FETCH_ASSOC);
    $file_id = $action === 'delete' ? course_notebook_id($_POST['file_id'] ?? null) : 0;
    $count = 0;
    $bytes = 0;
    $drop = $dbh->prepare('DELETE FROM course_notebook_student_file WHERE file_id = ?');

    foreach ($kept as $file) {
        if ($upload !== null ? $file['original_name'] === $upload['name'] : intval($file['file_id']) === $file_id) {
            $drop->execute(array($file['file_id']));
            $removed[] = (string)$file['stored_name'];
        } else {
            $count += 1;
            $bytes += intval($file['file_size']);
        }
    }

    if ($upload === null && !$removed) {
        throw new InvalidArgumentException('삭제할 파일을 찾을 수 없습니다.');
    }

    if ($upload !== null) {
        if (
            $count >= COURSE_NOTEBOOK_KEEP_FILES ||
            $bytes + $upload['size'] > COURSE_NOTEBOOK_KEEP_BYTES
        ) {
            throw new InvalidArgumentException('파일은 5개, 모두 합쳐 20MB까지 보관할 수 있습니다. 쓰지 않는 파일을 먼저 지워 주세요.');
        }

        $stored = bin2hex(random_bytes(32));
        $created = $storage . '/' . $stored;

        if (!move_uploaded_file($upload['tmp_name'], $created) || !chmod($created, 0600)) {
            throw new RuntimeException('파일 저장 실패');
        }

        $insert = $dbh->prepare(
            'INSERT INTO course_notebook_student_file
                (course_id, user_id, original_name, stored_name, mime_type, file_size, file_sha256)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute(array(
            $course_id, $user_id, $upload['name'], $stored,
            $upload['mime_type'], $upload['size'], $upload['sha256']
        ));
    }

    $dbh->commit();
    $created = null;
} catch (Throwable $e) {
    if ($dbh instanceof PDO && $dbh->inTransaction()) {
        $dbh->rollBack();
    }
    if ($created !== null && is_file($created) && !@unlink($created)) {
        error_log('[course_notebook_keep] 실패한 업로드 정리 실패: ' . basename($created));
    }
    if ($e instanceof InvalidArgumentException) {
        notebook_keep_fail(400, $e->getMessage());
    }
    error_log('[course_notebook_keep] ' . $e->getMessage());
    notebook_keep_fail(500, '처리하지 못했습니다. 잠시 뒤 다시 시도해 주세요.');
}

// DB에서 확정된 뒤에만 이전 파일을 지운다.
foreach ($removed as $stored) {
    $path = $storage . '/' . $stored;
    if (
        preg_match('/^[a-f0-9]{64}$/D', $stored) === 1 &&
        is_file($path) && !is_link($path) && !@unlink($path)
    ) {
        error_log('[course_notebook_keep] 이전 파일 정리 실패: ' . $stored);
    }
}

try {
    course_notebook_json(array('ok' => true, 'files' => course_notebook_kept_files($activity_id, $course_id, $user_id)));
} catch (RuntimeException $e) {
    notebook_keep_fail(500, '처리했지만 목록을 불러오지 못했습니다. 새로고침해 주세요.');
}
