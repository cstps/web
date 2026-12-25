/* 제출본 화면의 점수와 의견. 교사는 입력하고 학생은 읽기만 한다. (course_notebook_submission.php 전용) */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const grade = JSON.parse($("notebook-data").textContent).grade;
    const versions = $("nb-versions");
    if (versions) versions.addEventListener("change", function () {
        location.href = "course_notebook_submission.php?submission_id=" + encodeURIComponent(versions.value);
    });
    if (!grade || !grade.token) return;

    const score = $("nb-score");
    const feedback = $("nb-feedback");
    const status = $("nb-grade-status");
    let saved = score.value + "\n" + feedback.value;
    let saving = false;

    function say(text, bad) {
        status.textContent = text;
        status.classList.toggle("nb-warning", bad === true);
    }

    function dirty() { return score.value + "\n" + feedback.value !== saved; }

    async function save(next) {
        if (saving) return;
        if (!dirty()) {
            if (next) location.href = next;
            else say("바뀐 내용이 없습니다.");
            return;
        }
        saving = true;
        say("저장 중…");
        const sent = score.value + "\n" + feedback.value;
        const body = new FormData();
        body.append("action", "grade");
        body.append("token", grade.token);
        body.append("submission_id", String(grade.submission_id));
        body.append("grade_id", String(grade.grade_id));
        body.append("score", score.value.trim());
        body.append("feedback", feedback.value);
        let answer = null;
        try {
            const response = await fetch("course_notebook_grade.php", { method: "POST", body: body, credentials: "same-origin" });
            answer = await response.json();
        } catch (error) { /* 연결이 끊긴 경우 */ }
        saving = false;
        if (!answer || answer.ok !== true) {
            say(answer && answer.message || "연결이 끊겨 저장하지 못했습니다. 다시 저장해 주세요.", true);
            return;
        }
        grade.grade_id = answer.grade_id;
        saved = sent;
        say(answer.released ? "저장했습니다. 학생이 바로 볼 수 있습니다." : "저장했습니다. 제출 현황에서 공개하기 전에는 학생에게 보이지 않습니다.");
        if (next && !dirty()) location.href = next;
    }

    $("nb-grade").addEventListener("submit", function (event) {
        event.preventDefault();
        save();
    });
    if ($("nb-grade-next")) $("nb-grade-next").addEventListener("click", function () { save(this.dataset.url); });
    window.addEventListener("beforeunload", function (event) {
        if (!dirty()) return;
        event.preventDefault();
        event.returnValue = "";
    });
})();
