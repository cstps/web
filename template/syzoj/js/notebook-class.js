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

    // 마지막 제출의 점수. 채점한 뒤 다시 제출했으면 따로 알린다.
    function paintGrade(cell, submissions) {
        const last = submissions[submissions.length - 1];
        const graded = function (item) { return item.score !== null || item.feedback; };
        if (!last) return;
        if (graded(last)) {
            cell.textContent = (last.score !== null ? last.score + "점" : "") +
                (last.feedback ? (last.score !== null ? ", " : "") + "의견" : "");
        } else if (submissions.some(graded)) {
            cell.textContent = "채점 뒤 다시 제출";
            cell.className = "nb-class-error";
        } else {
            cell.textContent = "채점 전";
            cell.className = "nb-dim";
        }
    }

    // ----- 만점과 학생 공개 -----

    const setting = $("nb-setting");

    function paintSetting(grading) {
        data.grading = grading;
        if (document.activeElement !== $("nb-max")) $("nb-max").value = grading.max;
        $("nb-release").textContent = grading.released ? "학생에게 다시 숨기기" : "점수와 의견 공개";
        $("nb-release-state").textContent = grading.released
            ? "학생이 점수와 의견을 볼 수 있습니다. 새로 저장하는 것도 바로 보입니다."
            : "학생에게는 아직 보이지 않습니다.";
    }

    async function saveSetting(max, released) {
        const status = $("nb-setting-status");
        const body = new FormData();
        const values = { action: "setting", token: data.token, activity_id: data.activity_id, max_score: max, released: released ? "1" : "0" };
        Object.keys(values).forEach(function (name) { body.append(name, String(values[name])); });
        let answer = null;
        setting.querySelectorAll("button").forEach(function (node) { node.disabled = true; });
        try {
            const response = await fetch("course_notebook_grade.php", { method: "POST", body: body, credentials: "same-origin" });
            answer = await response.json();
        } catch (error) { /* 연결이 끊긴 경우 */ }
        setting.querySelectorAll("button").forEach(function (node) { node.disabled = false; });
        const good = answer && answer.ok === true;
        if (good) paintSetting(answer.grading);
        status.textContent = good ? "저장했습니다." : answer && answer.message || "저장하지 못했습니다. 다시 시도해 주세요.";
        status.classList.toggle("nb-warning", !good);
    }

    if (setting) {
        setting.addEventListener("submit", function (event) {
            event.preventDefault();
            saveSetting($("nb-max").value.trim(), data.grading.released);
        });
        $("nb-release").addEventListener("click", function () {
            const next = !data.grading.released;
            if (next && !confirm("채점한 학생 모두에게 점수와 의견을 공개할까요?")) return;
            saveSetting(data.grading.max, next);
        });
        paintSetting(data.grading);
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
            paintGrade(row.insertCell(), student.submissions);
            const view = row.insertCell();
            view.className = "nb-class-links";
            if (draft) {
                link(view, "현재 작업", "course_notebook_submission.php?activity_id=" + data.activity_id +
                    "&user_id=" + encodeURIComponent(student.id));
            }
            if (last) link(view, "제출본", "course_notebook_submission.php?submission_id=" + last.id);
        });
        const count = function (test) { return students.filter(test).length; };
        $("nb-class-summary").textContent = "수강생 " + students.length + "명 중 시작 " +
            count(function (s) { return s.draft; }) + "명, 제출 " +
            count(function (s) { return s.submissions.length; }) + "명, 오류가 있는 학생 " +
            count(function (s) { return s.draft && s.draft.errors; }) + "명, 마지막 제출을 채점한 학생 " +
            count(function (s) {
                const last = s.submissions[s.submissions.length - 1];
                return last && (last.score !== null || last.feedback);
            }) + "명";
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
            if (good) {
                paint(answer.students);
                if (setting) paintSetting(answer.grading);
            }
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
