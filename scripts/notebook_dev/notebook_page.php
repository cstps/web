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

$dev_example = ($_GET['example'] ?? '') === 'files' ? 'files' : 'regression';
$dev_files = array();

if ($dev_example === 'files') {
    // 시험용으로 만든 값이다. 실제 기상 관측 자료가 아니다.
    $dev_csv = "날짜,지점,평균기온,강수량\r\n";
    $dev_places = array('서울' => array(-2, 26), '강릉' => array(1, 25), '제주' => array(6, 27));
    foreach ($dev_places as $dev_place => $dev_range) {
        for ($dev_month = 1; $dev_month <= 12; $dev_month++) {
            $dev_wave = (1 - cos(($dev_month - 1) / 12 * 2 * M_PI)) / 2;
            $dev_temp = round($dev_range[0] + ($dev_range[1] - $dev_range[0]) * $dev_wave, 1);
            $dev_rain = round(20 + 180 * $dev_wave * $dev_wave, 1);
            $dev_missing = $dev_month === 4 && $dev_place === '강릉';
            $dev_csv .= sprintf(
                "2025-%02d,%s,%s,%s\r\n", $dev_month, $dev_place, $dev_missing ? '' : $dev_temp, $dev_rain
            );
        }
    }
    $dev_files[] = array(
        'name' => '기온_예시.csv',
        'url' => 'data:text/csv;base64,' . base64_encode(iconv('UTF-8', 'CP949', $dev_csv))
    );
    $dev_cells = array(
        $dev_markdown("# 파일 읽기와 그래프\n\n시험용으로 만든 기온 자료입니다. **실제 관측값이 아닙니다.**\n\n위의 `파일`을 누르면 수업 자료와 코드로 만든 파일이 보입니다."),
        $dev_markdown("## 1. CSV 읽기\n\n한글 Windows에서 만든 CSV는 `encoding=\"cp949\"`가 필요합니다."),
        $dev_code("import pandas as pd\n\ndf = pd.read_csv(\"기온_예시.csv\", encoding=\"cp949\")\ndf"),
        $dev_markdown("## 2. 결측치 확인하고 채우기"),
        $dev_code("print(df.isna().sum())\ndf[\"평균기온\"] = df[\"평균기온\"].interpolate()\ndf[df[\"날짜\"] == \"2025-04\"]"),
        $dev_markdown("## 3. 선 차트와 막대 차트"),
        $dev_code("import matplotlib.pyplot as plt\n\n표 = df.pivot(index=\"날짜\", columns=\"지점\", values=\"평균기온\")\n표.plot(marker=\"o\", figsize=(8, 4), title=\"월별 평균기온\")\nplt.ylabel(\"기온(°C)\")\nplt.show()\n\ndf.groupby(\"지점\")[\"강수량\"].sum().plot.bar(title=\"연간 강수량\", rot=0)"),
        $dev_markdown("## 4. 히트맵과 상자그림"),
        $dev_code("import seaborn as sns\n\nsns.set_theme()\nfig, ax = plt.subplots(1, 2, figsize=(11, 4))\nsns.heatmap(표.T, cmap=\"coolwarm\", ax=ax[0])\nax[0].set_title(\"지점별 기온 변화\")\nsns.boxplot(df, x=\"지점\", y=\"평균기온\", ax=ax[1])\nax[1].set_title(\"기온 분포\")"),
        $dev_markdown("## 5. Excel로 저장하기\n\n실행한 뒤 위의 `파일`에서 내려받을 수 있습니다."),
        $dev_code("표.round(1).to_excel(\"기온_정리.xlsx\")\npd.read_excel(\"기온_정리.xlsx\").head(3)")
    );
}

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

if (isset($dev_cells)) {
    $dev_notebook['cells'] = $dev_cells;
}

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Notebook 개발 시험</title>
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
    files: <?php echo json_encode($dev_files, JSON_HEX_TAG | JSON_HEX_AMP); ?>,
    content: JSON.parse(document.getElementById("content").textContent)
});
</script>
</body>
</html>
