/*
 * Notebook 설명 셀 표시. 필요한 문법만 지원하며 HTML은 해석하지 않는다.
 * 모든 글자는 textContent로 넣으므로 설명 셀에 태그를 써도 실행되지 않는다.
 *
 * 지원: # 제목, 목록(-, 1.), > 인용, ``` 코드, | 표 |, **굵게**, *기울임*, `코드`, [글](https://주소)
 */
(function () {
    "use strict";

    const INLINE = /(`[^`\n]+`)|(\*\*[^*\n]+\*\*)|(\*[^*\s][^*\n]*\*)|\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g;

    function element(name, text) {
        const node = document.createElement(name);
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function inline(parent, text) {
        let last = 0;
        text.replace(INLINE, function (match, code, bold, italic, label, url, offset) {
            parent.appendChild(document.createTextNode(text.slice(last, offset)));
            if (code) {
                parent.appendChild(element("code", code.slice(1, -1)));
            } else if (bold) {
                parent.appendChild(element("strong", bold.slice(2, -2)));
            } else if (italic) {
                parent.appendChild(element("em", italic.slice(1, -1)));
            } else {
                const link = element("a", label);
                link.href = url;
                link.target = "_blank";
                link.rel = "noopener noreferrer";
                parent.appendChild(link);
            }
            last = offset + match.length;
            return match;
        });
        parent.appendChild(document.createTextNode(text.slice(last)));
        return parent;
    }

    function cells(line) {
        return line.trim().replace(/^\||\|$/g, "").split("|").map(function (value) {
            return value.trim();
        });
    }

    function table(lines) {
        const node = element("table");
        const head = node.createTHead().insertRow();
        cells(lines[0]).forEach(function (value) { head.appendChild(inline(element("th"), value)); });
        const body = node.createTBody();
        lines.slice(2).forEach(function (line) {
            const row = body.insertRow();
            cells(line).forEach(function (value) { inline(row.insertCell(), value); });
        });
        const wrap = element("div");
        wrap.className = "nb-scroll";
        wrap.appendChild(node);
        return wrap;
    }

    window.renderNotebookMarkdown = function (target, source) {
        const lines = String(source).replace(/\r\n?/g, "\n").split("\n");
        const special = /^(#{1,4}\s|[-*]\s|\d+\.\s|>\s?|```|\|)/;
        let i = 0;
        target.textContent = "";

        while (i < lines.length) {
            const line = lines[i];
            let match;

            if (!line.trim()) {
                i += 1;
            } else if (/^```/.test(line)) {
                const code = [];
                i += 1;
                while (i < lines.length && !/^```/.test(lines[i])) { code.push(lines[i]); i += 1; }
                i += 1;
                target.appendChild(element("pre")).appendChild(element("code", code.join("\n")));
            } else if ((match = /^(#{1,4})\s+(.*)$/.exec(line))) {
                target.appendChild(inline(element("h" + (match[1].length + 1)), match[2]));
                i += 1;
            } else if (/^\|/.test(line) && /^\|?[\s:|-]+$/.test(lines[i + 1] || "")) {
                const rows = [];
                while (i < lines.length && /^\|/.test(lines[i])) { rows.push(lines[i]); i += 1; }
                target.appendChild(table(rows));
            } else if (/^([-*]|\d+\.)\s/.test(line)) {
                const ordered = /^\d/.test(line);
                const pattern = ordered ? /^\d+\.\s+(.*)$/ : /^[-*]\s+(.*)$/;
                const list = element(ordered ? "ol" : "ul");
                if (ordered) list.start = parseInt(line, 10);
                while (i < lines.length && (match = pattern.exec(lines[i]))) {
                    list.appendChild(inline(element("li"), match[1]));
                    i += 1;
                }
                target.appendChild(list);
            } else if (/^>/.test(line)) {
                const quote = [];
                while (i < lines.length && /^>/.test(lines[i])) {
                    quote.push(lines[i].replace(/^>\s?/, ""));
                    i += 1;
                }
                target.appendChild(element("blockquote")).appendChild(inline(element("p"), quote.join(" ")));
            } else {
                const paragraph = inline(element("p"), line);
                i += 1;
                while (i < lines.length && lines[i].trim() && !special.test(lines[i])) {
                    paragraph.appendChild(element("br"));
                    inline(paragraph, lines[i]);
                    i += 1;
                }
                target.appendChild(paragraph);
            }
        }
    };
})();
