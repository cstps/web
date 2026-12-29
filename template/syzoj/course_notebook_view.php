<?php
$notebook_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$notebook_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$notebook_course_url = ($view_access === 'manager' ? 'course_view.php' : 'my_course_view.php') .
    '?course_id=' . intval($view_notebook['course_id']);
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $notebook_escape($view_notebook['title']) ?> - Notebook</title>
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=11">
</head>
<body class="nb-page">
<header class="nb-top">
    <a class="nb-button" href="<?= $notebook_escape($notebook_course_url) ?>">수업으로</a>
    <div class="nb-title">
        <span><?= $notebook_escape($view_notebook['course_name']) ?>, <?= intval($view_notebook['lesson_no']) ?>차시</span>
        <h1><?= $notebook_escape($view_notebook['title']) ?></h1>
    </div>
    <?php if ($view_can_edit): ?>
        <a class="nb-button" href="course_notebook_edit.php?activity_id=<?= intval($activity_id) ?>">편집</a>
    <?php endif; ?>
    <?php if ($view_work !== null && $view_work['can_submit']): ?>
        <button type="button" class="nb-button nb-primary" id="nb-submit-work">제출</button>
    <?php endif; ?>
</header>
<main class="nb-main">
    <?php if (trim((string)$view_notebook['description']) !== ''): ?>
        <p class="nb-guide"><?= nl2br($notebook_escape($view_notebook['description'])) ?></p>
    <?php endif; ?>
    <?php if ($view_work === null): ?>
        <p class="nb-guide nb-warning">교사 미리보기입니다. 여기서 고친 내용은 저장되지 않습니다.</p>
    <?php elseif (!$view_work['can_save']): ?>
        <p class="nb-guide nb-warning"><?= $view_exam_over
            ? '끝난 평가입니다. 고친 내용은 저장되지 않습니다. 아래 제출 이력에서 내 답과 점수를 볼 수 있습니다.'
            : '종료된 수업입니다. 실행은 할 수 있지만 고친 내용은 저장되지 않습니다.' ?></p>
    <?php else: ?>
        <p class="nb-guide" id="nb-work-status" role="status">고친 내용은 자동으로 저장됩니다.</p>
    <?php endif; ?>
    <div id="nb-work-notice"></div>
    <?php if ($view_work !== null): ?>
        <details class="nb-files" id="nb-history" hidden>
            <summary></summary>
            <ul></ul>
        </details>
    <?php endif; ?>
    <p>
        <?php if ($view_work === null): // 학생에게는 보이지 않는다. ?>
            <button type="button" class="nb-button" id="nb-export">ipynb로 내려받기</button>
        <?php endif; ?>
        <?php if ($view_work !== null && $view_work['can_save']): ?>
            <button type="button" class="nb-button" id="nb-reset">처음 내용으로 되돌리기</button>
        <?php endif; ?>
    </p>
    <div id="notebook"></div>
    <noscript>Notebook을 사용하려면 JavaScript를 켜야 합니다.</noscript>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'title' => (string)$view_notebook['title'],
    'content' => json_decode($view_content),
    'files' => $view_files,
    'simple' => $view_simple,
    'work' => $view_work
)) ?></script>
<script src="<?= $notebook_asset ?>js/vendor/notebook-editor/notebook-editor.min.js?v=1"></script>
<script src="<?= $notebook_asset ?>js/notebook-runtime.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-markdown.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-view.js?v=9"></script>
<script src="<?= $notebook_asset ?>js/notebook-answer.js?v=7"></script>
<script src="<?= $notebook_asset ?>js/notebook-work.js?v=8"></script>
<script src="<?= $notebook_asset ?>js/notebook-exam.js?v=10"></script>
<script src="<?= $notebook_asset ?>js/notebook-page.js?v=9"></script>
</body>
</html>
