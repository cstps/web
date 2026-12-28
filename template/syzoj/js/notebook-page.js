/*
 * Course Notebook 화면. 학생 화면(course_notebook_view.php)과 교사 편집 화면(course_notebook_edit.php)이 함께 쓴다.
 */
(function () {
    "use strict";

    const $ = function (id) { return document.getElementById(id); };
    const data = JSON.parse($("notebook-data").textContent);
    const edit = data.edit || null;
    const MAX_IMPORT = 10000000;
    const work = data.work || null;
    // 다시 열어도(되돌리기, 되살리기) 방금 보관한 목록을 잃지 않게 한 곳에 둔다.
    const keep = work && work.keep ? {
        files: work.keep.files, canSave: work.keep.can_save,
        save: function (name, blob) { return askKeep({ action: "save", data_file: new File([blob], name) }); },
        remove: function (id) { return askKeep({ action: "delete", file_id: String(id) }); }
    } : null;
    let notebook = null;
    let keeper = null;
    let dirty = false;
    let version = 0;

    async function send(url, fields, base) {
        const body = new FormData();
        body.append("token", base.token);
        body.append("activity_id", String(base.activity_id));
        Object.keys(fields).forEach(function (name) { body.append(name, fields[name]); });

        let answer = null;
        try {
            const response = await fetch(url, { method: "POST", body: body, credentials: "same-origin" });
            answer = await response.json();
        } catch (error) {
            throw new Error("서버에 연결하지 못했습니다. 인터넷 연결을 확인한 뒤 다시 시도해 주세요.");
        }
        if (!answer || answer.ok !== true) {
            throw new Error(answer && answer.message || "처리하지 못했습니다.");
        }
        return answer;
    }

    async function askKeep(fields) {
        keep.files = (await send("course_notebook_keep.php", fields, work)).files;
        return keep.files;
    }

    function open(content) {
        if (notebook) notebook.dispose();
        notebook = createNotebook({
            root: $("notebook"), content: content, files: data.files,
            authoring: edit !== null, readOnly: data.read_only === true,
            uploads: !(work && (work.context || work.exam && work.exam.left > 0 && work.exam.lock_others)),
            simple: data.simple === true, keep: keep,
            onChange: function () {
                version += 1;
                dirty = edit !== null;
                if (keeper) keeper.changed();
            }
        });
    }

    function saveFile(name, text) {
        const url = URL.createObjectURL(new Blob([text], { type: "application/x-ipynb+json" }));
        const link = document.createElement("a");
        link.href = url;
        link.download = name;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
    }

    open(data.content);

    if (work) {
        keeper = createNotebookWork({
            work: work, content: data.content,
            notebook: function () { return notebook; },
            open: open
        });
        createNotebookExam({ work: work, keeper: keeper });
    }

    if ($("nb-export")) $("nb-export").addEventListener("click", function () {
        const title = (edit ? $("nb-name").value : data.title).replace(/[\/\\:*?"<>|\u0000-\u001f]/g, " ").trim();
        saveFile((title || "Notebook") + ".ipynb", JSON.stringify(notebook.getContent(), null, 1));
    });

    window.addEventListener("beforeunload", function (event) {
        if (!dirty) return;
        event.preventDefault();
        event.returnValue = "";
    });

    if (!edit) return;

    const status = $("nb-save-status");

    function say(text, bad) {
        status.textContent = text;
        status.classList.toggle("nb-warning", bad === true);
    }

    function post(url, fields) { return send(url, fields, edit); }

    // 실행 결과는 저장하지 않으므로 보내지 않는다.
    function withoutOutputs(content) {
        content.cells.forEach(function (cell) {
            if (cell.cell_type === "code") { cell.outputs = []; cell.execution_count = null; }
        });
        return content;
    }

    let saving = false;

    async function save() {
        if (saving) return;
        if (!$("nb-name").value.trim()) {
            say("활동 제목을 입력해 주세요.", true);
            return;
        }
        saving = true;
        $("nb-save").disabled = true;
        say("저장 중…");
        const saved = version;
        try {
            const answer = await post("course_notebook_save.php", {
                revision: edit.revision,
                title: $("nb-name").value,
                description: $("nb-description").value,
                allow_submit: $("nb-submit").checked ? "1" : "0",
                content: JSON.stringify(withoutOutputs(notebook.getContent()))
            });
            edit.revision = answer.revision;
            if (saved === version) dirty = false;
            say("저장했습니다. " + new Date().toLocaleTimeString("ko-KR"));
        } catch (error) {
            say(error.message, true);
        }
        saving = false;
        $("nb-save").disabled = false;
    }

    $("nb-save").addEventListener("click", save);
    document.addEventListener("keydown", function (event) {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === "s") {
            event.preventDefault();
            save();
        }
    });
    ["nb-name", "nb-description", "nb-submit"].forEach(function (id) {
        $(id).addEventListener("input", function () { version += 1; dirty = true; });
    });

    // ----- 수업 자료 -----

    function sizeText(bytes) {
        return bytes < 1048576 ? Math.max(0.1, bytes / 1024).toFixed(1) + "KB" : (bytes / 1048576).toFixed(1) + "MB";
    }

    function paintData() {
        const list = $("nb-data");
        list.textContent = "";
        data.files.forEach(function (file) {
            const row = document.createElement("li");
            const name = document.createElement("span");
            name.className = "nb-file";
            name.textContent = file.name;
            const size = document.createElement("span");
            size.className = "nb-dim";
            size.textContent = sizeText(file.size);
            const remove = document.createElement("button");
            remove.type = "button";
            remove.className = "nb-button";
            remove.textContent = "삭제";
            remove.setAttribute("aria-label", file.name + " 삭제");
            remove.addEventListener("click", async function () {
                if (!confirm("‘" + file.name + "’을 삭제할까요? 학생 화면에서도 바로 사라지며 되돌릴 수 없습니다.")) return;
                remove.disabled = true;
                try {
                    setData(await post("course_notebook_file.php", { action: "delete", file_id: String(file.id) }));
                    say("자료를 삭제했습니다.");
                } catch (error) {
                    remove.disabled = false;
                    say(error.message, true);
                }
            });
            row.append(name, size, remove);
            list.appendChild(row);
        });
        if (!data.files.length) {
            const row = document.createElement("li");
            row.className = "nb-dim";
            row.textContent = "등록한 자료가 없습니다.";
            list.appendChild(row);
        }
    }

    function setData(answer) {
        data.files = answer.files;
        paintData();
        notebook.setFiles(data.files);
    }

    $("nb-keep").addEventListener("change", async function () {
        const box = this;
        box.disabled = true;
        try {
            await post("course_notebook_keep.php", { action: "switch", on: box.checked ? "1" : "0" });
            say(box.checked ? "학생 파일 보관을 켰습니다." : "학생 파일 보관을 껐습니다. 이미 보관한 파일은 남아 있습니다.");
        } catch (error) {
            box.checked = !box.checked;
            say(error.message, true);
        }
        box.disabled = false;
    });

    paintData();
    $("nb-data-add").addEventListener("click", function () { $("nb-data-file").click(); });
    $("nb-data-file").addEventListener("change", async function () {
        const file = this.files[0];
        this.value = "";
        if (!file) return;
        $("nb-data-add").disabled = true;
        say("자료를 올리는 중…");
        try {
            setData(await post("course_notebook_file.php", { action: "upload", data_file: file }));
            say("‘" + file.name.normalize("NFC") + "’을 등록했습니다.");
        } catch (error) {
            say(error.message, true);
        }
        $("nb-data-add").disabled = false;
    });

    // ----- ipynb 가져오기 -----

    $("nb-import").addEventListener("click", function () { $("nb-import-file").click(); });
    $("nb-import-file").addEventListener("change", async function () {
        const file = this.files[0];
        this.value = "";
        if (!file) return;
        try {
            if (file.size > MAX_IMPORT) throw new Error();
            const content = JSON.parse(await file.text());
            if (content.nbformat !== 4 || !Array.isArray(content.cells)) throw new Error();
            if (!confirm("지금 화면의 셀을 모두 ‘" + file.name.normalize("NFC") + "’의 내용으로 바꿀까요? 저장하기 전에는 서버의 내용이 바뀌지 않습니다.")) return;
            open(withoutOutputs(content));
            version += 1;
            dirty = true;
            say("가져왔습니다. 확인한 뒤 저장해 주세요.");
        } catch (error) {
            say("가져올 수 없는 파일입니다. nbformat 4의 ipynb를 10MB까지 가져올 수 있습니다.", true);
        }
    });
})();
