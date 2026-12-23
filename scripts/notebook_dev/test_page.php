<?php
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>DS-2 분리 실행 검사</title>
<style>
body { font: 16px/1.6 sans-serif; max-width: 860px; margin: 32px auto; padding: 0 16px; color: #222; }
table { border-collapse: collapse; width: 100%; }
th { white-space: nowrap; }
td, th { border-bottom: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; }
td:last-child { overflow-wrap: anywhere; font-size: 14px; }
td:nth-child(2) { white-space: nowrap; }
.ok { color: #176b2c; font-weight: bold; } .bad { color: #b00020; font-weight: bold; }
textarea { width: 100%; height: 110px; font: 16px/1.5 monospace; box-sizing: border-box; }
pre { background: #f5f5f5; padding: 12px; min-height: 48px; white-space: pre-wrap; overflow-wrap: anywhere; }
button { font-size: 16px; padding: 10px 18px; min-height: 44px; }
</style>
</head>
<body>
<h1>DS-2 분리 실행 검사</h1>
<p>상태: <strong id="state">-</strong></p>
<p id="device" style="font-size: 14px; overflow-wrap: anywhere"></p>
<p><button id="check">전체 검사</button> <strong id="summary"></strong></p>
<table><thead><tr><th>검사</th><th>결과</th><th>내용</th></tr></thead><tbody id="rows"></tbody></table>
<h2>직접 실행</h2>
<textarea id="code" spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off">import pandas as pd
print("안녕하세요")
pd.DataFrame({"이름": ["가", "나"], "점수": [90, 85]})</textarea>
<p><button id="run">실행</button> <button id="stop">중지</button> <button id="restart">재시작</button></p>
<pre id="out"></pre>
<script src="/template/syzoj/js/notebook-runtime.js"></script>
<script>
(function () {
    "use strict";
    const $ = function (id) { return document.getElementById(id); };
    const labels = { starting: "시작 중", idle: "준비됨", loading: "패키지 준비 중", running: "실행 중", failed: "실패" };
    let state = "", detail = {}, waiters = [];
    const opened = performance.now();
    $("device").textContent = "화면 " + innerWidth + "×" + innerHeight + ", " + navigator.userAgent;

    const runtime = createNotebookRuntime({
        container: document.body,
        onState: function (next, info) {
            if (next === "idle" && !state.match(/idle|running|loading/) && !$("device").dataset.done) {
                $("device").dataset.done = "1";
                $("device").textContent = "첫 준비 " + ((performance.now() - opened) / 1000).toFixed(1) + "초, " + $("device").textContent;
            }
            state = next; detail = info;
            $("state").textContent = labels[next] + (next === "idle"
                ? " (Pyodide " + info.version + ", " + (info.softInterrupt ? "변수 유지 중지" : "재시작 방식 중지") + ")"
                : next === "failed" ? ": " + info.message : "");
            waiters = waiters.filter(function (w) {
                if (next === w.state || next === "failed") { w.resolve(); return false; }
                return true;
            });
        }
    });
    const until = function (name) {
        return state === name ? Promise.resolve()
            : new Promise(function (resolve) { waiters.push({ state: name, resolve: resolve }); });
    };
    const wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };

    const REGRESSION = [
        "import pandas as pd",
        "from sklearn.linear_model import LinearRegression",
        "from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score",
        "df = pd.DataFrame({'Hours': [2.5,5.1,3.2,8.5,3.5,1.5,9.2,5.5,8.3,2.7,7.7,5.9,4.5,3.3,1.1,8.9,2.5,1.9,6.1,7.4,2.7,4.8,3.8,6.9,7.8],",
        "  'Scores': [21,47,27,75,30,20,88,60,81,25,85,62,41,42,17,95,30,24,67,69,30,54,35,76,86]})",
        "model = LinearRegression().fit(df[['Hours']], df['Scores'])",
        "pred = model.predict(df[['Hours']])",
        "mse = mean_squared_error(df['Scores'], pred)",
        "print(*[f'{v:.2f}' for v in (model.coef_[0], model.intercept_)], f\"{r2_score(df['Scores'], pred):.3f}\",",
        "      *[f'{v:.2f}' for v in (mean_absolute_error(df['Scores'], pred), mse, mse ** 0.5)])"
    ].join("\n");

    const FETCH = function (url) {
        return "from js import fetch\ntry:\n    r = await fetch('" + url + "')\n    print('접속됨', r.status)\n" +
            "except Exception:\n    print('차단')";
    };

    // 교과서에서 가장 큰 표(축구 선수 17,660행)와 비슷한 크기. 휴대기기의 메모리 한도를 확인한다.
    const LARGE = [
        "import time, numpy as np, pandas as pd, seaborn as sns, matplotlib.pyplot as plt",
        "from sklearn.model_selection import train_test_split",
        "from sklearn.linear_model import LinearRegression",
        "from sklearn.tree import DecisionTreeRegressor",
        "from sklearn.neighbors import KNeighborsRegressor",
        "t = time.perf_counter()",
        "rng = np.random.default_rng(0)",
        "big = pd.DataFrame(rng.normal(size=(17660, 24)), columns=[f'c{i}' for i in range(24)])",
        "big['y'] = big['c0'] * 3 + big['c1'] ** 2",
        "a, b, c, d = train_test_split(big[['c0', 'c1', 'c2']], big['y'], test_size=0.3, random_state=0)",
        "scores = [m.fit(a, c).score(b, d) for m in (LinearRegression(), DecisionTreeRegressor(random_state=0), KNeighborsRegressor(5))]",
        "sns.regplot(x=big['c0'], y=big['y'], scatter_kws={'s': 4}); plt.savefig('big.png'); plt.close('all')",
        "print(len(scores), f'{time.perf_counter() - t:.1f}초')"
    ].join("\n");

    async function go(code, name) {
        let out = "";
        const r = await runtime.run(code, { name: name || "<검사>", onOutput: function (s, t) { out += t; } });
        r.out = out.trim();
        return r;
    }

    const checks = [
        ["Python 계산", async function () {
            const r = await go("sum(range(1000000))"); return [r.result === "499999500000", r.result];
        }],
        ["교과서 회귀 수치 (121~123쪽)", async function () {
            const r = await go(REGRESSION);
            return [r.out === "9.78 2.48 0.953 4.97 28.88 5.37", r.out || r.error];
        }],
        ["셀 사이 변수 유지", async function () {
            const r = await go("len(df)"); return [r.result === "25", r.result || r.error];
        }],
        ["CP949 CSV와 Excel", async function () {
            const r = await go("import openpyxl\nd = pd.DataFrame({'지점': ['서울', '제주'], '기온': [12.8, None]})\n" +
                "d.to_csv('k.csv', index=False, encoding='cp949'); d.to_excel('k.xlsx', index=False)\n" +
                "pd.read_csv('k.csv', encoding='cp949').equals(d) and pd.read_excel('k.xlsx').equals(d)");
            return [r.result === "True", r.result || r.error];
        }],
        ["오류 줄 번호 표시", async function () {
            const r = await go("a = 1\nb = a / 0", "<셀 7>");
            return [r.status === "error" && /"<셀 7>", line 2/.test(r.error) && !/_pyodide/.test(r.error), r.error];
        }],
        ["문법 오류 표시", async function () {
            const r = await go("for i in range(3)\n    print(i)", "<셀 8>");
            return [r.status === "error" && /SyntaxError/.test(r.error) && !/_pyodide/.test(r.error), r.error];
        }],
        ["부모 화면·쿠키 접근 차단", async function () {
            const r = await go("import js\n[hasattr(js, n) for n in ('document', 'parent', 'localStorage')], str(js.self.origin)");
            return [r.result === "([False, False, False], 'null')", r.result || r.error];
        }],
        ["이 사이트의 다른 주소 차단", async function () {
            const r = await go(FETCH(location.origin + "/")); return [r.out === "차단", r.out || r.error];
        }],
        ["운영 주소 차단", async function () {
            const r = await go(FETCH("https://1024.kr/")); return [r.out === "차단", r.out || r.error];
        }],
        ["수업 규모 자료 (17,660행, 모델 3종, 그래프)", async function () {
            const r = await go(LARGE); return [r.status === "ok" && /^3 /.test(r.out), r.out || r.error];
        }],
        ["긴 출력 제한", async function () {
            const r = await go("for i in range(100000): print('가나다라마바사')");
            return [r.status === "ok" && r.out.length < 210000 && /생략했습니다/.test(r.out), r.out.length + "자"];
        }],
        ["무한 반복 중지", async function () {
            const soft = detail.softInterrupt;
            const job = go("while True:\n    pass");
            await until("running"); await wait(500);
            const t = performance.now();
            runtime.interrupt();
            const r = await job;
            const ms = Math.round(performance.now() - t);
            return [r.status === (soft ? "interrupted" : "restarted") && ms < 2500, r.status + ", " + ms + "ms"];
        }],
        ["중지 후 변수", async function () {
            await until("idle");
            const r = await go("'df' in globals()");
            return [r.result === (detail.softInterrupt ? "True" : "False"), detail.softInterrupt ? "유지: " + r.result : "재시작되어 사라짐: " + r.result];
        }],
        ["재시작 후 변수 초기화", async function () {
            await go("x = 1"); runtime.restart(); await until("starting"); await until("idle");
            const r = await go("'x' in globals()"); return [r.result === "False", r.result];
        }]
    ];

    $("check").onclick = async function () {
        $("check").disabled = true; $("rows").textContent = ""; $("summary").textContent = "검사 중";
        let passed = 0;
        for (const item of checks) {
            let result;
            try { result = await item[1](); } catch (error) { result = [false, String(error)]; }
            if (result[0]) passed += 1;
            const row = $("rows").insertRow();
            row.insertCell().textContent = item[0];
            const mark = row.insertCell();
            mark.textContent = result[0] ? "통과" : "실패"; mark.className = result[0] ? "ok" : "bad";
            row.insertCell().textContent = String(result[1]).slice(0, 600);
        }
        $("summary").textContent = passed + " / " + checks.length + " 통과";
        $("check").disabled = false;
    };

    $("run").onclick = async function () {
        $("out").textContent = "";
        const add = function (t) { $("out").textContent += t; };
        try {
            const r = await runtime.run($("code").value, { name: "<직접 실행>", onOutput: function (s, t) { add(t); } });
            if (r.result !== null) add(r.result + "\n");
            if (r.error !== null) add(r.error);
            if (r.status !== "ok" && r.error === null) add("[" + (r.status === "restarted" ? "중지됨: 변수가 초기화되었습니다" : "중지됨") + "]");
        } catch (error) { add(String(error)); }
    };
    $("stop").onclick = runtime.interrupt;
    $("restart").onclick = runtime.restart;
})();
</script>
</body>
</html>
