(function () {
    "use strict";

    // include/problem_tabs.inc.php의 처음 글자와 같아야 한다.
    const WORDS = {visible: ["비공개", "공개"], shared: ["공유 안 함", "공유"]};

    // 서버가 저장했다고 답한 상태만 화면에 그린다. 스크립트를 쓸 수 없으면 보통 폼으로 저장된다.
    document.addEventListener("submit", async function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (form.hasAttribute("data-problem-remove")) {
            const solvers = Number(form.dataset.solvers);
            if (!confirm("‘" + form.dataset.problemRemove + "’ 문제를 지울까요?\n" +
                (solvers > 0 ? "회원 " + solvers + "명이 제출한 문제입니다. 제출 기록은 남지만 회원에게는 보이지 않습니다.\n" : "") +
                "‘지운 문제’에서 되살릴 수 있습니다.")) event.preventDefault();
            return;
        }
        if (form.hasAttribute("data-problem-copy")) {
            // 테스트 데이터가 크면 시간이 걸리므로 두 번 누르지 못하게 한다.
            if (form.dataset.saving === "1" || !confirm("‘" + form.dataset.problemCopy + "’ 문제를 내 문제로 복사할까요?\n" +
                "테스트 데이터도 함께 복사하고, 비공개이고 공유하지 않는 새 문제로 만듭니다. 원본은 바뀌지 않습니다.")) {
                event.preventDefault();
                return;
            }
            form.dataset.saving = "1";
            return;
        }
        if (!form.hasAttribute("data-problem-switch")) return;

        event.preventDefault();
        if (form.dataset.saving === "1") return;
        form.dataset.saving = "1";
        form.setAttribute("aria-busy", "true");

        const button = form.querySelector("button");
        const error = form.querySelector("[role=alert]");
        // 폼 안의 name 칸이 form.name을 가리므로 elements로 읽는다.
        const name = form.elements.namedItem("name").value;
        const controller = new AbortController();
        const timer = setTimeout(function () { controller.abort(); }, 20000);
        let message = "저장했는지 확인하지 못했습니다. 새로고침해 주세요.";
        error.hidden = true;

        try {
            const response = await fetch(form.getAttribute("action"), {
                method: "POST",
                credentials: "same-origin",
                cache: "no-store",
                redirect: "error",
                headers: {"Accept": "application/json"},
                body: new URLSearchParams(new FormData(form)),
                signal: controller.signal
            });
            const result = await response.json();
            if (!response.ok || !result || result.ok !== true) {
                if (result && typeof result.message === "string") message = result.message;
                throw new Error("저장 실패");
            }
            button.setAttribute("aria-checked", result.on ? "true" : "false");
            button.textContent = WORDS[name][result.on ? 1 : 0];
            form.elements.namedItem("value").value = result.on ? "0" : "1";
        } catch (failure) {
            error.textContent = message;
            error.hidden = false;
        } finally {
            clearTimeout(timer);
            form.dataset.saving = "0";
            form.removeAttribute("aria-busy");
        }
    });
})();
