(function () {
    "use strict";

    const table = document.getElementById("simulation-submission-history");
    const editor = document.getElementById("simulation-code");

    if (!table || !editor || table.dataset.sourceDialogStarted === "1" ||
        typeof HTMLDialogElement === "undefined" ||
        typeof HTMLDialogElement.prototype.showModal !== "function") return;

    table.dataset.sourceDialogStarted = "1";

    function element(name, className, text) {
        const node = document.createElement(name);
        if (className) node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    function button(className, text) {
        const node = element("button", className, text);
        node.type = "button";
        return node;
    }

    const dialog = element("dialog", "drawproblem-region-dialog drawproblem-source-dialog");
    dialog.setAttribute("aria-labelledby", "simulation-source-dialog-title");

    const head = element("div", "drawproblem-region-dialog-head");
    const title = element("h3");
    title.id = "simulation-source-dialog-title";
    const close = button("ui small basic button", "닫기");
    head.append(title, close);

    const body = element("div", "drawproblem-region-dialog-body");
    const code = element("pre", "drawproblem-source-code");
    code.tabIndex = 0;
    code.setAttribute("aria-label", "제출한 코드");
    const actions = element("div", "drawproblem-source-actions");
    const load = button("ui small teal button", "편집기에 넣기");
    load.hidden = editor.readOnly;
    actions.append(load);
    body.append(code, actions);
    dialog.append(head, body);
    document.body.appendChild(dialog);

    let opener = null;

    table.addEventListener("click", function (event) {
        const target = event.target instanceof Element
            ? event.target.closest(".simulation-history-view") : null;
        if (!target) return;

        const source = document.getElementById(target.dataset.sourceId);
        if (!source) return;

        opener = target;
        title.textContent = "제출 " + target.dataset.submissionNo + "번 · 제출한 코드";
        code.textContent = source.value;
        dialog.showModal();
        code.scrollTop = 0;
    });

    load.addEventListener("click", function () {
        if (editor.readOnly) return;

        const source = code.textContent;
        if (editor.value !== source && editor.value.trim() !== "" &&
            !window.confirm("지금 편집 중인 코드가 이 코드로 바뀝니다. 계속할까요?")) return;

        opener = null;
        dialog.close();
        document.dispatchEvent(new CustomEvent("simulation:load-source", {
            detail: {code: source}
        }));

        const ace = document.getElementById("simulation-ace-editor");
        (ace && ace.offsetParent ? ace : editor).scrollIntoView({block: "center"});
    });

    close.addEventListener("click", function () { dialog.close(); });
    dialog.addEventListener("click", function (event) {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener("close", function () {
        code.textContent = "";
        if (opener && opener.isConnected) opener.focus();
        opener = null;
    });
})();
