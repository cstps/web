<?php

/**
 * 보관한 CODAP 문서(JSON) 받기
 *   activity_id             : 내가 작업하던 내용 (학생)
 *   activity_id + user_id   : 학생이 작업 중인 내용 (교사)
 *   submission_id           : 제출본 (교사, 제출한 학생)
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_codap.inc.php');

exam_lock_enforce();

$user_id = course_codap_user();
$submission_id = course_notebook_id($_GET['submission_id'] ?? null);
$activity_id = course_notebook_id($_GET['activity_id'] ?? null);
$owner = is_string($_GET['user_id'] ?? null) && strlen($_GET['user_id']) <= 48 ? $_GET['user_id'] : null;
$document = null;

try {
    $rows = array();
    if ($user_id !== '' && $submission_id > 0) {
        $rows = pdo_query('SELECT activity_id, user_id FROM course_codap_submission WHERE submission_id = ? LIMIT 1', $submission_id);
        $activity_id = intval($rows[0]['activity_id'] ?? 0);
        $owner = (string)($rows[0]['user_id'] ?? '');
    } elseif ($owner === null) {
        $owner = $user_id;
    }

    $codap = $user_id !== '' && $activity_id > 0 ? course_codap_load($activity_id) : null;
    $access = $codap !== null ? course_codap_access($codap) : null;

    if (
        $access === 'manager' ||
        ($access === 'student' && strcasecmp($owner, $user_id) === 0 && !course_codap_in_performance($user_id))
    ) {
        $rows = $submission_id > 0
            ? pdo_query('SELECT document_gz FROM course_codap_submission WHERE submission_id = ? LIMIT 1', $submission_id)
            : pdo_query('SELECT document_gz FROM course_codap_draft WHERE activity_id = ? AND user_id = ? LIMIT 1', $activity_id, $owner);
        $document = $rows[0]['document_gz'] ?? null;
    }
} catch (Throwable $e) {
    course_codap_caught($e, 'course_codap_document');
}

if (!is_string($document) || $document === '') {
    course_codap_fail(404, 'closed', '저장된 작업을 찾을 수 없습니다.');
}

session_write_close();
while (ob_get_level() > 0) {
    ob_end_clean();
}

// 보관할 때 줄인 그대로 보내 서버가 다시 압축하거나 풀지 않게 한다.
ini_set('zlib.output_compression', '0');
header('Content-Type: application/json; charset=utf-8');
header('Content-Encoding: gzip');
header('Content-Length: ' . strlen($document));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $document;
