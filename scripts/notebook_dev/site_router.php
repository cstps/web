<?php

/**
 * 개발용 사이트 서버. 개발용 DB(jol_notebook_dev)로 Course와 Notebook 화면을 시험한다.
 *
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8128 -t . scripts/notebook_dev/site_router.php
 *
 * 비밀번호 없이 시험 계정으로 들어가는 화면이 있으므로 localhost로만 접속할 수 있고,
 * 외부 주소에 연결하면 안 된다.
 */

if (
    PHP_SAPI !== 'cli-server' ||
    !in_array($_SERVER['REMOTE_ADDR'] ?? '', array('127.0.0.1', '::1'), true) ||
    preg_match('/^localhost:[0-9]{2,5}$/D', strtolower($_SERVER['HTTP_HOST'] ?? '')) !== 1 ||
    isset($_SERVER['HTTP_X_FORWARDED_FOR'])
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('http://localhost:포트 주소로 접속해 주세요.');
}

$site_root = dirname(__DIR__, 2);
$site_path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

require __DIR__ . '/static_files.php';

if (notebook_dev_send_static($site_root, $site_path)) {
    exit;
}

if ($site_path === '/' || $site_path === '/dev-login') {
    chdir($site_root);
    require $site_root . '/include/db_info.inc.php';

    $dev_users = array(
        'dev_teacher' => '담당 교사', 'dev_student' => '수강 학생',
        'dev_other_teacher' => '다른 수업 교사', 'dev_outsider' => '수강하지 않는 학생'
    );
    $dev_user = $_GET['user'] ?? null;

    if (is_string($dev_user) && isset($dev_users[$dev_user])) {
        $_SESSION = array($OJ_NAME . '_user_id' => $dev_user);
        header('Location: ' . ($dev_user === 'dev_student'
            ? 'my_course_view.php?course_id=1' : 'course_view.php?course_id=1'));
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ko"><meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1"><title>개발용 로그인</title>',
        '<body style="font:18px/1.8 sans-serif;max-width:560px;margin:40px auto;padding:0 16px">',
        '<h1 style="font-size:24px">개발용 로그인</h1><p>시험용 DB입니다. 실제 학생 자료가 없습니다.</p><ul>';
    foreach ($dev_users as $dev_id => $dev_label) {
        echo '<li><a href="/dev-login?user=', $dev_id, '">', $dev_label, '</a> (', $dev_id, ')</li>';
    }
    echo '</ul>';
    exit;
}

// 이번 시험과 관계없는 내부·관리 경로는 막는다.
if (
    preg_match('#^/(?:admin|scripts|sql|docs|patches|tools|sae)/|/\.|\.\.#', $site_path) === 1 ||
    preg_match('#^/include/.*\.php$#', $site_path) === 1 ||
    !is_file($site_root . $site_path)
) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('개발용 사이트에서 제공하지 않는 주소입니다.');
}

return false;
