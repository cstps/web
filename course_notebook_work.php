<?php

/**
 * 학생 Notebook 작업 저장과 제출. 모두 POST이며 JSON으로 답한다.
 *   action=draft    작업 저장
 *   action=submit   제출 (실행 결과 포함)
 *   action=load     서버에 저장된 작업 다시 받기
 *   action=original 교사 원본 받기
 *   action=time     평가의 남은 시간 확인
 *   action=begin, leave, back  평가 시작 확인, 화면 이탈과 복귀 기록
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');

// 평가가 끝나는 순간에 보낸 자동 제출을 받아 주는 시간(초)
const COURSE_NOTEBOOK_EXAM_GRACE = 90;

function notebook_work_fail($status, $reason, $message)
{
    course_notebook_json(array('ok' => false, 'reason' => $reason, 'message' => $message), $status);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    notebook_work_fail(405, 'request', '저장 요청만 허용합니다.');
}

if (empty($_POST) && intval($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    notebook_work_fail(413, 'size', '내용이 너무 큽니다. 그래프나 출력이 많은 셀을 줄여 주세요.');
}

if (!course_notebook_check_token($_POST['token'] ?? null)) {
    notebook_work_fail(403, 'login', '로그인이 끊겼습니다. 새 창에서 다시 로그인한 뒤 이 화면을 새로고침해 주세요.');
}

$user_id = (string)$_SESSION[$OJ_NAME . '_user_id'];
$activity_id = course_notebook_id($_POST['activity_id'] ?? null);
$notebook = $activity_id > 0 ? course_notebook_load($activity_id) : null;
$action = $_POST['action'] ?? '';

// 이후에는 세션을 쓰지 않으므로 다른 요청이 기다리지 않게 한다.
session_write_close();

if (
    $notebook === null ||
    course_notebook_access($notebook, COURSE_NOTEBOOK_EXAM_GRACE) !== 'student' ||
    intval($notebook['course_status']) !== 1
) {
    $blocked = $notebook !== null && course_notebook_is_student($notebook)
        ? course_notebook_exam_block($notebook, $user_id, COURSE_NOTEBOOK_EXAM_GRACE) : '';
    notebook_work_fail(403, 'closed', $blocked !== '' ? $blocked
        : '지금은 이 활동에 저장할 수 없습니다. 활동이 비공개로 바뀌었거나 수업이 끝났습니다.');
}

$exam_left = course_notebook_exam_left($notebook);

// 점수를 공개한 평가는 다시 볼 수만 있다.
if (
    intval($notebook['only_open'] ?? 0) === 1 &&
    intval($notebook['exam_left'] ?? -COURSE_NOTEBOOK_EXAM_GRACE) <= -COURSE_NOTEBOOK_EXAM_GRACE
) {
    notebook_work_fail(403, 'closed', '끝난 평가입니다. 더 고칠 수 없습니다.');
}

if (in_array($action, array('time', 'begin', 'leave', 'back'), true)) {
    try {
        if ($action !== 'time' && $exam_left > 0 && intval($notebook['record_leave']) === 1) {
            course_notebook_store_leave($activity_id, $user_id, $action, $_POST);
        }
        $answer = array('ok' => true, 'exam_left' => $exam_left);
        if ($action !== 'time') {
            $answer['leave'] = course_notebook_leave_summary($activity_id, $user_id);
        }
    } catch (Throwable $e) {
        error_log('[course_notebook_work] ' . $e->getMessage());
        notebook_work_fail(500, 'server', '기록하지 못했습니다.');
    }
    course_notebook_json($answer);
}

try {
    $context = course_notebook_context($user_id);

    if (($_POST['context'] ?? null) !== $context) {
        notebook_work_fail(409, 'context', '수행모드 상태가 바뀌었습니다. 화면을 새로고침해 주세요.');
    }

    if ($action === 'original') {
        course_notebook_json(array(
            'ok' => true, 'content' => json_decode($notebook['content_json']),
            'original_revision' => (string)$notebook['revision']
        ));
    }

    if ($action === 'load') {
        $draft = course_notebook_draft($activity_id, $user_id, $context);
        course_notebook_json(array(
            'ok' => true,
            'content' => json_decode(course_notebook_apply_locks(
                $draft !== null ? $draft['content_json'] : $notebook['content_json'],
                $notebook['content_json']
            )),
            'revision' => $draft !== null ? $draft['revision'] : '0'
        ));
    }

    if ($action !== 'draft' && $action !== 'submit') {
        notebook_work_fail(400, 'request', '지원하지 않는 요청입니다.');
    }

    if ($action === 'submit' && intval($notebook['allow_submit']) !== 1) {
        notebook_work_fail(403, 'closed', '이 활동은 제출을 받지 않습니다.');
    }

    $revision = $_POST['revision'] ?? null;
    $base_revision = $_POST['base_revision'] ?? null;

    if (
        !is_string($revision) || preg_match('/^(0|[1-9][0-9]{0,18})$/D', $revision) !== 1 ||
        !is_string($base_revision) || preg_match('/^[1-9][0-9]{0,18}$/D', $base_revision) !== 1
    ) {
        notebook_work_fail(400, 'request', '저장 정보가 올바르지 않습니다. 화면을 새로고침해 주세요.');
    }

    $original = $notebook['content_json'];
    $progress = course_notebook_progress($_POST);
    $content = course_notebook_apply_locks(
        // 문제은행은 여러 회원이 거듭 제출하므로 용량이 큰 실행 결과는 보관하지 않는다.
        course_notebook_normalize($_POST['content'] ?? null, $action === 'submit' && !notebook_problem_is($notebook)),
        $original
    );
    // 제출할 때도 초안에는 실행 결과를 넣지 않는다.
    $draft_content = $action === 'submit'
        ? course_notebook_apply_locks(course_notebook_normalize($_POST['content']), $original)
        : $content;
} catch (InvalidArgumentException $e) {
    notebook_work_fail(400, 'size', $e->getMessage());
} catch (Throwable $e) {
    error_log('[course_notebook_work] ' . $e->getMessage());
    notebook_work_fail(500, 'server', '저장하지 못했습니다. 잠시 뒤 자동으로 다시 시도합니다.');
}

global $dbh;
$answer = array('ok' => true, 'exam_left' => $exam_left);

try {
    $dbh->beginTransaction();

    // 같은 학생의 저장과 제출을 차례로 처리하고 수강 상태를 다시 확인한다.
    // 문제은행에는 수강 상태가 없으므로 제출할 때만 문제를 잠근다.
    if (notebook_problem_is($notebook)) {
        $status = 1;
        if ($action === 'submit') {
            $lock = $dbh->prepare('SELECT activity_id FROM notebook_problem WHERE activity_id = ? FOR UPDATE');
            $lock->execute(array($activity_id));
            $lock->closeCursor();
        }
    } else {
        $lock = $dbh->prepare('SELECT status FROM course_student WHERE course_id = ? AND user_id = ? FOR UPDATE');
        $lock->execute(array(intval($notebook['course_id']), $user_id));
        $status = $lock->fetchColumn();
        $lock->closeCursor();
    }

    if ($status === false || intval($status) !== 1) {
        throw new CourseNotebookWorkException('closed', '수강 상태가 바뀌어 저장할 수 없습니다.');
    }

    $answer['revision'] = course_notebook_store_draft(
        $dbh,
        array($activity_id, $user_id, $context === '' ? COURSE_NOTEBOOK_NORMAL_SCOPE : $context),
        $draft_content,
        $base_revision,
        $revision,
        $progress
    );

    if ($action === 'submit') {
        $last = $dbh->prepare(
            'SELECT submission_no, content_sha256, submitted_at
             FROM course_notebook_submission
             WHERE activity_id = ? AND user_id = ?
             ORDER BY submission_no DESC LIMIT 1 FOR UPDATE'
        );
        $last->execute(array($activity_id, $user_id));
        $previous = $last->fetch(PDO::FETCH_ASSOC);
        $last->closeCursor();

        $hash = hash('sha256', $content);
        $no = $previous ? intval($previous['submission_no']) : 0;
        // 단추를 두 번 누르거나 응답이 끊겨 다시 보낸 경우 같은 제출을 만들지 않는다.
        $repeat = $previous && $previous['content_sha256'] === $hash &&
            ($context === '' || $previous['submitted_at'] >= $context);

        if (!$repeat) {
            if ($no >= COURSE_NOTEBOOK_MAX_SUBMISSIONS) {
                throw new CourseNotebookWorkException('closed', '제출은 50번까지 할 수 있습니다.');
            }
            $dbh->prepare(
                'INSERT INTO course_notebook_submission
                    (activity_id, user_id, submission_no, content_json, content_sha256,
                     total_cells, run_cells, error_cells)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute(array_merge(array($activity_id, $user_id, $no + 1, $content, $hash), $progress));
            $submission_id = intval($dbh->lastInsertId());
            if (notebook_problem_is($notebook)) {
                notebook_problem_grade($dbh, 'notebook', $activity_id, $submission_id,
                    course_notebook_answer_cells($original), array_column(json_decode($content, true)['cells'], 'source', 'id'));
            }
        }
        $answer['repeat'] = (bool)$repeat;
    }

    $dbh->commit();

    if ($action === 'submit') {
        $answer['submissions'] = course_notebook_with_grades(
            course_notebook_submissions($activity_id, $user_id, $context), $activity_id, $user_id
        );
    }
} catch (Throwable $e) {
    if ($dbh instanceof PDO && $dbh->inTransaction()) {
        $dbh->rollBack();
    }
    if ($e instanceof CourseNotebookWorkException) {
        notebook_work_fail($e->reason === 'conflict' ? 409 : 403, $e->reason, $e->getMessage());
    }
    error_log('[course_notebook_work] ' . $e->getMessage());
    notebook_work_fail(500, 'server', '저장하지 못했습니다. 잠시 뒤 자동으로 다시 시도합니다.');
}

course_notebook_json($answer);
