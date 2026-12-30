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
    <title><?= $codap_escape($view_codap['title']) ?> - 데이터 시각화 편집</title>
    <link rel="stylesheet" href="<?= $codap_asset ?>css/codap.css?v=1">
</head>
<body>
<header class="top">
    <a class="button" href="<?= $codap_escape($codap_place['url']) ?>"><?= $codap_escape($codap_place['back']) ?></a>
    <div class="title">
        <span><?= $codap_escape($codap_place['name']) ?></span>
        <h1>데이터 시각화 편집</h1>
    </div>
    <a class="button" href="course_codap_submissions.php?activity_id=<?= intval($activity_id) ?>">제출 현황</a>
    <a class="button" href="course_codap_view.php?activity_id=<?= intval($activity_id) ?>" target="_blank" rel="noopener">학생 화면 미리보기</a>
</header>
<main class="main">
    <section>
        <h2>자료</h2>
        <p class="dim">활동을 열면 CSV가 표와 그래프로 바로 나옵니다. 3개까지, 파일마다 5MB, 20,000행, 60열까지 쓸 수 있습니다.
            첫 줄은 열 이름이어야 합니다. 등록과 삭제는 바로 저장됩니다.</p>
        <ul id="codap-files"></ul>
        <p id="codap-file-none" class="dim">등록한 자료가 없습니다. 학생은 빈 화면에서 직접 표를 만들게 됩니다.</p>
        <p><label for="codap-file">CSV 등록</label> <input type="file" id="codap-file" accept=".csv,text/csv"></p>
        <p id="codap-file-status" class="dim" role="status"></p>
    </section>
    <form id="codap-edit">
        <h2>활동</h2>
        <div class="field">
            <label for="codap-title">제목</label>
            <input type="text" id="codap-title" name="title" maxlength="85" required value="<?= $codap_escape($view_codap['title']) ?>">
        </div>
        <div class="field">
            <label for="codap-description">안내</label>
            <textarea id="codap-description" name="description" rows="4" maxlength="5000"><?= $codap_escape($view_codap['description']) ?></textarea>
        </div>
        <h2>질문</h2>
        <p class="dim">학생이 그래프 옆에 답을 씁니다. 지운 질문의 답은 학생 화면에서도 사라지지만, 이미 제출한 것에는 남습니다.</p>
        <div id="codap-questions"></div>
        <p id="codap-none" class="dim">질문이 없습니다. 그래프만 제출합니다.</p>
        <p><button type="button" class="button" id="codap-add">질문 추가</button></p>
        <p><label><input type="checkbox" name="allow_submit"<?= intval($view_codap['allow_submit']) === 1 ? ' checked' : '' ?>> 학생의 제출을 받습니다</label></p>
        <div class="savebar">
            <button type="submit" class="button primary" id="codap-save">저장</button>
            <span id="codap-status" role="status"></span>
        </div>
    </form>
</main>
<script type="application/json" id="codap-data"><?= course_notebook_embed(array(
    'activity_id' => $activity_id, 'token' => course_notebook_token(), 'revision' => $view_codap['revision'],
    'questions' => course_codap_questions($view_codap), 'files' => $view_files
)) ?></script>
<script src="<?= $codap_asset ?>js/codap-bridge.js?v=1"></script>
<script src="<?= $codap_asset ?>js/codap-edit.js?v=1"></script>
</body>
</html>
