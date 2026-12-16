// Nút "Chơi ngay" ở giỏ hàng: lưu ưu đãi Mini-game ngầm rồi mở popup vòng quay, không tải lại trang.
// Giỏ tự cập nhật bằng cách thay cả <main>, nên mọi phần tử được tìm lại tại thời điểm bấm.
(() => {
  'use strict';

  let busy = false;
  const pause = () => new Promise((resolve) => setTimeout(resolve, 100));

  window.closeMinigameModal = () => document.getElementById('minigameModal')?.close();

  // Server chỉ cho quay khi ưu đãi đã lưu trong phiên là "draw", nên phải lưu xong mới mở.
  const saveDrawChoice = async () => {
    const form = document.querySelector('[data-promotion-selector]');
    const draw = form.querySelector('input[name="promotion_mode"][value="draw"]');
    draw.checked = true;
    draw.dispatchEvent(new Event('change', { bubbles: true }));

    // form.action trả về ô input tên "action", phải đọc thuộc tính.
    const response = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) });
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const group = form.hasAttribute('data-promotion-group');
    if (!response.ok || !swap(page, group)) {
      // Bị chuyển sang trang khác (phiên hết hạn...) thì đi theo.
      location.href = response.url;
      return false;
    }
    // Phòng nhóm: giỏ đổi theo thành viên nên lấy lại cả số lượt trong popup.
    const dialog = document.getElementById('minigameModal');
    const freshDialog = page.getElementById('minigameModal');
    if (group && dialog && freshDialog) dialog.innerHTML = freshDialog.innerHTML;
    return true;
  };

  // Đổi từ "Mua 4 tặng 1" sang Mini-game thì tiền giảm thay đổi theo: thay thanh tổng tiền (giỏ) hoặc phòng nhóm.
  const swap = (page, group) => {
    const selector = group ? '#hyg-room-live' : '.cart-bar';
    const fresh = page.querySelector(selector);
    if (!fresh) return false;
    document.querySelector(selector)?.replaceWith(fresh);
    return true;
  };

  const open = async () => {
    // Số lượng đang được lưu dở thì chờ xong, để popup lấy đúng số lượt.
    while (document.querySelector('[data-cart-qty-form][aria-busy]')) {
      await pause();
    }
    if (!(await saveDrawChoice())) return;

    const dialog = document.getElementById('minigameModal');
    if (!dialog) return;
    window.initWheel(dialog.querySelector('[data-wheel]'));
    dialog.showModal();
    // Không để trình duyệt tự đóng khung quanh nút ✕ khi vừa mở.
    dialog.focus();
  };

  // Đóng popup sau khi quay: lấy lại thanh tổng tiền để quà vừa trúng được trừ ngay.
  const refreshBar = async () => {
    const response = await fetch(location.pathname + location.search, { credentials: 'same-origin' });
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    if (!response.ok || !swap(page, Boolean(document.getElementById('hyg-room-live')))) {
      location.reload();
    }
  };

  // Sự kiện close không nổi bọt nên phải nghe ở pha capture.
  document.addEventListener('close', (event) => {
    if (event.target.id !== 'minigameModal') return;
    if (!event.target.querySelector('[data-wheel]')?.dataset.played) return;
    refreshBar().catch(() => location.reload());
  }, true);

  document.addEventListener('click', async (event) => {
    if (!event.target.closest('.promotion-play') || busy) return;
    busy = true;
    try {
      await open();
    } catch (error) {
      alert('Chưa mở được Mini-game, vui lòng kiểm tra mạng rồi thử lại.');
    } finally {
      busy = false;
    }
  });
})();
