/* 교사용 답 모아 보기 (course_notebook_answers.php 전용) */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const data = JSON.parse($("notebook-data").textContent);
    const list = $("nb-answers");
    let current = 0;

    function add(parent, name, className, text) {
        const node = document.createElement(name);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return parent.appendChild(node);
    }

    // 처음부터 있던 제목 줄은 빼고 학생이 쓴 글만 보여 준다.
    function written(text, template) {
        const fixed = template.split("\n").map(function (line) { return line.trim(); })
            .filter(function (line) { return line && !/^\d+[.)]$/.test(line); });
        return text.split("\n").filter(function (line) { return fixed.indexOf(line.trim()) < 0; }).join("\n").trim();
    }

    function paint() {
        const question = data.questions[current];
        const hidden = $("nb-hide-names").checked;
        const only = $("nb-only-answered").checked;
        let answered = 0;
        let partly = 0;

        renderNotebookMarkdown($("nb-question"), question.question || "(질문 설명이 없습니다)");
        list.textContent = "";
        data.students.forEach(function (student, index) {
            const text = student.answers[question.id];
            const total = countBlankNotebookAnswers("", question.template);
            const blank = text === undefined ? total : countBlankNotebookAnswers(text, question.template);
            const nothing = text === undefined || !written(text, question.template) || blank >= total;
            if (!nothing) { answered += 1; if (blank) partly += 1; }
            if (only && nothing) return;

            const item = add(list, "li", nothing ? "nb-answer nb-answer-none" : "nb-answer");
            const head = add(item, "div", "nb-answer-head");
            add(head, "strong", "", hidden ? "학생 " + (index + 1)
                : (student.no ? student.no + " " : "") + (student.name || student.id));
            const state = student.submission ? student.submission.no + "차 제출"
                : student.started ? "제출 전, 작업 중인 내용" : "시작 전";
            add(head, "span", "nb-dim", state + (blank && !nothing ? ", 빈 답 " + blank + "개" : ""));
            if (student.submission && !hidden) {
                const link = add(head, "a", "nb-button", student.submission.score === null ? "제출본 보기" : "제출본 보기, " + student.submission.score + "점");
                link.href = "course_notebook_submission.php?submission_id=" + student.submission.id;
                link.target = "_blank";
                link.rel = "noopener";
            }
            add(item, "div", nothing ? "nb-dim" : "nb-answer-text", nothing ? "답 없음" : written(text, question.template));
        });
        $("nb-answers-summary").textContent = "수강생 " + data.students.length + "명 중 " + answered + "명이 답했습니다." +
            (partly ? " 그중 " + partly + "명은 일부만 썼습니다." : "");
        document.querySelectorAll("#nb-tabs button").forEach(function (node, index) {
            node.setAttribute("aria-pressed", String(index === current));
        });
    }

    if (!data.questions.length) {
        $("nb-answers-tools").hidden = true;
        $("nb-answers-summary").textContent = "이 Notebook에는 답 칸이 없습니다. 편집 화면에서 ‘+ 답 칸’으로 추가할 수 있습니다.";
        return;
    }
    data.questions.forEach(function (question, index) {
        const node = add($("nb-tabs"), "button", "nb-button", "답 칸 " + (index + 1));
        node.type = "button";
        node.addEventListener("click", function () { current = index; paint(); });
    });
    ["nb-hide-names", "nb-only-answered"].forEach(function (id) { $(id).addEventListener("change", paint); });
    paint();
})();
