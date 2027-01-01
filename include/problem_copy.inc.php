<?php

/**
 * 코딩 문제를 내 문제로 복사한다. 권한은 호출하는 쪽에서 확인한다.
 *
 * 내용, 채점 조건, 언어별 코드 템플릿, 테스트 데이터를 복사한다.
 * 제출 기록과 통계는 복사하지 않고, 새 문제는 비공개이고 공유하지 않는 상태로 시작한다.
 *
 * 문제 테이블이 트랜잭션을 지원하지 않는 서버도 있으므로 실패하면 만든 것을 직접 지운다.
 */

// 테이블에 실제로 있는 열 가운데 그대로 옮길 열. 이름은 DB에서 읽은 것만 쓴다.
function problem_copy_columns(PDO $db, $table, array $skip)
{
    $columns = array();

    foreach ($db->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        if (!in_array($column['Field'], $skip, true) && preg_match('/^[A-Za-z0-9_]+$/D', $column['Field']) === 1) {
            $columns[] = '`' . $column['Field'] . '`';
        }
    }

    return implode(', ', $columns);
}

function problem_copy_run(PDO $db, $sql, array $values)
{
    $stmt = $db->prepare($sql);
    if (!$stmt || !$stmt->execute($values)) {
        throw new RuntimeException('문제를 복사하는 쿼리 실패');
    }
    return $stmt;
}

// 복사할 테스트 데이터 파일. 폴더와 링크, 숨김 파일은 복사하지 않는다.
function problem_copy_files($folder)
{
    $files = array();

    if (!is_dir($folder)) {
        return $files;
    }
    $names = scandir($folder);
    if ($names === false) {
        throw new RuntimeException('테스트 데이터 폴더를 읽지 못함');
    }
    foreach ($names as $name) {
        $path = $folder . '/' . $name;
        if ($name[0] !== '.' && is_file($path) && !is_link($path)) {
            $files[$name] = filesize($path);
        }
    }

    return $files;
}

// 새 문제 번호와 복사한 파일 수를 돌려준다.
function problem_copy(PDO $db, $from, $user, $data_dir)
{
    $source = $data_dir . '/' . $from;
    $files = problem_copy_files($source);
    $free = disk_free_space($data_dir);

    // 여유 공간을 200MB 넘게 남긴다.
    if ($free !== false && array_sum($files) + 209715200 > $free) {
        throw new InvalidArgumentException('서버의 남은 공간이 부족해 복사하지 않았습니다.');
    }

    $columns = problem_copy_columns($db, 'problem', array(
        'problem_id', 'title', 'creator', 'in_date', 'defunct', 'accepted', 'submit', 'solved',
        'allow_reuse', 'is_archived', 'archived_at', 'archived_by', 'copied_from'
    ));
    $stmt = problem_copy_run($db,
        "INSERT INTO problem (title, creator, in_date, defunct, allow_reuse, copied_from, $columns)
         SELECT CONCAT(LEFT(title, 190), ' (복사)'), ?, NOW(), 'Y', 0, problem_id, $columns
         FROM problem WHERE problem_id = ? AND is_archived = 0", array($user, $from));
    $to = intval($db->lastInsertId());
    if ($stmt->rowCount() !== 1 || $to <= 0) {
        throw new InvalidArgumentException('복사할 문제를 찾을 수 없습니다.');
    }

    $target = $data_dir . '/' . $to;
    $made = false;
    $copied = array();

    try {
        $columns = problem_copy_columns($db, 'problem_template', array('id', 'problem_id', 'updated_at'));
        problem_copy_run($db, "INSERT INTO problem_template (problem_id, $columns) SELECT ?, $columns
            FROM problem_template WHERE problem_id = ?", array($to, $from));

        // 예전에 지운 문제의 폴더가 남아 있으면 섞이지 않게 멈춘다.
        if (file_exists($target) || !mkdir($target)) {
            throw new RuntimeException('테스트 데이터 폴더를 만들지 못함: ' . $to);
        }
        $made = true;
        foreach ($files as $name => $size) {
            $copied[] = $name;
            if (!copy($source . '/' . $name, $target . '/' . $name) || filesize($target . '/' . $name) !== $size) {
                throw new RuntimeException('테스트 데이터 복사 실패: ' . $from . '/' . $name);
            }
            // 특별 채점 프로그램의 실행 권한을 유지한다.
            $mode = fileperms($source . '/' . $name);
            if ($mode !== false && ($mode & 0111) !== 0) {
                chmod($target . '/' . $name, $mode & 0777);
            }
        }

        problem_copy_run($db, "INSERT INTO privilege (user_id, rightstr, defunct) VALUES (?, ?, 'N')", array($user, 'p' . $to));
    } catch (Throwable $e) {
        foreach ($copied as $name) {
            @unlink($target . '/' . $name);
        }
        if ($made) {
            @rmdir($target);
        }
        problem_copy_run($db, 'DELETE FROM problem_template WHERE problem_id = ?', array($to));
        problem_copy_run($db, 'DELETE FROM privilege WHERE rightstr = ?', array('p' . $to));
        problem_copy_run($db, 'DELETE FROM problem WHERE problem_id = ?', array($to));
        throw $e;
    }

    return array('problem_id' => $to, 'files' => count($files));
}
