<?php

// 관리 권한 계정의 인증 번호 화면.
// 로그인하는 중에는 등록과 확인을, 로그인한 뒤에는 관리를 한다.

require_once __DIR__ . '/include/db_info.inc.php';
require_once __DIR__ . '/include/setlang.php';
require_once __DIR__ . '/include/permission_functions.inc.php';
require_once __DIR__ . '/include/staff_login.inc.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$pending_key = $OJ_NAME . '_staff_pending';
$is_post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$code = $_POST['code'] ?? '';
$pending = oj_staff_pending();
$otp_error = $otp_notice = '';
$recovery_codes = array();

if ($is_post) {
    require __DIR__ . '/include/check_post_key.php';
}

if ($pending) {
    $user_id = (string)$pending['user_id'];
    $registration = oj_staff_registration($user_id);
    $staff = array('remember' => !empty($_POST['remember']) || !empty($pending['remember']));

    if (!empty($pending['codes'])) {
        // 방금 등록했다. 예비 번호를 적어 둔 뒤 로그인을 이어 간다.
        $otp_view = 'codes';
        $recovery_codes = $pending['codes'];
        $finished = $is_post && $action === 'continue';
    } elseif ($registration) {
        $otp_view = 'verify';
        $finished = false;
        if ($is_post) {
            $otp_error = oj_staff_check_code($user_id, $code);
            $finished = $otp_error === '';
        }
    } else {
        $otp_view = 'setup';
        $finished = false;
        if (empty($pending['secret'])) {
            $pending['secret'] = oj_staff_new_secret();
        }
        if ($is_post) {
            $entered = preg_replace('/\D/', '', is_string($code) ? $code : '');
            $step = strlen($entered) === 6 ? oj_staff_code_step($pending['secret'], $entered) : 0;

            if ($step === 0) {
                $otp_error = '번호가 맞지 않습니다. 앱에 새로 나온 6자리 번호를 입력해 주세요.';
            } elseif (!oj_staff_register($user_id, $pending['secret'], $step)) {
                $otp_error = '등록하지 못했습니다. 처음부터 다시 로그인해 주세요.';
            } else {
                unset($pending['secret']);
                $pending['remember'] = $staff['remember'];
                $pending['codes'] = $recovery_codes = oj_staff_new_recovery_codes($user_id);
                $otp_view = 'codes';
                $finished = !$recovery_codes;
            }
        }
        $_SESSION[$pending_key] = $pending;
    }

    if ($finished) {
        $next = oj_login_next($user_id, $pending['must_change'], $staff);
        header('Location: ' . ($next === '' ? '/' : $next));
        exit;
    }
    $secret = (string)($pending['secret'] ?? '');
} elseif (!empty($_SESSION[$OJ_NAME . '_staff_verified']) && !empty($_SESSION[$OJ_NAME . '_user_id'])) {
    $user_id = (string)$_SESSION[$OJ_NAME . '_user_id'];
    $otp_view = 'manage';

    if ($is_post && $action === 'devices') {
        pdo_query('DELETE FROM staff_otp_device WHERE user_id=?', $user_id);
        $otp_notice = '기억한 컴퓨터를 모두 지웠습니다. 다음 로그인부터 번호를 다시 묻습니다.';
    } elseif ($is_post && ($action === 'codes' || $action === 'reset')) {
        $otp_error = oj_staff_check_code($user_id, $code);

        if ($otp_error === '' && $action === 'codes') {
            $recovery_codes = oj_staff_new_recovery_codes($user_id);
            $otp_notice = '예비 번호를 새로 만들었습니다. 예전 번호는 쓸 수 없습니다.';
        } elseif ($otp_error === '') {
            oj_staff_forget($user_id);
            oj_staff_pending_start($user_id, false);
            header('Location: /staff_otp.php');
            exit;
        }
    }

    $registration = oj_staff_registration($user_id);
    $recovery_left = pdo_query(
        'SELECT COUNT(*) AS n FROM staff_otp_recovery WHERE user_id=? AND used_at IS NULL',
        $user_id
    );
    $device_count = pdo_query(
        'SELECT COUNT(*) AS n FROM staff_otp_device WHERE user_id=? AND expires_at>NOW()',
        $user_id
    );
} else {
    header('Location: /loginpage.php');
    exit;
}

$show_title = '로그인 보호 - ' . $OJ_NAME;
require __DIR__ . '/template/' . $OJ_TEMPLATE . '/staff_otp.php';
