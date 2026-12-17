/* Giữ thông tin đã nhập khi báo lỗi: điền lại form vừa gửi và chỉ rõ ô nhập sai. */
(function () {
  function postForms() {
    return Array.prototype.filter.call(document.forms, function (f) { return (f.getAttribute('method') || '').toLowerCase() === 'post'; });
  }
  function markErr(el, text) {
    el.classList.add('field-err');
    var lab = el.closest('label');
    if (lab) {
      lab.classList.add('label-err');
      var m = lab.querySelector('.field-msg');
      if (!m) { m = document.createElement('small'); m.className = 'field-msg'; lab.appendChild(m); }
      m.textContent = text;
    }
  }
  // Kiểm tra số điện thoại ngay trên máy, trước khi gửi: báo đúng ô sai, không mất gì đã nhập
  function phoneOk(v) {
    var d = v.replace(/\D+/g, '');
    if (d.indexOf('84') === 0 && d.length >= 11) d = '0' + d.slice(2);
    return /^0\d{9,10}$/.test(d);
  }
  // Ghi lại form nào được gửi (trang có nhiều form)
  document.addEventListener('submit', function (e) {
    var f = e.target, i = postForms().indexOf(f);
    if (i < 0) return;
    var bad = null;
    Array.prototype.forEach.call(f.querySelectorAll('input[name="phone"], input[name="customer_phone"]'), function (el) {
      if (el.type === 'hidden' || el.disabled || el.closest('[hidden]') || el.value.trim() === '' || phoneOk(el.value)) return;
      markErr(el, 'Số điện thoại chưa đúng: cần 10 số, bắt đầu bằng số 0 (VD: 0912345678).');
      if (!bad) bad = el;
    });
    if (bad) {
      e.preventDefault(); e.stopImmediatePropagation();
      bad.scrollIntoView({block: 'center', behavior: 'smooth'});
      try { bad.focus({preventScroll: true}); } catch (x) {}
      return;
    }
    var h = f.querySelector('input[name="_fi"]');
    if (!h) { h = document.createElement('input'); h.type = 'hidden'; h.name = '_fi'; f.appendChild(h); }
    h.value = i;
  }, true);

  // Bỏ tô đỏ khi người dùng sửa ô đó
  document.addEventListener('input', clearErr, true);
  document.addEventListener('change', clearErr, true);
  function clearErr(e) {
    var el = e.target;
    if (!el.classList || !el.classList.contains('field-err')) return;
    var name = el.name;
    var f = el.form || document;
    Array.prototype.forEach.call(f.querySelectorAll('.field-err'), function (x) { if (x.name === name) x.classList.remove('field-err'); });
    var lab = el.closest('label');
    if (lab) { lab.classList.remove('label-err'); var m = lab.querySelector('.field-msg'); if (m) m.remove(); }
  }

  var old = window.QLQ_OLD;
  if (!old || !old.data) return;
  var data = old.data, keys = Object.keys(data);
  var skip = function (el) { return !el.name || el.type === 'password' || el.type === 'file' || el.type === 'hidden' || el.type === 'submit' || el.type === 'button' || el.name === '_csrf'; };
  function score(f) {
    var n = 0;
    keys.forEach(function (k) { if (f.querySelector('[name="' + k.replace(/"/g, '') + '"]')) n++; });
    return n;
  }
  var forms = postForms(), form = null;
  if (old.fi !== null && forms[old.fi] && score(forms[old.fi]) * 2 >= keys.length) form = forms[old.fi];
  if (!form) {
    var best = 0;
    forms.forEach(function (f) { var s = score(f); if (s > best) { best = s; form = f; } });
    if (form && best * 2 < keys.length) form = null;
  }
  if (!form) return;

  var counters = {};
  // Lượt 1: ô tích / chọn một; lượt 2: các ô còn lại (để ô tích không đè lựa chọn khác)
  var els = Array.prototype.filter.call(form.elements, function (el) { return !skip(el); });
  var isTick = function (el) { return el.type === 'checkbox' || el.type === 'radio'; };
  els.filter(isTick).concat(els.filter(function (el) { return !isTick(el); })).forEach(function (el) {
    var has = Object.prototype.hasOwnProperty.call(data, el.name), v = has ? data[el.name] : null;
    if (el.type === 'checkbox' || el.type === 'radio') {
      var want = Array.isArray(v) ? v : (v === null ? [] : [v]);
      var now = want.indexOf(el.value) >= 0;
      if (el.checked !== now) { el.checked = now; el.dispatchEvent(new Event('change', {bubbles: true})); }
      return;
    }
    if (!has) return;
    if (Array.isArray(v)) { var i = counters[el.name] || 0; counters[el.name] = i + 1; v = v[i]; if (v === undefined) return; }
    if (el.tagName === 'SELECT') {
      if (el.multiple) return;
      if (!Array.prototype.some.call(el.options, function (o) { return o.value === v; })) return;
      if (el.value !== v) { el.value = v; el.dispatchEvent(new Event('change', {bubbles: true})); }
      return;
    }
    if (el.readOnly && el.value !== '') return;
    if (el.value !== v) { el.value = v; el.dispatchEvent(new Event('input', {bubbles: true})); }
  });
  form.classList.add('form-restored');
  // Form nằm trong khung thu gọn (VD: "+ Thêm khách") thì mở ra
  for (var d = form.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) d.open = true;

  // Chỉ rõ ô nhập sai
  var first = null, msgs = old.msgs || {};
  (old.fields || []).forEach(function (name) {
    var els = form.querySelectorAll('[name="' + name.replace(/"/g, '') + '"]');
    Array.prototype.forEach.call(els, function (el) {
      if (el.type === 'hidden') return;
      // Ô đang bị ẩn trong khung đóng (VD: ô giao hàng) thì mở khung ra
      var box = el.closest('[hidden]'); if (box) box.hidden = false;
      var det = el.closest('details'); if (det) det.open = true;
      el.classList.add('field-err');
      var lab = el.closest('label'), text = msgs[name] || (!first ? old.msg : '');
      if (lab && text && el.type !== 'radio' && el.type !== 'checkbox') {
        lab.classList.add('label-err');
        if (!lab.querySelector('.field-msg')) {
          var m = document.createElement('small'); m.className = 'field-msg'; m.textContent = text; lab.appendChild(m);
        }
      } else if (text && (el.type === 'radio' || el.type === 'checkbox') && !first) {
        var grp = el.closest('fieldset, .industries') || lab;
        if (grp) grp.classList.add('group-err');
      }
      if (!first) first = el;
    });
  });
  if (first) {
    setTimeout(function () {
      first.scrollIntoView({block: 'center', behavior: 'smooth'});
      try { first.focus({preventScroll: true}); if (first.select && /text|tel|number|email|search/.test(first.type)) first.select(); } catch (e) {}
    }, 60);
  }
})();
