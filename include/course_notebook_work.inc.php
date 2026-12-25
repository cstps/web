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
        isset($_SESSION[$OJ_NAME . '_source_browser'])
    );
}

function course_notebook_blocks_clipboard($notebook, $context)
{
    return $context !== '' || intval($notebook['block_code_clipboard']) === 1;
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
function course_notebook_class_progress($activity_id, $course_id)
{
    $students = pdo_query(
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
            $list[] = array('id' => $cell->id, 'template' => $cell->source, 'question' => $question);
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
