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
    <title><?= $notebook_escape($view_notebook['title']) ?> - 제출 현황</title>
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=11">
</head>
<body class="nb-page">
<header class="nb-top">
    <a class="nb-button" href="<?= $notebook_escape($notebook_place['url']) ?>"><?= $notebook_escape($notebook_place['back']) ?></a>
    <div class="nb-title">
        <span><?= $notebook_escape($notebook_place['name']) ?> 제출 현황</span>
        <h1><?= $notebook_escape($view_notebook['title']) ?></h1>
    </div>
</header>
<main class="nb-main nb-wide">
    <p>
        <a class="nb-button" href="course_notebook_answers.php?activity_id=<?= intval($activity_id) ?>">답 모아 보기</a>
        <?php if (!notebook_problem_is($view_notebook)): ?>
            <a class="nb-button" href="course_notebook_exam.php?activity_id=<?= intval($activity_id) ?>">평가(수행모드) 관리</a>
        <?php endif; ?>
    </p>
    <?php if (course_notebook_can_edit($view_notebook)): ?>
        <form id="nb-setting" class="nb-row">
            <label for="nb-max">만점</label>
            <input type="text" id="nb-max" class="nb-number" inputmode="numeric" maxlength="4" autocomplete="off">
            <button type="submit" class="nb-button">만점 저장</button>
            <button type="button" class="nb-button" id="nb-release"></button>
            <span id="nb-release-state" class="nb-dim"></span>
            <span id="nb-setting-status" class="nb-dim" role="status"></span>
        </form>
    <?php endif; ?>
    <p id="nb-class-summary" class="nb-guide"></p>
    <p id="nb-class-status" class="nb-guide" role="status"></p>
    <div class="nb-text nb-scroll">
        <table class="nb-class">
            <thead><tr><th>번호</th><th>학생</th><th>마지막 저장</th><th>실행한 셀</th><th>오류</th><th>제출</th><th>점수</th><th>보기</th></tr></thead>
            <tbody id="nb-class-rows"></tbody>
        </table>
    </div>
    <p class="nb-dim">15초마다 자동으로 새로고침합니다. 실행한 셀과 오류는 학생 화면이 보낸 참고 값입니다. 점수와 의견은 ‘제출본’을 열어 남깁니다.</p>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'activity_id' => intval($activity_id),
    'students' => $view_students,
    'grading' => $view_grading,
    'token' => course_notebook_token()
)) ?></script>
<script src="<?= $notebook_asset ?>js/notebook-class.js?v=7"></script>
</body>
</html>
