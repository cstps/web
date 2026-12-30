<?php
$show_title = $view_title;
$problem_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
include('template/' . $OJ_TEMPLATE . '/header.php');
?>

<style>
    .problem-list .collapsing { white-space: nowrap; }
    @media (max-width: 767px) { .problem-list thead { display: none !important; } }
</style>

<div class="ui main container" style="margin-top:2rem;margin-bottom:3rem;">
    <div class="ui segment">

        <?php if ($view_can_manage) { ?>
            <a class="ui right floated primary button" href="/admin/notebook_problem_manage.php?field=<?= $view_field ?>">문제 추가·관리</a>
        <?php } ?>

        <h2 class="ui header" style="margin-top:0;">
            <?= $problem_escape($view_title) ?>
            <div class="sub header"><?= $view_field === 'viz' ? '마우스나 손가락으로 끌어 그래프를 만들며 풉니다.' : '브라우저에서 Python 코드를 실행하며 풉니다.' ?> 설치할 것은 없습니다.</div>
        </h2>

        <div class="ui secondary pointing menu">
            <?php foreach (NOTEBOOK_PROBLEM_FIELDS as $field => $name) { ?>
                <a class="item<?= $field === $view_field ? ' active' : '' ?>"
                   href="/notebookproblemset.php?field=<?= $field ?>"><?= $problem_escape($name) ?></a>
            <?php } ?>
        </div>

        <?php if ($view_user === '') { ?>
            <div class="ui message">문제를 풀려면 <a href="/loginpage.php">로그인</a>해 주세요.</div>
        <?php } ?>

        <?php if (!$view_problems) { ?>
            <div class="ui message">아직 공개한 문제가 없습니다.</div>
        <?php } else { ?>
            <table class="ui celled table problem-list">
                <thead>
                    <tr>
                        <th class="collapsing">번호</th>
                        <th>제목</th>
                        <th class="collapsing">주제</th>
                        <th class="collapsing">난이도</th>
                        <?php if ($view_user !== '') { ?><th class="collapsing">내 상태</th><?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($view_problems as $problem) { ?>
                        <?php $status = $view_status[$problem['activity_id']] ?? null; ?>
                        <tr>
                            <td><?= intval($problem['activity_id']) ?></td>
                            <td>
                                <a href="/course_<?= notebook_problem_type($view_field) ?>_view.php?activity_id=<?= intval($problem['activity_id']) ?>"><strong><?=
                                    $problem_escape($problem['title']) ?></strong></a>
                                <?php if (trim((string)$problem['description']) !== '') { ?>
                                    <div style="color:#5b6773;"><?= nl2br($problem_escape($problem['description'])) ?></div>
                                <?php } ?>
                            </td>
                            <td class="collapsing"><?= $problem_escape($problem['topic']) ?></td>
                            <td><?= $problem_escape(NOTEBOOK_PROBLEM_LEVELS[$problem['level']] ?? '') ?></td>
                            <?php if ($view_user !== '') { ?>
                                <td><?php if ($status !== null) { ?>
                                    <?php if ($status['passed']) { ?><i class="green checkmark icon" aria-hidden="true"></i>통과<br><?php } ?>
                                    <?= $problem_escape($status['text']) ?>
                                <?php } ?></td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </div>
</div>

<?php include('template/' . $OJ_TEMPLATE . '/footer.php'); ?>
