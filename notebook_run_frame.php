<?php

/**
 * Notebook Python 분리 실행 프레임.
 *
 * 공개 정적 파일을 불러오는 빈 화면만 제공한다. DB와 로그인 세션을 사용하지 않으며
 * 학생 코드나 수업 정보도 담지 않는다. 권한 검사는 이 프레임을 여는 Notebook 화면이 맡는다.
 */

// 허용한 주소로 들어온 요청에만 실행 화면을 제공한다.
$notebook_allowed_origins = array(
    'https://1024.kr',
    'https://www.1024.kr'
);

$notebook_https = isset($_SERVER['HTTPS']) &&
    $_SERVER['HTTPS'] !== '' &&
    strtolower((string)$_SERVER['HTTPS']) !== 'off';
$notebook_origin = ($notebook_https ? 'https://' : 'http://') .
    strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));

$notebook_origin_allowed =
    in_array($notebook_origin, $notebook_allowed_origins, true);

// PHP 내장 개발 서버에서만 localhost와 휴대기기 시험 주소를 추가로 허용한다.
if (PHP_SAPI === 'cli-server') {
    $notebook_dev_origin = (string)getenv('NOTEBOOK_DEV_ORIGIN');

    if (
        preg_match('#^https://[a-z0-9.-]+(?::[0-9]{2,5})?$#D', $notebook_dev_origin) === 1 &&
        'http://' . substr($notebook_dev_origin, 8) === $notebook_origin
    ) {
        // HTTPS는 앞단의 Nginx가 처리하므로 내장 서버에는 http로 들어온다.
        $notebook_origin = $notebook_dev_origin;
        $notebook_origin_allowed = true;
    } elseif (preg_match('#^http://localhost:[0-9]{2,5}$#D', $notebook_origin) === 1) {
        $notebook_origin_allowed = true;
    }
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$notebook_method = $_SERVER['REQUEST_METHOD'] ?? '';
$notebook_channel = $_GET['channel'] ?? null;
$notebook_error = null;

if ($notebook_method !== 'GET' && $notebook_method !== 'HEAD') {
    header('Allow: GET, HEAD');
    $notebook_error = array(405, 'GET 요청만 허용됩니다.');
} elseif (!$notebook_origin_allowed) {
    $notebook_error = array(403, '허용되지 않은 주소입니다.');
} elseif (
    !is_string($notebook_channel) ||
    preg_match('/^[a-f0-9]{64}$/D', $notebook_channel) !== 1
) {
    $notebook_error = array(400, '실행 식별자가 올바르지 않습니다.');
}

if ($notebook_error !== null) {
    http_response_code($notebook_error[0]);
    header('Content-Type: text/plain; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    exit($notebook_error[1]);
}

$notebook_js = $notebook_origin . '/template/syzoj/js/';
$notebook_core = $notebook_js . 'vendor/pyodide-314.0.7/';
$notebook_packages = $notebook_js . 'vendor/pyodide-notebook-314.0.7/';

header('Content-Type: text/html; charset=utf-8');
header(
    "Content-Security-Policy: sandbox allow-scripts; " .
    "default-src 'none'; " .
    "script-src 'wasm-unsafe-eval' " .
    $notebook_js . "notebook-run-frame.js " . $notebook_core . "; " .
    "worker-src data:; " .
    "connect-src " . $notebook_core . " " . $notebook_packages . "; " .
    "frame-src 'none'; object-src 'none'; base-uri 'none'; " .
    "form-action 'none'; frame-ancestors " . $notebook_origin
);

// 여는 화면도 COOP/COEP를 보내면 변수를 유지한 채 실행을 중지할 수 있다.
header('Cross-Origin-Embedder-Policy: require-corp');
header('Cross-Origin-Resource-Policy: same-origin');
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <title>Notebook Python 분리 실행</title>
</head>
<body>
<script
    crossorigin="anonymous"
    data-origin="<?php echo htmlspecialchars($notebook_origin, ENT_QUOTES, 'UTF-8'); ?>"
    src="<?php echo htmlspecialchars($notebook_js, ENT_QUOTES, 'UTF-8'); ?>notebook-run-frame.js?v=1"></script>
</body>
</html>
