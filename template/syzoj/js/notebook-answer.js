/*
 * 답 칸에서 아직 쓰지 않은 답의 수를 센다. 학생 화면(제출 전 알림)과 교사 화면(답 모아 보기)이 함께 쓴다.
 *
 * - 처음 글(template)에서 달라진 것이 없으면 모두 쓰지 않은 것으로 본다.
 * - "1." "2."처럼 번호만 남은 줄은 쓰지 않은 답으로 센다. 답을 다음 줄에 써도 쓴 것으로 본다.
 */
window.countBlankNotebookAnswers = function (text, template) {
    "use strict";

    const lines = function (value) {
        return String(value || "").split("\n").map(function (line) { return line.trim(); }).filter(Boolean);
    };
    const numbered = /^\d+[.)](?:\s|$)/;
    const bare = /^\d+[.)]$/;
    const first = lines(template);
    const now = lines(text);
    const added = now.filter(function (line) { return first.indexOf(line) < 0; });

    if (!added.length) {
        return Math.max(1, first.filter(function (line) { return bare.test(line); }).length);
    }
    return now.filter(function (line, index) {
        return bare.test(line) && (index === now.length - 1 || numbered.test(now[index + 1]));
    }).length;
};
