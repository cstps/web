<?php
$notebook_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$notebook_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$notebook_label = isset($view_work['submission_no'])
    ? intval($view_work['submission_no']) . '차 제출'
    : '작업 중인 내용';
$notebook_person = $view_name !== '' ? $view_name . ' (' . $view_work['user_id'] . ')' : $view_work['user_id'];
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $notebook_escape($notebook_person . ' ' . $notebook_label) ?> - Notebook</title>
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=10">
</head>
<body class="nb-page">
<header class="nb-top">
    <a class="nb-button" href="<?= $view_is_manager ? 'course_notebook_submissions.php' : 'course_notebook_view.php' ?>?activity_id=<?= intval($view_work['activity_id']) ?>"><?= $view_is_manager ? '제출 현황' : 'Notebook으로' ?></a>
    <div class="nb-title">
        <span><?= $notebook_escape($view_notebook['title']) ?></span>
        <h1><?= $notebook_escape($notebook_person) ?>, <?= $notebook_escape($notebook_label) ?></h1>
    </div>
</header>
<main class="nb-main">
    <p class="nb-guide"><?= isset($view_work['submission_no'])
        ? '제출 시각 ' . $notebook_escape($view_work['saved_at']) . '. 제출한 때의 결과이며, 여기서 다시 실행해도 제출본은 바뀌지 않습니다.'
        : '마지막 저장 ' . $notebook_escape($view_work['saved_at']) . '. 작업 중에는 실행 결과가 저장되지 않으므로 필요하면 직접 실행해 보세요.' ?></p>
    <?php if ($view_is_manager && $view_versions): ?>
        <div class="nb-row">
            <?php if ($view_previous): ?><a class="nb-button" href="course_notebook_submission.php?submission_id=<?= intval($view_previous) ?>">이전 학생</a><?php endif; ?>
            <?php if ($view_next): ?><a class="nb-button" href="course_notebook_submission.php?submission_id=<?= intval($view_next) ?>">다음 학생</a><?php endif; ?>
            <label for="nb-versions">제출본</label>
            <select id="nb-versions" class="nb-select">
                <?php if (!isset($view_work['submission_no'])): ?><option value="" selected disabled>현재 작업</option><?php endif; ?>
                <?php foreach ($view_versions as $version): ?>
                    <option value="<?= intval($version['id']) ?>"<?= $version['id'] === $submission_id ? ' selected' : '' ?>><?= intval($version['no']) ?>차, <?= $notebook_escape(substr($version['at'], 5, 11)) ?><?= $version['score'] !== null ? ', ' . $notebook_escape($version['score']) . '점' : '' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <?php if ($view_grade !== null && !empty($view_grade['token'])): ?>
        <form id="nb-grade" class="nb-grade">
            <div class="nb-row">
                <label for="nb-score">점수</label>
                <input type="text" id="nb-score" class="nb-number" inputmode="decimal" maxlength="6" autocomplete="off" value="<?= $notebook_escape($view_grade['score']) ?>">
                <span>/ <?= intval($view_grade['max']) ?>점</span>
                <?php if ($view_choice !== null): ?>
                    <span class="nb-dim">객관식 <?= $notebook_escape($view_choice['score']) ?> / <?= $notebook_escape($view_choice['max']) ?>점<?= $view_choice['wrong'] ? ', 틀린 문항 ' . implode(', ', $view_choice['wrong']) : '' ?>. 서술형과 더한 점수를 적습니다.</span>
                <?php endif; ?>
            </div>
            <label for="nb-feedback">의견</label>
            <textarea id="nb-feedback" class="nb-source" rows="3" maxlength="5000"><?= $notebook_escape("\n" . $view_grade['feedback']) ?></textarea>
            <div class="nb-row">
                <button type="submit" class="nb-button nb-primary">저장</button>
                <?php if ($view_next): ?><button type="button" class="nb-button" id="nb-grade-next" data-url="course_notebook_submission.php?submission_id=<?= intval($view_next) ?>">저장하고 다음 학생</button><?php endif; ?>
                <span id="nb-grade-status" class="nb-dim" role="status"><?= $view_grade['released']
                    ? '저장하면 학생이 바로 볼 수 있습니다.'
                    : '제출 현황에서 공개하기 전에는 학생에게 보이지 않습니다.' ?></span>
            </div>
        </form>
    <?php elseif ($view_grade !== null && ($view_grade['score'] !== null || $view_grade['feedback'] !== '')): ?>
        <section class="nb-grade">
            <?php if ($view_grade['score'] !== null): ?><p><strong><?= $notebook_escape($view_grade['score']) ?> / <?= intval($view_grade['max']) ?>점</strong></p><?php endif; ?>
            <?php if ($view_grade['feedback'] !== ''): ?><div class="nb-feedback"><?= $notebook_escape($view_grade['feedback']) ?></div><?php endif; ?>
        </section>
    <?php endif; ?>
    <div id="notebook"></div>
    <noscript>Notebook을 보려면 JavaScript를 켜야 합니다.</noscript>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'title' => (string)$view_notebook['title'],
    'content' => json_decode((string)$view_work['content_json']),
    'files' => $view_files,
    'read_only' => true,
    'grade' => $view_grade
)) ?></script>
<script src="<?= $notebook_asset ?>js/vendor/notebook-editor/notebook-editor.min.js?v=1"></script>
<script src="<?= $notebook_asset ?>js/notebook-runtime.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-markdown.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-view.js?v=8"></script>
<script src="<?= $notebook_asset ?>js/notebook-page.js?v=8"></script>
<script src="<?= $notebook_asset ?>js/notebook-grade.js?v=7"></script>
</body>
</html>
