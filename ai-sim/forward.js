(function () {
'use strict';
var W1 = [[-1.7, 3.2, -1.9], [2.7, -2.1, -3.9]], B1 = [0.8, 1.4, 4.3], W2 = [[-1.9, -0.6, 2.5], [3.0, -0.6, -2.3], [-0.4, 3.2, -2.9]], B2 = [-0.8, -0.7, 2.1];
var x = [10, 9], sel = [2, 0], NI = ['단맛', '아삭함'], NO = ['과일', '단백질', '채소'], pos = [], v;
function run() { var a = x.map(function (t) { return t / 10; }), z = B1.map(function (b, j) { return b + a[0] * W1[0][j] + a[1] * W1[1][j]; }), h = z.map(function (t) { return Math.max(0, t); }), s = B2.map(function (b, j) { return b + h[0] * W2[0][j] + h[1] * W2[1][j] + h[2] * W2[2][j]; }), e = s.map(Math.exp), t = e[0] + e[1] + e[2]; v = { a: a, z: z, h: h, s: s, e: e, p: e.map(function (q) { return q / t; }) }; }
run();
var plot = new S.Plot('cv', { bare: 1, ratio: function (w) { return Math.max(300, w * .66); }, draw: function (p) { var g = p.g, w = p.w, h = p.h, cx = [w * .13, w * .5, w * .85], r = Math.min(30, w * .066), i, j, L = [[.33, .67], [.2, .5, .8], [.2, .5, .8]]; pos = L.map(function (c, k) { return c.map(function (y) { return [cx[k], y * h + 10]; }); });
  function ln(a, b, q) { g.strokeStyle = q >= 0 ? S.C.a : S.C.b; g.globalAlpha = .75; g.lineWidth = .8 + Math.abs(q) * 1.1; g.beginPath(); g.moveTo(a[0], a[1]); g.lineTo(b[0], b[1]); g.stroke(); g.globalAlpha = 1; }
  for (i = 0; i < 2; i++) for (j = 0; j < 3; j++) ln(pos[0][i], pos[1][j], W1[i][j]); for (i = 0; i < 3; i++) for (j = 0; j < 3; j++) ln(pos[1][i], pos[2][j], W2[i][j]);
  [v.a, v.h, v.p].forEach(function (c, k) { c.forEach(function (q, n) { var o = pos[k][n], on = sel[0] === k && sel[1] === n; g.beginPath(); g.arc(o[0], o[1], r, 0, 7); g.fillStyle = k === 1 && q === 0 ? '#e8ebed' : '#fff'; g.fill(); g.lineWidth = on ? 5 : 2; g.strokeStyle = on ? S.C.c : S.C.ink; g.stroke(); p.text(S.fmt(q, k === 0 ? 1 : 2), o[0], o[1] + 1, S.C.ink, Math.max(13, r * .55), 'center', true); if (k !== 1) p.text((k ? NO : NI)[n], o[0], o[1] + r + 13, S.C.ink, 14); }); });
  ['입력층', '은닉층 (ReLU)', '출력층 (확률)'].forEach(function (s, i) { p.text(s, cx[i], 14, S.C.ink, w < 420 ? 13 : 15, 'center', true); }); },
  tap: function (a, b, px, py) { var m = 45; pos.forEach(function (c, k) { c.forEach(function (o, n) { var d = Math.hypot(o[0] - px, o[1] - py); if (d < m) { m = d; sel = [k, n]; } }); }); show(); } });
var A = S.slider('ui', '단맛(sweet)', 0, 10, 1, 10, function (q) { x[0] = q; show(); }), B = S.slider('ui', '아삭함(crunchy)', 0, 10, 1, 9, function (q) { x[1] = q; show(); });
S.$('ui').appendChild(S.el('p', '식품 불러오기', 'name')); S.buttons('ui', [['사과', 10, 9], ['바나나', 10, 1], ['새우', 2, 3], ['견과류', 3, 6], ['상추', 1, 9]].map(function (f) { return [f[0], function () { x = [f[1], f[2]]; A.set(x[0]); B.set(x[1]); show(); }]; }));
function sg(q) { return (q < 0 ? ' - ' : ' + ') + Math.abs(q); }
function show() { run(); plot.redraw(); var k = sel[0], j = sel[1], t = '파란 테두리의 노드\n'; if (k === 0) t += NI[j] + ' ' + x[j] + ' ÷ 10 = ' + v.a[j]; else if (k === 1) t += '가중합: ' + v.a[0] + ' × ' + W1[0][j] + ' + ' + v.a[1] + ' × ' + W1[1][j] + sg(B1[j]) + ' = ' + S.fmt(v.z[j]) + '\nReLU: ' + (v.z[j] > 0 ? '0보다 크므로 그대로 ' : '0보다 크지 않으므로 ') + S.fmt(v.h[j]); else t += NO[j] + ' 점수: ' + [0, 1, 2].map(function (i) { return S.fmt(v.h[i]) + ' × ' + W2[i][j]; }).join(' + ') + sg(B2[j]) + ' = ' + S.fmt(v.s[j]) + '\n소프트맥스: exp(' + S.fmt(v.s[j]) + ') ÷ (세 점수의 exp를 더한 값) = ' + S.fmt(v.p[j]);
  S.$('calc').textContent = t; S.bars('bars', NO.map(function (n, i) { return [n, v.p[i]]; })); S.msg('msg', '답: ' + NO[v.p.indexOf(Math.max.apply(null, v.p))]); }
show();
})();
