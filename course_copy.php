<?php

/**
 * 수업 전체 복사. 차시와 학습 활동을 반별 수업으로 한 번에 여러 개 만든다.
 *
 * 복사하지 않는 것: 학생, 제출물, 점수, 수행모드 기록, 담당 교사(복사한 사람이 책임교사가 된다).
 * 새 차시와 활동은 모두 비공개로 만든다. 한 곳이라도 실패하면 전체를 취소한다. PHP 7.4 호환.
 */

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_contest_activity.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/csrf_check.php');

const COURSE_COPY_MAX = 10;

$view_title = '수업 복사';
header('Cache-Control: no-store, private');

function course_copy_error($message, $status)
{
    global $OJ_TEMPLATE, $view_errors;
    http_response_code($status);
    $view_errors = '<h2>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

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

// 온라인 채점 활동은 제출이 반끼리 섞이지 않게 새 대회로 복사한다. 권한 기준은 기존 ‘대회 복사’와 같다.
function course_copy_contest(PDO $db, array $activity, $course_id, $lesson_id, $user, $admin, array &$contests)
{
    $source = course_copy_rows($db,
        'SELECT l.contest_id, l.lesson_no, l.sort_order, c.title, c.start_time, c.end_time, c.codevisible, c.langmask,
                c.user_id, c.allow_copy
         FROM course_activity_contest m
         JOIN course_contest l ON l.id = m.course_contest_id
         JOIN contest c ON c.contest_id = l.contest_id
         WHERE m.activity_id = ? AND l.status = 1', array($activity['activity_id']));
    if (!$source) {
        return '연결된 대회를 찾을 수 없음';
    }
    $source = $source[0];
    if (!$admin && trim($source['user_id']) !== $user && intval($source['allow_copy']) !== 1) {
        return '대회 복사 권한 없음';
    }

    $problems = course_copy_rows($db,
        "SELECT cp.problem_id, cp.num, cp.score, p.defunct, p.allow_reuse,
                EXISTS (SELECT 1 FROM privilege r WHERE r.user_id = ? AND r.rightstr = CONCAT('p', cp.problem_id)
                        AND r.defunct = 'N') AS owned
         FROM contest_problem cp LEFT JOIN problem p ON p.problem_id = cp.problem_id
         WHERE cp.contest_id = ? ORDER BY cp.num", array($user, $source['contest_id']));
    if (!$problems) {
        return '대회에 문제가 없음';
    }
    foreach ($problems as $problem) {
        if ($problem['defunct'] === null || (!$admin && intval($problem['owned']) !== 1 &&
            (strtoupper(trim($problem['defunct'])) !== 'N' || intval($problem['allow_reuse']) !== 1))) {
            return '다시 쓸 수 없는 문제가 있음 (' . intval($problem['problem_id']) . '번)';
        }
    }

    $contest_id = course_copy_run($db,
        'INSERT INTO contest (title, start_time, end_time, codevisible, private, langmask,
         description, password, user_id, exam_mode) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, 0)',
        array($source['title'], $source['start_time'], $source['end_time'], intval($source['codevisible']),
            intval($source['langmask']), '', '', $user));
    if ($contest_id <= 0) {
        throw new RuntimeException('새 대회 번호 확인 실패');
    }
    foreach ($problems as $problem) {
        course_copy_run($db, 'INSERT INTO contest_problem (contest_id, problem_id, num, score) VALUES (?, ?, ?, ?)',
            array($contest_id, $problem['problem_id'], $problem['num'], $problem['score'] === null ? 100 : $problem['score']));
    }
    course_copy_run($db, 'INSERT INTO privilege (user_id, rightstr) VALUES (?, ?)', array($user, 'm' . $contest_id));
    $link_id = course_copy_run($db,
        "INSERT INTO course_contest (course_id, lesson_id, contest_id, source_contest_id, link_type, lesson_no,
         sort_order, visible, status, created_by) VALUES (?, ?, ?, ?, 'created', ?, ?, 0, 1, ?)",
        array($course_id, $lesson_id, $contest_id, $source['contest_id'], $source['lesson_no'], $source['sort_order'], $user));
    $activity_id = course_copy_activity($db, $activity, $course_id, $lesson_id, $user);
    course_copy_run($db, 'INSERT INTO course_activity_contest (activity_id, course_contest_id) VALUES (?, ?)',
        array($activity_id, $link_id));
    $contests[] = $contest_id;
    return null;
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

// 평가 설정만 복사한다. 시작 시각과 끝나는 시각은 비워 두므로 아직 시작하지 않은 평가가 된다.
function course_copy_exam(PDO $db, $from, $to, $user)
{
    course_copy_run($db, 'INSERT INTO course_notebook_exam (activity_id, minutes, only_open, lock_others, record_leave, answer_key, updated_by)
        SELECT ?, minutes, only_open, lock_others, record_leave, answer_key, ? FROM course_notebook_exam WHERE activity_id = ?', array($to, $user, $from));
}

function course_copy_simulation(PDO $db, $from, $to, $user)
{
    course_copy_run($db,
        'INSERT INTO course_simulation (activity_id, simulation_mode, starter_code, canvas_width, canvas_height, allow_edit,
             allow_submit, grading_config, source_language, execution_engine, execution_version)
         SELECT ?, simulation_mode, starter_code, canvas_width, canvas_height, allow_edit,
             allow_submit, grading_config, source_language, execution_engine, execution_version
         FROM course_simulation WHERE activity_id = ?', array($to, $from));

    // 마지막 정답 버전만 옮기고, 목표 그림은 새 정답 번호로 다시 만들게 한다. (문제 은행 가져오기와 같은 방식)
    $reference = course_copy_rows($db,
        'SELECT reference_id, source_code FROM course_simulation_reference WHERE activity_id = ? ORDER BY reference_no DESC LIMIT 1',
        array($from));
    if ($reference) {
        $reference_id = course_copy_run($db,
            'INSERT INTO course_simulation_reference (activity_id, reference_no, source_code, canvas_width, canvas_height, p5_version,
                 source_language, execution_engine, execution_version, render_config, grading_config, max_score, created_by)
             SELECT ?, 1, source_code, canvas_width, canvas_height, p5_version,
                 source_language, execution_engine, execution_version, render_config, grading_config, max_score, ?
             FROM course_simulation_reference WHERE reference_id = ?', array($to, $user, $reference[0]['reference_id']));
        course_copy_run($db,
            "INSERT INTO course_simulation_reference_image (reference_id, source_sha256, image_status) VALUES (?, ?, 'pending')",
            array($reference_id, hash('sha256', $reference[0]['source_code'])));
    }
    course_copy_run($db,
        'INSERT INTO course_simulation_problem_import (activity_id, version_id, imported_by)
         SELECT ?, version_id, ? FROM course_simulation_problem_import WHERE activity_id = ?', array($to, $user, $from));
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

// 수업 하나를 만든다. 옮기지 못한 활동은 이유와 함께 돌려준다.
function course_copy_create(PDO $db, array $course, array $lessons, array $activities, $name, $year, $semester, $user, $admin,
    array &$created, array &$contests)
{
    $course_id = course_copy_run($db,
        'INSERT INTO course (course_name, school, school_year, semester, description, status, block_code_clipboard, created_by)
         VALUES (?, ?, ?, ?, ?, 1, ?, ?)',
        array($name, $course['school'], $year, $semester, $course['description'], $course['block_code_clipboard'], $user));
    if ($course_id <= 0) {
        throw new RuntimeException('새 수업 번호 확인 실패');
    }
    course_copy_run($db, "INSERT INTO course_teacher (course_id, user_id, role, status) VALUES (?, ?, 'owner', 1)",
        array($course_id, $user));

    $lesson_ids = array();
    foreach ($lessons as $lesson) {
        $lesson_ids[$lesson['lesson_id']] = course_copy_run($db,
            'INSERT INTO course_lesson (course_id, lesson_no, title, description, start_time, end_time, sort_order, visible, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, 1, ?)',
            array($course_id, $lesson['lesson_no'], $lesson['title'], $lesson['description'], $lesson['start_time'],
                $lesson['end_time'], $lesson['sort_order'], $user));
    }

    $count = 0;
    $skipped = array();
    foreach ($activities as $activity) {
        $from = intval($activity['activity_id']);
        $lesson_id = $lesson_ids[$activity['lesson_id']];
        $type = $activity['activity_type'];

        if ($type === 'contest') {
            $reason = course_copy_contest($db, $activity, $course_id, $lesson_id, $user, $admin, $contests);
            if ($reason !== null) {
                $skipped[] = $activity['title'] . ': ' . $reason;
                continue;
            }
        } elseif (in_array($type, array('material', 'assignment', 'simulation', 'notebook', 'codap'), true)) {
            $to = course_copy_activity($db, $activity, $course_id, $lesson_id, $user);
            if ($type === 'material') {
                course_copy_run($db, 'INSERT INTO course_material (activity_id, content_html)
                    SELECT ?, content_html FROM course_material WHERE activity_id = ?', array($to, $from));
                course_copy_files($db, 'course_material_file', $from, $to, $created);
            } elseif ($type === 'assignment') {
                // 마감일은 반마다 다르므로 비운다.
                course_copy_run($db, 'INSERT INTO course_assignment (activity_id, content_html, allow_late, allow_resubmit)
                    SELECT ?, content_html, allow_late, allow_resubmit FROM course_assignment WHERE activity_id = ?', array($to, $from));
            } elseif ($type === 'simulation') {
                course_copy_simulation($db, $from, $to, $user);
                course_copy_exam($db, $from, $to, $user);
            } elseif ($type === 'codap') {
                course_copy_run($db, 'INSERT INTO course_codap (activity_id, questions_json, allow_submit, max_score, updated_by)
                    SELECT ?, questions_json, allow_submit, max_score, ? FROM course_codap WHERE activity_id = ?', array($to, $user, $from));
                course_copy_files($db, 'course_codap_file', $from, $to, $created);
            } else {
                course_copy_run($db, 'INSERT INTO course_notebook (activity_id, content_json, allow_submit, updated_by)
                    SELECT ?, content_json, allow_submit, updated_by FROM course_notebook WHERE activity_id = ?', array($to, $from));
                course_copy_run($db, 'INSERT INTO course_notebook_grading (activity_id, max_score, is_released, updated_by)
                    SELECT ?, max_score, 0, ? FROM course_notebook_grading WHERE activity_id = ?', array($to, $user, $from));
                course_copy_exam($db, $from, $to, $user);
                course_copy_run($db, 'INSERT INTO course_notebook_keep (activity_id, updated_by)
                    SELECT ?, ? FROM course_notebook_keep WHERE activity_id = ?', array($to, $user, $from));
                course_copy_files($db, 'course_notebook_file', $from, $to, $created);
            }
        } else {
            $skipped[] = $activity['title'] . ': 복사를 지원하지 않는 활동';
            continue;
        }
        $count += 1;
    }

    return array('id' => $course_id, 'name' => $name, 'lessons' => count($lessons), 'activities' => $count, 'skipped' => $skipped);
}

// ----- 요청 확인 -----

$user_id = isset($_SESSION[$OJ_NAME . '_user_id']) ? (string)$_SESSION[$OJ_NAME . '_user_id'] : '';
$is_post = $_SERVER['REQUEST_METHOD'] === 'POST';
$course_id = course_notebook_id($is_post ? ($_POST['course_id'] ?? null) : ($_GET['course_id'] ?? null));

if ($user_id === '') {
    course_copy_error('로그인이 필요합니다.', 403);
}
if (
    (!isset($_SESSION[$OJ_NAME . '_administrator']) && !isset($_SESSION[$OJ_NAME . '_contest_creator'])) ||
    $course_id <= 0 || !in_array(course_get_role($course_id), array('administrator', 'owner'), true)
) {
    course_copy_error('이 수업을 복사할 권한이 없습니다. 책임교사만 복사할 수 있습니다.', 403);
}

try {
    $db = course_contest_activity_db();
    $rows = course_copy_rows($db, 'SELECT * FROM course WHERE course_id = ?', array($course_id));
    $view_course = $rows ? $rows[0] : null;
    $lessons = course_copy_rows($db,
        'SELECT * FROM course_lesson WHERE course_id = ? AND status = 1 ORDER BY lesson_no', array($course_id));
    $activities = course_copy_rows($db,
        'SELECT a.* FROM course_activity a JOIN course_lesson l ON l.lesson_id = a.lesson_id AND l.status = 1
         WHERE a.course_id = ? AND a.status = 1 ORDER BY l.lesson_no, a.sort_order, a.activity_id', array($course_id));
} catch (Throwable $e) {
    error_log('[course_copy] ' . $e->getMessage());
    course_copy_error('수업 정보를 읽지 못했습니다.', 500);
}
if ($view_course === null) {
    course_copy_error('존재하지 않는 수업입니다.', 404);
}

$view_counts = array_count_values(array_column($activities, 'activity_type'));
$view_lesson_count = count($lessons);
$view_names = '';
$view_year = intval($view_course['school_year']);
$view_semester = intval($view_course['semester']);
$view_message = '';
$view_results = null;

// ----- 복사 -----

if ($is_post) {
    $view_names = is_string($_POST['course_names'] ?? null) ? $_POST['course_names'] : '';
    $view_year = intval(is_string($_POST['school_year'] ?? null) ? $_POST['school_year'] : 0);
    $view_semester = intval(is_string($_POST['semester'] ?? null) ? $_POST['semester'] : 0);
    $created = array();
    $contests = array();

    try {
        $valid = mb_check_encoding($view_names, 'UTF-8');
        $names = $valid ? array_values(array_filter(array_map('trim', preg_split('/\R/u', $view_names)), 'strlen')) : array();
        if (!$names || count($names) > COURSE_COPY_MAX) {
            throw new UnexpectedValueException('새 수업 이름을 한 줄에 하나씩, ' . COURSE_COPY_MAX . '개까지 적어 주세요.');
        }
        if (count(array_unique($names)) !== count($names)) {
            throw new UnexpectedValueException('같은 이름을 두 번 적었습니다.');
        }
        foreach ($names as $name) {
            if (mb_strlen($name, 'UTF-8') > 100) {
                throw new UnexpectedValueException('수업 이름은 100자까지 쓸 수 있습니다.');
            }
        }
        if ($view_year < 2000 || $view_year > 2100 || !in_array($view_semester, array(1, 2), true)) {
            throw new UnexpectedValueException('학년도와 학기를 확인해 주세요.');
        }
        if (isset($view_counts['contest'])) {
            course_contest_activity_require_transactional_tables($db);
        }

        set_time_limit(120);
        $db->beginTransaction();

        // 같은 사람이 같은 수업을 두 번 만들지 않도록 원본 수업을 잠근 뒤 이름을 확인한다.
        course_copy_rows($db, 'SELECT course_id FROM course WHERE course_id = ? FOR UPDATE', array($course_id));
        foreach ($names as $name) {
            if (course_copy_rows($db,
                'SELECT 1 FROM course WHERE course_name = ? AND school_year = ? AND semester = ? LIMIT 1',
                array($name, $view_year, $view_semester))) {
                throw new UnexpectedValueException('같은 학기에 이미 있는 수업 이름입니다: ' . $name);
            }
        }

        $results = array();
        foreach ($names as $name) {
            $results[] = course_copy_create($db, $view_course, $lessons, $activities, $name, $view_year, $view_semester,
                $user_id, isset($_SESSION[$OJ_NAME . '_administrator']), $created, $contests);
        }
        $db->commit();
        $created = array();
        $view_results = $results;

        foreach ($contests as $contest_id) {
            $_SESSION[$OJ_NAME . '_m' . $contest_id] = true;
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($created as $path) {
            @unlink($path);
        }
        if ($e instanceof UnexpectedValueException) {
            $view_message = $e->getMessage();
        } else {
            error_log('[course_copy] ' . $e->getMessage());
            $view_message = '복사하지 못했습니다. 새로 만든 것은 없습니다. 잠시 뒤 다시 시도해 주세요.';
        }
    }
}

require('template/' . $OJ_TEMPLATE . '/course_copy.php');
