/* 데이터 시각화 활동 화면: 학생 작업, 교사 미리보기, 읽기 전용 보기 */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const data = JSON.parse($("codap-data").textContent);
    const QUIET_MS = 4000;          // 마지막으로 고친 뒤 저장할 때까지
    const BIG_QUIET_MS = 30000;     // 자료가 큰 작업
    const BIG = 1000000;
    const RETRY_MS = 15000;

    let codap = null;
    let settled = false;            // 자료를 넣거나 되살리는 동안의 변경은 저장하지 않는다.
    let savedDocument = null;       // 서버에 있는 것과 같은 문서
    let documentDirty = false, answersDirty = false;
    let revision = data.revision;
    let timer = 0, saving = null, stopped = !data.can_save;
    let loaded = false;             // 자료나 저장한 작업을 다 넣었는지
    let unsent = !data.submitted;   // 마지막 제출 뒤에 바뀐 내용이 있는지
    const hooks = {};               // 평가 화면(codap-exam.js)이 넣는 것

    function status(text, bad) {
        $("codap-status").textContent = text;
        $("codap-status").classList.toggle("bad", !!bad);
    }

    // ----- 좁은 화면의 그래프·질문 전환 -----

    document.querySelectorAll("[data-tab]").forEach(function (button) {
        button.addEventListener("click", function () {
            // 아이패드의 화면 자판을 닫고, 자판 때문에 밀려 올라간 화면을 되돌린다.
            if (document.activeElement && document.activeElement !== button) document.activeElement.blur();
            window.scrollTo(0, 0);
            document.body.dataset.show = button.dataset.tab;
            // 질문 칸에 덮인 그래프로 자판 초점이 가지 않게 한다.
            if ($("codap-frame")) $("codap-frame").tabIndex = button.dataset.tab === "graph" ? 0 : -1;
            document.querySelectorAll("[data-tab]").forEach(function (item) {
                item.setAttribute("aria-pressed", String(item === button));
            });
        });
    });

    // ----- 질문과 답 -----

    const fields = {};

    function countAnswers() {
        const done = Object.keys(fields).filter(function (id) { return fields[id].value.trim() !== ""; }).length;
        const total = Object.keys(fields).length;
        if ($("codap-count")) $("codap-count").textContent = total ? " " + done + "/" + total : "";
        return total - done;
    }

    function paintQuestions() {
        const box = $("codap-questions");
        if (!box) return;
        data.questions.forEach(function (question, i) {
            const label = document.createElement("label");
            const text = document.createElement("span");
            const field = document.createElement("textarea");
            text.textContent = (i + 1) + ". " + question.text;
            field.maxLength = 5000;
            field.rows = 4;
            field.value = data.answers[question.id] || "";
            field.readOnly = data.mode === "student" && !data.can_save;
            field.addEventListener("input", function () {
                answersDirty = unsent = true;
                countAnswers();
                schedule(1500);
            });
            fields[question.id] = field;
            label.append(text, field);
            box.append(label);
        });
        countAnswers();
    }

    function answers() {
        const values = {};
        Object.keys(fields).forEach(function (id) { values[id] = fields[id].value; });
        return JSON.stringify(values);
    }

    // ----- 저장 -----

    function schedule(wait) {
        if (stopped) return;
        clearTimeout(timer);
        timer = setTimeout(save, wait);
        status("저장하지 않은 내용이 있습니다.");
    }

    function changed() {
        if (!settled || stopped) return;
        documentDirty = unsent = true;
        schedule(savedDocument && savedDocument.length > BIG ? BIG_QUIET_MS : QUIET_MS);
    }

    function save() {
        if (stopped || (!documentDirty && !answersDirty)) return Promise.resolve(true);
        if (!saving) saving = store("draft").finally(function () { saving = null; });
        return saving;
    }

    // 바뀐 것만 보낸다. 제출할 때는 모두 보낸다.
    async function store(action) {
        clearTimeout(timer);
        const submit = action === "submit";
        const values = { action: action, token: data.token, activity_id: data.activity_id, revision: revision, context: data.context };
        const withAnswers = submit || answersDirty;
        let json = null;

        try {
            if (submit || documentDirty) {
                documentDirty = false;
                json = await codap.document();
                if (submit || json !== savedDocument) {
                    values.document = await CodapBridge.pack(json);
                    values.graphs = await codap.graphCount();
                }
                if (submit) values.images = JSON.stringify(await codap.images());
            }
        } catch (error) {
            documentDirty = true;
            status(error.message + " 자동으로 다시 시도합니다.", true);
            timer = setTimeout(save, RETRY_MS);
            return false;
        }

        if (withAnswers) {
            answersDirty = false;
            values.answers = answers();
        }
        if (!values.document && !values.answers) {
            status("저장했습니다.");
            return true;
        }

        status(submit ? "제출하는 중입니다." : "저장하는 중입니다.");
        const answer = await CodapBridge.post("course_codap_work.php", values);

        if (answer.ok) {
            revision = answer.revision;
            if (json !== null) savedDocument = json;
            status("저장했습니다. " + new Date().toLocaleTimeString("ko-KR", { hour: "2-digit", minute: "2-digit" }));
            if (submit) unsent = documentDirty || answersDirty;
            if (documentDirty || answersDirty) schedule(QUIET_MS);
            if (hooks.time) hooks.time(answer.exam_left || 0);
            return submit ? answer : true;
        }

        if (json !== null) documentDirty = true;
        if (withAnswers) answersDirty = true;

        if (answer.reason === "conflict") {
            conflict(answer.revision);
        } else if (answer.reason === "context") {
            halt(answer.message);
            notice(answer.message, [["화면 새로고침", function () { location.reload(); }]]);
        } else if (answer.reason === "network" || answer.reason === "server") {
            status(answer.message, true);
            timer = setTimeout(save, RETRY_MS);
        } else {
            stopped = answer.reason === "closed" || answer.reason === "login" || answer.code === "exam_locked";
            status(answer.message || "저장하지 못했습니다.", true);
        }
        return false;
    }

    // 저장을 멈춘다. 화면을 닫을 때 저장하지 않았다는 안내도 나오지 않게 한다.
    function halt(text) {
        stopped = true;
        documentDirty = answersDirty = false;
        clearTimeout(timer);
        if ($("codap-submit")) $("codap-submit").disabled = true;
        if ($("codap-reset")) $("codap-reset").disabled = true;
        status(text, true);
    }

    function notice(text, buttons) {
        const box = $("codap-notice");
        box.textContent = "";
        box.hidden = !text;
        if (!text) return;
        const line = document.createElement("span");
        line.textContent = text;
        box.append(line);
        buttons.forEach(function (item) {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "button";
            button.textContent = item[0];
            button.addEventListener("click", item[1]);
            box.append(button);
        });
    }

    function conflict(latest) {
        stopped = true;
        status("저장을 멈췄습니다.", true);
        notice("다른 기기나 화면에서 이 활동을 저장했습니다. 어느 쪽을 이어서 쓸지 골라 주세요.", [
            ["저장된 내용 불러오기", function () { documentDirty = answersDirty = false; location.reload(); }],
            ["이 화면의 내용으로 바꾸기", function () {
                revision = latest;
                stopped = false;
                documentDirty = answersDirty = true;
                notice("");
                save();
            }]
        ]);
    }

    // ----- 제출 -----

    function paintHistory(list) {
        const box = $("codap-history");
        if (!box) return;
        box.hidden = !list.length;
        box.querySelector("summary").textContent = "제출 이력 " + list.length + "번";
        const items = box.querySelector("ul");
        items.textContent = "";
        list.forEach(function (item) {
            const row = document.createElement("li");
            // 평가 중에는 화면을 벗어나지 않도록 낸 것만 알린다.
            const link = document.createElement(data.context ? "span" : "a");
            if (!data.context) link.href = "course_codap_submission.php?submission_id=" + item.id;
            link.textContent = item.no + "번째 제출, " + item.at.slice(5, 16);
            row.append(link);
            if (item.grade) {
                const grade = document.createElement("p");
                grade.className = "feedback";
                grade.textContent = (item.grade.score !== null ? item.grade.score + "점 / " + item.grade.max + "점" : "") +
                    (item.grade.score !== null && item.grade.feedback ? "\n" : "") + item.grade.feedback;
                row.append(grade);
            }
            items.append(row);
        });
        if (list.some(function (item) { return item.grade; })) box.open = true;
    }

    function ask(text) {
        if (hooks.pause) hooks.pause();
        return confirm(text);
    }

    async function submit() {
        const empty = countAnswers();
        if (!ask(empty ? "답을 쓰지 않은 질문이 " + empty + "개 있습니다. 그대로 제출할까요?"
            : "지금 그래프와 답을 제출할까요? 다시 고쳐서 또 제출할 수 있습니다.")) return;
        const button = $("codap-submit");
        button.disabled = true;
        if (saving) await saving;
        if (!stopped) {
            saving = store("submit");
            const answer = await saving;
            saving = null;
            if (answer) {
                paintHistory(answer.submissions);
                status(answer.repeat ? "마지막 제출과 내용이 같아 새로 만들지 않았습니다." : "제출했습니다.");
            }
        }
        button.disabled = stopped;
    }

    // 평가 시간이 끝났을 때 묻지 않고 제출한다. 제출했거나 더 낼 것이 없으면 true.
    async function submitLast() {
        if (saving) await saving;
        if (!data.can_submit || !unsent) return true;
        if (stopped || !loaded) return false;
        saving = store("submit");
        const answer = await saving;
        saving = null;
        if (answer) paintHistory(answer.submissions);
        return Boolean(answer);
    }

    // ----- 시작 -----

    async function begin(json) {
        settled = loaded = false;
        $("codap-cover").hidden = false;
        if ($("codap-submit")) $("codap-submit").disabled = true;
        if ($("codap-reset")) $("codap-reset").disabled = true;
        try {
            if (codap) codap.close();
            codap = CodapBridge.open($("codap-frame"), { onChange: changed });
            const files = json || data.document ? null : CodapBridge.download(data.files || []);
            const text = json || (data.document ? CodapBridge.downloadDocument(data.document) : null);
            if (files) files.catch(function () {});
            if (text && text.catch) text.catch(function () {});
            await codap.ready;
            if (text) await codap.restore(await text);
            else if (files) await codap.insert(await files);
        } catch (error) {
            $("codap-cover").textContent = error.message || "그래프 도구를 열지 못했습니다. 새로고침해 주세요.";
            $("codap-cover").classList.add("bad");
            status("그래프 도구를 열지 못했습니다.", true);
            return;
        }
        $("codap-cover").hidden = true;
        loaded = true;
        // 되살린 직후 화면을 정리하면서 생기는 알림은 학생이 고친 것이 아니다.
        setTimeout(function () { settled = true; }, 1500);
        if ($("codap-submit")) $("codap-submit").disabled = stopped;
        if ($("codap-reset")) $("codap-reset").disabled = stopped && data.mode === "student";
        status(data.mode === "read" ? "여기서 바꾼 것은 저장되지 않습니다."
            : data.mode === "manager" ? "미리보기입니다. 저장되지 않습니다."
            : stopped ? data.closed : "고친 내용은 자동으로 저장됩니다.");
    }

    paintQuestions();
    paintHistory(data.submissions || []);

    if ($("codap-submit")) $("codap-submit").addEventListener("click", submit);
    if ($("codap-reset")) $("codap-reset").addEventListener("click", async function () {
        if (!ask("그래프와 표를 지우고 처음 자료로 다시 시작할까요? 질문에 쓴 답은 그대로 둡니다.")) return;
        if (saving) await saving;
        clearTimeout(timer);
        data.document = null;
        await begin(null);
        if (!stopped) {
            documentDirty = unsent = true;
            schedule(QUIET_MS);
        }
    });
    document.addEventListener("visibilitychange", function () {
        if (document.visibilityState === "hidden") save();
    });
    window.addEventListener("beforeunload", function (event) {
        if (!stopped && (documentDirty || answersDirty || saving)) event.preventDefault();
    });

    window.codapPage = { data: data, hooks: hooks, submitLast: submitLast, save: save, halt: halt, notice: notice };

    if ($("codap-frame")) begin(null);
    else status("");
})();
