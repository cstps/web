(function () {
'use strict';
var seed = 7, deg = 1, tr, te, res;
function f(x) { return 5 + 2.6 * Math.sin(2.6 * x) + 1.2 * x; }
function make() { var r = S.rng(seed), i; tr = []; te = []; for (i = 0; i < 11; i++) { var x = -1 + i * .2 + (r() - .5) * .08; x = Math.max(-1, Math.min(1, x)); tr.push([x, f(x) + S.normal(r) * .75]); } for (i = 0; i < 14; i++) { x = -.96 + 1.92 * r(); te.push([x, f(x) + S.normal(r) * .75]); } res = []; for (i = 1; i <= 9; i++) { var w = fit(i); res.push([i, err(w, tr), err(w, te), w]); } }
function basis(x, n) { var t = [1, x], i; for (i = 2; i <= n; i++) t.push(2 * x * t[i - 1] - t[i - 2]); return t.slice(0, n + 1); }
function fit(n) { var A = [], i, j, k, m = n + 1; for (i = 0; i < m; i++) { A.push([]); for (j = 0; j <= m; j++) A[i].push(i === j ? 1e-9 : 0); } tr.forEach(function (p) { var t = basis(p[0], n); for (i = 0; i < m; i++) { for (j = 0; j < m; j++) A[i][j] += t[i] * t[j]; A[i][m] += t[i] * p[1]; } });
  for (i = 0; i < m; i++) { k = i; for (j = i + 1; j < m; j++) if (Math.abs(A[j][i]) > Math.abs(A[k][i])) k = j; var s = A[i]; A[i] = A[k]; A[k] = s; for (j = 0; j < m; j++) if (j !== i) { var q = A[j][i] / A[i][i]; for (k = i; k <= m; k++) A[j][k] -= q * A[i][k]; } } return A.map(function (r, i) { return r[m] / r[i]; }); }
function val(w, x) { return basis(x, w.length - 1).reduce(function (s, t, i) { return s + t * w[i]; }, 0); }
function err(w, d) { return S.mean(d.map(function (p) { var e = val(w, p[0]) - p[1]; return e * e; })); }
make();
var plot = new S.Plot('cv', { x: [-1.05, 1.05], y: [-1, 11], draw: function (p) { p.axes(); var q = [], i; for (i = -105; i <= 105; i++) q.push([i / 100, val(res[deg - 1][3], i / 100)]); p.clip(function () { p.line(q, S.C.a, 2.5); tr.forEach(function (d) { p.dot(d[0], d[1], S.C.c, 7); }); te.forEach(function (d) { p.dot(d[0], d[1], S.C.b, 6.5, 2); }); }); p.dot(p.inv(p.L + 14, 0)[0], p.inv(0, p.T + 16)[1], S.C.c, 6); p.text('훈련', p.L + 26, p.T + 16, 0, 14, 'left'); p.dot(p.inv(p.L + 78, 0)[0], p.inv(0, p.T + 16)[1], S.C.b, 6, 2); p.text('테스트', p.L + 90, p.T + 16, 0, 14, 'left'); } });
var c2 = new S.Plot('cv2', { x: [.6, 9.4], y: [0, 4], xl: '차수(복잡한 정도)', yl: '오차(MSE)', ratio: function (w) { return Math.min(300, w * .6); }, draw: function (p) { p.axes(); p.clip(function () { [[1, S.C.c, 0], [2, S.C.b, 2]].forEach(function (k) { p.line(res.map(function (r) { return [r[0], Math.min(r[k[0]], 99)]; }), k[1], 2.5); res.forEach(function (r) { p.dot(r[0], r[k[0]], k[1], r[0] === deg ? 9 : 5, k[2]); }); }); }); } });
var sl = S.slider('ui', '차수(degree)', 1, 9, 1, 1, function (v) { deg = v; show(); }); S.buttons('ui', [['새 자료', function () { seed = seed * 13 % 99991 + 5; make(); show(); }]]);
function show() { var r = res[deg - 1], m = res.reduce(function (s, x) { return x[2] < s[2] ? x : s; }); plot.redraw(); c2.redraw(); S.nums('nums', { '훈련 오차': S.fmt(r[1]), '테스트 오차': S.fmt(r[2]) }); S.msg('msg', r[0] === m[0] ? '이 자료에서 테스트 오차가 가장 작은 차수입니다.' : r[0] < m[0] ? '더 복잡하게 하면 테스트 오차가 줄어듭니다.' : '훈련 점에는 더 잘 맞지만 테스트 오차는 더 큽니다.', r[0] > m[0]); }
show();
})();
