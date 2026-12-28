(function () {
'use strict';
var $ = S.$, K = 1, temp = 1, words = [], table, starts;
$('src').value = '나는 아침에 우유를 마신다\n나는 아침에 빵을 먹는다\n나는 저녁에 책을 읽는다\n나는 저녁에 음악을 듣는다\n동생은 아침에 빵을 먹는다\n동생은 저녁에 우유를 마신다\n친구는 도서관에서 책을 읽는다\n친구는 도서관에서 숙제를 한다\n우리는 도서관에서 음악을 듣는다';
function learn() { table = {}; starts = 0; $('src').value.split('\n').forEach(function (l) { var w = l.trim().split(/\s+/).filter(Boolean).slice(0, 40), i, k; if (!w.length) return; starts++; w = ['<', '<'].concat(w, ['끝']); for (i = 2; i < w.length; i++) for (k = 1; k <= 2; k++) { var c = k + '|' + w.slice(i - k, i).join(' '); if (!table[c]) table[c] = Object.create(null); table[c][w[i]] = (table[c][w[i]] || 0) + 1; } }); }
function next() { var w = ['<', '<'].concat(words), t = table[K + '|' + w.slice(-K).join(' ')], k, a = [], s = 0; if (!t || words[words.length - 1] === '끝') return []; for (k in t) { var v = Math.pow(t[k], 1 / temp); a.push([k, v]); s += v; } return a.map(function (x) { return [x[0], x[1] / s]; }).sort(function (x, y) { return y[1] - x[1]; }); }
function add() { var a = next(), r = Math.random(), i; if (!a.length) return false; for (i = 0; i < a.length - 1 && r > a[i][1]; i++) r -= a[i][1]; words.push(a[i][0]); show(); return a[i][0] !== '끝' && words.length < 30; }
$('src').addEventListener('input', function () { learn(); words = []; show(); });
S.choice('ui', '앞 단어를 몇 개 볼까', [[1, '1개'], [2, '2개']], K, function (v) { K = v; words = []; show(); }); S.slider('ui', '다양성(temperature)', .2, 3, .1, 1, function (v) { temp = v; show(); }, function (v) { return v.toFixed(1); });
S.buttons('ub', [['한 단어 잇기', add, 'main'], ['끝까지 만들기', function () { if (words[words.length - 1] === '끝') words = []; while (add()); }], ['처음부터', function () { words = []; show(); }]]);
function show() { var a = next(), t = words.filter(function (w) { return w !== '끝'; }).join(' '), done = words[words.length - 1] === '끝'; $('made').textContent = t + (done ? '.' : ' ▁'); $('ask').textContent = done ? '문장이 끝났습니다' : words.length ? '‘' + words.slice(-K).join(' ') + '’ 다음에 올 말' : '첫 단어'; if (a.length) S.bars('bars', a.slice(0, 7)); else $('bars').textContent = ''; var same = done && $('src').value.split('\n').some(function (l) { return l.trim().split(/\s+/).join(' ') === t; }); S.msg('msg', done ? (same ? '배운 문장과 똑같습니다.' : '배운 문장에 없던 새 문장입니다.') : ''); }
learn(); show();
})();
