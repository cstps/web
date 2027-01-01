<?php

// ============================================================
// 관리 권한 계정의 로그인 보호
//
// 1. 비밀번호를 확인한 뒤 인증 앱의 6자리 번호(TOTP, RFC 6238)를 한 번 더 확인한다.
// 2. 한국이 아닌 곳에서는 로그인할 수 없다. 나라는 Nginx가 OJ_COUNTRY로 알려 준다.
//
// 휴대전화를 잃어버렸거나 해외에 나갈 때는 서버에서 scripts/staff_login.py를 쓴다.
// 관리 권한이 없는 계정에는 아무 영향이 없다.
// ============================================================

require_once __DIR__ . '/password_store.inc.php';
require_once __DIR__ . '/attempt_limiter.inc.php';
require_once __DIR__ . '/cookie_helper.php';

const OJ_STAFF_RIGHTS = array('administrator', 'problem_editor', 'contest_creator', 'source_browser',
    'password_setter', 'system_config_manager', 'http_judge');
const OJ_STAFF_DEVICE_DAYS = 30;
const OJ_STAFF_PENDING_SECONDS = 600;
const OJ_STAFF_RECOVERY_CODES = 8;
const OJ_STAFF_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function oj_staff_is($user_id)
{
    $marks = implode(',', array_fill(0, count(OJ_STAFF_RIGHTS), '?'));
    $rows = pdo_query(
        "SELECT 1 AS found FROM privilege WHERE user_id=? AND defunct='N' AND rightstr IN ($marks) LIMIT 1",
        $user_id,
        ...OJ_STAFF_RIGHTS
    );

    // 확인하지 못하면 관리 권한이 있는 것으로 보고 더 엄격하게 다룬다.
    return $rows === false || count($rows) > 0;
}

// ------------------------------------------------------------
// 인증 번호
// ------------------------------------------------------------

function oj_staff_new_secret()
{
    $secret = '';
    for ($i = 0; $i < 32; $i++) {
        $secret .= OJ_STAFF_ALPHABET[random_int(0, 31)];
    }
    return $secret;
}

function oj_staff_secret_bytes($secret)
{
    $bits = '';
    foreach (str_split($secret) as $letter) {
        $bits .= str_pad(decbin((int)strpos(OJ_STAFF_ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
    }

    $bytes = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $bytes .= chr(bindec($byte));
        }
    }
    return $bytes;
}

function oj_staff_code_at($secret, $step)
{
    $hash = hash_hmac('sha1', pack('J', $step), oj_staff_secret_bytes($secret), true);
    $offset = ord($hash[19]) & 15;
    $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;

    return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
}

// 맞으면 번호가 속한 30초 구간을, 틀리면 0을 돌려준다. 앞뒤 한 구간까지 받는다.
function oj_staff_code_step($secret, $code)
{
    $now = intdiv(time(), 30);
    $matched = 0;

    foreach (array(-1, 0, 1) as $shift) {
        if (hash_equals(oj_staff_code_at($secret, $now + $shift), $code)) {
            $matched = $now + $shift;
        }
    }
    return $matched;
}

function oj_staff_registration($user_id)
{
    $rows = pdo_query('SELECT secret, last_step, created_at FROM staff_otp WHERE user_id=?', $user_id);
    return $rows ? $rows[0] : null;
}

function oj_staff_recovery_hash($user_id, $code)
{
    return hash('sha256', strtolower($user_id) . "\0" . $code);
}

// 인증 번호나 예비 번호를 확인한다. 맞은 번호는 다시 쓸 수 없다. 틀리면 안내 문장을 돌려준다.
function oj_staff_check_code($user_id, $entered)
{
    $key = strtolower($user_id);
    $wait = oj_attempt_wait('staff_otp', $key, 10, 1800);

    if ($wait > 0) {
        return '여러 번 틀려 잠시 막았습니다. ' . (int)ceil($wait / 60) . '분 뒤에 다시 시도해 주세요.';
    }

    $code = strtoupper((string)preg_replace('/[^0-9A-Za-z]/', '', is_string($entered) ? $entered : ''));
    $registration = oj_staff_registration($user_id);
    $good = false;

    if ($registration && preg_match('/\A[0-9]{6}\z/', $code) === 1) {
        $step = oj_staff_code_step($registration['secret'], $code);
        $good = $step > 0 && pdo_query(
            'UPDATE staff_otp SET last_step=? WHERE user_id=? AND last_step<?',
            $step,
            $user_id,
            $step
        ) === 1;
    } elseif ($registration && strlen($code) === 10) {
        $good = pdo_query(
            'UPDATE staff_otp_recovery SET used_at=NOW() WHERE user_id=? AND code_hash=? AND used_at IS NULL',
            $user_id,
            oj_staff_recovery_hash($user_id, $code)
        ) === 1;
    }

    if (!$good) {
        oj_attempt_failed('staff_otp', $key, 1800);
        return '번호가 맞지 않습니다. 앱에 새로 나온 번호를 입력해 주세요.';
    }

    oj_attempt_clear('staff_otp', $key);
    return '';
}

// 예비 번호를 새로 만든다. 예전 것은 쓸 수 없게 된다.
function oj_staff_new_recovery_codes($user_id)
{
    $codes = array();
    pdo_query('DELETE FROM staff_otp_recovery WHERE user_id=?', $user_id);

    while (count($codes) < OJ_STAFF_RECOVERY_CODES) {
        $code = substr(oj_staff_new_secret(), 0, 10);
        if (preg_match('/[A-Z]/', $code) !== 1 || pdo_query(
            'INSERT INTO staff_otp_recovery (user_id, code_hash) VALUES (?, ?)',
            $user_id,
            oj_staff_recovery_hash($user_id, $code)
        ) === false) {
            return array();
        }
        $codes[] = substr($code, 0, 5) . '-' . substr($code, 5);
    }
    return $codes;
}

function oj_staff_register($user_id, $secret, $step)
{
    return pdo_query(
        'INSERT INTO staff_otp (user_id, secret, last_step) VALUES (?, ?, ?)',
        $user_id,
        $secret,
        $step
    ) !== false;
}

function oj_staff_forget($user_id)
{
    pdo_query('DELETE FROM staff_otp_device WHERE user_id=?', $user_id);
    pdo_query('DELETE FROM staff_otp_recovery WHERE user_id=?', $user_id);
    return pdo_query('DELETE FROM staff_otp WHERE user_id=?', $user_id) !== false;
}

// ------------------------------------------------------------
// 한 번 인증한 컴퓨터
// ------------------------------------------------------------

function oj_staff_device_cookie($user_id)
{
    return 'oj_staff_' . substr(hash('sha256', strtolower($user_id)), 0, 12);
}

// 비밀번호를 바꾸면 기억한 컴퓨터가 모두 풀린다.
function oj_staff_password_mark($user_id)
{
    $rows = pdo_query('SELECT password FROM users WHERE user_id=?', $user_id);
    return $rows ? hash('sha256', (string)$rows[0]['password']) : '';
}

function oj_staff_device_known($user_id)
{
    $token = $_COOKIE[oj_staff_device_cookie($user_id)] ?? '';

    if (!is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1 || !oj_staff_registration($user_id)) {
        return false;
    }

    $rows = pdo_query(
        'SELECT password_mark FROM staff_otp_device WHERE token_hash=? AND user_id=? AND expires_at>NOW()',
        hash('sha256', $token),
        $user_id
    );

    return $rows && hash_equals((string)$rows[0]['password_mark'], oj_staff_password_mark($user_id));
}

function oj_staff_device_remember($user_id)
{
    $token = bin2hex(random_bytes(32));
    pdo_query('DELETE FROM staff_otp_device WHERE expires_at<=NOW()');

    if (pdo_query(
        'INSERT INTO staff_otp_device (token_hash, user_id, password_mark, expires_at)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . OJ_STAFF_DEVICE_DAYS . ' DAY))',
        hash('sha256', $token),
        $user_id,
        oj_staff_password_mark($user_id)
    ) !== false) {
        safe_setcookie(oj_staff_device_cookie($user_id), $token, time() + OJ_STAFF_DEVICE_DAYS * 86400, '/');
    }
}

// ------------------------------------------------------------
// 해외 접속
// ------------------------------------------------------------

// 나라를 알 수 없으면(학교 안 주소, 설정 전) 빈 문자열이다.
function oj_staff_country()
{
    $country = $_SERVER['OJ_COUNTRY'] ?? '';
    return is_string($country) && preg_match('/\A[A-Z]{2}\z/', $country) === 1 ? $country : '';
}

function oj_staff_abroad_blocked($user_id)
{
    $country = oj_staff_country();

    if ($country === '' || $country === 'KR') {
        return false;
    }
    return !pdo_query('SELECT 1 AS found FROM staff_abroad WHERE user_id=? AND allowed_until>NOW()', $user_id);
}

// ------------------------------------------------------------
// 로그인 순서: 비밀번호 -> 해외 확인 -> 인증 번호 -> (필요하면) 새 비밀번호 -> 로그인
// ------------------------------------------------------------

// 다음에 열 주소를 돌려준다. 로그인이 끝났으면 빈 문자열, 막았으면 false이다.
function oj_login_next($user_id, $must_change_password, $staff = null)
{
    if ($staff === null && oj_staff_is($user_id)) {
        if (oj_staff_abroad_blocked($user_id)) {
            pdo_query(
                "INSERT INTO loginlog(user_id, password, ip, time) VALUES(?, 'abroad denied', ?, NOW())",
                $user_id,
                (string)($_SERVER['REMOTE_ADDR'] ?? '')
            );
            return false;
        }
        if (!oj_staff_device_known($user_id)) {
            oj_staff_pending_start($user_id, $must_change_password);
            return '/staff_otp.php';
        }
        $staff = array('remember' => false);
    }

    if ($must_change_password) {
        oj_password_renew_start($user_id, $staff);
        return '/password_renew.php';
    }

    oj_login_finish($user_id, $staff);
    return '';
}

function oj_staff_pending_start($user_id, $must_change_password)
{
    global $OJ_NAME;

    $_SESSION = array();
    session_regenerate_id(true);
    $_SESSION[$OJ_NAME . '_staff_pending'] = array(
        'user_id' => $user_id,
        'time' => time(),
        'must_change' => (bool)$must_change_password,
    );
}

function oj_staff_pending()
{
    global $OJ_NAME;

    $pending = $_SESSION[$OJ_NAME . '_staff_pending'] ?? null;

    if (!is_array($pending) || time() - (int)$pending['time'] > OJ_STAFF_PENDING_SECONDS) {
        unset($_SESSION[$OJ_NAME . '_staff_pending']);
        return null;
    }
    return $pending;
}
