/* 제출본 한 부의 점수와 의견 저장 (교사) */
(function () {
    "use strict";

    const form = document.getElementById("codap-grade");
    if (!form) return;

    const data = JSON.parse(document.getElementById("codap-data").textContent);
    const state = document.getElementById("codap-grade-status");
    let gradeId = data.grade_id, dirty = false;

    form.addEventListener("input", function () {
        dirty = true;
        state.textContent = "저장하지 않았습니다.";
    });
    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        const button = form.querySelector("button");
        button.disabled = true;
        const answer = await CodapBridge.post("course_codap_grade.php", {
            action: "grade", token: data.token, submission_id: data.submission_id, grade_id: gradeId,
            score: form.elements.score.value.trim(), feedback: form.elements.feedback.value
        });
        button.disabled = false;
        if (answer.ok) {
            gradeId = answer.grade_id;
            dirty = false;
        }
        state.classList.toggle("bad", !answer.ok);
        state.textContent = answer.ok
            ? "저장했습니다. " + (answer.released ? "학생이 볼 수 있습니다." : "학생에게는 아직 보이지 않습니다.")
            : answer.message || "저장하지 못했습니다.";
    });
    window.addEventListener("beforeunload", function (event) {
        if (dirty) event.preventDefault();
    });
})();
