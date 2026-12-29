(function () {
    "use strict";

    const config = document.getElementById("drawproblem-history-config");
    const host = document.getElementById("drawproblem-history-content");

    if (!config || !host || host.dataset.sourceDialogStarted === "1" ||
        typeof HTMLDialogElement === "undefined" ||
        typeof HTMLDialogElement.prototype.showModal !== "function") return;

    host.dataset.sourceDialogStarted = "1";

    const editorSource = document.getElementById("drawproblem-source");
    const editorBox = document.getElementById("drawproblem-ace-editor");
    const canEdit = Boolean(editorSource && editorBox && !editorSource.readOnly);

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
    dialog.setAttribute("aria-labelledby", "drawproblem-source-dialog-title");

    const head = element("div", "drawproblem-region-dialog-head");
    const title = element("h3");
    title.id = "drawproblem-source-dialog-title";
    const close = button("ui small basic button", "닫기");
    head.append(title, close);

    const body = element("div", "drawproblem-region-dialog-body");
    const info = element("p");
    const code = element("pre", "drawproblem-source-code");
    code.tabIndex = 0;
    code.setAttribute("aria-label", "제출한 코드");
    const actions = element("div", "drawproblem-source-actions");
    const copy = button("ui small basic button", "코드 복사");
    const load = button("ui small teal button", "편집기에 넣기");
    const status = element("p");
    status.setAttribute("role", "status");
    status.setAttribute("aria-live", "polite");
    actions.append(copy, load);
    body.append(info, code, actions, status);
    dialog.append(head, body);
    document.body.appendChild(dialog);

    let opener = null;
    let current = null;
    let controller = null;

    function reset(message) {
        current = null;
        info.textContent = message;
        code.textContent = "";
        code.hidden = true;
        actions.hidden = true;
        status.textContent = "";
    }

    async function show(submissionId) {
        if (controller) controller.abort();
        const request = new AbortController();
        controller = request;
        const timer = setTimeout(function () { request.abort(); }, 8000);

        title.textContent = "제출한 코드";
        reset("코드를 불러오는 중입니다.");
        if (!dialog.open) dialog.showModal();

        let message = "제출한 코드를 불러오지 못했습니다. 잠시 뒤 다시 시도해 주세요.";

        try {
            const query = new URLSearchParams({
                problem_id: config.dataset.problemId,
                submission_id: submissionId,
                performance_context: config.dataset.performanceContext
            });
            const response = await fetch(
                "/drawproblem_submission_source.php?" + query.toString(),
                {
                    credentials: "same-origin",
                    cache: "no-store",
                    redirect: "error",
                    headers: {"Accept": "application/json"},
                    signal: request.signal
                }
            );
            const result = await response.json();
            if (controller !== request) return;

            if (!response.ok || !result || result.ok !== true) {
                if (result && typeof result.message === "string") {
                    message = result.message.slice(0, 500);
                }
                throw new Error("제출 코드 조회 실패");
            }
            if (result.submission_id !== submissionId ||
                typeof result.source_code !== "string") {
                throw new Error("제출 코드 응답 확인 실패");
            }

            current = result;
            title.textContent = "제출 " + result.submission_no + "번 · 제출한 코드";
            info.textContent = "문제 버전 " + result.version_no + " · " +
                result.submitted_at + " · " +
                (result.source_language === "python" ? "Python" : "JavaScript · p5.js");
            code.textContent = result.source_code;
            code.hidden = false;
            code.scrollTop = 0;
            // 문제의 언어가 바뀐 옛 버전 코드는 지금 편집기에서 실행할 수 없다.
            load.hidden = !canEdit ||
                result.source_language !== editorBox.dataset.language;
            actions.hidden = false;
        } catch (error) {
            if (controller === request) reset(message);
        } finally {
            clearTimeout(timer);
            if (controller === request) controller = null;
        }
    }

    host.addEventListener("click", function (event) {
        const target = event.target instanceof Element
            ? event.target.closest("button[data-submission-source]") : null;
        if (!target || !host.contains(target)) return;
        opener = target.dataset.submissionSource;
        show(opener);
    });

    copy.addEventListener("click", async function () {
        if (!current) return;
        try {
            await navigator.clipboard.writeText(current.source_code);
            status.textContent = "코드를 복사했습니다.";
        } catch (error) {
            const range = document.createRange();
            range.selectNodeContents(code);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            status.textContent = "코드를 선택했습니다. 복사 단축키나 메뉴로 복사해 주세요.";
        }
    });

    load.addEventListener("click", function () {
        if (!current || !canEdit) return;

        if (editorSource.value !== current.source_code &&
            editorSource.value.trim() !== "" &&
            !window.confirm("지금 편집 중인 코드가 이 코드로 바뀝니다. 계속할까요?")) return;

        const editor = editorBox.env && editorBox.env.editor;
        if (editor && !editorBox.hidden) {
            editor.setValue(current.source_code, -1);
        } else {
            editorSource.value = current.source_code;
            editorSource.dispatchEvent(new Event("input", {bubbles: true}));
        }

        opener = null;
        dialog.close();
        editorBox.scrollIntoView({block: "center"});
        if (editor && !editorBox.hidden) editor.focus(); else editorSource.focus();
    });

    close.addEventListener("click", function () { dialog.close(); });
    dialog.addEventListener("click", function (event) {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener("close", function () {
        if (controller) controller.abort();
        controller = null;
        reset("");

        // 자동 갱신으로 표가 바뀌었을 수 있으므로 단추를 다시 찾는다.
        const target = opener && Array.from(
            host.querySelectorAll("button[data-submission-source]")
        ).find(function (item) { return item.dataset.submissionSource === opener; });
        if (target) target.focus();
        opener = null;
    });
})();
