<?php

/**
 * 수업의 Notebook, 데이터 시각화(CODAP), 그림(시뮬레이션), 과제 제출 기록을 한 모양으로 모은다.
 * 학생 학습현황과 세특 참고자료가 쓴다. 코딩 실습은 기존 solution 통계를 그대로 쓴다.
 *
 * 권한은 확인하지 않는다. 호출하는 쪽에서 course_can_view_student_records()를 먼저 확인한다.
 */

require_once(__DIR__ . '/course_notebook.inc.php');
require_once(__DIR__ . '/course_notebook_work.inc.php');

const COURSE_WORK_TYPES = array('notebook' => 'Notebook', 'codap' => '데이터 시각화', 'simulation' => '그림', 'assignment' => '과제');

function course_work_query($sql, ...$values)
{
    $rows = pdo_query($sql, ...$values);

    if ($rows === false) {
        throw new RuntimeException('수업 활동 기록 조회 실패');
    }

    return $rows;
}

// 차시 순서의 활동 목록. open은 지금 학생에게 공개된 활동인지 나타낸다.
function course_work_activities($course_id)
{
    $list = array();

    foreach (course_work_query(
        "SELECT a.activity_id, a.activity_type, a.title, a.visible, l.visible AS lesson_visible,
                l.lesson_id, l.lesson_no, s.due_at,
                COALESCE(n.allow_submit, m.allow_submit, v.allow_submit, 1) AS allow_submit
         FROM course_activity a
         INNER JOIN course_lesson l
           ON l.lesson_id = a.lesson_id AND l.course_id = a.course_id AND l.status = 1
         LEFT JOIN course_notebook n ON n.activity_id = a.activity_id
         LEFT JOIN course_simulation m ON m.activity_id = a.activity_id
         LEFT JOIN course_codap v ON v.activity_id = a.activity_id
         LEFT JOIN course_assignment s ON s.activity_id = a.activity_id
         WHERE a.course_id = ? AND a.status = 1
           AND a.activity_type IN ('notebook', 'codap', 'simulation', 'assignment')
         ORDER BY l.sort_order, l.lesson_no, a.sort_order, a.activity_id",
        $course_id
    ) as $row) {
        $list[intval($row['activity_id'])] = array(
            'id' => intval($row['activity_id']), 'type' => $row['activity_type'], 'title' => (string)$row['title'],
            'lesson_id' => intval($row['lesson_id']), 'lesson_no' => intval($row['lesson_no']),
            'open' => intval($row['visible']) === 1 && intval($row['lesson_visible']) === 1,
            // 제출을 받지 않는 활동은 미제출로 세지 않는다.
            'allow_submit' => intval($row['allow_submit']) === 1, 'due_at' => $row['due_at']
        );
    }

    return $list;
}

/**
 * 학생별, 활동별 제출 요약. $user_id를 비우면 수업 학생 전체를 조회한다.
 * 결과: [소문자 아이디][활동 번호] = count, id, at, late, score, max, feedback
 * 점수와 의견은 마지막 제출의 것이다. 제출 내용(코드, 글)은 읽지 않는다.
 */
function course_work_submissions($course_id, $user_id = null)
{
    $where = 'WHERE a.course_id = ? AND a.status = 1' . ($user_id === null ? '' : ' AND s.user_id = ?');
    $values = $user_id === null ? array($course_id) : array($course_id, $user_id);
    $student = 'INNER JOIN course_student cs ON cs.course_id = a.course_id AND cs.user_id = s.user_id';
    $queries = array(
        "SELECT s.activity_id, s.user_id, s.submission_id, s.submitted_at,
                g.score, r.max_score, g.feedback, g.graded_by, 0 AS late
         FROM course_notebook_submission s
         INNER JOIN course_activity a ON a.activity_id = s.activity_id
         $student
         LEFT JOIN course_notebook_grading r ON r.activity_id = s.activity_id
         LEFT JOIN course_notebook_grade g
           ON g.grade_id = (SELECT MAX(g2.grade_id) FROM course_notebook_grade g2 WHERE g2.submission_id = s.submission_id)
         $where ORDER BY s.submission_no",
        "SELECT s.activity_id, s.user_id, s.submission_id, s.submitted_at,
                g.score, r.max_score, g.feedback, g.graded_by, 0 AS late, 1 AS json_feedback
         FROM course_codap_submission s
         INNER JOIN course_activity a ON a.activity_id = s.activity_id
         INNER JOIN course_codap r ON r.activity_id = s.activity_id
         $student
         LEFT JOIN course_codap_grade g
           ON g.grade_id = (SELECT MAX(g2.grade_id) FROM course_codap_grade g2 WHERE g2.submission_id = s.submission_id)
         $where ORDER BY s.submission_no",
        "SELECT s.activity_id, s.user_id, s.submission_id, s.submitted_at,
                IF(g.grading_status = 'graded', g.score, NULL) AS score, g.max_score, '' AS feedback, '' AS graded_by, 0 AS late
         FROM course_simulation_submission s
         INNER JOIN course_activity a ON a.activity_id = s.activity_id
         $student
         LEFT JOIN course_simulation_grade g
           ON g.grade_id = (SELECT g2.grade_id FROM course_simulation_grade g2
                            WHERE g2.submission_id = s.submission_id ORDER BY g2.grading_no DESC LIMIT 1)
         $where ORDER BY s.submission_no",
        "SELECT s.activity_id, s.user_id, s.submission_id, s.submitted_at,
                NULL AS score, NULL AS max_score, '' AS feedback, '' AS graded_by,
                IF(d.due_at IS NOT NULL AND s.submitted_at > d.due_at, 1, 0) AS late
         FROM course_assignment_submission s
         INNER JOIN course_activity a ON a.activity_id = s.activity_id
         INNER JOIN course_assignment d ON d.activity_id = s.activity_id
         $student
         $where ORDER BY s.submission_no"
    );
    $list = array();

    foreach ($queries as $sql) {
        foreach (course_work_query($sql, ...$values) as $row) {
            $user = strtolower($row['user_id']);
            $activity = intval($row['activity_id']);
            // 데이터 시각화의 의견은 JSON 문자열로 저장되어 있다.
            $feedback = isset($row['json_feedback'])
                ? json_decode((string)$row['feedback'], true) : $row['feedback'];
            $scored = $row['score'] !== null && $row['max_score'] !== null;
            $list[$user][$activity] = array(
                'count' => ($list[$user][$activity]['count'] ?? 0) + 1,
                'id' => intval($row['submission_id']), 'at' => (string)$row['submitted_at'],
                'late' => intval($row['late']) === 1,
                'score' => $scored ? (float)$row['score'] : null, 'max' => $scored ? (float)$row['max_score'] : null,
                // 자동 채점이 남긴 안내는 교사 의견이 아니므로 뺀다.
                'feedback' => $row['graded_by'] === 'system' ? '' : trim(is_string($feedback) ? $feedback : '')
            );
        }
    }

    return $list;
}

// 학생 한 명의 활동별 상태. state: submitted, missing(공개됐지만 미제출), none(비공개이거나 제출을 받지 않음)
function course_work_student($course_id, $user_id)
{
    $work = course_work_submissions($course_id, $user_id)[strtolower($user_id)] ?? array();
    $rows = array();

    foreach (course_work_activities($course_id) as $id => $activity) {
        $submission = $work[$id] ?? null;
        $activity['submission'] = $submission;
        $activity['state'] = $submission !== null ? 'submitted'
            : ($activity['open'] && $activity['allow_submit'] ? 'missing' : 'none');
        $rows[] = $activity;
    }

    return $rows;
}

// 세특 참고자료에 넣을 문장. 사실만 적고 평가하는 말은 쓰지 않는다.
function course_work_sentences(array $rows)
{
    $lines = array();
    $again = 0;

    foreach (COURSE_WORK_TYPES as $type => $name) {
        $total = 0;
        $done = 0;
        $late = 0;
        foreach ($rows as $row) {
            if ($row['type'] !== $type || $row['state'] === 'none') {
                continue;
            }
            $total += 1;
            if ($row['submission'] !== null) {
                $done += 1;
                $late += $row['submission']['late'] ? 1 : 0;
                $again += $row['submission']['count'] > 1 ? 1 : 0;
            }
        }
        if ($total > 0) {
            $lines[] = $name . ' 활동 ' . $total . '개 중 ' . $done . '개를 제출함.' .
                ($late > 0 ? ' 이 가운데 ' . $late . '개는 마감 뒤에 제출함.' : '');
        }
    }
    if ($again > 0) {
        $lines[] = '활동 ' . $again . '개에서 고쳐서 두 번 이상 제출함.';
    }
    foreach ($rows as $row) {
        if (($row['submission']['feedback'] ?? '') !== '') {
            $lines[] = '[교사의견/' . $row['lesson_no'] . '차시 ' . $row['title'] . '] ' . $row['submission']['feedback'];
        }
    }

    return $lines;
}

function course_work_score($value)
{
    return (string)round((float)$value, 2);
}

// ----- 학생이 Notebook과 데이터 시각화에 쓴 답 -----

// 답 칸에 학생이 쓴 글. 번호와 기호만 남아 있거나 처음 내용 그대로면 빈 문자열.
function course_work_written($text, $template)
{
    $text = trim($text);
    $rest = preg_replace('/^\s*(?:\d+[.)]|[-*])\s*/mu', '', $text);

    return $text === trim($template) || preg_replace('/[\s\p{P}\p{S}]+/u', '', (string)$rest) === '' ? '' : $text;
}

// 답 칸 바로 앞의 설명. 제목 기호와 강조 기호를 빼고 한 줄로 줄인다.
function course_work_question($markdown)
{
    $text = preg_replace('/^[#>\-\s]+|[*`]/mu', '', $markdown);
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text));

    return mb_strlen($text, 'UTF-8') > 120 ? mb_substr($text, 0, 120, 'UTF-8') . '…' : $text;
}

/**
 * 마지막 제출본에서 글로 쓴 답만 모은다. 객관식 번호는 뺀다.
 * 제출본이 클 수 있으므로 하나씩 읽고 바로 버린다.
 */
function course_work_answers(array $rows)
{
    $lines = array();

    foreach ($rows as $row) {
        // 데이터 시각화는 제출할 때의 질문과 답을 함께 보관한다.
        if ($row['type'] === 'codap' && $row['submission'] !== null) {
            $content = course_work_query('SELECT answers_json FROM course_codap_submission WHERE submission_id = ? LIMIT 1', $row['submission']['id']);
            foreach (json_decode((string)($content[0]['answers_json'] ?? ''), true) ?: array() as $item) {
                $text = course_work_written((string)($item['answer'] ?? ''), '');
                if ($text !== '') {
                    $lines[] = '[학생글/' . $row['lesson_no'] . '차시 ' . $row['title'] . '] ' .
                        course_work_question((string)($item['question'] ?? '')) . "\n" . $text;
                }
            }
            continue;
        }

        if ($row['type'] !== 'notebook' || $row['submission'] === null) {
            continue;
        }

        $original = course_work_query('SELECT content_json FROM course_notebook WHERE activity_id = ? LIMIT 1', $row['id']);
        $cells = array_filter(course_notebook_answer_cells((string)($original[0]['content_json'] ?? '{"cells":[]}')), static function ($cell) {
            return intval($cell['choice']) === 0;
        });
        if (!$cells) {
            continue;
        }

        $content = course_work_query('SELECT content_json FROM course_notebook_submission WHERE submission_id = ? LIMIT 1', $row['submission']['id']);
        $answers = array();
        foreach (json_decode((string)($content[0]['content_json'] ?? ''))->cells ?? array() as $cell) {
            $answers[$cell->id] = (string)$cell->source;
        }
        unset($content);

        foreach ($cells as $cell) {
            $text = course_work_written($answers[$cell['id']] ?? '', $cell['template']);
            if ($text !== '') {
                $lines[] = '[학생글/' . $row['lesson_no'] . '차시 ' . $row['title'] . '] ' .
                    course_work_question($cell['question']) . "\n" . $text;
            }
        }
    }

    return $lines;
}
