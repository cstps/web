<?php

require_once __DIR__ . '/admin-init.php';
require_once __DIR__ . '/../include/problem_tabs.inc.php';
require_once __DIR__ . '/../include/course_notebook.inc.php';


if (!oj_can_view_admin_problems()) {
  http_response_code(403);
  exit('문제 목록을 볼 권한이 없습니다.');
}

$can_create_contest_from_problems =
  oj_can_manage_admin_contests();

$can_create_notice_from_problems =
  oj_can_manage_admin_notice();

$can_select_problems =
  $can_create_contest_from_problems ||
  $can_create_notice_from_problems;

$admin_page_title = '코딩 문제';
$admin_active_menu = 'problem_list';

require_once __DIR__ . '/admin-layout-start.php';

// admin-csrf-fields가 있으면 관리자 화면의 스크립트가 폼마다 csrf.php를 따로 부르지 않는다.
$problem_token = '<span class="admin-csrf-fields" hidden><input type="hidden" name="token" value="' .
  htmlspecialchars(course_notebook_token(), ENT_QUOTES, 'UTF-8') . '"></span>';
?>

<link rel="stylesheet" href="/template/syzoj/css/course-visibility.css?v=1">
<link rel="stylesheet" href="/template/syzoj/css/problem-list.css?v=2">
<div class="admin-page">

  <?php problem_tabs_admin('coding'); ?>

  <div class="admin-page-header">

    <div>
      <h1 class="admin-page-title">
        코딩 문제
      </h1>

      <div class="admin-page-description">
        등록된 문제를 검색하고 수정하거나 대회에 사용할 수 있습니다. 회원 공개와 교사 공유는 누르면 바로 저장됩니다.
      </div>
    </div>

    <?php
    if (oj_can_create_admin_problems()) {
    ?>
      <div class="admin-page-header-actions" style="flex-wrap:wrap">
        <?php if (is_file(__DIR__ . '/problem_import.php')) { ?>
          <a href="problem_import.php" class="admin-btn admin-btn-secondary">가져오기</a>
        <?php } ?>
        <a href="problem_export.php" class="admin-btn admin-btn-secondary">내보내기</a>
        <a href="problem_add_page.php" class="admin-btn admin-btn-primary">+ 문제 추가</a>
      </div>
    <?php
    }
    ?>

  </div>

  <?php
  // ============================================================
  // 기본 조회 조건
  // ============================================================

  $user_id = $_SESSION[$OJ_NAME . '_user_id'];

  // 기본값은 "내가 만든 문제"
  // ?scope=all 일 때만 전체 문제 표시
  // ?scope=shared 는 다른 교사가 공유한 문제
  $scope = $_GET['scope'] ?? '';
  $scope = in_array($scope, array('all', 'shared'), true) ? $scope : '';
  $show_my = $scope === '';

  $keyword_raw = isset($_GET['keyword'])
    ? trim($_GET['keyword'])
    : '';

  $show_archived =
    isset($_GET['archived']) &&
    $_GET['archived'] === '1' &&
    $scope !== 'shared';

  // 보관 목록에서는 대회·공지에 문제를 선택해 추가하지 않습니다.
  $can_select_problems =
    $can_select_problems && !$show_archived;

  $where = array('p.is_archived = ?');
  $params = array($show_archived ? 1 : 0);


  // ============================================================
  // 내가 만든 문제
  // ============================================================

  if ($scope === 'shared') {
    $where[] = 'p.allow_reuse = 1';
  }

  if ($show_my || $scope === 'shared') {

    $where[] = ($show_my ? '' : 'NOT ') . "
            EXISTS (
                SELECT 1
                FROM privilege pr
                WHERE pr.user_id = ?
                  AND pr.rightstr = CONCAT('p', p.problem_id)
                  AND pr.defunct = 'N'
            )
        ";

    $params[] = $user_id;
  }


  // ============================================================
  // 검색어
  // ============================================================

  if ($keyword_raw !== '') {

    $keyword = '%' . $keyword_raw . '%';

    $where[] = "
            (
                CAST(p.problem_id AS CHAR) LIKE ?
                OR p.title LIKE ?
                OR p.description LIKE ?
                OR p.source LIKE ?
            )
        ";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
  }


  $where_sql = count($where) > 0
    ? ' WHERE ' . implode(' AND ', $where)
    : '';


  // ============================================================
  // 전체 개수
  // ============================================================

  $count_sql = "
        SELECT COUNT(*) AS ids
        FROM problem p
        $where_sql
    ";

  $count_result = pdo_query(
    $count_sql,
    ...$params
  );

  $ids = intval($count_result[0]['ids']);


  // ============================================================
  // 페이지 계산
  // ============================================================

  $idsperpage = 50;

  $pages = max(
    1,
    intval(
      ceil(
        $ids / $idsperpage
      )
    )
  );

  $page = isset($_GET['page'])
    ? max(1, intval($_GET['page']))
    : 1;

  if ($page > $pages) {
    $page = $pages;
  }

  $pagesperframe = 5;

  $frame = intval(
    ceil(
      $page / $pagesperframe
    )
  );

  $spage =
    ($frame - 1)
    * $pagesperframe
    + 1;

  $epage = min(
    $spage + $pagesperframe - 1,
    $pages
  );

  $sid =
    ($page - 1)
    * $idsperpage;


  // ============================================================
  // 문제 목록
  // ============================================================

  $sql = "
        SELECT
            p.problem_id,
            p.title,
            p.accepted,
            p.in_date,
            p.defunct,
            p.allow_reuse,
            p.creator,
            p.copied_from,
            p.is_archived
        FROM problem p
        $where_sql
        ORDER BY p.problem_id DESC
        LIMIT $sid, $idsperpage
    ";

  $result = pdo_query(
    $sql,
    ...$params
  );


  // ============================================================
  // 페이지네이션 URL
  // ============================================================

  $pagination_params = array();

  if ($show_archived) {
    $pagination_params['archived'] = '1';
  }

  if (!$show_my) {
    $pagination_params['scope'] = $scope;
  }

  if ($keyword_raw !== '') {
    $pagination_params['keyword'] = $keyword_raw;
  }

  $problem_page_url = function ($target_page) use ($pagination_params) {

    $params = $pagination_params;
    $params['page'] = $target_page;

    return
      'problem_list.php?' .
      http_build_query($params);
  };

  $prev_page = ($page > 1)
    ? $page - 1
    : 1;

  $next_page = ($page < $pages)
    ? $page + 1
    : $pages;
  ?>


  <!-- ============================================================
         검색 / 필터
         ============================================================ -->

  <div class="admin-card admin-filter-card">

    <form
      action="problem_list.php"
      method="get"
      class="admin-search-form">

      <?php
      if (!$show_my) {
      ?>
        <input
          type="hidden"
          name="scope"
          value="<?php echo $scope; ?>">
      <?php
      }
      ?>

      <?php if ($show_archived) { ?>
        <input type="hidden" name="archived" value="1">
      <?php } ?>

      <div class="admin-search-input-wrap">

        <input
          type="text"
          name="keyword"
          class="admin-search-input"
          value="<?php
                  echo htmlspecialchars(
                    $keyword_raw,
                    ENT_QUOTES,
                    'UTF-8'
                  );
                  ?>"
          placeholder="문제 번호, 제목, 설명, 출처 검색">

        <button
          type="submit"
          class="admin-btn admin-btn-primary">
          검색
        </button>

      </div>

    </form>


    <div class="admin-filter-tabs">
      <?php foreach (array('' => '내가 만든 문제', 'shared' => '공유받은 문제', 'all' => '전체 문제') as $key => $label) {
        $query = http_build_query(array_filter(array(
          'scope' => $key, 'archived' => $show_archived && $key !== 'shared' ? '1' : ''
        )));
      ?>
        <a
          class="admin-filter-tab<?php echo $key === $scope ? ' active' : ''; ?>"
          href="problem_list.php<?php echo $query !== '' ? '?' . htmlspecialchars($query, ENT_QUOTES, 'UTF-8') : ''; ?>"><?php echo $label; ?></a>
      <?php } ?>
    </div>

    <?php // 다른 교사가 보관한 문제는 공유받을 수 없다. ?>
    <?php if ($scope !== 'shared') { ?>
    <div class="admin-filter-tabs">
      <a
        class="admin-filter-tab <?php echo !$show_archived ? 'active' : ''; ?>"
        href="problem_list.php<?php echo !$show_my ? '?scope=all' : ''; ?>">
        일반 목록
      </a>

      <a
        class="admin-filter-tab <?php echo $show_archived ? 'active' : ''; ?>"
        href="problem_list.php?archived=1<?php echo !$show_my ? '&amp;scope=all' : ''; ?>">
        보관 목록
      </a>
    </div>
    <?php } ?>

  </div>


  <!-- ============================================================
         문제 목록
         ============================================================ -->

  <div class="admin-card admin-table-card">

    <?php
    if ($can_select_problems) {
    ?>

      <form
        id="problem-selection-form"
        method="post"
        action="contest_add.php">

        <div class="admin-csrf-fields">

          <?php
          require(
            __DIR__ .
            "/../include/set_post_key.php"
          );
          ?>

        </div>

        <input
          type="hidden"
          name="keyword"
          value="<?php
                  echo htmlspecialchars(
                    $keyword_raw,
                    ENT_QUOTES,
                    'UTF-8'
                  );
                  ?>">

        <div class="admin-bulk-actions">

          <span class="admin-bulk-label">
            선택한 문제
          </span>

          <?php
          if ($can_create_contest_from_problems) {
          ?>

            <button
              type="submit"
              name="problem2contest"
              class="admin-btn admin-btn-secondary">
              새 대회 만들기
            </button>

          <?php
          }

          if ($can_create_notice_from_problems) {
          ?>

            <button
              type="submit"
              name="problem2notice"
              value="1"
              formaction="news_add_page.php"
              class="admin-btn admin-btn-secondary">
              선택 문제로 공지 작성
            </button>

          <?php
          }
          ?>

        </div>

      </form>

    <?php
    }
    ?>


    <!-- 페이지네이션 : 목록 위 / 가운데 정렬 -->
    <div class="admin-pagination-wrap">

      <div class="admin-pagination-info">
        전체 <?php echo number_format($ids); ?>개
        ·
        <?php echo $page; ?> / <?php echo $pages; ?> 페이지
      </div>

      <?php
      if ($pages > 1) {
      ?>

        <nav
          class="admin-pagination"
          aria-label="문제 목록 페이지">

          <a
            class="admin-page-link <?php
                                    echo $page <= 1
                                      ? 'disabled'
                                      : '';
                                    ?>"
            href="<?php
                  echo htmlspecialchars(
                    $problem_page_url(1),
                    ENT_QUOTES,
                    'UTF-8'
                  );
                  ?>"
            title="첫 페이지">
            «
          </a>


          <a
            class="admin-page-link <?php
                                    echo $page <= 1
                                      ? 'disabled'
                                      : '';
                                    ?>"
            href="<?php
                  echo htmlspecialchars(
                    $problem_page_url($prev_page),
                    ENT_QUOTES,
                    'UTF-8'
                  );
                  ?>"
            title="이전 페이지">
            ‹
          </a>


          <?php
          for ($i = $spage; $i <= $epage; $i++) {
          ?>

            <a
              class="admin-page-link <?php
                                      echo $page === $i
                                        ? 'active'
                                        : '';
                                      ?>"
              href="<?php
                    echo htmlspecialchars(
                      $problem_page_url($i),
                      ENT_QUOTES,
                      'UTF-8'
                    );
                    ?>">
              <?php echo $i; ?>
            </a>

          <?php
          }
          ?>


          <a
            class="admin-page-link <?php
                                    echo $page >= $pages
                                      ? 'disabled'
                                      : '';
                                    ?>"
            href="<?php
                  echo htmlspecialchars(
                    $problem_page_url($next_page),
                    ENT_QUOTES,
                    'UTF-8'
                  );
                  ?>"
            title="다음 페이지">
            ›
          </a>


          <a
            class="admin-page-link <?php
                                    echo $page >= $pages
                                      ? 'disabled'
                                      : '';
                                    ?>"
            href="<?php
                  echo htmlspecialchars(
                    $problem_page_url($pages),
                    ENT_QUOTES,
                    'UTF-8'
                  );
                  ?>"
            title="마지막 페이지">
            »
          </a>

        </nav>

      <?php
      }
      ?>

    </div>


    <div class="admin-table-wrap">

      <table class="admin-table problem-list">

        <thead>

          <tr>

            <?php
            if ($can_select_problems) {
            ?>

              <th class="admin-col-check">

                <input
                  type="checkbox"
                  aria-label="현재 페이지 문제 전체 선택"
                  onchange="
        var checked = this.checked;

        document
          .querySelectorAll(
            'input[name=&quot;pid[]&quot;][form=&quot;problem-selection-form&quot;]'
          )
          .forEach(function (input) {
            input.checked = checked;
          });
      ">

              </th>

            <?php
            }
            ?>

            <th class="admin-col-id">
              번호
            </th>

            <th class="problem-wide">
              제목
            </th>

            <th class="admin-col-small">
              AC
            </th>

            <th class="admin-col-date">
              등록일
            </th>

            <?php if (!$show_archived) { ?>
              <th>회원 공개</th>
              <th>교사 공유</th>
            <?php } ?>

            <th class="admin-col-manage">
              관리
            </th>

          </tr>

        </thead>

        <tbody>

          <?php
          if (count($result) === 0) {
          ?>

            <tr>
              <td
                colspan="<?php
                          echo 5 + ($can_select_problems ? 1 : 0) + ($show_archived ? 0 : 2);
                          echo $can_select_problems
                            ? 8
                            : 7;
                          ?>"
                style="padding: 32px 16px; color: #7b8797;">
                표시할 문제가 없습니다.
              </td>
            </tr>

            <?php
          } else {

            foreach ($result as $row) {

              $pid = intval($row['problem_id']);

              $can_manage_problem =
                oj_can_manage_problem($pid);
            ?>

              <tr>

                <?php
                if ($can_select_problems) {
                ?>

                  <td class="admin-col-check">

                    <input
                      type="checkbox"
                      name="pid[]"
                      value="<?php echo $pid; ?>"
                      form="problem-selection-form"
                      aria-label="<?php echo $pid; ?>번 문제 선택">

                  </td>

                <?php
                }
                ?>


                <td class="admin-col-id">
                  <?php echo $pid; ?>
                </td>


                <td class="problem-wide">

                  <a
                    href="../problem.php?id=<?php
                                            echo $pid;
                                            ?>">
                    <?php
                    echo htmlspecialchars(
                      $row['title'],
                      ENT_QUOTES,
                      'UTF-8'
                    );
                    ?>
                  </a>
                  <div class="problem-dim"><?php
                    echo htmlspecialchars((string)$row['creator'], ENT_QUOTES, 'UTF-8');
                    if ($row['copied_from'] !== null) {
                      echo ((string)$row['creator'] !== '' ? ', ' : '') . '원본 ' . intval($row['copied_from']) . '번';
                    }
                  ?></div>

                </td>


                <td>
                  <?php
                  echo intval(
                    $row['accepted']
                  );
                  ?>
                </td>


                <td>
                  <?php
                  echo htmlspecialchars(
                    substr((string)$row['in_date'], 0, 10),
                    ENT_QUOTES,
                    'UTF-8'
                  );
                  ?>
                </td>


                <?php
                if (!$show_archived) {
                  foreach (array(
                    'visible' => $row['defunct'] === 'N',
                    'shared' => intval($row['allow_reuse']) === 1
                  ) as $name => $on) {
                    echo '<td>';
                    if ($can_manage_problem) {
                      problem_switch_form('problem_switch.php', $problem_token, array(
                        'problem_id' => $pid, 'scope' => $scope, 'keyword' => $keyword_raw, 'page' => $page
                      ), $row['title'], $name, $on);
                    } else {
                      problem_state_badge($name, $on);
                    }
                    echo '</td>';
                  }
                }
                ?>


                <!-- 관리 -->
                <td class="admin-manage-cell">

                  <?php
                  if ($can_manage_problem) {
                  ?>

                    <div class="admin-row-actions">

                      <a
                        class="admin-row-action"
                        href="problem_edit.php?id=<?php echo $pid; ?>">
                        수정
                      </a>

                      <a
                        class="admin-row-action"
                        href="problem_testdata.php?id=<?php echo $pid; ?>">
                        테스트 데이터
                      </a>
                      <button
                        type="submit"
                        class="admin-row-action"
                        form="problem-archive-form"
                        name="archive_change"
                        value="<?php
                          echo ($show_archived ? 'restore:' : 'archive:') .
                            (int)$pid;
                        ?>">
                        <?php echo $show_archived ? '복원' : '보관'; ?>
                      </button>

                      <?php // 되돌릴 수 없으므로 먼저 보관한 문제에서만 보인다. ?>
                      <?php if ($show_archived) { ?>
                      <a
                        class="admin-row-action"
                        href="problem_delete.php?id=<?php
                          echo (int)$pid;
                        ?><?php
                          echo $show_my ? '' : '&amp;scope=all';
                          echo $show_archived ? '&amp;archived=1' : '';
                        ?>">
                        영구 삭제
                      </a>
                      <?php } ?>

                    </div>

                  <?php
                  }

                  // 공유된 문제는 원본을 고치지 않고 내 문제로 복사해서 고친다.
                  if (
                    !$show_archived &&
                    intval($row['allow_reuse']) === 1 &&
                    oj_can_create_admin_problems() &&
                    (!$can_manage_problem || !$show_my)
                  ) {
                  ?>
                    <form class="problem-switch problem-inline" method="post" action="problem_copy.php"
                          data-problem-copy="<?php echo htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8'); ?>">
                      <?php echo $problem_token; ?>
                      <input type="hidden" name="problem_id" value="<?php echo $pid; ?>">
                      <button type="submit" class="admin-row-action"
                              aria-label="<?php echo htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8'); ?> 복사해서 고치기">복사해서 고치기</button>
                    </form>
                  <?php
                  } elseif (!$can_manage_problem) {
                    echo '--';
                  }
                  ?>

                </td>

              </tr>

          <?php
            }
          }
          ?>

        </tbody>

      </table>

    </div>


    <form
      id="problem-archive-form"
      method="post"
      action="problem_archive.php"
      hidden>

      <?php
      require __DIR__ . '/../include/set_post_key.php';
      ?>

      <input
        type="hidden"
        name="return_scope"
        value="<?php echo $show_my ? '' : 'all'; ?>">

      <input
        type="hidden"
        name="return_archived"
        value="<?php echo $show_archived ? '1' : '0'; ?>">
    </form>
  </div>

</div>

<script src="/template/syzoj/js/problem-switch.js?v=2" defer></script>
<?php
require_once __DIR__ . '/admin-layout-end.php';
