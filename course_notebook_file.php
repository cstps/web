<?php

/**
 * Notebook 수업 자료.
 *   GET  file_id                               : 내려받기 (교사, 공개된 활동의 수강생)
 *   POST action=upload, activity_id, data_file : 등록 (교사)
 *   POST action=delete, activity_id, file_id   : 삭제 (교사)
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');

$method = $_SERVER['REQUEST_METHOD'] ?? '';
$storage = course_notebook_storage_dir();

if ($method === 'GET') {
    $file_id = course_notebook_id($_GET['file_id'] ?? null);
    $rows = isset($_SESSION[$OJ_NAME . '_user_id']) && $file_id > 0
        ? pdo_query(
            'SELECT activity_id, original_name, stored_name, file_size
             FROM course_notebook_file WHERE file_id = ? LIMIT 1',
            $file_id
        )
        : array();
    $file = is_array($rows) && isset($rows[0]) ? $rows[0] : null;
    $notebook = $file !== null ? course_notebook_load(intval($file['activity_id'])) : null;

    if ($notebook === null || course_notebook_access($notebook) === null) {
        course_notebook_json(array('ok' => false, 'message' => '받을 수 있는 파일이 없습니다.'), 404);
    }

    $path = $storage . '/' . $file['stored_name'];

    if (
        preg_match('/^[a-f0-9]{64}$/D', (string)$file['stored_name']) !== 1 ||
        is_link($path) || !is_file($path) || filesize($path) !== intval($file['file_size'])
    ) {
        error_log('[course_notebook_file] 저장 파일 확인 실패: ' . $file_id);
        course_notebook_json(array('ok' => false, 'message' => '저장된 파일을 찾을 수 없습니다.'), 500);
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
    course_notebook_json(array('ok' => false, 'message' => '지원하지 않는 요청입니다.'), 405);
}

// 서버 한도를 넘으면 PHP가 내용을 모두 비운다.
if (empty($_POST) && intval($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    course_notebook_json(array('ok' => false, 'message' => '파일이 너무 큽니다. 20MB까지 등록할 수 있습니다.'), 413);
}

if (!course_notebook_check_token($_POST['token'] ?? null)) {
    course_notebook_json(array('ok' => false, 'message' => '로그인 상태를 확인하지 못했습니다. 다시 로그인해 주세요.'), 403);
}

$activity_id = course_notebook_id($_POST['activity_id'] ?? null);
$notebook = $activity_id > 0 ? course_notebook_load($activity_id) : null;

if ($notebook === null || !course_notebook_can_edit($notebook)) {
    course_notebook_json(array('ok' => false, 'message' => '자료를 바꿀 권한이 없거나 종료된 수업입니다.'), 403);
}

global $dbh;
$created = null;
$removed = null;

try {
    $action = $_POST['action'] ?? '';
    $upload = $action === 'upload' ? course_notebook_check_upload($_FILES['data_file'] ?? null) : null;

    if ($upload === null && $action !== 'delete') {
        throw new InvalidArgumentException('지원하지 않는 요청입니다.');
    }

    if (!is_dir($storage) || is_link($storage) || !is_writable($storage)) {
        throw new RuntimeException('파일 저장소를 사용할 수 없음');
    }

    $dbh->beginTransaction();

    // 같은 활동의 자료 변경을 차례로 처리한다.
    $lock = $dbh->prepare('SELECT activity_id FROM course_notebook WHERE activity_id = ? FOR UPDATE');
    $lock->execute(array($activity_id));
    $lock->fetchAll();

    if ($upload !== null) {
        $check = $dbh->prepare(
            'SELECT COUNT(*) AS files, COALESCE(SUM(file_size), 0) AS bytes,
                    COALESCE(SUM(original_name = ?), 0) AS same_name
             FROM course_notebook_file WHERE activity_id = ?'
        );
        $check->execute(array($upload['name'], $activity_id));
        $now = $check->fetch(PDO::FETCH_ASSOC);
        $check->closeCursor();

        if (intval($now['same_name']) > 0) {
            throw new InvalidArgumentException('같은 이름의 자료가 있습니다. 바꾸려면 기존 자료를 먼저 삭제해 주세요.');
        }
        if (
            intval($now['files']) >= COURSE_NOTEBOOK_MAX_FILES ||
            intval($now['bytes']) + $upload['size'] > COURSE_NOTEBOOK_MAX_TOTAL_BYTES
        ) {
            throw new InvalidArgumentException('자료는 10개, 모두 합쳐 50MB까지 등록할 수 있습니다.');
        }

        $stored = bin2hex(random_bytes(32));
        $created = $storage . '/' . $stored;

        if (!move_uploaded_file($upload['tmp_name'], $created) || !chmod($created, 0600)) {
            throw new RuntimeException('파일 저장 실패');
        }

        $insert = $dbh->prepare(
            'INSERT INTO course_notebook_file
                (activity_id, original_name, stored_name, mime_type, file_size, file_sha256)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insert->execute(array(
            $activity_id, $upload['name'], $stored,
            $upload['mime_type'], $upload['size'], $upload['sha256']
        ));
    } else {
        $file_id = course_notebook_id($_POST['file_id'] ?? null);
        $select = $dbh->prepare(
            'SELECT stored_name FROM course_notebook_file WHERE file_id = ? AND activity_id = ? FOR UPDATE'
        );
        $select->execute(array($file_id, $activity_id));
        $stored = $select->fetchColumn();
        $select->closeCursor();

        if (!is_string($stored) || preg_match('/^[a-f0-9]{64}$/D', $stored) !== 1) {
            throw new InvalidArgumentException('삭제할 자료를 찾을 수 없습니다.');
        }

        $delete = $dbh->prepare('DELETE FROM course_notebook_file WHERE file_id = ? AND activity_id = ?');
        $delete->execute(array($file_id, $activity_id));
        $removed = $storage . '/' . $stored;
    }

    $dbh->commit();
    $created = null;
} catch (Throwable $e) {
    if ($dbh instanceof PDO && $dbh->inTransaction()) {
        $dbh->rollBack();
    }
    if ($created !== null && is_file($created) && !@unlink($created)) {
        error_log('[course_notebook_file] 실패한 업로드 정리 실패: ' . basename($created));
    }
    if ($e instanceof InvalidArgumentException) {
        course_notebook_json(array('ok' => false, 'message' => $e->getMessage()), 400);
    }
    error_log('[course_notebook_file] ' . $e->getMessage());
    course_notebook_json(array('ok' => false, 'message' => '처리하지 못했습니다. 잠시 뒤 다시 시도해 주세요.'), 500);
}

// DB에서 삭제가 확정된 뒤에만 실제 파일을 지운다.
if ($removed !== null && is_file($removed) && !is_link($removed) && !@unlink($removed)) {
    error_log('[course_notebook_file] 삭제한 자료의 파일 정리 실패: ' . basename($removed));
}

try {
    course_notebook_json(array('ok' => true, 'files' => course_notebook_files($activity_id)));
} catch (RuntimeException $e) {
    course_notebook_json(array('ok' => false, 'message' => '처리했지만 목록을 불러오지 못했습니다. 새로고침해 주세요.'), 500);
}
