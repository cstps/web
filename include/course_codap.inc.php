<?php

/**
 * Course 데이터 시각화 활동(CODAP) 공용 함수.
 * db_info.inc.php를 먼저 불러온 뒤 사용한다.
 *
 * CODAP 자체는 /codap/ 폴더의 정적 파일이며, 로그인 정보와 분리된 iframe(frame.php)에서만 실행된다.
 * 학생이 보낸 CODAP 문서는 서버에서 해석하지 않고 보관했다가 그 iframe에만 다시 넣는다.
 */

require_once(__DIR__ . '/course_functions.inc.php');
require_once(__DIR__ . '/exam_lock.inc.php');
require_once(__DIR__ . '/course_notebook.inc.php');
require_once(__DIR__ . '/course_notebook_work.inc.php');

const COURSE_CODAP_MAX_QUESTIONS = 20;
const COURSE_CODAP_MAX_QUESTION = 1000;
const COURSE_CODAP_MAX_ANSWER = 5000;
const COURSE_CODAP_MAX_FILES = 3;
const COURSE_CODAP_MAX_FILE_BYTES = 5242880;
const COURSE_CODAP_MAX_DOCUMENT = 12000000;     // 압축을 푼 크기
const COURSE_CODAP_MAX_DOCUMENT_GZ = 4000000;   // 보관하는 크기
const COURSE_CODAP_MAX_IMAGES = 4;
const COURSE_CODAP_MAX_IMAGE = 600000;          // 그림 하나의 base64 길이
const COURSE_CODAP_MAX_SUBMISSIONS = 30;
const COURSE_CODAP_MAX_FEEDBACK = 5000;

// 평가가 끝나는 순간에 보낸 자동 제출을 받아 주는 시간(초). Notebook, 그림 활동과 같다.
const COURSE_CODAP_EXAM_GRACE = 90;

// 화면이 이유별로 다르게 안내할 수 있는 저장 거부
class CourseCodapException extends RuntimeException
{
    public $reason;
    public $status;
    public $extra;

    public function __construct($status, $reason, $message, $extra = array())
    {
        parent::__construct($message);
        $this->status = $status;
        $this->reason = $reason;
        $this->extra = $extra;
    }
}

function course_codap_user()
{
    global $OJ_NAME;

    return (string)($_SESSION[$OJ_NAME . '_user_id'] ?? '');
}

// 활동을 소속 차시, 수업의 상태와 함께 조회한다. 없으면 null.
function course_codap_load($activity_id)
{
    $rows = $activity_id > 0 ? pdo_query(
        "SELECT
            a.activity_id, a.course_id, a.title, a.description, a.activity_type, a.created_by,
            p.activity_id AS problem_id, p.field AS problem_field, p.sharing AS problem_sharing,
            a.visible AS activity_visible, a.status AS activity_status,
            l.lesson_no, l.title AS lesson_title,
            l.visible AS lesson_visible, l.status AS lesson_status,
            c.course_name, c.status AS course_status,
            v.questions_json, v.allow_submit, v.max_score, v.is_released,
            CAST(v.revision AS CHAR) AS revision,
            x.activity_id AS exam_id, x.only_open, x.lock_others, x.record_leave, x.started_at,
            TIMESTAMPDIFF(SECOND, NOW(), x.ends_at) AS exam_left,
            IF(x.started_at IS NULL, 0, v.is_released) AS grade_released
         FROM course_activity a
         INNER JOIN course_lesson l
           ON l.lesson_id = a.lesson_id AND l.course_id = a.course_id
         INNER JOIN course c
           ON c.course_id = a.course_id
         INNER JOIN course_codap v
           ON v.activity_id = a.activity_id
         LEFT JOIN course_notebook_exam x
           ON x.activity_id = a.activity_id
         LEFT JOIN notebook_problem p
           ON p.activity_id = a.activity_id
         WHERE a.activity_id = ? AND a.activity_type = 'codap'
         LIMIT 1",
        $activity_id
    ) : array();

    return is_array($rows) && isset($rows[0]) ? $rows[0] : null;
}

/**
 * 현재 사용자의 자격: 'manager', 'student' 또는 null.
 * 학생은 공개된 차시와 활동만 볼 수 있다. 종료된 수업도 수강 기록이 있으면 볼 수 있다.
 * 문제은행의 문제는 수강과 관계없이 notebook_problem_can_open()의 규칙을 따른다.
 */
function course_codap_access($codap)
{
    if (
        course_codap_user() === '' ||
        intval($codap['activity_status']) !== 1 ||
        intval($codap['lesson_status']) !== 1
    ) {
        return null;
    }

    $course_id = intval($codap['course_id']);

    if (
        (course_can_access($course_id) && course_can_manage_contests($course_id)) ||
        notebook_problem_is_owner($codap)
    ) {
        return 'manager';
    }

    if (notebook_problem_is($codap)) {
        return notebook_problem_can_open($codap) ? 'student' : null;
    }

    return intval($codap['lesson_visible']) === 1 &&
        intval($codap['activity_visible']) === 1 &&
        course_is_active_student($course_id) ? 'student' : null;
}

function course_codap_can_edit($codap)
{
    return intval($codap['course_status']) === 1 && course_codap_access($codap) === 'manager';
}

/**
 * 수업 전체 수행모드가 적용된 학생인지 확인한다. 수행모드 중에는 이 활동의 평가가 진행 중일 때만
 * 활동, 저장한 작업, 제출본을 열 수 있다. 확인에 실패하면 예외가 난다.
 */
function course_codap_in_performance($user_id)
{
    global $OJ_NAME;

    return simulation_performance_history_cutoff(
        $user_id,
        isset($_SESSION[$OJ_NAME . '_source_browser']),
        false
    ) !== null;
}

/**
 * 평가와 수행모드에 따라 학생이 지금 할 수 있는 것. course_codap_access()가 'student'일 때만 쓴다.
 *   block : 열 수 없으면 그 이유, 열 수 있으면 빈 문자열
 *   since : 평가 중이면 시작 시각. 평가 중에는 그 뒤의 저장과 제출만 보인다. 아니면 null
 *   over  : 평가가 끝나 보기만 할 수 있으면 true
 *   scope : 저장본을 나누는 시각. 평소 작업과 평가 중의 작업을 따로 둔다.
 * $grace는 평가가 끝나는 순간에 보낸 자동 제출을 받을 때만 넘긴다.
 */
function course_codap_state($codap, $user_id, $grace = 0)
{
    $started = $codap['started_at'];
    $running = $started !== null && $codap['exam_left'] !== null && intval($codap['exam_left']) > -$grace;
    $block = course_notebook_exam_block($codap, $user_id, $grace);

    if ($block === '' && !$running && course_codap_in_performance($user_id)) {
        $block = '수행모드 중에는 데이터 시각화 활동을 열 수 없습니다. 수행모드가 끝나면 이어서 할 수 있습니다.';
    }

    $over = intval($codap['only_open'] ?? 0) === 1 && !$running;

    return array(
        'block' => $block,
        'since' => $running ? $started : null,
        'over' => $over,
        'scope' => ($running || $over) && $started !== null ? $started : COURSE_NOTEBOOK_NORMAL_SCOPE
    );
}

function course_codap_questions($codap)
{
    $list = json_decode((string)$codap['questions_json'], true);

    return is_array($list) ? $list : array();
}

function course_codap_files($activity_id)
{
    $rows = pdo_query(
        'SELECT file_id, activity_id, original_name, file_size FROM course_codap_file WHERE activity_id = ? ORDER BY file_id',
        $activity_id
    );

    if ($rows === false) {
        throw new RuntimeException('시각화 자료 목록 조회 실패');
    }

    return array_map(static function ($row) {
        return array(
            'id' => intval($row['file_id']), 'name' => (string)$row['original_name'],
            'size' => intval($row['file_size']),
            'url' => 'course_codap_file.php?file_id=' . intval($row['file_id']) . '&activity_id=' . intval($row['activity_id'])
        );
    }, $rows);
}

// 글을 읽을 수 있는지 확인하고 줄바꿈을 맞춘다.
function course_codap_text($value, $limit, $label)
{
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || strpos($value, "\0") !== false) {
        throw new CourseCodapException(400, 'request', $label . '에 읽을 수 없는 글자가 있습니다.');
    }

    $value = str_replace(array("\r\n", "\r"), "\n", $value);

    if (mb_strlen($value, 'UTF-8') > $limit) {
        throw new CourseCodapException(400, 'size', $label . '은 ' . number_format($limit) . '자까지 쓸 수 있습니다.');
    }

    return $value;
}

// 공통 표와 파일 이름에는 이모지를 저장할 수 없으므로 미리 알려 준다.
function course_codap_plain($value, $label)
{
    if (preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) === 1) {
        throw new CourseCodapException(400, 'request', $label . '에는 이모지를 쓸 수 없습니다.');
    }

    return $value;
}

// DB 연결의 문자 집합과 관계없이 그림 글자까지 보관할 수 있게 \u 형식으로 둔다.
function course_codap_encode($data)
{
    $json = json_encode($data, JSON_UNESCAPED_SLASHES);

    if ($json === false) {
        throw new RuntimeException('JSON 변환 실패');
    }

    return $json;
}

// 교사가 보낸 질문 목록을 검사해 저장할 JSON을 돌려준다.
function course_codap_read_questions($json)
{
    $list = is_string($json) && strlen($json) < 200000 ? json_decode($json, true, 4) : null;

    if (!is_array($list) || count($list) > COURSE_CODAP_MAX_QUESTIONS) {
        throw new CourseCodapException(400, 'request', '질문은 ' . COURSE_CODAP_MAX_QUESTIONS . '개까지 쓸 수 있습니다.');
    }

    $clean = array();
    $ids = array();

    foreach ($list as $item) {
        $text = trim(course_codap_text($item['text'] ?? null, COURSE_CODAP_MAX_QUESTION, '질문'));
        if ($text === '') {
            continue;
        }
        $id = $item['id'] ?? null;
        if (!is_string($id) || preg_match('/^q[a-z0-9]{8,24}$/D', $id) !== 1 || isset($ids[$id])) {
            $id = 'q' . bin2hex(random_bytes(6));
        }
        $ids[$id] = true;
        $clean[] = array('id' => $id, 'text' => $text);
    }

    $json = course_codap_encode($clean);
    if (strlen($json) > 65000) {
        throw new CourseCodapException(400, 'size', '질문이 너무 깁니다. 조금 줄여 주세요.');
    }

    return $json;
}

// 학생이 보낸 답 가운데 지금 있는 질문의 것만 남긴다.
function course_codap_read_answers($json, $questions)
{
    $list = is_string($json) && strlen($json) < 1000000 ? json_decode($json, true, 3) : null;

    if (!is_array($list)) {
        throw new CourseCodapException(400, 'request', '답을 읽을 수 없습니다. 화면을 새로고침해 주세요.');
    }

    $clean = array();

    foreach ($questions as $question) {
        if (isset($list[$question['id']])) {
            $clean[$question['id']] = course_codap_text($list[$question['id']], COURSE_CODAP_MAX_ANSWER, '답');
        }
    }

    return $clean;
}

/**
 * 올라온 CODAP 문서를 검사해 보관할 gzip과 원래 내용의 해시를 돌려준다.
 * 내용은 해석하지 않으며, 압축을 풀었을 때 지나치게 커지는 파일을 막는다.
 */
function course_codap_read_document($file)
{
    if (
        !is_array($file) || !isset($file['tmp_name'], $file['size'], $file['error']) ||
        is_array($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
    ) {
        throw new CourseCodapException(400, 'request', '작업 내용을 받지 못했습니다. 다시 시도합니다.');
    }

    if ($file['size'] > COURSE_CODAP_MAX_DOCUMENT) {
        throw new CourseCodapException(413, 'size', '작업이 너무 큽니다. 표나 그래프를 줄여 주세요.');
    }

    $data = (string)file_get_contents($file['tmp_name']);
    $packed = strncmp($data, "\x1f\x8b", 2) === 0;
    $plain = $packed ? @gzdecode($data, COURSE_CODAP_MAX_DOCUMENT) : $data;

    if (!is_string($plain) || strncmp($plain, '{', 1) !== 0 || substr($plain, -1) !== '}' || !mb_check_encoding($plain, 'UTF-8')) {
        throw new CourseCodapException(400, 'size', '작업을 저장할 수 없습니다. 자료가 너무 크거나 형식이 올바르지 않습니다.');
    }

    // 압축된 내용도 서버에서 다시 만들어, 뒤에 다른 내용을 붙인 파일을 보관하지 않는다.
    $gz = gzencode($plain, 6);

    if ($gz === false || strlen($gz) > COURSE_CODAP_MAX_DOCUMENT_GZ) {
        throw new CourseCodapException(413, 'size', '작업이 너무 큽니다. 표나 그래프를 줄여 주세요.');
    }

    return array('gz' => $gz, 'sha256' => hash('sha256', $plain));
}

// 제출할 때의 그래프 그림. 읽을 수 없는 그림은 버린다. (제출 자체는 막지 않는다)
function course_codap_read_images($json)
{
    $list = is_string($json) && strlen($json) < 3000000 ? json_decode($json, true, 2) : null;
    $clean = array();

    foreach (is_array($list) ? array_slice($list, 0, COURSE_CODAP_MAX_IMAGES) : array() as $image) {
        if (
            is_string($image) && strlen($image) <= COURSE_CODAP_MAX_IMAGE &&
            strncmp($image, 'iVBORw0KGgo', 11) === 0 &&
            strspn($image, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=') === strlen($image)
        ) {
            $clean[] = $image;
        }
    }

    return $clean;
}

function course_codap_count($value)
{
    return is_string($value) && preg_match('/^[0-9]{1,3}$/D', $value) === 1 ? intval($value) : 0;
}

function course_codap_draft($activity_id, $user_id, $scope)
{
    $rows = pdo_query(
        "SELECT document_gz IS NOT NULL AS has_document, answers_json, CAST(revision AS CHAR) AS revision, updated_at
         FROM course_codap_draft WHERE activity_id = ? AND user_id = ? AND exam_started = ? LIMIT 1",
        $activity_id,
        $user_id,
        $scope
    );

    if ($rows === false) {
        throw new RuntimeException('시각화 초안 조회 실패');
    }

    return $rows[0] ?? null;
}

// 활동의 제출 목록. $user_id를 주면 그 학생의 것만, 최근 것부터 돌려준다.
function course_codap_submissions($activity_id, $user_id = null)
{
    $rows = pdo_query(
        'SELECT submission_id, user_id, submission_no, graph_count, submitted_at
         FROM course_codap_submission
         WHERE activity_id = ?' . ($user_id === null ? '' : ' AND user_id = ?') . '
         ORDER BY submission_no DESC',
        ...($user_id === null ? array($activity_id) : array($activity_id, $user_id))
    );
    $grade_rows = pdo_query(
        'SELECT g.grade_id, g.submission_id, g.score, g.feedback
         FROM course_codap_grade g
         JOIN (
             SELECT MAX(x.grade_id) AS grade_id
             FROM course_codap_submission s
             JOIN course_codap_grade x ON x.submission_id = s.submission_id
             WHERE s.activity_id = ?' . ($user_id === null ? '' : ' AND s.user_id = ?') . '
             GROUP BY x.submission_id
         ) latest ON latest.grade_id = g.grade_id',
        ...($user_id === null ? array($activity_id) : array($activity_id, $user_id))
    );

    if ($rows === false || $grade_rows === false) {
        throw new RuntimeException('시각화 제출 조회 실패');
    }

    $grades = array_column($grade_rows, null, 'submission_id');

    return array_map(static function ($row) use ($grades) {
        $grade = $grades[$row['submission_id']] ?? null;
        return array(
            'id' => intval($row['submission_id']), 'user' => (string)$row['user_id'],
            'no' => intval($row['submission_no']), 'graphs' => intval($row['graph_count']),
            'at' => (string)$row['submitted_at'],
            'grade_id' => $grade ? intval($grade['grade_id']) : 0,
            'score' => $grade ? course_codap_score($grade['score']) : null,
            'feedback' => $grade ? course_codap_feedback($grade['feedback']) : ''
        );
    }, $rows);
}

// 의견은 그림 글자(이모지)를 쓸 수 있게 JSON 문자열로 보관한다.
function course_codap_feedback($json)
{
    return (string)json_decode((string)$json);
}

// 85.0은 85, 7.5는 7.5로 표시한다.
function course_codap_score($value)
{
    return $value === null ? null : (string)(float)$value;
}

// 학생에게 보낼 제출 이력. 공개하지 않은 채점은 있다는 사실도 알리지 않는다.
// 평가 중($since)에는 그 평가에서 낸 것만, 점수와 의견 없이 보낸다.
function course_codap_student_submissions($codap, $user_id, $since = null)
{
    $released = intval($codap['is_released']) === 1 && $since === null;
    $list = array_values(array_filter(
        course_codap_submissions(intval($codap['activity_id']), $user_id),
        static function ($item) use ($since) {
            return $since === null || $item['at'] >= $since;
        }
    ));

    return array_map(static function ($item) use ($released, $codap) {
        $answer = array('id' => $item['id'], 'no' => $item['no'], 'at' => $item['at']);
        if ($released && ($item['score'] !== null || $item['feedback'] !== '')) {
            $answer['grade'] = array(
                'score' => $item['score'], 'max' => intval($codap['max_score']), 'feedback' => $item['feedback']
            );
        }
        return $answer;
    }, $list);
}

// 교사용: 활성 수강생 전체의 작업과 제출 현황. 시작하지 않은 학생도 포함한다.
// 문제은행에는 수강생이 없으므로 작업을 시작한 회원을 보인다.
function course_codap_class($codap)
{
    $activity_id = intval($codap['activity_id']);
    $students = notebook_problem_is($codap) ? notebook_problem_members($activity_id) : pdo_query(
        'SELECT cs.user_id, cs.student_no, u.nick
         FROM course_student cs LEFT JOIN users u ON u.user_id = cs.user_id
         WHERE cs.course_id = ? AND cs.status = 1
         ORDER BY cs.student_no, cs.user_id',
        intval($codap['course_id'])
    );
    $drafts = pdo_query(
        'SELECT user_id, graph_count, updated_at, GREATEST(0, TIMESTAMPDIFF(SECOND, updated_at, NOW())) AS age,
                answers_json
         FROM course_codap_draft WHERE activity_id = ? ORDER BY updated_at, exam_started',
        $activity_id
    );

    if ($students === false || $drafts === false) {
        throw new RuntimeException('시각화 현황 조회 실패');
    }

    $ids = array_column(course_codap_questions($codap), 'id');
    $list = array();

    foreach ($students as $row) {
        $list[strtolower($row['user_id'])] = array(
            'id' => (string)$row['user_id'], 'no' => (string)($row['student_no'] ?? ''),
            'name' => (string)($row['nick'] ?? ''), 'draft' => null, 'submissions' => array()
        );
    }
    foreach ($drafts as $row) {
        $key = strtolower($row['user_id']);
        if (isset($list[$key])) {
            $answers = json_decode((string)$row['answers_json'], true);
            $list[$key]['draft'] = array(
                'at' => (string)$row['updated_at'], 'age' => intval($row['age']), 'graphs' => intval($row['graph_count']),
                'answered' => count(array_filter($ids, static function ($id) use ($answers) {
                    return trim((string)($answers[$id] ?? '')) !== '';
                }))
            );
        }
    }
    foreach (course_codap_submissions($activity_id) as $item) {
        $key = strtolower($item['user']);
        if (isset($list[$key])) {
            unset($item['user']);
            $list[$key]['submissions'][] = $item;
        }
    }

    return array_values($list);
}

// 평가 관리 화면의 학생 목록. 이번 평가를 시작한 뒤의 저장과 제출만 센다.
function course_codap_exam_progress($codap)
{
    $since = $codap['started_at'];
    $max = floatval($codap['max_score']);
    $drafts = $since === null ? array() : pdo_query(
        'SELECT user_id, updated_at FROM course_codap_draft WHERE activity_id = ? AND exam_started = ?',
        intval($codap['activity_id']),
        $since
    );

    if ($drafts === false) {
        throw new RuntimeException('시각화 평가 현황 조회 실패');
    }

    $saved = array();
    foreach ($drafts as $row) {
        $saved[strtolower($row['user_id'])] = array('at' => (string)$row['updated_at']);
    }

    return array_map(static function ($student) use ($since, $max, $saved) {
        // 최근 것부터 온 목록을 낸 순서로 바꾼다.
        $list = array_reverse(array_values(array_filter($student['submissions'], static function ($item) use ($since) {
            return $since !== null && $item['at'] >= $since;
        })));
        $last = end($list);
        return array(
            'id' => $student['id'], 'no' => $student['no'], 'name' => $student['name'],
            'draft' => $saved[strtolower($student['id'])] ?? null,
            'submissions' => array_map(static function ($item) {
                return array('id' => $item['id'], 'no' => $item['no'], 'at' => $item['at']);
            }, $list),
            'choice' => $last && $last['score'] !== null ? array('score' => floatval($last['score']), 'max' => $max) : null
        );
    }, course_codap_class($codap));
}

function course_codap_json($data, $status = 200)
{
    course_notebook_json($data, $status);
}

/**
 * JSON 요청의 공통 확인: POST, 토큰, 활동. 실패하면 답을 보내고 끝낸다.
 */
function course_codap_post($activity_id = null)
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        course_codap_fail(405, 'request', '저장 요청만 허용합니다.');
    }
    // 서버 한도를 넘으면 PHP가 내용을 모두 비운다.
    if (empty($_POST) && intval($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        course_codap_fail(413, 'size', '내용이 너무 큽니다.');
    }
    if (!course_notebook_check_token($_POST['token'] ?? null)) {
        course_codap_fail(403, 'login', '로그인이 끊겼습니다. 새 창에서 다시 로그인한 뒤 이 화면을 새로고침해 주세요.');
    }

    return course_codap_load(
        $activity_id !== null ? $activity_id : course_notebook_id($_POST['activity_id'] ?? null)
    );
}

function course_codap_fail($status, $reason, $message, $extra = array())
{
    course_codap_json(array('ok' => false, 'reason' => $reason, 'message' => $message) + $extra, $status);
}

// 트랜잭션을 되돌리고 알맞은 답을 보낸다.
function course_codap_caught($e, $where)
{
    global $dbh;

    if ($dbh instanceof PDO && $dbh->inTransaction()) {
        $dbh->rollBack();
    }
    if ($e instanceof CourseCodapException) {
        course_codap_fail($e->status, $e->reason, $e->getMessage(), $e->extra);
    }
    error_log('[' . $where . '] ' . $e->getMessage());
    course_codap_fail(500, 'server', '처리하지 못했습니다. 잠시 뒤 다시 시도해 주세요.');
}

// 화면의 응답 헤더. 인라인 스크립트와 외부 주소를 막는다. CODAP은 같은 사이트의 분리된 iframe으로만 연다.
function course_codap_page_headers()
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header(
        "Content-Security-Policy: default-src 'none'; script-src 'self'; " .
        "style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; " .
        "frame-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'"
    );
}
