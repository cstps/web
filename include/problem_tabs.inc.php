<?php

/**
 * 문제 관리 화면 위쪽의 공통 탭: 코딩 문제, 그림 문제, 데이터·AI 문제.
 * 볼 수 있는 화면만 돌려준다. permission_functions.inc.php를 먼저 불러온 뒤 사용한다.
 *
 * $can_manage_course_problems: 관리자이거나 수업 담당 교사인지 (simulation_problem_can_create()의 결과)
 */
function problem_tabs($can_manage_course_problems)
{
    $tabs = array();

    if (function_exists('oj_can_view_admin_problems') && oj_can_view_admin_problems()) {
        $tabs['coding'] = array('/admin/problem_list.php', '코딩 문제');
    }
    if ($can_manage_course_problems) {
        $tabs['drawing'] = array('/admin/simulation_problem_list.php', '그림 문제');
        $tabs['notebook'] = array('/admin/notebook_problem_manage.php', '데이터·AI 문제');
    }

    return $tabs;
}

// 관리자 화면(admin.css)의 탭
function problem_tabs_admin($active)
{
    global $admin_can_manage_simulation_problems;

    echo '<nav class="admin-filter-tabs" style="margin-bottom:16px" aria-label="문제 종류">';
    foreach (problem_tabs(($admin_can_manage_simulation_problems ?? false) === true) as $key => $tab) {
        echo '<a class="admin-filter-tab' . ($key === $active ? ' active" aria-current="page' : '') .
            '" href="' . $tab[0] . '">' . $tab[1] . '</a>';
    }
    echo '</nav>';
}
