(function () {
'use strict';
var LINES = [[0, 1, 2], [3, 4, 5], [6, 7, 8], [0, 3, 6], [1, 4, 7], [2, 5, 8], [0, 4, 8], [2, 4, 6]], $ = S.$;
var b, me = 1, ai = 2, level = 'full', first = 'me', cut = false, hint = false, over = false, looked = 0, last = -1, score = [0, 0, 0], memo = {}, timer = null, note = '';
function winner(b) { for (var i = 0; i < 8; i++) { var l = LINES[i], v = b[l[0]]; if (v && v === b[l[1]] && v === b[l[2]]) return v; } return b.indexOf(0) < 0 ? 3 : 0; }
function free(b) { var a = [], i; for (i = 0; i < 9; i++) if (!b[i]) a.push(i); return a; }
// turn이 둘 차례일 때 turn에게 1(이김), 0(비김), -1(짐)
function value(b, turn) { var k = b.join('') + turn, w, m; if (k in memo) return memo[k]; w = winner(b); if (w) return memo[k] = w === 3 ? 0 : w === turn ? 1 : -1; m = -2; free(b).forEach(function (i) { b[i] = turn; m = Math.max(m, -value(b, 3 - turn)); b[i] = 0; }); return memo[k] = m; }
function visit(b, turn, lo, hi) { looked++; var w = winner(b), a, i, m = -2, v; if (w) return w === 3 ? 0 : w === turn ? 1 : -1; a = free(b); for (i = 0; i < a.length; i++) { b[a[i]] = turn; v = -visit(b, 3 - turn, -hi, -lo); b[a[i]] = 0; if (v > m) m = v; if (cut) { if (m > lo) lo = m; if (lo >= hi) break; } } return m; }
function any(a) { return a[Math.floor(Math.random() * a.length)]; }
function choose(b, turn, how) {
  var a = free(b); if (how === 'random') return any(a);
  if (how === 'one') { var w = a.filter(function (i) { b[i] = turn; var r = winner(b) === turn; b[i] = 0; return r; }), d = a.filter(function (i) { b[i] = 3 - turn; var r = winner(b) === 3 - turn; b[i] = 0; return r; }); return any(w.length ? w : d.length ? d : a); }
  var best = -2, c = []; a.forEach(function (i) { b[i] = turn; var v = -value(b, 3 - turn); b[i] = 0; if (v > best) { best = v; c = [i]; } else if (v === best) c.push(i); }); return any(c);
}
function put(i, who) { b[i] = who; last = i; var w = winner(b); if (w) { over = true; score[w === me ? 0 : w === 3 ? 1 : 2]++; } }
function think() { looked = 0; if (level === 'full') visit(b, ai, -2, 2); else looked = level === 'one' ? free(b).length * 2 : 0; put(choose(b, ai, level), ai); }
function start() { clearTimeout(timer); timer = null; b = [0, 0, 0, 0, 0, 0, 0, 0, 0]; over = false; last = -1; looked = 0; note = ''; me = first === 'me' ? 1 : 2; ai = 3 - me; if (first === 'ai') think(); show(); }
function clear() { score = [0, 0, 0]; start(); }
var plot = new S.Plot('cv', { x: [0, 1], y: [1, 0], bare: 1, ratio: function (w) { return Math.min(w, 440); }, draw: function (p) { if (!b) return; var g = p.g, c = Math.min(p.W, p.H) / 3, x0 = p.L + (p.W - c * 3) / 2, i, u = c * .27; g.lineCap = 'round';
  for (i = 0; i < 9; i++) { var x = x0 + i % 3 * c, y = p.T + Math.floor(i / 3) * c, m = x + c / 2, n = y + c / 2; g.fillStyle = i === last ? '#fbf1ea' : '#fff'; g.fillRect(x, y, c, c); g.strokeStyle = '#9aa5ad'; g.lineWidth = 2; g.strokeRect(x, y, c, c);
    if (b[i]) { g.lineWidth = c * .085; g.strokeStyle = b[i] === 1 ? S.C.a : S.C.b; g.beginPath(); if (b[i] === 1) { g.arc(m, n, u, 0, 7); } else { g.moveTo(m - u, n - u); g.lineTo(m + u, n + u); g.moveTo(m + u, n - u); g.lineTo(m - u, n + u); } g.stroke(); }
    else if (hint && !over && !timer) { b[i] = me; var v = -value(b, ai); b[i] = 0; p.text(v > 0 ? '이김' : v < 0 ? '짐' : '비김', m, n, v > 0 ? S.C.a : v < 0 ? '#b3391f' : S.C.f, c * .17, 'center', true); } }
  LINES.forEach(function (l) { if (b[l[0]] && b[l[0]] === b[l[1]] && b[l[0]] === b[l[2]]) { g.strokeStyle = S.C.ink; g.lineWidth = 6; g.beginPath(); g.moveTo(x0 + (l[0] % 3 + .5) * c, p.T + (Math.floor(l[0] / 3) + .5) * c); g.lineTo(x0 + (l[2] % 3 + .5) * c, p.T + (Math.floor(l[2] / 3) + .5) * c); g.stroke(); } }); g.lineCap = 'butt'; },
  tap: function (a, d, px, py, p) { if (over || timer) return; var c = Math.min(p.W, p.H) / 3, x = Math.floor((px - p.L - (p.W - c * 3) / 2) / c), y = Math.floor((py - p.T) / c), i = y * 3 + x; if (x < 0 || y < 0 || x > 2 || y > 2 || b[i]) return; note = ''; put(i, me); if (!over) timer = setTimeout(function () { timer = null; think(); show(); }, 350); show(); } });
$('cap').textContent = '빈칸을 누르면 둡니다. 먼저 두는 쪽이 ○, 나중에 두는 쪽이 ×입니다.';
S.choice('ui', '인공지능의 실력', [['random', '아무 곳이나'], ['one', '한 수 앞만'], ['full', '끝까지 내다보기']], level, function (v) { level = v; clear(); });
S.choice('ui', '먼저 두는 쪽', [['me', '나'], ['ai', '인공지능']], first, function (v) { first = v; start(); });
S.choice('ui', '끝까지 내다보는 방법', [[false, '모두 살펴보기'], [true, '필요 없는 길 버리기']], cut, function (v) { cut = v; start(); });
S.choice('ui', '칸마다의 결과 보기 (서로 가장 잘 둘 때)', [[false, '끄기'], [true, '켜기']], hint, function (v) { hint = v; show(); });
S.buttons('ui', [['새 판', start, 'main'], ['아무 곳이나 두는 상대와 100판', function () { var r = [0, 0, 0], k, t, g, w; for (k = 0; k < 100; k++) { g = [0, 0, 0, 0, 0, 0, 0, 0, 0]; t = 1; while (!(w = winner(g))) { g[choose(g, t, (t === 1) === (k % 2 === 0) ? level : 'random')] = t; t = 3 - t; } r[w === 3 ? 1 : (w === 1) === (k % 2 === 0) ? 0 : 2]++; } note = '인공지능의 100판: ' + r[0] + '승 ' + r[1] + '무 ' + r[2] + '패'; show(); }]]);
function show() { plot.redraw(); S.nums('nums', { '인공지능이 살펴본 판': looked.toLocaleString(), '나의 성적': score[0] + '승 ' + score[1] + '무 ' + score[2] + '패' }); var w = over ? winner(b) : 0; S.msg('msg', note || (w === me ? '이겼습니다!' : w === 3 ? '비겼습니다.' : w ? '졌습니다.' : timer ? '인공지능이 생각하고 있습니다.' : '내 차례입니다.'), !note && w === ai); }
start();
})();
