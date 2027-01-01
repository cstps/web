<?php
require_once("./include/db_info.inc.php");
require_once("./include/cookie_helper.php"); // 안전 쿠키 헬퍼
require_once("./include/setlang.php");
require_once("./include/permission_functions.inc.php");
require_once(__DIR__ . "/include/attempt_limiter.inc.php");
require_once(__DIR__ . "/include/staff_login.inc.php");

$use_cookie = false;
$login = false;

// ------------------------------
// 1) 쿠키 로그인 검증
// ------------------------------
if (($OJ_COOKIE_LOGIN ?? false) === true
    && isset($_COOKIE[$OJ_NAME . "_user"])
    && isset($_COOKIE[$OJ_NAME . "_check"])) {

    $C_check = (string)$_COOKIE[$OJ_NAME . "_check"];
    $C_user  = (string)$_COOKIE[$OJ_NAME . "_user"];
    $use_cookie = true;

    // 빈 쿠키 가드
    $chk_len = strlen($C_check);
    if ($chk_len < 1) {
        safe_expire_cookie($OJ_NAME . "_check", "/");
        safe_expire_cookie($OJ_NAME . "_user",  "/");
        echo "<script>alert('Cookie비활성화 또는 오류!(-1a)');history.go(-1);</script>";
        exit(0);
    }

    // 마지막 자리 숫자 검증
    $C_num = ($chk_len - 1);
    $C_num = ($C_num * $C_num) % 7;
    if ($C_check[$chk_len - 1] != $C_num) {
        safe_expire_cookie($OJ_NAME . "_check", "/");
        safe_expire_cookie($OJ_NAME . "_user",  "/");
        echo "<script>alert('Cookie비활성화 또는 오류!(-1)');history.go(-1);</script>";
        exit(0);
    }

    // 사용자 정보 조회
    $rows = pdo_query(
        "SELECT `password`,`accesstime` FROM `users` WHERE `user_id`=? AND defunct='N'",
        $C_user
    );
    if (!$rows || count($rows) === 0) {
        safe_expire_cookie($OJ_NAME . "_check", "/");
        safe_expire_cookie($OJ_NAME . "_user",  "/");
        echo "<script>alert('Cookie비활성화 또는 오류!(-1b)');history.go(-1);</script>";
        exit(0);
    }
    $C_info = $rows[0];
    $pwd    = isset($C_info['password'])   ? $C_info['password']   : $C_info[0];
    $atime  = isset($C_info['accesstime']) ? $C_info['accesstime'] : $C_info[1];

    $C_len = strlen($atime);
    if ($C_len <= 0) {
        safe_expire_cookie($OJ_NAME . "_check", "/");
        safe_expire_cookie($OJ_NAME . "_user",  "/");
        echo "<script>alert('Cookie비활성화 또는 오류!(-1c)');history.go(-1);</script>";
        exit(0);
    }

    // C_res 생성
    $C_res = "";
    $pwd_len = strlen($pwd);
    for ($i = 0; $i < $pwd_len; $i++) {
        $tp    = ord($pwd[$i]);
        $C_res.= chr(39 + ($tp * $tp + ord($atime[$i % $C_len]) * $tp) % 88);
    }

    if (substr($C_check, 0, -1) === sha1($C_res)) {
        $login = $C_user;
    } else {
        safe_expire_cookie($OJ_NAME . "_check", "/");
        safe_expire_cookie($OJ_NAME . "_user",  "/");
        echo "<script>alert('Cookie비활성화 또는 오류!(-2)');history.go(-1);</script>";
        exit(0);
    }
}

// ------------------------------
// 2) 폼 로그인 (쿠키로그인 미사용 시)
// ------------------------------
$vcode = "";
$must_change_password = false;

if (!$use_cookie) {
    if (isset($_POST['vcode']) && is_string($_POST['vcode'])) $vcode = trim($_POST['vcode']);

    // 확인코드는 맞든 틀리든 한 번만 쓸 수 있다.
    $expected_vcode = isset($_SESSION[$OJ_NAME . '_' . "vcode"])
        ? (string)$_SESSION[$OJ_NAME . '_' . "vcode"]
        : "";
    unset($_SESSION[$OJ_NAME . '_' . "vcode"]);

    if ($OJ_VCODE && ($vcode === "" || $expected_vcode === "" || !hash_equals($expected_vcode, $vcode))) {
        echo "<script>alert('Verify Code Wrong!');history.go(-1);</script>";
        exit(0);
    }

    $view_errors = "";
    if ($OJ_LOGIN_MOD !== "hustoj") {
        require_once("./include/login-" . $OJ_LOGIN_MOD . ".php");
    }

    $user_id  = isset($_POST['user_id'])  && is_string($_POST['user_id'])  ? $_POST['user_id']  : "";
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : "";

    // 같은 곳에서 같은 아이디로 5분 안에 10번 틀리면 잠시 막는다.
    $attempt_key = strtolower($user_id) . "\0" . (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $attempt_wait = oj_attempt_wait('login', $attempt_key, 10, 300);

    if ($attempt_wait > 0) {
        http_response_code(429);
        header('Retry-After: ' . $attempt_wait);
        echo "<script>alert('비밀번호를 여러 번 틀렸습니다. " . $attempt_wait . "초 뒤에 다시 시도하세요.');history.go(-1);</script>";
        exit(0);
    }

    if ($OJ_LOGIN_MOD === "hustoj") {
        $login_user = oj_login_check($user_id, $password);
        $login = $login_user ? (string)$login_user['user_id'] : false;
        $must_change_password = $login_user && !empty($login_user['must_change_password']);
    } else {
        $login = check_login($user_id, $password); // 성공 시 user_id, 실패 시 false
    }

    if ($login) {
        oj_attempt_clear('login', $attempt_key);
    } else {
        oj_attempt_failed('login', $attempt_key, 300);
    }
}

// ------------------------------
// 3) 로그인 성공 처리
// ------------------------------
if ($login) {
    // 관리 권한 계정은 인증 번호를, 비밀번호를 바꿔야 하는 계정은 새 비밀번호를 먼저 확인한다.
    $login_next = oj_login_next($login, $must_change_password);

    if ($login_next === false) {
        http_response_code(403);
        echo "<script>alert('해외에서는 이 계정으로 로그인할 수 없습니다.');history.go(-1);</script>";
        exit(0);
    }
    if ($login_next !== '') {
        header('Location: ' . $login_next);
        exit(0);
    }

    // 장기 로그인 쿠키
    if ($OJ_LONG_LOGIN) {
        $rows = pdo_query(
            "SELECT `password`, `accesstime` FROM `users` WHERE `user_id`=? AND defunct='N'",
            $login
        );
        if ($rows && count($rows) > 0) {
            $row   = $rows[0];
            $pwd   = isset($row['password'])   ? $row['password']   : $row[0];
            $atime = isset($row['accesstime']) ? $row['accesstime'] : $row[1];

            $C_len = strlen($atime);
            if ($C_len > 0) {
                $C_res = "";
                $pwd_len = strlen($pwd);
                for ($i = 0; $i < $pwd_len; $i++) {
                    $tp    = ord($pwd[$i]);
                    $C_res.= chr(39 + ($tp * $tp + ord($atime[$i % $C_len]) * $tp) % 88);
                }
                $C_res  = sha1($C_res);
                $expire = time() + 86400 * (int)$OJ_KEEP_TIME;

                // 안전 쿠키 세팅 (중복 세팅 방지 + 보안옵션)
                safe_setcookie($OJ_NAME . "_user",  $login, $expire, "/");
                safe_setcookie($OJ_NAME . "_check", $C_res . (strlen($C_res) * strlen($C_res)) % 7, $expire, "/");
            }
        }
    }

    // 리다이렉트
    echo "<script>";
    if ($OJ_NEED_LOGIN) {
        echo "window.location.href='index.php';";
    } else {
        echo "setTimeout('history.go(-2)',500);";
    }
    echo "</script>";
    exit(0);
}

// ------------------------------
// 4) 로그인 실패 처리
// ------------------------------
if (!empty($view_errors)) {
    require("template/" . $OJ_TEMPLATE . "/error.php");
} else {
    echo "<script>alert('UserName or Password Wrong!');history.go(-1);</script>";
}
?>
