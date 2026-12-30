/*
 * 학생 Notebook 작업: 자동저장, 복구, 제출 (course_notebook_view.php 전용)
 *
 * - 고친 뒤 2초가 지나면 저장하고, 계속 고치는 중에도 15초마다 저장한다.
 * - 다른 앱으로 넘어가거나 화면을 닫을 때 바로 저장한다. (아이패드·휴대전화는 이때 화면이 종료될 수 있다)
 * - 저장하지 못한 내용은 이 기기에 보관했다가 다음에 열 때 되살릴 수 있게 한다.
 */
(function () {
    "use strict";

    const WAIT_MS = 2000;
    const MAX_WAIT_MS = 15000;
    const RETRY_MS = [5000, 15000, 30000, 60000];
    const KEEPALIVE_BYTES = 60000;      // 브라우저가 화면을 닫은 뒤에도 보내 주는 요청의 한도
    const MAX_SUBMISSION = 5500000;

    window.createNotebookWork = function (options) {
        const work = options.work;
        const $ = function (id) { return document.getElementById(id); };
        const status = $("nb-work-status");
        const notices = $("nb-work-notice");

        let saved = snapshot();
        let timer = null;
        let firstChange = 0;
        let sending = false;
        let again = false;
        let failures = 0;
        let stopped = !work.can_save;
        let submitting = false;
        const hooks = {};       // 평가 화면(notebook-exam.js)이 남은 시간을 받는 곳

        // 실행 결과를 뺀 내용. 저장이 필요한지 비교하는 기준이 된다.
        function plain() {
            const content = options.notebook().getContent();
            content.cells.forEach(function (cell) {
                if (cell.cell_type === "code") { cell.outputs = []; cell.execution_count = null; }
            });
            return JSON.stringify(content);
        }

        function snapshot() {
            return plain() + JSON.stringify(options.notebook().getProgress());
        }

        function say(text, bad) {
            if (!status) return;
            status.textContent = text;
            status.classList.toggle("nb-warning", bad === true);
        }

        function clock() {
            return new Date().toLocaleTimeString("ko-KR", { hour: "2-digit", minute: "2-digit" });
        }

        function notice(text, actions) {
            const box = document.createElement("div");
            box.className = "nb-notice";
            box.setAttribute("role", "alert");
            const label = document.createElement("span");
            label.textContent = text;
            box.appendChild(label);
            actions.forEach(function (action) {
                const node = document.createElement("button");
                node.type = "button";
                node.className = "nb-button";
                node.textContent = action[0];
                node.addEventListener("click", function () { box.remove(); action[1](); });
                box.appendChild(node);
            });
            notices.appendChild(box);
            return box;
        }

        // ----- 이 기기에 임시 보관 (사용할 수 없는 브라우저에서는 건너뛴다) -----

        function keep(content) {
            try {
                localStorage.setItem(work.backup_key, JSON.stringify({ at: Date.now(), content: content }));
            } catch (error) { /* 저장 공간이 없거나 막힌 경우 */ }
        }

        function forget() {
            try { localStorage.removeItem(work.backup_key); } catch (error) { /* 위와 같음 */ }
        }

        function kept() {
            try {
                const value = JSON.parse(localStorage.getItem(work.backup_key));
                return value && typeof value.content === "string" ? value : null;
            } catch (error) {
                return null;
            }
        }

        // ----- 서버 -----

        async function post(action, fields, keepalive) {
            const body = new FormData();
            const all = Object.assign({
                action: action, token: work.token, activity_id: String(work.activity_id), context: work.context
            }, fields);
            Object.keys(all).forEach(function (name) { body.append(name, all[name]); });
            let answer = null;
            try {
                const response = await fetch("course_notebook_work.php", {
                    method: "POST", body: body, credentials: "same-origin", keepalive: keepalive === true
                });
                answer = await response.json();
            } catch (error) { /* 연결이 끊겼거나 서버가 응답하지 못한 경우 */ }

            if (answer && answer.ok === true) {
                if (hooks.time) hooks.time(answer.exam_left || 0);
                return answer;
            }

            const failure = new Error(answer && answer.message ||
                "인터넷 연결이 끊겼습니다. 내용은 이 기기에 보관하고 있으며 연결되면 자동으로 저장합니다.");
            failure.reason = answer && answer.reason || "network";
            throw failure;
        }

        function fields(content) {
            const progress = options.notebook().getProgress();
            return {
                content: content, revision: work.revision, base_revision: work.base_revision,
                total_cells: String(Math.min(999, progress.total_cells)),
                run_cells: String(Math.min(999, progress.run_cells)),
                error_cells: String(Math.min(999, progress.error_cells))
            };
        }

        function schedule(wait) {
            clearTimeout(timer);
            timer = setTimeout(save, wait);
        }

        function handle(error) {
            if (error.reason === "network" || error.reason === "server") {
                say(error.message, true);
                schedule(RETRY_MS[Math.min(failures, RETRY_MS.length - 1)]);
                failures += 1;
                return;
            }
            if (error.reason === "size") {
                say(error.message, true);
                return;
            }

            stopped = true;
            clearTimeout(timer);
            say("자동저장이 멈췄습니다. 내용은 이 기기에 보관하고 있습니다.", true);

            if (error.reason === "conflict") {
                notice("다른 기기나 화면에서 저장한 내용이 있습니다. 어느 내용으로 계속할까요?", [
                    ["저장된 내용 불러오기", function () { reload(true); }],
                    ["이 화면 내용으로 저장", function () { reload(false); }]
                ]);
            } else {
                notice(error.message, [["화면 새로고침", function () { location.reload(); }]]);
            }
        }

        async function reload(replace) {
            try {
                const answer = await post("load", {});
                work.revision = answer.revision;
                stopped = false;
                if (replace) {
                    options.open(answer.content);
                    saved = snapshot();
                    forget();
                    say("저장된 내용을 불러왔습니다.");
                } else {
                    saved = "";
                    save();
                }
            } catch (error) {
                stopped = true;
                notice(error.message, [["다시 시도", function () { reload(replace); }]]);
            }
        }

        async function save(leaving) {
            clearTimeout(timer);
            if (stopped || submitting) return;
            const now = snapshot();
            if (now === saved) { firstChange = 0; return; }
            if (sending) { again = true; return; }

            const content = plain();
            keep(content);
            sending = true;
            if (leaving !== true) say("저장 중…");
            try {
                const values = fields(content);
                const small = new Blob([content]).size + 3000 < KEEPALIVE_BYTES;
                const answer = await post("draft", values, leaving === true && small);
                work.revision = answer.revision;
                saved = now;
                failures = 0;
                firstChange = 0;
                if (snapshot() === saved) forget();
                say("저장했습니다. " + clock());
            } catch (error) {
                handle(error);
            }
            sending = false;
            if (again) { again = false; schedule(WAIT_MS); }
        }

        function changed() {
            if (stopped) {
                if (work.can_save) keep(plain());
                return;
            }
            const now = Date.now();
            if (!firstChange) firstChange = now;
            if (failures === 0) say("고치는 중…");
            schedule(now - firstChange > MAX_WAIT_MS ? 0 : WAIT_MS);
        }

        // ----- 제출 -----

        function paintHistory() {
            const box = $("nb-history");
            box.hidden = !work.submissions.length;
            box.querySelector("summary").textContent = work.submissions.length
                ? "제출 " + work.submissions.length + "번, 마지막 " + work.submissions[0].at.slice(5, 16) +
                    (work.submissions.some(function (item) { return item.grade; }) ? ", 점수·의견 있음" : "") : "";
            const list = box.querySelector("ul");
            list.textContent = "";
            work.submissions.forEach(function (item) {
                const row = list.appendChild(document.createElement("li"));
                const label = row.appendChild(document.createElement("span"));
                label.className = "nb-file";
                label.textContent = item.no + "차 제출";
                const time = row.appendChild(document.createElement("span"));
                time.className = "nb-dim";
                time.textContent = item.at;
                if (item.grade && item.grade.score !== null) {
                    const score = row.appendChild(document.createElement("strong"));
                    score.textContent = item.grade.score + " / " + item.grade.max + "점";
                }
                const link = row.appendChild(document.createElement("a"));
                link.className = "nb-button";
                link.href = "course_notebook_submission.php?submission_id=" + item.id;
                link.target = "_blank";
                link.rel = "noopener";
                link.textContent = "보기";
                if (item.grade && item.grade.feedback) {
                    const feedback = row.appendChild(document.createElement("div"));
                    feedback.className = "nb-feedback";
                    feedback.textContent = item.grade.feedback;
                }
            });
        }

        // 쓰지 않은 답이 있는 칸
        function blankAnswers() {
            const templates = {};
            work.answers.forEach(function (item) { templates[item.id] = item.template; });
            return options.notebook().getAnswers().map(function (item) {
                return { id: item.id, count: countBlankNotebookAnswers(item.text, templates[item.id]) };
            }).filter(function (item) { return item.count > 0; });
        }

        // auto가 true이면 평가 시간이 끝나 묻지 않고 제출한다.
        async function submit(auto) {
            auto = auto === true;
            const notebook = options.notebook();
            if (stopped) return;
            if (notebook.isRunning() && !auto) {
                say("실행이 끝난 뒤 제출해 주세요.", true);
                return;
            }
            const progress = notebook.getProgress();
            const left = progress.total_cells - progress.run_cells;
            const blanks = blankAnswers();
            const warnings = [];
            if (blanks.length) {
                warnings.push("쓰지 않은 답이 " + blanks.reduce(function (sum, item) { return sum + item.count; }, 0) + "개 있습니다.");
            }
            if (left > 0) warnings.push("실행하지 않은 코드 셀이 " + left + "개 있습니다.");
            if (hooks.pause) hooks.pause();
            if (!auto && !confirm(warnings.length
                ? warnings.join("\n") + "\n\n이대로 제출할까요? ‘취소’를 누르면 더 쓸 수 있습니다."
                : "지금 내용" + (progress.total_cells ? "과 실행 결과를" : "을") + " 제출할까요? 제출한 뒤에도 고쳐서 다시 제출할 수 있습니다.")) {
                if (blanks.length) notebook.showAnswer(blanks[0].id);
                return;
            }

            const content = JSON.stringify(notebook.getContent());
            if (new Blob([content]).size > MAX_SUBMISSION) {
                say("실행 결과가 너무 커서 제출할 수 없습니다. 그래프나 출력이 많은 셀을 줄인 뒤 다시 실행해 주세요.", true);
                return;
            }

            while (sending) await new Promise(function (resolve) { setTimeout(resolve, 100); });
            if (stopped) return;
            clearTimeout(timer);
            submitting = true;
            let done = false;
            $("nb-submit-work").disabled = true;
            const now = snapshot();
            keep(plain());
            say("제출하는 중… 화면을 닫지 말아 주세요.");
            try {
                const answer = await post("submit", fields(content));
                work.revision = answer.revision;
                work.submissions = answer.submissions;
                saved = now;
                failures = 0;
                firstChange = 0;
                done = true;
                forget();
                paintHistory();
                say(answer.repeat
                    ? "이미 같은 내용을 제출했습니다. 새로 만들지 않았습니다."
                    : answer.submissions[0].no + "차 제출을 마쳤습니다. " + clock());
                // 문제은행은 바로 채점되므로 결과를 펼쳐 보인다.
                if (work.problem && answer.submissions[0].grade) {
                    const grade = answer.submissions[0].grade;
                    if (grade.score !== null) say("제출했습니다. 자동 채점 " + grade.score + " / " + grade.max + "점");
                    $("nb-history").open = true;
                    $("nb-history").scrollIntoView({ block: "center" });
                }
            } catch (error) {
                if (error.reason === "network") error.message = "연결이 끊겨 제출하지 못했습니다. 연결을 확인한 뒤 다시 제출해 주세요.";
                handle(error);
            }
            submitting = false;
            $("nb-submit-work").disabled = false;
            if (snapshot() !== saved && failures === 0) schedule(WAIT_MS);
            return done;
        }

        async function original() {
            if (stopped || !confirm("지금까지 고친 내용을 지우고 선생님이 준 처음 내용으로 되돌릴까요? 이미 제출한 내용은 그대로 남습니다.")) return;
            try {
                const answer = await post("original", {});
                work.base_revision = answer.original_revision;
                options.open(answer.content);
                saved = "";
                save();
            } catch (error) {
                say(error.message, true);
            }
        }

        // ----- 시작 -----

        paintHistory();
        if ($("nb-submit-work")) $("nb-submit-work").addEventListener("click", submit);
        if ($("nb-reset")) $("nb-reset").addEventListener("click", original);

        if (work.block_clipboard) {
            const area = $("notebook");
            ["copy", "cut", "paste", "drop"].forEach(function (name) {
                area.addEventListener(name, function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    say("이 수업에서는 복사와 붙여넣기를 사용할 수 없습니다.", true);
                }, true);
            });
        }

        const backup = work.can_save ? kept() : null;
        if (backup && backup.content !== plain()) {
            notice("이 기기에 서버로 저장되지 않은 내용이 있습니다. (" + new Date(backup.at).toLocaleString("ko-KR") + ")", [
                ["되살리기", function () {
                    try { options.open(JSON.parse(backup.content)); } catch (error) { forget(); return; }
                    saved = "";
                    save();
                }],
                ["버리기", forget]
            ]);
        } else if (backup) {
            forget();
        }

        if (work.can_save && work.revision !== "0" && work.base_revision !== work.original_revision) {
            notice("선생님이 자료를 고쳤습니다. 수정할 수 없는 셀은 새 내용으로 바뀌었습니다.", [
                ["새 자료로 처음부터 시작", original],
                ["내 작업 계속하기", function () { work.base_revision = work.original_revision; saved = ""; save(); }]
            ]);
        }

        document.addEventListener("visibilitychange", function () {
            if (document.visibilityState === "hidden") save(true);
        });
        window.addEventListener("pagehide", function () { save(true); });
        window.addEventListener("online", function () { failures = 0; save(); });
        window.addEventListener("beforeunload", function (event) {
            if (work.can_save && (submitting || snapshot() !== saved)) {
                save(true);
                event.preventDefault();
                event.returnValue = "";
            }
        });

        return {
            changed: changed, post: post, submit: submit, hooks: hooks, notice: notice,
            // 평가가 끝난 화면에서 더 저장하지 않게 한다.
            stop: function (text) { stopped = true; work.can_save = false; clearTimeout(timer); say(text, true); }
        };
    };
})();
