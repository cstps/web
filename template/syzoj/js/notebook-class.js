/* 교사용 Notebook 진행·제출 현황 (course_notebook_submissions.php 전용) */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const data = JSON.parse($("notebook-data").textContent);
    const EVERY_MS = 15000;

    function ago(seconds) {
        return seconds < 60 ? "방금" : seconds < 3600 ? Math.floor(seconds / 60) + "분 전"
            : seconds < 86400 ? Math.floor(seconds / 3600) + "시간 전" : Math.floor(seconds / 86400) + "일 전";
    }

    function link(cell, label, url) {
        const node = document.createElement("a");
        node.className = "nb-button";
        node.href = url;
        node.target = "_blank";
        node.rel = "noopener";
        node.textContent = label;
        cell.appendChild(node);
    }

    function paint(students) {
        const rows = $("nb-class-rows");
        rows.textContent = "";
        students.forEach(function (student) {
            const row = rows.insertRow();
            const draft = student.draft;
            const last = student.submissions[student.submissions.length - 1];
            row.insertCell().textContent = student.no;
            row.insertCell().textContent = student.name ? student.name + " (" + student.id + ")" : student.id;
            row.insertCell().textContent = draft ? ago(draft.age) : "시작 전";
            row.insertCell().textContent = draft ? draft.run + " / " + draft.total : "";
            const errors = row.insertCell();
            errors.textContent = draft && draft.errors ? draft.errors + "개" : "";
            errors.className = "nb-class-error";
            row.insertCell().textContent = last ? last.no + "차, " + last.at.slice(5, 16) : "";
            const view = row.insertCell();
            view.className = "nb-class-links";
            if (draft) {
                link(view, "작업 보기", "course_notebook_submission.php?activity_id=" + data.activity_id +
                    "&user_id=" + encodeURIComponent(student.id));
            }
            if (last) link(view, "제출 보기", "course_notebook_submission.php?submission_id=" + last.id);
        });
        const count = function (test) { return students.filter(test).length; };
        $("nb-class-summary").textContent = "수강생 " + students.length + "명 중 시작 " +
            count(function (s) { return s.draft; }) + "명, 제출 " +
            count(function (s) { return s.submissions.length; }) + "명, 오류가 있는 학생 " +
            count(function (s) { return s.draft && s.draft.errors; }) + "명";
    }

    async function refresh() {
        if (document.visibilityState === "visible") {
            const status = $("nb-class-status");
            let answer = null;
            try {
                const response = await fetch("course_notebook_submissions.php?format=json&activity_id=" + data.activity_id,
                    { credentials: "same-origin" });
                answer = await response.json();
            } catch (error) { /* 연결이 끊긴 경우 */ }
            const good = answer && answer.ok === true;
            if (good) paint(answer.students);
            status.textContent = good
                ? "새로고침 " + new Date().toLocaleTimeString("ko-KR")
                : answer && answer.message || "새로고침하지 못했습니다. 잠시 뒤 다시 시도합니다.";
            status.classList.toggle("nb-warning", !good);
        }
        setTimeout(refresh, EVERY_MS);
    }

    paint(data.students);
    setTimeout(refresh, EVERY_MS);
})();
