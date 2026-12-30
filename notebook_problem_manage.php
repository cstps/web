<?php

/**
 * 데이터·AI 문제 관리는 관리자 화면(admin/notebook_problem_manage.php)으로 옮겼다.
 * 예전 주소로 들어오면 같은 문제나 분야로 보낸다.
 */

$query = array();

if (is_string($_GET['activity_id'] ?? null) && preg_match('/^[1-9][0-9]{0,9}$/D', $_GET['activity_id']) === 1) {
    $query['activity_id'] = $_GET['activity_id'];
} elseif (is_string($_GET['field'] ?? null) && preg_match('/^[a-z]{1,8}$/D', $_GET['field']) === 1) {
    $query['field'] = $_GET['field'];
}

header('Cache-Control: no-store');
header('Location: /admin/notebook_problem_manage.php' . ($query ? '?' . http_build_query($query) : ''), true, 303);
