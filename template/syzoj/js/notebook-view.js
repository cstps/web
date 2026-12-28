/*
 * Notebook 화면 (코드 셀, 설명 셀)
 *
 *   const notebook = createNotebook({
 *       root: element,
 *       content: ipynb 형식 객체 (nbformat 4),
 *       files: [{ name: "자료.csv", url: "/주소" }],   // 교사가 제공하는 자료 (선택)
 *       authoring: false,             // true이면 교사 편집: 잠금을 무시하고, 셀마다 학생 잠금을 정한다
 *       readOnly: false,              // true이면 실행만 할 수 있다 (제출본 보기)
 *       uploads: true,                // false이면 내 기기의 파일을 추가할 수 없다
 *       keep: { files: [{ id, name, size, url }], canSave: true, save(name, blob), remove(id) },
 *                                     // 서버에 보관하는 학생 파일 (선택). save와 remove는 새 목록을 돌려준다
 *       onChange: function () {}      // 내용이나 결과가 바뀔 때마다 호출
 *   });
 *   notebook.setFiles([{ name, url }]);   // 교사가 제공하는 자료 목록 바꾸기
 *   notebook.getContent();            // ipynb 형식으로 꺼내기
 *
 * 셀 metadata의 editable: false 는 내용 수정, deletable: false 는 삭제를 막는다. (Jupyter와 같은 이름)
 * 이는 화면에서의 안내용 제한이므로 제출 내용의 확인은 서버에서 따로 한다.
 */
(function () {
    "use strict";

    const FILE_TYPES = /\.(csv|tsv|txt|json|xlsx|xls)$/i;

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

    function sizeText(bytes) {
        return bytes < 1024 ? bytes + "B"
            : bytes < 1048576 ? (bytes / 1024).toFixed(1) + "KB" : (bytes / 1048576).toFixed(1) + "MB";
    }

    // 학생 코드가 만든 HTML을 그대로 넣지 않는다. 실행되지 않는 문서로 읽은 뒤
    // 표를 이루는 요소와 글자만 새로 만들고 속성은 칸 병합만 옮긴다.
    function safeTable(html) {
        const source = new DOMParser().parseFromString(html, "text/html").querySelector("table");
        if (!source) return null;
        const table = element("table", "nb-table");
        let left = 20000;

        Array.from(source.rows).forEach(function (row) {
            const header = row.parentNode && row.parentNode.nodeName === "THEAD";
            const section = table.lastChild && (table.lastChild.nodeName === "THEAD") === header
                ? table.lastChild : table.appendChild(document.createElement(header ? "thead" : "tbody"));
            const target = section.appendChild(document.createElement("tr"));
            Array.from(row.cells).forEach(function (cell) {
                if ((left -= 1) < 0) return;
                const copy = element(cell.nodeName === "TH" ? "th" : "td", "", cell.textContent.trim());
                copy.colSpan = Math.min(cell.colSpan, 1000);
                copy.rowSpan = Math.min(cell.rowSpan, 1000);
                target.appendChild(copy);
            });
        });

        const wrap = element("div", "nb-scroll");
        wrap.tabIndex = 0;
        wrap.setAttribute("role", "region");
        wrap.setAttribute("aria-label", "표");
        wrap.appendChild(table);
        const shape = /(\d+) rows × (\d+) columns/.exec(html);
        if (shape) wrap.appendChild(element("p", "nb-shape", "전체 " + shape[1] + "행 × " + shape[2] + "열 중 일부"));
        return wrap;
    }

    // 저장된 결과에서 표시할 수 있는 종류만 읽는다.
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
        if ((output.output_type === "execute_result" || output.output_type === "display_data") && output.data) {
            const plain = joined(output.data["text/plain"]);
            const image = joined(output.data["image/png"]).replace(/\s/g, "");
            const html = joined(output.data["text/html"]);
            const result = output.output_type === "execute_result";
            if (/^iVBORw0KGgo[A-Za-z0-9+/]*={0,2}$/.test(image)) return { kind: "image", data: image, text: "", result: false };
            if (/<table/i.test(html)) return { kind: "table", data: html, text: plain, result: result };
            return { kind: "text", text: plain, result: result };
        }
        return null;
    }

    function writeOutput(output, count) {
        if (output.kind === "text" || output.kind === "table" || output.kind === "image") {
            const data = {};
            if (output.kind === "image") data["image/png"] = output.data;
            if (output.kind === "table") data["text/html"] = output.data;
            data["text/plain"] = output.kind === "image" ? "<그래프>" : output.text;
            const item = { output_type: output.result ? "execute_result" : "display_data", metadata: {}, data: data };
            if (output.result) item.execution_count = count;
            return item;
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
        if (/^UnicodeDecodeError/m.test(text)) {
            return "한글 자료의 저장 방식이 다릅니다. read_csv의 괄호 안에 encoding=\"cp949\"를 추가해 보세요.";
        }
        if (/^FileNotFoundError/m.test(text)) return "파일 이름이 위의 ‘파일’ 목록과 똑같은지 확인해 주세요.";
        if (/^KeyError/m.test(text)) return "표에 이 이름의 열이 있는지 확인해 주세요. 띄어쓰기와 대소문자도 같아야 합니다.";
        if (/^NameError: name '/m.test(text)) {
            return "이 이름을 만든 앞의 셀을 먼저 실행했는지, 철자가 맞는지 확인해 주세요.";
        }
        if (/^IndentationError|^TabError/m.test(text)) return "줄 앞의 들여쓰기 칸 수를 확인해 주세요.";
        if (/^ModuleNotFoundError/m.test(text)) return "이 수업 환경에 없는 패키지이거나 이름이 잘못되었습니다.";
        return "";
    }

    window.createNotebook = function (options) {
        const root = options.root;
        const authoring = options.authoring === true;
        const readOnly = options.readOnly === true;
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
        const fileBox = root.appendChild(element("details", "nb-files"));
        const fileTitle = fileBox.appendChild(element("summary", "", "파일"));
        const fileList = fileBox.appendChild(element("ul", ""));
        const fileInput = element("input");
        fileInput.type = "file";
        fileInput.multiple = true;
        fileInput.hidden = true;
        fileInput.addEventListener("change", function () {
            const chosen = Array.from(fileInput.files);
            fileInput.value = "";
            addFiles(chosen);
        });
        fileBox.appendChild(fileInput);
        if (options.uploads !== false) fileBox.appendChild(button("내 기기에서 파일 추가", "", function () { fileInput.click(); }));
        const keep = options.keep || null;
        const canKeep = keep !== null && keep.canSave && options.uploads !== false;
        if (options.uploads !== false) fileBox.appendChild(element("p", "nb-dim", canKeep
            ? "추가한 파일은 보관되어 다음 차시에도 쓸 수 있습니다. 코드로 만든 파일은 ‘보관’을 눌러야 남습니다. CSV, Excel, 글 파일을 5개, 모두 합쳐 20MB까지 보관합니다."
            : "추가한 파일은 이 화면을 여는 동안만 쓸 수 있습니다. CSV, Excel, 글 파일을 20MB까지 추가할 수 있습니다."));

        // 재시작하면 Python의 파일도 사라지므로, 넣은 파일을 기억했다가 다시 넣는다.
        const inputs = new Map();
        let workFiles = [];
        (options.files || []).forEach(function (file) {
            inputs.set(file.name, { url: file.url, given: true, note: file.note });
        });
        function setKept(files) {
            inputs.forEach(function (input, name) {
                if (input.kept && !files.some(function (file) { return file.name === name; })) input.kept = null;
            });
            files.forEach(function (file) {
                const input = inputs.get(file.name);
                if (!input) inputs.set(file.name, { url: file.url, given: false, kept: file });
                else if (!input.given) input.kept = file;
            });
        }
        if (keep) setKept(keep.files);

        const list = root.appendChild(element("div", "nb-cells"));
        const footer = root.appendChild(element("div", "nb-add"));
        footer.hidden = readOnly;
        footer.appendChild(button("+ 코드 셀", "", function () { addCell("code", cells.length); }));
        footer.appendChild(button("+ 설명 셀", "", function () { addCell("markdown", cells.length); }));
        if (authoring) footer.appendChild(button("+ 답 칸", "", function () { addCell("answer", cells.length); }));
        if (authoring) footer.appendChild(button("+ 객관식 답 칸", "", function () { addCell("choice", cells.length); }));
        // 코드 없는 평가: 읽고 답하는 데 필요 없는 도구를 숨긴다.
        const simple = options.simple === true && !authoring;
        if (simple) bar.hidden = fileBox.hidden = footer.hidden = true;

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

        function paintFiles() {
            const names = new Map();
            inputs.forEach(function (input, name) {
                names.set(name, { size: null, note: input.error ? "불러오지 못함" :
                    input.note || (input.given ? "수업 자료" : input.kept ? "보관됨" : "내가 추가") });
            });
            workFiles.forEach(function (file) {
                const known = names.get(file.name);
                names.set(file.name, { size: file.size, note: known ? known.note : "코드로 만든 파일" });
            });
            fileTitle.textContent = "파일 " + (names.size ? names.size + "개" : "없음");
            fileList.textContent = "";
            names.forEach(function (file, name) {
                const row = fileList.appendChild(element("li"));
                row.appendChild(element("span", "nb-file", name));
                row.appendChild(element("span", "nb-dim",
                    file.note + (file.size === null ? "" : ", " + sizeText(file.size))));
                if (file.size !== null) {
                    row.appendChild(button("내려받기", "", function () { download(name); }));
                }
                const input = inputs.get(name) || {};
                if (!canKeep || input.given || !FILE_TYPES.test(name)) return;
                // 보관한 뒤 코드로 고쳐 쓴 파일은 다시 보관할 수 있게 한다.
                if (file.size !== null && (!input.kept || input.kept.size !== file.size)) {
                    row.appendChild(button(input.kept ? "바뀐 내용 보관" : "보관", "", function () { keepFile(name); }));
                }
                if (input.kept) row.appendChild(button("보관 삭제", "", function () { dropFile(name, input.kept); }));
            });
        }

        async function keepFile(name, blob) {
            try {
                const file = blob || new Blob([await runtime.getFile(name)]);
                const files = await keep.save(name, file);
                inputs.set(name, { blob: file, given: false });
                setKept(files);
                showNotice("‘" + name + "’ 파일을 보관했습니다.");
            } catch (error) {
                showNotice("‘" + name + "’ 파일을 보관하지 못했습니다. " + error.message);
            }
            paintFiles();
        }

        async function dropFile(name, file) {
            if (!confirm("보관한 ‘" + name + "’ 파일을 지울까요? 다른 차시에서도 사라지며 되돌릴 수 없습니다.")) return;
            try {
                setKept(await keep.remove(file.id));
                showNotice("‘" + name + "’ 파일을 보관함에서 지웠습니다. 이 화면을 닫을 때까지는 쓸 수 있습니다.");
            } catch (error) {
                showNotice(error.message);
            }
            paintFiles();
        }

        async function download(name) {
            try {
                const url = URL.createObjectURL(new Blob([await runtime.getFile(name)]));
                const link = element("a");
                link.href = url;
                link.download = name;
                root.appendChild(link);
                link.click();
                link.remove();
                setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
            } catch (error) {
                showNotice(error.message);
            }
        }

        async function putInput(name) {
            const input = inputs.get(name);
            try {
                if (!input.blob) {
                    const response = await fetch(input.url, { credentials: "same-origin" });
                    if (!response.ok) throw new Error("수업 자료 ‘" + name + "’을 불러오지 못했습니다.");
                    input.blob = await response.blob();
                }
                await runtime.putFile(name, await input.blob.arrayBuffer());
                input.error = false;
            } catch (error) {
                input.error = true;
                showNotice(error.message);
            }
            paintFiles();
        }

        async function addFiles(chosen) {
            const skipped = [];
            for (const file of chosen) {
                // 아이패드와 Mac은 한글 파일 이름의 자모를 나누어 저장하므로 하나로 합친다.
                const name = file.name.normalize("NFC").replace(/[\/\\\0]/g, "_").replace(/^\.+/, "").slice(-120);
                if (
                    file.size > 20 * 1024 * 1024 ||
                    !FILE_TYPES.test(name) ||
                    (inputs.get(name) && inputs.get(name).given)
                ) {
                    skipped.push(name);
                    continue;
                }
                const old = inputs.get(name);
                inputs.set(name, { blob: file, given: false, kept: old ? old.kept : null });
                if (ready) await putInput(name);
                if (canKeep) await keepFile(name, file);
            }
            paintFiles();
            if (skipped.length) {
                showNotice("추가하지 못한 파일: " + skipped.join(", ") + " (형식, 크기 또는 수업 자료와 같은 이름)");
            }
        }

        // 자료를 모두 넣은 뒤에 실행이 시작되게 한다.
        let ready = false;
        let filesReady = Promise.resolve();

        const idle = function () {};
        const runtime = simple ? { interrupt: idle, restart: idle, dispose: idle } : createNotebookRuntime({
            container: root,
            onFiles: function (files) { workFiles = files; paintFiles(); },
            onState: function (state, detail) {
                failed = state === "failed";
                if (state === "starting" || failed) {
                    ready = false;
                    workFiles = [];
                    paintFiles();
                } else if (state === "idle" && !ready) {
                    ready = true;
                    filesReady = Promise.all(Array.from(inputs.keys()).map(putInput));
                }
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
                : cell.count ? "코드 [" + cell.count + "]" + (cell.fresh || readOnly ? "" : " 이전 결과")
                : "코드";
            cell.root.classList.toggle("nb-running", cell.running === true);
            cell.root.classList.toggle("nb-stale", Boolean(cell.count) && !cell.fresh && !readOnly);
        }

        function paintOutputs(cell) {
            cell.output.textContent = "";
            cell.outputs.forEach(function (output) {
                if (output.kind === "image") {
                    const image = element("img", "nb-image");
                    image.alt = "코드로 그린 그래프";
                    image.src = "data:image/png;base64," + output.data;
                    cell.output.appendChild(image);
                    return;
                }
                const table = output.kind === "table" ? safeTable(output.data) : null;
                if (table) {
                    cell.output.appendChild(table);
                    return;
                }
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

        // Python이 준비되고 수업 자료가 모두 들어갈 때까지 기다린다.
        async function waitFiles() {
            while (!ready && !failed && !cancelled) {
                await new Promise(function (resolve) { setTimeout(resolve, 100); });
            }
            await filesReady;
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
                await waitFiles();
                if (cancelled) throw new Error("실행을 취소했습니다.");
                outcome = await runtime.run(cell.source, {
                    name: "<셀 " + (cells.indexOf(cell) + 1) + ">",
                    onOutput: function (stream, text) { append(cell, stream, text); },
                    onDisplay: function (item) {
                        cell.outputs.push(item);
                        paintOutputs(cell);
                    }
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
            const cell = build(type === "choice"
                ? { cell_type: "markdown", source: "", metadata: { deletable: false, answer: true, choice: 5 } }
                : type === "answer" ? { cell_type: "markdown", source: "1. \n2. ", metadata: { deletable: false, answer: true } }
                : { cell_type: type, source: "", metadata: {} });
            place(cell, index);
            if (type !== "code") cell.edit();
            else cell.editor.focus();
            changed();
        }

        // 객관식 답 칸. 고른 번호를 셀 내용으로 저장한다.
        function paintChoice(cell, editable) {
            const group = cell.root.appendChild(element("div", "nb-choices"));
            group.setAttribute("role", "radiogroup");
            group.setAttribute("aria-label", "고른 답");
            const paint = function () {
                group.querySelectorAll("input").forEach(function (input) { input.checked = input.value === cell.source; });
            };
            for (let number = 1; number <= cell.metadata.choice; number += 1) {
                const label = group.appendChild(element("label", "nb-choice"));
                const input = label.appendChild(element("input"));
                input.type = "radio";
                input.name = "nb-choice-" + cell.id;
                input.value = String(number);
                input.disabled = !editable || authoring;
                input.addEventListener("change", function () { cell.source = input.value; paint(); changed(); });
                label.appendChild(element("span", "", String(number)));
            }
            if (authoring) {
                const count = cell.root.appendChild(element("label", "nb-dim", "보기 수 "));
                const select = count.appendChild(element("select", "nb-select"));
                [2, 3, 4, 5].forEach(function (value) {
                    const option = select.appendChild(element("option", "", String(value)));
                    option.selected = value === cell.metadata.choice;
                });
                select.addEventListener("change", function () {
                    cell.metadata.choice = Number(select.value);
                    group.remove(); count.remove();
                    paintChoice(cell, editable);
                    changed();
                });
            }
            cell.edit = function () { const first = group.querySelector("input"); if (first) first.focus(); };
            paint();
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
                type: type, source: joined(data.source), metadata: Object.assign({}, data.metadata),
                count: null, fresh: false, running: false, waiting: false, outputs: []
            };
            const locked = function () { return cell.metadata.editable === false; };
            const editable = !readOnly && (authoring || !locked());
            const answer = type === "markdown" && cell.metadata.answer === true;

            cell.root = element("section", "nb-cell nb-" + type);
            const head = cell.root.appendChild(element("div", "nb-head"));
            cell.label = head.appendChild(element("span", "nb-label", type === "code" ? "코드" : answer ? "나의 답" : "설명"));
            // 수정도 삭제도 할 수 없는 설명은 본문처럼 단추 없이 보여 준다.
            if (answer) cell.root.classList.add("nb-answer-cell");
            head.hidden = type === "markdown" && !answer && !editable && (readOnly || cell.metadata.deletable === false);
            const tag = head.appendChild(element("span", "nb-tag", authoring ? "학생 수정 불가" : "수정 불가"));
            tag.hidden = !locked() || readOnly;
            const tools = head.appendChild(element("div", "nb-tools"));

            const menu = element("details", "nb-menu");
            menu.hidden = readOnly || simple;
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
            if (authoring) {
                item("아래에 답 칸 추가", function () { addCell("answer", cells.indexOf(cell) + 1); });
            }
            if (authoring && !answer) {
                const lock = item("", function () {
                    if (locked()) {
                        delete cell.metadata.editable;
                        delete cell.metadata.deletable;
                    } else {
                        cell.metadata.editable = false;
                        cell.metadata.deletable = false;
                    }
                    paintLock();
                    changed();
                });
                const paintLock = function () {
                    lock.textContent = locked() ? "학생 수정 허용" : "학생 수정 막기";
                    tag.hidden = !locked();
                };
                paintLock();
            }
            if (authoring || cell.metadata.deletable !== false) item("셀 삭제", function () { remove(cell); });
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
            } else if (answer) {
                // 답 칸은 편집 단추 없이 바로 쓸 수 있게 항상 열어 둔다.
                tools.appendChild(menu);
                if (cell.metadata.choice) {
                    paintChoice(cell, editable);
                } else if (!editable) {
                    cell.root.appendChild(element("div", "nb-answer-text", cell.source.trim() || "(답 없음)"));
                } else {
                    const area = cell.root.appendChild(element("textarea", "nb-source"));
                    area.value = cell.source;
                    area.rows = Math.max(3, cell.source.split("\n").length + 1);
                    area.setAttribute("aria-label", authoring ? "답 칸에 미리 넣을 글" : "나의 답");
                    const fit = function () {
                        area.style.height = "auto";
                        if (area.scrollHeight) area.style.height = area.scrollHeight + 4 + "px";
                    };
                    area.addEventListener("input", function () { cell.source = area.value; fit(); changed(); });
                    // 화면에 붙은 뒤 이미 쓴 글의 높이에 맞춘다.
                    requestAnimationFrame(fit);
                    cell.edit = function () { fit(); area.focus(); };
                    if (authoring) cell.root.appendChild(element("p", "nb-dim",
                        "학생이 답을 쓰는 칸입니다. 번호를 넣어 두면 번호마다 답을 썼는지 확인합니다."));
                }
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
        paintFiles();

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
            setFiles: function (files) {
                inputs.forEach(function (input, name) { if (input.given) inputs.delete(name); });
                files.forEach(function (file) { inputs.set(file.name, { url: file.url, given: true }); });
                if (ready) {
                    filesReady = filesReady.then(function () {
                        return Promise.all(files.map(function (file) {
                            return workFiles.some(function (item) { return item.name === file.name; })
                                ? null : putInput(file.name);
                        }));
                    });
                }
                paintFiles();
            },
            // 내용이 있는 코드 셀 수, 지금 결과가 있는 셀 수, 오류가 난 셀 수
            getProgress: function () {
                const code = cells.filter(function (cell) { return cell.type === "code" && cell.source.trim(); });
                const run = code.filter(function (cell) { return cell.fresh; });
                return {
                    total_cells: code.length, run_cells: run.length,
                    error_cells: run.filter(function (cell) {
                        return cell.outputs.some(function (output) { return output.kind === "error"; });
                    }).length
                };
            },
            // 답 칸마다 셀 id와 지금 쓴 글
            getAnswers: function () {
                return cells.filter(function (cell) { return cell.metadata.answer === true; })
                    .map(function (cell) { return { id: cell.id, text: cell.source }; });
            },
            showAnswer: function (id) {
                const cell = cells.find(function (item) { return item.id === id; });
                if (!cell) return;
                cell.root.scrollIntoView({ block: "center" });
                if (cell.edit) cell.edit();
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
