/* Chọn size / topping / ghi chú cho món (dùng ở Bán hàng và menu QR). v1.5.0 */
(function () {
  var fmt = function (n) { return n.toLocaleString('vi-VN') + ' đ'; };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  window.qlqOptions = function (opts, name, base, done) {
    var old = document.getElementById('optsheet'); if (old) old.remove();
    var wrap = document.createElement('div');
    wrap.id = 'optsheet'; wrap.className = 'optsheet';
    var h = '<div class="optbox" role="dialog" aria-label="' + esc(name) + '"><div class="opthead"><b>' + esc(name) + '</b><button type="button" class="optx" aria-label="Đóng">×</button></div>';
    if (opts.size && opts.size.length) {
      h += '<div class="optgrp"><small>Size (chọn 1)</small>' + opts.size.map(function (o, i) {
        return '<label class="ochip"><input type="radio" name="opt_s" value="' + i + '"' + (i === 0 ? ' checked' : '') + '><span>' + esc(o[0]) + (o[1] ? ' +' + fmt(o[1]) : '') + '</span></label>';
      }).join('') + '</div>';
    }
    if (opts.extra && opts.extra.length) {
      h += '<div class="optgrp"><small>Thêm (chọn nhiều)</small>' + opts.extra.map(function (o, i) {
        return '<label class="ochip"><input type="checkbox" name="opt_e" value="' + i + '"><span>' + esc(o[0]) + (o[1] ? ' +' + fmt(o[1]) : '') + '</span></label>';
      }).join('') + '</div>';
    }
    if (opts.note && opts.note.length) {
      h += '<div class="optgrp"><small>Ghi chú</small>' + opts.note.map(function (o, i) {
        return '<label class="ochip"><input type="checkbox" name="opt_n" value="' + i + '"><span>' + esc(o) + '</span></label>';
      }).join('') + '</div>';
    }
    h += '<input class="optfree" maxlength="80" placeholder="Ghi chú khác (không bắt buộc)">';
    h += '<button type="button" class="btn full optok">Thêm · <span class="optprice"></span></button></div>';
    wrap.innerHTML = h;
    document.body.appendChild(wrap);
    function read() {
      var s = wrap.querySelector('input[name=opt_s]:checked');
      var sel = {s: s ? +s.value : 0, e: [], n: [], t: wrap.querySelector('.optfree').value.trim()};
      wrap.querySelectorAll('input[name=opt_e]:checked').forEach(function (x) { sel.e.push(+x.value); });
      wrap.querySelectorAll('input[name=opt_n]:checked').forEach(function (x) { sel.n.push(+x.value); });
      var price = base, tags = [], notes = [];
      if (opts.size && opts.size.length) { var z = opts.size[sel.s]; price += z[1]; tags.push(z[0]); }
      sel.e.forEach(function (i) { price += opts.extra[i][1]; tags.push('+ ' + opts.extra[i][0]); });
      sel.n.forEach(function (i) { notes.push(opts.note[i]); });
      if (sel.t) notes.push(sel.t);
      return {sel: sel, price: price, label: name + (tags.length ? ' (' + tags.join(', ') + ')' : ''), note: notes.join(', ')};
    }
    function upd() { wrap.querySelector('.optprice').textContent = fmt(read().price); }
    wrap.addEventListener('change', upd); upd();
    function close() { wrap.remove(); }
    wrap.querySelector('.optx').onclick = close;
    wrap.addEventListener('click', function (e) { if (e.target === wrap) close(); });
    wrap.querySelector('.optok').onclick = function () { var r = read(); close(); done(r); };
  };
})();
