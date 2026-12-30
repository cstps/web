/* 교사용 시각화 제출 현황과 모아 보기 */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const data = JSON.parse($("codap-data").textContent);
    const EVERY_MS = 15000;
    const here = "course_codap_submissions.php?activity_id=" + data.activity_id;
    let students = data.students;

    function ago(seconds) {
        return seconds < 60 ? "방금" : seconds < 3600 ? Math.floor(seconds / 60) + "분 전"
            : seconds < 86400 ? Math.floor(seconds / 3600) + "시간 전" : Math.floor(seconds / 86400) + "일 전";
    }
    function who(student) { return student.name ? student.name + " (" + student.id + ")" : student.id; }
    function graded(item) { return item.score !== null || item.feedback !== ""; }

    function link(label, url) {
        const node = document.createElement("a");
        node.className = "button";
        node.href = url;
        node.target = "_blank";
        node.rel = "noopener";
        node.textContent = label;
        return node;
    }

    function gradeText(list) {
        const last = list[0];
        if (!last) return "";
        if (graded(last)) return [last.score !== null ? last.score + "점" : "", last.feedback ? "의견" : ""].filter(Boolean).join(", ");
        return list.some(graded) ? "채점 뒤 다시 제출" : "채점 전";
    }

    function paint() {
        const rows = $("codap-rows");
        rows.textContent = "";
        students.forEach(function (student) {
            const row = rows.insertRow();
            const draft = student.draft, last = student.submissions[0];
            row.insertCell().textContent = student.no;
            row.insertCell().textContent = who(student);
            row.insertCell().textContent = draft ? ago(draft.age) : "시작 전";
            row.insertCell().textContent = draft ? draft.graphs + "개" : "";
            row.insertCell().textContent = draft && data.questions ? draft.answered + " / " + data.questions : "";
            row.insertCell().textContent = last ? last.no + "번째, " + last.at.slice(5, 16) : "";
            row.insertCell().textContent = gradeText(student.submissions);
            const view = row.insertCell();
            view.className = "links";
            if (draft) view.append(link("현재 작업", "course_codap_submission.php?activity_id=" + data.activity_id +
                "&user_id=" + encodeURIComponent(student.id)));
            if (last) view.append(link("제출본", "course_codap_submission.php?submission_id=" + last.id));
        });
        const count = function (test) { return students.filter(test).length; };
        $("codap-summary").textContent = "수강생 " + students.length + "명 중 시작 " + count(function (s) { return s.draft; }) +
            "명, 제출 " + count(function (s) { return s.submissions.length; }) + "명, 마지막 제출을 채점한 학생 " +
            count(function (s) { return s.submissions[0] && graded(s.submissions[0]); }) + "명";
    }

    // ----- 모아 보기: 보이는 학생의 것부터 받는다. -----

    async function fill(card, id) {
        const body = card.querySelector("div");
        let answer = null;
        try {
            answer = await (await fetch(here + "&format=works&submission_id=" + id, { credentials: "same-origin" })).json();
        } catch (error) { /* 연결이 끊긴 경우 */ }
        body.textContent = "";
        if (!answer || !answer.ok) {
            body.textContent = "불러오지 못했습니다. 모아 보기를 다시 눌러 주세요.";
            return;
        }
        if (!answer.images.length) {
            const none = document.createElement("p");
            none.className = "dim";
            none.textContent = "그래프 그림이 없습니다. 제출본을 열어 확인해 주세요.";
            body.append(none);
        }
        answer.images.forEach(function (image, i) {
            const node = document.createElement("img");
            node.src = "data:image/png;base64," + image;
            node.alt = "그래프 " + (i + 1);
            body.append(node);
        });
        answer.answers.forEach(function (item, i) {
            const question = document.createElement("p"), text = document.createElement("p");
            question.className = "asked";
            question.textContent = (i + 1) + ". " + item.question;
            text.className = item.answer.trim() ? "answer" : "answer dim";
            text.textContent = item.answer.trim() ? item.answer : "답을 쓰지 않았습니다.";
            body.append(question, text);
        });
    }

    function showWorks() {
        const box = $("codap-works");
        box.textContent = "";
        const watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                watcher.unobserve(entry.target);
                fill(entry.target, entry.target.dataset.id);
            });
        }, { rootMargin: "400px" });
        const done = students.filter(function (student) { return student.submissions.length; });
        if (!done.length) box.textContent = "아직 제출한 학생이 없습니다.";
        done.forEach(function (student) {
            const last = student.submissions[0];
            const card = document.createElement("section"), head = document.createElement("h2"), body = document.createElement("div");
            card.className = "work";
            card.dataset.id = last.id;
            head.textContent = (student.no ? student.no + " " : "") + who(student);
            body.textContent = "불러오는 중입니다.";
            const state = document.createElement("p");
            state.className = "dim";
            state.textContent = last.no + "번째 제출, " + gradeText(student.submissions);
            card.append(head, state, body, link("제출본 열기·채점", "course_codap_submission.php?submission_id=" + last.id));
            box.append(card);
            watcher.observe(card);
        });
        box.scrollIntoView({ block: "start" });
    }
    $("codap-show-works").addEventListener("click", showWorks);

    // ----- 만점과 공개 -----

    const setting = $("codap-setting");

    function paintSetting(grading) {
        data.grading = grading;
        if (!setting) return;
        if (document.activeElement !== $("codap-max")) $("codap-max").value = grading.max;
        $("codap-release").textContent = grading.released ? "학생에게 다시 숨기기" : "점수와 의견 공개";
        $("codap-release-state").textContent = grading.released ? "학생이 점수와 의견을 볼 수 있습니다." : "학생에게는 아직 보이지 않습니다.";
    }

    async function saveSetting(max, released) {
        const answer = await CodapBridge.post("course_codap_grade.php", {
            action: "setting", token: data.token, activity_id: data.activity_id, max_score: max, released: released ? "1" : "0"
        });
        if (answer.ok) paintSetting(answer.grading);
        $("codap-status").textContent = answer.ok ? "저장했습니다." : answer.message || "저장하지 못했습니다.";
        $("codap-status").classList.toggle("bad", !answer.ok);
    }

    if (setting) {
        setting.addEventListener("submit", function (event) {
            event.preventDefault();
            saveSetting($("codap-max").value.trim(), data.grading.released);
        });
        $("codap-release").addEventListener("click", function () {
            const next = !data.grading.released;
            if (next && !confirm("채점한 학생 모두에게 점수와 의견을 공개할까요?")) return;
            saveSetting(data.grading.max, next);
        });
    }

    async function refresh() {
        if (document.visibilityState === "visible") {
            let answer = null;
            try {
                answer = await (await fetch(here + "&format=json", { credentials: "same-origin" })).json();
            } catch (error) { /* 연결이 끊긴 경우 */ }
            if (answer && answer.ok) {
                students = answer.students;
                paint();
                paintSetting(answer.grading);
                $("codap-fresh").textContent = "새로고침 " + new Date().toLocaleTimeString("ko-KR");
            } else {
                $("codap-fresh").textContent = answer && answer.message || "새로고침하지 못했습니다. 잠시 뒤 다시 시도합니다.";
            }
        }
        setTimeout(refresh, EVERY_MS);
    }

    paint();
    paintSetting(data.grading);
    setTimeout(refresh, EVERY_MS);
})();
