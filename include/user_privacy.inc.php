<?php

/**
 * 다른 사람에게 보이는 사용자 아이디를 가린다. 순위, 채점 기록, 문제 통계, 대회 순위, 게시판이 함께 쓴다.
 *
 * 본인과 교사(관리자, 소스 열람·대회 만들기·비밀번호 재설정 권한, 수업 담당 교사)에게는 전체를 보인다.
 * 가린 줄에는 아이디가 들어간 연결 주소도 넣지 않는다.
 * db_info.inc.php를 먼저 불러온 뒤 사용한다. 이 함수를 쓰는 화면은 $OJ_CACHE_SHARE를 false로 둔다.
 */

// 이 인원보다 적은 학교의 순위는 교사에게만 보인다.
const OJ_SCHOOL_RANK_MIN = 5;

function oj_user_current()
{
    global $OJ_NAME;

    return trim((string)($_SESSION[$OJ_NAME . '_user_id'] ?? ''));
}

// 아이디와 별명을 모두 볼 수 있는 사람인지. $contest_id를 주면 그 대회의 관리자도 포함한다.
function oj_user_sees_all($contest_id = 0)
{
    global $OJ_NAME;
    static $teacher = array();

    $user = oj_user_current();

    if ($user === '' || $user === 'Guest') {
        return false;
    }
    foreach (array('administrator', 'source_browser', 'contest_creator', 'password_setter') as $right) {
        if (isset($_SESSION[$OJ_NAME . '_' . $right])) {
            return true;
        }
    }
    if (intval($contest_id) > 0 && isset($_SESSION[$OJ_NAME . '_m' . intval($contest_id)])) {
        return true;
    }
    if (!isset($teacher[$user])) {
        $rows = pdo_query('SELECT 1 FROM course_teacher WHERE user_id = ? AND status = 1 LIMIT 1', $user);
        $teacher[$user] = is_array($rows) && isset($rows[0]);
    }

    return $teacher[$user];
}

function oj_user_is_me($user_id)
{
    $user = oj_user_current();

    return $user !== '' && strcasecmp($user, (string)$user_id) === 0;
}

// 앞 2글자와 뒤 2글자만 남긴다. 짧은 아이디는 한 글자씩만 남기고, 별표 수로 길이를 알 수 없게 한다.
function oj_user_mask($user_id)
{
    $user_id = (string)$user_id;
    $keep = mb_strlen($user_id, 'UTF-8') > 6 ? 2 : 1;

    return mb_substr($user_id, 0, $keep, 'UTF-8') . '***' . mb_substr($user_id, -$keep, null, 'UTF-8');
}

function oj_user_text($user_id)
{
    return htmlspecialchars((string)$user_id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 화면에 쓸 아이디 HTML. 볼 수 있으면 $url(아이디를 뺀 앞부분)로 연결하고, 아니면 가린 글자만 돌려준다.
 */
function oj_user_link($user_id, $contest_id = 0, $url = 'userinfo.php?user=', $class = '')
{
    $class = $class === '' ? '' : ' class="' . oj_user_text($class) . '"';

    if (!oj_user_is_me($user_id) && !oj_user_sees_all($contest_id)) {
        return '<span' . $class . ' title="개인정보 보호를 위해 일부만 보입니다.">' . oj_user_text(oj_user_mask($user_id)) . '</span>';
    }

    return '<a' . $class . " href='" . $url . rawurlencode((string)$user_id) . "'>" . oj_user_text($user_id) . '</a>' .
        (oj_user_is_me($user_id) ? ' <b>(나)</b>' : '');
}

// 그 사람의 제출 목록으로 가는 숫자. 볼 수 없으면 숫자만 돌려준다.
function oj_user_count($user_id, $count, $query = '', $contest_id = 0)
{
    return oj_user_is_me($user_id) || oj_user_sees_all($contest_id)
        ? "<a href='status.php?user_id=" . rawurlencode((string)$user_id) . $query . "'>" . intval($count) . '</a>'
        : (string)intval($count);
}

// 게시판에서 인용할 때 본문에 저장된 ‘아이디님의 글:’의 아이디를 가린다.
function oj_user_mask_quotes($text)
{
    return oj_user_sees_all() ? $text : preg_replace_callback('/([A-Za-z0-9_-]{3,48})(?=님의 글:)/u', static function ($found) {
        return oj_user_is_me($found[1]) ? $found[1] : oj_user_mask($found[1]);
    }, (string)$text) ?? '';
}

// 아이디와 별명이 모두 들어 있는 화면. 볼 수 없으면 안내하고 끝낸다.
function oj_user_require_all($contest_id = 0)
{
    if (oj_user_sees_all($contest_id)) {
        return;
    }
    while (ob_get_level() > 0 && ob_end_clean()) {
        continue;
    }
    http_response_code(403);
    header('Cache-Control: private, no-store');
    header('Content-Type: text/plain; charset=utf-8');
    exit('담당 교사만 볼 수 있습니다.');
}
