(function () {
'use strict';
var base = [[150,44],[153,47],[155,46],[158,52],[160,50],[162,55],[165,56],[167,60],[170,61],[172,66],[175,67],[178,73]], pts, sel = -1;
function reset() { pts = base.map(function (p) { return p.slice(); }); }
reset();
function corr() { var mx = S.mean(pts.map(function (p) { return p[0]; })), my = S.mean(pts.map(function (p) { return p[1]; })), a = 0, b = 0, c = 0; pts.forEach(function (p) { a += (p[0] - mx) * (p[1] - my); b += (p[0] - mx) * (p[0] - mx); c += (p[1] - my) * (p[1] - my); }); return { r: a / Math.sqrt(b * c), k: a / b, mx: mx, my: my }; }
function median(a) { a = a.slice().sort(function (x, y) { return x - y; }); var n = a.length; return n % 2 ? a[(n - 1) / 2] : (a[n / 2 - 1] + a[n / 2]) / 2; }
var plot = new S.Plot('cv', { x: [140, 200], y: [30, 110], xl: '키(cm)', yl: '몸무게(kg)', draw: function (p) {
  var c = corr(); p.axes(); p.clip(function () { p.line([[140, c.my + c.k * (140 - c.mx)], [200, c.my + c.k * (200 - c.mx)]], S.C.a, 2.5); pts.forEach(function (q, i) { p.dot(q[0], q[1], i === 11 ? S.C.b : S.C.c, i === sel ? 10 : 7.5); }); });
}, tap: function (x, y, px, py, p) { var m = 30; sel = -1; pts.forEach(function (q, i) { var d = Math.hypot(p.X(q[0]) - px, p.Y(q[1]) - py); if (d < m) { m = d; sel = i; } }); show(); },
drag: function (x, y) { if (sel >= 0) { pts[sel] = [Math.max(140, Math.min(200, x)), Math.max(30, Math.min(110, y))]; show(); } }, up: function () { sel = -1; show(); } });
S.buttons('ui', [['처음 자료', function () { reset(); show(); }], ['몸무게를 잘못 적은 점 넣기', function () { reset(); pts[11] = [178, 37]; show(); }]]);
function show() { var c = corr(), w = pts.map(function (p) { return p[1]; }), r = Math.abs(c.r); plot.redraw();
  S.nums('nums', { '상관계수 r': S.fmt(c.r), '몸무게 평균': S.fmt(c.my, 1), '몸무게 중앙값': S.fmt(median(w), 1) });
  S.msg('msg', r > .7 ? (c.r > 0 ? '강한 양의 상관관계' : '강한 음의 상관관계') : r > .3 ? (c.r > 0 ? '약한 양의 상관관계' : '약한 음의 상관관계') : '상관관계가 거의 없음'); }
show();
})();
