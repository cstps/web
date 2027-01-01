<?php

// ============================================================
// 비밀번호 저장과 확인
//
// 새 비밀번호는 password_hash()로 저장한다. 예전 방식(md5, sha1)으로 저장된
// 비밀번호도 확인할 수 있고, 로그인하거나 바꿀 때 새 방식으로 바뀐다.
// users.must_change_password가 1인 계정은 로그인할 때 새 비밀번호를 정해야 한다.
// ============================================================

const OJ_PASSWORD_MIN_LENGTH = 8;

// 로그인 화면은 md5로 바꾼 값을, 나머지 화면은 입력한 글자를 보낸다. 둘을 같은 값으로 맞춘다.
function oj_password_prepared($password)
{
    return preg_match('/\A[0-9a-fA-F]{32}\z/', $password) === 1 ? $password : md5($password);
}

function oj_password_hash($password)
{
    return password_hash(oj_password_prepared($password), PASSWORD_BCRYPT);
}

function oj_password_is_current($saved)
{
    return strncmp($saved, '$2y$', 4) === 0;
}

function oj_password_verify($password, $saved)
{
    if (!is_string($password) || !is_string($saved) || $password === '' || $saved === '') {
        return false;
    }

    $prepared = oj_password_prepared($password);

    if (oj_password_is_current($saved)) {
        return password_verify($prepared, $saved);
    }

    if (preg_match('/\A[0-9a-fA-F]{32}\z/', $saved) === 1) {
        return hash_equals(strtolower($saved), strtolower($prepared));
    }

    $salt = (string)substr((string)base64_decode($saved), 20);

    return hash_equals($saved, base64_encode(sha1($prepared . $salt, true) . $salt));
}

// 새 비밀번호로 쓸 수 없으면 까닭을, 쓸 수 있으면 빈 문자열을 돌려준다.
function oj_password_problem($user_id, $password, $repeat, $saved = '')
{
    if (!is_string($password) || !is_string($repeat) || $password === '') {
        return '새 비밀번호를 입력해 주세요.';
    }
    if ($password !== $repeat) {
        return '새 비밀번호와 확인이 서로 다릅니다.';
    }
    if (strlen($password) < OJ_PASSWORD_MIN_LENGTH) {
        return '비밀번호는 ' . OJ_PASSWORD_MIN_LENGTH . '자 이상이어야 합니다.';
    }
    if (strlen($password) > 200 || preg_match('/\A[0-9a-fA-F]{32}\z/', $password) === 1) {
        return '이 비밀번호는 쓸 수 없습니다.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return '영문자와 숫자를 모두 넣어 주세요.';
    }
    if ($user_id !== '' && stripos($password, $user_id) !== false) {
        return '비밀번호에 아이디를 넣을 수 없습니다.';
    }

    $easy = array('password1', 'qwer1234', 'asdf1234', 'zxcv1234', 'abcd1234', '1234qwer',
        '1q2w3e4r', 'q1w2e3r4', 'a1234567', 'a12345678', 'abc12345', 'qwerty123');

    if (in_array(strtolower($password), $easy, true)) {
        return '너무 알아내기 쉬운 비밀번호입니다.';
    }
    if ($saved !== '' && oj_password_verify($password, $saved)) {
        return '지금 비밀번호와 다르게 정해 주세요.';
    }

    return '';
}

// 사용자가 스스로 정한 비밀번호를 저장한다.
function oj_password_save($user_id, $password)
{
    return pdo_query(
        'UPDATE users SET password=?, must_change_password=0 WHERE user_id=?',
        oj_password_hash($password),
        $user_id
    ) !== false;
}

// 아이디와 비밀번호가 맞으면 users의 행을, 아니면 false를 돌려준다.
function oj_login_check($user_id, $password)
{
    global $view_errors, $OJ_EXAM_CONTEST_ID;

    $rows = pdo_query("SELECT * FROM users WHERE user_id=? AND defunct='N'", $user_id);

    if (!$rows || count($rows) !== 1 || !oj_password_verify($password, (string)$rows[0]['password'])) {
        return false;
    }

    $row = $rows[0];
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    // 대회 시험 모드: 시험이 시작된 뒤에는 처음 로그인한 주소에서만 로그인할 수 있다.
    if (isset($OJ_EXAM_CONTEST_ID) && intval($OJ_EXAM_CONTEST_ID) > 0) {
        $last = pdo_query(
            "SELECT ip FROM loginlog
             WHERE user_id=? AND time>(SELECT MIN(start_time) FROM contest
                 WHERE start_time<=NOW() AND end_time>=NOW() AND contest_id>=?)
             ORDER BY time DESC LIMIT 1",
            $row['user_id'],
            intval($OJ_EXAM_CONTEST_ID)
        );
        $admin = pdo_query(
            "SELECT 1 FROM privilege WHERE user_id=? AND rightstr='administrator' AND defunct='N' LIMIT 1",
            $row['user_id']
        );

        if ($last && $last[0]['ip'] !== '' && $last[0]['ip'] !== $ip && !$admin) {
            $view_errors = '시험 중에는 처음 로그인한 컴퓨터에서만 로그인할 수 있습니다.';
            return false;
        }
    }

    if (!oj_password_is_current((string)$row['password']) && empty($row['must_change_password'])) {
        pdo_query('UPDATE users SET password=? WHERE user_id=?', oj_password_hash($password), $row['user_id']);
    }

    pdo_query("INSERT INTO loginlog(user_id, password, ip, time) VALUES(?, 'login ok', ?, NOW())", $row['user_id'], $ip);

    return $row;
}

// 로그인을 끝낸다. 앞서 쓰던 세션의 내용은 남기지 않는다.
// $staff: 인증 번호까지 확인한 관리 권한 계정이면 배열(remember: 이 컴퓨터를 기억할지)
function oj_login_finish($user_id, $staff = null)
{
    global $OJ_NAME;

    $_SESSION = array();
    session_regenerate_id(true);
    $_SESSION[$OJ_NAME . '_user_id'] = $user_id;
    if (is_array($staff)) {
        $_SESSION[$OJ_NAME . '_staff_verified'] = true;
        if (!empty($staff['remember'])) {
            oj_staff_device_remember($user_id);
        }
    }
    oj_refresh_privilege_sessions($user_id);
    pdo_query('UPDATE users SET accesstime=NOW() WHERE user_id=?', $user_id);
}

// 새 비밀번호를 정할 때까지 로그인을 미룬다. 아직 로그인한 상태가 아니다.
function oj_password_renew_start($user_id, $staff = null)
{
    global $OJ_NAME;

    $_SESSION = array();
    session_regenerate_id(true);
    $_SESSION[$OJ_NAME . '_password_renew'] = array('user_id' => $user_id, 'time' => time(), 'staff' => $staff);
}

function oj_password_renew_user()
{
    global $OJ_NAME;

    $renew = $_SESSION[$OJ_NAME . '_password_renew'] ?? null;

    if (!is_array($renew) || !isset($renew['user_id'], $renew['time']) || time() - $renew['time'] > 900) {
        unset($_SESSION[$OJ_NAME . '_password_renew']);
        return '';
    }

    return (string)$renew['user_id'];
}
