<?php
require_once "include/db_info.inc.php";
require_once(__DIR__ . '/include/exam_lock.inc.php');
exam_lock_enforce();
require_once "include/my_func.inc.php";
require_once "include/memcache.php";
require_once "include/const.inc.php";
require_once "include/cookie_helper.php"; // [ADD] lastlang 안전 쿠키용
require_once "include/code_template_functions.inc.php";

require_once "include/course_functions.inc.php";
require_once "include/contest_access.inc.php";

if (isset($OJ_CSRF) && $OJ_CSRF && $OJ_TEMPLATE == "bs3" && !isset($_SESSION[$OJ_NAME . '_' . 'http_judge']))
    require_once(dirname(__FILE__) . "/include/csrf_check.php");

// 로그인 확인
if (!isset($_SESSION[$OJ_NAME . '_' . 'user_id'])) {
    $view_errors = "<a href=loginpage.php>$MSG_Login</a>";
    require("template/" . $OJ_TEMPLATE . "/error.php");
    exit(0);
}

$now = date('Y-m-d H:i', time());
$user_id = $_SESSION[$OJ_NAME . '_' . 'user_id'];

// 수행모드 전환 후 이전 화면의 제출 및 시험 실행 차단
// 시험 실행 오류는 편집 화면에서 표시할 일반 텍스트로 응답한다.
(function () use ($user_id) {
    $custom_test = isset($_POST['id'])
        ? intval($_POST['id']) <= 0
        : (isset($_POST['cid']) && intval($_POST['cid']) < 0);

    $failure = null;
    $status = 409;

    try {
        require_once(__DIR__ . '/include/student_code_draft_scope.inc.php');

        $current = coding_draft_context((string)$user_id);
        $opened = $_POST['draft_performance_context'] ?? null;

        if (!is_string($opened) || $opened !== $current) {
            $failure =
                '수행모드 적용 상태가 변경되었거나 이전 문제 화면입니다. ' .
                '아래 코드를 복사해 보관한 뒤 문제 화면을 새로 열어 제출해 주세요.';
        }
    } catch (Throwable $e) {
        error_log('[submit_performance_context] ' . $e->getMessage());
        $status = 503;
        $failure =
            '현재 수행모드 상태를 확인하지 못해 제출하지 않았습니다. ' .
            '아래 코드를 복사해 보관한 뒤 잠시 후 다시 시도해 주세요.';
    }

    if ($failure === null) {
        return;
    }

    http_response_code($status);
    header('Cache-Control: private, no-store');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');

    if ($custom_test) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $status === 409
            ? '수행모드 적용 상태가 변경되었거나 이전 문제 화면입니다. 현재 코드를 복사해 보관한 뒤 문제 화면을 새로 열어 실행해 주세요.'
            : '현재 수행모드 상태를 확인하지 못해 실행하지 않았습니다. 현재 코드를 보관한 뒤 잠시 후 다시 시도해 주세요.';
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    $escape = static function ($value) {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    };

    $posted_source = $_POST['source'] ?? '';
    if (!is_string($posted_source)) {
        $posted_source = '';
    }

    if (isset($_POST['encoded_submit'])) {
        $decoded = base64_decode($posted_source, true);
        if ($decoded !== false) {
            $posted_source = $decoded;
        }
    }

    echo '<!doctype html><html lang="ko"><head>';
    echo '<meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>제출 상태 확인</title></head><body><main>';
    echo '<h1>제출되지 않았습니다</h1>';
    echo '<p>' . $escape($failure) . '</p>';
    echo '<p>이 요청의 코드와 제출 기록은 저장하지 않았습니다.</p>';
    echo '<h2><label for="rejected-source">입력한 코드</label></h2>';
    echo '<textarea id="rejected-source" rows="20" cols="80" readonly>';
    echo $escape($posted_source);
    echo '</textarea>';
    echo '<p>코드를 복사한 뒤 브라우저의 뒤로 가기로 돌아가 ';
    echo '문제 화면을 새로 열어 주세요.</p>';
    echo '</main></body></html>';
    exit;
})();


// 언어 파라미터
$language = isset($_POST['language']) ? intval($_POST['language']) : 0;

// 벤치마크 아닐 때 캡차 체크 사전 준비
if (!$OJ_BENCHMARK_MODE) {
    $sql = "SELECT count(1) FROM `solution` WHERE result<4";
    $result = mysql_query_cache($sql);
    $row = $result[0];
    if ($row[0] > 50) $OJ_VCODE = true;

    if ($OJ_VCODE) $vcode = isset($_POST["vcode"]) ? $_POST["vcode"] : "";

    if ($OJ_VCODE && ($_SESSION[$OJ_NAME . '_' . "vcode"] == null || $vcode != $_SESSION[$OJ_NAME . '_' . "vcode"] || $vcode == "" || $vcode == null)) {
        $_SESSION[$OJ_NAME . '_' . "vcode"] = null;
        $view_errors = $MSG_VCODE_WRONG . "\\n";
        require "template/" . $OJ_TEMPLATE . "/error.php";
        exit(0);
    }
}

// ===== 제출 대상 판별 (단일문제 or 대회문제) =====
$test_run = false;
$title = "";
$id = 0;         // 문제 ID (확정 후 front/rear 코드 조회에 사용)
$cid = null;     // 대회 ID
$pid = null;     // 대회 내 문제 번호
$langmask = $OJ_LANGMASK;

// (A) 단일 문제 제출
if (isset($_POST['id'])) {
    $id = intval($_POST['id']);
    $test_run = ($id <= 0);
    $langmask = $OJ_LANGMASK;
} else if (isset($_POST['pid']) && isset($_POST['cid']) && $_POST['cid'] != 0) {
    // (B) 대회 문제 제출
    $pid = intval($_POST['pid']);
    $cid = intval($_POST['cid']);
    $test_run = ($cid < 0);
    if ($test_run) $cid = -$cid;

    // 실제 제출과 테스트 실행 모두 중지·보관 상태를 확인한다.
    $contest_state_rows = pdo_query(
        "SELECT
        is_stopped,
        is_archived
       FROM contest
       WHERE contest_id=?
       LIMIT 1",
        $cid
    );

    if (!is_array($contest_state_rows)) {
        http_response_code(500);
        $view_errors = "대회 상태를 확인하지 못했습니다.";
        require "template/" . $OJ_TEMPLATE . "/error.php";
        exit;
    }

    if (
        !isset(
            $contest_state_rows[0]['is_stopped'],
            $contest_state_rows[0]['is_archived']
        )
    ) {
        http_response_code(404);
        $view_errors = "대회를 찾을 수 없습니다.";
        require "template/" . $OJ_TEMPLATE . "/error.php";
        exit;
    }

    if (
        intval($contest_state_rows[0]['is_stopped']) !== 0 ||
        intval($contest_state_rows[0]['is_archived']) !== 0
    ) {
        http_response_code(403);
        $view_errors =
            "중지되거나 보관된 대회에서는 제출하거나 테스트 실행할 수 없습니다.";
        require "template/" . $OJ_TEMPLATE . "/error.php";
        exit;
    }

    // ==========================================================
    // Contest 신규 제출 권한 확인
    //
    // test run은 기존 구조를 유지하고,
    // 실제 Contest 제출만 검사한다.
    // ==========================================================

    if (!$test_run && !contest_can_submit($cid)) {

        $view_errors = $MSG_NOT_INVITED . "\n";

        require "template/" . $OJ_TEMPLATE . "/error.php";
        exit(0);
    }

    // 대회 유효성 / 기간 확인
    $now_time_str = date('Y/m/d H:i:s D', time());

    if (
        isset($_SESSION[$OJ_NAME . '_administrator']) ||
        isset($_SESSION[$OJ_NAME . '_m' . $cid])
    ) {

        $sql =
            "SELECT private, langmask, title
       FROM contest
       WHERE contest_id=?";

        $cres =
            pdo_query(
                $sql,
                $cid
            );
    } else {

        $sql =
            "SELECT private, langmask, title
       FROM contest
       WHERE contest_id=?
         AND start_time<=?
         AND ?<end_time";

        $cres =
            pdo_query(
                $sql,
                $cid,
                $now_time_str,
                $now_time_str
            );
    }

    if (!$cres || count($cres) != 1) {
        $view_errors = $MSG_NOT_IN_CONTEST;
        require "template/" . $OJ_TEMPLATE . "/error.php";
        exit(0);
    } else {
        $row = $cres[0];
        $isprivate = intval(isset($row['private']) ? $row['private'] : $row[0]);
        $langmask  =        isset($row['langmask']) ? $row['langmask'] : $row[1];
        $title     =        isset($row['title'])    ? $row['title']    : $row[2];
    }

    // 대회 내 문제 → 실제 problem_id 얻기
    $sql = "SELECT `problem_id` FROM `contest_problem` WHERE `contest_id`=? AND `num`=?";
    $pres = pdo_query($sql, $cid, $pid);
    if (!$pres || count($pres) != 1) {
        $view_errors = $MSG_NO_PROBLEM . "\n";
        require "template/" . $OJ_TEMPLATE . "/error.php";
        exit(0);
    } else {
        $id = intval($pres[0]['problem_id']);
        if ($test_run) $id = -$id;  // 테스트런일 땐 음수 전환
    }
} else {
    // (C) custom test run (문제 ID 미제공)
    $id = 0;
    $langmask = $OJ_LANGMASK;
    $test_run = true;
}

// 시험 실행 요청 보호
if ($test_run) {
    $test_run_reject = static function ($message, $status) {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        exit($message);
    };

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        $test_run_reject('시험 실행은 POST 요청만 허용합니다.', 405);
    }

    if (!isset($OJ_TEST_RUN) || !$OJ_TEST_RUN) {
        $test_run_reject('시험 실행 기능이 비활성화되어 있습니다.', 403);
    }

    $test_run_session_key =
        $_SESSION[$OJ_NAME . '_postkey'] ?? null;

    $test_run_request_key =
        $_POST['postkey'] ?? null;

    if (
        !is_string($test_run_session_key) ||
        strlen($test_run_session_key) < 32 ||
        !is_string($test_run_request_key) ||
        !hash_equals($test_run_session_key, $test_run_request_key)
    ) {
        $test_run_reject(
            '요청 확인에 실패했습니다. 제출 화면을 새로고침해 주세요.',
            403
        );
    }
}

// 언어 인덱스 보정/검증
if ($language < 0 || $language >= count($language_name)) $language = 0;
// 비트마스크 차단 언어
if ($langmask & (1 << $language)) {
    $view_errors = $MSG_NO_PLS . "\n[$language][$langmask][" . ($langmask & (1 << $language)) . "]";
    require "template/" . $OJ_TEMPLATE . "/error.php";
    exit(0);
}

// 제출 소스/입력 받기
$source = isset($_POST['source']) ? $_POST['source'] : "";
$input_text = isset($_POST['input_text']) ? $_POST['input_text'] : "";

// ============================================================
// 시험 실행 방식
// - normal : 기존 전체 실행
// - trace  : 단계적 실행
// ============================================================

$test_run_mode = "normal";

if (
    $test_run &&
    isset($_POST['test_run_mode']) &&
    $_POST['test_run_mode'] === "trace"
) {
    $test_run_mode = "trace";
}

// ============================================================
// 수업용 OJ - 학생 사고과정 / 생성형 AI 활용 기록
// ============================================================

$plan_text = isset($_POST['plan_text'])
    ? trim($_POST['plan_text'])
    : "";

$ai_used = isset($_POST['ai_used'])
    ? intval($_POST['ai_used'])
    : 0;

$ai_usage_type = isset($_POST['ai_usage_type'])
    ? trim($_POST['ai_usage_type'])
    : "none";

$ai_prompt = isset($_POST['ai_prompt'])
    ? trim($_POST['ai_prompt'])
    : "";

$reflection = isset($_POST['reflection'])
    ? trim($_POST['reflection'])
    : "";
// ============================================================
// 재제출 수정 영역
// ============================================================

$change_type = "";

$allowed_change_types = array(
    'input',
    'output',
    'condition',
    'loop',
    'variable',
    'function',
    'data',
    'other'
);

if (
    isset($_POST['change_type']) &&
    is_array($_POST['change_type'])
) {

    $selected_change_types = array();

    foreach ($_POST['change_type'] as $type) {

        $type = trim($type);

        if (in_array($type, $allowed_change_types, true)) {
            $selected_change_types[] = $type;
        }
    }

    $change_type = implode(",", $selected_change_types);
}

// AI 사용 여부는 0 또는 1만 허용
if ($ai_used != 1) {
    $ai_used = 0;
}


// 허용되는 AI 활용 유형
$allowed_ai_usage_types = array(
    'none',
    'understand',
    'idea',
    'syntax',
    'debug',
    'generate',
    'explain'
);


// 잘못된 값이 POST로 들어오면 none 처리
if (!in_array($ai_usage_type, $allowed_ai_usage_types, true)) {
    $ai_usage_type = "none";
}


// AI를 사용하지 않았으면 관련 내용 정리
if ($ai_used == 0) {
    $ai_usage_type = "none";
    $ai_prompt = "";
}


// encoded_submit 지원
if (isset($_POST['encoded_submit'])) {
    $source = base64_decode($source);
}


// 학생 코드와 입력 데이터의 줄바꿈을 LF로 통일
$source =
    oj_normalize_source_newlines(
        $source
    );

$input_text =
    oj_normalize_source_newlines(
        $input_text
    );


// front/rear 등을 결합하기 전의 학생 원본 코드
$source_user =
    $source;


// === 여기까지 오면 $id 확정됨 ===

// (1) problem front/rear/ban 코드 로딩  [MOVE] ← 핵심 수정
$front_code = "";
$rear_code  = "";
$ban_code   = "";

$abs_pid = abs($id);

if ($id !== 0) {
    // test_run에서 $id가 음수일 수 있으므로 절댓값으로 원래 문제를 찾음
    $rowp = pdo_query("SELECT `front_code`,`rear_code`,`ban_code` FROM `problem` WHERE `problem_id`=?", $abs_pid);
    if ($rowp && count($rowp) > 0) {
        $front_code = (string)$rowp[0]['front_code'];
        $rear_code  = (string)$rowp[0]['rear_code'];
        $ban_code   = (string)$rowp[0]['ban_code'];
    }
}

// (2) 금지어 검사
if (!empty($ban_code)) {
    $ban_words = explode('/', $ban_code);
    foreach ($ban_words as $bw) {
        $bw = trim($bw);
        if ($bw !== '' && strpos($source, $bw) !== false) {
            $view_errors = $MSG_CODE_USE_BANCODE;
            require "template/" . $OJ_TEMPLATE . "/error.php";
            exit(0);
        }
    }
}

// (3) 제출 언어에 해당하는 front/rear 코드 추출
$language_templates =
    oj_get_problem_language_templates(
        $abs_pid,
        $language,
        $language_name,
        $front_code,
        $rear_code
    );

$front_code_print =
    $language_templates['front'];

$rear_code_print =
    $language_templates['rear'];


// 학생 원본은 변경하지 않고 채점용 코드만 결합
$source =
    oj_build_judge_source(
        $front_code_print,
        $source_user,
        $rear_code_print
    );

// (4) 인코딩 주석 (파이썬)
if ($language == 6) { // Python3
    if (strpos($source, "# coding=") !== 0 && strpos($source, "# -*- coding:") !== 0) {
        $source = "# coding=utf-8\n" . $source;
    }
}

// ============================================================
// Python 단계적 실행
//
// - 현재 Python3만 지원
// - front + 학생 코드 + rear 전체를 실제로 실행
// - 단계 목록에는 학생이 작성한 코드 줄만 기록
// - ACE 줄 번호는 학생 코드 기준으로 표시
// - 학생 원본 코드는 source_user에 그대로 유지
// ============================================================

if (
    $test_run &&
    $test_run_mode === "trace"
) {

    if ($language != 6) {

        $test_run_reject(
            '단계적 실행은 현재 Python3만 지원합니다.',
            400
        );
    }

    if (
        trim($front_code_print) !== '' ||
        trim($rear_code_print) !== ''
    ) {

        $test_run_reject(
            '코드 템플릿이 적용된 문제는 현재 단계적 실행을 지원하지 않습니다.',
            400
        );
    }

    $source =
        oj_build_python_trace_source(
            '',
            $source_user,
            '',
            500
        );
}


// (5) custom test run에서만 실제 채점ID 0으로 전환
if ($test_run) {
    $id = 0;
}

// (6) prepend/append 파일 자동 삽입
$prepend_file = "$OJ_DATA/$id/prepend." . $language_ext[$language];
if (isset($OJ_APPENDCODE) && $OJ_APPENDCODE && file_exists($prepend_file)) {
    $source = file_get_contents($prepend_file) . "\n" . $source;
}
$append_file = "$OJ_DATA/$id/append." . $language_ext[$language];
if (isset($OJ_APPENDCODE) && $OJ_APPENDCODE && file_exists($append_file)) {
    $source .= "\n" . file_get_contents($append_file);
}

// (7) 소스 길이 검사
//
// solution.code_length에는 학생이 실제 작성한 코드 길이를 저장한다.
// source_code의 TEXT 최대 크기를 고려해 채점용 코드도 검사한다.
$user_source_length =
    strlen($source_user);

$judge_source_length =
    strlen($source);


// 기존 INSERT에서 사용하는 변수
$len =
    $user_source_length;


if ($user_source_length < 2) {

    $view_errors =
        $MSG_TOO_SHORT . "<br>";

    require "template/" . $OJ_TEMPLATE . "/error.php";
    exit(0);
}


if (
    $user_source_length > 65535 ||
    $judge_source_length > 65535
) {

    $view_errors =
        $MSG_TOO_LONG . "<br>";

    require "template/" . $OJ_TEMPLATE . "/error.php";
    exit(0);
}

// (8) lastlang 쿠키 저장 (안전 세터)
safe_setcookie('lastlang', (string)$language, time() + 360000, "/");

// (9) 클라이언트 IP
$ip = $_SERVER['REMOTE_ADDR'];
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    $REMOTE_ADDR = $_SERVER['HTTP_X_FORWARDED_FOR'];
    $tmp_ip = explode(',', $REMOTE_ADDR);
    $ip = htmlentities($tmp_ip[0], ENT_QUOTES, "UTF-8");
}

// (10) 제출간격 제한
//
// 시험 실행과 최종 제출은 서로 다른 요청으로 취급한다.
// - 시험 실행 직후 최종 제출: 허용
// - 최종 제출 직후 시험 실행: 허용
// - 시험 실행 연속 요청: 5초 제한
// - 최종 제출 연속 요청: 5초 제한
if (!$OJ_BENCHMARK_MODE) {
    $submit_interval_cutoff =
        date('Y-m-d H:i:s', time() - 5);

    if ($test_run) {
        $res =
            pdo_query(
                "SELECT `in_date`
                 FROM `solution`
                 WHERE `user_id`=?
                   AND `problem_id`=0
                   AND `in_date`>?
                 ORDER BY `in_date` DESC
                 LIMIT 1",
                $user_id,
                $submit_interval_cutoff
            );
    }
    else {
        $res =
            pdo_query(
                "SELECT `in_date`
                 FROM `solution`
                 WHERE `user_id`=?
                   AND `problem_id`<>0
                   AND `in_date`>?
                 ORDER BY `in_date` DESC
                 LIMIT 1",
                $user_id,
                $submit_interval_cutoff
            );
    }

    if ($res && count($res) == 1) {
        $view_errors =
            $MSG_BREAK_TIME . "<br>";

        require
            "template/" .
            $OJ_TEMPLATE .
            "/error.php";

        exit(0);
    }
}

// (11) 실제 INSERT (언어 마스크 허용 확인)
if (~$OJ_LANGMASK & (1 << $language)) {
    $nick = "Guest";
    $r = pdo_query("SELECT nick FROM users WHERE user_id=?", $user_id);
    if ($r && isset($r[0][0])) $nick = $r[0][0];

    if ($test_run || !isset($pid)) {

        // 테스트 실행은 solution.problem_id=0으로 저장한다.
        // 실제 문제 ID는 이 시점까지 코드 조합 및 검증에만 사용한다.
        // problem_id=0은 HUSTOJ custom input 실행을 구분하는 값이다.
        $solution_problem_id =
            $test_run
                ? 0
                : $id;

        $sql =
            "INSERT INTO solution
            (
                problem_id,
                user_id,
                nick,
                in_date,
                language,
                ip,
                code_length,
                result
            )
            VALUES
            (
                ?, ?, ?, NOW(), ?, ?, ?, 14
            )";

        $insert_id =
            pdo_query(
                $sql,
                $solution_problem_id,
                $user_id,
                $nick,
                $language,
                $ip,
                $len
            );

    } else {
        // 대회 문제
        $sql = "INSERT INTO solution(problem_id,user_id,nick,in_date,language,ip,code_length,contest_id,num,result)
            VALUES(?,?,?,NOW(),?,?,?,?,?,14)";

        // NOIP + 한 번만 허용 옵션 처리
        if ((stripos($title, $OJ_NOIP_KEYWORD) !== false) && isset($OJ_OI_1_SOLUTION_ONLY) && $OJ_OI_1_SOLUTION_ONLY) {
            $delete = pdo_query("DELETE FROM solution WHERE contest_id=? AND user_id=? AND num=?", $cid, $user_id, $pid);
            if ($delete > 0) {
                pdo_query("UPDATE problem p INNER JOIN (SELECT problem_id pid ,count(1) ac FROM solution WHERE problem_id=? AND result=4) s ON p.problem_id=s.pid SET p.accepted=s.ac;", abs($id));
                pdo_query("UPDATE problem p INNER JOIN (SELECT problem_id pid ,count(1) submit FROM solution WHERE problem_id=?) s ON p.problem_id=s.pid SET p.submit=s.submit;", abs($id));
            }
        }

        $insert_id = pdo_query($sql, abs($id), $user_id, $nick, $language, $ip, $len, $cid, $pid); // test_run때 id 음수였던 것 abs로 정규화
    }

    // 소스 저장
    pdo_query(
        "INSERT INTO source_code_user
    (
        solution_id,
        source,
        source_version
    )
    VALUES
    (
        ?, ?, 1
    )",
        $insert_id,
        $source_user
    );

    pdo_query(
        "INSERT INTO `source_code`(`solution_id`,`source`) VALUES(?,?)",
        $insert_id,
        $source
    );
    // ============================================================
    // 학생 사고과정 저장
    //
    // custom test run은 실제 제출이 아니므로 저장하지 않음
    // ============================================================

    if (!$test_run) {

        $process_contest_id = 0;

        if (isset($cid) && $cid > 0) {
            $process_contest_id = $cid;
        }

        pdo_query(
            "INSERT INTO `solution_process`
          (
              `solution_id`,
              `user_id`,
              `problem_id`,
              `contest_id`,
              `plan_text`,
              `ai_used`,
              `ai_usage_type`,
              `ai_prompt`,
              `reflection`,
              `change_type`
          )
          VALUES(?,?,?,?,?,?,?,?,?,?)",

            $insert_id,
            $user_id,
            abs($id),
            $process_contest_id,
            $plan_text,
            $ai_used,
            $ai_usage_type,
            $ai_prompt,
            $reflection,
            $change_type
        );
    }

    if ($test_run) {
        pdo_query("INSERT INTO `custominput`(`solution_id`,`input_text`) VALUES(?,?)", $insert_id, $input_text);
    } else {
        pdo_query("UPDATE problem SET submit=submit+1 WHERE problem_id=?", abs($id));
        if (isset($cid) && $cid > 0) {
            pdo_query("UPDATE contest_problem SET c_submit=c_submit+1 WHERE contest_id=? AND num=?", $cid, $pid);
        }
    }

    // 대기열로 상태 대기(0)
    pdo_query("UPDATE solution SET result=0 WHERE solution_id=?", $insert_id);

    // Redis 큐
    if ($OJ_REDIS) {
        $redis = new Redis();
        $redis->connect($OJ_REDISSERVER, $OJ_REDISPORT);
        if (isset($OJ_REDISAUTH)) $redis->auth($OJ_REDISAUTH);
        $redis->lpush($OJ_REDISQNAME, $insert_id);
        $redis->close();
    }
}

// UDP 트리거
if (isset($OJ_UDP) && $OJ_UDP) {
    trigger_judge($insert_id); // my_func.inc.php
}

// 벤치마크 모드면 바로 출력
if ($OJ_BENCHMARK_MODE) {
    echo $insert_id;
    exit(0);
}

// 캐시 무효화
$statusURI = strstr($_SERVER['REQUEST_URI'], "submit", true) . "status.php";
if (isset($cid)) $statusURI .= "?cid=$cid";

$sid = "";
if (isset($_SESSION[$OJ_NAME . '_' . 'user_id'])) $sid .= session_id() . $_SERVER['REMOTE_ADDR'];
if (isset($_SERVER["REQUEST_URI"])) $sid .= $statusURI;
$sid = md5($sid);
$file = "cache/cache_$sid.html";

if ($OJ_MEMCACHE) {
    $mem = new Memcache();
    if ($OJ_SAE) $mem = memcache_init();
    else $mem->connect($OJ_MEMSERVER, $OJ_MEMPORT);
    $mem->delete($file, 0);
} elseif (file_exists($file)) {
    unlink($file);
}

// 리다이렉트 / 결과 반환
$statusURI = "status.php?user_id=" . $_SESSION[$OJ_NAME . '_' . 'user_id'];
if (isset($cid)) $statusURI .= "&cid=$cid&fixed=";

if (!$test_run) {
    header("Location: $statusURI");
} else {
    if (isset($_GET['ajax'])) {
        echo $insert_id;
    } else {
?>
        <script>
            window.parent.setTimeout("fresh_result('<?php echo $insert_id; ?>')", 1000);
        </script>
<?php
    }
}
?>