/*
 * 데이터 시각화 활동의 평가 화면. 시간, 시작 안내, 화면 이탈은 Notebook과 같은 notebook-exam.js가 맡고,
 * 여기서는 codap-page.js의 저장, 제출과 연결한다.
 */
(function () {
    "use strict";

    const page = window.codapPage;
    const data = page.data;
    const back = document.querySelector(".top a.button").href;

    async function post(action, fields, keepalive) {
        const body = new FormData();
        const all = Object.assign({ action: action, token: data.token, activity_id: String(data.activity_id) }, fields);
        Object.keys(all).forEach(function (name) { body.append(name, all[name]); });
        let answer = null;
        try {
            const response = await fetch("course_codap_work.php", {
                method: "POST", body: body, credentials: "same-origin", keepalive: keepalive === true
            });
            answer = await response.json();
        } catch (error) { /* 연결이 끊긴 경우 */ }
        if (answer && answer.ok === true) {
            if (page.hooks.time) page.hooks.time(answer.exam_left || 0);
            return answer;
        }
        const failure = new Error(answer && answer.message || "인터넷 연결이 끊겼습니다.");
        failure.reason = answer && answer.reason || "network";
        throw failure;
    }

    window.createNotebookExam({
        work: { exam: data.exam, can_submit: data.can_submit },
        keeper: {
            post: post, submit: page.submitLast, hooks: page.hooks, stop: page.halt,
            // 이 화면을 연 뒤 평가가 시작된 경우: 하던 작업을 저장하고 멈춘다.
            notice: async function (text, buttons) {
                await page.save();
                page.halt("저장을 멈췄습니다.");
                page.notice(text, buttons);
            }
        },
        bar: document.body,
        root: document.querySelector(".work-area"),
        hide: function (hidden) { document.body.classList.toggle("exam-waiting", hidden); },
        frame: true,
        alwaysSubmit: true,
        clipboard: "답 칸에서는 복사와 붙여넣기를 사용할 수 없습니다.",
        rules: ["평가 중에는 전에 만든 그래프와 답이 보이지 않습니다. 평가가 끝나면 다시 보입니다."],
        finished: function () { location.href = back; }
    });

    if (data.exam.left <= 0) return;

    ["copy", "cut", "paste", "drop"].forEach(function (name) {
        window.addEventListener(name, function (event) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
    });
})();
