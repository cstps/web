<?php
/*
 * 교사에게 보이는 학생 자료 보관 안내. 수업 목록(course_list.php)과 수업 화면(course_view.php)이 불러온다.
 * 수업 화면에서는 $retention_course에 그 수업의 정보를 넣는다.
 */
$retention = isset($retention_course) ? course_retention($retention_course) : null;
$retention_soon = $retention !== null && $retention['days'] <= COURSE_RETENTION_SOON_DAYS;
?>
<div class="ui <?= $retention_soon ? 'warning' : 'info' ?> message" style="display:block;">
    <?php if ($retention !== null): ?>
        <div class="header">학생 자료 보관: <?= course_retention_date($retention['until']) ?>까지</div>
        <p>
            <?= $retention['marked']
                ? '수업을 종료한 ' . course_retention_date($retention['end']) . '부터 1년입니다.'
                : '종료하지 않은 수업은 학년도가 끝나는 ' . course_retention_date($retention['end']) . '부터 1년으로 셉니다. 먼저 종료하면 종료한 날부터 1년입니다.' ?>
            그 뒤에는 누구의 것인지 알 수 없는 익명 정보로 바꾸며, 되돌릴 수 없습니다.
            필요한 자료는 그 전에 <a href="course_work_export.php?course_id=<?= intval($retention_course['course_id']) ?>">제출물 내려받기</a>로 받아 두세요.
        </p>
    <?php else: ?>
        <div class="header">학생 자료는 수업 종료 후 1년까지만 보관합니다</div>
        <p>1년이 지나면 누구의 것인지 알 수 없는 익명 정보로 바꾸어 통계로만 씁니다. 되돌릴 수 없습니다.</p>
        <details>
            <summary style="cursor:pointer;">바뀌는 것과 미리 하실 일</summary>
            <ul>
                <li>학생 명단, 제출한 과제와 Notebook, 점수와 의견, 메모는 지웁니다. 코딩 제출은 결과만 남기고 아이디, 별명, 코드를 지웁니다.</li>
                <li>종료 단추를 누르지 않은 수업은 학년도가 끝나는 2월 말일부터 1년으로 셉니다.</li>
                <li>수업과 관계없이 1년 넘게 접속하지 않은 학생 계정도 같은 방법으로 바꿉니다. 교사 계정은 바꾸지 않습니다.</li>
                <li><strong>수행평가 성적일람표처럼 성적 산출의 증빙이 되는 자료는 학생이 졸업한 뒤 1년 이상 학교에 보관해야 합니다.</strong>
                    이 사이트는 학교의 공식 보관 장소가 아니므로, 기간이 지나기 전에 내려받아 학교에 보관해 주세요.</li>
                <li>학생이 낸 결과물(코드, Notebook 등)의 보관 기간은 학교 학업성적관리규정을 확인해 주세요.</li>
            </ul>
        </details>
    <?php endif; ?>
</div>
