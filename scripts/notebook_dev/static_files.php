<?php

/**
 * 개발 서버 공용: Notebook이 쓰는 공개 정적 파일을 알맞은 형식과 헤더로 보낸다.
 * 보냈으면 true, 해당하지 않는 주소이면 false.
 */
function notebook_dev_send_static($root, $path)
{
    $types = array(
        'js' => 'application/javascript', 'mjs' => 'application/javascript',
        'wasm' => 'application/wasm', 'json' => 'application/json',
        'zip' => 'application/zip', 'whl' => 'application/octet-stream',
        'ttf' => 'font/ttf', 'css' => 'text/css; charset=utf-8'
    );

    if (
        !is_string($path) ||
        preg_match(
            '#^/template/syzoj/(?:css/notebook\.css|js/(?:notebook-[a-z-]+\.js|' .
            'vendor/notebook-editor/notebook-editor\.min\.js|' .
            'vendor/pyodide-(?:notebook-)?314\.0\.7/(?:(?:packages|fonts)/)?[A-Za-z0-9_][A-Za-z0-9_.-]*))$#D',
            $path
        ) !== 1 ||
        !is_file($root . $path)
    ) {
        return false;
    }

    header('Content-Type: ' . ($types[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($root . $path));
    header('Access-Control-Allow-Origin: *');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . (strpos($path, '/vendor/') !== false ? 'public, max-age=86400' : 'no-store'));
    readfile($root . $path);
    return true;
}
