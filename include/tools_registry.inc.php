<?php

/**
 * 유틸리티 도구 목록
 *
 * 새 유틸리티를 추가할 때 이 배열에 항목을 추가한다.
 *
 * 필수 항목:
 * - id          : 도구 식별자
 * - url         : 도구 주소
 * - group       : 묶음. class(수업 운영), office(글, 숫자, 주소), explore(탐구와 체험)
 * - icon        : Semantic UI 아이콘
 * - title       : 기본 제목
 * - description : 도구 설명
 *
 * 선택 항목:
 * - message_var : 다국어 메시지 변수명
 */

return [
    [
        'id' => 'pc',
        'group' => 'office',
        'url' => '/tools/pc.php',
        'icon' => 'calculator',
        'title' => '한자리 합 계산기',
        'message_var' => 'MSG_POINTCHECK',
        'description' =>
            '입력한 숫자의 합을 실시간으로 계산하고 필요한 숫자 연산을 간편하게 처리합니다.',
    ],

    [
        'id' => 'charcount',
        'group' => 'office',
        'url' => '/tools/charcount.php',
        'icon' => 'font',
        'title' => '글자 수 세기',
        'message_var' => 'MSG_CHARCOUNT',
        'description' =>
            '공백 포함·제외 글자 수와 바이트 수, 단어 수를 실시간으로 확인합니다.',
    ],

    [
        'id' => 'seat_assign',
        'group' => 'class',
        'url' => '/tools/seat_assign.php',
        'icon' => 'users',
        'title' => '자리 배치',
        'message_var' => 'MSG_SEATASSIGN',
        'description' =>
            '학생들의 실습실 또는 시험 좌석을 무작위로 배치합니다.',
    ],

    [
        'id' => 'sadari',
        'group' => 'class',
        'url' => '/tools/sadari.php',
        'icon' => 'random',
        'title' => '사다리 타기',
        'message_var' => 'MSG_SADARI',
        'description' =>
            '발표 순서, 역할 배정, 팀 선택 등에 활용할 수 있는 사다리 도구입니다.',
    ],

    [
        'id' => 'shorturl',
        'group' => 'office',
        'url' => '/tools/shorturl.php',
        'icon' => 'linkify',
        'title' => '단축 URL 생성기',
        'description' =>
            '긴 웹 주소를 짧고 공유하기 쉬운 주소로 변환합니다.',
    ],

    [
        'id' => 'timer',
        'group' => 'class',
        'url' => '/tools/timer.php',
        'icon' => 'stopwatch',
        'title' => '수업용 타이머',
        'description' =>
            '실습, 발표, 활동 시간을 큰 화면으로 확인하고 관리할 수 있습니다.',
    ],

    [
        'id' => 'picker',
        'group' => 'class',
        'url' => '/tools/picker.php',
        'icon' => 'user',
        'title' => '랜덤 학생 추첨기',
        'description' =>
            '학생 번호나 이름을 입력해 무작위로 한 명을 선택합니다.',
    ],

    [
        'id' => 'humanbenchmark',
        'group' => 'explore',
        'url' => '/tools/humanbenchmark.php',
        'icon' => 'gamepad',
        'title' => '휴먼벤치마크',
        'description' =>
            '반응속도와 순서 기억, 숫자 기억 등 간단한 인지 테스트를 제공합니다.',
    ],

    'graph_explorer' => [
        'id' => 'graph_explorer',
        'group' => 'explore',
        'url' => '/tools/graph_explorer.php',
        'icon' => 'chart line',
        'title' => '함수 그래프 시각화',
        'description' => '다항, 유리, 무리, 삼각, 지수, 로그 등 10종 함수의 계수 변화에 따른 그래프 성질을 시각적으로 탐구합니다.',
    ],


    [
        'id' => 'wordcloud',
        'group' => 'class',
        'url' => '/tools/wordcloud.php',
        'icon' => 'cloud',
        'title' => '워드클라우드',
        'description' => '공유 코드를 만들고 학생 응답을 단어 구름으로 확인합니다.',
    ],

];
