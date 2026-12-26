// Khách chọn món quà trúng từ vòng quay: lưu ngay khi đổi, để tải lại trang hay sang trang đặt hàng vẫn còn.
// Nghe ở document vì thanh tổng tiền của giỏ được thay bằng HTML mới mỗi lần cập nhật.
(() => {
  'use strict';

  // Gửi lần lượt từng lần đổi, tránh lần đổi trước ghi đè lần sau.
  let queue = Promise.resolve();

  document.addEventListener('change', (event) => {
    const box = event.target.closest('[data-wheel-pick]');
    if (!box) return;
    const body = new FormData();
    body.append('csrf', box.dataset.csrf);
    box.querySelectorAll('select').forEach((select) => body.append(select.name, select.value));
    queue = queue
      .then(() => fetch(box.dataset.wheelPick, { method: 'POST', body, credentials: 'same-origin', keepalive: true }))
      // Mất mạng thì bỏ qua: ở trang đặt hàng lựa chọn còn được gửi kèm đơn.
      .catch(() => {});
  });
})();
