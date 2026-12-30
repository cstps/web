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

/**
 * 목록에서 바로 바꾸는 스위치. $name: visible(회원 공개), shared(교사 공유)
 * 글자는 template/syzoj/js/problem-switch.js와 같아야 한다. $token은 이미 만든 HTML이다.
 */
function problem_switch_form($action, $token, array $hidden, $title, $name, $on)
{
    $words = $name === 'visible' ? array('비공개', '공개') : array('공유 안 함', '공유');
    $escape = static function ($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };

    echo '<form method="post" action="' . $escape($action) . '" class="problem-switch" data-problem-switch>' . $token;
    foreach (array('action' => 'switch', 'name' => $name, 'value' => $on ? 0 : 1) + $hidden as $key => $value) {
        echo '<input type="hidden" name="' . $escape($key) . '" value="' . $escape($value) . '">';
    }
    echo '<button type="submit" class="course-visibility-switch' . ($name === 'shared' ? ' is-share' : '') .
        '" role="switch" aria-checked="' . ($on ? 'true' : 'false') . '" aria-label="' . $escape($title) .
        ($name === 'visible' ? ' 회원 공개' : ' 교사 공유') . '">' . $words[$on ? 1 : 0] . '</button>' .
        '<span class="problem-switch-error" role="alert" hidden></span></form>';
}

// 바꿀 수 없는 사람에게 보이는 상태 표시
function problem_state_badge($name, $on)
{
    echo '<span class="admin-badge ' . ($on ? ($name === 'shared' ? 'problem-badge-share' : 'admin-badge-success') : 'admin-badge-muted') . '">' .
        ($name === 'shared' ? ($on ? '공유' : '공유 안 함') : ($on ? '공개' : '비공개')) . '</span>';
}
