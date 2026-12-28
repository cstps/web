(function () {
'use strict';
var pts, kind = 'tree', depth = 2, k = 5, cls = 0, tree, col = [S.C.a, S.C.b], soft = [S.C.la, S.C.lb];
function data(n) { var r = S.rng(n === 'mix' ? 5 : 9), i, a = [], x, y; if (n === 'none') return []; for (i = 0; i < 44; i++) { var c = i % 2; if (n === 'mix') { x = (c ? 6.4 : 3.6) + S.normal(r) * 1.5; y = (c ? 6 : 4.2) + S.normal(r) * 1.6; } else if (n === 'ring') { var t = r() * 6.283, d = c ? 3.7 + S.normal(r) * .4 : 1.5 * Math.sqrt(r()); x = 5 + d * Math.cos(t); y = 5 + d * Math.sin(t); } else { x = 1 + r() * 8; y = 1 + r() * 8; c = (x > 5) === (y > 5) ? 0 : 1; } a.push([Math.max(.3, Math.min(9.7, x)), Math.max(.3, Math.min(9.7, y)), c]); } return a; }
function gini(a) { var n = a.length, q = a.filter(function (p) { return p[2]; }).length / (n || 1); return n * 2 * q * (1 - q); }
function grow(a, d) { var one = a.filter(function (p) { return p[2]; }).length, node = { c: one * 2 > a.length ? 1 : 0 }, best = gini(a) - 1e-9, i, j; if (!d || best <= 0) return node; for (j = 0; j < 2; j++) { var s = a.map(function (p) { return p[j]; }).sort(function (x, y) { return x - y; }); for (i = 1; i < s.length; i++) { if (s[i] === s[i - 1]) continue; var t = (s[i] + s[i - 1]) / 2, L = a.filter(function (p) { return p[j] <= t; }), R = a.filter(function (p) { return p[j] > t; }), g = gini(L) + gini(R); if (g < best) { best = g; node.j = j; node.t = t; node.L = L; node.R = R; } } } if (node.L) { node.L = grow(node.L, d - 1); node.R = grow(node.R, d - 1); } return node; }
function predict(x, y) { if (kind === 'tree') { var n = tree; while (n.L) n = (n.j ? y : x) <= n.t ? n.L : n.R; return n.c; } var a = pts.map(function (p) { return [(p[0] - x) * (p[0] - x) + (p[1] - y) * (p[1] - y), p[2]]; }).sort(function (u, v) { return u[0] - v[0]; }).slice(0, k); return a.filter(function (p) { return p[1]; }).length * 2 > a.length ? 1 : 0; }
pts = data('mix'); tree = grow(pts, depth);
var plot = new S.Plot('cv', { x: [0, 10], y: [0, 10], xl: '특징 1', yl: '특징 2', ratio: .85, draw: function (p) { p.axes(); if (pts.length) p.map(function (x, y) { return soft[predict(x, y)]; }, 56); pts.forEach(function (q) { p.dot(q[0], q[1], col[q[2]], 7, q[2]); }); }, tap: function (x, y) { if (x > 0 && x < 10 && y > 0 && y < 10 && pts.length < 120) { pts.push([x, y, cls]); show(); } } });
S.choice('ui', '모델', [['tree', '결정트리'], ['knn', '최근접 이웃']], kind, function (v) { kind = v; vis(); show(); });
S.slider('ui', '깊이(max_depth)', 1, 6, 1, 2, function (v) { depth = v; show(); }); S.slider('ui', '이웃의 수 k', 1, 15, 2, 5, function (v) { k = v; show(); });
function vis() { var r = document.querySelectorAll('#ui .row'); r[0].style.display = kind === 'tree' ? '' : 'none'; r[1].style.display = kind === 'tree' ? 'none' : ''; }
S.choice('ui', '찍을 점의 색', [[0, '초록 동그라미'], [1, '주황 네모']], 0, function (v) { cls = v; });
S.choice('ui', '자료', [['mix', '섞인 두 무리'], ['ring', '가운데와 바깥'], ['xor', '엇갈린 네 칸'], ['none', '빈 화면']], 'mix', function (v) { pts = data(v); show(); });
function leaves(n) { return n.L ? leaves(n.L) + leaves(n.R) : 1; }
function show() { tree = grow(pts, depth); plot.redraw(); var ok = pts.filter(function (p) { return predict(p[0], p[1]) === p[2]; }).length, o = { '훈련 정확도': pts.length ? Math.round(ok / pts.length * 100) + '%' : '-', '점의 수': pts.length }; if (kind === 'tree') o['나눈 구역'] = leaves(tree); S.nums('nums', o); S.msg('msg', pts.length ? '' : '그림을 눌러 두 가지 색의 점을 찍으세요.'); }
vis(); show();
})();
