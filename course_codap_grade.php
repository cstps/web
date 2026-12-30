<?php

/**
 * 교사의 시각화 채점. POST로 받고 JSON으로 답한다.
 *   action=grade    제출본의 점수와 의견 저장
 *   action=setting  활동의 만점과 학생 공개 여부 저장
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_codap.inc.php');

$action = $_POST['action'] ?? '';
$submission_id = course_notebook_id($_POST['submission_id'] ?? null);

if ($action === 'grade') {
    $rows = course_codap_user() !== '' && $submission_id > 0
        ? pdo_query('SELECT activity_id FROM course_codap_submission WHERE submission_id = ? LIMIT 1', $submission_id)
        : array();
    $codap = course_codap_post(intval($rows[0]['activity_id'] ?? 0));
} else {
    $codap = course_codap_post();
}

if ($codap === null || !course_codap_can_edit($codap)) {
    course_codap_fail(403, 'closed', '채점할 수 없습니다. 담당 교사 권한과 수업 상태를 확인해 주세요.');
}

global $dbh;
$activity_id = intval($codap['activity_id']);
$teacher = course_codap_user();
$answer = array('ok' => true);

try {
    $dbh->beginTransaction();

    // 만점 변경과 점수 저장이 겹치지 않도록 활동을 잠근다.
    $lock = $dbh->prepare('SELECT max_score, is_released FROM course_codap WHERE activity_id = ? FOR UPDATE');
    $lock->execute(array($activity_id));
    $setting = $lock->fetch(PDO::FETCH_ASSOC);
    $lock->closeCursor();

    if ($action === 'setting') {
        $max = $_POST['max_score'] ?? null;

        if (!is_string($max) || preg_match('/^[1-9][0-9]{0,3}$/D', $max) !== 1 || intval($max) > 1000) {
            throw new CourseCodapException(400, 'request', '만점은 1부터 1000까지의 정수로 입력해 주세요.');
        }
        foreach (course_codap_submissions($activity_id) as $item) {
            if ($item['score'] !== null && (float)$item['score'] > intval($max)) {
                throw new CourseCodapException(400, 'request', '이미 준 점수 가운데 ' . $item['score'] . '점이 있어 만점을 더 낮출 수 없습니다.');
            }
        }

        $released = ($_POST['released'] ?? '') === '1' ? 1 : 0;
        $dbh->prepare('UPDATE course_codap SET max_score = ?, is_released = ? WHERE activity_id = ?')
            ->execute(array(intval($max), $released, $activity_id));
        $answer['grading'] = array('max' => intval($max), 'released' => $released === 1);
    } elseif ($action === 'grade') {
        $score = $_POST['score'] ?? null;

        if (!is_string($score) || preg_match('/^(|[0-9]{1,4}(\.[0-9])?)$/D', $score) !== 1) {
            throw new CourseCodapException(400, 'request', '점수는 숫자로 입력해 주세요. 소수점 아래 한 자리까지 쓸 수 있습니다.');
        }
        if ($score !== '' && (float)$score > intval($setting['max_score'])) {
            throw new CourseCodapException(400, 'request', '만점은 ' . intval($setting['max_score']) . '점입니다.');
        }

        $feedback = trim(course_codap_text($_POST['feedback'] ?? null, COURSE_CODAP_MAX_FEEDBACK, '의견'));
        $select = $dbh->prepare(
            'SELECT grade_id, score, feedback FROM course_codap_grade WHERE submission_id = ? ORDER BY grade_id DESC LIMIT 1'
        );
        $select->execute(array($submission_id));
        $previous = $select->fetch(PDO::FETCH_ASSOC);
        $select->closeCursor();

        $feedback_json = course_codap_encode($feedback);
        $value = $score === '' ? null : course_codap_score($score);
        $same = $previous
            ? course_codap_score($previous['score']) === $value && $previous['feedback'] === $feedback_json
            : $value === null && $feedback === '';

        // 같은 내용이면 새 이력을 만들지 않는다.
        if ($same) {
            $answer['grade_id'] = $previous ? intval($previous['grade_id']) : 0;
        } else {
            if ((string)($previous ? $previous['grade_id'] : 0) !== ($_POST['grade_id'] ?? null)) {
                throw new CourseCodapException(409, 'conflict', '다른 화면에서 먼저 채점했습니다. 화면을 새로고침해 확인해 주세요.');
            }
            $dbh->prepare('INSERT INTO course_codap_grade (submission_id, score, feedback, graded_by) VALUES (?, ?, ?, ?)')
                ->execute(array($submission_id, $value, $feedback_json, $teacher));
            $answer['grade_id'] = intval($dbh->lastInsertId());
        }
        $answer['released'] = intval($setting['is_released']) === 1;
    } else {
        throw new CourseCodapException(400, 'request', '지원하지 않는 요청입니다.');
    }

    $dbh->commit();
} catch (Throwable $e) {
    course_codap_caught($e, 'course_codap_grade');
}

course_codap_json($answer);
