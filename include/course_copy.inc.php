<?php

/**
 * 학습 활동과 자료 파일 복사. 수업 복사(course_copy.php)와 문제은행이 함께 쓴다.
 * 호출하는 쪽에서 트랜잭션을 시작하고, 실패하면 $created의 파일을 지운다.
 */

require_once(__DIR__ . '/course_contest_activity.inc.php');
require_once(__DIR__ . '/course_notebook.inc.php');

function course_copy_rows(PDO $db, $sql, array $values = array())
{
    $statement = course_contest_activity_query($db, $sql, $values);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    $statement->closeCursor();
    return $rows;
}

function course_copy_run(PDO $db, $sql, array $values)
{
    course_contest_activity_query($db, $sql, $values)->closeCursor();
    return intval($db->lastInsertId());
}

// 등록 파일을 새 이름으로 복제한다. 두 수업이 같은 파일을 함께 쓰면 한쪽에서 지울 때 다른 쪽도 사라진다.
function course_copy_file(array $file, array &$created)
{
    $storage = course_notebook_storage_dir();
    $source = $storage . '/' . $file['stored_name'];

    if (
        preg_match('/^[a-f0-9]{64}$/D', (string)$file['stored_name']) !== 1 || !is_file($source) || is_link($source) ||
        !hash_equals((string)$file['file_sha256'], (string)hash_file('sha256', $source))
    ) {
        throw new UnexpectedValueException('원본 자료 파일을 확인할 수 없어 복사를 멈췄습니다: ' . $file['original_name']);
    }

    $name = bin2hex(random_bytes(32));
    $created[] = $storage . '/' . $name;
    if (!copy($source, $storage . '/' . $name) || !chmod($storage . '/' . $name, 0600)) {
        throw new RuntimeException('자료 파일 복제 실패');
    }
    return $name;
}

function course_copy_activity(PDO $db, array $activity, $course_id, $lesson_id, $user)
{
    $id = course_copy_run($db,
        'INSERT INTO course_activity (course_id, lesson_id, activity_type, title, description, sort_order, visible, status, created_by)
         VALUES (?, ?, ?, ?, ?, ?, 0, 1, ?)',
        array($course_id, $lesson_id, $activity['activity_type'], $activity['title'], $activity['description'],
            $activity['sort_order'], $user));
    if ($id <= 0) {
        throw new RuntimeException('새 활동 번호 확인 실패');
    }
    return $id;
}

function course_copy_files(PDO $db, $table, $from, $to, array &$created)
{
    $order = $table === 'course_material_file';
    foreach (course_copy_rows($db, 'SELECT * FROM ' . $table . ' WHERE activity_id = ? ORDER BY file_id', array($from)) as $file) {
        $values = array($to, $file['original_name'], course_copy_file($file, $created), $file['mime_type'],
            $file['file_size'], $file['file_sha256']);
        if ($order) {
            $values[] = $file['sort_order'];
        }
        course_copy_run($db,
            'INSERT INTO ' . $table . ' (activity_id, original_name, stored_name, mime_type, file_size, file_sha256' .
            ($order ? ', sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)' : ') VALUES (?, ?, ?, ?, ?, ?)'), $values);
    }
}
