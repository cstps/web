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
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=6">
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
    <div id="notebook"></div>
    <noscript>Notebook을 보려면 JavaScript를 켜야 합니다.</noscript>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'title' => (string)$view_notebook['title'],
    'content' => json_decode((string)$view_work['content_json']),
    'files' => $view_files,
    'read_only' => true
)) ?></script>
<script src="<?= $notebook_asset ?>js/vendor/notebook-editor/notebook-editor.min.js?v=1"></script>
<script src="<?= $notebook_asset ?>js/notebook-runtime.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-markdown.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-view.js?v=6"></script>
<script src="<?= $notebook_asset ?>js/notebook-page.js?v=6"></script>
</body>
</html>
