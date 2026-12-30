<?php

/**
 * 데이터 과학·인공지능·데이터 시각화 문제 관리 (관리자, 담당 교사).
 *   GET  field                : 분야의 문제 목록과 새 문제 만들기
 *   GET  activity_id          : 문제 설정, 교사 공유, 자동 채점 정답, 복사
 *   POST action=create        : 빈 문제를 만들거나 수업 활동을 복사해 만든다
 *   POST action=save          : 분야, 주제, 난이도, 정답 저장
 *   POST action=switch        : 회원 공개(name=visible)나 교사 공유(name=shared) 바꾸기. 화면의 스크립트에는 JSON으로 답한다.
 *   POST action=mine          : 공유된 문제를 내 문제로 복사한다
 *   POST action=lesson        : 문제를 수업 차시로 복사한다
 *   POST action=remove        : 문제 목록에서 지운다 (제출 기록은 남는다)
 *   POST action=restore       : 지운 문제를 비공개, 공유 안 함 상태로 되살린다
 *
 * 관리자는 모든 문제를, 교사는 자기가 만든 문제를 고친다.
 * 다른 교사의 문제는 교사 공유를 켠 것만 보고 복사할 수 있다.
 */

$OJ_CACHE_SHARE = false;
$cache_time = 0;

require_once(__DIR__ . '/../include/db_info.inc.php');
require_once(__DIR__ . '/../include/const.inc.php');
require_once(__DIR__ . '/../include/memcache.php');
require_once(__DIR__ . '/../include/setlang.php');
require_once(__DIR__ . '/../include/course_functions.inc.php');
require_once(__DIR__ . '/../include/course_notebook.inc.php');
require_once(__DIR__ . '/../include/course_notebook_work.inc.php');
require_once(__DIR__ . '/../include/course_codap.inc.php');
require_once(__DIR__ . '/../include/course_copy.inc.php');
require_once(__DIR__ . '/../include/permission_functions.inc.php');
require_once(__DIR__ . '/../include/problem_tabs.inc.php');
require_once(__DIR__ . '/../scripts/simulation_problem_permissions.php');

header('Cache-Control: private, no-store');
$wants_json = strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

// 스위치를 누른 화면에 저장된 상태를 알린다.
function notebook_problem_json(array $data, $status)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function notebook_problem_stop($message, $status)
{
    global $wants_json;
    if ($wants_json) {
        notebook_problem_json(array('ok' => false, 'message' => $message), $status);
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ko"><head><meta charset="utf-8">' .
        '<meta name="viewport" content="width=device-width, initial-scale=1"><title>데이터·AI 문제</title></head><body><p>' .
        htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p><p>' .
        (notebook_problem_user() === '' ? '<a href="/loginpage.php">로그인</a>' : '<a href="notebook_problem_manage.php">문제 목록</a>') .
        ' <a href="/">홈으로</a></p></body></html>';
    exit;
}

// 내가 맡은 수업의 활동(notebook, codap) 또는 차시(lesson). 관리자는 모든 수업을 본다.
function notebook_problem_choices(PDO $db, array $actor, $kind)
{
    $where = $actor['administrator'] ? '' :
        " AND EXISTS (SELECT 1 FROM course_teacher t WHERE t.course_id = c.course_id AND t.user_id = ?
           AND t.status = 1 AND t.role IN ('owner', 'teacher'))";
    $values = $actor['administrator'] ? array() : array($actor['user_id']);
    $bank = notebook_problem_bank()['course_id'];

    return course_copy_rows($db, ($kind !== 'lesson'
        ? "SELECT a.activity_id AS id, a.title, c.course_name, l.lesson_no
           FROM course_activity a
           INNER JOIN course_lesson l ON l.lesson_id = a.lesson_id
           INNER JOIN course c ON c.course_id = a.course_id
           WHERE a.activity_type = '" . ($kind === 'codap' ? 'codap' : 'notebook') . "' AND a.status = 1"
        : "SELECT l.lesson_id AS id, l.title, c.course_name, l.lesson_no
           FROM course_lesson l
           INNER JOIN course c ON c.course_id = l.course_id
           WHERE l.status = 1 AND c.status = 1") .
        ' AND c.course_id <> ' . intval($bank) . $where .
        ' ORDER BY c.course_id DESC, l.lesson_no' . ($kind !== 'lesson' ? ', a.sort_order' : ''), $values);
}

// 자동 채점할 수 있는 답 칸이나 질문
function notebook_problem_cells($problem)
{
    return $problem['activity_type'] === 'codap'
        ? notebook_problem_codap_cells(course_codap_questions($problem))
        : course_notebook_answer_cells((string)$problem['content_json']);
}

function notebook_problem_text($name, $limit)
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen(trim($value), 'UTF-8') > $limit) {
        throw new InvalidArgumentException('글자 수를 확인해 주세요. ' . $limit . '자까지 쓸 수 있습니다.');
    }
    return trim($value);
}

function notebook_problem_option($name, $allowed)
{
    $value = $_POST[$name] ?? null;
    if (!is_string($value) || !isset($allowed[$value])) {
        throw new InvalidArgumentException('선택한 값을 확인해 주세요.');
    }
    return $value;
}

// 활동의 내용과 자료 파일을 새 활동으로 복사한다. 학생 기록과 점수는 복사하지 않는다.
function notebook_problem_copy(PDO $db, $type, $from, $title, $course_id, $lesson_id, $user, array &$created)
{
    $table = $type === 'codap' ? 'course_codap' : 'course_notebook';
    $source = course_copy_rows($db,
        "SELECT a.title, a.description, n.*
         FROM course_activity a INNER JOIN $table n ON n.activity_id = a.activity_id
         WHERE a.activity_id = ? AND a.activity_type = ? AND a.status = 1", array($from, $type));
    if (!$source) {
        throw new InvalidArgumentException('복사할 활동을 찾을 수 없습니다.');
    }
    $order = course_copy_rows($db,
        'SELECT COALESCE(MAX(sort_order), 0) + 1 AS next FROM course_activity WHERE lesson_id = ?', array($lesson_id));
    $to = course_copy_activity($db, array(
        'activity_type' => $type, 'title' => $title !== '' ? $title : $source[0]['title'],
        'description' => $source[0]['description'], 'sort_order' => intval($order[0]['next'])
    ), $course_id, $lesson_id, $user);
    if ($type === 'codap') {
        course_copy_run($db, 'INSERT INTO course_codap (activity_id, questions_json, max_score, updated_by) VALUES (?, ?, ?, ?)',
            array($to, $source[0]['questions_json'], $source[0]['max_score'], $user));
        course_copy_files($db, 'course_codap_file', $from, $to, $created);
    } else {
        course_copy_run($db, 'INSERT INTO course_notebook (activity_id, content_json, updated_by) VALUES (?, ?, ?)',
            array($to, $source[0]['content_json'], $user));
        course_copy_files($db, 'course_notebook_file', $from, $to, $created);
    }
    return $to;
}

// 문제은행에 넣은 활동을 문제로 등록한다. 비공개이고 공유하지 않는 상태로 시작한다.
function notebook_problem_register(PDO $db, $id, array $info, $max, $user)
{
    course_copy_run($db, 'INSERT INTO notebook_problem (activity_id, field, topic, level, answer_key, updated_by) VALUES (?, ?, ?, ?, ?, ?)',
        array($id, $info['field'], $info['topic'], $info['level'], $info['answer_key'], $user));
    notebook_problem_max($db, $info['field'], $id, $max, $user);
}

// 만점을 정하고, 자동 채점 결과가 바로 보이도록 점수를 공개한다.
function notebook_problem_max(PDO $db, $field, $id, $max, $user)
{
    if ($field === 'viz') {
        course_copy_run($db, 'UPDATE course_codap SET max_score = ?, is_released = 1 WHERE activity_id = ?', array($max, $id));
        return;
    }
    course_copy_run($db,
        'INSERT INTO course_notebook_grading (activity_id, max_score, is_released, updated_by) VALUES (?, ?, 1, ?)
         ON DUPLICATE KEY UPDATE max_score = ?, is_released = 1, updated_by = ?', array($id, $max, $user, $max, $user));
}

if (notebook_problem_user() === '') {
    notebook_problem_stop('로그인이 필요합니다.', 403);
}

try {
    if (pdo_query('SELECT 1') === false || !($dbh instanceof PDO)) {
        throw new RuntimeException('DB 연결 실패');
    }
    $actor = simulation_problem_current_actor($dbh);
} catch (Throwable $e) {
    error_log('[notebook_problem_manage] ' . $e->getMessage());
    notebook_problem_stop('권한을 확인하지 못했습니다. 잠시 후 다시 시도해 주세요.', 500);
}

if (!simulation_problem_can_create($actor)) {
    notebook_problem_stop('문제 관리는 관리자와 수업 담당 교사가 사용할 수 있습니다.', 403);
}

$bank = notebook_problem_bank();

if ($bank['course_id'] === 0) {
    notebook_problem_stop('문제은행이 준비되지 않았습니다. 설치 안내의 SQL을 먼저 적용해 주세요.', 500);
}

$is_post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$user = $actor['user_id'];
$activity_id = course_notebook_id(($is_post ? $_POST : $_GET)['activity_id'] ?? null);
$view_problem = $activity_id > 0 ? course_notebook_load($activity_id) ?? course_codap_load($activity_id) : null;
$view_field = is_string($_GET['field'] ?? null) && isset(NOTEBOOK_PROBLEM_FIELDS[$_GET['field']]) ? $_GET['field'] : 'data';
$view_can_edit = false;
$view_message = '';
$view_error = '';

// 지운 문제는 되살릴 때만 다룬다. 만든 사람과 관리자만 할 수 있다.
$restore = $is_post && ($_POST['action'] ?? '') === 'restore';

if ($restore) {
    if (
        $view_problem === null || !notebook_problem_is($view_problem) || intval($view_problem['activity_status']) !== 0 ||
        !($actor['administrator'] || notebook_problem_is_owner($view_problem))
    ) {
        notebook_problem_stop('되살릴 문제를 찾을 수 없습니다.', 404);
    }
    $view_field = $view_problem['problem_field'];
} elseif ($activity_id > 0) {
    if (
        $view_problem === null || !notebook_problem_is($view_problem) || intval($view_problem['activity_status']) !== 1 ||
        // 다른 교사에게는 공유한 문제만 보인다. 회원에게 공개한 것만으로는 복사할 수 없다.
        (!($view_can_edit = $view_problem['activity_type'] === 'codap'
            ? course_codap_can_edit($view_problem) : course_notebook_can_edit($view_problem)) &&
            $view_problem['problem_sharing'] !== 'shared')
    ) {
        notebook_problem_stop('문제를 찾을 수 없거나 공유되지 않은 문제입니다.', 404);
    }
    $view_field = $view_problem['problem_field'];
}

if ($is_post) {
    if (!course_notebook_check_token($_POST['token'] ?? null)) {
        notebook_problem_stop('화면이 오래되었습니다. 뒤로 가서 새로고침한 뒤 다시 해 주세요.', 403);
    }

    $action = $_POST['action'] ?? '';
    $created = array();
    $next = '';

    try {
        $dbh->beginTransaction();

        if ($action === 'create') {
            $field = notebook_problem_option('field', NOTEBOOK_PROBLEM_FIELDS);
            $type = notebook_problem_type($field);
            $view_field = $field;
            $title = notebook_problem_text('title', 80);
            $from = course_notebook_id($_POST['source'] ?? null);

            if ($from > 0) {
                if (!in_array($from, array_map('intval', array_column(notebook_problem_choices($dbh, $actor, $type), 'id')), true)) {
                    throw new InvalidArgumentException('복사할 수 있는 활동이 아닙니다.');
                }
                $id = notebook_problem_copy($dbh, $type, $from, $title, $bank['course_id'], $bank['lesson_id'], $user, $created);
            } else {
                if ($title === '') {
                    throw new InvalidArgumentException('문제 제목을 써 주세요.');
                }
                $id = course_copy_activity($dbh, array(
                    'activity_type' => $type, 'title' => $title, 'description' => '', 'sort_order' => 0
                ), $bank['course_id'], $bank['lesson_id'], $user);
                if ($type === 'codap') {
                    course_copy_run($dbh, "INSERT INTO course_codap (activity_id, questions_json, updated_by) VALUES (?, '[]', ?)", array($id, $user));
                } else {
                    course_copy_run($dbh, 'INSERT INTO course_notebook (activity_id, content_json, updated_by) VALUES (?, ?, ?)',
                    array($id, course_notebook_normalize(json_encode(array('nbformat' => 4, 'cells' => array(
                        array('cell_type' => 'markdown', 'source' => '# ' . $title . "\n\n문제를 설명합니다."),
                        array('cell_type' => 'code', 'source' => ''),
                        array('cell_type' => 'markdown', 'source' => '**확인 문제**: 질문을 쓰세요.'),
                        array('cell_type' => 'markdown', 'source' => '', 'metadata' => array('answer' => true))
                    )), JSON_UNESCAPED_UNICODE)), $user));
                }
            }
            notebook_problem_register($dbh, $id, array('field' => $field, 'topic' => '', 'level' => 1, 'answer_key' => ''), 100, $user);
            $next = 'activity_id=' . $id . '&done=create';

        } elseif ($action === 'save' && $view_can_edit) {
            // 시각화 문제는 다른 분야로 옮길 수 없다. 데이터 과학과 인공지능은 서로 바꿀 수 있다.
            $field = $view_field === 'viz' ? 'viz'
                : notebook_problem_option('field', array_diff_key(NOTEBOOK_PROBLEM_FIELDS, array('viz' => 1)));
            $level = notebook_problem_option('level', NOTEBOOK_PROBLEM_LEVELS);
            $topic = notebook_problem_text('topic', 40);
            $key = notebook_problem_read_key(
                notebook_problem_cells($view_problem),
                is_array($_POST['answer'] ?? null) ? $_POST['answer'] : array(),
                is_array($_POST['points'] ?? null) ? $_POST['points'] : array()
            );
            $changed = $key != notebook_problem_key($activity_id);

            course_copy_run($dbh, 'UPDATE notebook_problem SET field = ?, topic = ?, level = ?, answer_key = ?, updated_by = ? WHERE activity_id = ?',
                array($field, $topic, intval($level), $key ? json_encode($key, JSON_UNESCAPED_UNICODE) : '', $user, $activity_id));
            // 자동 채점 문항의 배점을 모두 더한 값이 만점이 된다.
            if ($key && $changed) {
                notebook_problem_max($dbh, $field, $activity_id, array_sum(array_column($key, 'points')), $user);
            }
            $next = 'activity_id=' . $activity_id . '&done=save';

        } elseif ($action === 'switch' && $view_can_edit) {
            $name = notebook_problem_option('name', array('visible' => 1, 'shared' => 1));
            $on = notebook_problem_option('value', array('0' => 1, '1' => 1)) === '1';
            if ($name === 'visible') {
                course_copy_run($dbh, 'UPDATE course_activity SET visible = ? WHERE activity_id = ?', array($on ? 1 : 0, $activity_id));
            } else {
                course_copy_run($dbh, 'UPDATE notebook_problem SET sharing = ?, updated_by = ? WHERE activity_id = ?',
                    array($on ? 'shared' : 'private', $user, $activity_id));
            }
            if ($wants_json) {
                $dbh->commit();
                notebook_problem_json(array('ok' => true, 'activity_id' => $activity_id, 'name' => $name, 'on' => $on), 200);
            }
            $next = ($_POST['from'] ?? '') === 'list' ? 'field=' . $view_field : 'activity_id=' . $activity_id;

        } elseif ($action === 'mine' && $view_problem !== null) {
            $info = course_copy_rows($dbh, 'SELECT field, topic, level, answer_key FROM notebook_problem WHERE activity_id = ?', array($activity_id))[0];
            $id = notebook_problem_copy($dbh, $view_problem['activity_type'], $activity_id,
                mb_substr($view_problem['title'], 0, 74, 'UTF-8') . ' (복사)', $bank['course_id'], $bank['lesson_id'], $user, $created);
            $key = json_decode((string)$info['answer_key'], true);
            notebook_problem_register($dbh, $id, $info, $key ? array_sum(array_column($key, 'points')) : 100, $user);
            $next = 'activity_id=' . $id . '&done=mine';

        } elseif ($action === 'lesson' && $view_problem !== null) {
            $lesson_id = course_notebook_id($_POST['lesson_id'] ?? null);
            if (!in_array($lesson_id, array_map('intval', array_column(notebook_problem_choices($dbh, $actor, 'lesson'), 'id')), true)) {
                throw new InvalidArgumentException('가져갈 차시를 골라 주세요.');
            }
            $lesson = course_copy_rows($dbh, 'SELECT course_id FROM course_lesson WHERE lesson_id = ?', array($lesson_id));
            notebook_problem_copy($dbh, $view_problem['activity_type'], $activity_id, '', intval($lesson[0]['course_id']), $lesson_id, $user, $created);
            $next = 'activity_id=' . $activity_id . '&done=lesson&course_id=' . intval($lesson[0]['course_id']) . '&lesson_id=' . $lesson_id;

        } elseif ($action === 'remove' && $view_can_edit) {
            course_copy_run($dbh, 'UPDATE course_activity SET status = 0, visible = 0 WHERE activity_id = ?', array($activity_id));
            course_copy_run($dbh, "UPDATE notebook_problem SET sharing = 'private', updated_by = ? WHERE activity_id = ?", array($user, $activity_id));
            $next = 'field=' . $view_field . '&done=remove';

        } elseif ($restore) {
            course_copy_run($dbh, 'UPDATE course_activity SET status = 1, visible = 0 WHERE activity_id = ? AND status = 0', array($activity_id));
            $next = 'field=' . $view_field . '&done=restore';

        } else {
            throw new InvalidArgumentException('이 작업을 할 수 없습니다.');
        }

        $dbh->commit();
        header('Location: notebook_problem_manage.php?' . $next, true, 303);
        exit;
    } catch (Throwable $e) {
        if ($dbh->inTransaction()) {
            $dbh->rollBack();
        }
        foreach ($created as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        if (!($e instanceof InvalidArgumentException) && !($e instanceof UnexpectedValueException)) {
            error_log('[notebook_problem_manage] ' . $e->getMessage());
        }
        http_response_code(400);
        $view_error = $e instanceof InvalidArgumentException || $e instanceof UnexpectedValueException
            ? $e->getMessage() : '저장하지 못했습니다. 잠시 후 다시 시도해 주세요.';
        if ($wants_json) {
            notebook_problem_json(array('ok' => false, 'message' => $view_error), 400);
        }
    }
}

$done = $_GET['done'] ?? '';
$view_message = array(
    'create' => '문제를 만들었습니다. 내용을 확인하고 정답을 넣은 뒤 공개해 주세요.',
    'save' => '저장했습니다.',
    'mine' => '내 문제로 복사했습니다. 비공개이고 공유하지 않는 상태입니다.',
    'lesson' => '수업 차시에 비공개 활동으로 넣었습니다.',
    'remove' => '문제를 지웠습니다. 아래 ‘지운 문제’에서 되살릴 수 있습니다.',
    'restore' => '문제를 되살렸습니다. 비공개이고 공유하지 않는 상태입니다.'
)[is_string($done) ? $done : ''] ?? '';
$view_token = course_notebook_token();

try {
    if ($view_problem !== null) {
        $view_info = course_copy_rows($dbh, 'SELECT * FROM notebook_problem WHERE activity_id = ?', array($activity_id))[0];
        $view_cells = $view_can_edit ? notebook_problem_cells($view_problem) : array();
        $view_key = $view_can_edit ? notebook_problem_key($activity_id) : array();
        $view_lessons = notebook_problem_choices($dbh, $actor, 'lesson');
        // 저장에 실패하면 쓰던 값을 그대로 보인다.
        if ($is_post && $action === 'save') {
            foreach (array('field', 'topic', 'level') as $name) {
                $view_info[$name] = is_string($_POST[$name] ?? null) ? $_POST[$name] : $view_info[$name];
            }
            $view_info['field'] = isset(NOTEBOOK_PROBLEM_FIELDS[$view_info['field']]) ? $view_info['field'] : $view_field;
            foreach ($view_cells as $cell) {
                $value = $_POST['answer'][$cell['id']] ?? '';
                $point = $_POST['points'][$cell['id']] ?? '1';
                $view_key[$cell['id']] = array('answer' => is_string($value) ? $value : '', 'points' => is_string($point) ? $point : '1');
            }
        }
    } else {
        $view_problems = course_copy_rows($dbh,
            "SELECT p.activity_id, p.topic, p.level, p.sharing, p.answer_key <> '' AS auto_graded, a.title, a.visible, a.created_by,
                    (a.created_by = ? OR ? = 1) AS can_edit,
                    (SELECT COUNT(DISTINCT s.user_id) FROM course_" . notebook_problem_type($view_field) . "_submission s
                     WHERE s.activity_id = p.activity_id) AS solvers
             FROM notebook_problem p
             INNER JOIN course_activity a ON a.activity_id = p.activity_id
             WHERE p.field = ? AND a.status = 1 AND (p.sharing = 'shared' OR a.created_by = ? OR ? = 1)
             ORDER BY p.activity_id DESC", array($user, $actor['administrator'] ? 1 : 0, $view_field, $user, $actor['administrator'] ? 1 : 0));
        $view_removed = course_copy_rows($dbh,
            "SELECT p.activity_id, a.title, a.created_by
             FROM notebook_problem p
             INNER JOIN course_activity a ON a.activity_id = p.activity_id
             WHERE p.field = ? AND a.status = 0 AND (a.created_by = ? OR ? = 1)
             ORDER BY p.activity_id DESC", array($view_field, $user, $actor['administrator'] ? 1 : 0));
        $view_sources = notebook_problem_choices($dbh, $actor, notebook_problem_type($view_field));
    }
} catch (Throwable $e) {
    error_log('[notebook_problem_manage] ' . $e->getMessage());
    notebook_problem_stop('문제 정보를 불러오지 못했습니다.', 500);
}

$admin_page_title = '데이터·AI 문제';
$admin_active_menu = 'notebook_problem';
// 권한은 위에서 확인했다. 수업 담당 교사도 이 화면을 쓸 수 있게 관리자 화면의 진입 제한을 넘긴다.
$admin_page_access_allowed = true;
require(__DIR__ . '/admin-layout-start.php');
require(__DIR__ . '/notebook_problem_page.php');
require(__DIR__ . '/admin-layout-end.php');
