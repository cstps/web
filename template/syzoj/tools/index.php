<?php
$show_title = $view_title;

$tools_registry = require(
    __DIR__ . "/../../../include/tools_registry.inc.php"
);

$ai_tools_registry = require(
    __DIR__ . "/../../../include/ai_tools_registry.inc.php"
);

// 편의 도구를 묶음별로 나눈다. 묶음을 적지 않은 도구는 마지막 ‘그 밖의 도구’에 보인다.
$utility_groups = [
    'class' => ['title' => '수업 운영', 'items' => []],
    'office' => ['title' => '글, 숫자, 주소', 'items' => []],
    'explore' => ['title' => '탐구와 체험', 'items' => []],
    'etc' => ['title' => '그 밖의 도구', 'items' => []],
];

foreach ($tools_registry as $tool) {
    if (
        isset($tool['message_var']) &&
        isset(${$tool['message_var']})
    ) {
        $tool['title'] = ${$tool['message_var']};
    }

    $group = isset($tool['group']) && isset($utility_groups[$tool['group']])
        ? $tool['group']
        : 'etc';
    $utility_groups[$group]['items'][] = $tool;
}

$tools_escape = function ($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
};

$tools_print_groups = function ($groups) use ($tools_escape) {
    ?>
    <div class="tools-groups">
        <?php foreach ($groups as $group): ?>
            <?php if (!$group['items']) { continue; } ?>
            <div class="tools-group">
                <h3><?php echo $tools_escape($group['title']); ?></h3>
                <ul>
                    <?php foreach ($group['items'] as $item): ?>
                        <li>
                            <a href="<?php echo $tools_escape($item['url']); ?>">
                                <i class="<?php echo $tools_escape($item['icon']); ?> icon" aria-hidden="true"></i>
                                <span>
                                    <strong><?php echo $tools_escape($item['title']); ?></strong>
                                    <?php echo $tools_escape($item['description']); ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
};

include(__DIR__ . "/../header.php");
?>

<link
    rel="stylesheet"
    href="/template/syzoj/tools/tools.css?v=20261228-2">

<div class="ui container tools-page">
    <section class="tools-hero">
        <h1 class="tools-hero-title">
            <i class="wrench icon"></i>
            <?php
            echo isset($MSG_ULTILIST)
                ? $MSG_ULTILIST
                : "유틸리티 도구 모음";
            ?>
        </h1>

        <p class="tools-hero-description">
            수업 운영과 프로그래밍 학습에 필요한
            편의 도구와 인공지능의 원리를 살펴보는 도구를 한곳에서 사용할 수 있습니다.
        </p>

        <nav class="tools-jump" aria-label="도구 묶음">
            <a href="#utility">편의 도구</a>
            <a href="#ai">인공지능 도구</a>
        </nav>
    </section>

    <section class="tools-section" id="utility">
        <h2>편의 도구</h2>
        <?php $tools_print_groups($utility_groups); ?>
    </section>

    <section class="tools-section tools-section-ai" id="ai">
        <div class="tools-section-head">
            <h2>인공지능 도구</h2>
            <a href="/ai-sim/">그림과 함께 모두 보기 <i class="right chevron icon"></i></a>
        </div>

        <p>
            직접 움직여 보며 인공지능의 원리를 살펴보는 시뮬레이터입니다.
            로그인하지 않아도 쓸 수 있습니다.
        </p>

        <?php $tools_print_groups($ai_tools_registry); ?>
    </section>
</div>

<?php include(__DIR__ . "/../footer.php"); ?>
