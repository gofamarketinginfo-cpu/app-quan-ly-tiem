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
