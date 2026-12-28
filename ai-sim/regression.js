(function () {
'use strict';
var sets = { study: ['공부 시간과 점수', '공부 시간(시간)', '점수', [[1,42],[2,48],[2.5,45],[3.5,58],[4,55],[5,66],[6,64],[6.5,75],[8,79],[9,84]]], ice: ['기온과 음료 판매', '기온(10도 단위)', '판매량(병)', [[.5,18],[1,30],[1.4,28],[2,43],[2.3,52],[2.6,50],[3,64],[3.2,70],[3.5,72]]], drop: ['게임 시간과 잠', '게임 시간(시간)', '잠(10분 단위)', [[.5,52],[1,49],[1.5,50],[2,44],[3,41],[3.5,43],[5,35],[6,30],[7,31]]] };
var pts, a, b, best, sq = true, timer = null, epoch = 0, lr = .1;
function mse(k, c) { return S.mean(pts.map(function (p) { var e = p[1] - k * p[0] - c; return e * e; })); }
function fit() { var mx = S.mean(pts.map(function (p) { return p[0]; })), my = S.mean(pts.map(function (p) { return p[1]; })), u = 0, v = 0; pts.forEach(function (p) { u += (p[0] - mx) * (p[1] - my); v += (p[0] - mx) * (p[0] - mx); }); return { k: v ? u / v : 0, c: my - (v ? u / v : 0) * mx, mx: mx, sx: Math.sqrt(v / pts.length) || 1 }; }
var plot = new S.Plot('cv', { x: [0, 10], y: [0, 100], xl: '공부 시간(시간)', yl: '점수', draw: function (p) { if (!pts) return; p.axes(); p.clip(function () {
  pts.forEach(function (q) { var f = a * q[0] + b, h = p.Y(f) - p.Y(q[1]); if (sq) { p.g.fillStyle = 'rgba(217,98,43,.16)'; p.g.fillRect(p.X(q[0]), p.Y(q[1]), h, h); } p.line([[q[0], q[1]], [q[0], f]], S.C.b, 1.5, [4, 3]); });
  p.line([[0, b], [10, 10 * a + b]], S.C.a, 3); pts.forEach(function (q) { p.dot(q[0], q[1], S.C.c, 6.5); }); }); },
  tap: function (x, y) { if (x > 0 && x < 10 && y > 0 && y < 100 && pts.length < 30) { stop(); pts.push([x, y]); best = Infinity; show(); } } });
var curve = new S.Plot('cv2', { x: [-15, 25], y: [0, 1], xl: '기울기', yl: 'MSE', ratio: .5, draw: function (p) { if (!pts) return; var i, k, q = [], c = 0, d = 0; pts.forEach(function (t) { c += t[0] * (t[1] - b); d += t[0] * t[0]; }); k = c / d; p.x = [k - 10, k + 10]; p.y = [0, Math.max(50, mse(k - 10, b) * 1.05)]; p.axes(); for (i = 0; i <= 80; i++) q.push([k - 10 + i / 4, mse(k - 10 + i / 4, b)]); p.clip(function () { p.line(q, S.C.a, 2.5); if (a > k - 10 && a < k + 10) p.dot(a, mse(a, b), S.C.b, 8); }); } });
var A = S.slider('ui', '기울기(slope)', -15, 25, .1, 0, function (v) { stop(); a = v; show(); }, function (v) { return S.fmt(v, 1); }), B = S.slider('ui', '절편(intercept)', -20, 100, .5, 50, function (v) { stop(); b = v; show(); }, function (v) { return S.fmt(v, 1); });
S.buttons('ui', [['가장 좋은 직선', function () { stop(); var f = fit(); a = f.k; b = f.c; sync(); show(true); }, 'main'], ['처음부터', function () { load(cur); }]]);
var sqb = S.buttons('ui', [['오차 제곱 보이기', function () { sq = !sq; sqb.setAttribute('aria-pressed', sq); plot.redraw(); }]])[0]; sqb.setAttribute('aria-pressed', true);
var cur = 'study'; S.choice('ui', '자료', Object.keys(sets).map(function (k) { return [k, sets[k][0]]; }), cur, function (k) { load(k); });
S.slider('ui2', '학습률(learning rate)', .01, 1.1, .01, .1, function (v) { lr = v; }, function (v) { return v.toFixed(2); });
var go = S.buttons('ui2', [['한 번 고치기', function () { stop(); step(); show(); }], ['이어서 배우기', function () { if (timer) stop(); else { timer = setInterval(function () { step(); show(); if (epoch >= 300 || !isFinite(mse(a, b)) || mse(a, b) > 1e7) stop(); }, 60); go[1].textContent = '멈추기'; } }, 'main']]);
function stop() { clearInterval(timer); timer = null; if (go) go[1].textContent = '이어서 배우기'; }
function step() { var f = fit(), g = 0, h = 0, k = a * f.sx, c = b + a * f.mx, n = pts.length; pts.forEach(function (p) { var z = (p[0] - f.mx) / f.sx, e = k * z + c - p[1]; g += e * z; h += e; }); k -= lr * 2 * g / n; c -= lr * 2 * h / n; a = k / f.sx; b = c - a * f.mx; epoch++; sync(); }
function sync() { A.set(Math.round(a * 10) / 10); B.set(Math.round(b * 10) / 10); }
function load(k) { stop(); cur = k; pts = sets[k][3].slice(); plot.o.xl = sets[k][1]; plot.o.yl = sets[k][2]; a = 0; b = 50; best = Infinity; epoch = 0; sync(); show(); }
function show(no) { var m = mse(a, b), o = fit(), m0 = mse(o.k, o.c); if (!no && !epoch) best = Math.min(best, m); plot.redraw(); curve.redraw();
  S.nums('nums', { '지금 MSE': S.fmt(m, 1), '손으로 찾은 최소': isFinite(best) ? S.fmt(best, 1) : '-' }); S.nums('nums2', { '되풀이(epoch)': epoch, '기울기': S.fmt(a), '절편': S.fmt(b), 'MSE': S.fmt(m, 1) });
  S.msg('msg', m > 1e6 ? '오차가 계속 커집니다. 학습률이 너무 큽니다.' : m <= m0 * 1.05 + .01 ? '가장 좋은 직선과 거의 같습니다.' : '네모를 더 줄일 수 있습니다.', m > 1e6); }
load('study');
})();
