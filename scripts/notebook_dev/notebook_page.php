<?php
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$dev_markdown = function ($source, $locked = true) {
    return array(
        'cell_type' => 'markdown', 'source' => $source,
        'metadata' => $locked ? array('editable' => false, 'deletable' => false) : new stdClass()
    );
};
$dev_code = function ($source, $locked = false) {
    return array(
        'cell_type' => 'code', 'source' => $source, 'execution_count' => null, 'outputs' => array(),
        'metadata' => $locked ? array('editable' => false, 'deletable' => false) : new stdClass()
    );
};

$dev_notebook = array(
    'nbformat' => 4, 'nbformat_minor' => 5, 'metadata' => new stdClass(),
    'cells' => array(
        $dev_markdown("# 공부 시간으로 점수 예측하기\n\n교과서 120~123쪽의 자료로 **단순 선형 회귀**를 해 봅시다.\n\n- 위에서부터 차례로 `실행`을 누릅니다.\n- 값을 바꾸고 다시 실행해도 됩니다.\n\n> 처음 실행할 때는 패키지를 받느라 시간이 조금 걸립니다."),
        $dev_markdown("## 1. 자료 준비"),
        $dev_code("import pandas as pd\n\ndf = pd.DataFrame({\n    \"Hours\": [2.5, 5.1, 3.2, 8.5, 3.5, 1.5, 9.2, 5.5, 8.3, 2.7, 7.7, 5.9, 4.5,\n              3.3, 1.1, 8.9, 2.5, 1.9, 6.1, 7.4, 2.7, 4.8, 3.8, 6.9, 7.8],\n    \"Scores\": [21, 47, 27, 75, 30, 20, 88, 60, 81, 25, 85, 62, 41,\n               42, 17, 95, 30, 24, 67, 69, 30, 54, 35, 76, 86],\n})\ndf.head()", true),
        $dev_markdown("## 2. 자료 살펴보기\n\n평균, 표준편차, 최솟값, 최댓값을 확인합니다."),
        $dev_code("print(\"학생 수:\", len(df))\ndf.describe().round(2)"),
        $dev_markdown("## 3. 회귀 모델 만들기"),
        $dev_code("from sklearn.linear_model import LinearRegression\n\nmodel = LinearRegression().fit(df[[\"Hours\"]], df[\"Scores\"])\nprint(f\"기울기: {model.coef_[0]:.2f}\")\nprint(f\"절편: {model.intercept_:.2f}\")\nprint(f\"결정계수: {model.score(df[['Hours']], df['Scores']):.3f}\")"),
        $dev_markdown("## 4. 점수 예측하기\n\n`시간`의 값을 바꿔 가며 실행해 보세요."),
        $dev_code("시간 = 6\n예측 = model.coef_[0] * 시간 + model.intercept_\nprint(f\"{시간}시간 공부하면 약 {예측:.1f}점\")"),
        $dev_markdown("## 5. 나의 해석\n\n이 칸을 편집해서 공부 시간과 점수의 관계를 두 문장으로 써 보세요.", false)
    )
);

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>DS-3 Notebook 화면</title>
<link rel="stylesheet" href="/template/syzoj/css/notebook.css">
<style>
body { margin: 0; font-family: -apple-system, "Apple SD Gothic Neo", "Malgun Gothic", "Noto Sans KR", sans-serif; }
main { max-width: 880px; margin: 0 auto; padding: 0 16px; }
</style>
</head>
<body>
<main id="notebook"></main>
<script type="application/json" id="content"><?php
echo json_encode($dev_notebook, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?></script>
<script src="/template/syzoj/js/vendor/notebook-editor/notebook-editor.min.js"></script>
<script src="/template/syzoj/js/notebook-runtime.js"></script>
<script src="/template/syzoj/js/notebook-markdown.js"></script>
<script src="/template/syzoj/js/notebook-view.js"></script>
<script>
window.notebook = createNotebook({
    root: document.getElementById("notebook"),
    content: JSON.parse(document.getElementById("content").textContent)
});
</script>
</body>
</html>
