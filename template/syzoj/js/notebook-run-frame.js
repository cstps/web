/*
 * Notebook 분리 실행 프레임 (notebook_run_frame.php 전용)
 *
 * 부모 화면 <-> 이 프레임 <-> Worker(Pyodide)
 * 프레임은 고유 출처라서 로그인 정보, 부모 화면, 브라우저 저장소에 접근할 수 없다.
 *
 * 받는 메시지 : run {id, name, code} | interrupt | restart
 *                putFile {id, name, buffer} | getFile {id, name}
 * 보내는 메시지: ready | loading | engine {version, softInterrupt} | started {id}
 *                output {id, stream, text} | display {id, kind, data, text, result}
 *                files {files} | file {id, ok, buffer} | done {id, status, error, ms} | restarted {reason} | fatal {message}
 */
(function () {
    "use strict";

    const ORIGIN = document.currentScript.dataset.origin;
    const CHANNEL = new URL(location.href).searchParams.get("channel");

    if (!ORIGIN || !/^[a-f0-9]{64}$/.test(CHANNEL || "")) return;

    const MAX_CODE_BYTES = 200000;
    const MAX_FILE_BYTES = 20 * 1024 * 1024;
    const INTERRUPT_WAIT_MS = 3000;
    const START_LIMIT_MS = 120000;

    // 이 함수는 문자열로 바뀌어 Worker에서 실행되므로 바깥 변수를 사용할 수 없다.
    function workerMain(origin) {
        const js = origin + "/template/syzoj/js/";
        const core = js + "vendor/pyodide-314.0.7/";
        const extra = js + "vendor/pyodide-notebook-314.0.7/";
        const MAX_OUTPUT = 200000;
        const MAX_RESULT = 100000;
        const FLUSH_MS = 50;
        const MAX_DISPLAYS = 20;
        const FONT = "/usr/share/fonts/NanumGothic.ttf";

        const BOOTSTRAP = [
            "import base64, builtins, io, os, sys, time, traceback, warnings",
            "import __main__",
            "from pyodide.code import eval_code_async",
            "",
            "os.environ['MPLBACKEND'] = 'agg'",
            "# Matplotlib 내부 코드가 내는 경고라서 학생이 고칠 수 없다.",
            "warnings.filterwarnings('ignore', message=r'The [xy] parameter as float was deprecated')",
            "",
            "def _input(prompt=''):",
            "    raise RuntimeError('Notebook에서는 input()을 사용할 수 없습니다. 변수에 값을 직접 넣어 주세요.')",
            "",
            "builtins.input = _input",
            "",
            "_graph_modules = ('matplotlib.', 'seaborn.axisgrid')",
            "",
            "# 그래프를 그리는 함수가 돌려주는 값은 그림으로 보여 주므로 글자로 표시하지 않는다.",
            "def _is_graph(value):",
            "    if isinstance(value, (list, tuple)) or type(value).__name__ == 'ndarray' and value.dtype == object:",
            "        items = list(value.flat) if hasattr(value, 'flat') else list(value)",
            "        return 0 < len(items) <= 1000 and any(_is_graph(v) for v in items)",
            "    return (type(value).__module__ + '.').startswith(_graph_modules)",
            "",
            "def _show(value, is_result):",
            "    sys.stdout.flush()",
            "    sys.stderr.flush()",
            "    pandas = sys.modules.get('pandas')",
            "    if pandas is not None and isinstance(value, pandas.DataFrame):",
            "        emit('table', value._repr_html_() or '', repr(value), is_result)",
            "    elif not _is_graph(value):",
            "        emit('text', None, repr(value), is_result)",
            "",
            "def display(*values):",
            "    for value in values:",
            "        figure = getattr(value, 'figure', value)",
            "        if hasattr(figure, 'savefig'):",
            "            _send(figure)",
            "            sys.modules['matplotlib.pyplot'].close(figure)",
            "        else:",
            "            _show(value, False)",
            "",
            "builtins.display = display",
            "",
            "def _send(figure):",
            "    sys.stdout.flush()",
            "    sys.stderr.flush()",
            "    width, height = figure.get_size_inches()",
            "    buffer = io.BytesIO()",
            "    dpi = max(20, min(144, 1600 / max(width, height, 1)))",
            "    figure.savefig(buffer, format='png', dpi=dpi, bbox_inches='tight')",
            "    emit('image', base64.b64encode(buffer.getvalue()).decode('ascii'), '', False)",
            "",
            "def _flush_figures(*args, **kwargs):",
            "    pyplot = sys.modules.get('matplotlib.pyplot')",
            "    if pyplot is None:",
            "        return",
            "    try:",
            "        for number in pyplot.get_fignums():",
            "            figure = pyplot.figure(number)",
            "            if figure.axes or figure.texts:",
            "                _send(figure)",
            "    finally:",
            "        pyplot.close('all')",
            "",
            "def setup_graphs(path):",
            "    import matplotlib",
            "    from matplotlib import font_manager, pyplot",
            "    font_manager.fontManager.addfont(path)",
            "    # 다른 교재의 글꼴 이름을 그대로 써도, seaborn이 글꼴을 바꿔도 한글이 보이게 한다.",
            "    for name in ('Arial', 'Malgun Gothic', 'AppleGothic', 'NanumBarunGothic', 'Gulim'):",
            "        font_manager.fontManager.ttflist.append(font_manager.FontEntry(fname=path, name=name))",
            "    for params in (matplotlib.rcParams, matplotlib.rcParamsDefault):",
            "        params['font.family'] = ['NanumGothic', 'DejaVu Sans']",
            "        params['axes.unicode_minus'] = False",
            "    pyplot.show = _flush_figures",
            "",
            "def list_files():",
            "    found = []",
            "    with os.scandir('/home/pyodide') as entries:",
            "        for entry in entries:",
            "            if entry.is_file(follow_symlinks=False) and not entry.name.startswith('.'):",
            "                info = entry.stat()",
            "                found.append([entry.name, info.st_size, info.st_mtime])",
            "    return sorted(found)[:200]",
            "",
            "async def run_cell(code, name):",
            "    started = time.perf_counter()",
            "    status, error = 'ok', None",
            "    try:",
            "        value = await eval_code_async(code, __main__.__dict__, filename=name)",
            "        if value is not None:",
            "            _show(value, True)",
            "        _flush_figures()",
            "    except KeyboardInterrupt:",
            "        status = 'interrupted'",
            "    except BaseException as exc:",
            "        status = 'error'",
            "        tb = exc.__traceback__",
            "        while tb is not None and tb.tb_frame.f_code.co_filename != name:",
            "            tb = tb.tb_next",
            "        error = ''.join(traceback.format_exception(type(exc), exc, tb))",
            "        # 오류가 난 셀에서 그리다 만 그림이 다음 셀에 나타나지 않게 한다.",
            "        if 'matplotlib.pyplot' in sys.modules:",
            "            sys.modules['matplotlib.pyplot'].close('all')",
            "    sys.stdout.flush()",
            "    sys.stderr.flush()",
            "    return [status, error, (time.perf_counter() - started) * 1000]"
        ].join("\n");

        let python = null;
        let runCell = null;
        let flag = null;
        let currentId = null;
        let used = 0;
        let displays = 0;
        let setupGraphs = null;
        let numpyReady = false;
        let listFiles = null;
        let filesSeen = "";
        let pending = [];
        let pendingStream = "";
        let flushedAt = 0;

        function flush() {
            if (pending.length && currentId !== null) {
                self.postMessage({
                    type: "output", id: currentId,
                    stream: pendingStream, text: pending.join("")
                });
            }
            pending = [];
            flushedAt = Date.now();
        }

        // 출력이 끝없이 나와도 화면이 멈추지 않도록 모아서 보내고 총량을 제한한다.
        function writer(stream) {
            const decoder = new TextDecoder();
            return {
                write: function (bytes) {
                    let text = decoder.decode(bytes, { stream: true });
                    if (used <= MAX_OUTPUT && text) {
                        if (stream !== pendingStream) flush();
                        pendingStream = stream;
                        if (used + text.length > MAX_OUTPUT) {
                            text = text.slice(0, MAX_OUTPUT - used) +
                                "\n… 출력이 너무 길어 이후 내용을 생략했습니다.\n";
                            used = MAX_OUTPUT + 1;
                        } else {
                            used += text.length;
                        }
                        pending.push(text);
                        if (Date.now() - flushedAt > FLUSH_MS) flush();
                    }
                    return bytes.length;
                }
            };
        }

        function clip(text) {
            if (typeof text !== "string") return null;
            return text.length > MAX_RESULT
                ? text.slice(0, MAX_RESULT) + "\n… 결과가 너무 길어 이후 내용을 생략했습니다."
                : text;
        }

        // Python에서 표, 그림, 결과를 보낼 때 부른다. 앞서 출력한 글자가 먼저 나오도록 순서를 지킨다.
        function emit(kind, data, text, isResult) {
            if (currentId === null) return;
            flush();
            displays += 1;
            if (displays > MAX_DISPLAYS) {
                if (displays === MAX_DISPLAYS + 1) {
                    self.postMessage({
                        type: "output", id: currentId, stream: "stderr",
                        text: "표와 그림이 너무 많아 이후 내용을 생략했습니다.\n"
                    });
                }
                return;
            }
            self.postMessage({
                type: "display", id: currentId, kind: String(kind),
                data: typeof data === "string" ? data : null,
                text: clip(String(text)), result: isResult === true
            });
        }

        function sendFiles() {
            const proxy = listFiles();
            const files = proxy.toJs();
            proxy.destroy();
            const seen = JSON.stringify(files);
            if (seen === filesSeen) return;
            filesSeen = seen;
            self.postMessage({
                type: "files",
                files: files.map(function (file) { return { name: file[0], size: file[1] }; })
            });
        }

        // import 문에는 없지만 pandas가 필요로 하는 패키지를 함께 준비한다.
        function hiddenPackages(code) {
            const names = [];
            if (/\.(plot|hist|boxplot)\b/.test(code)) names.push("matplotlib");
            if (/read_excel|to_excel|ExcelWriter/.test(code)) names.push("openpyxl");
            if (/\.xls\b/i.test(code)) names.push("xlrd");
            if (/spearman|kendall/.test(code)) names.push("scipy");
            return names.filter(function (name) { return !python.loadedPackages[name]; });
        }

        async function prepare(code) {
            const quiet = { messageCallback: function () {}, errorCallback: function () {} };
            await python.loadPackagesFromImports(code, quiet);
            const names = hiddenPackages(code);
            if (names.length) await python.loadPackage(names, quiet);

            // np.float64(14.5) 대신 14.5로 보이게 한다.
            if (python.loadedPackages.numpy && !numpyReady) {
                python.runPython(
                    "import numpy; numpy.set_printoptions(legacy='1.25')",
                    { globals: python.globals.get("dict")() }
                );
                numpyReady = true;
            }

            if (python.loadedPackages.matplotlib && setupGraphs) {
                const response = await fetch(extra + "fonts/NanumGothic-Regular.ttf");
                if (!response.ok) throw new Error("한글 글꼴을 불러오지 못했습니다.");
                python.FS.mkdirTree(FONT.replace(/\/[^/]*$/, ""));
                python.FS.writeFile(FONT, new Uint8Array(await response.arrayBuffer()));
                setupGraphs(FONT);
                setupGraphs = null;
            }
        }

        async function init(buffer) {
            const loader = await import(core + "pyodide.mjs");
            python = await loader.loadPyodide({
                indexURL: core,
                lockFileURL: extra + "pyodide-lock.json",
                packageBaseUrl: extra + "packages/",
                stdout: function () {},
                stderr: function () {}
            });
            python.setStdout(writer("stdout"));
            python.setStderr(writer("stderr"));

            // 실제 차단은 CSP가 한다. WebKit은 차단한 요청의 실패를 알리지 않아 셀이 멈추므로 바로 오류를 낸다.
            const originalFetch = self.fetch.bind(self);
            self.fetch = function (input, init) {
                const url = String(input && input.url || input);
                return url.indexOf(core) === 0 || url.indexOf(extra) === 0
                    ? originalFetch(input, init)
                    : Promise.reject(new TypeError("Notebook에서는 인터넷에 접속할 수 없습니다."));
            };

            const scope = python.globals.get("dict")();
            scope.set("emit", emit);
            python.runPython(BOOTSTRAP, { globals: scope });
            runCell = scope.get("run_cell");
            setupGraphs = scope.get("setup_graphs");
            listFiles = scope.get("list_files");

            if (buffer) {
                flag = new Uint8Array(buffer);
                python.setInterruptBuffer(flag);
            }
            self.postMessage({ type: "engine", version: python.version, shared: flag !== null });
        }

        async function run(request) {
            currentId = request.id;
            used = 0;
            displays = 0;
            const reply = {
                type: "done", id: request.id,
                status: "error", error: null, ms: 0
            };

            try {
                self.postMessage({ type: "loading", id: request.id });
                try {
                    await prepare(request.code);
                } catch (error) {
                    // 문법 오류는 아래 실행 단계에서 줄 번호와 함께 알려 준다.
                    if (!(error instanceof python.ffi.PythonError)) throw error;
                }

                if (flag) flag[0] = 0;
                self.postMessage({ type: "started", id: request.id });

                const proxy = await runCell(request.code, request.name);
                const value = proxy.toJs();
                proxy.destroy();
                reply.status = value[0];
                reply.error = clip(value[1]);
                reply.ms = value[2];
            } catch (error) {
                // 중지 신호가 실행 전후의 짧은 순간에 도착한 경우를 구분한다.
                const text = String(error && error.message || error);
                reply.status = /KeyboardInterrupt/.test(text) ? "interrupted" : "error";
                reply.error = reply.status === "error" ? clip(text) : null;
            }

            flush();
            currentId = null;
            try { sendFiles(); } catch (error) { /* 파일 목록은 다음 실행 때 다시 보낸다. */ }
            self.postMessage(reply);
        }

        function file(request) {
            const path = "/home/pyodide/" + request.name;
            const reply = { type: "file", id: request.id, ok: false, buffer: null };
            const transfer = [];
            try {
                if (request.type === "putFile") {
                    python.FS.writeFile(path, new Uint8Array(request.buffer));
                } else {
                    const bytes = python.FS.readFile(path);
                    reply.buffer = bytes.buffer.byteLength === bytes.byteLength
                        ? bytes.buffer : bytes.slice().buffer;
                    transfer.push(reply.buffer);
                }
                reply.ok = true;
            } catch (error) { /* ok: false 로 알린다. */ }
            self.postMessage(reply, transfer);
            sendFiles();
        }

        let shared = null;
        let chain = Promise.resolve();

        self.addEventListener("message", function (event) {
            const data = event.data;
            chain = chain.then(function () {
                if (data.type === "shared") { shared = data.buffer; return; }
                if (data.type === "init") return init(shared);
                if (data.type === "run") return run(data);
                if (data.type === "putFile" || data.type === "getFile") return file(data);
            }).catch(function (error) {
                self.postMessage({
                    type: "fatal",
                    message: String(error && error.message || error).slice(0, 2000)
                });
            });
        });
    }

    let worker = null;
    let flag = null;
    let active = null;
    let executing = false;
    let timer = null;
    let startTimer = null;

    function report(data, transfer) {
        parent.postMessage(Object.assign({ channel: CHANNEL }, data), ORIGIN, transfer || []);
    }

    function boot() {
        const buffer = self.crossOriginIsolated && typeof SharedArrayBuffer === "function"
            ? new SharedArrayBuffer(1) : null;

        flag = null;
        clearTimeout(startTimer);
        startTimer = setTimeout(function () {
            report({
                type: "fatal",
                message: "Python 실행 환경을 시작하지 못했습니다. 인터넷 연결을 확인한 뒤 다시 시작해 주세요."
            });
        }, START_LIMIT_MS);

        // blob: 주소의 module Worker는 고유 출처 프레임에서 거부되므로 data: 주소를 쓴다.
        const created = new Worker(
            "data:text/javascript;charset=utf-8," + encodeURIComponent(
                "(" + workerMain.toString() + ")(" + JSON.stringify(ORIGIN) + ");"
            ),
            { type: "module", credentials: "omit" }
        );
        worker = created;

        created.addEventListener("message", function (event) {
            if (worker !== created) return;
            const data = event.data;
            if (!data || typeof data !== "object") return;

            if (data.type === "engine") {
                clearTimeout(startTimer);
                flag = data.shared === true && buffer ? new Uint8Array(buffer) : null;
                report({
                    type: "engine", version: String(data.version),
                    softInterrupt: flag !== null
                });
                return;
            }
            if (data.type === "fatal") {
                clearTimeout(startTimer);
                report({ type: "fatal", message: String(data.message) });
                return;
            }
            if (data.type === "files" || data.type === "file") {
                report(data, data.buffer ? [data.buffer] : []);
                return;
            }
            if (active === null || data.id !== active) return;
            if (data.type === "started") executing = true;
            if (data.type === "done") {
                clearTimeout(timer);
                active = null;
                executing = false;
            }
            if (["loading", "started", "output", "display", "done"].indexOf(data.type) >= 0) {
                report(data);
            }
        });

        created.addEventListener("error", function (event) {
            if (worker !== created) return;
            clearTimeout(startTimer);
            report({ type: "fatal", message: event.message || "실행 환경을 시작하지 못했습니다." });
        });

        // WebKit(iPad, iPhone, Safari)은 공유 메모리가 든 메시지를 이 Worker에 전달하지 않는다.
        // 따로 먼저 보내고, Worker가 받았다고 알린 경우에만 변수 유지 중지를 사용한다.
        if (buffer) created.postMessage({ type: "shared", buffer: buffer });
        created.postMessage({ type: "init" });
    }

    // Worker를 새로 만들면 모든 변수가 사라진다.
    function restart(reason) {
        clearTimeout(timer);
        if (worker) worker.terminate();
        active = null;
        executing = false;
        report({ type: "restarted", reason: reason });
        boot();
    }

    window.addEventListener("message", function (event) {
        if (event.source !== parent || event.origin !== ORIGIN) return;
        const data = event.data;
        if (!data || typeof data !== "object" || data.channel !== CHANNEL) return;

        if (data.type === "restart") {
            restart("requested");
        } else if (data.type === "interrupt") {
            if (active === null) return;
            if (flag && executing) {
                flag[0] = 2;
                clearTimeout(timer);
                timer = setTimeout(function () { restart("interrupt"); }, INTERRUPT_WAIT_MS);
            } else {
                restart("interrupt");
            }
        } else if (data.type === "putFile" || data.type === "getFile") {
            if (
                !Number.isSafeInteger(data.id) ||
                typeof data.name !== "string" ||
                !data.name || data.name.length > 120 || /[\/\\\0]|^\./.test(data.name) ||
                (data.type === "putFile" && !(
                    data.buffer instanceof ArrayBuffer && data.buffer.byteLength <= MAX_FILE_BYTES
                ))
            ) return;
            worker.postMessage({
                type: data.type, id: data.id, name: data.name, buffer: data.buffer
            }, data.buffer ? [data.buffer] : []);
        } else if (data.type === "run") {
            if (
                active !== null ||
                !Number.isSafeInteger(data.id) ||
                typeof data.name !== "string" || data.name.length > 100 ||
                typeof data.code !== "string" ||
                new TextEncoder().encode(data.code).length > MAX_CODE_BYTES
            ) return;
            active = data.id;
            worker.postMessage({ type: "run", id: data.id, name: data.name, code: data.code });
        }
    });

    window.addEventListener("pagehide", function () {
        if (worker) worker.terminate();
        worker = null;
    });

    report({ type: "ready" });
    boot();
})();
