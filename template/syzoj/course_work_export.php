<?php
$show_title = $view_title;
$export_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
include('template/' . $OJ_TEMPLATE . '/header.php');
?>
<style>
    .work-export input, .work-export select { font-size: 16px !important; }
    .work-export fieldset { margin: 0 0 1.2em; padding: 0; border: 0; }
    .work-export legend { margin-bottom: 6px; font-weight: 700; }
    .work-export .choices { display: flex; flex-wrap: wrap; gap: 6px 20px; }
    .work-export .choices label { display: inline-flex; align-items: center; gap: 6px; padding: 6px 0; }
    .work-export .dim { color: #5b6773; }
</style>
<div class="ui main container work-export" style="margin-top:2rem;margin-bottom:3rem;">
    <div class="ui segment">
        <a class="ui basic button" href="course_performance_dashboard.php?course_id=<?= $course_id ?>">수업 현황</a>
        <h2 class="ui header">제출물 내려받기
            <div class="sub header"><?= $export_escape($view_course_name) ?></div>
        </h2>
        <?php if ($view_error !== '') { ?><div class="ui negative message" role="alert"><?= $export_escape($view_error) ?></div><?php } ?>

        <?php if (!$view_students || !$view_lessons) { ?>
            <p>활성 수강생이나 활동이 없어 받을 제출물이 없습니다.</p>
        <?php } else { ?>
        <form class="ui form" method="post" action="course_work_export.php" id="work-export-form">
            <input type="hidden" name="token" value="<?= $export_escape($view_token) ?>">
            <input type="hidden" name="course_id" value="<?= $course_id ?>">
            <div class="three fields">
                <div class="field">
                    <label for="export-student">학생</label>
                    <select id="export-student" name="user_id">
                        <option value="">전체 (<?= count($view_students) ?>명)</option>
                        <?php foreach ($view_students as $student) { ?>
                            <option value="<?= $export_escape($student['user_id']) ?>"<?= strcasecmp($student['user_id'], $view_scope['student']) === 0 ? ' selected' : '' ?>><?= $export_escape(trim($student['student_no'] . ' ' . $student['nick'])) ?> (<?= $export_escape($student['user_id']) ?>)</option>
                        <?php } ?>
                    </select>
                </div>
                <?php foreach (array('from' => '시작 차시', 'to' => '끝 차시') as $name => $label) { ?>
                    <div class="field">
                        <label for="export-<?= $name ?>"><?= $label ?></label>
                        <select id="export-<?= $name ?>" name="<?= $name ?>">
                            <?php foreach ($view_lessons as $lesson) { ?><option value="<?= $lesson ?>"<?= $lesson === $view_scope[$name] ? ' selected' : '' ?>><?= $lesson ?>차시</option><?php } ?>
                        </select>
                    </div>
                <?php } ?>
            </div>
            <fieldset>
                <legend>활동 종류</legend>
                <div class="choices">
                    <?php foreach (COURSE_EXPORT_TYPES as $type => $label) { ?>
                        <label><input type="checkbox" name="types[]" value="<?= $type ?>"<?= in_array($type, $view_scope['types'], true) ? ' checked' : '' ?>> <?= $export_escape($label) ?></label>
                    <?php } ?>
                </div>
            </fieldset>
            <fieldset>
                <legend>제출</legend>
                <div class="choices">
                    <label><input type="radio" name="all" value="0"<?= $view_scope['all'] ? '' : ' checked' ?>> 마지막 제출만</label>
                    <label><input type="radio" name="all" value="1"<?= $view_scope['all'] ? ' checked' : '' ?>> 모든 제출</label>
                </div>
            </fieldset>
            <button type="submit" class="ui primary button"><i class="download icon"></i>압축 파일로 받기</button>
            <span class="dim" id="work-export-status" role="status"></span>
            <p class="dim" style="margin-top:12px;">학생마다 폴더로 나누고, 점수와 의견을 모은 요약표를 함께 넣습니다. 코딩 문제는 맞은 제출이 있으면 마지막 맞은 제출을 고릅니다.
                수업과 관계없이 혼자 푼 문제는 넣지 않습니다. 학생의 개인정보가 들어 있으니 받은 파일은 안전한 곳에 두고, 필요한 기간이 지나면 지워 주세요.</p>
        </form>
        <?php } ?>
    </div>

    <div class="ui segment">
        <h3 class="ui header">최근 내려받은 기록</h3>
        <?php if (!$view_exports) { ?>
            <p class="dim">아직 기록이 없습니다.</p>
        <?php } else { ?>
            <table class="ui celled table">
                <thead><tr><th>시각</th><th>받은 사람</th><th>범위</th><th>결과</th></tr></thead>
                <tbody>
                    <?php foreach ($view_exports as $export) { ?>
                        <tr>
                            <td><?= $export_escape(substr($export['started_at'], 0, 16)) ?></td>
                            <td><?= $export_escape($export['user_id']) ?></td>
                            <td><?= $export_escape($export['scope']) ?></td>
                            <td><?= $export['finished_at'] !== null ? '파일 ' . number_format($export['file_count']) . '개' : '받는 중이거나 중단됨' ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </div>
</div>
<script>
    (function () {
        "use strict";
        const form = document.getElementById("work-export-form");
        if (!form) return;
        form.addEventListener("submit", function () {
            document.getElementById("work-export-status").textContent = "모으고 있습니다. 곧 내려받기가 시작됩니다. 끝나면 새로고침해 기록을 확인하세요.";
        });
    })();
</script>
<?php include('template/' . $OJ_TEMPLATE . '/footer.php'); ?>
