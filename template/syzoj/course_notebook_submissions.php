<?php
$notebook_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$notebook_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $notebook_escape($view_notebook['title']) ?> - 제출 현황</title>
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=6">
</head>
<body class="nb-page">
<header class="nb-top">
    <a class="nb-button" href="course_view.php?course_id=<?= intval($view_notebook['course_id']) ?>">수업으로</a>
    <div class="nb-title">
        <span><?= $notebook_escape($view_notebook['course_name']) ?>, <?= intval($view_notebook['lesson_no']) ?>차시 제출 현황</span>
        <h1><?= $notebook_escape($view_notebook['title']) ?></h1>
    </div>
</header>
<main class="nb-main">
    <p id="nb-class-summary" class="nb-guide"></p>
    <p id="nb-class-status" class="nb-guide" role="status"></p>
    <div class="nb-text nb-scroll">
        <table class="nb-class">
            <thead><tr><th>번호</th><th>학생</th><th>마지막 저장</th><th>실행한 셀</th><th>오류</th><th>제출</th><th>보기</th></tr></thead>
            <tbody id="nb-class-rows"></tbody>
        </table>
    </div>
    <p class="nb-dim">15초마다 자동으로 새로고침합니다. 실행한 셀과 오류는 학생 화면이 보낸 참고 값입니다.</p>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'activity_id' => intval($activity_id),
    'students' => $view_students
)) ?></script>
<script src="<?= $notebook_asset ?>js/notebook-class.js?v=6"></script>
</body>
</html>
