<?php
// my_course_view.php가 불러온다. $view_todo = array('feedback' => ..., 'work' => ...)
if (!isset($view_todo) || !is_array($view_todo)) {
    return;
}
$todo_types = COURSE_WORK_TYPES + array('contest' => '코딩 실습');
$todo_show = 5;
$todo_list = static function (array $items, $button) use ($todo_types) {
    echo '<ul class="course-todo-list">';
    foreach ($items as $item) {
        echo '<li class="is-' . $item['state'] . '"><div class="course-todo-text"><strong>' . intval($item['lesson_no']) . '차시 ' .
            htmlspecialchars($item['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong><span>' . $todo_types[$item['type']] .
            ($item['note'] !== '' ? ', ' . htmlspecialchars($item['note'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '') . '</span></div>' .
            '<a class="ui small ' . ($item['state'] === 'normal' ? 'basic' : 'primary') . ' button" href="' .
            htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') . '" aria-label="' .
            htmlspecialchars($item['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ' . $button . '">' . $button . '</a></li>';
    }
    echo '</ul>';
};
?>
<link rel="stylesheet" href="/template/syzoj/css/course-todo.css?v=1">
<section class="course-todo" aria-labelledby="course-todo-title">
    <h3 id="course-todo-title">할 일<?= $view_todo['work'] ? ' ' . count($view_todo['work']) . '개' : '' ?></h3>

    <?php if ($view_todo['feedback']) { ?>
        <h4>새 점수·의견 <?= count($view_todo['feedback']) ?>개</h4>
        <?php $todo_list($view_todo['feedback'], '보기'); ?>
        <?php if ($view_todo['work']) { ?><h4>아직 마치지 않은 활동</h4><?php } ?>
    <?php } ?>

    <?php if (!$view_todo['work']) { ?>
        <p>지금 할 수 있는 활동을 모두 마쳤습니다.</p>
    <?php } else { ?>
        <?php $todo_list(array_slice($view_todo['work'], 0, $todo_show), '열기'); ?>
        <?php if (count($view_todo['work']) > $todo_show) { ?>
            <details>
                <summary>나머지 <?= count($view_todo['work']) - $todo_show ?>개 보기</summary>
                <?php $todo_list(array_slice($view_todo['work'], $todo_show), '열기'); ?>
            </details>
        <?php } ?>
    <?php } ?>
</section>
