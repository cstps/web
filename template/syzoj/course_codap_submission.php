<?php
$codap_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$codap_asset = 'template/' . rawurlencode($OJ_TEMPLATE) . '/';
$codap_back = $view_is_manager
    ? array('course_codap_submissions.php?activity_id=' . $activity_id, '제출 현황')
    : array('course_codap_view.php?activity_id=' . $activity_id, '활동으로');
?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $codap_escape($view_codap['title']) ?> - <?= $submission_id > 0 ? '제출본' : '현재 작업' ?></title>
    <link rel="stylesheet" href="<?= $codap_asset ?>css/codap.css?v=2">
</head>
<body class="work-page" data-show="graph">
<header class="top">
    <a class="button" href="<?= $codap_escape($codap_back[0]) ?>"><?= $codap_back[1] ?></a>
    <div class="title">
        <span><?= $codap_escape($view_codap['title']) ?></span>
        <h1><?= $codap_escape($view_name !== '' ? $view_name . ' (' . $view_work['user_id'] . ')' : $view_work['user_id']) ?>,
            <?= $submission_id > 0 ? intval($view_work['submission_no']) . '번째 제출' : '작업 중인 내용' ?></h1>
    </div>
    <div class="tabs">
        <button type="button" class="button" data-tab="graph" aria-pressed="true">그래프</button>
        <button type="button" class="button" data-tab="side" aria-pressed="false">답<?= $view_can_grade ? '과 채점' : '' ?></button>
    </div>
    <span id="codap-status" role="status">준비하는 중입니다.</span>
    <?php if ($view_previous !== null): ?>
        <a class="button" href="course_codap_submission.php?submission_id=<?= intval($view_previous) ?>">앞 학생</a>
    <?php endif; ?>
    <?php if ($view_next !== null): ?>
        <a class="button" href="course_codap_submission.php?submission_id=<?= intval($view_next) ?>">다음 학생</a>
    <?php endif; ?>
</header>
<main class="work-area">
    <div class="stage">
        <?php if ($view_data['document'] !== null): ?>
            <iframe id="codap-frame" title="표와 그래프" sandbox="allow-scripts" referrerpolicy="no-referrer"></iframe>
            <div id="codap-cover">표와 그래프를 준비하는 중입니다.</div>
        <?php else: ?>
            <p class="main dim">아직 저장된 그래프가 없습니다.</p>
        <?php endif; ?>
    </div>
    <aside class="side" aria-label="답과 채점">
        <p class="dim"><?= $submission_id > 0 ? '제출' : '마지막 저장' ?> <?= $codap_escape($view_work['saved_at']) ?></p>
        <?php foreach ($view_answers as $codap_no => $codap_item): ?>
            <p class="asked"><?= $codap_no + 1 ?>. <?= $codap_escape($codap_item['question']) ?></p>
            <p class="answer<?= trim($codap_item['answer']) === '' ? ' dim' : '' ?>"><?=
                trim($codap_item['answer']) === '' ? '답을 쓰지 않았습니다.' : $codap_escape($codap_item['answer']) ?></p>
        <?php endforeach; ?>

        <?php if ($view_can_grade): ?>
            <h2>점수와 의견</h2>
            <form id="codap-grade">
                <div class="field">
                    <label for="codap-score">점수 (만점 <?= intval($view_codap['max_score']) ?>점)</label>
                    <input type="text" id="codap-score" name="score" class="number" inputmode="decimal" maxlength="6" autocomplete="off"
                           value="<?= $codap_escape($view_grade['score'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="codap-feedback">의견</label>
                    <textarea id="codap-feedback" name="feedback" rows="5" maxlength="5000"><?= $codap_escape($view_grade['feedback'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="button primary">저장</button>
                <p id="codap-grade-status" class="dim" role="status"></p>
            </form>
        <?php elseif ($view_grade !== null && ($view_grade['score'] !== null || $view_grade['feedback'] !== '')): ?>
            <h2>점수와 의견</h2>
            <p class="feedback"><?= $view_grade['score'] !== null
                ? $codap_escape($view_grade['score']) . '점 / ' . intval($view_codap['max_score']) . '점' . ($view_grade['feedback'] !== '' ? "\n" : '')
                : '' ?><?= $codap_escape($view_grade['feedback']) ?></p>
        <?php endif; ?>

        <?php if ($view_versions && ($submission_id === 0 || count($view_versions) > 1)): ?>
            <details open>
                <summary>제출 이력</summary>
                <ul>
                    <?php foreach ($view_versions as $codap_item): ?>
                        <li><?php if ($codap_item['id'] === $submission_id): ?>
                            <strong><?= $codap_item['no'] ?>번째 (지금 보는 것)</strong>
                        <?php else: ?>
                            <a href="course_codap_submission.php?submission_id=<?= $codap_item['id'] ?>"><?= $codap_item['no'] ?>번째,
                                <?= $codap_escape(substr($codap_item['at'], 5, 11)) ?></a>
                        <?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    </aside>
</main>
<script type="application/json" id="codap-data"><?= course_notebook_embed($view_data) ?></script>
<script src="/codap/iframe-phone.js"></script>
<script src="<?= $codap_asset ?>js/codap-bridge.js?v=1"></script>
<script src="<?= $codap_asset ?>js/codap-page.js?v=3"></script>
<script src="<?= $codap_asset ?>js/codap-grade.js?v=1"></script>
</body>
</html>
