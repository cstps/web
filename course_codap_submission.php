<?php

/**
 * 시각화 작업 한 부를 읽기 전용으로 본다.
 *   submission_id           : 제출본 (교사, 제출한 학생)
 *   activity_id + user_id   : 작업 중인 내용 (교사)
 */

require_once('./include/db_info.inc.php');
require_once('./include/const.inc.php');
require_once('./include/memcache.php');
require_once('./include/setlang.php');
require_once('./include/course_codap.inc.php');

exam_lock_enforce();

$view_title = '시각화 확인';
$viewer = course_codap_user();
$submission_id = course_notebook_id($_GET['submission_id'] ?? null);
$owner = is_string($_GET['user_id'] ?? null) && strlen($_GET['user_id']) <= 48 ? $_GET['user_id'] : '';
$view_work = null;
$view_codap = null;

try {
    if ($viewer !== '' && $submission_id > 0) {
        $rows = pdo_query(
            'SELECT activity_id, user_id, submission_no, answers_json, images_json, submitted_at AS saved_at
             FROM course_codap_submission WHERE submission_id = ? LIMIT 1',
            $submission_id
        );
    } elseif ($viewer !== '' && $owner !== '') {
        $rows = pdo_query(
            'SELECT activity_id, user_id, answers_json, document_gz IS NOT NULL AS has_document, updated_at AS saved_at
             FROM course_codap_draft WHERE activity_id = ? AND user_id = ?
             ORDER BY updated_at DESC, exam_started DESC LIMIT 1',
            course_notebook_id($_GET['activity_id'] ?? null),
            $owner
        );
    }

    $view_work = $rows[0] ?? null;
    $view_codap = $view_work ? course_codap_load(intval($view_work['activity_id'])) : null;
    $access = $view_codap ? course_codap_access($view_codap) : null;
    $view_is_manager = $access === 'manager';

    $state = $access === 'student' ? course_codap_state($view_codap, $viewer) : null;
    $since = $state['since'] ?? null;

    // 학생은 자기 제출만, 평가 중에는 그 평가에서 낸 것만 볼 수 있다. 작업 중인 내용은 활동 화면에서 이어서 한다.
    if (!$view_is_manager && !(
        $state !== null && $state['block'] === '' && $submission_id > 0 &&
        strcasecmp($viewer, (string)$view_work['user_id']) === 0 &&
        ($since === null || $view_work['saved_at'] >= $since)
    )) {
        $view_work = null;
    }

    if ($view_work) {
        $activity_id = intval($view_work['activity_id']);
        $rows = pdo_query('SELECT nick FROM users WHERE user_id = ? LIMIT 1', $view_work['user_id']);
        $view_name = (string)($rows[0]['nick'] ?? '');
        $answers = json_decode($view_work['answers_json'], true);

        if ($submission_id > 0) {
            $view_answers = $answers;
        } else {
            $view_answers = array_map(static function ($question) use ($answers) {
                return array('question' => $question['text'], 'answer' => (string)($answers[$question['id']] ?? ''));
            }, course_codap_questions($view_codap));
        }

        $view_versions = array();
        $view_previous = null;
        $view_next = null;
        $view_grade = null;

        if ($view_is_manager) {
            // 이전 제출본과 앞뒤 학생의 마지막 제출본으로 이동할 수 있게 한다.
            $found = false;
            foreach (course_codap_class($view_codap) as $student) {
                $last = $student['submissions'][0] ?? null;
                if (strcasecmp($student['id'], (string)$view_work['user_id']) === 0) {
                    $view_versions = $student['submissions'];
                    $found = true;
                } elseif ($last && !$found) {
                    $view_previous = $last['id'];
                } elseif ($last) {
                    $view_next = $last['id'];
                    break;
                }
            }
        } else {
            $view_versions = array_values(array_filter(
                course_codap_submissions($activity_id, $viewer),
                static function ($item) use ($since) {
                    return $since === null || $item['at'] >= $since;
                }
            ));
        }

        if ($submission_id > 0 && ($view_is_manager || ($since === null && intval($view_codap['is_released']) === 1))) {
            $list = array_column(course_codap_submissions($activity_id, $view_work['user_id']), null, 'id');
            $view_grade = $list[$submission_id];
        }

        $view_can_grade = $view_is_manager && $submission_id > 0 && course_codap_can_edit($view_codap);
        $view_data = array(
            'mode' => 'read',
            'document' => $submission_id > 0 ? 'course_codap_document.php?submission_id=' . $submission_id
                : (intval($view_work['has_document']) === 1
                    ? 'course_codap_document.php?activity_id=' . $activity_id . '&user_id=' . rawurlencode($view_work['user_id']) : null),
            'submission_id' => $submission_id,
            'grade_id' => $view_grade['grade_id'] ?? 0,
            'token' => $view_can_grade ? course_notebook_token() : null
        );
    }
} catch (Throwable $e) {
    error_log('[course_codap_submission] ' . $e->getMessage());
    $view_work = null;
}

if (!$view_work) {
    http_response_code(404);
    $view_errors = '<h2>볼 수 있는 작업이 없습니다.</h2>';
    require('template/' . $OJ_TEMPLATE . '/error.php');
    exit;
}

course_codap_page_headers();
require('template/' . $OJ_TEMPLATE . '/course_codap_submission.php');
