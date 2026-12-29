<?php

/**
 * 그림(시뮬레이션) 활동의 평가. 시간, 잠금, 화면 이탈 규칙은 Notebook 평가와 같은 함수를 쓴다.
 * db_info.inc.php와 course_functions.inc.php를 먼저 불러온 뒤 사용한다.
 */

require_once(__DIR__ . '/course_notebook.inc.php');
require_once(__DIR__ . '/course_notebook_work.inc.php');

// 평가가 끝나는 순간에 보낸 자동 제출을 받아 주는 시간(초). Notebook과 같다.
const COURSE_SIMULATION_EXAM_GRACE = 90;

// Notebook 평가 함수에 그대로 넘길 수 있는 모양으로 활동을 조회한다. 없으면 null.
function course_simulation_exam_load($activity_id)
{
    $rows = pdo_query(
        "SELECT
            a.activity_id, a.course_id, a.lesson_id, a.title, a.activity_type,
            a.visible AS activity_visible, a.status AS activity_status,
            l.lesson_no, l.title AS lesson_title,
            l.visible AS lesson_visible, l.status AS lesson_status,
            c.course_name, c.status AS course_status,
            s.allow_submit, 0 AS grade_released,
            x.activity_id AS exam_id, x.only_open, x.lock_others, x.record_leave, x.started_at,
            TIMESTAMPDIFF(SECOND, NOW(), x.ends_at) AS exam_left
         FROM course_activity a
         INNER JOIN course_lesson l
           ON l.lesson_id = a.lesson_id AND l.course_id = a.course_id
         INNER JOIN course c
           ON c.course_id = a.course_id
         INNER JOIN course_simulation s
           ON s.activity_id = a.activity_id
         LEFT JOIN course_notebook_exam x
           ON x.activity_id = a.activity_id
         WHERE a.activity_id = ? AND a.activity_type = 'simulation'
         LIMIT 1",
        $activity_id
    );

    if ($rows === false) {
        throw new RuntimeException('그림 활동 평가 조회 실패');
    }

    return $rows[0] ?? null;
}

// 평가 때문에 이 활동을 쓸 수 없으면 그 이유. 쓸 수 있거나 담당 교사이면 빈 문자열.
function course_simulation_exam_refusal($activity_id, $user_id, $grace = 0)
{
    $activity = course_simulation_exam_load($activity_id);

    if ($activity === null) {
        return '활동을 찾을 수 없습니다.';
    }

    $course_id = intval($activity['course_id']);

    return course_can_access($course_id) && course_can_manage_contests($course_id)
        ? '' : course_notebook_exam_block($activity, $user_id, $grace);
}

/**
 * 제출할 때의 수행 기준을 확인한다.
 * 이 활동의 평가가 막 끝났으면, 평가 중에 연 화면에서 보낸 제출은 받아 준다.
 */
function course_simulation_exam_check_submit($activity_id, $user_id, $expected, $has_source_browser)
{
    try {
        simulation_checked_performance_context($user_id, $expected, $has_source_browser);
    } catch (SimulationPerformanceContextException $e) {
        $activity = course_simulation_exam_load($activity_id);
        $left = $activity['exam_left'] ?? null;

        if (
            $left === null || intval($left) > 0 || intval($left) <= -COURSE_SIMULATION_EXAM_GRACE ||
            $expected !== $activity['started_at']
        ) {
            throw $e;
        }
    }
}

/**
 * 평가 관리 화면의 학생 목록. course_notebook_class_progress()와 같은 모양이며,
 * 이번 평가를 시작한 뒤의 저장과 제출만 센다.
 */
function course_simulation_exam_progress($activity_id, $course_id, $started_at)
{
    $students = pdo_query(
        'SELECT cs.user_id, cs.student_no, u.nick
         FROM course_student cs
         LEFT JOIN users u ON u.user_id = cs.user_id
         WHERE cs.course_id = ? AND cs.status = 1
         ORDER BY cs.student_no, cs.user_id',
        $course_id
    );
    $drafts = $started_at === null ? array() : pdo_query(
        'SELECT user_id, MAX(updated_at) AS updated_at
         FROM course_simulation_performance_draft
         WHERE activity_id = ? AND updated_at >= ?
         GROUP BY user_id',
        $activity_id,
        $started_at
    );
    $submissions = $started_at === null ? array() : pdo_query(
        "SELECT s.submission_id, s.user_id, s.submission_no, s.submitted_at,
                g.grading_status, g.score, g.max_score
         FROM course_simulation_submission s
         LEFT JOIN course_simulation_grade g
           ON g.grade_id = (
               SELECT g2.grade_id FROM course_simulation_grade g2
               WHERE g2.submission_id = s.submission_id
               ORDER BY g2.grading_no DESC LIMIT 1
           )
         WHERE s.activity_id = ? AND s.submitted_at >= ?
         ORDER BY s.submission_no",
        $activity_id,
        $started_at
    );

    if ($students === false || $drafts === false || $submissions === false) {
        throw new RuntimeException('그림 활동 진행 현황 조회 실패');
    }

    $list = array();

    foreach ($students as $row) {
        $list[strtolower($row['user_id'])] = array(
            'id' => (string)$row['user_id'], 'no' => (string)($row['student_no'] ?? ''),
            'name' => (string)($row['nick'] ?? ''), 'draft' => null, 'submissions' => array(), 'choice' => null
        );
    }
    foreach ($drafts as $row) {
        $key = strtolower($row['user_id']);
        if (isset($list[$key])) {
            $list[$key]['draft'] = array('at' => (string)$row['updated_at']);
        }
    }
    foreach ($submissions as $row) {
        $key = strtolower($row['user_id']);
        if (isset($list[$key])) {
            $list[$key]['submissions'][] = array(
                'id' => intval($row['submission_id']), 'no' => intval($row['submission_no']),
                'at' => (string)$row['submitted_at']
            );
            // 마지막 제출의 점수를 보인다.
            $list[$key]['choice'] = $row['grading_status'] === 'graded' && $row['score'] !== null && $row['max_score'] !== null
                ? array('score' => floatval($row['score']), 'max' => floatval($row['max_score'])) : null;
        }
    }

    return array_values($list);
}

// 이번 평가에서 학생이 마지막으로 저장한 코드와 마지막으로 제출한 코드
function course_simulation_exam_code($activity_id, $user_id, $started_at)
{
    $draft = pdo_query(
        'SELECT source_code, updated_at AS at FROM course_simulation_performance_draft
         WHERE activity_id = ? AND user_id = ? AND updated_at >= ? ORDER BY updated_at DESC LIMIT 1',
        $activity_id, $user_id, $started_at
    );
    $submission = pdo_query(
        'SELECT source_code, submitted_at AS at, submission_no FROM course_simulation_submission
         WHERE activity_id = ? AND user_id = ? AND submitted_at >= ? ORDER BY submission_no DESC LIMIT 1',
        $activity_id, $user_id, $started_at
    );

    if ($draft === false || $submission === false) {
        throw new RuntimeException('평가 코드 조회 실패');
    }

    return array('draft' => $draft[0] ?? null, 'submission' => $submission[0] ?? null);
}
