<?php
$show_title = $view_title;

$tools_registry = require(
    __DIR__ . "/../../../include/tools_registry.inc.php"
);

$ai_tools_registry = require(
    __DIR__ . "/../../../include/ai_tools_registry.inc.php"
);

include(__DIR__ . "/../header.php");
?>

<link
    rel="stylesheet"
    href="/template/syzoj/tools/tools.css?v=20261228-1">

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

    <h2 class="tools-section-title" id="utility">
        편의 도구
    </h2>

    <div class="tools-grid">
        <?php foreach ($tools_registry as $tool): ?>
            <?php
            $tool_title = $tool['title'];

            if (
                isset($tool['message_var']) &&
                isset(${$tool['message_var']})
            ) {
                $tool_title = ${$tool['message_var']};
            }
            ?>

            <a
                class="tools-card"
                href="<?php
                echo htmlspecialchars(
                    $tool['url'],
                    ENT_QUOTES,
                    'UTF-8'
                );
                ?>">

                <div class="tools-card-icon">
                    <i class="<?php
                    echo htmlspecialchars(
                        $tool['icon'],
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?> icon"></i>
                </div>

                <div class="tools-card-title">
                    <?php
                    echo htmlspecialchars(
                        $tool_title,
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>
                </div>

                <div class="tools-card-meta">
                    <?php
                    echo htmlspecialchars(
                        $tool['meta'],
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>
                </div>

                <div class="tools-card-description">
                    <?php
                    echo htmlspecialchars(
                        $tool['description'],
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>
                </div>

                <div class="tools-card-footer">
                    <span>
                        <?php
                        echo htmlspecialchars(
                            $tool['category'],
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>
                    </span>

                    <span>
                        열기
                        <i class="right chevron icon"></i>
                    </span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>

    <section class="tools-ai" id="ai">
        <div class="tools-ai-head">
            <h2 class="tools-section-title">인공지능 도구</h2>
            <a href="/ai-sim/">그림과 함께 모두 보기 <i class="right chevron icon"></i></a>
        </div>

        <p class="tools-ai-description">
            직접 움직여 보며 인공지능의 원리를 살펴보는 시뮬레이터입니다.
            로그인하지 않아도 쓸 수 있습니다.
        </p>

        <div class="tools-ai-grid">
            <?php foreach ($ai_tools_registry as $group): ?>
                <div class="tools-ai-group">
                    <h3><?php echo htmlspecialchars($group['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <ul>
                        <?php foreach ($group['items'] as $item): ?>
                            <li>
                                <a href="<?php echo htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <strong><?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <span><?php echo htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php include(__DIR__ . "/../footer.php"); ?>