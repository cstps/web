<?php

/**
 * 코딩 문제 복사해서 고치기. POST problem_id.
 * 공유된 문제나 내가 관리하는 문제를 내 문제로 복사하고 수정 화면을 연다. 원본은 바뀌지 않는다.
 */

require_once __DIR__ . '/admin-init.php';
require_once __DIR__ . '/../include/course_notebook.inc.php';
require_once __DIR__ . '/../include/problem_copy.inc.php';

header('Cache-Control: private, no-store');

function problem_copy_stop($message, $status)
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><html lang="ko"><meta charset="utf-8"><title>문제 복사</title><body><p>' .
        htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p><p><a href="problem_list.php">코딩 문제 목록</a></p></body></html>');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    problem_copy_stop('문제 목록에서 ‘복사해서 고치기’를 눌러 주세요.', 405);
}
if (!course_notebook_check_token($_POST['token'] ?? null)) {
    problem_copy_stop('화면이 오래되었습니다. 목록을 새로고침한 뒤 다시 해 주세요.', 403);
}
if (!oj_can_create_admin_problems()) {
    problem_copy_stop('문제를 만들 권한이 없습니다.', 403);
}

$problem_id = course_notebook_id($_POST['problem_id'] ?? null);
$rows = $problem_id > 0 ? pdo_query('SELECT allow_reuse, is_archived FROM problem WHERE problem_id = ?', $problem_id) : array();

// 공유하지 않은 문제가 있는지도 알리지 않는다.
if (
    !is_array($rows) || !isset($rows[0]) || intval($rows[0]['is_archived']) !== 0 ||
    (intval($rows[0]['allow_reuse']) !== 1 && !oj_can_manage_problem($problem_id))
) {
    problem_copy_stop('문제를 찾을 수 없거나 공유되지 않은 문제입니다.', 404);
}

$user = (string)($_SESSION[$OJ_NAME . '_user_id'] ?? '');

try {
    set_time_limit(0);
    $copy = problem_copy($dbh, $problem_id, $user, $OJ_DATA);
} catch (InvalidArgumentException $e) {
    problem_copy_stop($e->getMessage(), 409);
} catch (Throwable $e) {
    error_log('[problem_copy] ' . $e->getMessage());
    problem_copy_stop('문제를 복사하지 못했습니다. 만들던 복사본은 지웠습니다.', 500);
}

$_SESSION[$OJ_NAME . '_p' . $copy['problem_id']] = true;
header('Location: problem_edit.php?' . http_build_query(array('id' => $copy['problem_id'], 'copied' => $copy['files'])), true, 303);
