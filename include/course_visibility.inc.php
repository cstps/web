<?php

require_once(__DIR__ . '/course_functions.inc.php');

// ============================================================
// 차시와 학습 활동의 공개 상태
//
// 학생에게는 차시와 활동이 모두 공개일 때만 보인다.
// 코딩 실습은 활동과 대회의 공개 상태를 항상 같이 바꾼다.
// ============================================================

// 화면을 새로 열지 않고 여러 번 바꿀 수 있도록 1회용이 아닌 토큰을 쓴다.
function course_visibility_token()
{
    global $OJ_NAME;

    $key = $OJ_NAME . '_course_visibility_token';

    if (
        !isset($_SESSION[$key]) ||
        !is_string($_SESSION[$key]) ||
        !preg_match('/^[0-9a-f]{64}$/D', $_SESSION[$key])
    ) {
        $_SESSION[$key] = bin2hex(random_bytes(32));
    }

    return $_SESSION[$key];
}

function course_visibility_token_valid($token)
{
    return is_string($token) &&
        hash_equals(course_visibility_token(), $token);
}

function course_visibility_run($sql, ...$arguments)
{
    if (pdo_query($sql, ...$arguments) === false) {
        throw new RuntimeException('공개 상태를 저장하지 못했습니다.');
    }
}

// 활동 하나가 공개 상태인지 확인한다. 코딩 실습은 대회도 공개여야 한다.
function course_activity_is_open(array $activity)
{
    if (intval($activity['activity_visible']) !== 1) {
        return false;
    }

    return $activity['activity_type'] !== 'contest' ||
        intval($activity['contest_visible'] ?? 0) === 1;
}

/**
 * 차시 하나의 공개 상태. 화면을 고치는 데 필요한 값만 돌려준다.
 */
function course_visibility_lesson_state($course_id, $lesson_id)
{
    $lessons = pdo_query(
        "SELECT lesson_id, visible
         FROM course_lesson
         WHERE lesson_id = ? AND course_id = ? AND status = 1
         LIMIT 1",
        $lesson_id,
        $course_id
    );

    if (!is_array($lessons) || !isset($lessons[0])) {
        throw new RuntimeException('차시를 다시 확인하지 못했습니다.');
    }

    $activities = array();

    foreach (course_visibility_activities($course_id, $lesson_id) as $activity) {
        $activities[] = array(
            'activity_id' => intval($activity['activity_id']),
            'open' => course_activity_is_open($activity),
        );
    }

    return array(
        'lesson_id' => intval($lesson_id),
        'open' => intval($lessons[0]['visible']) === 1,
        'activities' => $activities,
    );
}

function course_visibility_activities($course_id, $lesson_id)
{
    $rows = pdo_query(
        "SELECT
             ca.activity_id, ca.lesson_id, ca.activity_type,
             ca.visible AS activity_visible,
             cc.contest_id, cc.visible AS contest_visible
         FROM course_activity ca
         LEFT JOIN course_activity_contest cac
           ON cac.activity_id = ca.activity_id
         LEFT JOIN course_contest cc
           ON cc.id = cac.course_contest_id
          AND cc.course_id = ca.course_id
          AND cc.status = 1
         WHERE ca.course_id = ? AND ca.lesson_id = ? AND ca.status = 1
         ORDER BY ca.sort_order, ca.activity_id",
        $course_id,
        $lesson_id
    );

    if (!is_array($rows)) {
        throw new RuntimeException('차시의 활동을 조회하지 못했습니다.');
    }

    return $rows;
}

function course_visibility_set_lesson($course_id, $lesson_id, $visible)
{
    course_visibility_run(
        "UPDATE course_lesson
         SET visible = ?
         WHERE lesson_id = ? AND course_id = ? AND status = 1",
        $visible,
        $lesson_id,
        $course_id
    );
}

function course_visibility_set_activity($course_id, array $activity, $visible)
{
    if (
        $activity['activity_type'] === 'contest' &&
        intval($activity['contest_id'] ?? 0) > 0
    ) {
        course_visibility_set_contest(
            $course_id,
            intval($activity['contest_id']),
            $visible
        );
        return;
    }

    course_visibility_run(
        "UPDATE course_activity
         SET visible = ?
         WHERE activity_id = ? AND course_id = ? AND status = 1",
        $visible,
        intval($activity['activity_id']),
        $course_id
    );
}

// ============================================================
// 코딩 실습(Contest) 공개 상태와 학생 참가 권한
//
// created: Course 전용 대회. 공개하면 권한을 주고 숨기면 거둔다.
// linked : 기존 대회 연결. Course가 준 권한만 추적해 거둔다.
//
// 차시의 공개 상태는 바꾸지 않는다.
// ============================================================

function course_visibility_set_contest($course_id, $contest_id, $visible)
{
    $rows = pdo_query(
        "SELECT id, link_type
         FROM course_contest
         WHERE course_id = ? AND contest_id = ? AND status = 1
         LIMIT 1",
        $course_id,
        $contest_id
    );

    if (!is_array($rows) || !isset($rows[0])) {
        throw new RuntimeException('연결된 대회를 찾지 못했습니다.');
    }

    $link_type = trim((string)($rows[0]['link_type'] ?? 'created'));

    course_visibility_run(
        "UPDATE course_contest
         SET visible = ?
         WHERE course_id = ? AND contest_id = ? AND status = 1",
        $visible,
        $course_id,
        $contest_id
    );

    course_visibility_run(
        "UPDATE course_activity ca
         INNER JOIN course_activity_contest cac
             ON cac.activity_id = ca.activity_id
         SET ca.visible = ?
         WHERE cac.course_contest_id = ?
           AND ca.course_id = ?
           AND ca.activity_type = 'contest'
           AND ca.status = 1",
        $visible,
        intval($rows[0]['id']),
        $course_id
    );


    $student_rows = pdo_query(
        "SELECT user_id
         FROM course_student
         WHERE course_id = ?
           AND status = 1
         ORDER BY user_id",
        $course_id
    );


    if (!is_array($student_rows)) {
        $student_rows = array();
    }


    foreach ($student_rows as $student) {

        if (
            !isset($student['user_id']) ||
            trim($student['user_id']) === ''
        ) {
            continue;
        }


        $student_user_id =
            trim($student['user_id']);


        // --------------------------------------------------------
        // 기존 Contest 연결
        // --------------------------------------------------------

        if ($link_type === 'linked') {

            if ($visible === 1) {

                /*
                 * visible UPDATE가 먼저 실행되었으므로
                 * 공통 함수의 활성·공개 조건 검사를 통과한다.
                 */
                course_grant_linked_student_right(
                    $course_id,
                    $contest_id,
                    $student_user_id
                );

            } else {

                /*
                 * Course가 실제 추가하고 추적 중인 권한만 회수한다.
                 * 학생이 원래 가지고 있던 권한은 삭제하지 않는다.
                 */
                course_revoke_linked_student_right(
                    $course_id,
                    $contest_id,
                    $student_user_id
                );
            }


            continue;
        }


        // --------------------------------------------------------
        // Course에서 생성한 Contest
        // --------------------------------------------------------

        if ($link_type === 'created') {

            $rightstr =
                "c".$contest_id;


            // ----------------------------------------------------
            // 공개
            // ----------------------------------------------------

            if ($visible === 1) {

                $exists = pdo_query(
                    "SELECT 1
                     FROM privilege
                     WHERE user_id = ?
                       AND rightstr = ?
                       AND valuestr = 'true'
                       AND defunct = 'N'
                     LIMIT 1",
                    $student_user_id,
                    $rightstr
                );


                if (!$exists) {

                    pdo_query(
                        "INSERT INTO privilege
                        (
                            user_id,
                            rightstr,
                            valuestr,
                            defunct
                        )
                        VALUES (?, ?, 'true', 'N')",
                        $student_user_id,
                        $rightstr
                    );
                }

            } else {

                // ------------------------------------------------
                // 숨김
                // ------------------------------------------------

                pdo_query(
                    "DELETE FROM privilege
                     WHERE user_id = ?
                       AND rightstr = ?",
                    $student_user_id,
                    $rightstr
                );
            }
        }
    }
}
