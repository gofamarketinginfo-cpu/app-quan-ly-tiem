/* v1.9.0: Ô nhập gói / thẻ khách đã đăng ký: chọn gói có sẵn hoặc tự điền, tự tính ngày hết hạn + số ngày còn lại. */
(function () {
  function iso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  function parse(s) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || ''); return m ? new Date(+m[1], m[2] - 1, +m[3]) : null; }
  function vn(d) { return ('0' + d.getDate()).slice(-2) + '/' + ('0' + (d.getMonth() + 1)).slice(-2) + '/' + d.getFullYear(); }
  function q(box, s) { return box.querySelector(s); }

  function calcExp(box) {
    var start = parse(q(box, '[data-pk-start]').value), n = parseInt(q(box, '[data-pk-dur]').value, 10), unit = +q(box, '[data-pk-unit]').value;
    if (!start || !(n > 0)) return;
    var e = new Date(start);
    if (unit === 30) e.setMonth(e.getMonth() + n); else if (unit === 365) e.setFullYear(e.getFullYear() + n); else e.setDate(e.getDate() + n);
    e.setDate(e.getDate() - 1);
    q(box, '[data-pk-exp]').value = iso(e);
    showLeft(box);
  }
  function showLeft(box) {
    var out = q(box, '[data-pk-left]'), exp = parse(q(box, '[data-pk-exp]').value);
    if (!out) return;
    if (!exp) { out.textContent = +q(box, '[data-pk-ses]').value > 0 ? 'Không có ngày hết hạn: chỉ tính theo số buổi.' : ''; return; }
    var t = parse(box.getAttribute('data-today')) || new Date(); t.setHours(0, 0, 0, 0);
    var d = Math.round((exp - t) / 86400000);
    out.textContent = d < 0 ? '⚠ Thẻ này đã hết hạn ' + (-d) + ' ngày (ngày ' + vn(exp) + ').' : d === 0 ? 'Hết hạn hôm nay.' : '⏳ Còn ' + d + ' ngày, hết hạn ' + vn(exp) + '.';
    out.className = 'small wide pk-left ' + (d < 0 ? 'num-out' : d <= 7 ? 'warn-text' : 'num-in');
  }
  function onPick(box, fromUser) {
    var sel = q(box, '[data-pk-pick]'), v = sel.value, opt = sel.options[sel.selectedIndex];
    q(box, '.pkmore').hidden = v === '';
    q(box, '.pkname').hidden = v !== 'custom';
    if (fromUser && v !== '' && v !== 'custom') {
      q(box, 'input[name="pk_name"]').value = '';
      var days = +(opt.getAttribute('data-days') || 0), ses = +(opt.getAttribute('data-sessions') || 0);
      var pr = q(box, '[data-pk-price]'); if (pr) pr.value = opt.getAttribute('data-price') || '';
      q(box, '[data-pk-ses]').value = ses;
      if (days > 0) {
        var monthly = days % 30 === 0 && days < 360, yearly = days % 365 === 0;
        q(box, '[data-pk-dur]').value = yearly ? days / 365 : monthly ? days / 30 : days;
        q(box, '[data-pk-unit]').value = yearly ? '365' : monthly ? '30' : '1';
        calcExp(box);
      } else { q(box, '[data-pk-dur]').value = ''; q(box, '[data-pk-exp]').value = ''; showLeft(box); }
    }
    if (fromUser && v === 'custom') { var n = q(box, 'input[name="pk_name"]'); if (n) n.focus(); var p2 = q(box, '[data-pk-price]'); if (p2) p2.value = ''; }
    payState(box);
  }
  function payState(box) {
    var pay = q(box, '[data-pk-pay]'), pr = q(box, '[data-pk-price]');
    if (!pay || !pr) return;
    var none = pay.value === 'none';
    pr.disabled = none;
    pr.closest('label').style.opacity = none ? .45 : 1;
    var out = q(box, '[data-pk-bill]');
    if (!out) { out = document.createElement('p'); out.className = 'small wide pk-bill'; out.setAttribute('data-pk-bill', ''); q(box, '[data-pk-left]').after(out); }
    var n = parseInt((pr.value || '').replace(/\D/g, ''), 10) || 0;
    out.textContent = none ? 'Không tạo hóa đơn, không tính doanh thu.' : n > 0 ? '🧾 Sẽ tạo hóa đơn ' + n.toLocaleString('vi-VN') + ' đ (' + pay.options[pay.selectedIndex].text.toLowerCase() + '), tính vào doanh thu.' : 'Nhập giá để tạo hóa đơn.';
  }
  function init(box) {
    q(box, '[data-pk-pick]').addEventListener('change', function () { onPick(box, true); });
    q(box, '[data-pk-start]').addEventListener('change', function () { calcExp(box); showLeft(box); });
    q(box, '[data-pk-dur]').addEventListener('input', function () { calcExp(box); });
    q(box, '[data-pk-unit]').addEventListener('change', function () { calcExp(box); });
    q(box, '[data-pk-exp]').addEventListener('change', function () { q(box, '[data-pk-dur]').value = ''; showLeft(box); });
    q(box, '[data-pk-ses]').addEventListener('input', function () { showLeft(box); });
    if (q(box, '[data-pk-pay]')) { q(box, '[data-pk-pay]').addEventListener('change', function () { payState(box); }); q(box, '[data-pk-price]').addEventListener('input', function () { payState(box); }); }
    onPick(box, false); showLeft(box);
  }
  function boot() {
    Array.prototype.forEach.call(document.querySelectorAll('.pkform'), init);
    // Sau khi form.js điền lại dữ liệu (khi báo lỗi) thì cập nhật hiển thị
    setTimeout(function () { Array.prototype.forEach.call(document.querySelectorAll('.pkform'), function (b) { onPick(b, false); showLeft(b); }); }, 50);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
