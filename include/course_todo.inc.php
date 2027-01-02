<?php

/**
 * 학생 수업 화면의 ‘할 일’(아직 내지 않은 활동, 과제 마감, 새 점수·의견)과 활동별 제출 상태.
 *
 * 지금 할 수 있는 것만 보인다. 비공개 활동, 제출을 받지 않는 활동, 끝난 실습, 마감되어 낼 수 없는 과제,
 * 평가 시간에만 여는 활동은 넣지 않는다. 평가나 수행모드 중에는 호출하는 쪽에서 보이지 않게 한다.
 */

require_once(__DIR__ . '/course_work_record.inc.php');

const COURSE_TODO_PAGES = array(
    'notebook' => 'course_notebook_view.php?activity_id=', 'codap' => 'course_codap_view.php?activity_id=',
    'simulation' => 'course_simulation_view.php?activity_id=', 'assignment' => 'course_assignment_view.php?activity_id=',
    'contest' => 'contest.php?cid='
);

// 쓰던 내용이 저장되어 있는 활동 번호. 평가 중의 작업은 넣지 않는다.
function course_todo_drafts($course_id, $user_id)
{
    return array_map('intval', array_column(course_work_query(
        'SELECT d.activity_id FROM (
             SELECT activity_id FROM course_notebook_draft WHERE user_id = ? AND performance_started_at = ?
             UNION SELECT activity_id FROM course_codap_draft WHERE user_id = ? AND exam_started = ?
             UNION SELECT activity_id FROM course_simulation_draft WHERE user_id = ?
         ) d INNER JOIN course_activity a ON a.activity_id = d.activity_id WHERE a.course_id = ?',
        $user_id, COURSE_NOTEBOOK_NORMAL_SCOPE, $user_id, COURSE_NOTEBOOK_NORMAL_SCOPE, $user_id, $course_id), 'activity_id'));
}

/**
 * 활동 번호별 제출 상태. $rows는 course_work_student()의 결과이다.
 *   state: done(제출함), draft(쓰던 중), none(시작 전), missed(끝날 때까지 내지 않음), wait(아직 시작하지 않은 평가)
 *   text, note: 학생에게 보일 말.  counted: 제출해야 할 활동으로 셀지
 * 점수는 교사가 공개한 것과 그림의 자동 채점만 넣는다. 제출을 받지 않고 낸 것도 없는 활동은 넣지 않는다.
 */
function course_todo_states(array $rows, $course_id, $user_id, $active)
{
    $drafts = course_todo_drafts($course_id, $user_id);
    $released = array_map('intval', array_column(course_work_query(
        "SELECT a.activity_id FROM course_activity a
         LEFT JOIN course_notebook_grading n ON n.activity_id = a.activity_id
         LEFT JOIN course_codap v ON v.activity_id = a.activity_id
         WHERE a.course_id = ? AND (a.activity_type = 'simulation' OR n.is_released = 1 OR v.is_released = 1)",
        $course_id), 'activity_id'));
    // 평가 시간에만 여는 활동. 끝난 평가는 1, 아직 시작하지 않은 평가는 0.
    $exams = array_column(course_work_query(
        'SELECT x.activity_id, x.ends_at IS NOT NULL AS ended
         FROM course_notebook_exam x INNER JOIN course_activity a ON a.activity_id = x.activity_id
         WHERE a.course_id = ? AND x.only_open = 1', $course_id), 'ended', 'activity_id');
    $list = array();

    foreach ($rows as $row) {
        $id = $row['id'];
        $item = $row['submission'];

        if ($item !== null) {
            $time = strtotime($item['at']);
            $note = ($item['count'] > 1 ? $item['count'] . '번, 마지막 ' : '') . ($time ? date('n월 j일 H:i', $time) : $item['at']);
            if ($item['late']) {
                $note .= ', 마감 뒤 제출';
            }
            if ($item['score'] !== null && in_array($id, $released, true)) {
                $note .= ', ' . course_work_score($item['score']) . '점 / ' . course_work_score($item['max']) . '점';
            }
            $state = array('done', '제출함', $note);
        } elseif ($row['state'] !== 'missing') {
            continue;
        } elseif (isset($exams[$id])) {
            $state = intval($exams[$id]) === 1 || !$active ? array('missed', '제출하지 않음', '') : array('wait', '평가 시작 전', '');
        } elseif (!$active) {
            $state = array('missed', '제출하지 않음', '');
        } elseif (in_array($id, $drafts, true)) {
            $state = array('draft', '쓰던 중', '아직 제출하지 않음');
        } else {
            $state = array('none', '제출 전', '');
        }

        $list[$id] = array('state' => $state[0], 'text' => $state[1], 'note' => $state[2], 'counted' => $state[0] !== 'wait');
    }

    return $list;
}

// 활동 상태들을 세어 array(제출한 수, 제출해야 할 수)로 돌려준다.
function course_todo_count(array $states)
{
    $counted = array_filter($states, static function ($item) {
        return $item['counted'];
    });

    return array(count(array_filter($counted, static function ($item) {
        return $item['state'] === 'done';
    })), count($counted));
}

/**
 * $rows: course_work_student()의 결과.
 * $contests: 학생 화면에 보이는 코딩 실습. activity_id 대신 대회 번호를 쓴다.
 * 결과의 한 줄: type, title, lesson_no, url, note(설명), state(late, soon, normal)
 */
function course_todo_work(array $rows, $course_id, $user_id, array $contests)
{
    $list = array();
    $rows = array_filter($rows, static function ($row) {
        return $row['state'] === 'missing';
    });

    // 과제 마감은 DB의 시각으로 비교한다.
    $dues = array();
    foreach (course_work_query(
        'SELECT d.activity_id, d.allow_late, TIMESTAMPDIFF(MINUTE, NOW(), d.due_at) AS minutes
         FROM course_assignment d INNER JOIN course_activity a ON a.activity_id = d.activity_id
         WHERE a.course_id = ? AND d.due_at IS NOT NULL', $course_id
    ) as $row) {
        $dues[intval($row['activity_id'])] = $row;
    }

    // 평가 시간에만 여는 활동
    $exams = array_map('intval', array_column(course_work_query(
        'SELECT x.activity_id FROM course_notebook_exam x INNER JOIN course_activity a ON a.activity_id = x.activity_id
         WHERE a.course_id = ? AND x.only_open = 1', $course_id), 'activity_id'));

    // 쓰던 내용은 있지만 제출하지 않은 활동
    $drafts = course_todo_drafts($course_id, $user_id);

    foreach ($rows as $row) {
        $due = $row['type'] === 'assignment' ? ($dues[$row['id']] ?? null) : null;
        $minutes = $due !== null ? intval($due['minutes']) : null;

        if (in_array($row['id'], $exams, true) || ($minutes !== null && $minutes < 0 && intval($due['allow_late']) !== 1)) {
            continue;
        }
        $list[] = array(
            'type' => $row['type'], 'title' => $row['title'], 'lesson_no' => $row['lesson_no'], 'minutes' => $minutes,
            'url' => COURSE_TODO_PAGES[$row['type']] . $row['id'],
            'state' => $minutes === null ? 'normal' : ($minutes < 0 ? 'late' : ($minutes < 2880 ? 'soon' : 'normal')),
            'note' => $minutes !== null ? course_todo_due($row['due_at'], $minutes)
                : (in_array($row['id'], $drafts, true) ? '쓰던 내용이 있지만 아직 제출하지 않음' : '')
        );
    }

    foreach ($contests as $contest) {
        $problems = intval($contest['problem_count']);
        $solved = intval($contest['solved_count']);
        if ($problems > 0 && $solved < $problems && in_array($contest['lesson_status'], array('ongoing', 'unscheduled'), true)) {
            $list[] = array(
                'type' => 'contest', 'title' => (string)$contest['title'], 'lesson_no' => intval($contest['lesson_no']), 'minutes' => null,
                'url' => COURSE_TODO_PAGES['contest'] . intval($contest['contest_id']), 'state' => 'normal',
                'note' => '문제 ' . $problems . '개 중 ' . $solved . '개 해결'
            );
        }
    }

    // 마감이 있는 과제를 급한 순서로 먼저, 나머지는 차시 순서로. PHP 7.4의 정렬은 순서를 지키지 않으므로 처음 순서도 비교한다.
    $order = array_keys($list);
    usort($order, static function ($a, $b) use ($list) {
        $x = $list[$a];
        $y = $list[$b];
        return (($x['minutes'] === null) <=> ($y['minutes'] === null)) ?: ($x['minutes'] <=> $y['minutes'])
            ?: ($x['lesson_no'] <=> $y['lesson_no']) ?: ($a <=> $b);
    });

    return array_map(static function ($index) use ($list) {
        return $list[$index];
    }, $order);
}

function course_todo_due($due_at, $minutes)
{
    $time = strtotime((string)$due_at);
    $date = $time ? date('n월 j일 H:i', $time) : (string)$due_at;

    if ($minutes < 0) {
        return '마감 지남 (' . $date . '), 늦게라도 낼 수 있음';
    }

    return $date . '까지, ' . ($minutes < 60 ? $minutes . '분 남음'
        : ($minutes < 2880 ? intdiv($minutes, 60) . '시간 남음' : intdiv($minutes, 1440) . '일 남음'));
}

// 공개된 활동의 점수·의견 가운데 활동별 가장 새 번호. 자동 채점은 제출하자마자 보이므로 넣지 않는다.
function course_todo_grades($where, array $values)
{
    $list = array();

    foreach (array(
        'notebook' => 'INNER JOIN course_notebook_grading r ON r.activity_id = s.activity_id',
        'codap' => 'INNER JOIN course_codap r ON r.activity_id = s.activity_id'
    ) as $type => $join) {
        $list = array_merge($list, course_work_query(
            "SELECT s.activity_id, '$type' AS type, MAX(g.grade_id) AS grade_id
             FROM course_{$type}_submission s
             INNER JOIN course_{$type}_grade g ON g.submission_id = s.submission_id AND g.graded_by <> 'system'
             INNER JOIN course_activity a ON a.activity_id = s.activity_id AND a.status = 1 AND a.visible = 1
             $join AND r.is_released = 1
             WHERE $where GROUP BY s.activity_id",
            ...$values
        ));
    }

    return $list;
}

function course_todo_feedback($course_id, $user_id)
{
    $seen = array_column(course_work_query(
        'SELECT activity_id, grade_id FROM course_feedback_seen WHERE user_id = ?', $user_id), 'grade_id', 'activity_id');
    $activities = course_work_activities($course_id);
    $list = array();

    foreach (course_todo_grades('a.course_id = ? AND s.user_id = ?', array($course_id, $user_id)) as $row) {
        $id = intval($row['activity_id']);
        if (($activities[$id]['open'] ?? false) && intval($row['grade_id']) > intval($seen[$id] ?? 0)) {
            $list[] = array(
                'type' => $row['type'], 'title' => $activities[$id]['title'], 'lesson_no' => $activities[$id]['lesson_no'],
                'url' => COURSE_TODO_PAGES[$row['type']] . $id, 'note' => '', 'state' => 'new'
            );
        }
    }

    return $list;
}

// 학생이 활동 화면을 열면 점수·의견을 본 것으로 기억한다. 실패해도 활동 화면은 그대로 보인다.
function course_todo_seen($activity_id, $user_id)
{
    try {
        foreach (course_todo_grades('s.activity_id = ? AND s.user_id = ?', array($activity_id, $user_id)) as $row) {
            course_work_query(
                'INSERT INTO course_feedback_seen (activity_id, user_id, grade_id) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE grade_id = GREATEST(grade_id, ?)',
                $activity_id, $user_id, $row['grade_id'], $row['grade_id']
            );
        }
    } catch (Throwable $e) {
        error_log('[course_todo] ' . $e->getMessage());
    }
}
