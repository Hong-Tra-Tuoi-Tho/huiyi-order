// Khung "Mã ưu đãi" ở giỏ hàng: gửi ngầm rồi thay đúng phần thay đổi, không tải lại trang.
// Server vẫn là nơi tính tiền: trang trả về được cắt lấy khung mã, hóa đơn và dòng thông báo.
(() => {
  'use strict';

  let busy = false;

  const panelOf = (tab) => document.getElementById(tab.getAttribute('aria-controls'));

  // Mở một danh sách (Ví / Hệ thống) thì đóng danh sách còn lại.
  const openTab = (box, tab, open) => {
    box.querySelectorAll('[data-vb-tab]').forEach((other) => {
      other.setAttribute('aria-expanded', 'false');
      panelOf(other).hidden = true;
    });
    tab.setAttribute('aria-expanded', open ? 'true' : 'false');
    panelOf(tab).hidden = !open;
  };

  // Nghe ở document vì khung mã được thay mới sau mỗi lần áp / bỏ mã.
  document.addEventListener('click', (event) => {
    const tab = event.target.closest('[data-vb-tab]');
    if (tab) {
      openTab(tab.closest('.voucher-box'), tab, tab.getAttribute('aria-expanded') !== 'true');
    }
  });

  const showMessages = (box, messages) => {
    document.querySelectorAll('[data-coupon-flash]').forEach((old) => old.remove());
    const title = box.querySelector('h3');
    messages.reverse().forEach((message) => title.after(message));
  };

  const apply = async (form, submitter) => {
    const box = form.closest('.voucher-box');
    const data = new FormData(form);
    if (submitter && submitter.name) {
      data.append(submitter.name, submitter.value);
    }
    busy = true;
    box.classList.add('is-busy');
    try {
      // Dùng getAttribute vì form có ô tên "action", form.action sẽ trả về ô đó.
      const response = await fetch(form.getAttribute('action'), {
        method: 'POST',
        body: data,
        credentials: 'same-origin'
      });
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const freshBox = page.querySelector('.voucher-box');
      if (!response.ok || !freshBox) {
        // Bị chuyển sang trang khác (đơn đang khóa ở thanh toán, phiên hết hạn...) thì đi theo.
        location.href = response.url;
        return;
      }
      const opened = box.querySelector('[data-vb-tab][aria-expanded="true"]')?.getAttribute('aria-controls');
      // Đơn nhóm: tổng tiền nằm cùng vùng với khung mã nên thay cả phòng.
      const live = box.closest('#hyg-room-live');
      const freshLive = page.getElementById('hyg-room-live');
      if (live && freshLive) {
        live.replaceWith(freshLive);
      } else {
        box.replaceWith(freshBox);
      }
      const tab = opened && freshBox.querySelector(`[data-vb-tab][aria-controls="${opened}"]`);
      if (tab) openTab(freshBox, tab, true);

      const summary = document.querySelector('.cart-bar');
      const freshSummary = page.querySelector('.cart-bar');
      if (summary && freshSummary) summary.replaceWith(freshSummary);

      showMessages(freshBox, [...page.querySelectorAll('[data-coupon-flash]')]);
    } catch (error) {
      const message = document.createElement('div');
      message.className = 'alert danger';
      message.dataset.couponFlash = '';
      message.textContent = 'Chưa gửi được, vui lòng kiểm tra mạng rồi thử lại.';
      showMessages(box, [message]);
      box.classList.remove('is-busy');
      delete form.dataset.submitting;
    } finally {
      busy = false;
    }
  };

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!form.closest('.voucher-box') || event.defaultPrevented) return;
    event.preventDefault();
    if (!busy) apply(form, event.submitter);
  });
})();
