/*
 * Khóa phần tử trên giao diện admin theo quyền thao tác (cấu hình do máy chủ đặt trong window.HRP_LOCK).
 *   window.HRP_LOCK = { mode: 'disable' | 'hide', selectors: [...], message: '...' }
 * Phần tử khớp selector bị làm xám và không cho bấm (disable) hoặc bị ẩn (hide).
 *
 * ĐÂY CHỈ LÀ LỚP GIAO DIỆN, không phải rào chắn bảo mật. Máy chủ vẫn phải kiểm tra quyền ở mọi thao tác.
 */
(function () {
  'use strict';

  var config = window.HRP_LOCK;
  if (!config || !Array.isArray(config.selectors) || config.selectors.length === 0) {
    return;
  }

  // Chỉ giữ selector hợp lệ để một selector sai không làm hỏng cả danh sách.
  var valid = config.selectors.filter(function (selector) {
    if (typeof selector !== 'string' || selector === '') {
      return false;
    }
    try {
      document.createDocumentFragment().querySelector(selector);
      return true;
    } catch (error) {
      return false;
    }
  });
  if (valid.length === 0) {
    return;
  }

  var selector = valid.join(',');
  var hide = config.mode === 'hide';
  var message = typeof config.message === 'string' ? config.message : '';
  var CONTROLS = 'button, input, select, textarea';

  function all(root, query) {
    return Array.prototype.slice.call(root.querySelectorAll(query));
  }

  function addStyle() {
    var style = document.createElement('style');
    style.setAttribute('data-hrp-lock-style', '1');
    style.textContent =
      '.hrp-locked{opacity:.45!important;filter:grayscale(1)!important;cursor:not-allowed!important}' +
      '.hrp-locked *{cursor:not-allowed!important}';
    document.head.appendChild(style);
  }

  // Khóa chính phần tử này (nếu là điều khiển hoặc liên kết) và mọi điều khiển, liên kết nằm bên trong nó.
  function lockInside(root) {
    if (root.matches && root.matches(CONTROLS)) {
      root.disabled = true;
      root.setAttribute('aria-disabled', 'true');
    }
    if (root.matches && root.matches('a[href]')) {
      root.setAttribute('tabindex', '-1');
      root.setAttribute('aria-disabled', 'true');
    }
    all(root, CONTROLS).forEach(function (control) {
      control.disabled = true;
      control.setAttribute('aria-disabled', 'true');
    });
    all(root, 'a[href]').forEach(function (link) {
      link.setAttribute('tabindex', '-1');
      link.setAttribute('aria-disabled', 'true');
    });
  }

  function lockElement(element) {
    if (element.getAttribute('data-hrp-locked')) {
      return;
    }
    element.setAttribute('data-hrp-locked', '1');

    if (hide) {
      element.hidden = true;
      element.style.setProperty('display', 'none', 'important');
      return;
    }

    element.classList.add('hrp-locked');
    element.setAttribute('aria-disabled', 'true');
    element.setAttribute('tabindex', '-1');
    if (message) {
      element.setAttribute('title', message);
    }
    if ('disabled' in element) {
      element.disabled = true;
    }
    lockInside(element);
  }

  function scan(root) {
    if (!root || (root.nodeType !== 1 && root.nodeType !== 9)) {
      return;
    }
    if (root.nodeType === 1 && root.matches(selector)) {
      lockElement(root);
    }
    all(root, selector).forEach(lockElement);
  }

  function lockedAncestor(target) {
    return target && target.closest ? target.closest('[data-hrp-locked]') : null;
  }

  // Chặn thao tác dù trang có script khác gắn sự kiện: bắt ở pha capture, trước mọi trình xử lý khác.
  function block(event) {
    event.preventDefault();
    event.stopImmediatePropagation();
  }

  document.addEventListener('click', function (event) {
    if (lockedAncestor(event.target)) {
      block(event);
    }
  }, true);

  document.addEventListener('submit', function (event) {
    if (lockedAncestor(event.target) || lockedAncestor(event.submitter)) {
      block(event);
    }
  }, true);

  document.addEventListener('keydown', function (event) {
    if ((event.key === 'Enter' || event.key === ' ') && lockedAncestor(event.target)) {
      block(event);
    }
  }, true);

  function start() {
    if (!hide) {
      addStyle();
    }
    scan(document);

    // Phần tử được thêm sau khi tải trang (ví dụ danh sách đơn tự làm mới) cũng bị khóa.
    if (typeof MutationObserver === 'function') {
      new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
          Array.prototype.forEach.call(mutation.addedNodes, function (node) {
            if (node.nodeType !== 1) {
              return;
            }
            if (lockedAncestor(node)) {
              lockInside(node);
            }
            scan(node);
          });
        });
      }).observe(document.body, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
