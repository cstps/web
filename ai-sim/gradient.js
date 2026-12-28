(function () {
'use strict';
var kind = 'one', w0 = -3, w = w0, lr = .1, path, timer;
var F = { one: [function (x) { return (x - 1) * (x - 1) + .5; }, function (x) { return 2 * (x - 1); }, [0, 26]], two: [function (x) { return .12 * Math.pow(x, 4) - 1.1 * x * x + .5 * x + 4; }, function (x) { return .48 * x * x * x - 2.2 * x + .5; }, [0, 12]] };
var plot = new S.Plot('cv', { x: [-4, 5], y: [0, 26], xl: '가중치', yl: '손실', draw: function (p) { if (!path) return; p.x = kind === 'one' ? [-4, 6] : [-4, 4]; p.y = F[kind][2]; p.axes(); var q = [], i, f = F[kind][0], s = F[kind][1](w); for (i = 0; i <= 120; i++) { var x = p.x[0] + (p.x[1] - p.x[0]) * i / 120; q.push([x, f(x)]); } p.clip(function () { p.line(q, S.C.a, 3); p.line(path.map(function (x) { return [x, f(x)]; }), S.C.b, 1.5, [4, 3]); path.forEach(function (x) { p.dot(x, f(x), '#eba983', 5); }); p.line([[w - 1, f(w) - s], [w + 1, f(w) + s]], S.C.c, 2.5); p.dot(w, f(w), S.C.b, 10); }); }, tap: function (x) { stop(); w0 = Math.max(-3.9, Math.min(kind === 'one' ? 5.9 : 3.9, x)); reset(); } });
var go = S.buttons('ui', [['한 걸음', function () { stop(); step(); }], ['이어서 가기', function () { if (timer) stop(); else { timer = setInterval(function () { step(); if (path.length > 100 || Math.abs(w) > 1e4 || Math.abs(F[kind][1](w)) < .002) stop(); }, 180); go[1].textContent = '멈추기'; } }, 'main'], ['처음부터', function () { stop(); reset(); }]]);
S.slider('ui', '학습률(learning rate)', .01, 1.1, .01, lr, function (v) { lr = v; }, function (v) { return v.toFixed(2); }); S.choice('ui', '손실 곡선', [['one', '골짜기가 하나'], ['two', '골짜기가 둘']], kind, function (v) { stop(); kind = v; w0 = v === 'one' ? -3 : 3.4; reset(); });
S.$('ui').appendChild(S.el('p', '그림을 누르면 그 자리에서 시작합니다. 파란 선은 지금 자리의 기울기입니다.'));
function stop() { clearInterval(timer); timer = null; if (go) go[1].textContent = '이어서 가기'; }
function step() { w = w - lr * F[kind][1](w); path.push(w); show(); }
function reset() { w = w0; path = [w]; show(); }
function show() { plot.redraw(); var f = F[kind][0], d = F[kind][1], n = path.length - 1, L = f(w), t = '<table><tr><th class="n">걸음</th><th class="n">가중치</th><th class="n">손실</th><th class="n">기울기</th></tr>'; path.map(function (x, i) { return [i, x]; }).slice(-8).forEach(function (r) { t += '<tr><td class="n">' + r[0] + '</td><td class="n">' + S.fmt(r[1], 3) + '</td><td class="n">' + S.fmt(f(r[1]), 3) + '</td><td class="n">' + S.fmt(d(r[1]), 3) + '</td></tr>'; }); S.$('log').innerHTML = t + '</table>'; S.nums('nums', { '걸음': n, '가중치': S.fmt(w), '손실': S.fmt(L) }); var bad = n > 1 && L > f(path[0]); S.msg('msg', bad ? '손실이 오히려 커집니다. 학습률이 너무 큽니다.' : Math.abs(d(w)) < .01 ? '바닥에 거의 도착했습니다.' : '', bad); }
reset();
})();
