/*
 * Báo đơn mới ở MỌI trang trong app (v1.6.2).
 * - Đơn gọi (khách quét QR) và món mới cho Bếp / Pha chế: kêu chuông, hiện khung báo trong app,
 *   hiện thông báo của hệ thống (cả khi đang ở tab trình duyệt khác hoặc thu nhỏ cửa sổ).
 * - Mỗi máy tự chọn muốn nhận loại báo nào (nút chuông 🔔 ở góc trên).
 * Cấu hình đọc từ <script id="qlq-alerts" data-...>.
 */
(function () {
  var cfgEl = document.getElementById('qlq-alerts');
  if (!cfgEl) return;
  var C = cfgEl.dataset;
  var SHOP = C.shop, HAS_QR = C.qr === '1', HAS_K = C.kitchen === '1', PAGE = C.page || '';
  // v1.7.0: HAS_BOOK = có lịch hẹn (báo lịch đặt online mới); MERGED = ngành làm đẹp, khách quét QR cũng vào Lịch hẹn
  var HAS_BOOK = C.book === '1', MERGED = C.merged === '1', BW = C.bw || 'Lịch hẹn';
  var URLS = {live: 'index.php?p=live', book: 'index.php?p=bookings', kitchen: 'index.php?p=kitchen&st=kitchen', bar: 'index.php?p=kitchen&st=bar'};
  var PREF_KEY = 'qlq_alert_pref_' + SHOP, ON_KEY = 'qlq_alert_on_' + SHOP;
  var TYPES = [];
  if (HAS_QR && !MERGED) TYPES.push(['live', 'Đơn gọi mới (khách gọi món / đặt qua QR)']);
  if (HAS_BOOK) TYPES.push(['book', MERGED ? 'Khách mới: quét QR tại tiệm hoặc đặt lịch online' : BW + ' online mới']);
  if (HAS_K) { TYPES.push(['kitchen', 'Món mới cho Bếp']); TYPES.push(['bar', 'Món mới cho Pha chế']); }
  if (!TYPES.length) return;

  function load(k, d) { try { var v = JSON.parse(localStorage.getItem(k)); return v === null ? d : v; } catch (e) { return d; } }
  function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  var pref = load(PREF_KEY, {});
  TYPES.forEach(function (t) { if (pref[t[0]] === undefined) pref[t[0]] = true; });
  function wants(type) { return !!pref[type]; }

  /* ---------- Âm thanh ---------- */
  var ctx = null, bell = null;
  function makeCtx() {
    if (ctx) return ctx;
    try { ctx = new (window.AudioContext || window.webkitAudioContext)(); } catch (e) { ctx = null; }
    if (ctx && ctx.addEventListener) ctx.addEventListener('statechange', paintBell);
    return ctx;
  }
  function soundReady() { return !!ctx && ctx.state === 'running'; }
  function unlock() {
    makeCtx();
    if (ctx && ctx.state !== 'running') { try { ctx.resume().then(paintBell, paintBell); } catch (e) {} }
    paintBell();
  }
  window.qlqUnlockSound = unlock;
  // Trình duyệt chỉ cho phát tiếng sau khi người dùng chạm vào trang: chạm bất kỳ đâu là được.
  ['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) {
    document.addEventListener(ev, function h() { unlock(); if (soundReady()) document.removeEventListener(ev, h, true); }, true);
  });
  if (load(ON_KEY, false)) unlock(); // thử bật luôn (Chrome cho phép nếu vừa thao tác ở trang trước của app)

  function tone(freqs, gap) {
    if (!soundReady()) return false;
    freqs.forEach(function (f, i) {
      var t = ctx.currentTime + i * gap, o = ctx.createOscillator(), g = ctx.createGain();
      o.type = 'sine'; o.frequency.value = f; o.connect(g); g.connect(ctx.destination);
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.35, t + 0.02);
      g.gain.exponentialRampToValueAtTime(0.001, t + gap * 0.9);
      o.start(t); o.stop(t + gap);
    });
    return true;
  }
  var SOUNDS = {
    live: function () { return tone([880, 880, 880, 0, 880, 880, 880], 0.22); },      // đơn gọi: 2 hồi "tít tít tít"
    book: function () { return tone([880, 880, 880, 0, 880, 880, 880], 0.22); },      // khách mới / lịch hẹn mới: như đơn gọi
    kitchen: function () { return tone([660, 880, 660, 880], 0.28); },               // bếp: "ting tong" x2
    bar: function () { return tone([1046, 784, 1046, 784], 0.28); }                  // pha chế: cao hơn
  };
  window.qlqBeep = function (type) { return (SOUNDS[type] || SOUNDS.live)(); };

  /* ---------- Thông báo hệ thống ---------- */
  function sysNotify(type, title, body) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    var opt = {body: body, icon: 'assets/icon-192.png', badge: 'assets/icon-192.png', tag: 'qlq-' + type,
      renotify: true, requireInteraction: true, data: {url: URLS[type]}};
    var fallback = function () {
      try {
        var n = new Notification(title, opt);
        n.onclick = function () { window.focus(); location.href = URLS[type]; n.close(); };
      } catch (e) {}
    };
    if (navigator.serviceWorker && navigator.serviceWorker.getRegistration) {
      navigator.serviceWorker.getRegistration().then(function (r) {
        if (r && r.showNotification) r.showNotification(title, opt).catch(fallback); else fallback();
      }, fallback);
    } else fallback();
  }

  /* ---------- Khung báo trong app ---------- */
  var box = document.createElement('div');
  box.className = 'qlq-toasts'; box.setAttribute('aria-live', 'assertive');
  document.body.appendChild(box);
  function toast(type, title, body) {
    var old = box.querySelector('[data-type="' + type + '"]');
    if (old) old.remove();
    var t = document.createElement('div');
    t.className = 'qlq-toast t-' + type; t.dataset.type = type;
    var ico = type === 'live' ? '🔔' : type === 'book' ? '📅' : type === 'bar' ? '🥤' : '🍳';
    t.innerHTML = '<span class="qt-ico">' + ico + '</span><span class="qt-txt"><b></b><small></small>' +
      (soundReady() ? '' : '<small class="qt-mute">Chạm vào màn hình 1 lần để bật chuông.</small>') +
      '</span><a class="btn small" href="' + URLS[type] + '">Xem</a><button type="button" class="qt-x" aria-label="Đóng">×</button>';
    t.querySelector('b').textContent = title;
    t.querySelector('small').textContent = body;
    t.querySelector('.qt-x').onclick = function () { t.remove(); };
    box.prepend(t);
  }
  window.qlqToast = toast;

  /* ---------- Hỏi máy chủ định kỳ ---------- */
  var KEYS = {live: 'qlq_last_' + SHOP, book: 'qlq_book_' + SHOP, kitchen: 'qlq_prep_kitchen_' + SHOP, bar: 'qlq_prep_bar_' + SHOP};
  var baseTitle = document.title.replace(/^\(\d+\) /, '');
  var blink = null;
  function flashTitle(msg) {
    clearInterval(blink);
    var on = false, n = 0;
    blink = setInterval(function () {
      on = !on; document.title = on ? '🔔 ' + msg : baseTitle;
      if (++n > 40 && !document.hidden) { clearInterval(blink); document.title = baseTitle; }
    }, 1000);
  }
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && blink) { setTimeout(function () { clearInterval(blink); blink = null; document.title = baseTitle; }, 4000); }
  });

  // Chỉ 1 tab báo cho mỗi đơn mới: tab nào ghi mốc trước thì tab đó báo.
  // Lần đầu mở app trên máy: ghi mốc hiện tại (không báo những món đã có sẵn).
  function isNew(type, mark) {
    mark = mark || 1;
    var last = parseInt(localStorage.getItem(KEYS[type]) || '0', 10);
    if (mark <= last) return false;
    localStorage.setItem(KEYS[type], mark);
    return last > 0;
  }

  function alertNew(type, title, body) {
    var onPage = (type === 'live' && PAGE === 'live') || (type === 'book' && PAGE === 'bookings') ||
      ((type === 'kitchen' || type === 'bar') && PAGE === 'kitchen');
    if (wants(type)) {
      if (!beeped) { window.qlqBeep(type); beeped = true; } // nhiều loại cùng lúc: chỉ kêu 1 lần
      sysNotify(type, title, body);
      if (document.hidden) flashTitle(title);
    }
    if ((type === 'live' || type === 'book') && window.qlqOnNew) window.qlqOnNew();
    if (wants(type) && !onPage) toast(type, title, body);
  }

  var busy = false, beeped = false;
  function poll() {
    if (busy) return; busy = true;
    fetch('index.php?p=live&json=1', {credentials: 'same-origin', cache: 'no-store'}).then(function (r) { return r.json(); }).then(function (d) {
      busy = false; beeped = false;
      // Ngành làm đẹp: số trên mục Lịch hẹn = số khách quét QR chưa nhận + lịch online chờ xác nhận
      var cnt = MERGED ? (d.orders || 0) + (d.bookings || 0) : (HAS_QR ? d.new : 0);
      document.querySelectorAll('[data-live-badge]').forEach(function (b) { b.hidden = !cnt; b.textContent = cnt; });
      if (!blink) document.title = (cnt ? '(' + cnt + ') ' : '') + baseTitle;
      if (HAS_QR && isNew('live', d.last) && d.new > 0) {
        if (MERGED) alertNew('book', 'Khách quét QR tại tiệm', d.orders + ' khách đang chờ nhận · xem ở ' + BW);
        else alertNew('live', 'Có đơn gọi mới', d.new + ' món/dịch vụ đang chờ xác nhận');
      }
      if (HAS_BOOK && isNew('book', d.blast || 1)) {
        alertNew('book', 'Có ' + BW.toLowerCase() + ' online mới', (d.bookings || 0) + ' lịch đang chờ xác nhận');
      }
      if (HAS_K) {
        var p = d.prep || {};
        [['kitchen', 'Bếp'], ['bar', 'Pha chế']].forEach(function (s) {
          var x = p[s[0]];
          if (!x) { isNew(s[0], 1); return; }
          if (isNew(s[0], x.t * 1000000 + (x.last % 1000000))) {
            alertNew(s[0], 'Có món mới cho ' + s[1], x.qty + ' món đang chờ làm');
          }
        });
      }
    }).catch(function () { busy = false; });
  }
  // Đồng hồ chạy trong Worker để tab ẩn (đang ở tab khác) vẫn kiểm tra đều 8 giây/lần.
  var started = false;
  try {
    var w = new Worker(URL.createObjectURL(new Blob(['setInterval(function(){postMessage(1)},8000)'], {type: 'text/javascript'})));
    w.onmessage = poll; started = true;
  } catch (e) {}
  if (!started) setInterval(poll, 8000);
  poll();

  /* ---------- Nút chuông ở góc trên ---------- */
  var top = document.querySelector('.top .who-wrap');
  bell = document.createElement('div');
  bell.className = 'bell-wrap';
  bell.innerHTML = '<button type="button" class="bell-btn" aria-haspopup="true" title="Chuông báo đơn mới"><span class="bell-ico">🔔</span><span class="bell-dot"></span></button>' +
    '<div class="bell-menu" hidden><b>Báo đơn mới trên máy này</b><p class="muted">Báo ở mọi trang trong app, kể cả khi đang mở tab khác. Chỉ cần giữ 1 tab app đang mở.</p>' +
    '<div class="bell-types"></div><div class="bell-state"></div>' +
    '<div class="bell-btns"><button type="button" class="btn small" data-act="on">Bật chuông và thông báo</button> <button type="button" class="btn small alt" data-act="test">Thử chuông</button></div></div>';
  if (top) top.parentNode.insertBefore(bell, top);
  var menu = bell.querySelector('.bell-menu'), types = bell.querySelector('.bell-types');
  TYPES.forEach(function (t) {
    var l = document.createElement('label'); l.className = 'chk';
    l.innerHTML = '<input type="checkbox"> <span></span>';
    l.querySelector('span').textContent = t[1];
    var cb = l.querySelector('input'); cb.checked = wants(t[0]);
    cb.onchange = function () { pref[t[0]] = cb.checked; save(PREF_KEY, pref); paintBell(); };
    types.appendChild(l);
  });
  function paintBell() {
    if (!bell) return; // gọi sớm (trước khi tạo nút) thì bỏ qua
    var any = TYPES.some(function (t) { return wants(t[0]); });
    var perm = 'Notification' in window ? Notification.permission : 'unsupported';
    var ok = any && soundReady();
    bell.classList.toggle('is-on', ok);
    bell.classList.toggle('is-warn', any && !soundReady());
    bell.classList.toggle('is-off', !any);
    var st = bell.querySelector('.bell-state');
    st.innerHTML = '';
    [[soundReady() ? '✅ Chuông: đang bật' : '⚠️ Chuông: chưa bật (bấm nút dưới hoặc chạm vào trang)'],
     [perm === 'granted' ? '✅ Thông báo hệ thống: đang bật' : perm === 'denied' ? '⛔ Thông báo hệ thống: đã bị chặn. Bấm biểu tượng ổ khóa cạnh địa chỉ trang để cho phép.' : perm === 'unsupported' ? 'ℹ️ Trình duyệt này không hỗ trợ thông báo hệ thống.' : '⚠️ Thông báo hệ thống: chưa bật']
    ].forEach(function (x) { var d = document.createElement('div'); d.textContent = x[0]; st.appendChild(d); });
  }
  function enableAll() {
    unlock(); save(ON_KEY, true);
    if ('Notification' in window && Notification.permission === 'default') {
      var r = Notification.requestPermission(paintBell); if (r && r.then) r.then(paintBell);
    }
    setTimeout(paintBell, 300);
  }
  window.qlqEnableAlerts = enableAll;
  bell.querySelector('.bell-btn').onclick = function (e) { e.stopPropagation(); unlock(); menu.hidden = !menu.hidden; paintBell(); };
  menu.onclick = function (e) { e.stopPropagation(); };
  menu.querySelector('[data-act="on"]').onclick = enableAll;
  menu.querySelector('[data-act="test"]').onclick = function () {
    unlock();
    setTimeout(function () {
      var first = TYPES.filter(function (t) { return wants(t[0]); })[0] || TYPES[0];
      window.qlqBeep(first[0]);
      sysNotify(first[0], 'Thử chuông', 'Thông báo đang hoạt động trên máy này');
    }, 150);
  };
  document.addEventListener('click', function () { menu.hidden = true; });
  paintBell();
})();
