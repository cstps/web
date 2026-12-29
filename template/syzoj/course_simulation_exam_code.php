<?php
$notebook_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$code_blocks = array();
if ($view_code['submission'] !== null) {
    $code_blocks[] = array($view_code['submission']['submission_no'] . '회차 제출', $view_code['submission']);
}
if ($view_code['draft'] !== null && ($view_code['submission']['source_code'] ?? null) !== $view_code['draft']['source_code']) {
    $code_blocks[] = array('마지막으로 저장된 코드 (제출하지 않음)', $view_code['draft']);
}
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $notebook_escape($user_id) ?> - 평가 코드</title>
    <link rel="stylesheet" href="template/<?= rawurlencode($OJ_TEMPLATE) ?>/css/notebook.css?v=11">
</head>
<body class="nb-page">
<header class="nb-top">
    <div class="nb-title">
        <span><?= $notebook_escape($view_notebook['title']) ?> 평가</span>
        <h1><?= $notebook_escape($user_id) ?></h1>
    </div>
</header>
<main class="nb-main nb-wide">
    <?php if (!$code_blocks): ?><p>이번 평가에서 저장하거나 제출한 코드가 없습니다.</p><?php endif; ?>
    <?php foreach ($code_blocks as list($label, $block)): ?>
        <h2><?= $notebook_escape($label) ?></h2>
        <p class="nb-dim"><?= $notebook_escape($block['at']) ?></p>
        <pre class="nb-code" style="padding:12px;overflow:auto"><code><?= $notebook_escape($block['source_code']) ?></code></pre>
    <?php endforeach; ?>
</main>
</body>
</html>
