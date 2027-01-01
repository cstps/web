<?php

/**
 * 코딩 문제 목록의 스위치. POST만 받는다.
 *   name=visible : 회원 공개 (problem.defunct)
 *   name=shared  : 교사 공유 (problem.allow_reuse)
 * 화면의 스크립트에는 JSON으로 답하고, 스크립트가 없으면 목록으로 돌아간다.
 */

require_once __DIR__ . '/admin-init.php';
require_once __DIR__ . '/../include/course_notebook.inc.php';

header('Cache-Control: private, no-store');

function problem_switch_reply($message, $status, array $data = array())
{
    http_response_code($status);
    header('X-Content-Type-Options: nosniff');
    if (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode($data + array('ok' => false, 'message' => $message), JSON_UNESCAPED_UNICODE));
    }
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    problem_switch_reply('POST 요청만 허용됩니다.', 405);
}
if (!course_notebook_check_token($_POST['token'] ?? null)) {
    problem_switch_reply('화면이 오래되었습니다. 새로고침한 뒤 다시 해 주세요.', 403);
}

$problem_id = course_notebook_id($_POST['problem_id'] ?? null);
$name = $_POST['name'] ?? null;
$value = $_POST['value'] ?? null;

if ($problem_id <= 0 || !in_array($name, array('visible', 'shared'), true) || !in_array($value, array('0', '1'), true)) {
    problem_switch_reply('요청을 확인해 주세요.', 400);
}
if (!oj_can_manage_problem($problem_id)) {
    problem_switch_reply('이 문제를 바꿀 권한이 없습니다.', 403);
}

$rows = pdo_query('SELECT is_archived FROM problem WHERE problem_id = ?', $problem_id);

if (!is_array($rows) || !isset($rows[0])) {
    problem_switch_reply('문제를 찾을 수 없습니다.', 404);
}
if (intval($rows[0]['is_archived']) === 1) {
    problem_switch_reply('보관한 문제입니다. 먼저 복원해 주세요.', 409);
}

$saved = $name === 'visible'
    ? pdo_query('UPDATE problem SET defunct = ? WHERE problem_id = ? AND is_archived = 0', $value === '1' ? 'N' : 'Y', $problem_id)
    : pdo_query('UPDATE problem SET allow_reuse = ? WHERE problem_id = ? AND is_archived = 0', intval($value), $problem_id);

if ($saved === false) {
    problem_switch_reply('저장하지 못했습니다. 잠시 후 다시 시도해 주세요.', 500);
}
if (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false) {
    problem_switch_reply('', 200, array('ok' => true, 'name' => $name, 'on' => $value === '1'));
}

$back = array();
foreach (array('scope', 'keyword', 'page') as $key) {
    if (is_string($_POST[$key] ?? null) && $_POST[$key] !== '') {
        $back[$key] = $_POST[$key];
    }
}
header('Location: problem_list.php' . ($back ? '?' . http_build_query($back) : ''), true, 303);
