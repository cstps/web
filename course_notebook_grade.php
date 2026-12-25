<?php

/**
 * 교사의 Notebook 채점. 모두 POST이며 JSON으로 답한다.
 *   action=grade    제출본의 점수와 의견 저장
 *   action=setting  활동의 만점과 학생 공개 여부 저장
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');

const COURSE_NOTEBOOK_MAX_FEEDBACK = 5000;

function notebook_grade_fail($status, $message)
{
    course_notebook_json(array('ok' => false, 'message' => $message), $status);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    notebook_grade_fail(405, '저장 요청만 허용합니다.');
}

if (!course_notebook_check_token($_POST['token'] ?? null)) {
    notebook_grade_fail(403, '로그인이 끊겼습니다. 새 창에서 다시 로그인한 뒤 이 화면을 새로고침해 주세요.');
}

$action = $_POST['action'] ?? '';
$submission_id = 0;
$activity_id = 0;

if ($action === 'grade') {
    $submission_id = course_notebook_id($_POST['submission_id'] ?? null);
    $rows = $submission_id > 0 ? pdo_query(
        'SELECT activity_id FROM course_notebook_submission WHERE submission_id = ? LIMIT 1',
        $submission_id
    ) : array();
    $activity_id = intval($rows[0]['activity_id'] ?? 0);
} elseif ($action === 'setting') {
    $activity_id = course_notebook_id($_POST['activity_id'] ?? null);
} else {
    notebook_grade_fail(400, '지원하지 않는 요청입니다.');
}

$notebook = $activity_id > 0 ? course_notebook_load($activity_id) : null;

if ($notebook === null || !course_notebook_can_edit($notebook)) {
    notebook_grade_fail(403, '채점할 수 없습니다. 담당 교사 권한과 수업 상태를 확인해 주세요.');
}

global $dbh;
$teacher = (string)$_SESSION[$OJ_NAME . '_user_id'];
$answer = array('ok' => true);

try {
    $dbh->beginTransaction();

    // 만점 변경과 점수 저장이 겹치지 않도록 활동을 잠근다.
    $lock = $dbh->prepare('SELECT activity_id FROM course_notebook WHERE activity_id = ? FOR UPDATE');
    $lock->execute(array($activity_id));
    $lock->closeCursor();
    $grading = course_notebook_grading($activity_id);

    if ($action === 'setting') {
        $max = $_POST['max_score'] ?? null;

        if (!is_string($max) || preg_match('/^[1-9][0-9]{0,3}$/D', $max) !== 1 || intval($max) > 1000) {
            throw new InvalidArgumentException('만점은 1부터 1000까지의 정수로 입력해 주세요.');
        }
        foreach (course_notebook_grades($activity_id) as $grade) {
            if ($grade['score'] !== null && (float)$grade['score'] > intval($max)) {
                throw new InvalidArgumentException('이미 준 점수 가운데 ' . $grade['score'] . '점이 있어 만점을 더 낮출 수 없습니다.');
            }
        }

        $released = ($_POST['released'] ?? '') === '1' ? 1 : 0;
        $dbh->prepare(
            'INSERT INTO course_notebook_grading (activity_id, max_score, is_released, updated_by)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE max_score = ?, is_released = ?, updated_by = ?'
        )->execute(array($activity_id, intval($max), $released, $teacher, intval($max), $released, $teacher));
        $answer['grading'] = array('max' => intval($max), 'released' => $released === 1);
    } else {
        $score = $_POST['score'] ?? null;
        $feedback = $_POST['feedback'] ?? null;

        if (!is_string($score) || preg_match('/^(|[0-9]{1,4}(\.[0-9])?)$/D', $score) !== 1) {
            throw new InvalidArgumentException('점수는 숫자로 입력해 주세요. 소수점 아래 한 자리까지 쓸 수 있습니다.');
        }
        if ($score !== '' && (float)$score > $grading['max']) {
            throw new InvalidArgumentException('만점은 ' . $grading['max'] . '점입니다.');
        }
        if (!is_string($feedback) || !mb_check_encoding($feedback, 'UTF-8')) {
            throw new InvalidArgumentException('의견을 읽을 수 없습니다.');
        }
        $feedback = trim(str_replace(array("\r\n", "\r"), "\n", $feedback));
        if (mb_strlen($feedback, 'UTF-8') > COURSE_NOTEBOOK_MAX_FEEDBACK) {
            throw new InvalidArgumentException('의견은 ' . COURSE_NOTEBOOK_MAX_FEEDBACK . '자까지 쓸 수 있습니다.');
        }

        $select = $dbh->prepare(
            'SELECT grade_id, score, feedback FROM course_notebook_grade
             WHERE submission_id = ? ORDER BY grade_id DESC LIMIT 1'
        );
        $select->execute(array($submission_id));
        $previous = $select->fetch(PDO::FETCH_ASSOC);
        $select->closeCursor();

        $value = $score === '' ? null : course_notebook_score($score);
        $same = $previous
            ? course_notebook_score($previous['score']) === $value && $previous['feedback'] === $feedback
            : $value === null && $feedback === '';

        // 같은 내용이면 새 이력을 만들지 않는다.
        if ($same) {
            $answer['grade_id'] = $previous ? intval($previous['grade_id']) : 0;
        } else {
            if ((string)($previous ? $previous['grade_id'] : 0) !== ($_POST['grade_id'] ?? null)) {
                $dbh->rollBack();
                notebook_grade_fail(409, '다른 화면에서 먼저 채점했습니다. 화면을 새로고침해 확인해 주세요.');
            }
            $dbh->prepare(
                'INSERT INTO course_notebook_grade (submission_id, score, feedback, graded_by)
                 VALUES (?, ?, ?, ?)'
            )->execute(array($submission_id, $value, $feedback, $teacher));
            $answer['grade_id'] = intval($dbh->lastInsertId());
        }
        $answer['score'] = $value;
        $answer['released'] = $grading['released'];
    }

    $dbh->commit();
} catch (Throwable $e) {
    if ($dbh instanceof PDO && $dbh->inTransaction()) {
        $dbh->rollBack();
    }
    if ($e instanceof InvalidArgumentException) {
        notebook_grade_fail(400, $e->getMessage());
    }
    error_log('[course_notebook_grade] ' . $e->getMessage());
    notebook_grade_fail(500, '저장하지 못했습니다. 잠시 뒤 다시 시도해 주세요.');
}

course_notebook_json($answer);
