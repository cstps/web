/*
 * Notebook 화면 (코드 셀, 설명 셀)
 *
 *   const notebook = createNotebook({
 *       root: element,
 *       content: ipynb 형식 객체 (nbformat 4),
 *       onChange: function () {}      // 내용이나 결과가 바뀔 때마다 호출
 *   });
 *   notebook.getContent();            // ipynb 형식으로 꺼내기
 *
 * 셀 metadata의 editable: false 는 내용 수정, deletable: false 는 삭제를 막는다. (Jupyter와 같은 이름)
 * 이는 화면에서의 안내용 제한이므로 제출 내용의 확인은 서버에서 따로 한다.
 */
(function () {
    "use strict";

    const KEYS = [
        ["들여쓰기", "indent"], ["내어쓰기", "outdent"], ["되돌리기", "undo"], ["다시", "redo"],
        ["( )", "()", 1], ["[ ]", "[]", 1], ["{ }", "{}", 1], ["' '", "''", 1], ["\" \"", "\"\"", 1],
        [":", ":"], ["=", "="], ["_", "_"], [".", "."], [",", ","], ["#", "# "]
    ];

    function element(name, className, text) {
        const node = document.createElement(name);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function button(label, className, handler) {
        const node = element("button", "nb-button " + (className || ""), label);
        node.type = "button";
        node.addEventListener("click", handler);
        return node;
    }

    function joined(value) {
        return Array.isArray(value) ? value.join("") : typeof value === "string" ? value : "";
    }

    function newId() {
        return Array.from(crypto.getRandomValues(new Uint8Array(6)), function (value) {
            return value.toString(16).padStart(2, "0");
        }).join("");
    }

    // 저장된 결과 중 글자로 된 것만 읽는다. HTML과 그림은 표시하지 않는다.
    function readOutput(output) {
        if (!output || typeof output !== "object") return null;
        if (output.output_type === "stream") {
            return {
                kind: output.name === "stderr" ? "stderr" : "stdout", text: joined(output.text)
            };
        }
        if (output.output_type === "error") {
            return { kind: "error", text: joined(output.traceback) };
        }
        if (output.output_type === "execute_result" && output.data) {
            return { kind: "result", text: joined(output.data["text/plain"]) };
        }
        return null;
    }

    function writeOutput(output, count) {
        if (output.kind === "result") {
            return {
                output_type: "execute_result", execution_count: count, metadata: {},
                data: { "text/plain": output.text }
            };
        }
        if (output.kind === "error") {
            const last = output.text.trim().split("\n").pop();
            const at = last.indexOf(":");
            return {
                output_type: "error",
                ename: at > 0 ? last.slice(0, at) : last,
                evalue: at > 0 ? last.slice(at + 1).trim() : "",
                traceback: [output.text]
            };
        }
        return { output_type: "stream", name: output.kind, text: output.text };
    }

    // 자주 만나는 오류에 우리말 안내를 덧붙인다.
    function hint(text) {
        if (/invalid character '[\u2018\u2019\u201c\u201d]'/.test(text)) {
            return "둥근 따옴표(“ ”)가 들어 있습니다. 곧은 따옴표(\" \")로 바꿔 주세요.";
        }
        if (/^NameError: name '/m.test(text)) {
            return "이 이름을 만든 앞의 셀을 먼저 실행했는지, 철자가 맞는지 확인해 주세요.";
        }
        if (/^IndentationError|^TabError/m.test(text)) return "줄 앞의 들여쓰기 칸 수를 확인해 주세요.";
        if (/^ModuleNotFoundError/m.test(text)) return "이 수업 환경에 없는 패키지이거나 이름이 잘못되었습니다.";
        return "";
    }

    window.createNotebook = function (options) {
        const root = options.root;
        const onChange = options.onChange || function () {};
        const metadata = options.content && options.content.metadata || {};
        let cells = [];
        let count = 0;
        let busy = false;       // 셀을 차례로 실행하는 중
        let cancelled = false;
        let hasState = false;   // 한 번이라도 실행하여 변수가 있을 수 있음
        let failed = false;
        let removed = null;

        root.classList.add("nb");
        root.textContent = "";

        const bar = root.appendChild(element("div", "nb-bar"));
        const runAll = bar.appendChild(button("전체 실행", "nb-primary", function () {
            runMany(cells.slice());
        }));
        const stop = bar.appendChild(button("중지", "", function () {
            cancelled = true;
            runtime.interrupt();
        }));
        const restart = bar.appendChild(button("재시작", "", function () {
            cancelled = true;
            runtime.restart();
        }));
        const status = bar.appendChild(element("span", "nb-status"));
        status.setAttribute("role", "status");

        // 화면 폭에 따라 위쪽 도구 줄의 높이가 달라져도 입력 도구가 가려지지 않게 한다.
        const barSize = new ResizeObserver(function () {
            root.style.setProperty("--nb-bar", bar.offsetHeight + "px");
        });
        barSize.observe(bar);

        const notice = root.appendChild(element("div", "nb-notice"));
        notice.setAttribute("role", "status");
        notice.hidden = true;
        const list = root.appendChild(element("div", "nb-cells"));
        const footer = root.appendChild(element("div", "nb-add"));
        footer.appendChild(button("+ 코드 셀", "", function () { addCell("code", cells.length); }));
        footer.appendChild(button("+ 설명 셀", "", function () { addCell("markdown", cells.length); }));

        function showNotice(text, label, handler) {
            notice.textContent = "";
            notice.hidden = !text;
            if (!text) return;
            notice.appendChild(element("span", "", text));
            if (label) {
                notice.appendChild(button(label, "", function () { showNotice(""); handler(); }));
            }
            notice.appendChild(button("닫기", "nb-quiet", function () { showNotice(""); }));
        }

        function refresh() {
            const active = busy;
            runAll.disabled = active || failed;
            stop.disabled = !active;
            cells.forEach(function (cell, index) {
                cell.root.setAttribute("aria-label", (index + 1) + "번째 셀");
                if (cell.runButton) cell.runButton.disabled = active || failed;
                if (cell.untilButton) cell.untilButton.disabled = active || failed;
                cell.up.disabled = index === 0;
                cell.down.disabled = index === cells.length - 1;
            });
        }

        const runtime = createNotebookRuntime({
            container: root,
            onState: function (state, detail) {
                failed = state === "failed";
                status.textContent = {
                    starting: "Python 준비 중…", idle: "준비됨",
                    loading: "필요한 패키지를 불러오는 중…", running: "실행 중…",
                    failed: "시작하지 못했습니다"
                }[state];
                status.dataset.state = state;

                if (state === "failed") {
                    showNotice(detail.message, "다시 시작", runtime.restart);
                } else if (state === "starting" && detail.reason) {
                    // 재시작하면 변수가 모두 사라진다. 이전 결과는 남겨 두되 구분해서 보여 준다.
                    const last = cells.filter(function (cell) { return cell.fresh; }).pop();
                    cells.forEach(function (cell) { if (cell.fresh) { cell.fresh = false; paintCount(cell); } });
                    count = 0;
                    if (hasState) {
                        hasState = false;
                        showNotice(
                            (detail.reason === "interrupt" ? "실행을 중지했습니다. " : "Python을 다시 시작했습니다. ") +
                            "앞에서 만든 변수가 모두 사라졌습니다.",
                            last ? "실행했던 셀까지 다시 실행" : "",
                            function () { if (last) runUntil(last); }
                        );
                    }
                }
                refresh();
            }
        });

        function paintCount(cell) {
            if (cell.type !== "code") return;
            cell.label.textContent = cell.running ? "실행 중"
                : cell.waiting ? "대기"
                : cell.count ? "코드 [" + cell.count + "]" + (cell.fresh ? "" : " 이전 결과")
                : "코드";
            cell.root.classList.toggle("nb-running", cell.running === true);
            cell.root.classList.toggle("nb-stale", Boolean(cell.count) && !cell.fresh);
        }

        function paintOutputs(cell) {
            cell.output.textContent = "";
            cell.outputs.forEach(function (output) {
                const pre = element("pre", "nb-output nb-" + output.kind, output.text);
                if (output.kind === "error") {
                    const message = hint(output.text);
                    if (message) cell.output.appendChild(element("p", "nb-hint", message));
                }
                cell.output.appendChild(pre);
            });
            cell.output.hidden = !cell.outputs.length;
        }

        function append(cell, kind, text) {
            const last = cell.outputs[cell.outputs.length - 1];
            if (last && last.kind === kind && (kind === "stdout" || kind === "stderr")) {
                last.text += text;
                cell.output.lastChild.appendChild(document.createTextNode(text));
            } else {
                cell.outputs.push({ kind: kind, text: text });
                paintOutputs(cell);
            }
        }

        async function runCell(cell) {
            cell.waiting = false;
            if (!cell.source.trim()) { paintCount(cell); return true; }

            cell.outputs = [];
            cell.count = null;
            cell.running = true;
            paintOutputs(cell);
            paintCount(cell);
            hasState = true;

            let outcome;
            try {
                outcome = await runtime.run(cell.source, {
                    name: "<셀 " + (cells.indexOf(cell) + 1) + ">",
                    onOutput: function (stream, text) { append(cell, stream, text); }
                });
            } catch (error) {
                outcome = { status: "error", result: null, error: String(error.message || error) };
            }

            cell.running = false;
            if (outcome.status === "restarted" || outcome.status === "interrupted") {
                append(cell, "stderr", "[중지했습니다]\n");
                cell.fresh = false;
            } else {
                count += 1;
                cell.count = count;
                cell.fresh = true;
                if (outcome.result !== null) append(cell, "result", outcome.result);
                if (outcome.error !== null) append(cell, "error", outcome.error);
            }
            paintCount(cell);
            onChange();
            return outcome.status === "ok";
        }

        // 위에서부터 차례로 실행하고, 오류나 중지가 있으면 그 자리에서 멈춘다.
        async function runMany(targets) {
            if (busy || failed) return false;
            targets = targets.filter(function (cell) { return cell.type === "code"; });
            if (!targets.length) return true;

            busy = true;
            cancelled = false;
            showNotice("");
            targets.forEach(function (cell) { cell.waiting = true; paintCount(cell); });
            refresh();

            let done = true;
            for (const cell of targets) {
                if (cells.indexOf(cell) < 0) continue;
                done = await runCell(cell);
                if (!done || cancelled) {
                    done = false;
                    if (targets.length > 1) cell.root.scrollIntoView({ block: "nearest" });
                    break;
                }
            }

            targets.forEach(function (cell) { cell.waiting = false; paintCount(cell); });
            busy = false;
            refresh();
            return done;
        }

        function runUntil(cell) {
            return runMany(cells.slice(0, cells.indexOf(cell) + 1));
        }

        function changed() {
            onChange();
        }

        function place(cell, index) {
            cells.splice(index, 0, cell);
            list.insertBefore(cell.root, cells[index + 1] ? cells[index + 1].root : null);
            if (cell.editor) cell.editor.refresh();
            refresh();
        }

        function move(cell, step) {
            const from = cells.indexOf(cell);
            const to = from + step;
            if (to < 0 || to >= cells.length) return;
            cells.splice(from, 1);
            place(cell, to);
            cell.root.scrollIntoView({ block: "nearest" });
            changed();
        }

        function remove(cell) {
            const index = cells.indexOf(cell);
            if (index < 0 || cell.running) return;
            cells.splice(index, 1);
            cell.root.remove();
            removed = { cell: cell, index: index };
            refresh();
            showNotice("셀을 삭제했습니다.", "되돌리기", function () {
                if (!removed) return;
                place(removed.cell, Math.min(removed.index, cells.length));
                removed = null;
                changed();
            });
            changed();
        }

        function addCell(type, index) {
            const cell = build({ cell_type: type, source: "", metadata: {} });
            place(cell, index);
            if (type === "markdown") cell.edit();
            else cell.editor.focus();
            changed();
        }

        function keyBar(cell) {
            const keys = element("div", "nb-keys");
            keys.setAttribute("role", "toolbar");
            keys.setAttribute("aria-label", "코드 입력 도구");
            KEYS.forEach(function (key) {
                const node = button(key[0], "nb-key", function () {
                    if (typeof cell.editor[key[1]] === "function") cell.editor[key[1]]();
                    else cell.editor.insert(key[1], key[2] || 0);
                });
                // 자판이 닫히지 않도록 편집기의 초점을 유지한다.
                node.addEventListener("pointerdown", function (event) { event.preventDefault(); });
                node.addEventListener("mousedown", function (event) { event.preventDefault(); });
                keys.appendChild(node);
            });
            return keys;
        }

        function build(data) {
            const type = data.cell_type === "code" ? "code" : "markdown";
            const cell = {
                id: typeof data.id === "string" && /^[A-Za-z0-9_-]{1,64}$/.test(data.id) ? data.id : newId(),
                type: type, source: joined(data.source), metadata: data.metadata || {},
                count: null, fresh: false, running: false, waiting: false, outputs: []
            };
            const editable = cell.metadata.editable !== false;

            cell.root = element("section", "nb-cell nb-" + type);
            const head = cell.root.appendChild(element("div", "nb-head"));
            cell.label = head.appendChild(element("span", "nb-label", type === "code" ? "코드" : "설명"));
            // 수정도 삭제도 할 수 없는 설명은 본문처럼 단추 없이 보여 준다.
            head.hidden = type === "markdown" && !editable && cell.metadata.deletable === false;
            if (!editable) head.appendChild(element("span", "nb-tag", "수정 불가"));
            const tools = head.appendChild(element("div", "nb-tools"));

            const menu = element("details", "nb-menu");
            menu.appendChild(element("summary", "nb-button", "더 보기"));
            const items = menu.appendChild(element("div", "nb-items"));
            const item = function (label, handler) {
                return items.appendChild(button(label, "nb-item", function () {
                    menu.open = false;
                    handler();
                }));
            };
            cell.up = item("위로 이동", function () { move(cell, -1); });
            cell.down = item("아래로 이동", function () { move(cell, 1); });
            item("아래에 코드 셀 추가", function () { addCell("code", cells.indexOf(cell) + 1); });
            item("아래에 설명 셀 추가", function () { addCell("markdown", cells.indexOf(cell) + 1); });
            if (cell.metadata.deletable !== false) item("셀 삭제", function () { remove(cell); });
            menu.addEventListener("keydown", function (event) {
                if (event.key === "Escape") { menu.open = false; menu.firstChild.focus(); }
            });

            if (type === "code") {
                cell.runButton = tools.appendChild(button("실행", "nb-primary", function () { runMany([cell]); }));
                cell.untilButton = tools.appendChild(button("여기까지", "", function () { runUntil(cell); }));
                cell.untilButton.title = "처음부터 이 셀까지 차례로 실행";
                cell.untilButton.setAttribute("aria-label", "처음부터 이 셀까지 실행");
                tools.appendChild(menu);

                const keys = editable ? cell.root.appendChild(keyBar(cell)) : null;
                const holder = cell.root.appendChild(element("div", "nb-editor"));
                cell.output = cell.root.appendChild(element("div", "nb-outputs"));
                cell.outputs = (Array.isArray(data.outputs) ? data.outputs : []).map(readOutput).filter(Boolean);
                cell.count = Number.isInteger(data.execution_count) ? data.execution_count : null;
                cell.editor = NotebookEditor.create({
                    parent: holder, doc: cell.source, readOnly: !editable, label: "Python 코드",
                    onChange: function (value) { cell.source = value; changed(); },
                    onFocus: function (focused) {
                        cell.root.classList.toggle("nb-focus", focused);
                        if (keys) keys.classList.toggle("nb-open", focused);
                    },
                    onRun: function () { runMany([cell]); },
                    onRunNext: async function () {
                        const next = cells[cells.indexOf(cell) + 1];
                        if (await runMany([cell]) && next && next.type === "code") next.editor.focus();
                    }
                });
                paintOutputs(cell);
                paintCount(cell);
            } else {
                const view = cell.root.appendChild(element("div", "nb-text"));
                const area = cell.root.appendChild(element("textarea", "nb-source"));
                area.hidden = true;
                area.setAttribute("aria-label", "설명 편집");
                const fit = function () {
                    area.style.height = "auto";
                    area.style.height = area.scrollHeight + 4 + "px";
                };
                const paint = function () {
                    renderNotebookMarkdown(view, cell.source || "(빈 설명 셀)");
                };
                const toggle = element("button", "nb-button", "편집");
                toggle.type = "button";
                const finish = function () {
                    area.hidden = true; view.hidden = false; toggle.textContent = "편집"; paint();
                };
                cell.edit = function () {
                    if (!editable) return;
                    area.value = cell.source;
                    area.hidden = false; view.hidden = true; toggle.textContent = "완료";
                    fit(); area.focus();
                };
                toggle.addEventListener("click", function () {
                    if (area.hidden) cell.edit(); else finish();
                });
                area.addEventListener("input", function () { cell.source = area.value; fit(); changed(); });
                area.addEventListener("keydown", function (event) {
                    if (event.key === "Escape" ||
                        (event.key === "Enter" && !event.isComposing && (event.shiftKey || event.ctrlKey || event.metaKey))) {
                        event.preventDefault();
                        finish();
                        toggle.focus();
                    }
                });
                if (editable) {
                    tools.appendChild(toggle);
                    view.addEventListener("dblclick", cell.edit);
                }
                tools.appendChild(menu);
                paint();
            }
            return cell;
        }

        document.addEventListener("click", function (event) {
            root.querySelectorAll(".nb-menu[open]").forEach(function (menu) {
                if (!menu.contains(event.target)) menu.open = false;
            });
        });

        (options.content && Array.isArray(options.content.cells) ? options.content.cells : [])
            .forEach(function (data) { place(build(data), cells.length); });
        refresh();

        return {
            getContent: function () {
                return {
                    nbformat: 4, nbformat_minor: 5, metadata: metadata,
                    cells: cells.map(function (cell) {
                        const data = {
                            id: cell.id, cell_type: cell.type, metadata: cell.metadata, source: cell.source
                        };
                        if (cell.type === "code") {
                            data.execution_count = cell.count;
                            data.outputs = cell.outputs.map(function (output) {
                                return writeOutput(output, cell.count);
                            });
                        }
                        return data;
                    })
                };
            },
            isRunning: function () { return busy; },
            dispose: function () {
                runtime.dispose();
                barSize.disconnect();
                cells.forEach(function (cell) { if (cell.editor) cell.editor.destroy(); });
                root.textContent = "";
            }
        };
    };
})();
