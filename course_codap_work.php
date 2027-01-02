<?php

/**
 * 학생의 시각화 작업 저장과 제출. POST로 받고 JSON으로 답한다.
 *   action=draft   작업 저장. 바뀐 것만 보낸다: document(파일, gzip 가능), answers(JSON)
 *   action=submit  제출. document, answers, images(그래프 그림 목록)를 모두 보낸다.
 *   action=time    평가의 남은 시간 확인
 *   action=begin, leave, back  평가 시작 확인, 화면 이탈과 복귀 기록
 */

ob_start();

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/course_codap.inc.php');

exam_lock_enforce();

$codap = course_codap_post();
$user_id = course_codap_user();
$action = $_POST['action'] ?? '';
global $dbh;

try {
    if ($codap === null || course_codap_access($codap) !== 'student' || intval($codap['course_status']) !== 1) {
        throw new CourseCodapException(403, 'closed', '지금은 이 활동에 저장할 수 없습니다. 활동이 비공개로 바뀌었거나 수업이 끝났습니다.');
    }

    $activity_id = intval($codap['activity_id']);
    $exam_left = course_notebook_exam_left($codap);

    if (in_array($action, array('time', 'begin', 'leave', 'back'), true)) {
        $state = course_codap_state($codap, $user_id, COURSE_CODAP_EXAM_GRACE);
        if ($state['block'] !== '') {
            throw new CourseCodapException(403, 'closed', $state['block']);
        }
        session_write_close();
        if ($action !== 'time' && $exam_left > 0 && intval($codap['record_leave']) === 1) {
            course_notebook_store_leave($activity_id, $user_id, $action, $_POST);
        }
        $answer = array('ok' => true, 'exam_left' => $exam_left);
        if ($action !== 'time') {
            $answer['leave'] = course_notebook_leave_summary($activity_id, $user_id);
        }
        course_codap_json($answer);
    }

    if ($action !== 'draft' && $action !== 'submit') {
        throw new CourseCodapException(400, 'request', '지원하지 않는 요청입니다.');
    }
    if ($action === 'submit' && intval($codap['allow_submit']) !== 1) {
        throw new CourseCodapException(403, 'closed', '이 활동은 제출을 받지 않습니다.');
    }

    // 화면을 연 때가 평가 중이면 그 시작 시각, 아니면 빈 문자열. 평가가 막 끝났을 때 보낸 것은 받아 준다.
    $context = $_POST['context'] ?? '';
    $state = course_codap_state($codap, $user_id, $context === '' ? 0 : COURSE_CODAP_EXAM_GRACE);
    if ($state['block'] !== '') {
        throw new CourseCodapException(403, 'closed', $state['block']);
    }
    if ($state['over']) {
        throw new CourseCodapException(403, 'closed', '끝난 평가입니다. 더 고칠 수 없습니다.');
    }
    // 평가를 시작하기 전에 연 화면의 작업은 평소 작업에 저장해 잃지 않게 한다. 제출은 받지 않는다.
    $late = $context === '' && $state['since'] !== null && $action === 'draft';
    if (!$late && $context !== ($state['since'] ?? '')) {
        throw new CourseCodapException(409, 'context', '평가 상태가 바뀌었습니다. 화면을 새로고침해 주세요.');
    }
    $scope = $late ? COURSE_NOTEBOOK_NORMAL_SCOPE : $state['scope'];

    $revision = $_POST['revision'] ?? null;
    if (!is_string($revision) || preg_match('/^(0|[1-9][0-9]{0,18})$/D', $revision) !== 1) {
        throw new CourseCodapException(400, 'request', '저장 정보가 올바르지 않습니다. 화면을 새로고침해 주세요.');
    }

    // 이후에는 세션을 쓰지 않으므로 다른 요청이 기다리지 않게 한다.
    session_write_close();

    $questions = course_codap_questions($codap);
    $document = isset($_FILES['document']) ? course_codap_read_document($_FILES['document']) : null;
    $answers = isset($_POST['answers']) ? course_codap_read_answers($_POST['answers'], $questions) : null;
    $graphs = course_codap_count($_POST['graphs'] ?? null);

    if ($action === 'submit' ? $document === null || $answers === null : $document === null && $answers === null) {
        throw new CourseCodapException(400, 'request', '저장할 내용이 없습니다.');
    }

    $images = $action === 'submit' ? course_codap_read_images($_POST['images'] ?? null) : array();
    $answer = array('ok' => true, 'exam_left' => $exam_left);

    $dbh->beginTransaction();

    // 같은 학생의 저장과 제출을 차례로 처리하고 수강 상태를 다시 확인한다.
    // 문제은행에는 수강 상태가 없으므로 제출할 때만 문제를 잠근다.
    if (notebook_problem_is($codap)) {
        $status = 1;
        if ($action === 'submit') {
            $lock = $dbh->prepare('SELECT activity_id FROM notebook_problem WHERE activity_id = ? FOR UPDATE');
            $lock->execute(array($activity_id));
            $lock->closeCursor();
        }
    } else {
        $lock = $dbh->prepare('SELECT status FROM course_student WHERE course_id = ? AND user_id = ? FOR UPDATE');
        $lock->execute(array(intval($codap['course_id']), $user_id));
        $status = $lock->fetchColumn();
        $lock->closeCursor();
    }

    if ($status === false || intval($status) !== 1) {
        throw new CourseCodapException(403, 'closed', '수강 상태가 바뀌어 저장할 수 없습니다.');
    }

    $select = $dbh->prepare(
        'SELECT CAST(revision AS CHAR) FROM course_codap_draft WHERE activity_id = ? AND user_id = ? AND exam_started = ? FOR UPDATE'
    );
    $select->execute(array($activity_id, $user_id, $scope));
    $current = $select->fetchColumn();
    $select->closeCursor();

    if (($current === false ? '0' : (string)$current) !== $revision) {
        throw new CourseCodapException(409, 'conflict', '다른 기기나 화면에서 저장한 내용이 있습니다.',
            array('revision' => $current === false ? '0' : (string)$current));
    }

    if ($current === false) {
        $dbh->prepare(
            'INSERT INTO course_codap_draft (activity_id, user_id, exam_started, document_gz, document_sha256, answers_json, graph_count)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute(array(
            $activity_id, $user_id, $scope, $document['gz'] ?? null, $document['sha256'] ?? '',
            course_codap_encode((object)($answers ?? array())), $graphs
        ));
        $answer['revision'] = '1';
    } else {
        $sets = array('revision = revision + 1', 'updated_at = CURRENT_TIMESTAMP');
        $values = array();
        if ($document !== null) {
            array_push($sets, 'document_gz = ?', 'document_sha256 = ?', 'graph_count = ?');
            array_push($values, $document['gz'], $document['sha256'], $graphs);
        }
        if ($answers !== null) {
            $sets[] = 'answers_json = ?';
            $values[] = course_codap_encode((object)$answers);
        }
        $dbh->prepare('UPDATE course_codap_draft SET ' . implode(', ', $sets) . ' WHERE activity_id = ? AND user_id = ? AND exam_started = ?')
            ->execute(array_merge($values, array($activity_id, $user_id, $scope)));
        $answer['revision'] = (string)(intval($current) + 1);
    }

    if ($action === 'submit') {
        // 제출할 때의 질문을 함께 남긴다.
        $record = course_codap_encode(array_map(static function ($question) use ($answers) {
            return array('id' => $question['id'], 'question' => $question['text'], 'answer' => $answers[$question['id']] ?? '');
        }, $questions));
        $hash = hash('sha256', $document['sha256'] . $record);

        $last = $dbh->prepare(
            'SELECT submission_no, content_sha256, submitted_at FROM course_codap_submission
             WHERE activity_id = ? AND user_id = ? ORDER BY submission_no DESC LIMIT 1 FOR UPDATE'
        );
        $last->execute(array($activity_id, $user_id));
        $previous = $last->fetch(PDO::FETCH_ASSOC);
        $last->closeCursor();

        // 단추를 두 번 누르거나 응답이 끊겨 다시 보낸 경우 같은 제출을 만들지 않는다.
        $answer['repeat'] = $previous && $previous['content_sha256'] === $hash &&
            ($state['since'] === null || $previous['submitted_at'] >= $state['since']);

        if (!$answer['repeat']) {
            $no = $previous ? intval($previous['submission_no']) : 0;
            if ($no >= COURSE_CODAP_MAX_SUBMISSIONS) {
                throw new CourseCodapException(403, 'limit', '제출은 ' . COURSE_CODAP_MAX_SUBMISSIONS . '번까지 할 수 있습니다.');
            }
            $dbh->prepare(
                'INSERT INTO course_codap_submission
                    (activity_id, user_id, submission_no, document_gz, answers_json, images_json, content_sha256, graph_count)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute(array(
                $activity_id, $user_id, $no + 1, $document['gz'], $record, course_codap_encode($images), $hash, $graphs
            ));
            $submission_id = intval($dbh->lastInsertId());
            if (notebook_problem_is($codap)) {
                notebook_problem_grade($dbh, 'codap', $activity_id, $submission_id,
                    notebook_problem_codap_cells($questions), $answers);
            }
        }
    }

    $dbh->commit();

    if ($action === 'submit') {
        $answer['submissions'] = course_codap_student_submissions($codap, $user_id, $state['since']);
    }
} catch (Throwable $e) {
    course_codap_caught($e, 'course_codap_work');
}

course_codap_json($answer);
