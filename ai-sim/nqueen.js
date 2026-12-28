(function () {
'use strict';
var N = 6, mode = 'self', q = [], row = 0, col = 0, tried = 0, backs = 0, found = 0, trial = null, end = false, timer = null, $ = S.$;
function hit(a, b, c, d) { return a === c || b === d || Math.abs(a - c) === Math.abs(b - d); }
function bad(r) { var i, n = 0; if (q[r] < 0 || q[r] === undefined) return 0; for (i = 0; i < N; i++) if (i !== r && q[i] >= 0 && hit(r, q[r], i, q[i])) n++; return n; }
function total() { var i, n = 0; for (i = 0; i < N; i++) if (bad(i)) n++; return n; }
function safe(r, c) { for (var i = 0; i < r; i++) if (hit(r, c, i, q[i])) return false; return true; }
function pause() { clearInterval(timer); timer = null; if (go) go[0].textContent = '시작'; }
function reset() { var i; pause(); q = []; for (i = 0; i < N; i++) q.push(mode === 'local' ? Math.floor(Math.random() * N) : -1); row = col = tried = backs = found = 0; trial = null; end = mode === 'local' && !total(); show(); }
function up() { row--; backs++; if (row < 0) { end = true; row = 0; return; } col = q[row] + 1; q[row] = -1; }
function step() {
  if (end) return; trial = null;
  if (mode === 'back') { if (row === N) { up(); return; } if (col >= N) { up(); return; } tried++; trial = [row, col, safe(row, col)]; if (trial[2]) { q[row] = col; row++; col = 0; if (row === N) found++; } else col++; }
  else { var a = [], i, c, best = 99, b = [], r, v, old; for (i = 0; i < N; i++) if (bad(i)) a.push(i); r = a[Math.floor(Math.random() * a.length)]; old = q[r]; for (c = 0; c < N; c++) { q[r] = c; v = bad(r); if (v < best) { best = v; b = [c]; } else if (v === best) b.push(c); } if (b.length > 1) b = b.filter(function (c) { return c !== old; }); q[r] = b[Math.floor(Math.random() * b.length)]; tried++; trial = [r, q[r], true]; if (!total()) { end = true; found = 1; } }
}
function answer() { return mode === 'back' ? row === N : mode === 'local' ? end : q.every(function (c) { return c >= 0; }) && !total(); }
var plot = new S.Plot('cv', { x: [0, 1], y: [1, 0], bare: 1, ratio: function (w) { return Math.min(w, 520); }, draw: function (p) { var g = p.g, c = Math.min(p.W, p.H) / N, x0 = p.L + (p.W - c * N) / 2, i, j, r; for (i = 0; i < N; i++) for (j = 0; j < N; j++) { g.fillStyle = (i + j) % 2 ? '#c9d3d8' : '#f3f6f7'; g.fillRect(x0 + j * c, p.T + i * c, c, c); if (mode === 'back' && i === row && q[i] < 0 && j < col) { g.fillStyle = 'rgba(217,98,43,.28)'; g.fillRect(x0 + j * c, p.T + i * c, c, c); } }
  if (trial) { g.strokeStyle = trial[2] ? S.C.a : S.C.b; g.lineWidth = 4; g.strokeRect(x0 + trial[1] * c + 2, p.T + trial[0] * c + 2, c - 4, c - 4); }
  function queen(i, j, color) { var x = x0 + (j + .5) * c, y = p.T + (i + .5) * c, u = c * .34; g.fillStyle = color; g.beginPath(); g.moveTo(x - u, y - u * .7); g.lineTo(x - u * .45, y); g.lineTo(x, y - u); g.lineTo(x + u * .45, y); g.lineTo(x + u, y - u * .7); g.lineTo(x + u * .7, y + u * .55); g.lineTo(x - u * .7, y + u * .55); g.closePath(); g.fill(); g.fillRect(x - u * .75, y + u * .65, u * 1.5, u * .3); }
  for (r = 0; r < N; r++) if (q[r] >= 0) queen(r, q[r], bad(r) ? '#b3391f' : S.C.a); if (trial && !trial[2]) queen(trial[0], trial[1], '#b3391f'); }, tap: function (a, b, px, py, p) { if (mode !== 'self') return; var c = Math.min(p.W, p.H) / N, x = Math.floor((px - p.L - (p.W - c * N) / 2) / c), y = Math.floor((py - p.T) / c); if (x < 0 || y < 0 || x >= N || y >= N) return; q[y] = q[y] === x ? -1 : x; show(); } });
S.slider('ui', '판의 크기 N', 4, 10, 1, N, function (v) { N = v; reset(); }, function (v) { return v + ' × ' + v; });
S.choice('ui', '방법', [['self', '직접 놓기'], ['back', '되돌아가기'], ['local', '조금씩 고치기']], mode, function (v) { mode = v; reset(); });
var go = S.buttons('ui', [['시작', function () { if (timer) { pause(); return; } if (end) reset(); go[0].textContent = '멈추기'; timer = setInterval(function () { step(); if (end || answer()) pause(); show(); }, 160); }, 'main'], ['한 단계', function () { pause(); step(); show(); }], ['답이 나올 때까지', function () { pause(); if (end) reset(); var n = 0; do { step(); n++; } while (!end && !answer() && n < 200000); show(); }], ['새로 시작', reset]]);
S.buttons('ui', [['답의 수 세기', function () { var n = 0, k = 0; (function put(r, a, b, c) { if (r === N) { n++; return; } for (var i = 0; i < N; i++) { k++; if (!(a >> i & 1 || b >> r + i & 1 || c >> r - i + N & 1)) put(r + 1, a | 1 << i, b | 1 << r + i, c | 1 << r - i + N); } })(0, 0, 0, 0); S.msg('msg', N + '칸 판의 답은 모두 ' + n + '가지입니다. 자리를 ' + k.toLocaleString() + '번 살펴보았습니다.'); }]]);
function show() { plot.redraw(); var self = mode === 'self', ok = answer(), n = total(); go.forEach(function (b, i) { b.disabled = self && i < 3; });
  $('cap').textContent = self ? '칸을 누르면 그 줄에 퀸을 놓거나 치웁니다. 빨간색은 서로 잡을 수 있는 퀸입니다.' : mode === 'back' ? '위에서부터 한 줄에 하나씩 놓습니다. 주황색 칸은 살펴보고 버린 자리입니다.' : '빨간색은 서로 잡을 수 있는 퀸입니다. 하나를 골라 가장 덜 겹치는 칸으로 옮깁니다.';
  S.nums('nums', self ? { '놓은 퀸': q.filter(function (c) { return c >= 0; }).length + ' / ' + N, '겹치는 퀸': n } : mode === 'back' ? { '살펴본 자리': tried, '되돌아간 횟수': backs, '찾은 답': found } : { '옮긴 횟수': tried, '겹치는 퀸': n });
  S.msg('msg', ok ? '답을 찾았습니다!' + (mode === 'back' ? ' ‘시작’을 누르면 다음 답을 찾습니다.' : '') : end ? '모든 자리를 살펴보았습니다. 답은 모두 ' + found + '가지입니다.' : ''); }
reset();
})();
