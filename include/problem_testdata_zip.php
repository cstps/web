<?php

// 채점데이터 ZIP 처리 전용 함수.
// 운영 문제 디렉터리에 직접 압축을 해제하지 않는다.

function oj_testdata_zip_stage(
    $archive_path,
    $staging_directory,
    $max_entries = 200,
    $max_file_size = 8388608,
    $max_total_size = 67108864
) {
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException(
            'ZIP 처리 기능을 사용할 수 없습니다.'
        );
    }

    if (
        !is_dir($staging_directory) ||
        is_link($staging_directory) ||
        !is_writable($staging_directory)
    ) {
        throw new RuntimeException(
            '임시 저장 디렉터리가 올바르지 않습니다.'
        );
    }

    $zip = new ZipArchive();

    if (
        $zip->open(
            $archive_path,
            ZipArchive::CHECKCONS
        ) !== true
    ) {
        throw new RuntimeException(
            '정상적인 ZIP 파일이 아닙니다.'
        );
    }

    $entries = array();
    $staged_files = array();
    $seen_names = array();

    $declared_total = 0;
    $actual_total = 0;

    try {
        if (
            $zip->numFiles < 1 ||
            $zip->numFiles > $max_entries
        ) {
            throw new RuntimeException(
                'ZIP 내부 파일 수가 허용 범위를 초과합니다.'
            );
        }

        // ====================================================
        // 1. 모든 ZIP 내부 파일 사전 검증
        // ====================================================

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);

            if (
                $entry === false ||
                !isset($entry['name']) ||
                !isset($entry['size']) ||
                !isset($entry['crc'])
            ) {
                throw new RuntimeException(
                    'ZIP 내부 파일 정보를 확인하지 못했습니다.'
                );
            }

            $filename = (string)$entry['name'];

            // 기존 채점데이터 파일명 검증 함수를 사용한다.
            if (!oj_testdata_valid_filename($filename)) {
                throw new RuntimeException(
                    'ZIP 내부에는 올바른 이름의 .in/.out 파일만 허용합니다.'
                );
            }

            $name_key = strtolower($filename);

            if (isset($seen_names[$name_key])) {
                throw new RuntimeException(
                    'ZIP 내부에 중복 파일명이 있습니다: ' .
                    $filename
                );
            }

            $seen_names[$name_key] = true;

            // ZIP 내부 심볼릭 링크 및 특수 파일 차단
            $opsys = 0;
            $attributes = 0;

            if (!$zip->getExternalAttributesIndex(
                $i,
                $opsys,
                $attributes
            )) {
                throw new RuntimeException(
                    'ZIP 내부 파일 속성을 확인하지 못했습니다.'
                );
            }

            if ($opsys === ZipArchive::OPSYS_UNIX) {
                $file_type =
                    ($attributes >> 16) & 0170000;

                if (
                    $file_type !== 0 &&
                    $file_type !== 0100000
                ) {
                    throw new RuntimeException(
                        'ZIP 내부 링크 또는 특수 파일은 허용하지 않습니다.'
                    );
                }
            }

            // 암호화된 ZIP 항목 차단
            if (
                isset($entry['encryption_method']) &&
                (int)$entry['encryption_method'] !== 0
            ) {
                throw new RuntimeException(
                    '암호화된 ZIP 파일은 지원하지 않습니다.'
                );
            }

            $size = (int)$entry['size'];

            if (
                $size < 0 ||
                $size > $max_file_size
            ) {
                throw new RuntimeException(
                    'ZIP 내부 개별 파일 크기 제한 초과: ' .
                    $filename
                );
            }

            $declared_total += $size;

            if ($declared_total > $max_total_size) {
                throw new RuntimeException(
                    'ZIP 압축 해제 후 전체 용량 제한을 초과합니다.'
                );
            }

            $entries[] = array(
                'name' => $filename,
                'size' => $size,
                'crc' => $entry['crc']
            );
        }

        // ====================================================
        // 2. 검증된 파일만 임시 디렉터리에 저장
        // ====================================================

        foreach ($entries as $entry) {
            $filename = $entry['name'];

            $target =
                $staging_directory .
                DIRECTORY_SEPARATOR .
                $filename;

            $input = $zip->getStream($filename);

            if ($input === false) {
                throw new RuntimeException(
                    'ZIP 내부 파일을 읽을 수 없습니다: ' .
                    $filename
                );
            }

            $output = null;

            try {
                // 기존 파일 및 링크를 덮어쓰지 않는다.
                $output = @fopen($target, 'xb');

                if ($output === false) {
                    throw new RuntimeException(
                        '임시 파일을 생성하지 못했습니다: ' .
                        $filename
                    );
                }

                $staged_files[] = array(
                    'name' => $filename,
                    'path' => $target,
                    'size' => $entry['size']
                );

                if (!chmod($target, 0600)) {
                    throw new RuntimeException(
                        '임시 파일 권한 설정 실패'
                    );
                }

                $written = 0;
                $crc = hash_init('crc32b');

                while (!feof($input)) {
                    $chunk = fread($input, 65536);

                    if ($chunk === false) {
                        throw new RuntimeException(
                            'ZIP 압축 해제 중 읽기 실패'
                        );
                    }

                    if ($chunk === '') {
                        if (feof($input)) {
                            break;
                        }

                        throw new RuntimeException(
                            'ZIP 내부 파일 읽기 중단'
                        );
                    }

                    $length = strlen($chunk);

                    // 전체 내용에 대한 NULL 문자 검사
                    if (strpos($chunk, "\0") !== false) {
                        throw new RuntimeException(
                            '텍스트 채점데이터만 허용합니다: ' .
                            $filename
                        );
                    }

                    $written += $length;
                    $actual_total += $length;

                    // 실제 압축 해제 크기도 별도로 검사한다.
                    if (
                        $written > $entry['size'] ||
                        $written > $max_file_size ||
                        $actual_total > $max_total_size
                    ) {
                        throw new RuntimeException(
                            '실제 압축 해제 용량 제한 초과'
                        );
                    }

                    hash_update($crc, $chunk);

                    $offset = 0;

                    while ($offset < $length) {
                        $bytes = fwrite(
                            $output,
                            substr($chunk, $offset)
                        );

                        if (
                            $bytes === false ||
                            $bytes === 0
                        ) {
                            throw new RuntimeException(
                                '임시 채점데이터 저장 실패'
                            );
                        }

                        $offset += $bytes;
                    }
                }

                if ($written !== $entry['size']) {
                    throw new RuntimeException(
                        'ZIP 내부 파일 크기 불일치'
                    );
                }

                $actual_crc = hash_final($crc);

                $expected_crc = sprintf(
                    '%08x',
                    $entry['crc'] & 0xffffffff
                );

                if ($actual_crc !== $expected_crc) {
                    throw new RuntimeException(
                        'ZIP 내부 파일 CRC 검증 실패'
                    );
                }

                if (!fflush($output)) {
                    throw new RuntimeException(
                        '임시 파일 쓰기 완료 실패'
                    );
                }

                $closed = fclose($output);
                $output = null;

                if (!$closed) {
                    throw new RuntimeException(
                        '임시 파일 종료 실패'
                    );
                }

            } finally {
                fclose($input);

                if (is_resource($output)) {
                    fclose($output);
                }
            }
        }

    } catch (Throwable $error) {
        // 오류 발생 시 이번 처리에서 생성한 파일만 제거
        foreach ($staged_files as $item) {
            if (
                file_exists($item['path']) ||
                is_link($item['path'])
            ) {
                if (!@unlink($item['path'])) {
                    error_log(
                        '[problem_testdata_zip] 임시 파일 정리 실패'
                    );
                }
            }
        }

        throw $error;

    } finally {
        $zip->close();
    }

    return $staged_files;
}


// ============================================================
// 채점데이터 업로드 임시 디렉터리 관리
// ============================================================

function oj_testdata_upload_directory($parent)
{
    if (
        !is_dir($parent) ||
        is_link($parent) ||
        !is_writable($parent)
    ) {
        throw new RuntimeException(
            '임시 디렉터리 생성 경로가 올바르지 않습니다.'
        );
    }

    $directory =
        rtrim($parent, DIRECTORY_SEPARATOR) .
        DIRECTORY_SEPARATOR .
        '.oj-upload-' .
        bin2hex(random_bytes(16));

    if (!mkdir($directory, 0700)) {
        throw new RuntimeException(
            '업로드 임시 디렉터리를 생성하지 못했습니다.'
        );
    }

    return $directory;
}


function oj_testdata_upload_cleanup($directory)
{
    if (
        !is_string($directory) ||
        !preg_match(
            '/\A\.oj-upload-[0-9a-f]{32}\z/',
            basename($directory)
        ) ||
        is_link($directory) ||
        !is_dir($directory)
    ) {
        return false;
    }

    $entries = scandir($directory);

    if ($entries === false) {
        return false;
    }

    $ok = true;

    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }

        $target =
            $directory .
            DIRECTORY_SEPARATOR .
            $name;

        // 재귀 삭제하지 않는다.
        if (is_dir($target) && !is_link($target)) {
            $ok = false;
            continue;
        }

        if (!@unlink($target)) {
            $ok = false;
        }
    }

    return $ok && @rmdir($directory);
}


// ============================================================
// 검증된 채점데이터 저장 및 실패 복구
// ============================================================

function oj_testdata_upload_commit(
    $problem_directory,
    $files,
    $overwrite = false
) {
    if (
        !is_dir($problem_directory) ||
        is_link($problem_directory) ||
        realpath($problem_directory) !== $problem_directory ||
        !is_writable($problem_directory)
    ) {
        throw new RuntimeException(
            '문제 데이터 저장 경로가 올바르지 않습니다.'
        );
    }

    if (
        !is_array($files) ||
        count($files) < 1 ||
        count($files) > 200
    ) {
        throw new RuntimeException(
            '채점데이터는 최대 200개까지 저장할 수 있습니다.'
        );
    }

    if (!is_bool($overwrite)) {
        throw new RuntimeException(
            '덮어쓰기 설정이 올바르지 않습니다.'
        );
    }

    $max_file_size = 8 * 1024 * 1024;
    $max_total_size = 64 * 1024 * 1024;

    $total_size = 0;
    $seen = array();
    $planned = array();
    $installed = array();

    $work_directory = null;
    $recovery_failed = false;

    try {
        // ----------------------------------------------------
        // 1. 전체 파일 및 저장 대상 사전 검증
        // ----------------------------------------------------

        foreach ($files as $item) {
            if (
                !isset($item['name'], $item['path'], $item['size']) ||
                !oj_testdata_valid_filename($item['name']) ||
                !is_string($item['path']) ||
                !is_int($item['size'])
            ) {
                throw new RuntimeException(
                    '채점데이터 파일 정보가 올바르지 않습니다.'
                );
            }

            $name = $item['name'];
            $key = strtolower($name);
            $source = $item['path'];
            $size = $item['size'];

            if (isset($seen[$key])) {
                throw new RuntimeException(
                    '중복 채점데이터 파일명: ' . $name
                );
            }

            $seen[$key] = true;

            clearstatcache(true, $source);

            if (
                is_link($source) ||
                !is_file($source) ||
                !is_readable($source) ||
                $size < 0 ||
                $size > $max_file_size ||
                filesize($source) !== $size
            ) {
                throw new RuntimeException(
                    '채점데이터 원본 파일 검사 실패: ' . $name
                );
            }

            $total_size += $size;

            if ($total_size > $max_total_size) {
                throw new RuntimeException(
                    '전체 채점데이터 용량이 64MB를 초과합니다.'
                );
            }

            $target =
                $problem_directory .
                DIRECTORY_SEPARATOR .
                $name;

            clearstatcache(true, $target);

            $old_stat = null;

            if (is_link($target)) {
                throw new RuntimeException(
                    '심볼릭 링크는 덮어쓸 수 없습니다: ' . $name
                );
            }

            if (file_exists($target)) {
                if (!is_file($target)) {
                    throw new RuntimeException(
                        '일반 파일이 아닌 대상은 변경할 수 없습니다: ' .
                        $name
                    );
                }

                if (!$overwrite) {
                    throw new RuntimeException(
                        '같은 이름의 파일이 이미 있습니다: ' .
                        $name
                    );
                }

                $old_stat = lstat($target);

                if ($old_stat === false) {
                    throw new RuntimeException(
                        '기존 파일 정보를 확인할 수 없습니다: ' .
                        $name
                    );
                }
            }

            $planned[] = array(
                'name' => $name,
                'source' => $source,
                'size' => $size,
                'target' => $target,
                'old_stat' => $old_stat
            );
        }

        // ----------------------------------------------------
        // 2. 동일 파일시스템에 저장 준비
        // ----------------------------------------------------

        $work_directory =
            oj_testdata_upload_directory($problem_directory);

        foreach ($planned as $index => $item) {
            $new_file =
                $work_directory . '/new-' . $index;

            $content = file_get_contents(
                $item['source'],
                false,
                null,
                0,
                $max_file_size + 1
            );

            if (
                $content === false ||
                strlen($content) !== $item['size'] ||
                strpos($content, "\0") !== false
            ) {
                throw new RuntimeException(
                    '채점데이터 내용 확인 실패: ' .
                    $item['name']
                );
            }

            $written = file_put_contents(
                $new_file,
                $content,
                LOCK_EX
            );

            unset($content);

            if (
                $written !== $item['size'] ||
                !chmod($new_file, 0644)
            ) {
                throw new RuntimeException(
                    '채점데이터 저장 준비 실패: ' .
                    $item['name']
                );
            }

            $planned[$index]['new_file'] = $new_file;

            // 기존 파일 복구용 하드링크 생성
            if ($item['old_stat'] !== null) {
                $backup_file =
                    $work_directory . '/old-' . $index;

                clearstatcache(true, $item['target']);

                $current = @lstat($item['target']);

                if (
                    $current === false ||
                    is_link($item['target']) ||
                    $current['dev'] !== $item['old_stat']['dev'] ||
                    $current['ino'] !== $item['old_stat']['ino'] ||
                    !@link($item['target'], $backup_file)
                ) {
                    throw new RuntimeException(
                        '기존 파일 백업 실패: ' .
                        $item['name']
                    );
                }

                $backup_stat = lstat($backup_file);

                if (
                    $backup_stat === false ||
                    is_link($backup_file) ||
                    $backup_stat['dev'] !== $item['old_stat']['dev'] ||
                    $backup_stat['ino'] !== $item['old_stat']['ino']
                ) {
                    throw new RuntimeException(
                        '기존 파일 백업 검증 실패: ' .
                        $item['name']
                    );
                }

                $planned[$index]['backup_file'] = $backup_file;
            }
        }

        // ----------------------------------------------------
        // 3. 준비된 파일 등록
        // ----------------------------------------------------

        foreach ($planned as $index => $item) {
            $target = $item['target'];

            clearstatcache(true, $target);

            $new_stat = lstat($item['new_file']);

            if ($new_stat === false) {
                throw new RuntimeException(
                    '신규 파일 정보 확인 실패'
                );
            }

            if ($item['old_stat'] === null) {
                // 새 파일은 기존 대상을 덮어쓰지 않는다.
                if (!@link($item['new_file'], $target)) {
                    throw new RuntimeException(
                        '신규 채점데이터 등록 실패: ' .
                        $item['name']
                    );
                }

            } else {
                $current = @lstat($target);

                if (
                    $current === false ||
                    is_link($target) ||
                    $current['dev'] !== $item['old_stat']['dev'] ||
                    $current['ino'] !== $item['old_stat']['ino']
                ) {
                    throw new RuntimeException(
                        '저장 도중 기존 파일이 변경되었습니다: ' .
                        $item['name']
                    );
                }

                if (!@rename($item['new_file'], $target)) {
                    throw new RuntimeException(
                        '채점데이터 교체 실패: ' .
                        $item['name']
                    );
                }
            }

            $installed[] = array(
                'index' => $index,
                'stat' => $new_stat
            );
        }

    } catch (Throwable $error) {
        // ----------------------------------------------------
        // 4. 등록된 파일을 역순으로 복구
        // ----------------------------------------------------

        foreach (array_reverse($installed) as $record) {
            $item = $planned[$record['index']];
            $target = $item['target'];

            clearstatcache(true, $target);

            $current = @lstat($target);

            if (
                $current === false ||
                is_link($target) ||
                $current['dev'] !== $record['stat']['dev'] ||
                $current['ino'] !== $record['stat']['ino']
            ) {
                // 다른 작업이 변경한 파일은 임의 삭제하지 않는다.
                $recovery_failed = true;
                continue;
            }

            if ($item['old_stat'] === null) {
                if (!@unlink($target)) {
                    $recovery_failed = true;
                }

            } else {
                if (!@rename($item['backup_file'], $target)) {
                    $recovery_failed = true;
                }
            }
        }

        if ($recovery_failed) {
            error_log(
                '[problem_testdata_upload] 복구 실패, 백업 보존: ' .
                $work_directory
            );

            throw new RuntimeException(
                '채점데이터 복구에 실패했습니다. 관리자 확인이 필요합니다.',
                0,
                $error
            );
        }

        throw $error;

    } finally {
        if (
            $work_directory !== null &&
            !$recovery_failed &&
            !oj_testdata_upload_cleanup($work_directory)
        ) {
            error_log(
                '[problem_testdata_upload] 임시 파일 정리 실패: ' .
                $work_directory
            );
        }
    }

    return count($installed);
}
