<?php

/**
 * 데이터 과학·인공지능·데이터 시각화 문제은행.
 *
 * 문제는 문제은행 수업에 담은 Notebook 활동이나 데이터 시각화(CODAP) 활동이다.
 * 편집, 실행, 자동 저장, 제출, 채점 화면은 수업의 활동과 같다.
 *   - 공개한 문제는 수강과 관계없이 로그인한 회원이 풀 수 있다.
 *   - 관리자와 문제를 만든 교사가 고칠 수 있다.
 *   - 교사 공유(sharing)는 회원 공개(visible)와 별개이다. 공유한 문제만 다른 교사가 미리 보고 복사할 수 있다.
 *   - 자동 채점은 학생이 고르거나 적은 답만 비교한다. 학생 코드를 서버에서 실행하지 않는다.
 *
 * course_notebook.inc.php가 불러온다.
 */

const NOTEBOOK_PROBLEM_FIELDS = array('data' => '데이터 과학', 'ai' => '인공지능', 'viz' => '데이터 시각화');
const NOTEBOOK_PROBLEM_LEVELS = array(1 => '기초', 2 => '보통', 3 => '도전');

function notebook_problem_user()
{
    global $OJ_NAME;

    return (string)($_SESSION[$OJ_NAME . '_user_id'] ?? '');
}

function notebook_problem_is($notebook)
{
    return ($notebook['problem_id'] ?? null) !== null;
}

function notebook_problem_is_owner($notebook)
{
    return notebook_problem_is($notebook) && notebook_problem_user() !== '' &&
        strcasecmp((string)$notebook['created_by'], notebook_problem_user()) === 0;
}

// 분야에 따라 문제로 쓰는 활동 종류
function notebook_problem_type($field)
{
    return $field === 'viz' ? 'codap' : 'notebook';
}

function notebook_problem_is_teacher()
{
    global $OJ_NAME;
    static $teacher = array();

    $user = notebook_problem_user();

    if ($user === '') {
        return false;
    }
    if (isset($_SESSION[$OJ_NAME . '_administrator'])) {
        return true;
    }
    if (!isset($teacher[$user])) {
        $rows = pdo_query(
            "SELECT 1 FROM course_teacher WHERE user_id = ? AND status = 1 AND role IN ('owner', 'teacher') LIMIT 1",
            $user
        );
        $teacher[$user] = is_array($rows) && isset($rows[0]);
    }

    return $teacher[$user];
}

// 로그인한 회원이 풀 수 있는 문제인지 확인한다. 공유한 문제는 공개 전에도 다른 교사가 미리 볼 수 있다.
function notebook_problem_can_open($problem)
{
    return notebook_problem_user() !== '' && (
        intval($problem['activity_visible']) === 1 ||
        ($problem['problem_sharing'] === 'shared' && notebook_problem_is_teacher())
    );
}

// 문제은행 수업과 차시. 아직 만들지 않았으면 모두 0.
function notebook_problem_bank()
{
    static $bank = null;

    if ($bank === null) {
        $rows = pdo_query('SELECT course_id, lesson_id FROM notebook_problem_bank ORDER BY course_id LIMIT 1');
        $bank = array(
            'course_id' => intval($rows[0]['course_id'] ?? 0),
            'lesson_id' => intval($rows[0]['lesson_id'] ?? 0)
        );
    }

    return $bank;
}

// 활동 화면 위에 보일 이름과 돌아갈 곳
function notebook_problem_place($notebook, $manager)
{
    if (notebook_problem_is($notebook)) {
        return array(
            'name' => NOTEBOOK_PROBLEM_FIELDS[$notebook['problem_field']] . ' 문제 ' . intval($notebook['activity_id']),
            'back' => $manager ? '문제 관리' : '문제 목록',
            'url' => $manager
                ? '/admin/notebook_problem_manage.php?activity_id=' . intval($notebook['activity_id'])
                : 'notebookproblemset.php?field=' . rawurlencode($notebook['problem_field'])
        );
    }

    return array(
        'name' => $notebook['course_name'] . ', ' . intval($notebook['lesson_no']) . '차시',
        'back' => '수업으로',
        'url' => ($manager ? 'course_view.php' : 'my_course_view.php') . '?course_id=' . intval($notebook['course_id'])
    );
}

// 문제를 풀기 시작했거나 제출한 회원
function notebook_problem_members($activity_id)
{
    return pdo_query(
        "SELECT w.user_id, '' AS student_no, u.nick
         FROM (
             SELECT user_id FROM course_notebook_draft WHERE activity_id = ?
             UNION SELECT user_id FROM course_notebook_submission WHERE activity_id = ?
             UNION SELECT user_id FROM course_codap_draft WHERE activity_id = ?
             UNION SELECT user_id FROM course_codap_submission WHERE activity_id = ?
         ) w
         LEFT JOIN users u ON u.user_id = w.user_id
         ORDER BY w.user_id",
        $activity_id, $activity_id, $activity_id, $activity_id
    );
}

// 위쪽 메뉴에 보일 분야. 공개한 문제가 있는 분야만 돌려준다.
function notebook_problem_open_fields()
{
    $rows = pdo_query(
        'SELECT DISTINCT p.field
         FROM notebook_problem p
         INNER JOIN course_activity a ON a.activity_id = p.activity_id
         WHERE a.visible = 1 AND a.status = 1'
    );
    $open = is_array($rows) ? array_column($rows, 'field') : array();

    return array_intersect_key(NOTEBOOK_PROBLEM_FIELDS, array_flip($open));
}

// ----- 자동 채점 -----

// 저장된 정답: 답 칸 번호 => array('answer' => 글, 'points' => 배점)
function notebook_problem_key($activity_id)
{
    $rows = pdo_query('SELECT answer_key FROM notebook_problem WHERE activity_id = ? LIMIT 1', $activity_id);

    if ($rows === false) {
        throw new RuntimeException('문제 정답 조회 실패');
    }

    $key = json_decode((string)($rows[0]['answer_key'] ?? ''), true);

    return is_array($key) ? $key : array();
}

/**
 * 화면에서 받은 정답을 검사한다. 정답을 비운 칸은 자동으로 채점하지 않는다.
 * $cells는 course_notebook_answer_cells()나 notebook_problem_codap_cells()의 결과이다.
 */
function notebook_problem_read_key($cells, $answers, $points)
{
    $key = array();

    foreach ($cells as $index => $cell) {
        $answer = $answers[$cell['id']] ?? '';
        $point = $points[$cell['id']] ?? '1';
        $label = ($index + 1) . '번 답 칸';

        if (!is_string($answer) || !is_string($point) || !mb_check_encoding($answer, 'UTF-8')) {
            throw new InvalidArgumentException($label . '의 정답을 읽을 수 없습니다.');
        }
        $answer = trim($answer);
        if ($answer === '') {
            continue;
        }
        if (mb_strlen($answer, 'UTF-8') > 200) {
            throw new InvalidArgumentException($label . '의 정답은 200자까지 쓸 수 있습니다.');
        }
        if ($cell['choice'] > 0) {
            foreach (explode('|', $answer) as $value) {
                if (preg_match('/^\s*[1-5]\s*$/D', $value) !== 1 || intval($value) > $cell['choice']) {
                    throw new InvalidArgumentException($label . '은 객관식입니다. 1부터 ' . $cell['choice'] . '까지의 번호를 써 주세요.');
                }
            }
        }
        if (preg_match('/^[1-9][0-9]?$/D', trim($point)) !== 1) {
            throw new InvalidArgumentException($label . '의 배점은 1부터 99까지의 정수로 써 주세요.');
        }
        $key[$cell['id']] = array('answer' => $answer, 'points' => intval($point));
    }

    return $key;
}

// 숫자로 쓴 답이면 그 수를, 아니면 null. 3,000과 85%, 344마리처럼 쓴 답도 숫자로 본다.
function notebook_problem_number($text)
{
    return preg_match('/^([-+]?(?:[0-9][0-9,]*(?:\.[0-9]+)?|\.[0-9]+))\s*[^0-9.,\s]{0,5}$/uD', $text, $part) === 1
        ? str_replace(',', '', $part[1]) : null;
}

/**
 * 답이 맞는지 비교한다. 정답이 여럿이면 |로 나눈다.
 * 숫자는 정답에 적은 소수 자릿수까지 같으면 맞다. 정답이 0.45이면 0.4506도 맞다.
 */
function notebook_problem_match($value, $answer)
{
    $value = trim(str_replace('`', '', $value));

    foreach (explode('|', $answer) as $expected) {
        $expected = trim($expected);
        $number = preg_match('/^[-+]?[0-9]*\.?[0-9]+$/D', $expected) === 1 ? notebook_problem_number($value) : null;

        if ($number !== null) {
            $dot = strpos($expected, '.');
            $digits = $dot === false ? 0 : strlen($expected) - $dot - 1;
            // 정수로 적은 정답은 정확히 같아야 한다.
            $gap = $digits === 0 ? 1e-9 : 0.5 * pow(10, -$digits) + 1e-9;
            if (abs((float)$number - (float)$expected) <= $gap) {
                return true;
            }
        } elseif (
            $value !== '' &&
            preg_replace('/\s+/u', '', mb_strtolower($value, 'UTF-8')) ===
            preg_replace('/\s+/u', '', mb_strtolower($expected, 'UTF-8'))
        ) {
            return true;
        }
    }

    return false;
}

// 답 칸 앞의 설명에서 질문으로 보일 짧은 글
function notebook_problem_question($markdown)
{
    $lines = array_values(array_filter(array_map('trim', explode("\n", $markdown)), 'strlen'));
    $line = trim(preg_replace('/^[#>\-\s]+|[*`]/u', '', $lines[0] ?? ''));

    return mb_strlen($line, 'UTF-8') > 60 ? mb_substr($line, 0, 60, 'UTF-8') . '…' : $line;
}

// 데이터 시각화의 질문을 Notebook 답 칸과 같은 모양으로 바꾼다.
function notebook_problem_codap_cells(array $questions)
{
    return array_map(static function ($question) {
        return array('id' => $question['id'], 'question' => $question['text'], 'template' => '', 'choice' => 0);
    }, $questions);
}

// 답을 자동으로 채점한다. $answers는 답 칸 번호 => 답. 자동 채점할 문항이 없으면 null.
function notebook_problem_score(array $cells, array $answers, array $key)
{
    $result = array('score' => 0, 'max' => 0, 'count' => 0, 'wrong' => array());

    foreach ($cells as $cell) {
        $item = $key[$cell['id']] ?? null;
        if ($item === null) {
            continue;
        }
        $result['count'] += 1;
        $result['max'] += $item['points'];
        if (notebook_problem_match((string)($answers[$cell['id']] ?? ''), $item['answer'])) {
            $result['score'] += $item['points'];
        } else {
            $result['wrong'][] = notebook_problem_question($cell['question']);
        }
    }

    return $result['count'] > 0 ? $result : null;
}

// 제출 직후에 부른다. 결과는 교사 채점과 같은 곳에 남기므로 교사가 나중에 고칠 수 있다.
function notebook_problem_grade(PDO $db, $type, $activity_id, $submission_id, array $cells, array $answers)
{
    $result = notebook_problem_score($cells, $answers, notebook_problem_key($activity_id));

    if ($result === null) {
        return;
    }

    $right = $result['count'] - count($result['wrong']);
    $feedback = '자동 채점: ' . $result['count'] . '문항 가운데 ' . $right . '문항이 맞았습니다.' .
        ($result['wrong'] ? "\n다시 볼 문항:\n- " . implode("\n- ", $result['wrong']) : '');

    // 데이터 시각화의 의견은 JSON 문자열로 보관한다.
    $db->prepare(
        'INSERT INTO ' . ($type === 'codap' ? 'course_codap_grade' : 'course_notebook_grade') .
        " (submission_id, score, feedback, graded_by) VALUES (?, ?, ?, 'system')"
    )->execute(array($submission_id, $result['score'], $type === 'codap' ? json_encode($feedback) : $feedback));
}
