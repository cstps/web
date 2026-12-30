/*
 * 분리된 화면(/codap/frame.php)에서 실행되는 CODAP과 주고받는 연결 모듈.
 *   const codap = CodapBridge.open(iframe, { onChange, onFail });
 *   await codap.ready;  await codap.insert(files);  await codap.restore(json);
 *   const json = await codap.document();  const images = await codap.images();
 */
window.CodapBridge = (function () {
    "use strict";

    const START_MS = 60000;
    const DOCUMENT_MS = 30000;
    const CHUNK = 500;
    const MAX_ROWS = 20000;
    const MAX_COLS = 60;
    const MAX_IMAGES = 4;
    const MAX_IMAGE = 600000;

    // ----- CSV -----

    function decode(buffer) {
        let text;
        try {
            text = new TextDecoder("utf-8", { fatal: true }).decode(buffer);
        } catch (error) {
            text = new TextDecoder("euc-kr").decode(buffer);    // 공공 데이터에 많은 CP949
        }
        return text.replace(/^\uFEFF/, "");
    }

    function parse(text) {
        const rows = [];
        let row = [], cell = "", quoted = false;
        const endRow = function () {
            row.push(cell);
            cell = "";
            if (row.length > 1 || row[0] !== "") rows.push(row);
            row = [];
        };
        for (let i = 0; i < text.length; i++) {
            const ch = text[i];
            if (quoted) {
                if (ch !== '"') cell += ch;
                else if (text[i + 1] === '"') { cell += '"'; i++; }
                else quoted = false;
            } else if (ch === '"' && cell === "") {
                quoted = true;
            } else if (ch === ",") {
                row.push(cell);
                cell = "";
            } else if (ch === "\n" || ch === "\r") {
                if (ch === "\r" && text[i + 1] === "\n") i++;
                endRow();
            } else {
                cell += ch;
            }
        }
        endRow();
        return rows;
    }

    function table(buffer, name) {
        const rows = parse(decode(buffer));
        const used = new Set();
        const head = (rows.shift() || []).map(function (value, i) {
            const base = value.trim() || "열" + (i + 1);
            let title = base;
            for (let n = 2; used.has(title); n++) title = base + "_" + n;
            used.add(title);
            return title;
        });
        if (!rows.length) throw new Error("‘" + name + "’에 자료가 없습니다. 첫 줄은 열 이름이어야 합니다.");
        if (rows.length > MAX_ROWS || head.length > MAX_COLS) {
            throw new Error("‘" + name + "’은 너무 큽니다. " + MAX_ROWS.toLocaleString() + "행, " + MAX_COLS + "열까지 쓸 수 있습니다.");
        }
        return { head: head, rows: rows };
    }

    // ----- 그림 -----

    // 큰 그림은 줄여서 PNG의 base64만 돌려준다.
    function shrink(uri) {
        return new Promise(function (resolve) {
            const image = new Image();
            image.onerror = function () { resolve(null); };
            image.onload = function () {
                for (const width of [900, 600, 400]) {
                    const scale = Math.min(1, width / image.naturalWidth);
                    const canvas = document.createElement("canvas");
                    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
                    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
                    const pen = canvas.getContext("2d");
                    pen.fillStyle = "#fff";
                    pen.fillRect(0, 0, canvas.width, canvas.height);
                    pen.drawImage(image, 0, 0, canvas.width, canvas.height);
                    const data = canvas.toDataURL("image/png").split(",")[1] || "";
                    if (data && data.length <= MAX_IMAGE) return resolve(data);
                }
                resolve(null);
            };
            image.src = uri;
        });
    }

    // ----- 연결 -----

    function open(frame, options) {
        options = options || {};
        let waiting = null, isReady = false, readyDone, readyFail;
        const ready = new Promise(function (resolve, reject) { readyDone = resolve; readyFail = reject; });
        // 분리된 화면의 주소는 null이라 *를 쓴다. iframe-phone이 보낸 창을 확인한다.
        const phone = new iframePhone.IframePhoneRpcEndpoint(receive, "data-interactive", frame, "*");

        function receive(message, reply) {
            (Array.isArray(message) ? message : [message]).forEach(function (item) {
                if (!item || typeof item !== "object") return;
                if (item.message === "codap-present") {
                    isReady = true;
                    readyDone();
                }
                if (item.action !== "notify") return;
                if (item.values && item.values.operation === "newDocumentState") {
                    if (waiting) waiting(item.values.state);
                } else if (options.onChange) {
                    options.onChange();
                }
            });
            reply({ success: true });
        }

        function call(request) {
            return new Promise(function (resolve) { phone.call(request, resolve); });
        }

        async function must(request) {
            const answer = await call(request);
            if (answer && answer.success === false) throw new Error("CODAP이 요청을 처리하지 못했습니다.");
            return answer;
        }

        async function insert(files) {
            for (let n = 0; n < files.length; n++) {
                const data = table(files[n].buffer, files[n].name);
                const title = files[n].name.replace(/\.[^.]+$/, "");
                const context = "data" + (n + 1);
                await must({ action: "create", resource: "dataContext", values: {
                    name: context, title: title,
                    collections: [{ name: "자료", title: "자료", attrs: data.head.map(function (name) { return { name: name }; }) }]
                } });
                for (let i = 0; i < data.rows.length; i += CHUNK) {
                    await must({ action: "create", resource: "dataContext[" + context + "].item",
                        values: data.rows.slice(i, i + CHUNK).map(function (row) {
                            const item = {};
                            data.head.forEach(function (name, c) { item[name] = row[c] === undefined ? "" : row[c]; });
                            return item;
                        }) });
                }
                await must({ action: "create", resource: "component", values: { type: "caseTable", dataContext: context } });
            }
            if (files.length) {
                await must({ action: "create", resource: "component", values: {
                    type: "graph", dataContext: "data1",
                    dimensions: frame.clientWidth >= 900 ? { width: 480, height: 420 } : { width: 320, height: 320 }
                } });
            }
        }

        // 지금 화면의 CODAP 문서를 JSON 글로 받는다.
        let current = null;
        function documentJson() {
            if (!current) {
                current = new Promise(function (resolve, reject) {
                    const timer = setTimeout(function () { reject(new Error("작업 내용을 받지 못했습니다.")); }, DOCUMENT_MS);
                    waiting = function (state) {
                        clearTimeout(timer);
                        resolve(JSON.stringify(state));
                    };
                    phone.call({ action: "get", resource: "document" }, function () {});
                }).finally(function () { waiting = null; current = null; });
            }
            return current;
        }

        async function graphs() {
            const answer = await call({ action: "get", resource: "componentList" });
            return (answer && answer.success && Array.isArray(answer.values) ? answer.values : [])
                .filter(function (item) { return item.type === "graph"; });
        }

        async function images() {
            const list = [];
            for (const graph of (await graphs()).slice(0, MAX_IMAGES)) {
                const answer = await call({ action: "get", resource: "dataDisplay[" + graph.id + "]" });
                const uri = answer && answer.success && answer.values && answer.values.exportDataUri;
                const image = typeof uri === "string" && uri.startsWith("data:image/") ? await shrink(uri) : null;
                if (image) list.push(image);
            }
            return list;
        }

        frame.src = "/codap/frame.php?lang=ko&embeddedServer=yes&noEntryModal&hideSplashScreen=yes&suppressUnsavedWarning=yes&n=" + Date.now();
        setTimeout(function () {
            if (!isReady) readyFail(new Error("그래프 도구가 시작되지 않았습니다. 인터넷 연결을 확인하고 새로고침해 주세요."));
        }, START_MS);

        return {
            ready: ready, insert: insert, document: documentJson, images: images,
            graphCount: async function () { return (await graphs()).length; },
            restore: function (json) { return must({ action: "update", resource: "document", values: JSON.parse(json) }); },
            close: function () { phone.disconnect(); }
        };
    }

    // 보낼 때 줄일 수 있는 브라우저에서는 gzip으로 줄인다.
    async function pack(json) {
        const blob = new Blob([json]);
        if (typeof CompressionStream !== "function") return blob;
        try {
            return await new Response(blob.stream().pipeThrough(new CompressionStream("gzip"))).blob();
        } catch (error) {
            return blob;
        }
    }

    async function download(files) {
        return Promise.all(files.map(async function (file) {
            const response = await fetch(file.url, { credentials: "same-origin" });
            if (!response.ok) throw new Error("‘" + file.name + "’을 받지 못했습니다. 새로고침해 주세요.");
            return { name: file.name, buffer: await response.arrayBuffer() };
        }));
    }

    async function downloadDocument(url) {
        const response = await fetch(url, { credentials: "same-origin" });
        if (!response.ok) throw new Error("저장한 작업을 받지 못했습니다. 새로고침해 주세요.");
        return response.text();
    }

    async function post(url, values) {
        const body = new FormData();
        Object.keys(values).forEach(function (name) {
            if (values[name] !== undefined && values[name] !== null) body.append(name, values[name]);
        });
        try {
            const response = await fetch(url, { method: "POST", body: body, credentials: "same-origin" });
            return await response.json();
        } catch (error) {
            return { ok: false, reason: "network", message: "연결이 끊겼습니다. 자동으로 다시 시도합니다." };
        }
    }

    return { open: open, pack: pack, download: download, downloadDocument: downloadDocument, post: post };
})();
