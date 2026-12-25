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

        if (isset($source->metadata->editable) && (
            $cell->source !== $source->source || $cell->cell_type !== $source->cell_type
        )) {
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
                'at' => (string)$row['submitted_at']
            );
        }
    }

    return array_values($list);
}
