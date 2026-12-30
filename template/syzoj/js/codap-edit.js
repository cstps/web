/* 데이터 시각화 활동 편집 (교사) */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const data = JSON.parse($("codap-data").textContent);
    const form = $("codap-edit");
    const box = $("codap-questions");
    let revision = data.revision, dirty = false;

    function touch() {
        dirty = true;
        $("codap-status").textContent = "저장하지 않은 내용이 있습니다.";
        $("codap-status").classList.remove("bad");
    }

    // ----- 질문 -----

    function number() {
        const rows = box.children;
        Array.from(rows).forEach(function (row, i) {
            row.querySelector("label").textContent = "질문 " + (i + 1);
            row.querySelector("[data-up]").disabled = i === 0;
        });
        $("codap-add").disabled = rows.length >= 20;
        $("codap-none").hidden = rows.length > 0;
    }

    function button(label, name, action) {
        const node = document.createElement("button");
        node.type = "button";
        node.className = "button";
        node.textContent = label;
        node.dataset[name] = "";
        node.addEventListener("click", function () { action(); number(); touch(); });
        return node;
    }

    function addQuestion(question) {
        const row = document.createElement("div");
        const head = document.createElement("div");
        const label = document.createElement("label");
        const field = document.createElement("textarea");
        row.className = "question";
        row.dataset.id = question.id || "";
        head.className = "row";
        field.id = "q" + Math.random().toString(36).slice(2);
        field.rows = 2;
        field.maxLength = 1000;
        field.value = question.text;
        label.htmlFor = field.id;
        head.append(label, button("위로", "up", function () { box.insertBefore(row, row.previousElementSibling); }),
            button("지우기", "remove", function () { row.remove(); }));
        row.append(head, field);
        box.append(row);
        return field;
    }

    data.questions.forEach(addQuestion);
    number();
    $("codap-add").addEventListener("click", function () {
        addQuestion({ text: "" }).focus();
        number();
        touch();
    });

    // ----- 저장 -----

    form.addEventListener("input", touch);
    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        const save = $("codap-save");
        save.disabled = true;
        const answer = await CodapBridge.post("course_codap_edit.php", {
            token: data.token, activity_id: data.activity_id, revision: revision,
            title: form.elements.title.value, description: form.elements.description.value,
            allow_submit: form.elements.allow_submit.checked ? "1" : "0",
            questions: JSON.stringify(Array.from(box.children).map(function (row) {
                return { id: row.dataset.id, text: row.querySelector("textarea").value };
            }))
        });
        save.disabled = false;
        if (answer.ok) {
            revision = answer.revision;
            dirty = false;
            box.textContent = "";
            answer.questions.forEach(addQuestion);
            number();
        }
        $("codap-status").textContent = answer.ok ? "저장했습니다." : answer.message || "저장하지 못했습니다.";
        $("codap-status").classList.toggle("bad", !answer.ok);
    });
    window.addEventListener("beforeunload", function (event) {
        if (dirty) event.preventDefault();
    });

    // ----- 자료 -----

    function size(bytes) {
        return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + "KB" : (bytes / 1048576).toFixed(1) + "MB";
    }

    function paintFiles(files) {
        const list = $("codap-files");
        list.textContent = "";
        files.forEach(function (file) {
            const row = document.createElement("li");
            const link = document.createElement("a");
            const remove = document.createElement("button");
            link.href = file.url;
            link.textContent = file.name + " (" + size(file.size) + ")";
            remove.type = "button";
            remove.className = "button";
            remove.textContent = "삭제";
            remove.setAttribute("aria-label", file.name + " 삭제");
            remove.addEventListener("click", function () {
                if (confirm("‘" + file.name + "’을 삭제할까요? 이미 시작한 학생의 작업에는 자료가 그대로 남습니다.")) {
                    send({ action: "delete", file_id: file.id });
                }
            });
            row.append(link, remove);
            list.append(row);
        });
        $("codap-file").disabled = files.length >= 3;
        $("codap-file-none").hidden = files.length > 0;
    }

    async function send(values) {
        const state = $("codap-file-status");
        state.textContent = "처리하는 중입니다.";
        state.classList.remove("bad");
        const answer = await CodapBridge.post("course_codap_file.php",
            Object.assign({ token: data.token, activity_id: data.activity_id }, values));
        if (answer.ok) paintFiles(answer.files);
        state.textContent = answer.ok ? (values.action === "delete" ? "삭제했습니다." : "등록했습니다.") : answer.message || "처리하지 못했습니다.";
        state.classList.toggle("bad", !answer.ok);
    }

    $("codap-file").addEventListener("change", function () {
        const file = this.files[0];
        this.value = "";
        if (file) send({ action: "upload", data_file: file });
    });
    paintFiles(data.files);
})();
