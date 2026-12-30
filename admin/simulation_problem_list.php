<?php

/**
 * 그림 문제 목록 (관리자, 담당 교사).
 *   GET  view=all|mine|shared|removed, keyword, page
 *   POST action=switch  : 회원 공개(name=visible)나 교사 공유(name=shared) 바꾸기. 화면의 스크립트에는 JSON으로 답한다.
 *   POST action=remove  : 목록에서 지운다. 제출 기록과 수업에 가져간 활동은 그대로 있다.
 *   POST action=restore : 지운 문제를 비공개, 공유 안 함 상태로 되살린다.
 *
 * 만든 사람과 관리자만 바꿀 수 있다. 다른 교사는 공유한 문제를 보고 복사해서 고칠 수 있다.
 */

require_once(__DIR__ . '/simulation-problem-init.php');
require_once(__DIR__ . '/../include/problem_tabs.inc.php');
require_once(__DIR__ . '/../include/course_notebook.inc.php');

$admin_page_title = '그림 문제';
$admin_active_menu = 'simulation_problem_list';

function simulation_admin_list_escape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

const SIMULATION_LIST_VIEWS = array(
    'all' => '전체', 'mine' => '내 문제', 'shared' => '공유받은 문제', 'removed' => '지운 문제'
);

$simulation_list_view = $_GET['view'] ?? 'all';
if (!is_string($simulation_list_view) || !isset(SIMULATION_LIST_VIEWS[$simulation_list_view])) {
    $simulation_list_view = 'all';
}

function simulation_admin_list_reply($wants_json, array $data, $status)
{
    http_response_code($status);
    header('X-Content-Type-Options: nosniff');
    if ($wants_json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ko"><meta charset="utf-8"><title>그림 문제</title><body><p>' .
            simulation_admin_list_escape($data['message'] ?? '') . '</p><p><a href="simulation_problem_list.php">그림 문제 목록</a></p></body></html>';
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $wants_json = strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    $action = $_POST['action'] ?? null;
    $id = $_POST['problem_id'] ?? null;
    $name = $_POST['name'] ?? null;
    $value = $_POST['value'] ?? null;

    if (!course_notebook_check_token($_POST['token'] ?? null)) {
        simulation_admin_list_reply($wants_json, array('ok' => false, 'message' => '화면이 오래되었습니다. 새로고침한 뒤 다시 해 주세요.'), 403);
    }
    if (
        !is_string($id) || preg_match('/^[1-9][0-9]{0,17}$/D', $id) !== 1 ||
        !in_array($action, array('switch', 'remove', 'restore'), true) ||
        ($action === 'switch' && (!in_array($name, array('visible', 'shared'), true) || !in_array($value, array('0', '1'), true)))
    ) {
        simulation_admin_list_reply($wants_json, array('ok' => false, 'message' => '요청을 확인해 주세요.'), 400);
    }

    try {
        $dbh->beginTransaction();
        $stmt = $dbh->prepare('SELECT owner_user_id, sharing, published, status FROM simulation_problem WHERE problem_id = ? FOR UPDATE');
        $stmt->execute(array($id));
        $problem = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        // 지운 문제는 되살리기만 할 수 있다.
        if (
            !$problem || simulation_problem_permissions($simulation_admin_actor, $problem)['edit'] !== true ||
            (int)$problem['status'] !== ($action === 'restore' ? 0 : 1)
        ) {
            $dbh->rollBack();
            simulation_admin_list_reply($wants_json, array('ok' => false, 'message' => '문제를 찾을 수 없거나 바꿀 권한이 없습니다.'), 404);
        }

        // 공개 설정만 바꾸므로 문제 버전과 목표 그림은 새로 만들지 않는다.
        if ($action === 'switch' && $name === 'visible') {
            $stmt = $dbh->prepare('UPDATE simulation_problem SET published = ? WHERE problem_id = ?');
            $stmt->execute(array((int)$value, $id));
        } elseif ($action === 'switch') {
            $stmt = $dbh->prepare('UPDATE simulation_problem SET sharing = ? WHERE problem_id = ?');
            $stmt->execute(array($value === '1' ? 'shared' : 'private', $id));
        } else {
            $stmt = $dbh->prepare("UPDATE simulation_problem SET status = ?, published = 0, sharing = 'private' WHERE problem_id = ?");
            $stmt->execute(array($action === 'restore' ? 1 : 0, $id));
        }
        $dbh->commit();
    } catch (Throwable $e) {
        if ($dbh->inTransaction()) {
            $dbh->rollBack();
        }
        error_log('[simulation_problem_admin_list] ' . $e->getMessage());
        simulation_admin_list_reply($wants_json, array('ok' => false, 'message' => '저장하지 못했습니다. 잠시 후 다시 시도해 주세요.'), 500);
    }

    if ($wants_json) {
        simulation_admin_list_reply(true, array('ok' => true, 'name' => $name, 'on' => $value === '1'), 200);
    }
    $from = $_POST['from'] ?? '';
    header('Location: simulation_problem_list.php?' . http_build_query(array(
        'view' => is_string($from) && isset(SIMULATION_LIST_VIEWS[$from]) ? $from : 'all'
    ) + ($action === 'switch' ? array() : array('done' => $action))), true, 303);
    exit;
}

$simulation_list_token = '<span class="admin-csrf-fields" hidden><input type="hidden" name="token" value="' .
    simulation_admin_list_escape(course_notebook_token()) . '"></span>';
$simulation_list_message = array(
    'remove' => '문제를 지웠습니다. ‘지운 문제’에서 되살릴 수 있습니다.',
    'restore' => '문제를 되살렸습니다. 비공개이고 공유하지 않는 상태입니다.'
)[is_string($_GET['done'] ?? null) ? $_GET['done'] : ''] ?? '';

$simulation_list_error = '';
$simulation_list_rows = array();
$simulation_list_total = 0;
$simulation_list_pages = 1;
$simulation_list_page = 1;
$simulation_list_keyword = '';

try {
    $keyword = $_GET['keyword'] ?? '';
    $page = $_GET['page'] ?? '1';

    if (
        !is_string($keyword) ||
        strlen($keyword) > 400 ||
        !is_string($page) ||
        !preg_match('/^[1-9][0-9]{0,5}$/D', $page)
    ) {
        http_response_code(400);
        $simulation_list_error = '검색 조건을 확인해 주세요.';
    } else {
        $simulation_list_keyword = trim($keyword);
        $simulation_list_page = (int)$page;

        $conditions = array('p.status = ' . ($simulation_list_view === 'removed' ? 0 : 1));
        $arguments = array();
        $simulation_list_user = $simulation_admin_actor['user_id'];

        if ($simulation_list_view === 'shared') {
            $conditions[] = "p.sharing = 'shared' AND p.owner_user_id <> ?";
            $arguments[] = $simulation_list_user;
        } elseif (
            $simulation_list_view === 'mine' ||
            ($simulation_list_view === 'removed' && $simulation_admin_actor['administrator'] !== true)
        ) {
            $conditions[] = 'p.owner_user_id = ?';
            $arguments[] = $simulation_list_user;
        } elseif ($simulation_admin_actor['administrator'] !== true) {
            // 교사에게는 자기 문제와 다른 교사가 공유한 문제만 보인다.
            $conditions[] = "(p.owner_user_id = ? OR p.sharing = 'shared')";
            $arguments[] = $simulation_list_user;
        }

        if ($simulation_list_keyword !== '') {
            $conditions[] = 'v.title LIKE ?';
            $arguments[] = '%' . $simulation_list_keyword . '%';
        }

        // 관리 목록에서도 정답 코드와 채점 설정은 조회하지 않는다.
        $from = "
            FROM simulation_problem p
            INNER JOIN simulation_problem_version v
              ON v.version_id = (
                  SELECT v2.version_id
                  FROM simulation_problem_version v2
                  WHERE v2.problem_id = p.problem_id
                  ORDER BY v2.version_no DESC
                  LIMIT 1
              )
            LEFT JOIN simulation_problem o ON o.problem_id = p.copied_from
            WHERE " . implode(' AND ', $conditions);

        $stmt = $dbh->prepare('SELECT COUNT(*) ' . $from);
        if (!$stmt || !$stmt->execute($arguments)) {
            throw new RuntimeException('문제 수 조회 실패');
        }
        $simulation_list_total = (int)$stmt->fetchColumn();
        $stmt->closeCursor();

        $simulation_list_pages = max(
            1,
            (int)ceil($simulation_list_total / 20)
        );
        $simulation_list_page = min(
            $simulation_list_page,
            $simulation_list_pages
        );
        $offset = ($simulation_list_page - 1) * 20;

        $stmt = $dbh->prepare(
            "SELECT
                p.problem_id,
                p.owner_user_id,
                p.sharing,
                p.published,
                p.status,
                p.copied_from,
                o.owner_user_id AS copied_owner,
                v.title,
                v.version_no,
                v.simulation_mode,
                v.source_language,
                (SELECT COUNT(DISTINCT s.user_id)
                 FROM simulation_problem_submission s
                 INNER JOIN simulation_problem_version sv ON sv.version_id = s.version_id
                 WHERE sv.problem_id = p.problem_id) AS solvers
             " . $from . "
             ORDER BY p.problem_id DESC
             LIMIT 20 OFFSET " . $offset
        );

        if (!$stmt || !$stmt->execute($arguments)) {
            throw new RuntimeException('문제 목록 조회 실패');
        }

        $simulation_list_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
    }
} catch (Throwable $e) {
    error_log('[simulation_problem_admin_list] ' . $e->getMessage());
    http_response_code(500);
    $simulation_list_error = '그림 문제 목록을 불러오지 못했습니다.';
}

require(__DIR__ . '/admin-layout-start.php');
?>
<link rel="stylesheet" href="/template/syzoj/css/course-visibility.css?v=1">
<link rel="stylesheet" href="/template/syzoj/css/problem-list.css?v=1">
<div class="admin-page">
    <?php problem_tabs_admin('drawing'); ?>
    <div class="admin-page-header">
        <div>
            <h1 class="admin-page-title">그림 문제</h1>
            <p class="admin-page-description">
                <?= $simulation_admin_actor['administrator'] === true
                    ? '모든 그림 문제가 보입니다.' : '내가 만든 문제와 다른 교사가 공유한 문제가 보입니다.' ?>
                회원 공개와 교사 공유는 누르면 바로 저장됩니다.
            </p>
        </div>
        <a class="admin-btn admin-btn-primary"
           href="simulation_problem_edit.php">+ 문제 추가</a>
    </div>

    <?php if ($simulation_list_message !== ''): ?>
        <div class="problem-message" role="status"><?= simulation_admin_list_escape($simulation_list_message) ?></div>
    <?php endif; ?>

    <nav class="admin-filter-tabs" style="margin-bottom:14px" aria-label="보기">
        <?php foreach (SIMULATION_LIST_VIEWS as $key => $label): ?>
            <a class="admin-filter-tab<?= $key === $simulation_list_view ? ' active' : '' ?>"<?= $key === $simulation_list_view ? ' aria-current="page"' : '' ?>
               href="simulation_problem_list.php?view=<?= $key ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </nav>

    <section class="admin-card">
        <form method="get" action="simulation_problem_list.php">
            <input type="hidden" name="view" value="<?= $simulation_list_view ?>">
            <div class="problem-search">
                <input
                    id="simulation-admin-keyword"
                    class="admin-form-input"
                    type="search"
                    name="keyword"
                    maxlength="100"
                    placeholder="문제 제목"
                    aria-label="문제 제목"
                    value="<?= simulation_admin_list_escape($simulation_list_keyword) ?>"
                >
                <button class="admin-btn admin-btn-primary" type="submit">검색</button>
                <a class="admin-btn admin-btn-secondary"
                   href="simulation_problem_list.php?view=<?= $simulation_list_view ?>">초기화</a>
            </div>
        </form>

        <?php if ($simulation_list_error !== ''): ?>
            <p role="alert"><?= simulation_admin_list_escape($simulation_list_error) ?></p>
        <?php else: ?>
            <p>총 <?= number_format($simulation_list_total) ?>개</p>

            <?php if (!$simulation_list_rows): ?>
                <p>표시할 그림 문제가 없습니다.</p>
            <?php else: ?>
                <div style="overflow-x:auto">
                    <table class="admin-table problem-list">
                        <thead>
                            <tr>
                                <th>번호</th>
                                <th class="problem-wide">제목</th>
                                <th>유형</th>
                                <?php if ($simulation_list_view !== 'removed'): ?>
                                    <th>회원 공개</th>
                                    <th>교사 공유</th>
                                <?php endif; ?>
                                <th>버전</th>
                                <th>제출</th>
                                <th>관리</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($simulation_list_rows as $problem): ?>
                                <?php
                                $problem_id = (string)$problem['problem_id'];
                                $problem_allowed = simulation_problem_permissions($simulation_admin_actor, $problem);
                                $problem_mine = $problem['owner_user_id'] === $simulation_admin_actor['user_id'];
                                $problem_hidden = array('problem_id' => $problem_id, 'from' => $simulation_list_view);
                                $problem_url = $problem_allowed['edit']
                                    ? 'simulation_problem_edit.php?problem_id=' . rawurlencode($problem_id)
                                    : '/drawproblem.php?problem_id=' . rawurlencode($problem_id);
                                ?>
                                <tr>
                                    <td><?= simulation_admin_list_escape($problem_id) ?></td>
                                    <td class="problem-wide">
                                        <?php if ($simulation_list_view === 'removed'): ?>
                                            <strong><?= simulation_admin_list_escape($problem['title']) ?></strong>
                                        <?php else: ?>
                                            <a href="<?= simulation_admin_list_escape($problem_url) ?>"><strong><?= simulation_admin_list_escape($problem['title']) ?></strong></a>
                                        <?php endif; ?>
                                        <div class="problem-dim"><?= simulation_admin_list_escape($problem['owner_user_id']) ?><?php
                                            if ($problem['copied_from'] !== null) {
                                                echo ', 원본 ' . simulation_admin_list_escape($problem['copied_from']) . '번' .
                                                    ($problem['copied_owner'] !== null ? ' (' . simulation_admin_list_escape($problem['copied_owner']) . ')' : '');
                                            }
                                        ?></div>
                                    </td>
                                    <td><?= $problem['source_language'] === 'python' ? 'Python' : 'p5.js' ?><?= $problem['simulation_mode'] === 'drawing' ? '' : ', 자유 실습' ?></td>
                                    <?php if ($simulation_list_view !== 'removed'): ?>
                                        <?php foreach (array('visible' => (int)$problem['published'] === 1, 'shared' => $problem['sharing'] === 'shared') as $name => $on): ?>
                                            <td><?php
                                                if ($problem_allowed['edit']) {
                                                    problem_switch_form('simulation_problem_list.php', $simulation_list_token, $problem_hidden, $problem['title'], $name, $on);
                                                } else {
                                                    problem_state_badge($name, $on);
                                                }
                                            ?></td>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <td><?= simulation_admin_list_escape($problem['version_no']) ?></td>
                                    <td><?= (int)$problem['solvers'] ?>명</td>
                                    <td>
                                        <?php if ($problem_allowed['import'] && !$problem_mine): ?>
                                            <a class="admin-btn admin-btn-secondary problem-small"
                                               href="simulation_problem_edit.php?copy_from=<?= rawurlencode($problem_id) ?>">복사해서 고치기</a>
                                        <?php endif; ?>
                                        <?php if ($problem_allowed['edit']): ?>
                                            <form class="problem-switch problem-inline" method="post" action="simulation_problem_list.php"<?php if ($simulation_list_view !== 'removed') { ?>
                                                  data-problem-remove="<?= simulation_admin_list_escape($problem['title']) ?>" data-solvers="<?= (int)$problem['solvers'] ?>"<?php } ?>>
                                                <?= $simulation_list_token ?>
                                                <input type="hidden" name="action" value="<?= $simulation_list_view === 'removed' ? 'restore' : 'remove' ?>">
                                                <input type="hidden" name="problem_id" value="<?= simulation_admin_list_escape($problem_id) ?>">
                                                <input type="hidden" name="from" value="<?= $simulation_list_view ?>">
                                                <?php $problem_label = $simulation_list_view === 'removed' ? '되살리기' : '지우기'; ?>
                                                <button type="submit" class="admin-btn admin-btn-secondary problem-small<?= $simulation_list_view === 'removed' ? '' : ' problem-remove' ?>"
                                                        aria-label="<?= simulation_admin_list_escape($problem['title']) ?> <?= $problem_label ?>"><?= $problem_label ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($simulation_list_pages > 1): ?>
                <nav aria-label="그림 문제 목록 페이지 이동">
                    <?php foreach (array(
                        -1 => '이전',
                        1 => '다음',
                    ) as $direction => $label): ?>
                        <?php
                        $target_page = $simulation_list_page + $direction;
                        if ($target_page < 1 || $target_page > $simulation_list_pages) {
                            continue;
                        }
                        $target_url = 'simulation_problem_list.php?' .
                            http_build_query(array(
                                'view' => $simulation_list_view,
                                'keyword' => $simulation_list_keyword,
                                'page' => $target_page,
                            ));
                        ?>
                        <a class="admin-btn admin-btn-secondary"
                           href="<?= simulation_admin_list_escape($target_url) ?>"
                        ><?= $label ?></a>
                    <?php endforeach; ?>
                    <span>
                        <?= $simulation_list_page ?> /
                        <?= $simulation_list_pages ?>페이지
                    </span>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
<script src="/template/syzoj/js/problem-switch.js?v=1" defer></script>
<?php require(__DIR__ . '/admin-layout-end.php'); ?>
