// Giỏ hàng: đổi số lượng là tự lưu, không còn nút "Cập nhật giỏ hàng".
// Server vẫn là nơi tính tiền: gửi ngầm form số lượng rồi thay nội dung trang bằng bản server trả về.
(() => {
  'use strict';

  const SELECTOR = '[data-cart-qty-form]';
  let timer = 0;
  let saving = false;
  let changedAgain = false;

  const qtyForm = () => document.querySelector(SELECTOR);

  const isQtyInput = (element) => element.matches(`${SELECTOR} input[type="number"]`);

  // Đang chờ lưu hoặc đang lưu thì chưa được đi tiếp, kẻo đơn mang số lượng cũ.
  const unsaved = () => timer !== 0 || saving;

  // Dùng lại khung thông báo nổi của giỏ hàng (.cart-toast), CSS tự làm mờ sau hơn 2 giây.
  const notify = (message) => {
    document.querySelector('.cart-toast')?.remove();

    const toast = document.createElement('div');
    toast.className = 'cart-toast';
    toast.setAttribute('role', 'status');

    const check = document.createElement('span');
    check.className = 'cart-toast-check';
    check.setAttribute('aria-hidden', 'true');
    check.textContent = '✓';

    const text = document.createElement('span');
    text.textContent = message;

    toast.append(check, text);
    document.body.append(toast);
    setTimeout(() => toast.remove(), 3000);
  };

  const setExpanded = (expanded) => {
    const list = document.querySelector('[data-cart-lines]');
    const button = list?.querySelector('[data-cart-more]');
    if (!button) {
      return;
    }
    list.classList.toggle('is-expanded', expanded);
    button.setAttribute('aria-expanded', String(expanded));
    button.querySelector('span').textContent = expanded ? button.dataset.less : button.dataset.more;
  };

  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-cart-more]');
    if (button) {
      setExpanded(button.getAttribute('aria-expanded') !== 'true');
    }
  });

  const render = (page) => {
    const main = document.querySelector('main');
    const focused = main.contains(document.activeElement) ? document.activeElement.getAttribute('name') : null;
    // Nhớ dòng nào đang mở và danh sách đã xổ hết chưa, để lưu xong không bị đóng lại.
    const opened = new Map(
      [...main.querySelectorAll('[data-cart-line]')].map((line) => [line.dataset.cartLine, line.open])
    );
    const expanded = main.querySelector('[data-cart-lines]')?.classList.contains('is-expanded');
    main.innerHTML = page.querySelector('main').innerHTML;
    main.querySelectorAll('[data-cart-line]').forEach((line) => {
      if (opened.has(line.dataset.cartLine)) {
        line.open = opened.get(line.dataset.cartLine);
      }
    });
    if (expanded) {
      setExpanded(true);
    }

    const count = document.querySelector('.cart-count');
    const freshCount = page.querySelector('.cart-count');
    if (count && freshCount) {
      count.textContent = freshCount.textContent;
    }

    // promotion.js chỉ đồng bộ ô mã lúc tải trang, nên báo lại cho nội dung mới.
    const mode = main.querySelector('input[name="promotion_mode"]:checked');
    if (mode) {
      mode.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (focused) {
      main.querySelector(`[name="${CSS.escape(focused)}"]`)?.focus({ preventScroll: true });
    }
  };

  const save = async () => {
    clearTimeout(timer);
    timer = 0;

    const form = qtyForm();
    if (!form) {
      return;
    }
    if (saving) {
      changedAgain = true;
      return;
    }

    saving = true;
    changedAgain = false;
    form.setAttribute('aria-busy', 'true');

    try {
      const response = await fetch(form.getAttribute('action'), {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin'
      });
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');

      // Bị chuyển sang trang khác (đơn đang khóa ở thanh toán, phiên hết hạn...) thì đi theo.
      if (!response.ok || !/\/cart(\.php)?$/.test(new URL(response.url).pathname)) {
        location.href = response.url;
        return;
      }

      saving = false;
      // Khách sửa tiếp trong lúc đang gửi: gửi lại số mới nhất, không ghi đè bằng bản cũ.
      if (changedAgain || timer !== 0) {
        save();
        return;
      }
      const message = form.dataset.savedMessage;
      render(page);
      notify(message);
    } catch (error) {
      form.submit();
    }
  };

  const schedule = (delay) => {
    clearTimeout(timer);
    timer = setTimeout(save, delay);
  };

  // Nút − / + của dòng món: đổi số trong ô rồi lưu như khi khách tự gõ.
  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-qty-step]');
    if (!button) {
      return;
    }
    const stepper = button.closest('.hyg-stepper');
    const input = stepper.querySelector('input');
    const max = Number(input.max);
    const next = Math.min(max, Math.max(1, Number(input.value) + Number(button.dataset.qtyStep)));
    input.value = String(next);
    stepper.querySelector('[data-qty-step="-1"]').disabled = next <= 1;
    stepper.querySelector('[data-qty-step="1"]').disabled = next >= max;
    schedule(600);
  });

  // Danh sách tùy chọn của dòng món: bấm ra ngoài thì đóng.
  document.addEventListener('click', (event) => {
    document.querySelectorAll('.cart-lines .hyg-item-opts[open]').forEach((box) => {
      if (!box.contains(event.target)) {
        box.open = false;
      }
    });
  });

  document.addEventListener('change', (event) => {
    const input = event.target;
    if (!isQtyInput(input)) {
      return;
    }
    // Ô để trống thì server hiểu là 0 và xóa món, nên trả lại số cũ.
    if (input.value.trim() === '') {
      input.value = input.defaultValue;
      return;
    }
    // Chờ một chút để bấm mũi tên liên tục chỉ gửi một lần.
    schedule(600);
  });

  document.addEventListener('focusout', (event) => {
    if (isQtyInput(event.target) && timer !== 0) {
      save();
    }
  });

  // Enter mặc định sẽ bấm nút "Xóa" đầu tiên của form, nên đổi thành lưu số lượng.
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || !isQtyInput(event.target)) {
      return;
    }
    event.preventDefault();
    if (event.target.value !== event.target.defaultValue) {
      save();
    }
  });

  document.addEventListener('submit', (event) => {
    if (event.target.matches(SELECTOR)) {
      // Nút "Xóa" gửi cả form, đã kèm số lượng mới.
      clearTimeout(timer);
      timer = 0;
      return;
    }
    if (unsaved()) {
      event.preventDefault();
      event.stopPropagation();
    }
  }, true);

  // Khách đổi ưu đãi: lưu ngầm rồi thay thanh tổng tiền, để tiền giảm hiện ngay.
  let offerQueue = Promise.resolve();
  const saveOffer = async (selector) => {
    const form = document.querySelector(selector);
    if (!form) return;
    // form.action trả về ô input tên "action", phải đọc thuộc tính.
    const response = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) });
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const freshBar = page.querySelector('.cart-bar');
    if (!response.ok || !freshBar) {
      location.href = response.url;
      return;
    }
    document.querySelector('.cart-bar')?.replaceWith(freshBar);
    // Mã giảm giá có thể đổi số tiền theo ưu đãi.
    const box = document.querySelector('.voucher-box');
    const freshBox = page.querySelector('.voucher-box');
    if (box && freshBox && box.textContent.replace(/\s+/g, '') !== freshBox.textContent.replace(/\s+/g, '')) {
      box.replaceWith(freshBox);
    }
  };

  document.addEventListener('change', (event) => {
    const selector = '[data-promotion-selector]:not([data-promotion-group])';
    // Chỉ lưu khi chính khách bấm; sự kiện do script phát lại thì bỏ qua.
    if (!event.isTrusted || !event.target.matches(`${selector} input[name="promotion_mode"]`)) return;
    offerQueue = offerQueue
      .then(() => saveOffer(selector))
      .catch(() => alert('Chưa cập nhật được tiền giảm, vui lòng kiểm tra mạng rồi thử lại.'));
  });
})();
