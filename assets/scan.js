/* Quét mã vạch bằng camera điện thoại / máy tính.
 * qlqScan(function (code) { ...; return true; })  -> trả về true để đóng, false để quét tiếp.
 * Dùng BarcodeDetector có sẵn của trình duyệt (Chrome Android); máy không có (iPhone) thì tải thư viện ZXing. */
(function () {
  var zxingLoading = null;
  function loadZxing() {
    if (window.ZXing) return Promise.resolve();
    if (!zxingLoading) {
      zxingLoading = new Promise(function (ok, fail) {
        var s = document.createElement('script');
        s.src = 'assets/zxing.min.js'; s.onload = ok; s.onerror = fail;
        document.head.appendChild(s);
      });
    }
    return zxingLoading;
  }
  function beep() {
    try {
      var c = new (window.AudioContext || window.webkitAudioContext)(), o = c.createOscillator(), g = c.createGain();
      o.frequency.value = 1200; o.connect(g); g.connect(c.destination); g.gain.value = 0.2;
      o.start(); o.stop(c.currentTime + 0.12);
    } catch (e) {}
    if (navigator.vibrate) navigator.vibrate(80);
  }
  window.qlqScan = function (onCode) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      alert('Trình duyệt này không mở được camera. Hãy mở trang bằng Chrome hoặc Safari (địa chỉ https).');
      return;
    }
    var box = document.createElement('div');
    box.className = 'scanbox';
    box.innerHTML = '<div class="scanin"><video playsinline muted></video><div class="scanline"></div>' +
      '<p>Đưa mã vạch vào giữa khung</p><p class="scanmsg"></p><button type="button" class="btn alt">Đóng</button></div>';
    document.body.appendChild(box);
    var video = box.querySelector('video'), msg = box.querySelector('.scanmsg'), stream = null, stopped = false, reader = null, last = '', lastAt = 0;
    function stop() {
      stopped = true;
      if (reader) { try { reader.reset(); } catch (e) {} }
      if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
      box.remove();
    }
    box.querySelector('button').onclick = stop;
    function found(code) {
      var now = Date.now();
      if (code === last && now - lastAt < 2000) return;
      last = code; lastAt = now;
      beep();
      if (onCode(code) !== false) stop(); else msg.textContent = 'Đã quét: ' + code;
    }
    var cams = {video: {facingMode: 'environment', width: {ideal: 1280}, height: {ideal: 720}}, audio: false};
    if ('BarcodeDetector' in window) {
      navigator.mediaDevices.getUserMedia(cams).then(function (s) {
        stream = s; video.srcObject = s; return video.play();
      }).then(function () {
        var det = new window.BarcodeDetector({formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code']});
        (function tick() {
          if (stopped) return;
          det.detect(video).then(function (r) { if (r.length) found(r[0].rawValue); }).catch(function () {}).then(function () { setTimeout(tick, 200); });
        })();
      }).catch(function () { msg.textContent = 'Không mở được camera. Hãy cho phép trang dùng camera rồi thử lại.'; });
    } else {
      msg.textContent = 'Đang mở camera...';
      loadZxing().then(function () {
        if (stopped) return;
        reader = new window.ZXing.BrowserMultiFormatReader();
        msg.textContent = '';
        return reader.decodeFromConstraints(cams, video, function (res) { if (res && !stopped) found(res.getText()); });
      }).catch(function () { msg.textContent = 'Không mở được camera. Hãy cho phép trang dùng camera rồi thử lại.'; });
    }
  };
})();
