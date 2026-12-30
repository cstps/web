<?php
// 수업 현황(course_performance_dashboard.php)의 학생 × 활동 표
$all_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$all_names = COURSE_WORK_TYPES + array('contest' => '코딩 실습');
$all_url = static function ($activity) use ($course_id) {
    if ($activity['type'] === 'contest') {
        return 'course_performance_dashboard.php?course_id=' . intval($course_id) . '&activity_type=contest&contest_id=' . $activity['id'];
    }
    return 'course_' . $activity['type'] . '_submissions.php?activity_id=' . $activity['id'];
};
?>
<style>
    .class-work-wrap { max-height: 75vh; overflow: auto; border: 1px solid #d4d7db; }
    .class-work { border-collapse: separate; border-spacing: 0; font-size: 14px; }
    .class-work th, .class-work td { padding: 6px 8px; border-right: 1px solid #e3e6e9; border-bottom: 1px solid #e3e6e9; background: #fff; text-align: center; white-space: nowrap; }
    .class-work thead th { position: sticky; top: 0; z-index: 2; background: #f5f7f9; vertical-align: bottom; }
    .class-work .class-work-name { position: sticky; left: 0; z-index: 1; text-align: left; }
    .class-work thead .class-work-name { z-index: 3; }
    .class-work thead a { display: block; width: 104px; white-space: normal; overflow-wrap: anywhere; font-weight: 600; line-height: 1.35; }
    .class-work thead span { display: block; color: #5b6773; font-weight: 400; font-size: 12px; }
    .class-work tfoot td { background: #f5f7f9; }
    .class-work td.is-done { background: #e6f6ea; color: #14602b; }
    .class-work td.is-part { background: #fff1d6; color: #7a4700; }
    .class-work td.is-missing { background: #fde8e7; color: #a11d15; }
    .class-work td a { color: inherit; text-decoration: underline; }
    .class-work-only tbody tr:not(.has-missing) { display: none; }
    .class-work-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin-bottom: 12px; }
</style>
<section class="ui segment" aria-labelledby="class-work-title">
    <h3 class="ui header" id="class-work-title">수업 전체 현황</h3>
    <?php if ($view_class_work === null) { ?>
        <div class="ui negative message" role="alert">수업 전체 현황을 불러오지 못했습니다. 잠시 후 다시 열어 주세요.</div>
    <?php } elseif (!$view_class_work['students'] || !$view_class_work['activities']) { ?>
        <p>활성 수강생이나 공개된 활동이 없어 보일 내용이 없습니다.</p>
    <?php } else { ?>
        <div class="class-work-bar">
            <label><input type="checkbox" id="class-work-only"> 미제출이 있는 학생만 보기</label>
            <a class="ui small basic button" href="course_performance_dashboard.php?course_id=<?= intval($course_id) ?>&amp;format=csv">
                <i class="download icon"></i>표 내려받기 (CSV)
            </a>
            <a class="ui small basic button" href="course_work_export.php?course_id=<?= intval($course_id) ?>">
                <i class="archive icon"></i>제출물 내려받기 (ZIP)
            </a>
        </div>
        <p style="color:#5b6773;">학생 이름을 누르면 학습현황이, 활동 이름을 누르면 활동별 현황이 열립니다.
            코딩 실습은 해결한 문제 수, 다른 활동은 마지막 제출의 점수입니다. 비공개 활동은 미제출로 세지 않습니다.</p>
        <div class="class-work-wrap" id="class-work-wrap" tabindex="0" role="region" aria-label="수업 전체 현황 표">
            <table class="class-work">
                <thead>
                    <tr>
                        <th class="class-work-name">학생</th>
                        <th>미제출</th>
                        <?php foreach ($view_class_work['activities'] as $activity) { ?>
                            <th><span><?= $activity['lesson_no'] ?>차시, <?= $all_escape($all_names[$activity['type']]) ?><?= $activity['open'] ? '' : ', 비공개' ?></span>
                                <a href="<?= $all_escape($all_url($activity)) ?>"><?= $all_escape($activity['title']) ?></a></th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $all_done = array(); ?>
                    <?php foreach ($view_class_work['students'] as $student) { ?>
                        <tr<?= $student['missing'] > 0 ? ' class="has-missing"' : '' ?>>
                            <td class="class-work-name"><?= $all_escape($student['no']) ?>
                                <a href="course_student_view.php?course_id=<?= intval($course_id) ?>&amp;user_id=<?= rawurlencode($student['id']) ?>"><?=
                                    $all_escape($student['name'] !== '' ? $student['name'] : $student['id']) ?></a></td>
                            <td><?= $student['missing'] > 0 ? $student['missing'] . '개' : '없음' ?></td>
                            <?php foreach ($view_class_work['activities'] as $key => $activity) { ?>
                                <?php
                                $cell = $student['cells'][$key];
                                $all_done[$key] = ($all_done[$key] ?? 0) + ($cell['submission'] !== null ? 1 : 0);
                                $linked = $cell['submission'] !== null && in_array($activity['type'], array('notebook', 'codap'), true);
                                ?>
                                <td class="is-<?= $cell['state'] ?>"<?= $cell['submission'] !== null
                                    ? ' title="' . $all_escape('마지막 제출 ' . substr($cell['submission']['at'], 0, 16) . ', ' . $cell['submission']['count'] . '번 제출') . '"' : '' ?>><?=
                                    $linked ? '<a target="_blank" rel="noopener" href="course_' . $activity['type'] . '_submission.php?submission_id=' . $cell['submission']['id'] . '">' : '' ?><?=
                                    $all_escape($cell['text']) ?><?= $linked ? '</a>' : '' ?></td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="class-work-name">제출한 학생</td>
                        <td></td>
                        <?php foreach ($view_class_work['activities'] as $key => $activity) { ?>
                            <td><?= $all_done[$key] ?>/<?= count($view_class_work['students']) ?>명</td>
                        <?php } ?>
                    </tr>
                </tfoot>
            </table>
        </div>
        <script>
            (function () {
                var box = document.getElementById("class-work-only");
                var show = function () {
                    document.getElementById("class-work-wrap").classList.toggle("class-work-only", box.checked);
                };
                box.addEventListener("change", show);
                show();
            })();
        </script>
    <?php } ?>
</section>
