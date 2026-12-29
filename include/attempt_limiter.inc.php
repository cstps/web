<?php

// ============================================================
// 비밀번호를 반복해서 틀린 요청을 잠시 막는다.
//
// DB를 바꾸지 않도록 서버 임시 폴더에 실패 시각만 저장한다.
// 저장할 수 없는 환경에서는 막지 않고 통과시켜 로그인 장애를 피한다.
// ============================================================

function oj_attempt_file($scope, $key)
{
    $directory = sys_get_temp_dir() . '/oj_attempts';

    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        return null;
    }

    // 오래된 기록은 가끔 정리한다.
    if (mt_rand(1, 200) === 1) {
        foreach ((array)glob($directory . '/*.json') as $old_file) {
            if (@filemtime($old_file) < time() - 86400) {
                @unlink($old_file);
            }
        }
    }

    return $directory . '/' . hash('sha256', $scope . "\0" . $key) . '.json';
}

function oj_attempt_update($scope, $key, $window, $add)
{
    $file = oj_attempt_file($scope, $key);

    if ($file === null || (!$add && !is_file($file))) {
        return array();
    }

    $handle = @fopen($file, 'c+');

    if ($handle === false) {
        return array();
    }

    flock($handle, LOCK_EX);

    $times = json_decode((string)stream_get_contents($handle), true);
    $limit = time() - $window;
    $recent = array();

    foreach (is_array($times) ? $times : array() as $time) {
        if (is_int($time) && $time > $limit) {
            $recent[] = $time;
        }
    }

    if ($add) {
        $recent[] = time();
        $recent = array_slice($recent, -100);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($recent));
        fflush($handle);
    }

    flock($handle, LOCK_UN);
    fclose($handle);

    return $recent;
}

// 다시 시도할 수 있을 때까지 남은 초. 0이면 막지 않는다.
function oj_attempt_wait($scope, $key, $max, $window)
{
    $recent = oj_attempt_update($scope, $key, $window, false);
    $count = count($recent);

    if ($count < $max) {
        return 0;
    }

    return max(1, $recent[$count - $max] + $window - time());
}

function oj_attempt_failed($scope, $key, $window)
{
    oj_attempt_update($scope, $key, $window, true);
}

function oj_attempt_clear($scope, $key)
{
    $file = oj_attempt_file($scope, $key);

    if ($file !== null && is_file($file)) {
        @unlink($file);
    }
}
