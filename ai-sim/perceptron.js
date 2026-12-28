(function () {
'use strict';
var X = [[0, 0], [0, 1], [1, 0], [1, 1]], Y = { AND: [0, 0, 0, 1], OR: [0, 1, 1, 1], NAND: [1, 1, 1, 0], XOR: [0, 1, 1, 0] }, g0 = 'AND', w = [.5, -.5], b = 0, i0 = 0, clean = 0, count = 0, timer;
function out(x) { return x[0] * w[0] + x[1] * w[1] + b > 1e-9 ? 1 : 0; }
var plot = new S.Plot('cv', { x: [-.5, 1.5], y: [-.5, 1.5], xl: '입력 1', yl: '입력 2', ratio: .85, draw: function (p) { p.axes(); p.map(function (x, y) { return out([x, y]) ? S.C.la : '#e8ebed'; }, 70); X.forEach(function (x, i) { var a = Y[g0][i], ok = out(x) === a, g = p.g, u = p.X(x[0]), v = p.Y(x[1]); g.beginPath(); g.arc(u, v, 17, 0, 7); g.fillStyle = a ? S.C.a : '#fff'; g.fill(); g.lineWidth = ok ? 2 : 4; g.strokeStyle = ok ? S.C.ink : S.C.b; g.stroke(); p.text(a, u, v + 1, a ? '#fff' : S.C.ink, 17, 'center', true); if (!ok) p.text('틀림', u, v - 30, S.C.b, 14, 'center', true); }); } });
S.choice('ui', '맞혀야 할 답', ['AND', 'OR', 'NAND', 'XOR'].map(function (k) { return [k, k]; }), g0, function (k) { stop(); g0 = k; clean = count = 0; show(); });
var f1 = function (v) { return S.fmt(v, 1); }, W1 = S.slider('ui', '가중치 1', -2, 2, .1, w[0], function (v) { stop(); w[0] = v; show(); }, f1), W2 = S.slider('ui', '가중치 2', -2, 2, .1, w[1], function (v) { stop(); w[1] = v; show(); }, f1), BB = S.slider('ui', '편향', -2, 2, .1, b, function (v) { stop(); b = v; show(); }, f1);
var bt = S.buttons('ui', [['한 번 고치기', function () { stop(); step(); }], ['이어서 배우기', function () { if (timer) return stop(); clean = count = 0; timer = setInterval(function () { step(); if (clean >= 4 || count >= 200) { stop(); S.msg('msg', clean >= 4 ? count + '번 살펴보고 다 배웠습니다.' : '200번 살펴보아도 틀린 점이 남습니다.', clean < 4); } }, 90); bt[1].textContent = '멈추기'; }, 'main'], ['0에서 시작', function () { stop(); w = [0, 0]; b = 0; i0 = clean = count = 0; sync(); show(); }]]);
function stop() { clearInterval(timer); timer = null; if (bt) bt[1].textContent = '이어서 배우기'; }
function sync() { W1.set(+w[0].toFixed(1)); W2.set(+w[1].toFixed(1)); BB.set(+b.toFixed(1)); }
function step() { var x = X[i0], e = Y[g0][i0] - out(x); w[0] += .5 * e * x[0]; w[1] += .5 * e * x[1]; b += .5 * e; clean = e ? 0 : clean + 1; count++; i0 = (i0 + 1) % 4; sync(); show(); S.msg('msg', '입력 [' + x + ']: 오차 ' + e + (e ? '. 수를 고쳤습니다.' : '. 그대로 둡니다.'), !!e); }
function show() { plot.redraw(); var ok = X.filter(function (x, i) { return out(x) === Y[g0][i]; }).length; S.nums('nums', { '맞은 점': ok + ' / 4', '살펴본 횟수': count }); S.msg('msg', ok === 4 ? '모두 맞았습니다.' : ''); }
show();
})();
