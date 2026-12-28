(function () {
'use strict';
var r = S.rng(11), pts = [], i, train = 10, use = 10, mode = 'end', cut = 0;
for (i = 0; i < 240; i++) { var kid = i % 2, ask = +(i % 4 > 1), base = (kid ? 280 : 150) + S.normal(r) * 20; pts.push([base, base + (ask ? 45 : -25) + S.normal(r) * 14, ask, kid]); }
function val(p) { return mode === 'end' ? p[1] : p[1] - p[0]; } function range() { return mode === 'end' ? [60, 400] : [-80, 100]; }
function acc(c, kid) { var n = 0, k = 0; pts.forEach(function (p) { if (p[3] === kid) { n++; k += +(val(p) > c) === p[2]; } }); return k / n; }
function learn() { var b = -1, q = range(), c, best = [], w = train / 100; for (c = q[0]; c <= q[1]; c += 1) { var a = acc(c, 1) * w + acc(c, 0) * (1 - w); if (a > b + 1e-9) { b = a; best = [c]; } else if (Math.abs(a - b) < 1e-9 && c - best[best.length - 1] === 1) best.push(c); } cut = best[Math.floor(best.length / 2)]; }
var plot = new S.Plot('cv', { x: [85, 350], y: [50, 410], xl: '평소 높이 (Hz)', yl: '말끝의 높이 (Hz)', draw: function (p) { p.axes(); p.clip(function () { pts.forEach(function (q) { var bad = +(val(q) > cut) !== q[2], x = p.X(q[0]), y = p.Y(q[1]); p.dot(q[0], q[1], q[2] ? S.C.b : S.C.c, 5, q[3] ? 2 : 0); if (bad) { p.g.strokeStyle = '#111'; p.g.lineWidth = 2; p.g.beginPath(); p.g.arc(x, y, 7.5, 0, 7); p.g.stroke(); } }); p.line(mode === 'end' ? [[85, cut], [350, cut]] : [[85, 85 + cut], [350, 350 + cut]], S.C.a, 4); }); p.text('● 어른', p.L + 12, p.T + 16, S.C.ink, 14, 'left', true); p.text('▲ 어린이', p.L + 72, p.T + 16, S.C.ink, 14, 'left', true); p.text('주황: 묻는 말', p.L + 12, p.T + 36, '#b04a19', 13, 'left'); p.text('파랑: 아닌 말', p.L + 12, p.T + 54, S.C.c, 13, 'left'); } });
S.choice('ui', '인공지능이 보는 것', [['end', '말끝의 높이만'], ['diff', '평소 높이와의 차이']], mode, function (v) { mode = v; var q = range(); line.input.min = q[0]; line.input.max = q[1]; learn(); show(); });
S.slider('ui', '훈련 자료 속 어린이', 0, 100, 5, train, function (v) { train = v; learn(); show(); }, function (v) { return v + '%'; });
S.slider('ui', '실제로 쓰는 사람 가운데 어린이', 0, 100, 5, use, function (v) { use = v; show(); }, function (v) { return v + '%'; });
var line = S.slider('ui', '선을 직접 움직이기', 60, 400, 1, 160, function (v) { cut = v; show(true); }, function (v) { return v + ' Hz'; });
function show(own) { if (!own) line.set(cut); plot.redraw(); var a = acc(cut, 0), k = acc(cut, 1), t = a * (1 - use / 100) + k * use / 100; S.bars('bars', [['어른', a], ['어린이', k], ['전체', t]]); var d = Math.abs(a - k), low = a < k ? '어른' : '어린이'; S.msg('msg', d > .1 ? '두 집단의 차이가 ' + Math.round(d * 100) + '%p입니다. ' + low + '에게는 잘 맞지 않습니다.' + (t > .85 ? ' 전체 정확도 ' + Math.round(t * 100) + '%만 보면 알 수 없습니다.' : '') : Math.min(a, k) > .9 ? '두 집단 모두 잘 맞습니다.' : '두 집단의 차이는 작지만 정확도가 낮습니다.', d > .1); }
learn(); show();
})();
