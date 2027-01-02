/*
 * 학생의 평가 화면: 시작 안내, 남은 시간, 화면 이탈 기록
 * Notebook(notebook-page.js), 그림 활동(course-simulation-exam.js), 데이터 시각화(codap-exam.js)가 함께 쓴다.
 *
 * 브라우저는 이 화면이 가려지거나 다른 창을 쓰는 것만 알 수 있고, 어디로 갔는지는 알 수 없다.
 * 시각은 서버가 정한다. 이 파일은 벗어난 때와 돌아온 때를 알릴 뿐이다.
 */
(function () {
    "use strict";

    const POLL_MS = 60000;
    const BLUR_MS = 3000;       // 다른 창을 3초 넘게 쓸 때만 기록한다

    window.createNotebookExam = function (options) {
        const work = options.work;
        const keeper = options.keeper;
        const exam = work.exam;
        // 그림 활동과 시각화는 평가가 끝나면 평가 중의 작업이 닫히므로 항상 제출한다.
        const submitsAtEnd = Boolean(exam && (exam.only_open || options.alwaysSubmit));
        const wasOpen = Boolean(exam && exam.left > 0);
        let told = false;

        // 이 화면을 연 뒤 평가가 시작되었으면 보호 설정을 적용하기 위해 다시 열게 한다.
        function startedLater(left) {
            if (wasOpen || told || left <= 0) return;
            told = true;
            keeper.notice("선생님이 평가를 시작했습니다. 화면을 새로고침해 주세요. 쓰던 내용은 저장되어 있습니다.",
                [["화면 새로고침", function () { location.reload(); }]]);
        }

        if (!wasOpen) {
            keeper.hooks.time = startedLater;
            if (exam) setInterval(function () { keeper.post("time", {}).catch(function () {}); }, POLL_MS);
            return;
        }

        let endsAt = Date.now() + exam.left * 1000;
        let leave = exam.leave;
        let active = false;
        let over = false;
        let checking = false;
        let away = null;
        let blurTimer = null;
        let paused = 0;

        function element(name, className, text) {
            const node = document.createElement(name);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function span(seconds) {
            return seconds < 60 ? seconds + "초" : Math.floor(seconds / 60) + "분 " + seconds % 60 + "초";
        }

        // ----- 아래쪽 안내 줄 -----

        const bar = (options.bar || document.querySelector(".nb-main")).appendChild(element("div", "nb-exam-bar"));
        const clock = bar.appendChild(element("strong"));
        const count = bar.appendChild(element("span"));
        const root = options.root || document.getElementById("notebook");

        // 안쪽 창(iframe)이 있는 화면은 숨겼다 보이면 깨질 수 있어 가리는 방법을 따로 받는다.
        function hideRoot(hidden) {
            if (options.hide) options.hide(hidden); else root.hidden = hidden;
        }

        function paint() {
            const left = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));
            clock.textContent = over ? "평가가 끝났습니다" : left >= 60
                ? "남은 시간 " + Math.ceil(left / 60) + "분" : "남은 시간 " + left + "초";
            clock.classList.toggle("nb-exam-late", !over && left <= 300);
            count.textContent = exam.record ? "화면 이탈 " + leave.times + "번" +
                (leave.times ? ", 모두 " + span(leave.seconds) : "") + (split ? ", 화면을 나누어 쓰는 중" : "") : "";
        }

        // ----- 안내 창 -----

        function dialog(title, lines, label, done) {
            const box = document.body.appendChild(element("dialog", "nb-exam-dialog"));
            box.appendChild(element("h2", "", title));
            const list = box.appendChild(element("ul"));
            lines.forEach(function (line) { list.appendChild(element("li", "", line)); });
            const button = box.appendChild(element("button", "nb-button nb-primary", label));
            button.type = "button";
            button.addEventListener("click", function () { box.close(); box.remove(); if (done) done(); });
            box.addEventListener("cancel", function (event) { event.preventDefault(); });
            box.showModal();
            button.focus();
            return box;
        }

        // ----- 화면 이탈 -----

        function send(action, fields, keepalive) {
            return keeper.post(action, fields, keepalive).then(function (answer) {
                if (answer.leave) { leave = answer.leave; paint(); }
                return answer;
            });
        }

        function newId() {
            return Array.from(crypto.getRandomValues(new Uint8Array(8)), function (value) {
                return value.toString(16).padStart(2, "0");
            }).join("");
        }

        function goAway(kind) {
            clearTimeout(blurTimer);
            if (!active || over || away) return;
            const id = newId();
            // 다른 창을 쓴 경우에는 기다린 3초도 포함한다.
            const early = kind === "blur" ? BLUR_MS / 1000 : 0;
            away = { id: id, kind: kind, at: Date.now() - early * 1000 };
            send("leave", { id: id, kind: kind, seconds: String(early) }, true).catch(function () {});
        }

        let warning = null;

        async function comeBack() {
            clearTimeout(blurTimer);
            if (!away) return;
            const last = away;
            const seconds = Math.max(0, Math.round((Date.now() - last.at) / 1000));
            const fields = { id: last.id, kind: last.kind, seconds: String(Math.min(99999, seconds)) };
            away = null;
            leave = { started: true, times: leave.times, seconds: leave.seconds };
            await sendBack(fields);
            warn(seconds);
        }

        async function sendBack(fields) {
            for (let turn = 0; turn < 4; turn += 1) {
                try { await send("back", fields); break; } catch (error) {
                    if (error.reason !== "network" && error.reason !== "server") break;
                    await new Promise(function (resolve) { setTimeout(resolve, 3000 * (turn + 1)); });
                }
            }
        }

        // ----- 아이패드 화면 나누기 -----
        // 화면을 나누면 이 화면이 계속 보이므로 가림이나 초점으로는 알 수 없다. 창의 너비로 판단한다.
        // 다른 앱을 위에 띄우는 것(Slide Over)은 너비가 바뀌지 않아 알 수 없다.

        const isPad = navigator.maxTouchPoints > 1 && /iPad|Macintosh/.test(navigator.userAgent);
        let split = null;
        let narrowSince = 0;
        let splitBox = null;

        function isNarrow() {
            const small = Math.min(screen.width, screen.height);
            const large = Math.max(screen.width, screen.height);
            const type = screen.orientation && screen.orientation.type || "";
            const sideways = type ? type.indexOf("landscape") === 0
                : typeof window.orientation === "number" && Math.abs(window.orientation) === 90;
            return document.documentElement.clientWidth < (sideways ? large : small) * 0.85;
        }

        function checkSplit() {
            if (!isPad || !active || over || document.visibilityState !== "visible") return;
            if (!isNarrow()) {
                narrowSince = 0;
                if (!split) return;
                const last = split;
                split = null;
                if (splitBox) { splitBox.remove(); splitBox = null; }
                sendBack({ id: last.id, kind: "split", seconds: String(Math.min(99999, Math.round((Date.now() - last.at) / 1000))) });
                return;
            }
            // 기기를 돌리는 동안 잠깐 좁게 재어지는 것은 넘긴다.
            narrowSince = narrowSince || Date.now();
            const early = Math.round((Date.now() - narrowSince) / 1000);
            if (split || early < BLUR_MS / 1000) return;
            split = { id: newId(), at: narrowSince };
            send("leave", { id: split.id, kind: "split", seconds: String(early) }).catch(function () {});
            splitBox = dialog("평가 화면을 전체 화면으로 돌려 주세요", [
                "화면을 나누어 다른 앱을 함께 쓰는 것으로 보입니다. 돌릴 때까지의 시간이 기록되고 선생님 화면에 표시됩니다.",
                "화면을 나누지 않았다면 Safari의 사이드바를 닫고 페이지 확대를 100%로 맞추세요.",
                "그래도 이 안내가 나오면 선생님께 말씀드리세요. 답은 계속 쓸 수 있습니다."
            ], "확인", function () { splitBox = null; });
        }

        function warn(seconds) {
            if (over) return;
            if (warning) warning.remove();
            warning = dialog("평가 화면을 벗어났습니다", [
                "벗어난 시간: " + span(seconds) + ". 지금까지 " + leave.times + "번입니다.",
                "이 기록은 선생님 화면에 바로 표시됩니다.",
                "알림이나 화면 꺼짐처럼 일부러 한 것이 아니면 선생님께 바로 말씀드리세요."
            ], "확인하고 계속하기", function () { warning = null; });
        }

        function watch() {
            document.addEventListener("visibilitychange", function () {
                if (document.visibilityState === "hidden") goAway("hidden");
                else { comeBack(); keepAwake(); }
            });
            window.addEventListener("pagehide", function () { goAway("hidden"); });
            window.addEventListener("pageshow", function () { if (document.visibilityState === "visible") comeBack(); });
            window.addEventListener("blur", function () {
                clearTimeout(blurTimer);
                blurTimer = setTimeout(function () {
                    if (document.visibilityState === "visible" && !document.hasFocus() && Date.now() > paused) goAway("blur");
                }, BLUR_MS);
            });
            ["focus", "pointerdown", "keydown"].forEach(function (name) {
                window.addEventListener(name, function () { if (document.visibilityState === "visible") comeBack(); }, true);
            });
        }

        // 안쪽 창(iframe)을 쓰는 동안에는 창을 옮기거나 돌아온 것이 이 화면에 알려지지 않아 직접 살핀다.
        let unfocused = 0;
        let focusSeen = false;

        function checkFocus() {
            if (!options.frame || !active || over || document.visibilityState !== "visible") { unfocused = 0; return; }
            if (document.hasFocus()) {
                focusSeen = true;
                unfocused = 0;
                comeBack();
                return;
            }
            // 화면을 막 열어 아직 한 번도 누르지 않은 때는 이탈로 보지 않는다.
            if (!focusSeen || away || Date.now() <= paused) { unfocused = 0; return; }
            unfocused = unfocused || Date.now();
            if (Date.now() - unfocused >= BLUR_MS) goAway("blur");
        }

        // 화면이 저절로 꺼져 이탈로 기록되지 않게 한다. 지원하지 않는 기기에서는 건너뛴다.
        function keepAwake() {
            if (over || !navigator.wakeLock) return;
            navigator.wakeLock.request("screen").catch(function () {});
        }

        // ----- 시간 -----

        async function finish() {
            if (over || checking) return;
            checking = true;
            // 선생님이 시간을 늘렸을 수 있으므로 서버에 먼저 묻는다.
            try { await keeper.post("time", {}); } catch (error) {
                if (error.reason === "network" || error.reason === "server") {
                    setTimeout(function () { checking = false; }, 5000);
                    return;
                }
            }
            checking = false;
            if (Date.now() < endsAt - 500) return;
            over = true;
            paint();
            if (submitsAtEnd) {
                let sent = false;
                for (let turn = 0; work.can_submit && !sent && turn < 6; turn += 1) {
                    if (turn) await new Promise(function (resolve) { setTimeout(resolve, 5000); });
                    sent = await keeper.submit(true) === true;
                }
                keeper.stop("평가 시간이 끝나 저장이 멈췄습니다.");
                root.inert = true;
                dialog("평가 시간이 끝났습니다", [sent
                    ? "마지막으로 쓴 내용까지 제출했습니다."
                    : "제출하지 못했습니다. 화면을 닫지 말고 선생님께 말씀드리세요."], "확인",
                sent ? options.finished : undefined);
            } else {
                dialog("평가 시간이 끝났습니다", ["화면 이탈 기록을 마쳤습니다. 작업한 내용은 저장되어 있습니다."], "확인");
            }
        }

        keeper.hooks.time = function (left) {
            const next = Date.now() + left * 1000;
            if (Math.abs(next - endsAt) > 3000) endsAt = next;
            paint();
        };
        // 제출하면서 화면을 다시 여는 동안에는 이탈로 기록하지 않는다.
        keeper.hooks.quiet = function () { active = false; };
        // 제출 확인 창 때문에 초점이 옮겨진 것은 이탈로 보지 않는다.
        keeper.hooks.pause = function () {
            paused = Infinity;
            setTimeout(function () { paused = Date.now() + 1000; }, 0);
        };

        setInterval(function () {
            if (over) return;
            checkSplit();
            checkFocus();
            paint();
            if (Date.now() >= endsAt) finish();
        }, 1000);
        setInterval(function () {
            if (!over) keeper.post("time", {}).catch(function () {});
        }, POLL_MS);

        // ----- 시작 -----

        function begin() {
            hideRoot(false);
            active = exam.record;
            keepAwake();
            if (exam.record) watch();
        }

        paint();
        if (leave.started || !exam.record) {
            begin();
            // 화면을 닫았거나 다른 곳으로 옮겼다가 다시 연 경우
            if (exam.record) {
                const before = leave.seconds;
                send("back", { id: "open" }).then(function (answer) {
                    if (answer.leave.seconds > before) warn(answer.leave.seconds - before);
                }).catch(function () {});
            }
            return;
        }

        hideRoot(true);
        dialog("시작하기 전에 읽어 주세요", [
            "남은 시간은 " + Math.ceil(exam.left / 60) + "분입니다." + (submitsAtEnd ? " 시간이 끝나면 그때까지 쓴 내용이 자동으로 제출됩니다." : ""),
            "이 화면을 벗어나면(다른 사이트, 다른 앱, 다른 창, 화면 나누기, 화면 끄기) 벗어난 시각과 시간이 기록되고 선생님 화면에 표시됩니다.",
            "전화나 알림으로 화면이 바뀌어도 기록됩니다. 방해 금지 모드를 켜 주세요.",
            (options.clipboard || "복사와 붙여넣기는 사용할 수 없습니다.") + (exam.lock_others ? " 평가 중에는 다른 차시, 다른 수업, 일반 문제를 열 수 없습니다." : ""),
            "쓴 내용은 자동으로 저장됩니다. 문제가 생기면 화면을 그대로 두고 선생님을 부르세요."
        ].concat(options.rules || []), "읽었습니다. 시작하기", function () {
            begin();
            send("begin", {}).catch(function () { setTimeout(function () { send("begin", {}).catch(function () {}); }, 5000); });
        });
    };
})();
