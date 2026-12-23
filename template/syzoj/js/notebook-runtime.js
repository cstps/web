/*
 * Notebook 화면에서 분리 실행 프레임을 사용하는 연결 모듈
 *
 *   const runtime = createNotebookRuntime({
 *       container: document.body,
 *       onState: function (state, detail) {},  // starting | idle | loading | running | failed
 *       onFiles: function (files) {}           // 작업 폴더의 파일 목록 [{ name, size }]
 *   });
 *   const r = await runtime.run("1 + 1", { name: "<셀 1>", onOutput: function (stream, text) {}, onDisplay: function (item) {} });
 *   // item = { kind: "table" | "image" | "text", data, text, result }
 *   await runtime.putFile("자료.csv", arrayBuffer);  const buffer = await runtime.getFile("결과.xlsx");
 *   // result는 마지막 줄 값의 글자 표현이다. 화면 표시는 onDisplay로 받은 내용을 쓴다.
 *   // r = { status: "ok" | "error" | "interrupted" | "restarted", result, error, ms }
 *
 * 실행 결과는 학생 코드가 만든 값이다. 글자는 textContent로 넣고, 표 HTML은 그대로 넣지 말고
 * notebook-view.js처럼 허용한 요소만 새로 만들어 표시한다.
 */
(function () {
    "use strict";

    const MAX_CODE_BYTES = 200000;
    const MAX_TEXT = 300000;
    const MAX_IMAGE = 4000000;
    const MAX_FILE_BYTES = 20 * 1024 * 1024;

    function text(value) {
        return typeof value === "string" ? value.slice(0, MAX_TEXT) : null;
    }

    window.createNotebookRuntime = function (options) {
        const onState = options.onState || function () {};
        const onFiles = options.onFiles || function () {};
        const fileRequests = new Map();
        const channel = Array.from(
            crypto.getRandomValues(new Uint8Array(32)),
            function (value) { return value.toString(16).padStart(2, "0"); }
        ).join("");

        const queue = [];
        let engine = null;
        let current = null;
        let sequence = 0;
        let failure = null;

        const frame = document.createElement("iframe");
        frame.title = "Python 실행 환경";
        frame.hidden = true;
        frame.setAttribute("sandbox", "allow-scripts");
        frame.setAttribute("allow", "cross-origin-isolated");
        frame.src = "/notebook_run_frame.php?channel=" + channel;

        function send(data, transfer) {
            // 고유 출처 프레임이라 대상 출처를 지정할 수 없다. 프레임이 부모 출처와 식별자를 검사한다.
            frame.contentWindow.postMessage(Object.assign({ channel: channel }, data), "*", transfer || []);
        }

        function next() {
            if (!engine || current || !queue.length) return;
            current = queue.shift();
            send({ type: "run", id: current.id, name: current.name, code: current.code });
        }

        function finish(outcome) {
            const entry = current;
            current = null;
            if (entry) entry.resolve(outcome);
        }

        function cancelAll(status, message) {
            const outcome = { status: status, result: null, error: message || null, ms: 0 };
            finish(outcome);
            queue.splice(0).forEach(function (entry) { entry.resolve(outcome); });
            fileRequests.forEach(function (entry) {
                entry.reject(new Error("Python이 다시 시작되어 파일 작업을 마치지 못했습니다."));
            });
            fileRequests.clear();
        }

        function readDisplay(data) {
            const item = {
                kind: data.kind, data: null, text: text(data.text) || "", result: data.result === true
            };
            if (data.kind === "image") {
                if (
                    typeof data.data !== "string" || data.data.length > MAX_IMAGE ||
                    !/^iVBORw0KGgo[A-Za-z0-9+/]*={0,2}$/.test(data.data)
                ) return null;
                item.data = data.data;
            } else if (data.kind === "table") {
                item.data = text(data.data) || "";
            } else if (data.kind !== "text") {
                return null;
            }
            return item;
        }

        function fileRequest(message, transfer) {
            return new Promise(function (resolve, reject) {
                if (!engine) {
                    reject(new Error("Python이 아직 준비되지 않았습니다."));
                    return;
                }
                sequence += 1;
                message.id = sequence;
                fileRequests.set(sequence, { resolve: resolve, reject: reject });
                send(message, transfer);
            });
        }

        function receive(event) {
            if (event.source !== frame.contentWindow || event.origin !== "null") return;
            const data = event.data;
            if (!data || typeof data !== "object" || data.channel !== channel) return;

            if (data.type === "engine") {
                engine = {
                    version: String(data.version).slice(0, 40),
                    softInterrupt: data.softInterrupt === true
                };
                onState("idle", engine);
                next();
            } else if (data.type === "restarted") {
                engine = null;
                cancelAll("restarted");
                onState("starting", { reason: String(data.reason).slice(0, 40) });
            } else if (data.type === "fatal") {
                failure = text(data.message) || "실행 환경 오류";
                engine = null;
                cancelAll("error", failure);
                onState("failed", { message: failure });
            } else if (data.type === "files") {
                if (!Array.isArray(data.files)) return;
                onFiles(data.files.slice(0, 200).map(function (file) {
                    return { name: String(file.name).slice(0, 255), size: Number(file.size) || 0 };
                }));
            } else if (data.type === "file") {
                const entry = fileRequests.get(data.id);
                if (!entry) return;
                fileRequests.delete(data.id);
                if (data.ok === true) entry.resolve(data.buffer instanceof ArrayBuffer ? data.buffer : null);
                else entry.reject(new Error("파일을 처리하지 못했습니다."));
            } else if (!current || data.id !== current.id) {
                return;
            } else if (data.type === "loading") {
                onState("loading", {});
            } else if (data.type === "started") {
                onState("running", {});
            } else if (data.type === "output") {
                current.onOutput(
                    data.stream === "stderr" ? "stderr" : "stdout",
                    text(data.text) || ""
                );
            } else if (data.type === "display") {
                const item = readDisplay(data);
                if (item && item.result) current.result = item.text;
                if (item) current.onDisplay(item);
            } else if (data.type === "done") {
                finish({
                    status: ["ok", "interrupted"].indexOf(data.status) >= 0 ? data.status : "error",
                    result: current.result,
                    error: text(data.error),
                    ms: Number.isFinite(data.ms) ? data.ms : 0
                });
                onState("idle", engine);
                next();
            }
        }

        window.addEventListener("message", receive);
        onState("starting", {});
        options.container.appendChild(frame);

        return {
            run: function (code, settings) {
                settings = settings || {};
                return new Promise(function (resolve, reject) {
                    if (failure) {
                        reject(new Error(failure));
                    } else if (
                        typeof code !== "string" ||
                        new TextEncoder().encode(code).length > MAX_CODE_BYTES
                    ) {
                        reject(new Error("셀의 코드가 너무 깁니다."));
                    } else {
                        sequence += 1;
                        queue.push({
                            id: sequence, code: code, resolve: resolve, result: null,
                            name: String(settings.name || "<셀>").slice(0, 100),
                            onOutput: settings.onOutput || function () {},
                            onDisplay: settings.onDisplay || function () {}
                        });
                        next();
                    }
                });
            },
            // 작업 폴더에 파일을 넣는다. 재시작하면 사라지므로 다시 넣어야 한다.
            putFile: function (name, buffer) {
                if (!(buffer instanceof ArrayBuffer) || buffer.byteLength > MAX_FILE_BYTES) {
                    return Promise.reject(new Error("파일은 20MB까지 사용할 수 있습니다."));
                }
                return fileRequest({ type: "putFile", name: name, buffer: buffer }, [buffer]);
            },
            getFile: function (name) {
                return fileRequest({ type: "getFile", name: name });
            },
            // 실행 중인 셀을 멈추고 대기 중인 셀은 취소한다.
            interrupt: function () {
                queue.splice(0).forEach(function (entry) {
                    entry.resolve({ status: "interrupted", result: null, error: null, ms: 0 });
                });
                if (current) send({ type: "interrupt" });
            },
            // 변수를 모두 지우고 새로 시작한다.
            restart: function () {
                failure = null;
                send({ type: "restart" });
            },
            dispose: function () {
                window.removeEventListener("message", receive);
                cancelAll("restarted");
                frame.remove();
            }
        };
    };
})();
