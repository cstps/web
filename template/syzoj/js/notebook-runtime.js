/*
 * Notebook 화면에서 분리 실행 프레임을 사용하는 연결 모듈
 *
 *   const runtime = createNotebookRuntime({
 *       container: document.body,
 *       onState: function (state, detail) {}   // starting | idle | loading | running | failed
 *   });
 *   const r = await runtime.run("1 + 1", { name: "<셀 1>", onOutput: function (stream, text) {} });
 *   // r = { status: "ok" | "error" | "interrupted" | "restarted", result, error, ms }
 *
 * 실행 결과는 학생 코드가 만든 값이므로 화면에는 textContent로만 넣는다.
 */
(function () {
    "use strict";

    const MAX_CODE_BYTES = 200000;
    const MAX_TEXT = 300000;

    function text(value) {
        return typeof value === "string" ? value.slice(0, MAX_TEXT) : null;
    }

    window.createNotebookRuntime = function (options) {
        const onState = options.onState || function () {};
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

        function send(data) {
            // 고유 출처 프레임이라 대상 출처를 지정할 수 없다. 프레임이 부모 출처와 식별자를 검사한다.
            frame.contentWindow.postMessage(Object.assign({ channel: channel }, data), "*");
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
            } else if (data.type === "done") {
                finish({
                    status: ["ok", "interrupted"].indexOf(data.status) >= 0 ? data.status : "error",
                    result: text(data.result),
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
                            id: sequence, code: code, resolve: resolve,
                            name: String(settings.name || "<셀>").slice(0, 100),
                            onOutput: settings.onOutput || function () {}
                        });
                        next();
                    }
                });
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
