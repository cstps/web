<?php
$copy_escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$copy_types = array(
    'notebook' => 'Python Notebook', 'codap' => '데이터 시각화', 'material' => '학습 자료', 'assignment' => '과제',
    'simulation' => '시뮬레이션', 'contest' => '온라인 채점'
);
include("template/$OJ_TEMPLATE/header.php");
?>
<link rel="stylesheet" href="template/<?php echo $OJ_TEMPLATE; ?>/css/course.css">

<div class="course-page">
    <div class="course-page-header">
        <a href="course_list.php" class="ui small basic button"><i class="left arrow icon"></i> 수업 목록</a>
        <h1 class="ui header">수업 복사</h1>
        <div class="course-page-description">
            <?php echo $copy_escape($view_course['course_name']); ?>의 차시와 학습 활동으로 새 수업을 만듭니다.
        </div>
    </div>

    <?php if ($view_results !== null) { ?>
        <div class="ui segment">
            <h3 class="ui header">새 수업 <?php echo count($view_results); ?>개를 만들었습니다.</h3>
            <table class="ui celled table">
                <thead><tr><th>수업</th><th>차시</th><th>학습 활동</th></tr></thead>
                <tbody>
                <?php foreach ($view_results as $copy_result) { ?>
                    <tr>
                        <td>
                            <a href="course_view.php?course_id=<?php echo intval($copy_result['id']); ?>"><?php echo $copy_escape($copy_result['name']); ?></a>
                            (course_id=<?php echo intval($copy_result['id']); ?>)
                            <?php foreach ($copy_result['skipped'] as $copy_reason) { ?>
                                <div>복사하지 못함: <?php echo $copy_escape($copy_reason); ?></div>
                            <?php } ?>
                        </td>
                        <td><?php echo intval($copy_result['lessons']); ?>개</td>
                        <td><?php echo intval($copy_result['activities']); ?>개</td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
            <p>차시와 활동은 모두 비공개입니다. 학생과 다른 담당 교사는 새 수업에서 따로 등록해 주세요.</p>
            <?php if (isset($view_counts['assignment'])) { ?><p>과제 마감일은 비워 두었습니다. 필요하면 새로 정해 주세요.</p><?php } ?>
            <?php if (isset($view_counts['contest'])) { ?><p>온라인 채점 활동은 원본과 같은 시작·종료 시간으로 만들었습니다. 반 시간에 맞게 고쳐 주세요.</p><?php } ?>
        </div>
    <?php } else { ?>
        <?php if ($view_message !== '') { ?>
            <div class="ui negative message" role="alert"><?php echo $copy_escape($view_message); ?></div>
        <?php } ?>
        <div class="ui segment">
            <p>
                <strong>복사하는 것:</strong> 차시 <?php echo intval($view_lesson_count); ?>개<?php
                foreach ($copy_types as $copy_type => $copy_label) {
                    if (isset($view_counts[$copy_type])) {
                        echo ', ' . $copy_label . ' ' . intval($view_counts[$copy_type]) . '개';
                    }
                }
                ?>와 첨부한 자료 파일
            </p>
            <p><strong>복사하지 않는 것:</strong> 학생, 제출물, 점수, 다른 담당 교사</p>

            <form class="ui form" method="post" action="course_copy.php"
                  onsubmit="this.querySelector('button[type=submit]').disabled = true;">
                <?php include('./csrf.php'); ?>
                <input type="hidden" name="course_id" value="<?php echo intval($course_id); ?>">

                <div class="required field">
                    <label for="copy_names">새 수업 이름 (한 줄에 하나씩, <?php echo COURSE_COPY_MAX; ?>개까지)</label>
                    <textarea id="copy_names" name="course_names" rows="5" required
                              placeholder="<?php echo $copy_escape($view_course['course_name']); ?> 1반&#10;<?php echo $copy_escape($view_course['course_name']); ?> 2반"><?php echo $copy_escape("\n" . $view_names); ?></textarea>
                </div>
                <div class="two fields">
                    <div class="required field">
                        <label for="copy_year">학년도</label>
                        <input type="number" id="copy_year" name="school_year" min="2000" max="2100" required
                               value="<?php echo intval($view_year); ?>">
                    </div>
                    <div class="required field">
                        <label for="copy_semester">학기</label>
                        <select id="copy_semester" name="semester">
                            <option value="1"<?php echo $view_semester !== 2 ? ' selected' : ''; ?>>1학기</option>
                            <option value="2"<?php echo $view_semester === 2 ? ' selected' : ''; ?>>2학기</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="ui teal button"><i class="copy icon"></i> 수업 복사</button>
                <a href="course_list.php" class="ui basic button">취소</a>
            </form>
        </div>
    <?php } ?>
</div>

<?php include("template/$OJ_TEMPLATE/footer.php"); ?>
