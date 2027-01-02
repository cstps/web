<?php

/**
 * 수업의 학생 자료 보관 기간. 수업을 종료한 날부터 1년이며, 그 뒤에는 익명 정보로 바꾼다.
 * 종료 단추를 누르지 않은 수업은 학년도가 끝나는 날(다음 해 2월 말일)에 종료한 것으로 본다.
 */

const COURSE_RETENTION_SOON_DAYS = 60;

/**
 * $course: status, school_year, ended_at이 있는 행.
 * 결과: end(종료일), until(보관 마지막 날), marked(종료 단추를 눌렀는지), days(남은 날). 셀 수 없으면 null.
 */
function course_retention(array $course, $today = null)
{
    $marked = intval($course['status'] ?? 1) === 0 && !empty($course['ended_at']);
    $year = intval($course['school_year'] ?? 0);

    if ($marked) {
        $end = new DateTimeImmutable(substr((string)$course['ended_at'], 0, 10));
    } elseif ($year >= 2000 && $year <= 2100) {
        $end = new DateTimeImmutable('last day of february ' . ($year + 1));
    } else {
        return null;
    }

    $until = $end->modify('+1 year');
    $today = new DateTimeImmutable($today ?? date('Y-m-d'));

    return array(
        'end' => $end->format('Y-m-d'), 'until' => $until->format('Y-m-d'), 'marked' => $marked,
        'days' => intval($today->diff($until)->format('%r%a'))
    );
}

function course_retention_date($date)
{
    return date('Y년 n월 j일', strtotime($date));
}
