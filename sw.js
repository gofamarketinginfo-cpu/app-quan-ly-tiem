// Service worker tối giản: giúp cài app lên màn hình chính. Luôn lấy dữ liệu mới từ máy chủ.
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
self.addEventListener('fetch', function (e) {
  if (e.request.mode === 'navigate') {
    e.respondWith(fetch(e.request).catch(function () {
      return new Response('<meta charset="utf-8"><meta name="viewport" content="width=device-width"><p style="font-family:sans-serif;padding:20px">Mất kết nối mạng. Vui lòng kiểm tra Wi-Fi hoặc 4G rồi thử lại.</p>', {headers: {'Content-Type': 'text/html; charset=utf-8'}});
    }));
  }
});

// Bấm vào thông báo đơn mới: mở (hoặc chuyển sang) tab app và đi tới đúng trang.
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var url = new URL((e.notification.data && e.notification.data.url) || 'index.php', self.registration.scope).href;
  e.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      if (list[i].url.indexOf(self.registration.scope) === 0 && 'focus' in list[i]) {
        return list[i].focus().then(function (c) { return c && c.navigate ? c.navigate(url) : null; });
      }
    }
    return self.clients.openWindow(url);
  }));
});
