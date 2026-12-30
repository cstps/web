<?php
$notebook_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$notebook_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$notebook_place = notebook_problem_place($view_notebook, true);
$notebook_visible = intval($view_notebook['activity_visible']) === 1;
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $notebook_escape($view_notebook['title']) ?> - Notebook 편집</title>
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=11">
</head>
<body class="nb-page">
<header class="nb-top">
    <a class="nb-button" href="<?= $notebook_escape($notebook_place['url']) ?>"><?= $notebook_escape($notebook_place['back']) ?></a>
    <div class="nb-title">
        <span><?= $notebook_escape($notebook_place['name']) ?></span>
        <h1>Notebook 편집</h1>
    </div>
    <a class="nb-button" href="course_notebook_submissions.php?activity_id=<?= intval($activity_id) ?>">제출 현황</a>
    <a class="nb-button" href="course_notebook_view.php?activity_id=<?= intval($activity_id) ?>" target="_blank" rel="noopener">학생 화면 보기</a>
    <button type="button" class="nb-button nb-primary" id="nb-save">저장</button>
</header>
<main class="nb-main">
    <p id="nb-save-status" class="nb-guide" role="status"><?= $notebook_visible
        ? '학생에게 공개된 활동입니다. 저장하면 바로 반영됩니다.'
        : (notebook_problem_is($view_notebook)
            ? '비공개 문제입니다. 저장한 뒤 ‘문제 관리’에서 공개해 주세요.'
            : '비공개 활동입니다. 저장한 뒤 수업 화면에서 공개해 주세요.') ?></p>
    <details class="nb-files nb-settings">
        <summary>활동 정보</summary>
        <label for="nb-name">활동 제목</label>
        <input type="text" id="nb-name" maxlength="255" value="<?= $notebook_escape($view_notebook['title']) ?>">
        <label for="nb-description">활동 설명 (선택)</label>
        <textarea id="nb-description" rows="3"><?= $notebook_escape($view_notebook['description']) ?></textarea>
        <label class="nb-check"><input type="checkbox" id="nb-submit" <?= intval($view_notebook['allow_submit']) === 1 ? 'checked' : '' ?>> 학생 제출 받기</label>
    </details>
    <details class="nb-files nb-settings" open>
        <summary>수업 자료</summary>
        <ul id="nb-data"></ul>
        <input type="file" id="nb-data-file" accept=".csv,.tsv,.txt,.json,.xlsx,.xls" hidden>
        <button type="button" class="nb-button" id="nb-data-add">자료 등록</button>
        <p class="nb-dim">등록하면 바로 저장되며, 학생은 코드에서 파일 이름으로 읽습니다. CSV는 UTF-8과 CP949를 모두 쓸 수 있습니다. 파일마다 20MB, 모두 합쳐 10개와 50MB까지입니다.</p>
        <label class="nb-check"><input type="checkbox" id="nb-keep" <?= $view_keeps ? 'checked' : '' ?>> 학생 파일 보관</label>
        <p class="nb-dim">켜면 학생이 받은 자료와 코드로 만든 파일을 5개, 20MB까지 보관하고, 이 기능을 켠 같은 수업의 다른 Notebook에서도 이어서 씁니다. 바꾸면 바로 저장됩니다.</p>
    </details>
    <p>
        <input type="file" id="nb-import-file" accept=".ipynb,application/json" hidden>
        <button type="button" class="nb-button" id="nb-import">ipynb 가져오기</button>
        <button type="button" class="nb-button" id="nb-export">ipynb로 내려받기</button>
    </p>
    <div id="notebook"></div>
    <noscript>Notebook을 사용하려면 JavaScript를 켜야 합니다.</noscript>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'title' => (string)$view_notebook['title'],
    'content' => json_decode((string)$view_notebook['content_json']),
    'files' => $view_files,
    'edit' => array(
        'activity_id' => intval($activity_id),
        'revision' => (string)$view_notebook['revision'],
        'token' => $view_token
    )
)) ?></script>
<script src="<?= $notebook_asset ?>js/vendor/notebook-editor/notebook-editor.min.js?v=1"></script>
<script src="<?= $notebook_asset ?>js/notebook-runtime.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-markdown.js?v=5"></script>
<script src="<?= $notebook_asset ?>js/notebook-view.js?v=9"></script>
<script src="<?= $notebook_asset ?>js/notebook-page.js?v=9"></script>
</body>
</html>
