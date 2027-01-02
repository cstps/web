<?php
$notebook_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$notebook_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$notebook_exam = $view_state['exam'];
$notebook_visible = intval($view_notebook['lesson_visible']) === 1 && intval($view_notebook['activity_visible']) === 1;
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $notebook_escape($view_notebook['title']) ?> - 평가 관리</title>
    <link rel="stylesheet" href="<?= $notebook_asset ?>css/notebook.css?v=11">
</head>
<body class="nb-page">
<header class="nb-top">
    <a class="nb-button" href="course_<?= $notebook_escape($view_notebook['activity_type']) ?>_submissions.php?activity_id=<?= intval($activity_id) ?>">제출 현황</a>
    <div class="nb-title">
        <span><?= $notebook_escape($view_notebook['course_name']) ?>, <?= intval($view_notebook['lesson_no']) ?>차시 평가 관리</span>
        <h1><?= $notebook_escape($view_notebook['title']) ?></h1>
    </div>
</header>
<main class="nb-main nb-wide">
    <?php if (!$notebook_visible): ?>
        <p class="nb-guide nb-warning">이 차시나 활동은 비공개입니다. 시작해도 학생에게 보이지 않으니 수업 화면에서 먼저 공개해 주세요.</p>
    <?php endif; ?>
    <?php if (course_notebook_can_edit($view_notebook)): ?>
        <form id="nb-exam-form" class="nb-exam-form">
            <strong id="nb-exam-state"></strong>
            <label class="nb-check"><input type="checkbox" id="nb-only-open"<?= $notebook_exam['only_open'] ? ' checked' : '' ?>>
                <span>평가 중에만 열기. 끝나면 자동으로 제출되고 닫힙니다. <?= $view_is_simulation ? '아래의 ‘학생에게 다시 열기’를 누르면 다시 볼 수 있습니다.'
                    : ($view_is_codap ? '아래의 ‘학생에게 다시 열기’를 누르거나 제출 현황에서 점수를 공개하면 다시 볼 수 있습니다.' : '점수를 공개하면 학생이 다시 볼 수 있습니다.') ?></span></label>
            <label class="nb-check"><input type="checkbox" id="nb-lock-others"<?= $notebook_exam['lock_others'] ? ' checked' : '' ?>>
                <span>평가 중에는 이 활동만 열 수 있게 하기. 다른 차시, 다른 수업, 과제, 일반 문제, 그림 문제가 모두 막힙니다.</span></label>
            <label class="nb-check"><input type="checkbox" id="nb-record"<?= $notebook_exam['record_leave'] ? ' checked' : '' ?>>
                <span>화면 이탈을 학생에게 알리고 기록하기. 다른 탭에서 학습 자료를 여는 것도 기록됩니다.</span></label>
            <p class="nb-dim"><?= $view_is_codap ? '평가 중에는 답 칸의 복사와 붙여넣기가 막힙니다. 그래프 칸 안은 막지 못하므로 화면 이탈 기록을 함께 확인해 주세요.' : '평가 중에는 복사와 붙여넣기가 항상 막힙니다.' ?>
                <?= $view_is_simulation ? '전에 쓴 코드는 평가 중에 보이지 않고, 평가가 끝나면 다시 보입니다. 시간이 끝나면 그때까지 쓴 코드가 자동으로 제출됩니다.'
                    : ($view_is_codap ? '전에 만든 그래프와 답은 평가 중에 보이지 않고, 평가가 끝나면 다시 보입니다. 시간이 끝나면 그때까지 한 것이 자동으로 제출됩니다.' : '이전에 저장한 작업은 지워지지 않고 이어집니다.') ?></p>
            <div class="nb-row">
                <label for="nb-minutes">지금부터</label>
                <input type="text" id="nb-minutes" class="nb-number" inputmode="numeric" maxlength="3" autocomplete="off" value="<?= intval($notebook_exam['minutes']) ?>">
                <span>분</span>
                <button type="submit" class="nb-button nb-primary" id="nb-exam-start">평가 시작</button>
                <?php if ($view_is_separate): ?>
                    <button type="button" class="nb-button" id="nb-exam-resume" hidden>이어서 다시 하기</button>
                <?php endif; ?>
                <button type="button" class="nb-button" id="nb-exam-end" hidden>평가 끝내기</button>
                <?php if ($view_is_separate): ?>
                    <button type="button" class="nb-button" id="nb-exam-gate" hidden></button>
                <?php endif; ?>
                <span id="nb-exam-status" class="nb-dim" role="status"></span>
            </div>
        </form>
    <?php endif; ?>
    <p id="nb-exam-summary" class="nb-guide"></p>
    <p id="nb-exam-refresh" class="nb-guide" role="status"></p>
    <div class="nb-text nb-scroll">
        <table class="nb-class">
            <thead><tr><th>번호</th><th>학생</th><th>시작</th><th>제출</th><th>화면 이탈</th><th><?= $view_is_separate ? '점수' : '객관식' ?></th><th>보기</th></tr></thead>
            <tbody id="nb-exam-rows"></tbody>
        </table>
    </div>
    <p class="nb-dim">10초마다 자동으로 새로고침합니다. 화면 이탈은 이 화면이 가려지거나, 다른 창을 3초 넘게 쓰거나, 아이패드에서 화면을 나눈 기록입니다.
        어느 사이트를 열었는지는 알 수 없고, 알림이나 화면 꺼짐도 포함됩니다. 다른 기기를 쓴 것과 아이패드에서 다른 앱을 화면 위에 띄운 것은 기록되지 않습니다.
        부정행위인지는 상황을 확인한 뒤 판단해 주세요.</p>
    <section id="nb-choice-box" hidden>
        <h2>객관식 문항</h2>
        <div class="nb-text nb-scroll"><table class="nb-class" id="nb-choice-table"></table></div>
        <?php if (course_notebook_can_edit($view_notebook)): ?>
            <form id="nb-key-form">
                <p><label for="nb-key">정답과 배점. 한 줄에 문항 번호, 정답, 배점을 띄어 씁니다. 정답이 여럿이면 2,4처럼 쓰고, 모두 맞은 것으로 할 때는 ‘모두’라고 씁니다.</label></p>
                <textarea id="nb-key" class="nb-answer-key" spellcheck="false" placeholder="1 3 3"><?= $notebook_escape("\n" . $notebook_exam['key']) ?></textarea>
                <div class="nb-row">
                    <button type="submit" class="nb-button nb-primary">정답 저장</button>
                    <span id="nb-key-status" class="nb-dim" role="status">학생에게는 보이지 않습니다.</span>
                </div>
            </form>
        <?php endif; ?>
    </section>
</main>
<script type="application/json" id="notebook-data"><?= course_notebook_embed(array(
    'activity_id' => intval($activity_id),
    'token' => course_notebook_token(),
    'type' => $view_notebook['activity_type'],
    'state' => $view_state
)) ?></script>
<script src="<?= $notebook_asset ?>js/notebook-exam-admin.js?v=11"></script>
</body>
</html>
