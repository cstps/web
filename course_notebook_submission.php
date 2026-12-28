<?php

/**
 * Notebook 한 부를 읽기 전용으로 본다.
 *   submission_id           : 제출본 (교사, 제출한 학생)
 *   activity_id + user_id   : 작업 중인 내용 (교사)
 */

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_functions.inc.php');
require_once('./include/course_notebook.inc.php');
require_once('./include/course_notebook_work.inc.php');

$view_title = 'Notebook 확인';
$viewer = (string)($_SESSION[$OJ_NAME . '_user_id'] ?? '');
$submission_id = course_notebook_id($_GET['submission_id'] ?? null);
$owner = is_string($_GET['user_id'] ?? null) ? $_GET['user_id'] : '';
$view_notebook = null;
$view_work = null;

try {
    if ($viewer !== '' && $submission_id > 0) {
        $rows = pdo_query(
            'SELECT activity_id, user_id, submission_no, content_json, submitted_at AS saved_at
             FROM course_notebook_submission WHERE submission_id = ? LIMIT 1',
            $submission_id
        );
        $view_work = $rows[0] ?? null;
        $view_notebook = $view_work ? course_notebook_load(intval($view_work['activity_id'])) : null;
        $access = $view_notebook ? course_notebook_access($view_notebook) : null;

        // 학생은 자기 제출만, 수행모드 중에는 시작 이후의 제출만 볼 수 있다.
        if ($access === 'student') {
            $context = course_notebook_context($viewer);
            if (
                strcasecmp($viewer, (string)$view_work['user_id']) !== 0 ||
                ($context !== '' && $view_work['saved_at'] < $context)
            ) {
                $view_work = null;
            }
        } elseif ($access !== 'manager') {
            $view_work = null;
        }
    } elseif ($viewer !== '' && $owner !== '' && strlen($owner) <= 48) {
        $activity_id = course_notebook_id($_GET['activity_id'] ?? null);
        $view_notebook = $activity_id > 0 ? course_notebook_load($activity_id) : null;
        $access = $view_notebook ? course_notebook_access($view_notebook) : null;

        if ($access === 'manager') {
            $rows = pdo_query(
                'SELECT activity_id, user_id, content_json, updated_at AS saved_at
                 FROM course_notebook_draft
                 WHERE activity_id = ? AND user_id = ?
                 ORDER BY updated_at DESC LIMIT 1',
                $activity_id,
                $owner
            );
            $view_work = $rows[0] ?? null;
        }
    }

    if ($view_work) {
        $view_files = course_notebook_files(intval($view_work['activity_id']));

        // 학생이 보관한 파일도 함께 넣어 교사가 같은 자료로 다시 실행할 수 있게 한다.
        if (course_notebook_keeps(intval($view_work['activity_id']))) {
            $names = array_column($view_files, 'name');
            foreach (course_notebook_kept_files(
                intval($view_work['activity_id']), intval($view_notebook['course_id']), (string)$view_work['user_id']
            ) as $file) {
                if (!in_array($file['name'], $names, true)) {
                    $view_files[] = $file + array('note' => '학생이 보관한 파일');
                }
            }
        }

        $rows = pdo_query('SELECT nick FROM users WHERE user_id = ? LIMIT 1', $view_work['user_id']);
        $view_name = (string)($rows[0]['nick'] ?? '');
        $view_is_manager = $access === 'manager';
        $view_grade = null;
        $view_choice = null;
        $view_versions = array();
        $view_previous = null;
        $view_next = null;

        if (isset($view_work['submission_no'])) {
            $activity_id = intval($view_work['activity_id']);
            $grading = course_notebook_grading($activity_id);

            // 학생에게는 공개한 뒤에만 점수와 의견을 보낸다.
            if ($view_is_manager || $grading['released']) {
                $grade = course_notebook_grades($activity_id, $view_work['user_id'])[$submission_id] ?? null;
                $view_grade = array(
                    'score' => $grade['score'] ?? null, 'feedback' => $grade['feedback'] ?? '',
                    'max' => $grading['max']
                );
                if ($view_is_manager) {
                    $choices = course_notebook_choice_cells(
                        course_notebook_answer_cells((string)$view_notebook['content_json'])
                    );
                    try {
                        $key = course_notebook_read_key(
                            course_notebook_exam($activity_id)['key'], array_column($choices, 'choice')
                        );
                    } catch (InvalidArgumentException $e) {
                        $key = array();     // 정답을 넣은 뒤 문항을 고친 경우
                    }
                    if ($key) {
                        $view_choice = course_notebook_choice_score($choices, $key, array_column(
                            json_decode((string)$view_work['content_json'], true)['cells'], 'source', 'id'
                        ));
                    }
                    $view_grade += array(
                        'submission_id' => $submission_id, 'grade_id' => $grade['id'] ?? 0,
                        'released' => $grading['released'],
                        'token' => course_notebook_can_edit($view_notebook) ? course_notebook_token() : null
                    );
                }
            }
        }

        // 교사가 이전 제출본과 앞뒤 학생의 마지막 제출본으로 이동할 수 있게 한다.
        if ($view_is_manager) {
            $found = false;
            foreach (course_notebook_class_progress(
                intval($view_work['activity_id']), intval($view_notebook['course_id'])
            ) as $student) {
                $last = end($student['submissions']);
                if (strcasecmp($student['id'], (string)$view_work['user_id']) === 0) {
                    $view_versions = array_reverse($student['submissions']);
                    $found = true;
                } elseif ($last && !$found) {
                    $view_previous = $last['id'];
                } elseif ($last) {
                    $view_next = $last['id'];
                    break;
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('[course_notebook_submission] ' . $e->getMessage());
    $view_work = null;
}

if (!$view_work) {
    http_response_code(404);
    $view_errors = '<h2>볼 수 있는 Notebook이 없습니다.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_notebook_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_notebook_submission.php');
