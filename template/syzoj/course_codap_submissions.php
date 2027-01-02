<?php
$codap_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$codap_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$codap_place = notebook_problem_place($view_codap, true);
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $codap_escape($view_codap['title']) ?> - 제출 현황</title>
    <link rel="stylesheet" href="<?= $codap_asset ?>css/codap.css?v=1">
</head>
<body>
<header class="top">
    <a class="button" href="<?= $codap_escape($codap_place['url']) ?>"><?= $codap_escape($codap_place['back']) ?></a>
    <div class="title">
        <span><?= $codap_escape($codap_place['name']) ?> 제출 현황</span>
        <h1><?= $codap_escape($view_codap['title']) ?></h1>
    </div>
    <button type="button" class="button primary" id="codap-show-works">그래프와 답 모아 보기</button>
    <?php if (!notebook_problem_is($view_codap)): ?>
        <a class="button" href="course_notebook_exam.php?activity_id=<?= $activity_id ?>">평가(수행모드) 관리</a>
    <?php endif; ?>
    <?php if ($view_can_edit): ?>
        <a class="button" href="course_codap_edit.php?activity_id=<?= $activity_id ?>">편집</a>
    <?php endif; ?>
</header>
<main class="main wide">
    <?php if ($view_can_edit): ?>
        <form id="codap-setting" class="row">
            <label for="codap-max">만점</label>
            <input type="text" id="codap-max" class="number" inputmode="numeric" maxlength="4" autocomplete="off">
            <button type="submit" class="button">만점 저장</button>
            <button type="button" class="button" id="codap-release"></button>
            <span id="codap-release-state" class="dim"></span>
            <span id="codap-status" role="status"></span>
        </form>
    <?php endif; ?>
    <p id="codap-summary"></p>
    <div class="scroll">
        <table>
            <thead><tr><th>번호</th><th>학생</th><th>마지막 저장</th><th>그래프</th><th>답</th><th>제출</th><th>점수</th><th>보기</th></tr></thead>
            <tbody id="codap-rows"></tbody>
        </table>
    </div>
    <p class="dim">15초마다 자동으로 새로고침합니다. <span id="codap-fresh"></span></p>
    <div id="codap-works"></div>
</main>
<script type="application/json" id="codap-data"><?= course_notebook_embed($view_data) ?></script>
<script src="<?= $codap_asset ?>js/codap-bridge.js?v=1"></script>
<script src="<?= $codap_asset ?>js/codap-class.js?v=1"></script>
</body>
</html>
