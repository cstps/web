/* 교사용 평가 관리 (course_notebook_exam.php 전용) */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const data = JSON.parse($("notebook-data").textContent);
    const EVERY_MS = 10000;
    // 그림과 시각화는 평가 중의 작업을 따로 저장한다.
    const separate = data.type !== "notebook";
    const form = $("nb-exam-form");
    const opened = new Set();       // 이탈 기록을 펼쳐 둔 학생
    let endsAt = 0;

    function add(parent, name, className, text) {
        const node = document.createElement(name);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return parent.appendChild(node);
    }

    function span(seconds) {
        return seconds < 60 ? seconds + "초" : Math.floor(seconds / 60) + "분 " + seconds % 60 + "초";
    }

    function link(cell, label, url) {
        const node = add(cell, "a", "nb-button", label);
        node.href = url;
        node.target = "_blank";
        node.rel = "noopener";
    }

    function paintClock() {
        if (!form) return;
        const left = Math.max(0, Math.round((endsAt - Date.now()) / 1000));
        const exam = data.state.exam;
        $("nb-exam-state").textContent = left > 0
            ? "평가 중, 남은 시간 " + span(left) + " (" + exam.ends_at.slice(11, 16) + "까지)"
            : exam.ends_at ? "평가가 끝났습니다. (" + exam.ends_at.slice(5, 16) + ")" : "아직 시작하지 않았습니다.";
        $("nb-exam-start").textContent = left > 0 ? "이 시간으로 바꾸기" : exam.ends_at ? "다시 시작" : "평가 시작";
        $("nb-exam-end").hidden = left <= 0;
        if (separate) {
            $("nb-exam-start").textContent = left > 0 ? "이 시간으로 바꾸기" : exam.ends_at ? "새로 시작" : "평가 시작";
            $("nb-exam-resume").hidden = left > 0 || !exam.ends_at;
            const closed = exam.exists && exam.only_open;
            $("nb-exam-gate").hidden = left > 0;
            $("nb-exam-gate").textContent = closed ? "학생에게 다시 열기" : "시작 전까지 닫아 두기";
            if (left <= 0) $("nb-exam-state").textContent += !closed ? " 지금은 학생이 열 수 있습니다."
                : exam.released ? " 점수를 공개했으므로 학생이 볼 수 있습니다." : " 지금은 학생이 열 수 없습니다.";
        }
    }

    function paintLeaves(cell, student) {
        const list = student.leaves;
        const counted = list.filter(function (item) { return !item.after; });
        if (!list.length) { cell.textContent = student.started ? "없음" : ""; return; }
        const away = counted.some(function (item) { return item.away; }) && Date.now() < endsAt;
        const box = add(cell, "details");
        box.open = opened.has(student.id);
        box.addEventListener("toggle", function () { opened[box.open ? "add" : "delete"](student.id); });
        const total = counted.reduce(function (sum, item) { return sum + item.seconds; }, 0);
        add(box, "summary", counted.length ? "nb-class-error" : "",
            counted.length ? counted.length + "번, " + span(total) + (away ? ", 지금 나가 있음" : "") : "제출 뒤에만");
        const rows = add(box, "ul", "nb-leaves");
        list.forEach(function (item) {
            add(rows, "li", item.after ? "nb-dim" : "", item.at.slice(5, 19) + ", " +
                (item.away ? "돌아오지 않음" : span(item.seconds)) +
                ({ blur: ", 다른 창", split: ", 화면 나눔" }[item.kind] || ", 화면 가림") + (item.after ? ", 마지막 제출 뒤" : ""));
        });
    }

    function paint(state) {
        data.state = state;
        endsAt = Date.now() + state.exam.left * 1000;
        paintClock();

        const rows = $("nb-exam-rows");
        rows.textContent = "";
        state.students.forEach(function (student) {
            const row = rows.insertRow();
            const last = student.submission;
            row.insertCell().textContent = student.no;
            row.insertCell().textContent = student.name ? student.name + " (" + student.id + ")" : student.id;
            row.insertCell().textContent = student.started ? student.started.slice(5, 16) : student.draft ? "작업 있음" : "시작 전";
            row.insertCell().textContent = last ? last.no + "차, " + last.at.slice(5, 16) : "";
            paintLeaves(row.insertCell(), student);
            row.insertCell().textContent = student.choice
                ? student.choice.score + " / " + student.choice.max + (last ? "" : " (제출 전)") : "";
            const view = row.insertCell();
            view.className = "nb-class-links";
            if (data.type === "simulation") {
                if (last || student.draft) link(view, last ? "제출 코드" : "저장된 코드", "course_notebook_exam.php?format=code&activity_id=" +
                    data.activity_id + "&user_id=" + encodeURIComponent(student.id));
            } else if (last) link(view, "제출본", "course_" + data.type + "_submission.php?submission_id=" + last.id);
            else if (student.draft) link(view, "현재 작업", "course_" + data.type + "_submission.php?activity_id=" + data.activity_id +
                "&user_id=" + encodeURIComponent(student.id));
        });

        const count = function (test) { return state.students.filter(test).length; };
        const scores = state.students.filter(function (s) { return s.choice; }).map(function (s) { return Number(s.choice.score); });
        $("nb-exam-summary").textContent = "수강생 " + state.students.length + "명 중 시작 " +
            count(function (s) { return s.started || s.draft; }) + "명, 제출 " + count(function (s) { return s.submission; }) +
            "명, 화면을 벗어난 학생 " + count(function (s) { return s.leaves.some(function (item) { return !item.after; }); }) + "명" +
            (scores.length ? (separate ? ", 채점된 학생 평균 " : ", 객관식 평균 ") + (scores.reduce(function (a, b) { return a + b; }, 0) / scores.length).toFixed(1) + "점" : "");

        $("nb-choice-box").hidden = !state.questions.length;
        const table = $("nb-choice-table");
        table.textContent = "";
        if (state.questions.length) {
            const most = Math.max.apply(null, state.questions.map(function (q) { return q.counts.length - 1; }));
            const head = table.createTHead().insertRow();
            const names = ["문항", "정답", "정답률"];
            for (let n = 1; n <= most; n += 1) names.push(n + "번");
            names.concat("안 씀").forEach(function (name) { add(head, "th", "", name); });
            const body = table.createTBody();
            state.questions.forEach(function (question, index) {
                const row = body.insertRow();
                row.insertCell().textContent = index + 1;
                row.insertCell().textContent = question.answers.join(", ");
                row.insertCell().textContent = question.answers.length && state.answered
                    ? Math.round(question.right / state.answered * 100) + "%" : "";
                for (let n = 1; n <= most; n += 1) {
                    const cell = row.insertCell();
                    cell.textContent = n < question.counts.length ? question.counts[n] : "";
                    if (question.answers.indexOf(n) >= 0) cell.style.fontWeight = "700";
                }
                row.insertCell().textContent = question.counts[0];
            });
        }
        if (state.key_error && $("nb-key-status")) {
            $("nb-key-status").textContent = "문항이 바뀌어 채점하지 못했습니다. " + state.key_error;
            $("nb-key-status").classList.add("nb-warning");
        }
    }

    async function post(fields, status, good) {
        const body = new FormData();
        const all = Object.assign({ token: data.token, activity_id: data.activity_id }, fields);
        Object.keys(all).forEach(function (name) { body.append(name, String(all[name])); });
        let answer = null;
        status.textContent = "저장 중…";
        try {
            const response = await fetch("course_notebook_exam.php", { method: "POST", body: body, credentials: "same-origin" });
            answer = await response.json();
        } catch (error) { /* 연결이 끊긴 경우 */ }
        const ok = answer && answer.ok === true;
        if (ok) paint(answer.state);
        status.textContent = ok ? good : answer && answer.message || "저장하지 못했습니다. 다시 시도해 주세요.";
        status.classList.toggle("nb-warning", !ok);
    }

    if (form) {
        const start = function (resume) {
            const running = Date.now() < endsAt;
            const minutes = $("nb-minutes").value.trim();
            if (!confirm(running ? "남은 시간을 지금부터 " + minutes + "분으로 바꿀까요?"
                : resume ? "지난 평가를 " + minutes + "분 동안 이어서 할까요? 학생이 평가에서 하던 작업이 그대로 나옵니다."
                : "이 차시의 평가를 " + minutes + "분 동안 시작할까요?")) return;
            post({
                action: "start", minutes: minutes, resume: resume ? 1 : 0,
                only_open: $("nb-only-open").checked ? 1 : 0, lock_others: $("nb-lock-others").checked ? 1 : 0,
                record_leave: $("nb-record").checked ? 1 : 0
            }, $("nb-exam-status"), running ? "바꾸었습니다. 학생 화면에는 1분 안에 반영됩니다."
                : "시작했습니다. 이미 화면을 연 학생은 새로고침해야 합니다.");
        };
        form.addEventListener("submit", function (event) {
            event.preventDefault();
            start(false);
        });
        if (separate) {
            $("nb-exam-resume").addEventListener("click", function () { start(true); });
            $("nb-exam-gate").addEventListener("click", function () {
                const closed = data.state.exam.exists && data.state.exam.only_open;
                post({ action: closed ? "open" : "close" }, $("nb-exam-status"),
                    closed ? "학생이 이 활동을 다시 열 수 있습니다." : "평가를 시작할 때까지 학생이 열 수 없습니다.");
            });
        }
        $("nb-exam-end").addEventListener("click", function () {
            if (!confirm("평가를 지금 끝낼까요? 학생이 쓰던 내용은 1분 안에 제출됩니다.")) return;
            post({ action: "end" }, $("nb-exam-status"), "끝냈습니다.");
        });
        if ($("nb-key-form")) $("nb-key-form").addEventListener("submit", function (event) {
            event.preventDefault();
            post({ action: "key", key: $("nb-key").value }, $("nb-key-status"), "저장했습니다. 점수를 다시 계산했습니다.");
        });
    }

    async function refresh() {
        if (document.visibilityState === "visible") {
            let answer = null;
            try {
                const response = await fetch("course_notebook_exam.php?format=json&activity_id=" + data.activity_id,
                    { credentials: "same-origin" });
                answer = await response.json();
            } catch (error) { /* 연결이 끊긴 경우 */ }
            const good = answer && answer.ok === true;
            if (good) paint(answer.state);
            $("nb-exam-refresh").textContent = good ? "새로고침 " + new Date().toLocaleTimeString("ko-KR")
                : answer && answer.message || "새로고침하지 못했습니다. 잠시 뒤 다시 시도합니다.";
            $("nb-exam-refresh").classList.toggle("nb-warning", !good);
        }
        setTimeout(refresh, EVERY_MS);
    }

    paint(data.state);
    setInterval(paintClock, 1000);
    setTimeout(refresh, EVERY_MS);
})();
