<?php

/**
 * Course Notebook 공용 함수.
 * db_info.inc.php와 course_functions.inc.php를 먼저 불러온 뒤 사용한다.
 */

require_once(__DIR__ . '/exam_lock.inc.php');
require_once(__DIR__ . '/notebook_problem.inc.php');

const COURSE_NOTEBOOK_MAX_BYTES = 1000000;
const COURSE_NOTEBOOK_MAX_CELLS = 200;
const COURSE_NOTEBOOK_MAX_SUBMISSION_BYTES = 6000000;
const COURSE_NOTEBOOK_MAX_FILES = 10;
const COURSE_NOTEBOOK_MAX_FILE_BYTES = 20971520;
const COURSE_NOTEBOOK_MAX_TOTAL_BYTES = 52428800;
const COURSE_NOTEBOOK_KEEP_FILES = 5;
const COURSE_NOTEBOOK_KEEP_BYTES = 20971520;

// 기존 학습 자료와 같은 비공개 저장소. PHP 내장 개발 서버에서만 다른 위치를 쓸 수 있다.
function course_notebook_storage_dir()
{
    return PHP_SAPI === 'cli-server' && defined('COURSE_NOTEBOOK_DEV_FILE_DIR')
        ? COURSE_NOTEBOOK_DEV_FILE_DIR
        : '/home/judge/course_files';
}

function course_notebook_id($value)
{
    return is_string($value) &&
        preg_match('/^[1-9][0-9]{0,9}$/D', $value) === 1 &&
        (float)$value <= 2147483647
            ? intval($value)
            : 0;
}

// Notebook 활동을 소속 차시, 수업의 상태와 함께 조회한다. 없으면 null.
function course_notebook_load($activity_id)
{
    $rows = pdo_query(
        "SELECT
            a.activity_id, a.course_id, a.lesson_id, a.activity_type, a.title, a.description,
            a.visible AS activity_visible, a.status AS activity_status,
            l.lesson_no, l.title AS lesson_title,
            l.visible AS lesson_visible, l.status AS lesson_status,
            c.course_name, c.status AS course_status, c.block_code_clipboard,
            a.created_by, p.activity_id AS problem_id, p.field AS problem_field, p.sharing AS problem_sharing,
            n.content_json, n.revision, n.allow_submit,
            x.activity_id AS exam_id, x.only_open, x.lock_others, x.record_leave,
            TIMESTAMPDIFF(SECOND, NOW(), x.ends_at) AS exam_left,
            COALESCE(g.is_released, 0) AS grade_released
         FROM course_activity a
         INNER JOIN course_lesson l
           ON l.lesson_id = a.lesson_id
          AND l.course_id = a.course_id
         INNER JOIN course c
           ON c.course_id = a.course_id
         INNER JOIN course_notebook n
           ON n.activity_id = a.activity_id
         LEFT JOIN course_notebook_exam x
           ON x.activity_id = a.activity_id
         LEFT JOIN course_notebook_grading g
           ON g.activity_id = a.activity_id
         LEFT JOIN notebook_problem p
           ON p.activity_id = a.activity_id
         WHERE a.activity_id = ?
           AND a.activity_type = 'notebook'
         LIMIT 1",
        $activity_id
    );

    return is_array($rows) && isset($rows[0]) ? $rows[0] : null;
}

// 평가가 끝날 때까지 남은 초. 평가 중이 아니면 0.
function course_notebook_exam_left($notebook)
{
    return max(0, intval($notebook['exam_left'] ?? 0));
}

/**
 * 학생이 지금 치르고 있는 평가 가운데 다른 자료를 잠그는 활동의 번호.
 * 활동과 차시가 공개된 평가만 본다. 없으면 빈 배열.
 */
function course_notebook_exam_locks($user_id)
{
    return array_map('intval', array_column(exam_lock_exams($user_id), 'activity_id'));
}

/**
 * 평가 때문에 학생이 이 활동(Notebook, 그림)을 열 수 없으면 그 이유를, 열 수 있으면 빈 문자열을 돌려준다.
 * 끝나는 순간에 보낸 자동 제출은 받을 수 있게 $grace초까지 기다린다.
 */
function course_notebook_exam_block($notebook, $user_id, $grace = 0)
{
    $activity_id = intval($notebook['activity_id']);
    $locks = course_notebook_exam_locks($user_id);

    if ($locks && !in_array($activity_id, $locks, true)) {
        return '평가 중에는 다른 자료를 열 수 없습니다. 평가 화면으로 돌아가 주세요.';
    }

    if (
        intval($notebook['only_open'] ?? 0) === 1 &&
        intval($notebook['grade_released']) !== 1 &&
        ($notebook['exam_left'] === null || intval($notebook['exam_left']) <= -$grace)
    ) {
        if ($notebook['exam_left'] !== null && ($notebook['activity_type'] ?? '') === 'simulation') {
            return '지금은 닫혀 있는 평가입니다. 선생님이 다시 열면 볼 수 있습니다.';
        }

        return $notebook['exam_left'] === null
            ? '아직 시작하지 않은 평가입니다. 선생님이 시작하면 화면을 새로고침해 주세요.'
            : '지금은 닫혀 있는 평가입니다. 선생님이 다시 시작하거나 점수를 공개하면 열 수 있습니다.';
    }

    return '';
}

// 평가와 관계없이 이 Notebook을 볼 수 있는 학생인지 확인한다.
// 문제은행의 문제는 수강과 관계없이 notebook_problem_can_open()의 규칙을 따른다.
function course_notebook_is_student($notebook)
{
    return intval($notebook['activity_status']) === 1 &&
        intval($notebook['lesson_status']) === 1 &&
        intval($notebook['lesson_visible']) === 1 &&
        (notebook_problem_is($notebook)
            ? notebook_problem_can_open($notebook)
            : intval($notebook['activity_visible']) === 1 && course_is_active_student(intval($notebook['course_id'])));
}

/**
 * 현재 사용자의 열람 자격: 'manager', 'student' 또는 null.
 * 학생은 공개된 차시와 활동만 볼 수 있다. 종료된 수업도 수강 기록이 있으면 볼 수 있다.
 */
function course_notebook_access($notebook, $grace = 0)
{
    global $OJ_NAME;

    if (
        intval($notebook['activity_status']) !== 1 ||
        intval($notebook['lesson_status']) !== 1
    ) {
        return null;
    }

    $course_id = intval($notebook['course_id']);

    if (
        (course_can_access($course_id) && course_can_manage_contests($course_id)) ||
        notebook_problem_is_owner($notebook)
    ) {
        return 'manager';
    }

    if (
        course_notebook_is_student($notebook) &&
        course_notebook_exam_block($notebook, (string)$_SESSION[$OJ_NAME . '_user_id'], $grace) === ''
    ) {
        return 'student';
    }

    return null;
}

function course_notebook_can_edit($notebook)
{
    return intval($notebook['course_status']) === 1 &&
        course_notebook_access($notebook) === 'manager';
}

function course_notebook_files($activity_id)
{
    $rows = pdo_query(
        "SELECT file_id, original_name, file_size
         FROM course_notebook_file
         WHERE activity_id = ?
         ORDER BY original_name",
        $activity_id
    );

    if ($rows === false) {
        throw new RuntimeException('수업 자료 목록 조회 실패');
    }

    return array_map(function ($row) {
        return array(
            'id' => intval($row['file_id']),
            'name' => (string)$row['original_name'],
            'size' => intval($row['file_size']),
            'url' => 'course_notebook_file.php?file_id=' . intval($row['file_id'])
        );
    }, $rows);
}

// 학생이 파일을 보관할 수 있는 Notebook인지 확인한다. 조회에 실패하면 쓰지 않는 것으로 본다.
function course_notebook_keeps($activity_id)
{
    $rows = pdo_query('SELECT activity_id FROM course_notebook_keep WHERE activity_id = ? LIMIT 1', $activity_id);

    return is_array($rows) && isset($rows[0]);
}

// 학생이 이 수업에 보관한 파일. 같은 수업의 다른 Notebook에서도 같은 목록을 쓴다.
function course_notebook_kept_files($activity_id, $course_id, $user_id)
{
    $rows = pdo_query(
        "SELECT file_id, original_name, file_size
         FROM course_notebook_student_file
         WHERE course_id = ? AND user_id = ?
         ORDER BY original_name",
        $course_id,
        $user_id
    );

    if ($rows === false) {
        throw new RuntimeException('보관한 파일 목록 조회 실패');
    }

    return array_map(function ($row) use ($activity_id) {
        return array(
            'id' => intval($row['file_id']),
            'name' => (string)$row['original_name'],
            'size' => intval($row['file_size']),
            'url' => 'course_notebook_keep.php?activity_id=' . intval($activity_id) .
                '&file_id=' . intval($row['file_id'])
        );
    }, $rows);
}

// 저장·업로드 요청 확인용 토큰. 같은 로그인 세션에서 반복해서 쓴다.
function course_notebook_token()
{
    global $OJ_NAME;

    $key = $OJ_NAME . '_notebook_token';
    $user_id = (string)($_SESSION[$OJ_NAME . '_user_id'] ?? '');

    if (
        !isset($_SESSION[$key]['user_id'], $_SESSION[$key]['token']) ||
        $_SESSION[$key]['user_id'] !== $user_id
    ) {
        $_SESSION[$key] = array(
            'user_id' => $user_id,
            'token' => bin2hex(random_bytes(32))
        );
    }

    return $_SESSION[$key]['token'];
}

function course_notebook_check_token($value)
{
    global $OJ_NAME;

    $saved = $_SESSION[$OJ_NAME . '_notebook_token'] ?? null;

    return is_string($value) &&
        isset($_SESSION[$OJ_NAME . '_user_id'], $saved['user_id'], $saved['token']) &&
        $saved['user_id'] === (string)$_SESSION[$OJ_NAME . '_user_id'] &&
        hash_equals($saved['token'], $value);
}

function course_notebook_text($value)
{
    if (is_array($value)) {
        foreach ($value as $line) {
            if (!is_string($line)) {
                throw new InvalidArgumentException('셀 내용의 형식이 올바르지 않습니다.');
            }
        }
        $value = implode('', $value);
    }

    if (!is_string($value)) {
        throw new InvalidArgumentException('셀 내용의 형식이 올바르지 않습니다.');
    }

    return str_replace(array("\r\n", "\r"), "\n", $value);
}

// 실행 결과에서 화면이 표시할 수 있는 종류만 남긴다. 알 수 없는 결과는 버린다.
function course_notebook_outputs($outputs)
{
    $clean = array();

    foreach (is_array($outputs) ? array_slice($outputs, 0, 40) : array() as $output) {
        $type = is_array($output) ? ($output['output_type'] ?? null) : null;

        if ($type === 'stream') {
            $clean[] = array(
                'output_type' => 'stream',
                'name' => ($output['name'] ?? '') === 'stderr' ? 'stderr' : 'stdout',
                'text' => course_notebook_text($output['text'] ?? '')
            );
        } elseif ($type === 'error') {
            $clean[] = array(
                'output_type' => 'error',
                'ename' => course_notebook_text($output['ename'] ?? ''),
                'evalue' => course_notebook_text($output['evalue'] ?? ''),
                'traceback' => array(course_notebook_text($output['traceback'] ?? ''))
            );
        } elseif ($type === 'execute_result' || $type === 'display_data') {
            $source = is_array($output['data'] ?? null) ? $output['data'] : array();
            $data = array();

            foreach (array('text/plain', 'text/html') as $mime) {
                if (isset($source[$mime])) {
                    $data[$mime] = course_notebook_text($source[$mime]);
                }
            }
            if (isset($source['image/png'])) {
                $image = course_notebook_text($source['image/png']);
                if (
                    strncmp($image, 'iVBORw0KGgo', 11) === 0 &&
                    strspn($image, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=') === strlen($image)
                ) {
                    $data['image/png'] = $image;
                }
            }
            if (!$data) {
                continue;
            }

            $item = array('output_type' => $type, 'metadata' => new stdClass(), 'data' => $data);
            if ($type === 'execute_result') {
                $item['execution_count'] = is_int($output['execution_count'] ?? null)
                    ? $output['execution_count'] : null;
            }
            $clean[] = $item;
        }
    }

    return $clean;
}

/**
 * ipynb 내용을 검사하고 필요한 항목만 남긴 JSON을 돌려준다.
 * 실행 결과는 $keep_outputs가 true일 때만 남긴다. 형식이 틀리면 InvalidArgumentException.
 */
function course_notebook_normalize($json, $keep_outputs = false)
{
    if (!is_string($json) || strlen($json) > 10 * COURSE_NOTEBOOK_MAX_BYTES) {
        throw new InvalidArgumentException('Notebook이 너무 큽니다.');
    }

    $data = json_decode($json, true, 64);

    if (
        !is_array($data) ||
        ($data['nbformat'] ?? null) !== 4 ||
        !isset($data['cells']) ||
        !is_array($data['cells'])
    ) {
        throw new InvalidArgumentException('Notebook 형식이 올바르지 않습니다. nbformat 4의 ipynb만 사용할 수 있습니다.');
    }

    if (count($data['cells']) > COURSE_NOTEBOOK_MAX_CELLS) {
        throw new InvalidArgumentException('셀은 ' . COURSE_NOTEBOOK_MAX_CELLS . '개까지 사용할 수 있습니다.');
    }

    $cells = array();
    $ids = array();

    foreach ($data['cells'] as $cell) {
        $type = is_array($cell) ? ($cell['cell_type'] ?? null) : null;

        if (!in_array($type, array('code', 'markdown', 'raw'), true)) {
            throw new InvalidArgumentException('지원하지 않는 셀이 있습니다.');
        }

        $id = $cell['id'] ?? null;

        if (
            !is_string($id) ||
            preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id) !== 1 ||
            isset($ids[$id])
        ) {
            $id = bin2hex(random_bytes(6));
        }
        $ids[$id] = true;

        $metadata = new stdClass();
        foreach (array('editable', 'deletable') as $name) {
            if (isset($cell['metadata'][$name]) && $cell['metadata'][$name] === false) {
                $metadata->$name = false;
            }
        }
        // 학생이 답을 쓰는 칸. 지울 수는 없고 내용은 고칠 수 있다.
        if ($type !== 'code' && ($cell['metadata']['answer'] ?? null) === true) {
            $metadata = (object)array('deletable' => false, 'answer' => true);
            // 객관식 답 칸은 고른 번호 하나만 담는다.
            $choice = $cell['metadata']['choice'] ?? null;
            if (is_int($choice) && $choice >= 2 && $choice <= 5) {
                $metadata->choice = $choice;
                $picked = trim(course_notebook_text($cell['source'] ?? ''));
                $cell['source'] = preg_match('/^[1-5]$/D', $picked) === 1 && intval($picked) <= $choice ? $picked : '';
            }
        }

        $clean = array(
            'id' => $id,
            'cell_type' => $type === 'code' ? 'code' : 'markdown',
            'metadata' => $metadata,
            'source' => course_notebook_text($cell['source'] ?? '')
        );

        if ($type === 'code') {
            $clean['execution_count'] = $keep_outputs && is_int($cell['execution_count'] ?? null)
                ? $cell['execution_count'] : null;
            $clean['outputs'] = $keep_outputs
                ? course_notebook_outputs($cell['outputs'] ?? null) : array();
        }

        $cells[] = $clean;
    }

    $result = json_encode(
        array(
            'nbformat' => 4,
            'nbformat_minor' => 5,
            'metadata' => array(
                'kernelspec' => array(
                    'name' => 'python3', 'display_name' => 'Python 3', 'language' => 'python'
                )
            ),
            'cells' => $cells
        ),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($result === false) {
        throw new InvalidArgumentException('Notebook에 사용할 수 없는 글자가 있습니다.');
    }

    if ($keep_outputs) {
        if (strlen($result) > COURSE_NOTEBOOK_MAX_SUBMISSION_BYTES) {
            throw new InvalidArgumentException('실행 결과가 너무 큽니다. 그래프나 출력이 많은 셀을 줄여 주세요.');
        }
    } elseif (strlen($result) > COURSE_NOTEBOOK_MAX_BYTES) {
        throw new InvalidArgumentException('Notebook의 글과 코드는 1MB까지 저장할 수 있습니다.');
    }

    return $result;
}

function course_notebook_starter()
{
    return course_notebook_normalize(json_encode(array(
        'nbformat' => 4,
        'cells' => array(
            array('cell_type' => 'markdown', 'source' => "# 제목\n\n학습 내용을 적어 주세요."),
            array('cell_type' => 'code', 'source' => "import pandas as pd\n")
        )
    )));
}

/**
 * 업로드한 수업 자료를 검사한다.
 * 공공 데이터에는 CP949로 저장한 CSV가 많으므로 UTF-8과 CP949를 모두 허용한다.
 */
function course_notebook_check_upload($file)
{
    foreach (array('name', 'tmp_name', 'size', 'error') as $key) {
        if (!is_array($file) || !isset($file[$key]) || is_array($file[$key])) {
            throw new InvalidArgumentException('파일을 하나씩 선택해 주세요.');
        }
    }

    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException(
            in_array($file['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)
                ? '파일이 너무 큽니다. 20MB까지 등록할 수 있습니다.'
                : '파일을 올리지 못했습니다. 다시 시도해 주세요.'
        );
    }

    $name = (string)$file['name'];

    // 아이패드와 Mac은 한글 이름의 자모를 나누어 보내므로 하나로 합친다.
    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($name, Normalizer::FORM_C);
        $name = is_string($normalized) ? $normalized : $name;
    }

    if (
        $name === '' ||
        preg_match('//u', $name) !== 1 ||
        mb_strlen($name, 'UTF-8') > 100 ||
        preg_match('#[\x00-\x1F\x7F/\\\\"\'<>|:*?]|^\.#', $name) === 1
    ) {
        throw new InvalidArgumentException('파일 이름은 100자까지이며 따옴표와 / \\ : * ? < > | 는 사용할 수 없습니다.');
    }

    $extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    $types = array(
        'csv' => 'text/csv', 'tsv' => 'text/tab-separated-values', 'txt' => 'text/plain',
        'json' => 'application/json', 'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    );

    if (!isset($types[$extension])) {
        throw new InvalidArgumentException('CSV, TSV, TXT, JSON, XLSX, XLS 파일만 등록할 수 있습니다.');
    }

    $size = filesize($file['tmp_name']);

    if ($size === false || $size < 1 || $size > COURSE_NOTEBOOK_MAX_FILE_BYTES) {
        throw new InvalidArgumentException('비어 있거나 20MB보다 큰 파일은 등록할 수 없습니다.');
    }

    $content = file_get_contents($file['tmp_name']);

    if ($content === false) {
        throw new RuntimeException('업로드 파일 읽기 실패');
    }

    if ($extension === 'xlsx') {
        $zip = new ZipArchive();
        $valid = $zip->open($file['tmp_name'], ZipArchive::CHECKCONS) === true;
        if ($valid) {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $total += $entry === false ? 0 : $entry['size'];
            }
            // 압축을 풀었을 때 지나치게 커지는 파일은 학생 기기를 멈추게 할 수 있다.
            $valid = $zip->locateName('xl/workbook.xml') !== false &&
                $zip->locateName('xl/vbaProject.bin') === false &&
                $total <= 209715200;
            $zip->close();
        }
    } elseif ($extension === 'xls') {
        $valid = strncmp($content, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) === 0;
    } else {
        $valid = strpos($content, "\0") === false && (
            mb_check_encoding($content, 'UTF-8') ||
            ($extension !== 'json' && mb_check_encoding($content, 'CP949'))
        );
        if ($valid && $extension === 'json') {
            json_decode($content);
            $valid = json_last_error() === JSON_ERROR_NONE;
        }
    }

    if (!$valid) {
        throw new InvalidArgumentException('파일 내용이 확장자와 맞지 않거나 손상되었습니다.');
    }

    return array(
        'name' => $name, 'size' => $size, 'mime_type' => $types[$extension],
        'sha256' => hash('sha256', $content), 'tmp_name' => $file['tmp_name']
    );
}

function course_notebook_json($data, $status = 200)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * Notebook 화면의 응답 헤더.
 * COOP/COEP는 변수를 유지한 실행 중지에 필요하고, CSP는 이 화면에서 외부 스크립트와 인라인 스크립트를 막는다.
 */
function course_notebook_page_headers()
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Embedder-Policy: require-corp');
    header(
        "Content-Security-Policy: default-src 'none'; script-src 'self'; " .
        "style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; " .
        "frame-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'"
    );
}

// 화면에 넘길 자료를 <script type="application/json"> 안에 안전하게 넣는다.
function course_notebook_embed($data)
{
    return json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
    );
}
