<?php
$codap_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$codap_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$codap_place = notebook_problem_place($view_codap, $view_access === 'manager');
$codap_has_side = $view_data['questions'] || trim((string)$view_codap['description']) !== '' || $view_access === 'student';
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $codap_escape($view_codap['title']) ?> - 데이터 시각화</title>
    <link rel="stylesheet" href="<?= $codap_asset ?>css/codap.css?v=3">
    <?php if ($view_data['exam']): ?>
        <link rel="stylesheet" href="<?= $codap_asset ?>css/notebook.css?v=11">
    <?php endif; ?>
</head>
<body class="work-page<?= ($view_data['exam']['left'] ?? 0) > 0 && $view_data['exam']['record'] && !$view_data['exam']['leave']['started'] ? ' exam-waiting' : '' ?>" data-show="graph">
<header class="top">
    <a class="button" href="<?= $codap_escape($codap_place['url']) ?>"><?= $codap_escape($codap_place['back']) ?></a>
    <div class="title">
        <span><?= $codap_escape($codap_place['name']) ?></span>
        <h1><?= $codap_escape($view_codap['title']) ?></h1>
    </div>
    <?php if ($codap_has_side): ?>
        <div class="tabs">
            <button type="button" class="button" data-tab="graph" aria-pressed="true">그래프</button>
            <button type="button" class="button" data-tab="side" aria-pressed="false"><?= $view_data['questions'] ? '질문' : '안내' ?><span id="codap-count"></span></button>
        </div>
    <?php endif; ?>
    <span id="codap-status" role="status">준비하는 중입니다.</span>
    <?php if ($view_can_edit): ?>
        <a class="button" href="course_codap_edit.php?activity_id=<?= intval($activity_id) ?>">편집</a>
    <?php endif; ?>
    <?php if ($view_data['can_submit']): ?>
        <button type="button" class="button primary" id="codap-submit" disabled>제출</button>
    <?php endif; ?>
</header>
<div id="codap-notice" role="alert" hidden></div>
<main class="work-area">
    <div class="stage">
        <iframe id="codap-frame" title="표와 그래프" sandbox="allow-scripts" referrerpolicy="no-referrer"></iframe>
        <div id="codap-cover">표와 그래프를 준비하는 중입니다.</div>
    </div>
    <?php if ($codap_has_side): ?>
        <aside class="side" aria-label="질문과 제출 이력">
            <?php if (trim((string)$view_codap['description']) !== ''): ?>
                <p class="guide"><?= $codap_escape($view_codap['description']) ?></p>
            <?php endif; ?>
            <?php if ($view_data['questions']): ?>
                <h2>질문</h2>
                <div id="codap-questions"></div>
            <?php endif; ?>
            <?php if ($view_access === 'student'): ?>
                <?php if ($view_data['can_save']): ?>
                    <button type="button" class="button" id="codap-reset" disabled>그래프를 처음부터 다시</button>
                <?php endif; ?>
                <details id="codap-history" hidden><summary></summary><ul></ul></details>
            <?php endif; ?>
        </aside>
    <?php endif; ?>
</main>
<noscript>이 활동을 하려면 JavaScript를 켜야 합니다.</noscript>
<script type="application/json" id="codap-data"><?= course_notebook_embed($view_data) ?></script>
<script src="/codap/iframe-phone.js"></script>
<script src="<?= $codap_asset ?>js/codap-bridge.js?v=1"></script>
<script src="<?= $codap_asset ?>js/codap-page.js?v=3"></script>
<?php if ($view_data['exam']): ?>
    <script src="<?= $codap_asset ?>js/notebook-exam.js?v=11"></script>
    <script src="<?= $codap_asset ?>js/codap-exam.js?v=1"></script>
<?php endif; ?>
</body>
</html>
