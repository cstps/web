<?php

/**
 * Notebook 개발 전용 서버. 운영 Nginx, PHP-FPM, DB를 사용하지 않는다.
 *
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8127 -t . scripts/notebook_dev/router.php
 *
 * 휴대기기 시험용 HTTPS 주소를 Nginx로 연결할 때는 실행 전에 지정한다.
 *   NOTEBOOK_DEV_ORIGIN=https://주소:포트
 *
 * 아래에 적은 파일만 제공하고 나머지는 모두 404로 응답한다.
 */

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$dev_host = strtolower($_SERVER['HTTP_HOST'] ?? '');

if (
    preg_match('/^localhost:[0-9]{2,5}$/D', $dev_host) !== 1 &&
    ($dev_host === '' || 'https://' . $dev_host !== (string)getenv('NOTEBOOK_DEV_ORIGIN'))
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('http://localhost:포트 주소로 접속해 주세요.');
}

$dev_root = dirname(__DIR__, 2);
$dev_path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

$dev_pages = array('/' => 'test_page.php', '/notebook' => 'notebook_page.php');

if (isset($dev_pages[$dev_path])) {
    // Notebook 화면에 적용할 응답 헤더. 변수를 유지하는 실행 중지에 필요하다.
    // ?plain=1 을 붙이면 헤더 없이 열어 재시작 방식의 중지를 시험할 수 있다.
    if (!isset($_GET['plain'])) {
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Embedder-Policy: require-corp');
    }
    header('Cache-Control: no-store');
    require __DIR__ . '/' . $dev_pages[$dev_path];
    exit;
}

if ($dev_path === '/notebook_run_frame.php') {
    require $dev_root . '/notebook_run_frame.php';
    exit;
}

$dev_types = array(
    'js' => 'application/javascript', 'mjs' => 'application/javascript',
    'wasm' => 'application/wasm', 'json' => 'application/json',
    'zip' => 'application/zip', 'whl' => 'application/octet-stream',
    'ttf' => 'font/ttf', 'css' => 'text/css; charset=utf-8'
);

if (
    is_string($dev_path) &&
    preg_match(
        '#^/template/syzoj/(?:css/notebook\.css|js/(?:notebook-[a-z-]+\.js|' .
        'vendor/notebook-editor/notebook-editor\.min\.js|' .
        'vendor/pyodide-(?:notebook-)?314\.0\.7/(?:(?:packages|fonts)/)?[A-Za-z0-9_][A-Za-z0-9_.-]*))$#D',
        $dev_path
    ) === 1 &&
    is_file($dev_root . $dev_path)
) {
    $dev_extension = pathinfo($dev_path, PATHINFO_EXTENSION);
    header('Content-Type: ' . ($dev_types[$dev_extension] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($dev_root . $dev_path));
    header('Access-Control-Allow-Origin: *');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . (
        strpos($dev_path, '/vendor/') !== false ? 'public, max-age=86400' : 'no-store'
    ));
    readfile($dev_root . $dev_path);
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo '개발 서버에서 제공하지 않는 주소입니다.';
