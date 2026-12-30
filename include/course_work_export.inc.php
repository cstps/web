<?php

/**
 * 수업 제출물 내려받기. 권한은 확인하지 않는다(course_work_export.php가 먼저 확인한다).
 *
 * 압축 파일을 서버에 만들지 않고 화면으로 바로 보낸다. 제출물은 하나씩 읽고 보낸 뒤 버린다.
 */

require_once(__DIR__ . '/course_work_record.inc.php');
require_once(__DIR__ . '/course_codap.inc.php');

const COURSE_EXPORT_TYPES = array('contest' => '코딩 실습') + COURSE_WORK_TYPES;
const COURSE_EXPORT_MAX_FILES = 20000;
// 압축하기 전의 크기. 넘으면 차시나 학생을 나누어 받게 한다.
const COURSE_EXPORT_MAX_BYTES = 1610612736;
const COURSE_EXPORT_FILE_DIR = '/home/judge/course_assignment_files';

// 받는 사람에게 바로 보내는 ZIP. 파일 이름은 UTF-8이다.
class CourseWorkZip
{
    private $central = '';
    private $offset = 0;
    public $count = 0;

    private function send($data)
    {
        echo $data;
        $this->offset += strlen($data);
    }

    public function add($name, $data, $time = null)
    {
        $at = getdate($time ?: time());
        $stamp = pack('vv',
            ($at['hours'] << 11) | ($at['minutes'] << 5) | intdiv($at['seconds'], 2),
            (max(0, $at['year'] - 1980) << 9) | ($at['mon'] << 5) | $at['mday']);
        $packed = gzdeflate($data, 6);
        $method = 8;
        if ($packed === false || strlen($packed) >= strlen($data)) {
            $packed = $data;
            $method = 0;
        }
        // 20: ZIP 2.0, 0x0800: 이름이 UTF-8
        $head = pack('vvv', 20, 0x0800, $method) . $stamp .
            pack('VVVvv', crc32($data), strlen($packed), strlen($data), strlen($name), 0);
        $this->central .= "PK\x01\x02" . pack('v', 20) . $head . pack('vvvVV', 0, 0, 0, 0, $this->offset) . $name;
        $this->send("PK\x03\x04" . $head . $name);
        $this->send($packed);
        $this->count += 1;
        flush();
    }

    public function finish()
    {
        $start = $this->offset;
        $this->send($this->central);
        $this->send("PK\x05\x06" . pack('vvvvVVv', 0, 0, $this->count, $this->count, $this->offset - $start, $start, 0));
        flush();
    }
}

// 윈도우와 Mac에서 모두 쓸 수 있는 파일 이름
function course_export_name($text, $length = 40)
{
    $text = (string)$text;
    if (class_exists('Normalizer')) {
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
    }
    $text = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $text);
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text), ' .');
    $text = rtrim(mb_substr($text, 0, $length, 'UTF-8'), ' .');

    // 윈도우가 따로 쓰는 이름
    return preg_match('/^(con|prn|aux|nul|com[0-9]|lpt[0-9])(\.|$)/i', $text) === 1 ? '_' . $text : $text;
}

// 이미 쓴 이름이면 뒤에 번호를 붙인다. 대소문자만 다른 이름도 같은 이름으로 본다.
function course_export_unique($name, array &$used)
{
    $dot = strrpos($name, '.');
    $base = $dot > 0 ? substr($name, 0, $dot) : $name;
    $tail = $dot > 0 ? substr($name, $dot) : '';
    $try = $name;

    for ($i = 2; isset($used[mb_strtolower($try, 'UTF-8')]); $i++) {
        $try = $base . ' (' . $i . ')' . $tail;
    }
    $used[mb_strtolower($try, 'UTF-8')] = true;

    return $try;
}

/**
 * 고른 범위의 학생, 활동, 제출 번호를 모은다. 제출 내용은 읽지 않는다.
 * $scope: student(빈 문자열이면 전체), from, to(차시 번호), types(활동 종류), all(모든 제출)
 */
function course_export_plan($course_id, array $scope)
{
    $class = course_work_class($course_id);
    $activities = array_filter($class['activities'], static function ($activity) use ($scope) {
        return in_array($activity['type'], $scope['types'], true) &&
            $activity['lesson_no'] >= $scope['from'] && $activity['lesson_no'] <= $scope['to'];
    });
    $students = array_values(array_filter($class['students'], static function ($student) use ($scope) {
        return $scope['student'] === '' || strcasecmp($student['id'], $scope['student']) === 0;
    }));
    $items = array();
    $bytes = 0;
    $count = 0;
    $queries = array(
        'notebook' => 'SELECT s.submission_id AS id, s.activity_id, s.user_id, s.submission_no, s.submitted_at,
                LENGTH(s.content_json) AS bytes, 0 AS solved, 0 AS problem_id FROM course_notebook_submission s',
        'codap' => 'SELECT s.submission_id AS id, s.activity_id, s.user_id, s.submission_no, s.submitted_at,
                LENGTH(s.answers_json) + LENGTH(s.images_json) AS bytes, 0 AS solved, 0 AS problem_id FROM course_codap_submission s',
        'simulation' => 'SELECT s.submission_id AS id, s.activity_id, s.user_id, s.submission_no, s.submitted_at,
                LENGTH(s.source_code) AS bytes, 0 AS solved, 0 AS problem_id FROM course_simulation_submission s',
        'assignment' => 'SELECT s.submission_id AS id, s.activity_id, s.user_id, s.submission_no, s.submitted_at,
                COALESCE(LENGTH(s.content_text), 0) + COALESCE((SELECT SUM(f.file_size) FROM course_assignment_submission_file f
                    WHERE f.submission_id = s.submission_id), 0) AS bytes, 0 AS solved, 0 AS problem_id
             FROM course_assignment_submission s'
    );
    $ids = array_fill_keys(array_map(static function ($student) {
        return strtolower($student['id']);
    }, $students), true);

    foreach ($activities as $key => $activity) {
        $type = $activity['type'];
        $one = count($students) === 1 ? array($students[0]['id']) : array();
        $rows = $type === 'contest'
            ? course_work_query('SELECT s.solution_id AS id, s.user_id, s.solution_id AS submission_no, s.in_date AS submitted_at,
                    s.code_length AS bytes, s.result = 4 AS solved, s.problem_id
                 FROM solution s WHERE s.contest_id = ? AND s.problem_id > 0' . ($one ? ' AND s.user_id = ?' : '') . ' ORDER BY s.solution_id',
                $activity['id'], ...$one)
            : course_work_query($queries[$type] . ' WHERE s.activity_id = ?' . ($one ? ' AND s.user_id = ?' : '') . ' ORDER BY s.submission_no',
                $activity['id'], ...$one);
        $picked = array();

        foreach ($rows as $row) {
            $user = strtolower($row['user_id']);
            if (!isset($ids[$user])) {
                continue;
            }
            $slot = $scope['all'] ? count($picked) : $user . '/' . intval($row['problem_id']);
            // 코딩 문제는 맞은 제출이 있으면 마지막 맞은 제출을 고른다.
            if (!$scope['all'] && isset($picked[$slot]) && $picked[$slot][1]['solved'] && intval($row['solved']) !== 1) {
                continue;
            }
            $picked[$slot] = array($user, array(
                'id' => intval($row['id']), 'no' => intval($row['submission_no']), 'at' => (string)$row['submitted_at'],
                'solved' => intval($row['solved']) === 1, 'bytes' => intval($row['bytes'])
            ));
        }
        foreach ($picked as $pick) {
            $items[$pick[0]][$key][] = $pick[1];
            $bytes += $pick[1]['bytes'];
            $count += 1;
        }
    }

    return array('students' => $students, 'activities' => $activities, 'items' => $items, 'bytes' => $bytes, 'count' => $count);
}

// ----- 제출물 하나를 파일로 바꾼다. 결과: 파일 이름 => 내용 -----

function course_export_escape($text)
{
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// 인터넷 접속과 스크립트를 막은 HTML 한 장. 학생이 쓴 내용은 모두 글자로만 넣는다.
function course_export_page($title, $note, $body)
{
    return '<!doctype html><html lang="ko"><head><meta charset="utf-8">' .
        '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; style-src \'unsafe-inline\'">' .
        '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . course_export_escape($title) . '</title><style>' .
        'body{max-width:900px;margin:24px auto;padding:0 16px;font:16px/1.7 "Malgun Gothic","Apple SD Gothic Neo",sans-serif;color:#1f2933}' .
        'pre{margin:0;padding:10px 12px;white-space:pre-wrap;overflow-wrap:anywhere;font:14px/1.5 Consolas,Menlo,monospace}' .
        '.text{margin:18px 0;white-space:pre-wrap;overflow-wrap:anywhere}.answer{padding:10px 14px;border-left:4px solid #2563eb;background:#eff6ff}' .
        '.code{margin:14px 0 0;border:1px solid #cbd5e1;background:#f8fafc}.out{border:1px solid #e2e8f0;border-top:0}.err{background:#fef2f2;color:#991b1b}' .
        'img{max-width:100%}iframe{width:100%;height:280px;border:0;resize:vertical}.note{color:#52606d}@media print{iframe{height:auto}}' .
        '</style></head><body><h1>' . course_export_escape($title) . '</h1><p class="note">' . course_export_escape($note) . '</p>' . $body . '</body></html>';
}

function course_export_notebook_html(array $data, $title, $note)
{
    $body = '';

    foreach ($data['cells'] ?? array() as $cell) {
        $source = course_notebook_text($cell['source'] ?? '');
        if (($cell['cell_type'] ?? '') !== 'code') {
            $body .= '<div class="text' . (($cell['metadata']['answer'] ?? null) === true ? ' answer' : '') . '">' . course_export_escape($source) . '</div>';
            continue;
        }
        $body .= '<div class="code"><pre>' . course_export_escape($source) . '</pre></div>';
        foreach ($cell['outputs'] ?? array() as $output) {
            $type = $output['output_type'] ?? '';
            $mime = is_array($output['data'] ?? null) ? $output['data'] : array();
            if ($type === 'stream') {
                $body .= '<div class="out"><pre>' . course_export_escape(course_notebook_text($output['text'] ?? '')) . '</pre></div>';
            } elseif ($type === 'error') {
                $trace = course_notebook_text($output['traceback'] ?? '');
                $body .= '<div class="out err"><pre>' . course_export_escape(preg_replace('/\x1b\[[0-9;]*m/', '',
                    $trace !== '' ? $trace : ($output['ename'] ?? '') . ': ' . ($output['evalue'] ?? ''))) . '</pre></div>';
            } elseif (isset($mime['image/png'])) {
                $body .= '<div class="out"><img alt="실행 결과 그림" src="data:image/png;base64,' . course_export_escape(course_notebook_text($mime['image/png'])) . '"></div>';
            } elseif (isset($mime['text/html'])) {
                // 표는 아무 권한이 없는 칸 안에서만 그린다.
                $body .= '<div class="out"><iframe sandbox="" title="실행 결과 표" srcdoc="' . course_export_escape(course_notebook_text($mime['text/html'])) . '"></iframe></div>';
            } elseif (isset($mime['text/plain'])) {
                $body .= '<div class="out"><pre>' . course_export_escape(course_notebook_text($mime['text/plain'])) . '</pre></div>';
            }
        }
    }

    return course_export_page($title, $note, $body);
}

function course_export_files(array $activity, array $item, $note)
{
    global $language_ext;

    $title = $activity['lesson_no'] . '차시 ' . $activity['title'];
    $files = array();
    $one = static function ($sql) use ($item) {
        $rows = course_work_query($sql, $item['id']);
        if (!isset($rows[0])) {
            throw new RuntimeException('제출 내용을 찾을 수 없음');
        }
        return $rows[0];
    };

    if ($activity['type'] === 'contest') {
        $row = $one('SELECT s.problem_id, s.language, s.contest_id, c.source, p.title,
                (SELECT MIN(k.num) FROM contest_problem k WHERE k.contest_id = s.contest_id AND k.problem_id = s.problem_id) AS num
             FROM solution s LEFT JOIN source_code c ON c.solution_id = s.solution_id
             LEFT JOIN problem p ON p.problem_id = s.problem_id WHERE s.solution_id = ?');
        if ($row['source'] === null) {
            throw new RuntimeException('제출한 코드를 찾을 수 없음');
        }
        $letter = $row['num'] !== null && intval($row['num']) < 26 ? chr(65 + intval($row['num'])) . '_' : '';
        $files[$letter . intval($row['problem_id']) . '_' . course_export_name($row['title'], 30) . '_' .
            ($item['solved'] ? '정답' : '미해결') . '.' . ($language_ext[intval($row['language'])] ?? 'txt')] = (string)$row['source'];

    } elseif ($activity['type'] === 'notebook') {
        $json = $one('SELECT content_json FROM course_notebook_submission WHERE submission_id = ?')['content_json'];
        $name = course_export_name($activity['title']) ?: 'Notebook';
        $files[$name . '.ipynb'] = (string)$json;
        $data = json_decode((string)$json, true);
        if (is_array($data)) {
            $files[$name . '.html'] = course_export_notebook_html($data, $title, $note);
        }

    } elseif ($activity['type'] === 'codap') {
        $row = $one('SELECT answers_json, images_json FROM course_codap_submission WHERE submission_id = ?');
        $body = '';
        foreach (json_decode((string)$row['answers_json'], true) ?: array() as $answer) {
            $body .= '<div class="text"><strong>' . course_export_escape($answer['question'] ?? '') . '</strong></div><div class="text answer">' .
                course_export_escape($answer['answer'] ?? '') . '</div>';
        }
        foreach (course_codap_read_images($row['images_json']) as $index => $image) {
            $body .= '<p><img alt="그래프 ' . ($index + 1) . '" src="data:image/png;base64,' . $image . '"></p>';
            $files['그래프' . ($index + 1) . '.png'] = (string)base64_decode($image, true);
        }
        $files['답과 그래프.html'] = course_export_page($title, $note, $body !== '' ? $body : '<p>질문과 그래프가 없는 제출입니다.</p>');

    } elseif ($activity['type'] === 'simulation') {
        $row = $one('SELECT s.source_code, m.source_language FROM course_simulation_submission s
             LEFT JOIN course_simulation m ON m.activity_id = s.activity_id WHERE s.submission_id = ?');
        $files['그림 코드.' . ($row['source_language'] === 'javascript' ? 'js' : 'py')] = (string)$row['source_code'];

    } elseif ($activity['type'] === 'assignment') {
        $text = (string)$one('SELECT content_text FROM course_assignment_submission WHERE submission_id = ?')['content_text'];
        if (trim($text) !== '') {
            $files['제출한 글.txt'] = $text;
        }
        $used = array('제출한 글.txt' => true);
        foreach (course_work_query('SELECT original_name, stored_name, file_size, sha256
             FROM course_assignment_submission_file WHERE submission_id = ? ORDER BY file_id', $item['id']) as $row) {
            $path = COURSE_EXPORT_FILE_DIR . '/' . $row['stored_name'];
            // pathinfo()는 서버의 언어 설정에 따라 한글 이름을 지우므로 직접 나눈다.
            $original = (string)$row['original_name'];
            $dot = strrpos($original, '.');
            $extension = $dot === false ? '' : course_export_name(substr($original, $dot + 1), 10);
            $name = course_export_unique((course_export_name($dot === false ? $original : substr($original, 0, $dot), 60) ?: '첨부') .
                ($extension !== '' ? '.' . $extension : ''), $used);
            $data = preg_match('/^[a-f0-9]{64}$/D', $row['stored_name']) === 1 && is_file($path) && !is_link($path) &&
                filesize($path) === intval($row['file_size']) ? file_get_contents($path) : false;
            if ($data === false || !hash_equals((string)$row['sha256'], hash('sha256', $data))) {
                $files[$name . ' - 받지 못함.txt'] = '첨부파일을 읽지 못했습니다. 과제 제출 현황에서 확인해 주세요.';
                continue;
            }
            $files[$name] = $data;
        }
    }

    return $files;
}

/**
 * 고른 제출물을 모두 보낸다. 읽지 못한 제출은 건너뛰고 ‘받지 못한 제출.txt’에 적는다.
 * 돌려주는 값은 보낸 파일 수이다.
 */
function course_export_send(array $plan, array $scope, $course_name, $scope_text)
{
    $zip = new CourseWorkZip();
    $folders = array();
    $names = array();
    $used = array();
    $width = strlen((string)max(array(10) + array_column($plan['activities'], 'lesson_no')));

    foreach ($plan['activities'] as $key => $activity) {
        $names[$key] = course_export_unique(rtrim(sprintf('%0' . $width . 'd', $activity['lesson_no']) . '차시_' .
            str_replace('.', ' ', course_export_name($activity['title']))), $used);
    }
    $used = array();
    foreach ($plan['students'] as $student) {
        $name = course_export_name(str_replace('.', ' ', trim($student['no'] . '_' . ($student['name'] !== '' ? $student['name'] : $student['id']), '_')));
        $folders[$student['id']] = course_export_unique($name !== '' ? $name : '학생', $used);
    }

    // 요약표를 맨 앞에 둔다.
    $table = fopen('php://temp', 'w+');
    fwrite($table, "\xEF\xBB\xBF");
    fputcsv($table, array('번호', '이름', '아이디', '차시', '종류', '활동', '상태', '제출 횟수', '마지막 제출', '점수', '만점', '교사 의견', '폴더'), ',', '"', '');
    foreach ($plan['students'] as $student) {
        foreach ($plan['activities'] as $key => $activity) {
            $cell = $student['cells'][$key];
            $work = $cell['submission'];
            $contest = $activity['type'] === 'contest';
            fputcsv($table, array_map('course_work_csv_cell', array(
                $student['no'], $student['name'], $student['id'], $activity['lesson_no'], COURSE_EXPORT_TYPES[$activity['type']], $activity['title'],
                $work === null ? ($cell['state'] === 'missing' ? '미제출' : '해당 없음') : ($contest ? $cell['text'] . ' 해결' : ($work['late'] ? '제출(늦음)' : '제출')),
                $work['count'] ?? 0, $work['at'] ?? '',
                !$contest && isset($work['score']) ? course_work_score($work['score']) : '', !$contest && isset($work['max']) ? course_work_score($work['max']) : '',
                $contest ? '' : ($work['feedback'] ?? ''),
                isset($plan['items'][strtolower($student['id'])][$key]) ? $folders[$student['id']] . '/' . $names[$key] : ''
            )), ',', '"', '');
        }
    }
    rewind($table);
    $zip->add('00_제출 요약.csv', stream_get_contents($table));
    fclose($table);

    $failed = array();
    foreach ($plan['students'] as $student) {
        foreach ($plan['items'][strtolower($student['id'])] ?? array() as $key => $items) {
            $activity = $plan['activities'][$key];
            $folder = $folders[$student['id']] . '/' . $names[$key] . '/';
            $used = array();
            foreach ($items as $index => $item) {
                try {
                    $files = course_export_files($activity, $item, trim($student['no'] . ' ' . $student['name']) . ', 제출 ' . $item['at']);
                } catch (Throwable $e) {
                    error_log('[course_work_export] ' . $activity['type'] . ' ' . $item['id'] . ': ' . $e->getMessage());
                    $failed[] = $folder . ' (' . $item['at'] . ' 제출)';
                    continue;
                }
                foreach ($files as $name => $data) {
                    $zip->add($folder . course_export_unique(($scope['all'] ? sprintf('%02d회_', $index + 1) : '') . $name, $used), $data, strtotime($item['at']) ?: null);
                }
                unset($files, $data);
            }
        }
    }

    if ($failed) {
        $zip->add('받지 못한 제출.txt', "아래 제출은 읽지 못했습니다. 수업 화면에서 확인해 주세요.\r\n\r\n" . implode("\r\n", $failed));
    }
    // 끝까지 받았는지 확인할 수 있게 마지막에 넣는다.
    $zip->add('안내.txt', implode("\r\n", array(
        $course_name, '받은 범위: ' . $scope_text, '받은 시각: ' . date('Y-m-d H:i'), '',
        '- 학생의 개인정보와 제출물이 들어 있습니다. 필요한 기간이 지나면 지워 주세요.',
        '- 제출하지 않고 쓰던 내용, 수업과 관계없이 혼자 푼 문제는 들어 있지 않습니다.',
        '- Notebook은 HTML 파일을 두 번 누르면 바로 볼 수 있습니다. 그림 활동은 코드만 보관되어 있어 그림은 없습니다.',
        $scope['all'] ? '- 모든 제출을 담았습니다. 파일 이름 앞의 숫자는 제출한 순서입니다.'
            : '- 활동마다 마지막 제출을 담았습니다. 코딩 문제는 맞은 제출이 있으면 마지막 맞은 제출입니다.'
    )) . "\r\n");
    $zip->finish();

    return $zip->count;
}
