<?php

/**
 * 인공지능 도구(시뮬레이터) 목록. 도구 화면(/tools/)에서 분야별로 보여 준다.
 * icon은 Semantic UI 아이콘 이름이다.
 * 시뮬레이터를 추가하면 이 목록과 ai-sim/index.html에 함께 넣는다.
 */

return [
    [
        'title' => '데이터와 회귀',
        'items' => [
            ['url' => '/ai-sim/outlier.html', 'icon' => 'crosshairs', 'title' => '이상한 값과 상관계수', 'description' => '점 하나를 끌어 움직이며 평균과 상관계수가 얼마나 바뀌는지 봅니다.'],
            ['url' => '/ai-sim/regression.html', 'icon' => 'chart line', 'title' => '선형 회귀', 'description' => '점들에 가장 잘 맞는 직선을 손으로 맞추고, 컴퓨터가 스스로 찾는 모습도 봅니다.'],
            ['url' => '/ai-sim/overfit.html', 'icon' => 'exclamation triangle', 'title' => '과적합', 'description' => '곡선을 복잡하게 만들면 훈련 점은 외우지만 새 점은 틀리는 까닭을 봅니다.'],
        ],
    ],
    [
        'title' => '분류와 군집',
        'items' => [
            ['url' => '/ai-sim/classify.html', 'icon' => 'sitemap', 'title' => '결정트리와 최근접 이웃', 'description' => '점을 찍으면 결정트리와 최근접 이웃이 바탕을 어떻게 나누는지 보여 줍니다.'],
            ['url' => '/ai-sim/threshold.html', 'icon' => 'filter', 'title' => '정밀도와 재현율', 'description' => '양성이라고 할 기준을 옮기며 놓친 것과 잘못 고른 것을 셉니다.'],
            ['url' => '/ai-sim/kmeans.html', 'icon' => 'object group', 'title' => 'k-평균 군집', 'description' => '가까운 중심에 넣고 중심을 옮기는 일을 한 단계씩 따라갑니다.'],
        ],
    ],
    [
        'title' => '인공신경망',
        'items' => [
            ['url' => '/ai-sim/perceptron.html', 'icon' => 'dot circle', 'title' => '퍼셉트론', 'description' => '가중치와 편향을 움직여 1과 0을 직선 하나로 나눕니다.'],
            ['url' => '/ai-sim/network.html', 'icon' => 'share alternate', 'title' => '은닉층과 신경망', 'description' => '은닉 노드를 늘리며 신경망이 휘어진 경계를 배우는 모습을 봅니다.'],
            ['url' => '/ai-sim/forward.html', 'icon' => 'arrow right', 'title' => '순전파와 소프트맥스', 'description' => '단맛과 아삭함이 확률로 바뀌기까지의 계산을 노드마다 눌러 봅니다.'],
            ['url' => '/ai-sim/gradient.html', 'icon' => 'level down alternate', 'title' => '경사 하강법', 'description' => '학습률을 바꾸며 손실이 가장 작은 곳으로 내려갑니다.'],
        ],
    ],
    [
        'title' => '그림과 글을 다루는 신경망',
        'items' => [
            ['url' => '/ai-sim/digit.html', 'icon' => 'pencil alternate', 'title' => '손 글씨 숫자 맞히기', 'description' => '손가락으로 숫자를 그리면 신경망이 무슨 숫자인지 맞힙니다.'],
            ['url' => '/ai-sim/convolution.html', 'icon' => 'th', 'title' => '합성곱 필터', 'description' => '작은 필터가 그림을 훑으며 윤곽을 찾는 계산을 봅니다.'],
            ['url' => '/ai-sim/nextword.html', 'icon' => 'comment alternate', 'title' => '다음 단어 맞히기', 'description' => '앞말을 보고 다음 말을 확률로 골라 새 문장을 만듭니다.'],
        ],
    ],
    [
        'title' => '탐색과 인공지능 윤리',
        'items' => [
            ['url' => '/ai-sim/search.html', 'icon' => 'map signs', 'title' => '길 찾기 탐색', 'description' => '같은 지도에서 네 가지 방법이 길을 찾아 퍼져 나가는 모습을 비교합니다.'],
            ['url' => '/ai-sim/puzzle8.html', 'icon' => 'puzzle piece', 'title' => '8퍼즐', 'description' => '숫자를 밀어 직접 풀어 보고, 컴퓨터가 상태를 몇 개나 살펴보는지 비교합니다.'],
            ['url' => '/ai-sim/nqueen.html', 'icon' => 'chess queen', 'title' => 'N-Queen', 'description' => '서로 잡을 수 없게 퀸을 놓으며, 막히면 되돌아가는 탐색을 한 단계씩 봅니다.'],
            ['url' => '/ai-sim/tictactoe.html', 'icon' => 'hashtag', 'title' => '틱택토', 'description' => '인공지능이 내다보는 수를 바꾸며 겨루고, 끝까지 내다보는 상대를 이길 수 있는지 봅니다.'],
            ['url' => '/ai-sim/fairness.html', 'icon' => 'balance scale', 'title' => '인공지능의 공정성', 'description' => '훈련 자료에 누가 얼마나 들어 있는지에 따라 누구에게 잘 맞는지가 달라집니다.'],
        ],
    ],
];
