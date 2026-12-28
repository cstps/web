(function () {
'use strict';
var sets = { ill: ['병 검사', '병에 걸림', '건강함', 24, 24], spam: ['스팸 메일', '스팸', '보통 메일', 24, 24], rare: ['드문 병', '병에 걸림', '건강함', 4, 76] }, cur = 'ill', d, t = 50, $ = S.$;
function make() { var s = sets[cur], r = S.rng(21), i; d = []; for (i = 0; i < s[3] + s[4]; i++) { var c = i < s[3] ? 1 : 0; d.push([Math.max(2, Math.min(98, (c ? 66 : 36) + S.normal(r) * 15)), c, r()]); } }
make();
var plot = new S.Plot('cv', { x: [0, 100], y: [0, 2], xl: '모델이 낸 점수', margin: [10, 10, 42, 10], noy: 1, ratio: .62, draw: function (p) { p.g.fillStyle = S.C.lb; p.g.fillRect(p.X(t), p.T, p.L + p.W - p.X(t), p.H); p.axes(); p.g.fillStyle = '#fff'; p.line([[0, 1], [100, 1]], '#9aa5ad', 1); d.forEach(function (q) { var y = q[1] ? 1.12 + q[2] * .62 : .08 + q[2] * .62, ok = (q[0] >= t) === !!q[1], c = q[1] ? S.C.b : S.C.a, g = p.g; if (ok) p.dot(q[0], y, c, 6.5, q[1]); else { g.strokeStyle = c; g.lineWidth = 2.5; g.beginPath(); if (q[1]) g.rect(p.X(q[0]) - 6, p.Y(y) - 6, 12, 12); else g.arc(p.X(q[0]), p.Y(y), 6.5, 0, 7); g.stroke(); } }); p.line([[t, 0], [t, 2]], S.C.ink, 3); p.text(sets[cur][1], p.L + 8, p.T + 12, S.C.ink, 14, 'left', true); p.text(sets[cur][2], p.L + 8, p.Y(1) + 13, S.C.ink, 14, 'left', true); }, tap: mv, drag: mv });
function mv(x) { t = Math.max(0, Math.min(100, Math.round(x))); sl.set(t); show(); }
var sl = S.slider('ui', '기준: 이 점수 이상이면 양성', 0, 100, 1, 50, function (v) { t = v; show(); }); S.choice('ui', '상황', Object.keys(sets).map(function (k) { return [k, sets[k][0]]; }), cur, function (k) { cur = k; make(); show(); });
function show() { var TP = 0, FP = 0, FN = 0, TN = 0; d.forEach(function (q) { if (q[1]) { if (q[0] >= t) TP++; else FN++; } else if (q[0] >= t) FP++; else TN++; }); plot.redraw();
  $('tb').innerHTML = '<table><tr><th>혼동 행렬</th><th>양성이라고 함</th><th>음성이라고 함</th></tr><tr><th>실제 양성</th><td class="big ok">' + TP + '</td><td class="big">' + FN + '</td></tr><tr><th>실제 음성</th><td class="big">' + FP + '</td><td class="big ok">' + TN + '</td></tr></table>';
  function p(a, b) { return b ? Math.round(a / b * 100) + '%' : '구할 수 없음'; } S.nums('nums', { '정확도': p(TP + TN, d.length), '정밀도': p(TP, TP + FP), '재현율': p(TP, TP + FN) }); S.msg('msg', '놓친 것 ' + FN + '개, 잘못 고른 것 ' + FP + '개'); }
show();
})();
