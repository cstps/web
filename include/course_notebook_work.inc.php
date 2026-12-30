<?php

/**
 * Course Notebook 학생 작업(초안, 제출)과 교사 확인 함수.
 * course_notebook.inc.php를 먼저 불러온 뒤 사용한다.
 */

require_once(dirname(__DIR__) . '/scripts/course_simulation_performance_policy.php');

const COURSE_NOTEBOOK_NORMAL_SCOPE = '1000-01-01 00:00:00';
const COURSE_NOTEBOOK_MAX_SUBMISSIONS = 50;

// 화면이 이유별로 다르게 안내할 수 있는 저장 거부
class CourseNotebookWorkException extends RuntimeException
{
    public $reason;

    public function __construct($reason, $message)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

/**
 * 현재 학생에게 적용되는 수행모드 시작 시각. 적용되지 않으면 빈 문자열.
 * 시뮬레이션과 같은 기준을 쓴다. 확인에 실패하면 예외가 난다.
 */
function course_notebook_context($user_id)
{
    global $OJ_NAME;

    return (string)simulation_performance_history_cutoff(
        $user_id,
        isset($_SESSION[$OJ_NAME . '_source_browser']),
        false
    );
}

function course_notebook_blocks_clipboard($notebook, $context)
{
    return $context !== '' || intval($notebook['block_code_clipboard']) === 1 ||
        course_notebook_exam_left($notebook) > 0;
}

function course_notebook_draft($activity_id, $user_id, $context)
{
    $rows = pdo_query(
        'SELECT content_json, CAST(revision AS CHAR) AS revision,
                CAST(base_revision AS CHAR) AS base_revision, updated_at
         FROM course_notebook_draft
         WHERE activity_id = ? AND user_id = ? AND performance_started_at = ?
         LIMIT 1',
        $activity_id,
        $user_id,
        $context === '' ? COURSE_NOTEBOOK_NORMAL_SCOPE : $context
    );

    if ($rows === false) {
        throw new RuntimeException('Notebook 초안 조회 실패');
    }

    return $rows[0] ?? null;
}

// 학생에게 보여 줄 제출 이력. 수행모드 중에는 시작 이후의 제출만 보인다.
function course_notebook_submissions($activity_id, $user_id, $context)
{
    $rows = pdo_query(
        'SELECT submission_id, submission_no, submitted_at
         FROM course_notebook_submission
         WHERE activity_id = ? AND user_id = ? AND submitted_at >= ?
         ORDER BY submission_no DESC',
        $activity_id,
        $user_id,
        $context === '' ? COURSE_NOTEBOOK_NORMAL_SCOPE : $context
    );

    if ($rows === false) {
        throw new RuntimeException('Notebook 제출 이력 조회 실패');
    }

    return array_map(function ($row) {
        return array(
            'id' => intval($row['submission_id']),
            'no' => intval($row['submission_no']),
            'at' => (string)$row['submitted_at']
        );
    }, $rows);
}

/**
 * 교사가 잠근 셀을 원본대로 되돌린다.
 * 화면의 잠금은 우회할 수 있으므로 저장, 제출, 표시할 때마다 서버에서 적용한다.
 * 학생이 만든 셀에는 잠금 표시를 남기지 않는다.
 */
function course_notebook_apply_locks($student_json, $original_json)
{
    $student = json_decode($student_json);
    $original = json_decode($original_json);
    $locked = array();
    $present = array();

    foreach ($original->cells as $cell) {
        if (isset($cell->metadata->editable) || isset($cell->metadata->deletable)) {
            $locked[$cell->id] = $cell;
        }
    }

    foreach ($student->cells as $cell) {
        $present[$cell->id] = true;

        if (!isset($locked[$cell->id])) {
            $cell->metadata = new stdClass();
            continue;
        }

        $source = $locked[$cell->id];
        $cell->metadata = $source->metadata;

        if (
            $cell->cell_type !== $source->cell_type ||
            (isset($source->metadata->editable) && $cell->source !== $source->source)
        ) {
            foreach (array_keys(get_object_vars($cell)) as $name) {
                unset($cell->$name);
            }
            foreach (get_object_vars($source) as $name => $value) {
                $cell->$name = $value;
            }
        }
    }

    // 지울 수 없는 셀이 빠졌으면 원본에서 바로 앞에 있던 셀 뒤에 다시 넣는다.
    $previous = null;

    foreach ($original->cells as $cell) {
        if (isset($cell->metadata->deletable) && !isset($present[$cell->id])) {
            $at = 0;
            foreach ($student->cells as $index => $item) {
                if ($item->id === $previous) {
                    $at = $index + 1;
                }
            }
            array_splice($student->cells, $at, 0, array($cell));
            $present[$cell->id] = true;
        }
        if (isset($present[$cell->id])) {
            $previous = $cell->id;
        }
    }

    return json_encode($student, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function course_notebook_progress($values)
{
    $numbers = array();

    foreach (array('total_cells', 'run_cells', 'error_cells') as $name) {
        $value = $values[$name] ?? '0';
        $numbers[] = is_string($value) && preg_match('/^[0-9]{1,3}$/D', $value) === 1
            ? intval($value) : 0;
    }

    return $numbers;
}

/**
 * 초안을 저장하고 새 버전을 돌려준다. 호출자가 트랜잭션을 시작해야 한다.
 * 내용이 같으면 버전을 올리지 않고 진행 상황만 갱신한다.
 */
function course_notebook_store_draft(PDO $db, $key, $content, $base_revision, $revision, $progress)
{
    $select = $db->prepare(
        'SELECT content_json, CAST(revision AS CHAR) AS revision
         FROM course_notebook_draft
         WHERE activity_id = ? AND user_id = ? AND performance_started_at = ?
         FOR UPDATE'
    );
    $select->execute($key);
    $draft = $select->fetch(PDO::FETCH_ASSOC);
    $select->closeCursor();

    if (!$draft) {
        if ($revision !== '0') {
            throw new CourseNotebookWorkException('conflict', '저장된 작업이 바뀌었습니다.');
        }
        $db->prepare(
            'INSERT INTO course_notebook_draft
                (activity_id, user_id, performance_started_at, content_json, base_revision,
                 total_cells, run_cells, error_cells)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute(array_merge($key, array($content, $base_revision), $progress));
        return '1';
    }

    $same = $draft['content_json'] === $content;

    if (!$same && $draft['revision'] !== $revision) {
        throw new CourseNotebookWorkException('conflict', '다른 기기나 화면에서 저장한 내용이 있습니다.');
    }

    $db->prepare(
        'UPDATE course_notebook_draft
         SET content_json = ?, base_revision = ?, revision = revision + ?,
             total_cells = ?, run_cells = ?, error_cells = ?, updated_at = CURRENT_TIMESTAMP
         WHERE activity_id = ? AND user_id = ? AND performance_started_at = ?'
    )->execute(array_merge(array($content, $base_revision, $same ? 0 : 1), $progress, $key));

    return $same ? $draft['revision'] : (string)(intval($draft['revision']) + 1);
}

// 교사용: 활성 수강생 전체의 작업과 제출 현황. 시작하지 않은 학생도 포함한다.
// 문제은행에는 수강생이 없으므로 작업을 시작한 회원을 보인다.
function course_notebook_class_progress($activity_id, $course_id)
{
    $students = notebook_problem_bank()['course_id'] === intval($course_id)
        ? notebook_problem_members($activity_id)
        : pdo_query(
        'SELECT cs.user_id, cs.student_no, u.nick
         FROM course_student cs
         LEFT JOIN users u ON u.user_id = cs.user_id
         WHERE cs.course_id = ? AND cs.status = 1
         ORDER BY cs.student_no, cs.user_id',
        $course_id
    );
    $drafts = pdo_query(
        'SELECT user_id, updated_at, total_cells, run_cells, error_cells,
                TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age
         FROM course_notebook_draft
         WHERE activity_id = ?
         ORDER BY updated_at',
        $activity_id
    );
    $submissions = pdo_query(
        'SELECT submission_id, user_id, submission_no, submitted_at
         FROM course_notebook_submission
         WHERE activity_id = ?
         ORDER BY submission_no',
        $activity_id
    );

    if ($students === false || $drafts === false || $submissions === false) {
        throw new RuntimeException('Notebook 진행 현황 조회 실패');
    }

    $grades = course_notebook_grades($activity_id);
    $list = array();

    foreach ($students as $row) {
        $list[strtolower($row['user_id'])] = array(
            'id' => (string)$row['user_id'],
            'no' => (string)($row['student_no'] ?? ''),
            'name' => (string)($row['nick'] ?? ''),
            'draft' => null,
            'submissions' => array()
        );
    }
    // 뒤에 오는 최근 작업이 남는다.
    foreach ($drafts as $row) {
        $key = strtolower($row['user_id']);
        if (isset($list[$key])) {
            $list[$key]['draft'] = array(
                'at' => (string)$row['updated_at'], 'age' => max(0, intval($row['age'])),
                'total' => intval($row['total_cells']), 'run' => intval($row['run_cells']),
                'errors' => intval($row['error_cells'])
            );
        }
    }
    foreach ($submissions as $row) {
        $key = strtolower($row['user_id']);
        if (isset($list[$key])) {
            $list[$key]['submissions'][] = array(
                'id' => intval($row['submission_id']), 'no' => intval($row['submission_no']),
                'at' => (string)$row['submitted_at'],
                'score' => $grades[$row['submission_id']]['score'] ?? null,
                'feedback' => ($grades[$row['submission_id']]['feedback'] ?? '') !== ''
            );
        }
    }

    return array_values($list);
}

/**
 * 교사 원본의 답 칸. 바로 앞의 설명 셀을 질문으로 본다.
 * 답을 썼는지는 원본에 있던 글(template)과 비교해 판단한다.
 */
function course_notebook_answer_cells($original_json)
{
    $list = array();
    $question = '';

    foreach (json_decode($original_json)->cells as $cell) {
        if ($cell->cell_type !== 'markdown') {
            continue;
        }
        if (isset($cell->metadata->answer)) {
            $list[] = array(
                'id' => $cell->id, 'template' => $cell->source, 'question' => $question,
                'choice' => $cell->metadata->choice ?? 0
            );
        } else {
            $question = $cell->source;
        }
    }

    return $list;
}

/**
 * 교사용: 학생별 답. 마지막 제출본을 쓰고, 제출하지 않았으면 작업 중인 내용을 쓴다.
 * 제출본에는 그림이 들어 있어 클 수 있으므로 한 부씩 읽고 답만 남긴다.
 */
function course_notebook_class_answers($activity_id, $students, $answer_ids)
{
    $wanted = array_fill_keys($answer_ids, true);

    foreach ($students as $index => $student) {
        $last = end($student['submissions']);
        $rows = array();

        if ($last) {
            $rows = pdo_query(
                'SELECT content_json FROM course_notebook_submission WHERE submission_id = ? LIMIT 1',
                $last['id']
            );
        } elseif ($student['draft'] !== null) {
            $rows = pdo_query(
                'SELECT content_json FROM course_notebook_draft
                 WHERE activity_id = ? AND user_id = ? ORDER BY updated_at DESC LIMIT 1',
                $activity_id,
                $student['id']
            );
        }

        if ($rows === false) {
            throw new RuntimeException('Notebook 답 조회 실패');
        }

        $answers = array();
        $content = isset($rows[0]) ? json_decode($rows[0]['content_json']) : null;
        unset($rows);

        foreach ($content->cells ?? array() as $cell) {
            if (isset($wanted[$cell->id])) {
                $answers[$cell->id] = $cell->source;
            }
        }

        $students[$index] = array(
            'id' => $student['id'], 'no' => $student['no'], 'name' => $student['name'],
            'submission' => $last ? $last : null,
            'started' => $student['draft'] !== null || (bool)$last,
            'answers' => (object)$answers
        );
    }

    return $students;
}

// 활동의 채점 설정
function course_notebook_grading($activity_id)
{
    $rows = pdo_query(
        'SELECT max_score, is_released FROM course_notebook_grading WHERE activity_id = ? LIMIT 1',
        $activity_id
    );

    if ($rows === false) {
        throw new RuntimeException('Notebook 채점 설정 조회 실패');
    }

    return array(
        'max' => intval($rows[0]['max_score'] ?? 100),
        'released' => intval($rows[0]['is_released'] ?? 0) === 1
    );
}

// 85.0은 85, 7.5는 7.5로 표시한다.
function course_notebook_score($value)
{
    return $value === null ? null : (string)(float)$value;
}

// 제출본별 마지막 점수와 의견. $user_id를 주면 그 학생의 것만 돌려준다.
function course_notebook_grades($activity_id, $user_id = null)
{
    $rows = pdo_query(
        'SELECT g.grade_id, g.submission_id, g.score, g.feedback, g.graded_at
         FROM course_notebook_grade g
         JOIN (
             SELECT MAX(x.grade_id) AS grade_id
             FROM course_notebook_submission s
             JOIN course_notebook_grade x ON x.submission_id = s.submission_id
             WHERE s.activity_id = ?' . ($user_id === null ? '' : ' AND s.user_id = ?') . '
             GROUP BY x.submission_id
         ) latest ON latest.grade_id = g.grade_id',
        ...($user_id === null ? array($activity_id) : array($activity_id, $user_id))
    );

    if ($rows === false) {
        throw new RuntimeException('Notebook 점수 조회 실패');
    }

    $grades = array();

    foreach ($rows as $row) {
        $grades[$row['submission_id']] = array(
            'id' => intval($row['grade_id']),
            'score' => course_notebook_score($row['score']),
            'feedback' => (string)$row['feedback'],
            'at' => (string)$row['graded_at']
        );
    }

    return $grades;
}

/**
 * 학생에게 보여 줄 제출 이력에 공개된 점수와 의견을 붙인다.
 * 공개하지 않은 채점은 있다는 사실도 알리지 않는다.
 */
function course_notebook_with_grades($submissions, $activity_id, $user_id)
{
    $grading = course_notebook_grading($activity_id);

    if (!$grading['released']) {
        return $submissions;
    }

    $grades = course_notebook_grades($activity_id, $user_id);

    foreach ($submissions as $index => $item) {
        $grade = $grades[$item['id']] ?? null;
        if ($grade !== null && ($grade['score'] !== null || $grade['feedback'] !== '')) {
            $submissions[$index]['grade'] = array(
                'score' => $grade['score'], 'max' => $grading['max'], 'feedback' => $grade['feedback']
            );
        }
    }

    return $submissions;
}

// ----- 평가: 화면 이탈 기록과 객관식 채점 -----

// 활동의 평가 설정. 아직 없으면 기본값.
function course_notebook_exam($activity_id)
{
    $rows = pdo_query(
        'SELECT minutes, only_open, lock_others, record_leave, answer_key, started_at, ends_at,
                GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, NOW(), ends_at), 0)) AS time_left
         FROM course_notebook_exam WHERE activity_id = ? LIMIT 1',
        $activity_id
    );

    if ($rows === false) {
        throw new RuntimeException('Notebook 평가 설정 조회 실패');
    }

    $row = $rows[0] ?? array();

    return array(
        'exists' => (bool)$row,
        'minutes' => intval($row['minutes'] ?? 50),
        'only_open' => intval($row['only_open'] ?? 1) === 1,
        'lock_others' => intval($row['lock_others'] ?? 0) === 1,
        'record_leave' => intval($row['record_leave'] ?? 1) === 1,
        'key' => (string)($row['answer_key'] ?? ''),
        'started_at' => $row['started_at'] ?? null,
        'ends_at' => $row['ends_at'] ?? null,
        'left' => intval($row['time_left'] ?? 0)
    );
}

// 학생이 평가를 시작했는지와 화면을 벗어난 횟수, 시간
function course_notebook_leave_summary($activity_id, $user_id)
{
    $rows = pdo_query(
        "SELECT COALESCE(SUM(kind = 'start'), 0) AS started,
                COALESCE(SUM(kind <> 'start'), 0) AS times,
                COALESCE(SUM(IF(kind <> 'start', seconds, 0)), 0) AS seconds
         FROM course_notebook_leave WHERE activity_id = ? AND user_id = ?",
        $activity_id,
        $user_id
    );

    if ($rows === false) {
        throw new RuntimeException('화면 이탈 기록 조회 실패');
    }

    return array(
        'started' => intval($rows[0]['started']) > 0,
        'times' => intval($rows[0]['times']), 'seconds' => intval($rows[0]['seconds'])
    );
}

/**
 * 학생 화면이 알려 온 시작, 이탈, 복귀를 기록한다. 시각은 서버 시계를 쓴다.
 * 이탈을 알리는 요청이 끊겼어도 복귀할 때 보낸 시간으로 기록을 남긴다.
 */
function course_notebook_store_leave($activity_id, $user_id, $action, $values)
{
    if ($action === 'begin') {
        $values = array('id' => 'start', 'kind' => 'start');
    }

    $id = $values['id'] ?? null;
    $kind = $values['kind'] ?? null;
    $seconds = $values['seconds'] ?? '0';

    // 화면을 닫았다가 다시 연 경우: 돌아오지 않은 기록을 모두 닫는다.
    if ($action === 'back' && $id === 'open') {
        if (pdo_query(
            'UPDATE course_notebook_leave SET seconds = GREATEST(0, TIMESTAMPDIFF(SECOND, left_at, NOW()))
             WHERE activity_id = ? AND user_id = ? AND seconds IS NULL',
            $activity_id,
            $user_id
        ) === false) {
            throw new RuntimeException('화면 복귀 기록 실패');
        }
        return;
    }

    if (
        !is_string($id) || preg_match('/^[a-z0-9]{5,16}$/D', $id) !== 1 ||
        !in_array($kind, array('start', 'hidden', 'blur', 'split'), true) ||
        !is_string($seconds) || preg_match('/^[0-9]{1,5}$/D', $seconds) !== 1
    ) {
        return;
    }

    // 한 학생이 기록을 지나치게 많이 만들지 못하게 한다.
    if (course_notebook_leave_summary($activity_id, $user_id)['times'] >= 1000) {
        return;
    }

    $done = $action === 'leave' ? null : intval($seconds);

    if (pdo_query(
        'INSERT INTO course_notebook_leave (activity_id, user_id, client_id, kind, left_at, seconds)
         VALUES (?, ?, ?, ?, NOW() - INTERVAL ? SECOND, ?)
         ON DUPLICATE KEY UPDATE seconds = IF(? = 1 AND seconds IS NULL,
             GREATEST(0, TIMESTAMPDIFF(SECOND, left_at, NOW())), seconds)',
        $activity_id, $user_id, $id, $kind, intval($seconds), $done, $action === 'back' ? 1 : 0
    ) === false) {
        throw new RuntimeException('화면 이탈 기록 실패');
    }
}

// 교사용: 학생별 화면 이탈 기록. 돌아오지 않은 기록은 지금(또는 평가가 끝난 때)까지의 시간으로 센다.
function course_notebook_leaves($activity_id)
{
    $rows = pdo_query(
        "SELECT v.user_id, v.kind, v.left_at, v.seconds IS NULL AS away,
                COALESCE(v.seconds, GREATEST(0, TIMESTAMPDIFF(SECOND, v.left_at, LEAST(NOW(), COALESCE(x.ends_at, NOW()))))) AS seconds
         FROM course_notebook_leave v
         LEFT JOIN course_notebook_exam x ON x.activity_id = v.activity_id
         WHERE v.activity_id = ?
         ORDER BY v.left_at, v.leave_id",
        $activity_id
    );

    if ($rows === false) {
        throw new RuntimeException('화면 이탈 기록 조회 실패');
    }

    $list = array();
    foreach ($rows as $row) {
        $list[strtolower($row['user_id'])][] = array(
            'kind' => (string)$row['kind'], 'at' => (string)$row['left_at'],
            'seconds' => intval($row['seconds']), 'away' => intval($row['away']) === 1
        );
    }

    return $list;
}

/**
 * 객관식 정답 글을 읽는다. 한 줄에 "문항번호 정답 배점"이며, 정답이 여럿이면 2,4처럼 쓰고
 * 모두 맞은 것으로 처리할 때는 "모두"라고 쓴다. $choices는 문항별 보기 수이다.
 */
function course_notebook_read_key($text, $choices)
{
    $key = array();

    foreach (preg_split('/\R/u', (string)$text) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (preg_match('/^([0-9]{1,3})\s+([1-5](?:,[1-5])*|모두)\s+([0-9]{1,3}(?:\.[0-9])?)$/u', $line, $part) !== 1) {
            throw new InvalidArgumentException('‘' . mb_substr($line, 0, 30, 'UTF-8') . '’ 줄을 읽을 수 없습니다. 1 3 2.5처럼 문항 번호, 정답, 배점을 띄어 써 주세요.');
        }
        $no = intval($part[1]);
        if ($no < 1 || $no > count($choices) || isset($key[$no])) {
            throw new InvalidArgumentException('문항 번호 ' . $no . '을 확인해 주세요. 객관식 문항은 ' . count($choices) . '개입니다.');
        }
        $answers = $part[2] === '모두' ? range(1, $choices[$no - 1]) : array_map('intval', explode(',', $part[2]));
        if (max($answers) > $choices[$no - 1]) {
            throw new InvalidArgumentException($no . '번 문항의 보기는 ' . $choices[$no - 1] . '개입니다.');
        }
        $key[$no] = array('answers' => $answers, 'points' => (float)$part[3], 'all' => $part[2] === '모두');
    }

    ksort($key);
    return $key;
}

// 답 칸 가운데 객관식만 순서대로
function course_notebook_choice_cells($cells)
{
    return array_values(array_filter($cells, function ($cell) {
        return $cell['choice'] > 0;
    }));
}

// $picked는 셀 id => 고른 번호. 점수, 만점, 틀린 문항 번호를 돌려준다.
function course_notebook_choice_score($cells, $key, $picked)
{
    $score = 0;
    $max = 0;
    $wrong = array();

    foreach ($key as $no => $item) {
        $value = intval($picked[$cells[$no - 1]['id']] ?? 0);
        $max += $item['points'];
        if ($item['all'] || in_array($value, $item['answers'], true)) {
            $score += $item['points'];
        } else {
            $wrong[] = $no;
        }
    }

    return array('score' => course_notebook_score($score), 'max' => course_notebook_score($max), 'wrong' => $wrong);
}
