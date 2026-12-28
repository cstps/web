/* 1024.kr 인공지능 기초 시뮬레이터 공용 도구. 바깥 라이브러리를 쓰지 않는다. */
var S = (function () {
  'use strict';
  var C = { a: '#146b53', b: '#d9622b', c: '#3f66b5', d: '#8a4fa3', e: '#8a6d1a', f: '#5b6670', ink: '#1c2429', grid: '#e3e8eb', la: '#cfe6dd', lb: '#f7dccd', lc: '#d7e0f4' };
  var draws = [];
  function $(id) { return document.getElementById(id); }
  function el(tag, text, cls) { var e = document.createElement(tag); if (text !== undefined) e.textContent = text; if (cls) e.className = cls; return e; }
  function fmt(v, n) { if (!isFinite(v)) return '너무 큼'; if (Math.abs(v) >= 1e6) return v.toExponential(1); return v.toFixed(n === undefined ? 2 : n).replace(/^-(0(\.0+)?)$/, '$1'); }
  // 화면 폭에 맞추어 다시 그리는 그림판. o = {x:[최소,최대], y:[..], xl, yl, ratio, draw(p)}
  function Plot(id, o) {
    var p = this; p.o = o; p.cv = $(id); p.g = p.cv.getContext('2d'); p.x = o.x || [0, 1]; p.y = o.y || [0, 1];
    draws.push(p); if (o.tap || o.drag) p.pointer(); p.redraw();
  }
  Plot.prototype = {
    redraw: function () {
      var p = this, o = p.o, w = p.cv.clientWidth || 320, h = Math.round(typeof o.ratio === 'function' ? o.ratio(w) : w * (o.ratio || 0.72)), d = Math.min(window.devicePixelRatio || 1, 2);
      if (p.w !== w || p.h !== h || p.d !== d) { p.cv.width = w * d; p.cv.height = h * d; p.cv.style.height = h + 'px'; p.w = w; p.h = h; p.d = d; }
      p.g.setTransform(d, 0, 0, d, 0, 0); p.g.fillStyle = '#fff'; p.g.fillRect(0, 0, w, h);
      var m = o.margin || (o.bare ? [4, 4, 4, 4] : [10, 10, o.xl ? 42 : 26, o.yl ? 50 : 34]); // 위, 오른쪽, 아래, 왼쪽
      p.L = m[3]; p.T = m[0]; p.W = w - m[1] - m[3]; p.H = h - m[0] - m[2]; o.draw(p);
    },
    X: function (v) { return this.L + (v - this.x[0]) / (this.x[1] - this.x[0]) * this.W; },
    Y: function (v) { return this.T + this.H - (v - this.y[0]) / (this.y[1] - this.y[0]) * this.H; },
    inv: function (px, py) { return [this.x[0] + (px - this.L) / this.W * (this.x[1] - this.x[0]), this.y[0] + (this.T + this.H - py) / this.H * (this.y[1] - this.y[0])]; },
    axes: function () {
      var p = this, g = p.g, i, t; g.font = '13px sans-serif'; g.lineWidth = 1;
      function ticks(r, n) { var s = Math.pow(10, Math.floor(Math.log10((r[1] - r[0]) / n))), q = (r[1] - r[0]) / n / s, a = [], v; s *= q > 5 ? 10 : q > 2 ? 5 : q > 1 ? 2 : 1; for (v = Math.ceil(r[0] / s) * s; v <= r[1] + 1e-9; v += s) a.push(+v.toFixed(6)); return a; }
      t = ticks(p.x, p.w < 420 ? 5 : 8); g.textAlign = 'center'; g.textBaseline = 'top';
      for (i = 0; i < t.length; i++) { g.strokeStyle = C.grid; g.beginPath(); g.moveTo(p.X(t[i]), p.T); g.lineTo(p.X(t[i]), p.T + p.H); g.stroke(); g.fillStyle = C.f; g.fillText(t[i], p.X(t[i]), p.T + p.H + 5); }
      t = p.o.noy ? [] : ticks(p.y, 6); g.textAlign = 'right'; g.textBaseline = 'middle';
      for (i = 0; i < t.length; i++) { g.strokeStyle = C.grid; g.beginPath(); g.moveTo(p.L, p.Y(t[i])); g.lineTo(p.L + p.W, p.Y(t[i])); g.stroke(); g.fillStyle = C.f; g.fillText(t[i], p.L - 6, p.Y(t[i])); }
      g.strokeStyle = '#9aa5ad'; g.strokeRect(p.L, p.T, p.W, p.H); g.fillStyle = C.ink; g.font = '14px sans-serif';
      if (p.o.xl) { g.textAlign = 'center'; g.textBaseline = 'bottom'; g.fillText(p.o.xl, p.L + p.W / 2, p.h - 1); }
      if (p.o.yl) { g.save(); g.translate(9, p.T + p.H / 2); g.rotate(-Math.PI / 2); g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(p.o.yl, 0, 0); g.restore(); }
    },
    clip: function (f) { var g = this.g; g.save(); g.beginPath(); g.rect(this.L, this.T, this.W, this.H); g.clip(); f(); g.restore(); },
    line: function (pts, color, width, dash) { var g = this.g, i; g.strokeStyle = color; g.lineWidth = width || 2; g.setLineDash(dash || []); g.beginPath(); for (i = 0; i < pts.length; i++) g[i ? 'lineTo' : 'moveTo'](this.X(pts[i][0]), Math.max(-1e5, Math.min(1e5, this.Y(pts[i][1])))); g.stroke(); g.setLineDash([]); },
    dot: function (x, y, color, r, shape) { var g = this.g, a = this.X(x), b = this.Y(y); r = r || 6; g.fillStyle = color; g.strokeStyle = '#fff'; g.lineWidth = 1.5; g.beginPath(); if (shape === 1) g.rect(a - r * .9, b - r * .9, r * 1.8, r * 1.8); else if (shape === 2) { g.moveTo(a, b - r * 1.2); g.lineTo(a + r * 1.15, b + r * .9); g.lineTo(a - r * 1.15, b + r * .9); g.closePath(); } else g.arc(a, b, r, 0, 7); g.fill(); g.stroke(); },
    text: function (s, px, py, color, size, align, bold) { var g = this.g; g.fillStyle = color || C.ink; g.font = (bold ? 'bold ' : '') + (size || 14) + 'px sans-serif'; g.textAlign = align || 'center'; g.textBaseline = 'middle'; g.fillText(s, px, py); },
    // 배경을 격자로 칠한다. f(x, y)는 색
    map: function (f, n) { var p = this, g = p.g, i, j, w = p.W / n, h = p.H / n, q; for (i = 0; i < n; i++) for (j = 0; j < n; j++) { q = p.inv(p.L + (i + .5) * w, p.T + (j + .5) * h); g.fillStyle = f(q[0], q[1]); g.fillRect(p.L + i * w, p.T + j * h, w + .7, h + .7); } },
    pointer: function () {
      var p = this, on = false; p.cv.classList.add('tap');
      // 끌 일이 없는 그림에서는 화면을 밀어 넘길 수 있게 한다.
      if (!p.o.drag) { p.cv.classList.add('scroll'); p.cv.addEventListener('click', function (e) { var a = at(e), v = p.inv(a[0], a[1]); p.o.tap(v[0], v[1], a[0], a[1], p); }); return; }
      function at(e) { var r = p.cv.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; }
      p.cv.addEventListener('pointerdown', function (e) { var a = at(e), v = p.inv(a[0], a[1]); on = true; try { p.cv.setPointerCapture(e.pointerId); } catch (x) { } if (p.o.tap) p.o.tap(v[0], v[1], a[0], a[1], p); e.preventDefault(); });
      p.cv.addEventListener('pointermove', function (e) { if (on && p.o.drag) { var a = at(e), v = p.inv(a[0], a[1]); p.o.drag(v[0], v[1], a[0], a[1], p); } });
      ['pointerup', 'pointercancel'].forEach(function (n) { p.cv.addEventListener(n, function () { on = false; if (p.o.up) p.o.up(); }); });
    }
  };
  function slider(id, label, min, max, step, value, fn, show) {
    var r = el('div', undefined, 'row'), l = el('label', label), o = el('output'), i = el('input'); show = show || function (v) { return v; };
    i.type = 'range'; i.min = min; i.max = max; i.step = step; i.value = value; o.textContent = show(+value); l.appendChild(o); i.setAttribute('aria-label', label);
    i.addEventListener('input', function () { o.textContent = show(+i.value); fn(+i.value); }); r.appendChild(l); r.appendChild(i); $(id).appendChild(r);
    return { set: function (v) { i.value = v; o.textContent = show(v); }, get: function () { return +i.value; }, input: i };
  }
  function buttons(id, list) { var d = el('div', undefined, 'btns'), a = list.map(function (x) { var b = el('button', x[0], x[2]); b.type = 'button'; b.addEventListener('click', x[1]); d.appendChild(b); return b; }); $(id).appendChild(d); return a; }
  function choice(id, name, opts, value, fn) {
    if (name) $(id).appendChild(el('p', name, 'name')); var bs = buttons(id, opts.map(function (o) { return [o[1], function () { set(o[0]); fn(o[0]); }]; }));
    function set(v) { bs.forEach(function (b, i) { b.setAttribute('aria-pressed', opts[i][0] === v); }); } set(value); return { set: set };
  }
  function nums(id, o) { var d = $(id), k; d.textContent = ''; d.className = 'nums'; for (k in o) { var x = el('div', k); x.appendChild(el('b', o[k])); d.appendChild(x); } }
  function bars(id, list) { var d = $(id), m = Math.max.apply(null, list.map(function (x) { return x[1]; })); d.textContent = ''; list.forEach(function (x) { var r = el('div', undefined, 'bar' + (x[1] === m ? ' top' : '')), t = el('div'), i = el('i'); i.style.width = (x[1] * 100) + '%'; t.appendChild(i); r.appendChild(el('span', x[0])); r.appendChild(t); r.appendChild(el('span', Math.round(x[1] * 100) + '%')); d.appendChild(r); }); }
  function msg(id, s, bad) { $(id).textContent = s; $(id).className = 'msg' + (bad ? ' bad' : ''); }
  function rng(seed) { return function () { seed = (seed * 1664525 + 1013904223) >>> 0; return seed / 4294967296; }; }
  function normal(r) { return Math.sqrt(-2 * Math.log(r() + 1e-12)) * Math.cos(6.283185 * r()); }
  function mean(a) { return a.reduce(function (s, v) { return s + v; }, 0) / a.length; }
  var timer; window.addEventListener('resize', function () { clearTimeout(timer); timer = setTimeout(function () { draws.forEach(function (p) { p.redraw(); }); }, 80); });
  document.addEventListener('DOMContentLoaded', function () {
    var h = el('header'), a = el('a', '← 돌아가기'), b = el('a', '시뮬레이터 목록'), c = el('a', '도구'); a.href = './'; b.href = './'; c.href = '/tools/#ai';
    if (history.length > 1) a.addEventListener('click', function (e) { e.preventDefault(); history.back(); }); else a = null;
    if (a) h.appendChild(a); h.appendChild(b); h.appendChild(c); document.body.insertBefore(h, document.body.firstChild);
  });
  return { C: C, $: $, el: el, fmt: fmt, Plot: Plot, slider: slider, buttons: buttons, choice: choice, nums: nums, bars: bars, msg: msg, rng: rng, normal: normal, mean: mean };
})();
