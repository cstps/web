(function () {
    "use strict";

    // 서버가 돌려준 상태만 화면에 그린다. 저장에 실패하면 표시를 바꾸지 않는다.
    function render(card, lesson) {
        const total = lesson.activities.length;
        const open = lesson.activities.filter(function (item) { return item.open; }).length;

        card.classList.toggle("is-open", lesson.open);
        paint(card.querySelector("[data-visibility-form=lesson]"), lesson.open);

        card.querySelector("[data-visibility-summary]").textContent =
            summary(lesson.open, open, total);

        const all = card.querySelector("[data-visibility-form=lesson_all]");
        all.hidden = lesson.open && open === total;

        lesson.activities.forEach(function (item) {
            const node = card.querySelector('[data-activity-id="' + item.activity_id + '"]');
            if (!node) return;
            node.classList.toggle("is-open", item.open && lesson.open);
            node.classList.toggle("is-waiting", item.open && !lesson.open);
            paint(node.querySelector("[data-visibility-form=activity]"), item.open);
            node.querySelector("[data-visibility-note]").hidden = !item.open || lesson.open;
        });
    }

    // course_view.php의 처음 문구와 같아야 한다.
    function summary(isOpen, open, total) {
        if (total === 0) return isOpen ? "차시 제목만 보입니다." : "학생에게 보이지 않습니다.";
        if (!isOpen) return "학생에게 보이지 않습니다. (활동 " + total + "개)";
        if (open === total) return "활동 " + total + "개가 모두 보입니다.";
        return "활동 " + total + "개 중 " + open + "개가 보입니다.";
    }

    function paint(form, isOpen) {
        const button = form.querySelector("button");
        button.setAttribute("aria-checked", isOpen ? "true" : "false");
        button.textContent = isOpen ? "공개" : "비공개";
        form.elements.visible.value = isOpen ? "0" : "1";
    }

    document.addEventListener("submit", async function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.visibilityForm) return;

        const card = form.closest("[data-lesson-id]");
        const error = card && card.querySelector("[data-visibility-error]");
        if (!card || !error || typeof fetch !== "function") return;

        event.preventDefault();
        if (card.dataset.saving === "1") return;
        card.dataset.saving = "1";
        card.setAttribute("aria-busy", "true");
        error.hidden = true;

        const controller = new AbortController();
        const timer = setTimeout(function () { controller.abort(); }, 20000);
        let message = "저장했는지 확인하지 못했습니다. 새로고침해 지금 상태를 확인해 주세요.";

        try {
            const response = await fetch(form.action, {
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
                throw new Error("공개 상태 저장 실패");
            }
            if (String(result.lesson.lesson_id) !== card.dataset.lessonId) {
                throw new Error("다른 차시의 응답");
            }
            render(card, result.lesson);
        } catch (failure) {
            error.textContent = message;
            error.hidden = false;
        } finally {
            clearTimeout(timer);
            card.dataset.saving = "0";
            card.removeAttribute("aria-busy");
        }
    });
})();
