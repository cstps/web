<?php
// 방문 통계 (관리자). 숫자는 scripts/visit_stats.py가 한 시간마다 센다.
require_once(__DIR__ . "/admin-init.php");
require_once(__DIR__ . "/../include/permission_functions.inc.php");

if (!oj_can_manage_admin_system()) {
    http_response_code(403);
    exit('접근 권한이 없습니다.');
}

$periods = array(7 => '7일', 30 => '30일', 90 => '90일', 365 => '1년');
$days = (int)($_GET['days'] ?? 30);
if (!isset($periods[$days])) {
    $days = 30;
}
$first = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

$daily = $totals = array();
foreach (pdo_query("SELECT day, kind, hits FROM visit_stats WHERE day >= ? AND kind IN ('visitor', 'view', 'member', 'submit')", $first) as $row) {
    $daily[$row['day']][$row['kind']] = (int)$row['hits'];
}
krsort($daily);
foreach (pdo_query("SELECT kind, name, SUM(hits) AS hits FROM visit_stats WHERE day >= ? AND kind IN ('page', 'hour', 'device') GROUP BY kind, name ORDER BY hits DESC", $first) as $row) {
    $totals[$row['kind']][$row['name']] = (int)$row['hits'];
}
$hours = array();
for ($h = 0; $h < 24; $h++) {
    $hours[$h . '시'] = $totals['hour'][sprintf('%02d', $h)] ?? 0;
}

$page_names = array(
    'index.php' => '첫 화면', 'loginpage.php' => '로그인', 'problemset.php' => '문제 목록', 'problem.php' => '문제',
    'submitpage.php' => '코드 제출', 'status.php' => '채점 기록', 'ranklist.php' => '순위', 'userinfo.php' => '내 정보',
    'contest.php' => '대회', 'contestrank.php' => '대회 순위', 'my_course_list.php' => '내 수업', 'my_course_view.php' => '수업 화면(학생)',
    'course_list.php' => '수업 관리', 'course_view.php' => '수업 화면(교사)', 'course_students.php' => '학생 관리',
    'course_notebook_view.php' => 'Notebook', 'course_simulation_view.php' => '그림 활동', 'course_codap_view.php' => '데이터 시각화',
    'drawproblem.php' => '그림 문제', 'discuss.php' => '게시판', 'thread.php' => '게시글', 'viewnews.php' => '공지',
    'class-share/' => '수업 나눔', 'showsource.php' => '제출 코드 보기', 'modifypage.php' => '정보수정',
);

// 가로 막대로 보이는 표. 막대의 길이는 가장 큰 값을 기준으로 한다.
function visit_bars(array $rows, $unit)
{
    $max = max(1, $rows ? max($rows) : 1);
    foreach ($rows as $name => $hits) {
        echo '<div class="visit-row"><span class="visit-name">' . htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') . '</span>' .
            '<span class="visit-track"><span class="visit-bar" style="width:' . round($hits / $max * 100, 1) . '%"></span></span>' .
            '<span class="visit-number">' . number_format($hits) . $unit . '</span></div>';
    }
}

$admin_page_title = '방문 통계';
$admin_active_menu = 'visit_stats';
require(__DIR__ . '/admin-layout-start.php');
?>
<style>
    .visit-row { display: flex; align-items: center; gap: .6rem; padding: .15rem 0; font-size: .9rem; }
    .visit-name { flex: 0 0 9.5rem; overflow-wrap: anywhere; }
    .visit-track { flex: 1; }
    .visit-bar { display: block; height: .8rem; min-width: 1px; background: #2a78d6; border-radius: 0 3px 3px 0; }
    .visit-number { flex: 0 0 5rem; text-align: right; font-variant-numeric: tabular-nums; }
    .visit-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 30rem), 1fr)); gap: 0 1rem; align-items: start; }
    .visit-period a { display: inline-block; padding: .25rem .8rem; border: 1px solid #ced4da; border-radius: 4px; background: #fff; color: #333; text-decoration: none; }
    .visit-period a[aria-current] { background: #1f5fae; border-color: #1f5fae; color: #fff; }
    .visit-days { width: 100%; border-collapse: collapse; }
    .visit-days td, .visit-days th { padding: .3rem .5rem; border-bottom: 1px solid #e9ecef; text-align: right; font-variant-numeric: tabular-nums; }
    .visit-days td:first-child, .visit-days th:first-child { text-align: left; white-space: nowrap; }
    .visit-scroll { max-height: 32rem; overflow: auto; }
    .visit-card { border: 1px solid #dee2e6; border-radius: 6px; padding: 1rem; margin-bottom: 1rem; background: #fff; }
    .visit-card h4 { font-size: 1.05rem; margin: 0 0 .7rem; }
</style>

<div class="container-fluid" style="padding: 1rem;">
    <h3>방문 통계</h3>
    <p class="visit-period">
        <?php foreach ($periods as $n => $label) { ?>
            <a href="?days=<?= $n ?>"<?= $n === $days ? ' aria-current="true"' : '' ?>><?= $label ?></a>
        <?php } ?>
    </p>

    <?php if (!$daily) { ?>
        <p>이 기간에 저장된 통계가 없습니다.</p>
    <?php } else { ?>
        <div class="visit-grid">
            <div>
                <div class="visit-card">
                    <h4>날짜별</h4>
                    <div class="visit-scroll">
                        <table class="visit-days">
                            <thead><tr><th>날짜</th><th>방문자</th><th>본 화면</th><th>로그인 회원</th><th>코드 제출</th></tr></thead>
                            <tbody>
                                <?php foreach ($daily as $day => $row) { ?>
                                    <tr>
                                        <td><?= substr($day, 5) ?> (<?= array('일', '월', '화', '수', '목', '금', '토')[(int)date('w', strtotime($day))] ?>)</td>
                                        <?php foreach (array('visitor', 'view', 'member', 'submit') as $kind) { ?>
                                            <td><?= isset($row[$kind]) ? number_format($row[$kind]) : ($kind === 'visitor' || $kind === 'view' ? '-' : '0') ?></td>
                                        <?php } ?>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div>
                <div class="visit-card">
                    <h4>많이 본 화면</h4>
                    <?php
                    $pages = array();
                    foreach (array_slice($totals['page'] ?? array(), 0, 15, true) as $file => $hits) {
                        $pages[$page_names[$file] ?? $file] = $hits;
                    }
                    visit_bars($pages, '번');
                    ?>
                </div>
                <div class="visit-card">
                    <h4>기기 (방문자)</h4>
                    <?php visit_bars($totals['device'] ?? array(), '명'); ?>
                </div>
            </div>
        </div>
        <div class="visit-card">
            <h4>시간대별 본 화면</h4>
            <?php visit_bars($hours, '번'); ?>
        </div>
    <?php } ?>

    <p class="text-muted">
        방문자는 하루 동안 같은 IP 주소와 같은 브라우저를 한 명으로 센 어림값입니다. 학교처럼 여러 명이 IP 주소를 함께 쓰면 실제보다 적게 나옵니다.
        아이패드는 자신을 맥이라고 알리는 경우가 많아 함께 셉니다. 아이디와 IP 주소는 통계에 저장하지 않습니다.
    </p>
</div>
<?php require(__DIR__ . '/admin-layout-end.php'); ?>
