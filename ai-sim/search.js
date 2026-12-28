(function () {
'use strict';
var NX = 15, NY = 11, N = NX * NY, map, s0, g0, alg = 'bfs', pen = 1, res, at = 0, timer = null, table = {}, $ = S.$;
var NAME = { bfs: '너비 우선', dfs: '깊이 우선', ucs: '균일 비용', astar: 'A*' };
function id(x, y) { return y * NX + x; } function cost(i) { return map[i] === 2 ? 5 : 1; }
function near(i) { var x = i % NX, y = Math.floor(i / NX), a = []; if (x < NX - 1) a.push(i + 1); if (y < NY - 1) a.push(i + NX); if (x) a.push(i - 1); if (y) a.push(i - NX); return a.filter(function (j) { return map[j] !== 1; }); }
function h(i) { return Math.abs(i % NX - g0 % NX) + Math.abs(Math.floor(i / NX) - Math.floor(g0 / NX)); }
function solve() {
  var open = [[s0, 0, 0]], seen = {}, from = {}, g = {}, order = [], done = false, n = 0, k; g[s0] = 0;
  while (open.length) {
    if (alg === 'bfs') k = 0; else if (alg === 'dfs') k = open.length - 1; else { k = 0; open.forEach(function (o, i) { var a = o[1] + (alg === 'astar' ? h(o[0]) : 0), b = open[k][1] + (alg === 'astar' ? h(open[k][0]) : 0); if (a < b || (a === b && alg === 'astar' && h(o[0]) < h(open[k][0]))) k = i; }); }
    var c = open.splice(k, 1)[0], i = c[0]; if (seen[i]) continue; seen[i] = true; if (alg === 'dfs' && c[3] !== undefined) { from[i] = c[3]; g[i] = c[1]; } order.push(i); if (i === g0) { done = true; break; }
    near(i).forEach(function (j) { if (seen[j]) return; var v = c[1] + cost(j); if (alg === 'dfs') { open.push([j, v, ++n, i]); return; } if (alg === 'bfs' ? g[j] === undefined : g[j] === undefined || v < g[j]) { g[j] = v; from[j] = i; open.push([j, v, ++n]); } });
  }
  var path = []; if (done) { for (k = g0; k !== undefined; k = from[k]) path.unshift(k); }
  return { order: order, path: path, cost: done ? g[g0] : null };
}
function preset(k) { var x, y; map = []; for (x = 0; x < N; x++) map.push(0); s0 = id(2, 5); g0 = id(12, 5);
  if (k === 'wall') for (y = 1; y < 10; y++) { map[id(8, y)] = 1; if (y === 1 || y === 9) for (x = 4; x < 8; x++) map[id(x, y)] = 1; }
  if (k === 'mud') for (y = 2; y < 9; y++) for (x = 5; x < 10; x++) map[id(x, y)] = 2;
  if (k === 'maze') { for (x = 1; x < NX; x += 2) for (y = 0; y < NY; y++) if (y !== (x % 4 === 1 ? NY - 2 : 1)) map[id(x, y)] = 1; s0 = id(0, 0); g0 = id(14, 10); map[s0] = map[g0] = 0; }
  table = {}; reset(); }
var plot = new S.Plot('cv', { x: [0, NX], y: [NY, 0], bare: 1, ratio: NY / NX, draw: function (p) { if (!map) return; var c = p.W / NX, g = p.g, i, rank = {}, end = res && at >= res.order.length; if (res) res.order.slice(0, at).forEach(function (q, i) { rank[q] = i + 1; });
  for (i = 0; i < N; i++) { var x = p.L + (i % NX) * c, y = p.T + Math.floor(i / NX) * c; g.fillStyle = map[i] === 1 ? '#3a444b' : rank[i] ? S.C.lc : map[i] === 2 ? '#e6d3b0' : '#fff'; g.fillRect(x, y, c, c); if (map[i] === 2 && rank[i]) { g.fillStyle = '#e6d3b0'; g.fillRect(x, y + c * .75, c, c * .25); } g.strokeStyle = '#d6dde1'; g.lineWidth = 1; g.strokeRect(x, y, c, c); if (rank[i] && c > 17 && i !== s0 && i !== g0) p.text(rank[i], x + c / 2, y + c / 2 + 1, '#2f4d8c', Math.min(13, c * .42)); }
  if (end && res.path.length) p.line(res.path.map(function (q) { return [q % NX + .5, Math.floor(q / NX) + .5]; }), S.C.b, 5);
  [[s0, S.C.a, '출'], [g0, S.C.b, '도']].forEach(function (q) { var x = p.L + (q[0] % NX + .5) * c, y = p.T + (Math.floor(q[0] / NX) + .5) * c; g.fillStyle = q[1]; g.beginPath(); g.arc(x, y, c * .43, 0, 7); g.fill(); p.text(q[2], x, y + 1, '#fff', Math.min(15, c * .5), 'center', true); }); }, tap: edit, drag: edit });
function edit(x, y) { x = Math.floor(x); y = Math.floor(y); if (x < 0 || y < 0 || x >= NX || y >= NY) return; var i = id(x, y); if (pen === 3) { if (i !== g0) { s0 = i; map[i] = 0; } } else if (pen === 4) { if (i !== s0) { g0 = i; map[i] = 0; } } else if (i !== s0 && i !== g0) map[i] = pen; table = {}; reset(); }
function stop() { clearInterval(timer); timer = null; if (go) go[0].textContent = '탐색 시작'; }
function reset() { stop(); res = null; at = 0; show(); }
function finish() { stop(); at = res.order.length; table[alg] = [res.order.length, res.path.length ? res.path.length - 1 : null, res.cost]; show(); }
function step() { if (!res) res = solve(); at++; if (at >= res.order.length) finish(); else show(); }
S.choice('ui', '방법', Object.keys(NAME).map(function (k) { return [k, NAME[k]]; }), alg, function (k) { alg = k; reset(); });
S.choice('ui', '지도', [['none', '빈 들판'], ['wall', '벽'], ['mud', '진흙'], ['maze', '미로']], 'wall', preset);
S.choice('ui', '그리기 도구', [[1, '벽'], [2, '진흙'], [0, '지우개'], [3, '출발'], [4, '도착']], 1, function (v) { pen = v; });
var go = S.buttons('ui', [['탐색 시작', function () { if (timer) { stop(); return; } if (res && at >= res.order.length) reset(); go[0].textContent = '멈추기'; timer = setInterval(step, 45); }, 'main'], ['한 칸씩', function () { stop(); if (res && at >= res.order.length) reset(); step(); }], ['끝까지', function () { if (!res) res = solve(); finish(); }]]);
function show() { plot.redraw(); var end = res && at >= res.order.length; S.nums('nums', { '살펴본 칸': at, '길의 칸 수': end && res.path.length ? res.path.length - 1 : '-', '길의 비용': end && res.cost !== null ? res.cost : '-' }); S.msg('msg', end ? (res.path.length ? '길을 찾았습니다.' : '갈 수 있는 길이 없습니다.') : '', end && !res.path.length);
  var t = '<table><tr><th>방법</th><th class="n">살펴본 칸</th><th class="n">길의 칸 수</th><th class="n">길의 비용</th></tr>'; Object.keys(NAME).forEach(function (k) { var r = table[k] || ['-', '-', '-']; t += '<tr><td>' + NAME[k] + '</td>' + r.map(function (v) { return '<td class="n">' + (v === null ? '없음' : v) + '</td>'; }).join('') + '</tr>'; }); $('cmp').innerHTML = t + '</table>'; }
preset('wall');
})();
