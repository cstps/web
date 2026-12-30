<?php
$notebook_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$notebook_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$notebook_place = notebook_problem_place($view_notebook, true);
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $notebook_escape($view_notebook['title']) ?> - 답 모아 보기</title>
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=11">
</head>
<body class="nb-page">
<header class="nb-top">
    <a class="nb-button" href="course_notebook_submissions.php?activity_id=<?= intval($activity_id) ?>">제출 현황</a>
    <div class="nb-title">
        <span><?= $notebook_escape($notebook_place['name']) ?> 답 모아 보기</span>
        <h1><?= $notebook_escape($view_notebook['title']) ?></h1>
    </div>
</header>
<main class="nb-main">
    <div id="nb-answers-tools">
        <div id="nb-tabs" class="nb-row" role="group" aria-label="답 칸 선택"></div>
        <div id="nb-question" class="nb-text nb-question"></div>
        <div class="nb-row">
            <label class="nb-check"><input type="checkbox" id="nb-hide-names"> 이름 숨기기</label>
            <label class="nb-check"><input type="checkbox" id="nb-only-answered"> 답한 학생만</label>
        </div>
    </div>
    <p id="nb-answers-summary" class="nb-guide"></p>
    <ul id="nb-answers" class="nb-answers"></ul>
    <p class="nb-dim">마지막 제출본의 답입니다. 제출하지 않은 학생은 작업 중인 내용을 보여 줍니다. 새로 낸 답을 보려면 화면을 새로고침하세요.</p>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'questions' => $view_questions,
    'students' => $view_students
)) ?></script>
<script src="<?= $notebook_asset ?>js/notebook-markdown.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-answer.js?v=7"></script>
<script src="<?= $notebook_asset ?>js/notebook-answers.js?v=7"></script>
</body>
</html>
