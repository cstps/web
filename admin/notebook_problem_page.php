<?php

/**
 * 데이터·AI 문제 관리 화면. admin/notebook_problem_manage.php가 불러온다.
 */

if (!isset($view_token)) {
    http_response_code(404);
    exit;
}

$problem_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$problem_type = notebook_problem_type($view_field);
$problem_name = NOTEBOOK_PROBLEM_FIELDS[$view_field];
// admin-csrf-fields가 있으면 관리자 화면의 스크립트가 폼마다 csrf.php를 따로 부르지 않는다.
$problem_token = '<span class="admin-csrf-fields" hidden><input type="hidden" name="token" value="' .
    $problem_escape($view_token) . '"></span>';
$problem_hidden = $problem_token .
    ($activity_id > 0 ? '<input type="hidden" name="activity_id" value="' . $activity_id . '">' : '');
// 회원 공개와 교사 공유 스위치. 글자는 problem-switch.js와 같아야 한다.
$problem_switch = static function ($id, $title, $name, $on, $from) use ($problem_escape, $problem_token) {
    $words = $name === 'visible' ? array('비공개', '공개') : array('공유 안 함', '공유');
    ?>
    <form method="post" action="notebook_problem_manage.php" class="problem-switch" data-problem-switch>
        <?= $problem_token ?>
        <input type="hidden" name="action" value="switch">
        <input type="hidden" name="activity_id" value="<?= intval($id) ?>">
        <input type="hidden" name="name" value="<?= $name ?>">
        <input type="hidden" name="value" value="<?= $on ? 0 : 1 ?>">
        <input type="hidden" name="from" value="<?= $from ?>">
        <button type="submit" class="course-visibility-switch<?= $name === 'shared' ? ' is-share' : '' ?>" role="switch" aria-checked="<?= $on ? 'true' : 'false' ?>"
                aria-label="<?= $problem_escape($title) ?> <?= $name === 'visible' ? '회원 공개' : '교사 공유' ?>"><?= $words[$on ? 1 : 0] ?></button>
        <span class="problem-switch-error" role="alert" hidden></span>
    </form>
    <?php
};
?>
<link rel="stylesheet" href="/template/syzoj/css/course-visibility.css?v=1">
<style>
    .problem-manage h2 { margin: 0 0 14px; color: #1e293b; font-size: 17px; font-weight: 700; }
    .problem-manage .admin-form-input { max-width: 720px; }
    .problem-manage .admin-form-input { height: 40px; padding: 0 11px; }
    .problem-manage .admin-form-field { margin-bottom: 16px; }
    .problem-manage .problem-dim { margin: 8px 0; }
    .problem-manage .admin-form-field + h2, .problem-fields + h2 { margin-top: 10px; }
    .problem-manage .admin-table .admin-form-input { max-width: none; }
    .problem-manage .admin-card > form:last-child { margin: 0; }
    .problem-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0 18px; max-width: 720px; }
    .problem-message { margin-bottom: 16px; padding: 12px 16px; border: 1px solid #a7f3d0; border-radius: 10px; background: #ecfdf5; color: #065f46; }
    .problem-message.is-error { border-color: #fecaca; background: #fef2f2; color: #991b1b; }
    .problem-badge-share { background: #dbeafe; color: #1e40af; }
    .problem-small.admin-btn { min-height: 0; padding: 5px 9px; font-size: 12px; }
    .problem-remove.admin-btn { color: #b91c1c; }
    .problem-manage .problem-dim { color: #5b6773; }
    /* 제목과 주제가 여러 줄로 나뉘지 않도록 나머지 칸을 좁게 둔다. */
    .problem-list th, .problem-list td { width: 1%; padding: 8px 10px; white-space: nowrap; }
    .problem-list .problem-wide { width: auto; min-width: 200px; white-space: normal; text-align: left; }
    .problem-list .problem-topic { width: 18%; min-width: 110px; white-space: normal; text-align: left; }
    .problem-list .course-visibility-switch { gap: 5px; min-height: 26px; padding: 2px 8px 2px 3px; font-size: 12px; font-weight: 600; }
    .problem-list .course-visibility-switch::before {
        width: 28px;
        height: 16px;
        background: radial-gradient(circle at 8px 8px, #fff 5.5px, transparent 6px), #94a3b8;
    }
    .problem-list .course-visibility-switch[aria-checked="true"]::before {
        background: radial-gradient(circle at 20px 8px, #fff 5.5px, transparent 6px), #16a34a;
    }
    .problem-list .course-visibility-switch.is-share[aria-checked="true"]::before {
        background: radial-gradient(circle at 20px 8px, #fff 5.5px, transparent 6px), #2563eb;
    }
    .problem-list .problem-switch-error { max-width: 12em; white-space: normal; }
    .problem-switch { margin: 0; }
    .problem-switch-error { display: block; margin-top: 4px; color: #b91c1c; font-weight: 600; }
    .problem-switch-error[hidden] { display: none; }
    .course-visibility-switch.is-share[aria-checked="true"] { border-color: #1d4ed8; background: #dbeafe; color: #1e40af; }
    .course-visibility-switch.is-share[aria-checked="true"]::before {
        background: radial-gradient(circle at 32px 12px, #fff 8.5px, transparent 9px), #2563eb;
    }
    .problem-removed { margin-top: 1.5rem; }
    .problem-removed summary { padding: 8px 0; cursor: pointer; color: #475569; }
    .problem-setting { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; margin: 0 0 10px; }
</style>

<div class="admin-page problem-manage">

    <?php problem_tabs_admin('notebook'); ?>

    <?php if ($view_error !== '') { ?><div class="problem-message is-error" role="alert"><?= $problem_escape($view_error) ?></div><?php } ?>
    <?php if ($view_message !== '') { ?>
        <div class="problem-message" role="status"><?= $problem_escape($view_message) ?>
            <?php if ($done === 'lesson') { ?>
                <a href="/course_view.php?course_id=<?= course_notebook_id($_GET['course_id'] ?? null) ?>#lesson-<?= course_notebook_id($_GET['lesson_id'] ?? null) ?>">수업에서 보기</a>
            <?php } ?>
        </div>
    <?php } ?>

<?php if ($view_problem === null) { ?>

    <div class="admin-page-header">
        <div>
            <h1 class="admin-page-title">데이터·AI 문제</h1>
            <div class="admin-page-description">내가 만든 문제와 다른 교사가 공유한 문제가 보입니다. 회원 공개와 교사 공유는 누르면 바로 저장됩니다.</div>
        </div>
        <a class="admin-btn admin-btn-primary" href="#problem-add">+ 문제 추가</a>
    </div>

    <nav class="admin-filter-tabs" style="margin-bottom:14px" aria-label="분야">
        <?php foreach (NOTEBOOK_PROBLEM_FIELDS as $field => $name) { ?>
            <a class="admin-filter-tab<?= $field === $view_field ? ' active' : '' ?>"<?= $field === $view_field ? ' aria-current="page"' : '' ?> href="notebook_problem_manage.php?field=<?= $field ?>"><?= $problem_escape($name) ?></a>
        <?php } ?>
    </nav>

    <div class="admin-card">
        <?php if (!$view_problems) { ?>
            <div class="problem-dim"><?= $problem_escape($problem_name) ?> 문제가 없습니다.</div>
        <?php } else { ?>
            <div class="admin-table-wrap"><table class="admin-table problem-list">
                <thead><tr><th>번호</th><th class="problem-wide">제목</th><th class="problem-topic">주제</th><th>난이도</th><th>채점</th><th>회원 공개</th><th>교사 공유</th><th>제출</th><th>지우기</th></tr></thead>
                <tbody>
                    <?php foreach ($view_problems as $problem) { ?>
                        <tr>
                            <td><?= intval($problem['activity_id']) ?></td>
                            <td class="problem-wide">
                                <a href="notebook_problem_manage.php?activity_id=<?= intval($problem['activity_id']) ?>"><strong><?= $problem_escape($problem['title']) ?></strong></a>
                                <div class="problem-dim"><?= $problem_escape($problem['created_by']) ?></div>
                            </td>
                            <td class="problem-topic"><?= $problem_escape($problem['topic']) ?></td>
                            <td><?= $problem_escape(NOTEBOOK_PROBLEM_LEVELS[$problem['level']] ?? '') ?></td>
                            <td><?= intval($problem['auto_graded']) === 1 ? '자동' : '교사 확인' ?></td>
                            <?php if (intval($problem['can_edit']) === 1) { ?>
                                <td><?php $problem_switch($problem['activity_id'], $problem['title'], 'visible', intval($problem['visible']) === 1, 'list'); ?></td>
                                <td><?php $problem_switch($problem['activity_id'], $problem['title'], 'shared', $problem['sharing'] === 'shared', 'list'); ?></td>
                            <?php } else { ?>
                                <td><span class="admin-badge <?= intval($problem['visible']) === 1 ? 'admin-badge-success' : 'admin-badge-muted' ?>"><?= intval($problem['visible']) === 1 ? '공개' : '비공개' ?></span></td>
                                <td><span class="admin-badge <?= $problem['sharing'] === 'shared' ? 'problem-badge-share' : 'admin-badge-muted' ?>"><?= $problem['sharing'] === 'shared' ? '공유' : '공유 안 함' ?></span></td>
                            <?php } ?>
                            <td><?= intval($problem['solvers']) ?>명</td>
                            <td>
                                <?php if (intval($problem['can_edit']) === 1) { ?>
                                    <form class="problem-switch" method="post" action="notebook_problem_manage.php"
                                          data-problem-remove="<?= $problem_escape($problem['title']) ?>" data-solvers="<?= intval($problem['solvers']) ?>">
                                        <?= $problem_token ?>
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="activity_id" value="<?= intval($problem['activity_id']) ?>">
                                        <button type="submit" class="admin-btn admin-btn-secondary problem-small problem-remove" aria-label="<?= $problem_escape($problem['title']) ?> 지우기">지우기</button>
                                    </form>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table></div>
        <?php } ?>

        <?php if ($view_removed) { ?>
            <details class="problem-removed">
                <summary>지운 문제 <?= count($view_removed) ?>개</summary>
                <p class="problem-dim">되살리면 비공개이고 공유하지 않는 상태가 됩니다. 회원의 제출 기록은 그대로 있습니다.</p>
                <div class="admin-table-wrap"><table class="admin-table">
                    <thead><tr><th>번호</th><th>제목</th><th>되살리기</th></tr></thead>
                    <tbody>
                        <?php foreach ($view_removed as $problem) { ?>
                            <tr>
                                <td><?= intval($problem['activity_id']) ?></td>
                                <td><?= $problem_escape($problem['title']) ?><div class="problem-dim"><?= $problem_escape($problem['created_by']) ?></div></td>
                                <td>
                                    <form class="problem-switch" method="post" action="notebook_problem_manage.php">
                                        <?= $problem_token ?>
                                        <input type="hidden" name="action" value="restore">
                                        <input type="hidden" name="activity_id" value="<?= intval($problem['activity_id']) ?>">
                                        <button type="submit" class="admin-btn admin-btn-secondary problem-small" aria-label="<?= $problem_escape($problem['title']) ?> 되살리기">되살리기</button>
                                    </form>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table></div>
            </details>
        <?php } ?>
    </div>

    <form class="admin-card" id="problem-add" method="post" action="notebook_problem_manage.php">
        <h2><?= $problem_escape($problem_name) ?> 문제 추가</h2>
        <?= $problem_hidden ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="field" value="<?= $view_field ?>">
            <div class="admin-form-field">
                <label class="admin-form-label" for="problem-source">시작할 내용</label>
                <select class="admin-form-input" id="problem-source" name="source">
                    <option value="0"><?= $problem_type === 'codap' ? '빈 시각화 문제' : '빈 Notebook' ?></option>
                    <?php $group = null; foreach ($view_sources as $source) { ?>
                        <?php if ($group !== $source['course_name']) { ?>
                            <?= $group !== null ? '</optgroup>' : '' ?><optgroup label="<?= $problem_escape($source['course_name']) ?>">
                            <?php $group = $source['course_name']; ?>
                        <?php } ?>
                        <option value="<?= intval($source['id']) ?>"<?= ($_POST['source'] ?? '') === (string)$source['id'] ? ' selected' : '' ?>><?= intval($source['lesson_no']) ?>차시 <?= $problem_escape($source['title']) ?></option>
                    <?php } ?>
                    <?= $group !== null ? '</optgroup>' : '' ?>
                </select>
            </div>
        <div class="admin-form-field">
            <label class="admin-form-label" for="problem-title">제목</label>
            <input class="admin-form-input" type="text" id="problem-title" name="title" maxlength="80" value="<?= $problem_escape(is_string($_POST['title'] ?? null) ? $_POST['title'] : '') ?>" placeholder="수업 활동을 고르고 비워 두면 같은 제목을 씁니다">
        </div>
        <button type="submit" class="admin-btn admin-btn-primary">문제 만들기</button>
        <p class="problem-dim">수업 활동을 고르면 내용과 자료 파일을 복사합니다. 수업의 원본과 학생 기록은 바뀌지 않습니다. 만든 문제는 비공개이고 공유하지 않는 상태로 시작합니다.</p>
    </form>

<?php } else { ?>

    <div class="admin-page-header">
        <div>
            <h1 class="admin-page-title"><?= $problem_escape($view_problem['title']) ?></h1>
            <div class="admin-page-description"><?= $problem_escape($problem_name) ?> 문제 <?= $activity_id ?>, 만든 사람 <?= $problem_escape($view_problem['created_by']) ?></div>
        </div>
        <div class="admin-page-header-actions" style="flex-wrap:wrap">
            <a class="admin-btn admin-btn-secondary" href="notebook_problem_manage.php?field=<?= $view_field ?>">문제 목록</a>
            <a class="admin-btn admin-btn-secondary" href="/course_<?= $problem_type ?>_view.php?activity_id=<?= $activity_id ?>" target="_blank" rel="noopener">문제 보기</a>
            <?php if ($view_can_edit) { ?>
                <a class="admin-btn admin-btn-secondary" href="/course_<?= $problem_type ?>_submissions.php?activity_id=<?= $activity_id ?>">제출 현황</a>
                <a class="admin-btn admin-btn-primary" href="/course_<?= $problem_type ?>_edit.php?activity_id=<?= $activity_id ?>">내용 편집</a>
            <?php } ?>
        </div>
    </div>

    <?php if ($view_can_edit) { ?>
        <div class="admin-card">
            <h2>공개와 공유</h2>
            <div class="problem-setting"><?php $problem_switch($activity_id, $view_problem['title'], 'visible', intval($view_problem['activity_visible']) === 1, 'detail'); ?>
                <span>회원 공개: 로그인한 회원이면 누구나 풀 수 있습니다.</span></div>
            <div class="problem-setting"><?php $problem_switch($activity_id, $view_problem['title'], 'shared', $view_info['sharing'] === 'shared', 'detail'); ?>
                <span>교사 공유: 다른 교사가 미리 보고 자기 문제나 수업으로 복사할 수 있습니다. 자기 문제로 복사하면 자동 채점 정답도 함께 옮겨집니다.</span></div>
            <p class="problem-dim">누르면 바로 저장됩니다.</p>
        </div>
        <form class="admin-card" method="post" action="notebook_problem_manage.php">
            <?= $problem_hidden ?>
            <input type="hidden" name="action" value="save">
            <h2>설정</h2>
            <div class="problem-fields">
                <div class="admin-form-field">
                    <label class="admin-form-label" for="problem-field">분야</label>
                    <select class="admin-form-input" id="problem-field" name="field">
                        <?php foreach (NOTEBOOK_PROBLEM_FIELDS as $field => $name) { if (notebook_problem_type($field) !== $problem_type) continue; ?><option value="<?= $field ?>"<?= $view_info['field'] === $field ? ' selected' : '' ?>><?= $problem_escape($name) ?></option><?php } ?>
                    </select>
                </div>
                <div class="admin-form-field">
                    <label class="admin-form-label" for="problem-topic">주제</label>
                    <input class="admin-form-input" type="text" id="problem-topic" name="topic" maxlength="40" value="<?= $problem_escape($view_info['topic']) ?>" placeholder="예: 회귀, 신경망">
                </div>
                <div class="admin-form-field">
                    <label class="admin-form-label" for="problem-level">난이도</label>
                    <select class="admin-form-input" id="problem-level" name="level">
                        <?php foreach (NOTEBOOK_PROBLEM_LEVELS as $level => $name) { ?><option value="<?= $level ?>"<?= intval($view_info['level']) === $level ? ' selected' : '' ?>><?= $problem_escape($name) ?></option><?php } ?>
                    </select>
                </div>
            </div>
            <h2>자동 채점</h2>
            <?php if (!$view_cells) { ?>
                <div class="problem-dim"><?= $problem_type === 'codap' ? '질문이 없습니다. ‘내용 편집’에서 질문을' : '답 칸이 없습니다. ‘내용 편집’에서 답 칸을' ?> 넣으면 여기서 정답을 정할 수 있습니다.</div>
            <?php } else { ?>
                <p class="problem-dim">정답을 비운 칸은 자동으로 채점하지 않으며, ‘제출 현황’에서 점수와 의견을 줄 수 있습니다.
                    정답이 여럿이면 <code>|</code>로 나눕니다. 숫자는 적은 소수 자릿수까지 비교합니다(정답이 0.45이면 0.4506도 맞음).</p>
                <div class="admin-table-wrap"><table class="admin-table">
                    <thead><tr><th>번호</th><th>질문</th><th>정답</th><th>배점</th></tr></thead>
                    <tbody>
                        <?php foreach ($view_cells as $index => $cell) { ?>
                            <?php $item = $view_key[$cell['id']] ?? array('answer' => '', 'points' => 1); ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td style="text-align:left"><?= $problem_escape(notebook_problem_question($cell['question'])) ?><?= $cell['choice'] > 0 ? ' <span class="problem-dim">(객관식 1~' . intval($cell['choice']) . ')</span>' : '' ?></td>
                                <td><input class="admin-form-input" type="text" name="answer[<?= $problem_escape($cell['id']) ?>]" maxlength="200" autocomplete="off" aria-label="<?= $index + 1 ?>번 정답" value="<?= $problem_escape($item['answer']) ?>"></td>
                                <td style="max-width:6em;"><input class="admin-form-input" type="text" name="points[<?= $problem_escape($cell['id']) ?>]" inputmode="numeric" maxlength="2" autocomplete="off" aria-label="<?= $index + 1 ?>번 배점" value="<?= $problem_escape($item['points']) ?>"></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table></div>
                <p class="problem-dim">정답을 바꾸어도 이미 제출한 답의 점수는 바뀌지 않습니다.</p>
            <?php } ?>
            <button type="submit" class="admin-btn admin-btn-primary">저장</button>
        </form>
    <?php } ?>

    <form class="admin-card" method="post" action="notebook_problem_manage.php">
        <?= $problem_hidden ?>
        <input type="hidden" name="action" value="mine">
        <h2>내 문제로 복사</h2>
        <p class="problem-dim">내용, 자료 파일, 자동 채점 정답을 복사해 내 문제를 새로 만듭니다. 복사한 뒤에는 자유롭게 고칠 수 있고 원본은 바뀌지 않습니다.</p>
        <button type="submit" class="admin-btn admin-btn-secondary">내 문제로 복사</button>
    </form>

    <form class="admin-card" method="post" action="notebook_problem_manage.php">
        <?= $problem_hidden ?>
        <input type="hidden" name="action" value="lesson">
        <h2>수업으로 가져가기</h2>
        <?php if (!$view_lessons) { ?>
            <p>담당하는 수업이 없습니다.</p>
        <?php } else { ?>
            <div class="admin-form-field">
                <label class="admin-form-label" for="problem-lesson">차시</label>
                <select class="admin-form-input" id="problem-lesson" name="lesson_id">
                    <option value="">차시를 고르세요</option>
                    <?php $group = null; foreach ($view_lessons as $lesson) { ?>
                        <?php if ($group !== $lesson['course_name']) { ?>
                            <?= $group !== null ? '</optgroup>' : '' ?><optgroup label="<?= $problem_escape($lesson['course_name']) ?>">
                            <?php $group = $lesson['course_name']; ?>
                        <?php } ?>
                        <option value="<?= intval($lesson['id']) ?>"><?= intval($lesson['lesson_no']) ?>차시 <?= $problem_escape($lesson['title']) ?></option>
                    <?php } ?>
                    </optgroup>
                </select>
            </div>
            <button type="submit" class="admin-btn admin-btn-secondary">이 차시에 넣기</button>
            <p class="problem-dim">내용과 자료 파일을 복사해 비공개 활동으로 넣습니다. 자동 채점 정답은 옮기지 않습니다.</p>
        <?php } ?>
    </form>

    <?php if ($view_can_edit) { ?>
        <form class="admin-card" method="post" action="notebook_problem_manage.php"
              onsubmit="return confirm('이 문제를 지울까요? 회원의 제출 기록은 남고, 목록의 ‘지운 문제’에서 되살릴 수 있습니다.');">
            <?= $problem_hidden ?>
            <input type="hidden" name="action" value="remove">
            <button type="submit" class="admin-btn admin-btn-secondary problem-remove">문제 지우기</button>
        </form>
    <?php } ?>

<?php } ?>
</div>

<script src="/template/syzoj/js/problem-switch.js?v=1" defer></script>
