<?php

/**
 * 데이터 시각화 활동의 CSV 자료.
 *   GET  file_id                               : 받기 (교사, 공개된 활동의 수강생)
 *   POST action=upload, activity_id, data_file : 등록 (교사)
 *   POST action=delete, activity_id, file_id   : 삭제 (교사)
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_codap.inc.php');

exam_lock_enforce();
$storage = course_notebook_storage_dir();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $user_id = course_codap_user();
    $file_id = course_notebook_id($_GET['file_id'] ?? null);
    $rows = $user_id !== '' && $file_id > 0 ? pdo_query(
        'SELECT activity_id, original_name, stored_name, file_size FROM course_codap_file WHERE file_id = ? LIMIT 1',
        $file_id
    ) : array();
    $file = is_array($rows) && isset($rows[0]) ? $rows[0] : null;
    $codap = $file !== null ? course_codap_load(intval($file['activity_id'])) : null;
    $access = $codap !== null ? course_codap_access($codap) : null;

    try {
        if ($access === null || ($access === 'student' && course_codap_state($codap, $user_id)['block'] !== '')) {
            course_codap_fail(404, 'closed', '받을 수 있는 파일이 없습니다.');
        }
    } catch (Throwable $e) {
        course_codap_caught($e, 'course_codap_file');
    }

    $path = $storage . '/' . $file['stored_name'];

    if (
        preg_match('/^[a-f0-9]{64}$/D', (string)$file['stored_name']) !== 1 ||
        is_link($path) || !is_file($path) || filesize($path) !== intval($file['file_size'])
    ) {
        error_log('[course_codap_file] 저장 파일 확인 실패: ' . $file_id);
        course_codap_fail(500, 'server', '저장된 파일을 찾을 수 없습니다.');
    }

    session_write_close();
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="data.csv"; filename*=UTF-8\'\'' . rawurlencode((string)$file['original_name']));
    header('Content-Length: ' . intval($file['file_size']));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

$codap = course_codap_post();

if ($codap === null || !course_codap_can_edit($codap)) {
    course_codap_fail(403, 'closed', '자료를 바꿀 권한이 없거나 종료된 수업입니다.');
}

global $dbh;
$activity_id = intval($codap['activity_id']);
$created = null;
$removed = null;

try {
    $action = $_POST['action'] ?? '';
    $upload = null;

    if ($action === 'upload') {
        try {
            $upload = course_notebook_check_upload($_FILES['data_file'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw new CourseCodapException(400, 'request', $e->getMessage());
        }
        course_codap_plain($upload['name'], '파일 이름');
        if ($upload['mime_type'] !== 'text/csv' || $upload['size'] > COURSE_CODAP_MAX_FILE_BYTES) {
            throw new CourseCodapException(400, 'request', '5MB보다 작은 CSV 파일만 등록할 수 있습니다. Excel에서는 ‘CSV UTF-8’로 저장해 주세요.');
        }
    } elseif ($action !== 'delete') {
        throw new CourseCodapException(400, 'request', '지원하지 않는 요청입니다.');
    }

    if (!is_dir($storage) || is_link($storage) || !is_writable($storage)) {
        throw new RuntimeException('파일 저장소를 사용할 수 없음');
    }

    $dbh->beginTransaction();

    // 같은 활동의 자료 변경을 차례로 처리한다.
    $lock = $dbh->prepare('SELECT activity_id FROM course_codap WHERE activity_id = ? FOR UPDATE');
    $lock->execute(array($activity_id));
    $lock->fetchAll();

    if ($upload !== null) {
        $check = $dbh->prepare(
            'SELECT COUNT(*) AS files, COALESCE(SUM(original_name = ?), 0) AS same_name
             FROM course_codap_file WHERE activity_id = ?'
        );
        $check->execute(array($upload['name'], $activity_id));
        $now = $check->fetch(PDO::FETCH_ASSOC);
        $check->closeCursor();

        if (intval($now['same_name']) > 0) {
            throw new CourseCodapException(400, 'request', '같은 이름의 자료가 있습니다. 바꾸려면 기존 자료를 먼저 삭제해 주세요.');
        }
        if (intval($now['files']) >= COURSE_CODAP_MAX_FILES) {
            throw new CourseCodapException(400, 'request', '자료는 ' . COURSE_CODAP_MAX_FILES . '개까지 등록할 수 있습니다.');
        }

        $stored = bin2hex(random_bytes(32));
        $created = $storage . '/' . $stored;

        if (!move_uploaded_file($upload['tmp_name'], $created) || !chmod($created, 0600)) {
            throw new RuntimeException('파일 저장 실패');
        }

        $dbh->prepare(
            'INSERT INTO course_codap_file (activity_id, original_name, stored_name, mime_type, file_size, file_sha256)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute(array($activity_id, $upload['name'], $stored, $upload['mime_type'], $upload['size'], $upload['sha256']));
    } else {
        $file_id = course_notebook_id($_POST['file_id'] ?? null);
        $select = $dbh->prepare('SELECT stored_name FROM course_codap_file WHERE file_id = ? AND activity_id = ? FOR UPDATE');
        $select->execute(array($file_id, $activity_id));
        $stored = $select->fetchColumn();
        $select->closeCursor();

        if (!is_string($stored) || preg_match('/^[a-f0-9]{64}$/D', $stored) !== 1) {
            throw new CourseCodapException(400, 'request', '삭제할 자료를 찾을 수 없습니다.');
        }

        $dbh->prepare('DELETE FROM course_codap_file WHERE file_id = ? AND activity_id = ?')->execute(array($file_id, $activity_id));
        $removed = $storage . '/' . $stored;
    }

    $dbh->commit();
    $created = null;
} catch (Throwable $e) {
    if ($created !== null && is_file($created) && !@unlink($created)) {
        error_log('[course_codap_file] 실패한 업로드 정리 실패: ' . basename($created));
    }
    course_codap_caught($e, 'course_codap_file');
}

// DB에서 삭제가 확정된 뒤에만 실제 파일을 지운다.
if ($removed !== null && is_file($removed) && !is_link($removed) && !@unlink($removed)) {
    error_log('[course_codap_file] 삭제한 자료의 파일 정리 실패: ' . basename($removed));
}

try {
    course_codap_json(array('ok' => true, 'files' => course_codap_files($activity_id)));
} catch (Throwable $e) {
    course_codap_caught($e, 'course_codap_file');
}
