<?php

/**
 * 교사용 활동별 평가(차시별 수행모드) 관리. Notebook, 그림(시뮬레이션), 데이터 시각화 활동이 함께 쓴다.
 *   GET                 : 화면. format=json이면 자동 새로고침용 자료
 *   POST action=start   : 평가 시작 또는 남은 시간 바꾸기 (minutes, only_open, lock_others, record_leave)
 *   POST action=end     : 평가 끝내기
 *   POST action=key     : 객관식 정답과 배점 저장 (Notebook)
 *   POST action=close   : 평가를 시작할 때까지 닫아 두기 (그림, 시각화)
 *   POST action=open    : 끝난 평가를 학생에게 다시 열기 (그림, 시각화)
 *   GET  format=code    : 이번 평가에서 학생이 저장하고 제출한 코드 (그림 활동, user_id)
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');
require_once('./include/course_simulation_exam.inc.php');
require_once('./include/course_codap.inc.php');

// 화면에 보여 줄 현황. 정답을 넣었으면 학생별 객관식 점수와 문항별 결과도 계산한다.
function notebook_exam_state($activity_id, $notebook)
{
    $exam = course_notebook_exam($activity_id);

    if ($notebook['activity_type'] !== 'notebook') {
        if ($notebook['activity_type'] === 'codap') {
            // 평가를 시작하거나 끝낸 직후일 수 있으므로 방금 읽은 시작 시각을 쓴다.
            $notebook['started_at'] = $exam['started_at'];
            $exam['released'] = $exam['started_at'] !== null && intval($notebook['is_released']) === 1;
            $students = course_codap_exam_progress($notebook);
        } else {
            $students = course_simulation_exam_progress($activity_id, intval($notebook['course_id']), $exam['started_at']);
        }
        return array(
            'exam' => $exam, 'students' => notebook_exam_records($activity_id, $students),
            'questions' => array(), 'answered' => 0, 'has_key' => false, 'key_error' => ''
        );
    }

    $students = course_notebook_class_progress($activity_id, intval($notebook['course_id']));
    $cells = course_notebook_choice_cells(course_notebook_answer_cells((string)$notebook['content_json']));
    $error = '';
    $key = array();

    try {
        $key = course_notebook_read_key($exam['key'], array_column($cells, 'choice'));
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }

    $answers = $cells ? course_notebook_class_answers($activity_id, $students, array_column($cells, 'id')) : array();
    $questions = array();

    foreach ($cells as $index => $cell) {
        $item = $key[$index + 1] ?? null;
        $questions[] = array(
            'counts' => array_fill(0, $cell['choice'] + 1, 0),
            'answers' => $item === null ? array() : $item['answers'], 'right' => 0
        );
    }

    $total = 0;

    foreach ($students as $index => $student) {
        $score = null;

        if ($cells && $answers[$index]['started']) {
            $picked = (array)$answers[$index]['answers'];
            $score = $key ? course_notebook_choice_score($cells, $key, $picked) : null;
            $total += 1;
            foreach ($cells as $no => $cell) {
                $value = intval($picked[$cell['id']] ?? 0);
                $questions[$no]['counts'][$value] = ($questions[$no]['counts'][$value] ?? 0) + 1;
                if (isset($key[$no + 1]) && ($key[$no + 1]['all'] || in_array($value, $key[$no + 1]['answers'], true))) {
                    $questions[$no]['right'] += 1;
                }
            }
        }

        $students[$index]['choice'] = $score;
    }

    return array(
        'exam' => $exam, 'students' => notebook_exam_records($activity_id, $students), 'questions' => $questions,
        'answered' => $total, 'has_key' => (bool)$key, 'key_error' => $error
    );
}

// 학생별 마지막 제출과 화면 이탈 기록
function notebook_exam_records($activity_id, $students)
{
    $leaves = course_notebook_leaves($activity_id);
    $list = array();

    foreach ($students as $student) {
        $last = end($student['submissions']);
        $started = null;
        $records = array();
        foreach ($leaves[strtolower($student['id'])] ?? array() as $leave) {
            if ($leave['kind'] === 'start') {
                $started = $leave['at'];
                continue;
            }
            // 마지막 제출 뒤에 화면을 닫은 것은 따로 표시하고 횟수에 넣지 않는다.
            $leave['after'] = $last && $leave['at'] >= $last['at'];
            $records[] = $leave;
        }

        $list[] = array(
            'id' => $student['id'], 'no' => $student['no'], 'name' => $student['name'],
            'draft' => $student['draft'], 'submission' => $last ?: null,
            'started' => $started, 'leaves' => $records, 'choice' => $student['choice']
        );
    }

    return $list;
}

$view_title = '평가 관리';
$is_post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$as_json = $is_post || ($_GET['format'] ?? '') === 'json';
$activity_id = course_notebook_id(($is_post ? $_POST : $_GET)['activity_id'] ?? null);
$view_notebook = isset($_SESSION[$OJ_NAME . '_user_id']) && $activity_id > 0
    ? (course_notebook_load($activity_id) ?? course_simulation_exam_load($activity_id) ?? course_codap_load($activity_id))
    : null;
$view_is_simulation = ($view_notebook['activity_type'] ?? '') === 'simulation';
$view_is_codap = ($view_notebook['activity_type'] ?? '') === 'codap';
// 평가 중의 작업을 따로 저장하는 활동. 이어서 하기, 닫아 두기, 다시 열기가 있다.
$view_is_separate = $view_is_simulation || $view_is_codap;
$view_state = null;

// 문제은행의 문제는 여러 사람이 아무 때나 풀므로 평가를 두지 않는다.
if ($view_notebook !== null && (course_notebook_access($view_notebook) !== 'manager' || notebook_problem_is($view_notebook))) {
    $view_notebook = null;
}

if ($is_post) {
    if (!course_notebook_check_token($_POST['token'] ?? null)) {
        course_notebook_json(array('ok' => false, 'message' => '로그인이 끊겼습니다. 다시 로그인한 뒤 새로고침해 주세요.'), 403);
    }
    if ($view_notebook === null || !course_notebook_can_edit($view_notebook)) {
        course_notebook_json(array('ok' => false, 'message' => '담당 교사 권한과 수업 상태를 확인해 주세요.'), 403);
    }

    $teacher = (string)$_SESSION[$OJ_NAME . '_user_id'];
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'start') {
            $minutes = $_POST['minutes'] ?? null;
            if (!is_string($minutes) || preg_match('/^[1-9][0-9]{0,2}$/D', $minutes) !== 1 || intval($minutes) > 300) {
                throw new InvalidArgumentException('시간은 1분부터 300분까지 정할 수 있습니다.');
            }
            if ($view_is_codap && intval($view_notebook['allow_submit']) !== 1) {
                throw new InvalidArgumentException('이 활동은 제출을 받지 않게 되어 있습니다. 편집 화면에서 제출을 켠 뒤 시작해 주세요.');
            }
            $flags = array();
            foreach (array('only_open', 'lock_others', 'record_leave') as $name) {
                $flags[] = ($_POST[$name] ?? '') === '1' ? 1 : 0;
            }
            // 평가 중에 다시 시작하면 지금부터의 시간으로 바꾸고 시작 시각은 그대로 둔다.
            // 끝난 평가를 이어서 하면(resume) 시작 시각을 남겨, 그림과 시각화 활동에서 쓰던 작업을 이어 쓴다.
            $resume = ($_POST['resume'] ?? '') === '1' ? 1 : 0;
            $values = array_merge(array(intval($minutes)), $flags);
            $result = pdo_query(
                "INSERT INTO course_notebook_exam
                    (activity_id, minutes, only_open, lock_others, record_leave, answer_key, started_at, ends_at, updated_by)
                 VALUES (?, ?, ?, ?, ?, '', NOW(), NOW() + INTERVAL ? MINUTE, ?)
                 ON DUPLICATE KEY UPDATE minutes = ?, only_open = ?, lock_others = ?, record_leave = ?,
                    started_at = IF(ends_at > NOW() OR (? = 1 AND started_at IS NOT NULL), started_at, NOW()),
                    ends_at = NOW() + INTERVAL ? MINUTE, updated_by = ?",
                ...array_merge(
                    array($activity_id), $values, array(intval($minutes), $teacher),
                    $values, array($resume, intval($minutes), $teacher)
                )
            );
        } elseif ($action === 'end') {
            $result = pdo_query(
                'UPDATE course_notebook_exam SET ends_at = NOW(), updated_by = ? WHERE activity_id = ? AND ends_at > NOW()',
                $teacher,
                $activity_id
            );
        } elseif ($view_is_separate && ($action === 'close' || $action === 'open')) {
            $only_open = $action === 'close' ? 1 : 0;
            $result = pdo_query(
                "INSERT INTO course_notebook_exam (activity_id, only_open, answer_key, updated_by) VALUES (?, ?, '', ?)
                 ON DUPLICATE KEY UPDATE only_open = ?, updated_by = ?",
                $activity_id, $only_open, $teacher, $only_open, $teacher
            );
        } elseif (!$view_is_separate && $action === 'key') {
            $text = $_POST['key'] ?? null;
            if (!is_string($text) || strlen($text) > 5000 || !mb_check_encoding($text, 'UTF-8')) {
                throw new InvalidArgumentException('정답을 읽을 수 없습니다.');
            }
            $cells = course_notebook_choice_cells(course_notebook_answer_cells((string)$view_notebook['content_json']));
            course_notebook_read_key($text, array_column($cells, 'choice'));
            $text = trim(str_replace(array("\r\n", "\r"), "\n", $text));
            $result = pdo_query(
                'INSERT INTO course_notebook_exam (activity_id, answer_key, updated_by) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE answer_key = ?, updated_by = ?',
                $activity_id, $text, $teacher, $text, $teacher
            );
        } else {
            throw new InvalidArgumentException('지원하지 않는 요청입니다.');
        }
        if ($result === false) {
            throw new RuntimeException('저장 실패');
        }
    } catch (InvalidArgumentException $e) {
        course_notebook_json(array('ok' => false, 'message' => $e->getMessage()), 400);
    } catch (Throwable $e) {
        error_log('[course_notebook_exam] ' . $e->getMessage());
        course_notebook_json(array('ok' => false, 'message' => '저장하지 못했습니다. 다시 시도해 주세요.'), 500);
    }
}

if ($view_notebook !== null && $view_is_simulation && !$is_post && ($_GET['format'] ?? '') === 'code') {
    $user_id = $_GET['user_id'] ?? '';
    $started_at = course_notebook_exam($activity_id)['started_at'];
    $view_code = is_string($user_id) && $user_id !== '' && $started_at !== null
        ? course_simulation_exam_code($activity_id, $user_id, $started_at)
        : array('draft' => null, 'submission' => null);
    ob_end_clean();
    course_notebook_page_headers();
    require('template/' . $OJ_TEMPLATE . '/course_simulation_exam_code.php');
    exit;
}

if ($view_notebook !== null) {
    try {
        $view_state = notebook_exam_state($activity_id, $view_notebook);
    } catch (Throwable $e) {
        error_log('[course_notebook_exam] ' . $e->getMessage());
    }
}

if ($as_json) {
    course_notebook_json(
        $view_state === null
            ? array('ok' => false, 'message' => '현황을 불러오지 못했습니다. 다시 로그인해 주세요.')
            : array('ok' => true, 'state' => $view_state),
        $view_state === null ? 403 : 200
    );
}

ob_end_clean();

if ($view_state === null) {
    http_response_code(403);
    $view_errors = '<h2>평가를 관리할 수 없습니다. 담당 교사 권한을 확인해 주세요.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_notebook_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_notebook_exam.php');
