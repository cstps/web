<?php

// 비밀번호를 새로 정해야 하는 계정이 로그인할 때 거치는 화면.
// 저장하기 전까지는 로그인한 상태가 아니다.

require_once __DIR__ . '/include/db_info.inc.php';
require_once __DIR__ . '/include/setlang.php';
require_once __DIR__ . '/include/permission_functions.inc.php';
require_once __DIR__ . '/include/staff_login.inc.php';

header('Cache-Control: no-store');

$user_id = oj_password_renew_user();

if ($user_id === '') {
    header('Location: /loginpage.php');
    exit;
}

$rows = pdo_query("SELECT password, must_change_password FROM users WHERE user_id=? AND defunct='N'", $user_id);

if (!$rows || empty($rows[0]['must_change_password'])) {
    unset($_SESSION[$OJ_NAME . '_password_renew']);
    header('Location: /loginpage.php');
    exit;
}

$renew_error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/include/check_post_key.php';

    $password = $_POST['password'] ?? '';
    $repeat = $_POST['password_repeat'] ?? '';
    $renew_error = oj_password_problem($user_id, $password, $repeat, (string)$rows[0]['password']);

    if ($renew_error === '') {
        if (oj_password_save($user_id, $password)) {
            // 그사이 관리 권한이 생긴 계정이면 인증 번호를 먼저 확인한다.
            $next = oj_login_next($user_id, false, $_SESSION[$OJ_NAME . '_password_renew']['staff'] ?? null);
            header('Location: ' . ($next === false ? '/loginpage.php' : ($next === '' ? '/' : $next)));
            exit;
        }
        $renew_error = '저장하지 못했습니다. 잠시 뒤 다시 시도해 주세요.';
    }
}

$show_title = '새 비밀번호 정하기 - ' . $OJ_NAME;
require __DIR__ . '/template/' . $OJ_TEMPLATE . '/password_renew.php';
