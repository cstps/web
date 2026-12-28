(function () {
'use strict';
var GOAL = '123804765', $ = S.$, state, start, moves, path = null, timer = null, method = 'bfs', table = {}, level = 5, dist = null, order = null;
var NAME = { bfs: '너비 우선', count: 'A* (제자리 아닌 개수)', dist: 'A* (떨어진 거리)' };
function swap(s, a, b) { var x = Math.min(a, b), y = Math.max(a, b); return s.slice(0, x) + s[y] + s.slice(x + 1, y) + s[x] + s.slice(y + 1); }
function near(b) { var a = []; if (b > 2) a.push(b - 3); if (b < 6) a.push(b + 3); if (b % 3) a.push(b - 1); if (b % 3 < 2) a.push(b + 1); return a; }
function nexts(s) { var b = s.indexOf('0'); return near(b).map(function (i) { return swap(s, b, i); }); }
function count(s) { var i, n = 0; for (i = 0; i < 9; i++) if (s[i] !== '0' && s[i] !== GOAL[i]) n++; return n; }
function away(s) { var i, j, n = 0; for (i = 0; i < 9; i++) if (s[i] !== '0') { j = GOAL.indexOf(s[i]); n += Math.abs(i % 3 - j % 3) + Math.abs(Math.floor(i / 3) - Math.floor(j / 3)); } return n; }
function measure() { var i, d; dist = new Map([[GOAL, 0]]); order = [GOAL]; for (i = 0; i < order.length; i++) { d = dist.get(order[i]) + 1; nexts(order[i]).forEach(function (t) { if (!dist.has(t)) { dist.set(t, d); order.push(t); } }); } }
function back(from, s) { var p = []; while (s) { p.unshift(s); s = from.get(s); } return p; }
function solve(s0, how) {
  var from = new Map([[s0, null]]), n = 0, i, s;
  if (how === 'bfs') { var q = [s0]; for (i = 0; i < q.length; i++) { s = q[i]; n++; if (s === GOAL) return { n: n, path: back(from, s) }; nexts(s).forEach(function (t) { if (!from.has(t)) { from.set(t, s); q.push(t); } }); } }
  // f의 값마다 줄을 따로 세워 가장 작은 줄에서 꺼낸다.
  var h = how === 'count' ? count : away, g = new Map([[s0, 0]]), line = [], f = h(s0), done = new Set(); line[f] = [s0];
  while (f < 80) { if (!line[f] || !line[f].length) { f++; continue; } s = line[f].pop(); if (done.has(s)) continue; done.add(s); n++; if (s === GOAL) return { n: n, path: back(from, s) };
    nexts(s).forEach(function (t) { var v = g.get(s) + 1, k; if (g.has(t) && g.get(t) <= v) return; g.set(t, v); from.set(t, s); k = v + h(t); (line[k] = line[k] || []).push(t); }); }
}
function stop() { clearInterval(timer); timer = null; path = null; }
function fresh() { stop(); if (!dist) measure(); var a = order.filter(function (s) { return dist.get(s) === level; }); start = state = a[Math.floor(Math.random() * a.length)]; moves = 0; table = {}; show(); }
function move(i) { var b = state.indexOf('0'); if (near(b).indexOf(i) < 0) return; state = swap(state, b, i); moves++; show(); }
function run() { stop(); var p = solve(start, method); table[method] = [p.n, p.path.length - 1]; path = p.path; state = start; moves = 0; show(); timer = setInterval(function () { if (moves >= path.length - 1) { clearInterval(timer); timer = null; show(); return; } moves++; state = path[moves]; show(); }, 450); }
var plot = new S.Plot('cv', { x: [0, 3], y: [3, 0], bare: 1, ratio: function (w) { return Math.min(w, 440); }, draw: function (p) { if (!state) return; var c = Math.min(p.W, p.H) / 3, x0 = p.L + (p.W - c * 3) / 2, g = p.g, i; for (i = 0; i < 9; i++) { var x = x0 + i % 3 * c, y = p.T + Math.floor(i / 3) * c, v = state[i], ok = v === GOAL[i]; g.fillStyle = v === '0' ? '#eef2f4' : ok ? S.C.la : S.C.lc; g.fillRect(x + 3, y + 3, c - 6, c - 6); g.strokeStyle = v === '0' ? '#d6dde1' : ok ? S.C.a : S.C.c; g.lineWidth = 2; g.strokeRect(x + 3, y + 3, c - 6, c - 6); if (v !== '0') p.text(v, x + c / 2, y + c / 2 + 2, S.C.ink, c * .46, 'center', true); } }, tap: function (a, b, px, py, p) { if (timer) return; path = null; var c = Math.min(p.W, p.H) / 3, x = Math.floor((px - p.L - (p.W - c * 3) / 2) / c), y = Math.floor((py - p.T) / c); if (x >= 0 && x < 3 && y >= 0 && y < 3) move(y * 3 + x); } });
$('cap').textContent = '빈칸 옆의 숫자를 누르면 움직입니다. 초록색은 제자리에 있는 숫자입니다. 목표는 1 2 3, 8 □ 4, 7 6 5입니다.';
S.choice('ui', '문제', [[5, '쉬움'], [12, '보통'], [20, '어려움'], [30, '가장 어려움']], level, function (v) { level = v; fresh(); });
S.buttons('ui', [['새 문제', fresh], ['처음으로', function () { stop(); state = start; moves = 0; show(); }]]);
S.choice('ui', '컴퓨터가 푸는 방법', [['bfs', '너비 우선'], ['count', 'A* 개수'], ['dist', 'A* 거리']], method, function (v) { method = v; });
S.buttons('ui', [['컴퓨터가 풀기', run, 'main']]);
function show() { plot.redraw(); S.nums('nums', { '움직인 횟수': moves, '가장 짧은 횟수': dist.get(start), '지금 남은 횟수': dist.get(state) }); var win = state === GOAL; S.msg('msg', win ? (path ? NAME[method] + ': 상태 ' + table[method][0].toLocaleString() + '개를 살펴보고 풀었습니다.' : moves === dist.get(start) ? '가장 짧은 횟수로 풀었습니다!' : '풀었습니다. 더 짧은 길도 있습니다.') : '');
  var b = state.indexOf('0'), t = '<table><tr><th>미는 숫자</th><th class="n">제자리 아닌 개수</th><th class="n">떨어진 거리</th><th class="n">실제 남은 횟수</th></tr>'; near(b).forEach(function (i) { var s = swap(state, b, i); t += '<tr><td>' + state[i] + '</td><td class="n">' + count(s) + '</td><td class="n">' + away(s) + '</td><td class="n">' + dist.get(s) + '</td></tr>'; }); $('next').innerHTML = t + '</table>';
  t = '<table><tr><th>방법</th><th class="n">살펴본 상태</th><th class="n">움직인 횟수</th></tr>'; Object.keys(NAME).forEach(function (k) { var r = table[k]; t += '<tr><td>' + NAME[k] + '</td><td class="n">' + (r ? r[0].toLocaleString() : '-') + '</td><td class="n">' + (r ? r[1] : '-') + '</td></tr>'; }); $('cmp').innerHTML = t + '</table>'; }
fresh();
})();
