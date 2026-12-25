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
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=5">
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
</header>
<main class="nb-main">
    <?php if (trim((string)$view_notebook['description']) !== ''): ?>
        <p class="nb-guide"><?= nl2br($notebook_escape($view_notebook['description'])) ?></p>
    <?php endif; ?>
    <p class="nb-guide nb-warning">지금은 고친 내용이 저장되지 않습니다. 화면을 닫기 전에 필요한 내용은 ‘ipynb로 내려받기’로 보관해 주세요.</p>
    <p><button type="button" class="nb-button" id="nb-export">ipynb로 내려받기</button></p>
    <div id="notebook"></div>
    <noscript>Notebook을 사용하려면 JavaScript를 켜야 합니다.</noscript>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'title' => (string)$view_notebook['title'],
    'content' => json_decode((string)$view_notebook['content_json']),
    'files' => $view_files
)) ?></script>
<script src="<?= $notebook_asset ?>js/vendor/notebook-editor/notebook-editor.min.js?v=1"></script>
<script src="<?= $notebook_asset ?>js/notebook-runtime.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-markdown.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-view.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-page.js?v=5"></script>
</body>
</html>
