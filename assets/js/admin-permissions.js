/*
 * Giao diện phân quyền (admin/accounts.php).
 * Chỉ là lớp tiện ích: ẩn hiện, đếm, tick liên động, hộp thoại và danh sách selector.
 * Việc lưu và kiểm tra quyền luôn do máy chủ làm. Selector chỉ là gợi ý để ẩn phần tử trên giao diện.
 */
(function () {
  'use strict';

  function all(root, selector) {
    return Array.prototype.slice.call(root.querySelectorAll(selector));
  }

  // Lọc theo từ khóa và mở/thu gọn tất cả, dùng chung cho tab chức vụ và tab danh mục quyền.
  function bindSearchAndExpand(root, pages) {
    var search = root.querySelector('[data-hrp-search]');
    var expand = root.querySelector('[data-hrp-expand]');

    if (search) {
      search.addEventListener('input', function () {
        var term = search.value.trim().toLowerCase();
        pages.forEach(function (page) {
          var text = page.getAttribute('data-search') || '';
          page.hidden = term !== '' && text.indexOf(term) === -1;
        });
      });
    }

    if (expand) {
      expand.addEventListener('click', function () {
        var open = expand.getAttribute('data-state') !== 'open';
        pages.forEach(function (page) {
          if (!page.hidden) {
            page.open = open;
          }
        });
        expand.setAttribute('data-state', open ? 'open' : 'closed');
        expand.textContent = expand.getAttribute(open ? 'data-close-text' : 'data-open-text');
      });
    }
  }

  // ------------------------------------------------------------------------
  // Tab "Chức vụ & phân quyền": cây quyền có ô tick
  // ------------------------------------------------------------------------
  function initPermissionForm(form) {
    var pages = all(form, '[data-hrp-page]');
    var dirtyNote = form.querySelector('[data-hrp-dirty]');
    var cancel = form.querySelector('[data-hrp-cancel]');
    var roleItem = document.querySelector('[data-hrp-role-current]');

    // Tập mã quyền đang được tick, dùng so với lúc tải trang để biết có thay đổi chưa lưu.
    function currentSet() {
      return all(form, 'input[name="perm[]"]').filter(function (box) { return box.checked; })
        .map(function (box) { return box.value; }).sort().join('|');
    }
    var initial = currentSet();

    // Cập nhật số đếm thao tác của từng page, trạng thái mờ khi tắt truy cập, và cảnh báo thay đổi chưa lưu.
    function refresh() {
      pages.forEach(function (page) {
        var pageBox = page.querySelector('[data-hrp-page-box]');
        var actions = all(page, '[data-hrp-action-box]');
        var checked = actions.filter(function (box) { return box.checked; }).length;

        var count = page.querySelector('[data-hrp-count]');
        if (count) {
          count.textContent = checked + '/' + actions.length;
        }
        page.classList.toggle('is-off', !pageBox.checked);
      });

      var dirty = currentSet() !== initial;
      if (dirtyNote) {
        dirtyNote.hidden = !dirty;
      }
      if (cancel) {
        cancel.disabled = !dirty;
      }
      if (roleItem) {
        roleItem.classList.toggle('is-dirty', dirty);
      }
    }

    // Bỏ tick page thì bỏ tick các action của nó. Tick một action thì tự tick page cha.
    form.addEventListener('change', function (event) {
      var target = event.target;
      var page = target.closest('[data-hrp-page]');
      if (!page) {
        return;
      }

      if (target.matches('[data-hrp-page-box]') && !target.checked) {
        all(page, '[data-hrp-action-box]').forEach(function (box) { box.checked = false; });
      }
      if (target.matches('[data-hrp-action-box]') && target.checked) {
        page.querySelector('[data-hrp-page-box]').checked = true;
      }
      refresh();
    });

    function setOpen(page, open) {
      var panel = page.querySelector('[data-hrp-actions]');
      var toggle = page.querySelector('[data-hrp-toggle]');
      if (!panel || !toggle) {
        return;
      }
      panel.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    // Mở/đóng danh sách thao tác của một page (bấm nút "0/1" hoặc tên chức năng).
    form.addEventListener('click', function (event) {
      var trigger = event.target.closest('[data-hrp-toggle], .hrp-trow-name');
      if (!trigger) {
        return;
      }
      var page = trigger.closest('[data-hrp-page]');
      var toggle = page.querySelector('[data-hrp-toggle]');
      if (toggle) {
        setOpen(page, toggle.getAttribute('aria-expanded') !== 'true');
      }
    });

    // "Hủy": trả mọi ô về trạng thái đã lưu.
    if (cancel) {
      cancel.addEventListener('click', function () {
        all(form, 'input[name="perm[]"]').forEach(function (box) { box.checked = box.defaultChecked; });
        refresh();
      });
    }

    bindSearchAndExpand(form, pages);
    refresh();
  }

  // ------------------------------------------------------------------------
  // Tab "Danh mục quyền": hộp thoại và danh sách phần tử cần kiểm soát
  // ------------------------------------------------------------------------

  // Ô chọn phần tử đang chờ kết quả từ trang web đã mở bằng nút "Chọn phần tử trên Web".
  var waitingBox = null;

  function initSelectorBox(box) {
    var store = box.querySelector('[data-hrp-selector-value]');
    var list = box.querySelector('[data-hrp-el-list]');
    var empty = box.querySelector('[data-hrp-el-empty]');
    var pick = box.querySelector('[data-hrp-pick]');
    var toggle = box.querySelector('[data-hrp-manual-toggle]');
    var manual = box.querySelector('[data-hrp-manual]');
    var input = box.querySelector('[data-hrp-manual-input]');
    var addButton = box.querySelector('[data-hrp-manual-add]');
    var message = box.querySelector('[data-hrp-msg]');
    var items = [];

    function say(text) {
      message.textContent = text || '';
    }

    function load() {
      items = store.value.split(/\r?\n/)
        .map(function (line) { return line.trim(); })
        .filter(function (line) { return line !== ''; });
      render();
    }

    function render() {
      store.value = items.join('\n');
      list.innerHTML = '';
      items.forEach(function (selector, index) {
        var row = document.createElement('li');
        var code = document.createElement('code');
        var remove = document.createElement('button');
        code.textContent = selector;
        remove.type = 'button';
        remove.className = 'hrp-x';
        remove.setAttribute('data-hrp-el-remove', String(index));
        remove.setAttribute('aria-label', box.getAttribute('data-msg-remove') || '');
        remove.innerHTML = '&times;';
        row.appendChild(code);
        row.appendChild(remove);
        list.appendChild(row);
      });
      empty.hidden = items.length > 0;
      list.hidden = items.length === 0;
    }

    // Thêm một selector. Trả 'ok', 'invalid' hoặc 'dup'.
    function add(selector) {
      selector = String(selector || '').trim();
      if (selector === '' || selector.length > 255 || /[\u0000-\u001f\u007f]/.test(selector)) {
        return 'invalid';
      }
      try {
        document.createDocumentFragment().querySelector(selector);
      } catch (error) {
        return 'invalid';
      }
      if (items.indexOf(selector) !== -1) {
        return 'dup';
      }
      items.push(selector);
      render();
      return 'ok';
    }

    function report(result) {
      if (result === 'ok') {
        say(box.getAttribute('data-msg-added'));
      } else if (result === 'dup') {
        say(box.getAttribute('data-msg-dup'));
      } else {
        say(box.getAttribute('data-msg-invalid'));
      }
    }

    list.addEventListener('click', function (event) {
      var button = event.target.closest('[data-hrp-el-remove]');
      if (!button) {
        return;
      }
      items.splice(parseInt(button.getAttribute('data-hrp-el-remove'), 10), 1);
      render();
      say('');
    });

    toggle.addEventListener('click', function () {
      manual.hidden = !manual.hidden;
      if (!manual.hidden) {
        input.focus();
      }
    });

    function addManual() {
      var result = add(input.value);
      if (result === 'ok') {
        input.value = '';
        say('');
      } else {
        report(result);
      }
    }
    addButton.addEventListener('click', addManual);
    input.addEventListener('keydown', function (event) {
      if (event.key === 'Enter') {
        event.preventDefault();
        addManual();
      }
    });

    // Mẫu route (có * không vượt qua dấu /) -> biểu thức chính quy.
    function patternRegex(pattern) {
      var source = pattern.toLowerCase().replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '[^/]*');
      return new RegExp('^' + source + '$');
    }

    // Đường dẫn admin tự gõ phải: tương đối, bắt đầu admin/ hoặc mobile-admin/, là tệp .php, không có ../, và thuộc route của quyền cha.
    // Trả về địa chỉ đầy đủ kèm ?tracking_picker=1, hoặc chuỗi rỗng (đã báo lỗi) nếu không hợp lệ.
    function buildPickerUrl() {
      var pathInput = box.querySelector('[data-hrp-picker-path]');
      var value = pathInput ? pathInput.value.trim() : '';
      var shape = /^(admin|mobile-admin)\/[A-Za-z0-9_.\-]+\.php(\?[^#\s]*)?$/;
      var patterns = [];
      try {
        patterns = JSON.parse(box.getAttribute('data-picker-patterns') || '[]');
      } catch (error) {
        patterns = [];
      }
      var route = value.split('?')[0].toLowerCase();
      var inScope = patterns.some(function (pattern) { return patternRegex(pattern).test(route); });
      if (value.indexOf('..') !== -1 || !shape.test(value) || !inScope) {
        say(box.getAttribute('data-msg-route') || '');
        return '';
      }
      say('');
      var base = box.getAttribute('data-picker-base') || '';
      return base + value + (value.indexOf('?') === -1 ? '?' : '&') + 'tracking_picker=1';
    }

    // Mở trang thật ở tab mới. Công cụ chọn phần tử trên trang đó gửi selector về lại bằng postMessage.
    pick.addEventListener('click', function () {
      var url = buildPickerUrl();
      if (!url) {
        return;
      }
      waitingBox = { add: add, report: report, say: say };
      window.open(url, 'hrp-picker');
      say(box.getAttribute('data-msg-hint'));
    });

    // Đóng hộp thoại mà không lưu thì lần mở sau trở về dữ liệu đã lưu.
    box.addEventListener('hrp-reset', function () {
      manual.hidden = true;
      input.value = '';
      say('');
      load();
    });

    load();
  }

  function initCatalog(root) {
    var pages = all(root, '[data-hrp-page]');
    bindSearchAndExpand(root, pages);

    root.addEventListener('click', function (event) {
      var opener = event.target.closest('[data-hrp-open]');
      if (opener) {
        var dialog = document.getElementById(opener.getAttribute('data-hrp-open'));
        if (dialog && typeof dialog.showModal === 'function') {
          event.preventDefault();
          dialog.showModal();
        }
        return;
      }

      var closer = event.target.closest('[data-hrp-close]');
      if (closer) {
        var owner = closer.closest('dialog');
        if (owner) {
          owner.close();
        }
        return;
      }
    });

    all(root, 'dialog.hrp-dialog').forEach(function (dialog) {
      // Bấm ra ngoài hộp thoại thì đóng.
      dialog.addEventListener('click', function (event) {
        if (event.target === dialog) {
          dialog.close();
        }
      });
      dialog.addEventListener('close', function () {
        var form = dialog.querySelector('form');
        if (form) {
          form.reset();
          all(form, '[data-hrp-selectors]').forEach(function (box) {
            box.dispatchEvent(new window.Event('hrp-reset'));
          });
        }
      });
    });

    all(root, '[data-hrp-selectors]').forEach(initSelectorBox);
  }

  // Biểu mẫu "Tạo chức vụ mới": nút Tạo chỉ mở khi đã nhập tên, nút Hủy xóa ô nhập.
  all(document, '[data-hrp-role-new]').forEach(function (form) {
    var input = form.querySelector('[data-hrp-role-new-name]');
    var submit = form.querySelector('[data-hrp-role-new-submit]');
    var cancel = form.querySelector('[data-hrp-role-new-cancel]');

    function sync() {
      submit.disabled = input.value.trim() === '';
    }
    input.addEventListener('input', sync);
    cancel.addEventListener('click', function () {
      input.value = '';
      sync();
      input.blur();
    });
    sync();
  });

  // Kéo thả (hoặc chọn) file JSON danh mục quyền: đọc nội dung, kiểm tra sơ bộ rồi tự gửi lên máy chủ để lưu vào DB.
  // Máy chủ mới là nơi kiểm tra đầy đủ (cấu trúc, quyền, đường dẫn, selector); ở đây chỉ chặn file quá lớn hoặc không phải JSON.
  function initCatalogDrop(box) {
    var form = box.querySelector('[data-hrp-io-form]');
    var drop = box.querySelector('[data-hrp-drop]');
    var fileInput = box.querySelector('[data-hrp-io-file]');
    var json = box.querySelector('[data-hrp-io-json]');
    var text = box.querySelector('[data-hrp-drop-text]');
    var original = text.textContent;
    var busy = false;

    function fail() {
      text.textContent = drop.getAttribute('data-bad-file');
      drop.classList.add('is-error');
      drop.classList.remove('is-over');
    }

    function handle(file) {
      if (busy || !file) {
        return;
      }
      drop.classList.remove('is-error');
      if (!/\.json$/i.test(file.name) || file.size > 1000000) {
        fail();
        return;
      }
      var reader = new window.FileReader();
      reader.onload = function () {
        var content = String(reader.result);
        try {
          JSON.parse(content);
        } catch (error) {
          fail();
          return;
        }
        busy = true;
        json.value = content;
        text.textContent = drop.getAttribute('data-busy');
        drop.classList.add('is-busy');
        form.submit();
      };
      reader.onerror = fail;
      reader.readAsText(file, 'UTF-8');
    }

    ['dragenter', 'dragover'].forEach(function (name) {
      drop.addEventListener(name, function (event) {
        event.preventDefault();
        drop.classList.add('is-over');
      });
    });
    ['dragleave', 'dragend'].forEach(function (name) {
      drop.addEventListener(name, function () {
        drop.classList.remove('is-over');
      });
    });
    drop.addEventListener('drop', function (event) {
      event.preventDefault();
      drop.classList.remove('is-over');
      var files = event.dataTransfer && event.dataTransfer.files;
      handle(files && files[0]);
    });
    fileInput.addEventListener('change', function () {
      handle(fileInput.files && fileInput.files[0]);
      fileInput.value = '';
    });
    text.textContent = original;
  }

  all(document, '[data-hrp-io]').forEach(initCatalogDrop);

  all(document, '[data-hrp-form]').forEach(initPermissionForm);
  all(document, '[data-hrp-catalog]').forEach(initCatalog);

  // Kết quả từ công cụ chọn phần tử (tracking-picker.js) chạy ở tab khác của cùng website.
  window.addEventListener('message', function (event) {
    var data = event.data;
    if (event.origin !== window.location.origin || !data || data.type !== 'htk-pick' || typeof data.selector !== 'string') {
      return;
    }
    if (waitingBox) {
      waitingBox.report(waitingBox.add(data.selector));
    }
  });

  // Hỏi xác nhận trước khi xóa.
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (form.matches && form.matches('[data-hrp-confirm]')) {
      if (!window.confirm(form.getAttribute('data-hrp-confirm'))) {
        event.preventDefault();
      }
    }
  });
  document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('[data-hrp-confirm-click]') : null;
    if (button && !window.confirm(button.getAttribute('data-hrp-confirm-click'))) {
      event.preventDefault();
    }
  });
})();
