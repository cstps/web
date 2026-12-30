<?php
// 학생 학습현황(course_student_view.php)의 활동별 제출 표 (코딩 실습 제외)
$work_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$work_states = array('submitted' => array('green', '제출'), 'missing' => array('red', '미제출'), 'none' => array('grey', '해당 없음'));
?>
<style>
    .course-work-table td:first-child, .course-work-table .label { white-space: nowrap; }
    @media (max-width: 767px) { .course-work-table thead { display: none !important; } }
</style>
<h3 id="course-work-status" class="ui dividing header" style="margin-top:2rem;">Notebook·시각화·그림·과제 제출 현황</h3>

<?php if ($view_course_work === null) { ?>
    <div class="ui negative message">제출 현황을 불러오지 못했습니다. 잠시 후 새로고침해 주세요.</div>
<?php } elseif (!$view_course_work) { ?>
    <div class="ui info message">이 수업에 Notebook, 데이터 시각화, 그림, 과제 활동이 없습니다.</div>
<?php } else { ?>
    <table class="ui celled table course-work-table">
        <thead>
            <tr><th>차시</th><th>활동</th><th>상태</th><th>마지막 제출</th><th>점수</th><th>보기</th></tr>
        </thead>
        <tbody>
            <?php foreach ($view_course_work as $work) { ?>
                <?php $submission = $work['submission']; ?>
                <tr>
                    <td><?= $work['lesson_no'] ?>차시</td>
                    <td>
                        <?= $work_escape($work['title']) ?>
                        <span style="color:#5b6773;">(<?= $work_escape(COURSE_WORK_TYPES[$work['type']]) ?><?= $work['open'] ? '' : ', 비공개' ?>)</span>
                        <?php if (($submission['feedback'] ?? '') !== '') { ?>
                            <div style="color:#5b6773;"><?= nl2br($work_escape($submission['feedback'])) ?></div>
                        <?php } ?>
                    </td>
                    <td><span class="ui <?= $work_states[$work['state']][0] ?> label"><?= $work_states[$work['state']][1] ?></span></td>
                    <td>
                        <?php if ($submission !== null) { ?>
                            <?= $work_escape(substr($submission['at'], 0, 16)) ?><br><?= $submission['count'] ?>번 제출<?= $submission['late'] ? ', 마감 뒤' : '' ?>
                        <?php } ?>
                    </td>
                    <td><?= ($submission['score'] ?? null) !== null ? $work_escape(course_work_score($submission['score']) . ' / ' . course_work_score($submission['max'])) : '' ?></td>
                    <td>
                        <?php if ($submission !== null) { ?>
                            <a class="ui small basic button" target="_blank" rel="noopener" href="<?=
                                in_array($work['type'], array('notebook', 'codap'), true)
                                    ? 'course_' . $work['type'] . '_submission.php?submission_id=' . $submission['id']
                                    : 'course_' . $work['type'] . '_submissions.php?activity_id=' . $work['id']
                            ?>"><?= in_array($work['type'], array('notebook', 'codap'), true) ? '제출본' : '제출 현황' ?></a>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
<?php } ?>
