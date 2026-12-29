/*
 * 그림 활동의 평가 화면. 시간, 시작 안내, 화면 이탈은 Notebook과 같은 notebook-exam.js가 맡고,
 * 여기서는 그림 활동의 제출과 연결한다.
 */
(function () {
    "use strict";

    const work = JSON.parse(document.getElementById("simulation-exam-data").textContent);
    const page = document.querySelector(".course-page");
    const root = document.getElementById("simulation-exam-root");
    const editor = document.getElementById("simulation-code");
    const form = document.getElementById("simulation-submit-form");
    const hooks = {};
    let lastSent = work.last_source;

    async function post(action, fields, keepalive) {
        const body = new FormData();
        const all = Object.assign({ action: action, token: work.token, activity_id: String(work.activity_id) }, fields);
        Object.keys(all).forEach(function (name) { body.append(name, all[name]); });
        let answer = null;
        try {
            const response = await fetch("/course_simulation_exam_work.php", {
                method: "POST", body: body, credentials: "same-origin", keepalive: keepalive === true
            });
            answer = await response.json();
        } catch (error) { /* 연결이 끊긴 경우 */ }
        if (answer && answer.ok === true) {
            if (hooks.time) hooks.time(answer.exam_left || 0);
            return answer;
        }
        const failure = new Error(answer && answer.message || "인터넷 연결이 끊겼습니다.");
        failure.reason = answer && answer.reason || "network";
        throw failure;
    }

    // 시간이 끝났을 때 마지막 코드를 제출한다. 마지막 제출과 같으면 다시 보내지 않는다.
    async function submit() {
        if (!form || !editor || !editor.value.trim() || editor.value === lastSent) return true;
        const body = new URLSearchParams(new FormData(form));
        const code = editor.value;
        body.set("source_code", code);
        try {
            const response = await fetch(form.action, {
                method: "POST", body: body, credentials: "same-origin", redirect: "manual"
            });
            // 제출에 성공하면 서버가 활동 화면으로 옮긴다. 실패하면 오류 화면을 그대로 돌려준다.
            if (response.type !== "opaqueredirect") return false;
        } catch (error) { return false; }
        lastSent = code;
        return true;
    }

    window.createNotebookExam({
        work: { exam: work.exam, can_submit: Boolean(form) },
        keeper: {
            post: post, submit: submit, hooks: hooks,
            stop: function () { window.dispatchEvent(new Event("simulation-exam-over")); },
            notice: function (text, buttons) {
                const box = document.createElement("div");
                box.className = "ui warning message";
                box.textContent = text + " ";
                buttons.forEach(function (item) {
                    const button = box.appendChild(document.createElement("button"));
                    button.type = "button";
                    button.className = "ui small button";
                    button.textContent = item[0];
                    button.addEventListener("click", item[1]);
                });
                page.prepend(box);
                box.scrollIntoView({ block: "center" });
            }
        },
        bar: page,
        root: root,
        alwaysSubmit: true,
        rules: ["평가 중에는 전에 쓴 코드가 보이지 않습니다. 평가가 끝나면 다시 보입니다."],
        finished: function () { location.href = work.course_url; }
    });

    if (!work.exam || work.exam.left <= 0) return;

    // 평가 중에는 Notebook과 같이 복사와 붙여넣기를 막는다.
    ["copy", "cut", "paste", "drop"].forEach(function (name) {
        window.addEventListener(name, function (event) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
    });

    // 제출하면서 화면이 다시 열리는 것은 이탈로 기록하지 않는다.
    window.addEventListener("submit", function (event) {
        if (event.target === form && !event.defaultPrevented) hooks.quiet();
    });
})();
