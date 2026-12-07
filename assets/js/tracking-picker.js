/**
 * Công cụ chọn phần tử cho admin (chỉ được nạp khi admin đã đăng nhập mở trang với ?tracking_picker=1).
 * Rê chuột → viền xanh; bấm → sinh selector, báo số phần tử khớp; xác nhận → gửi về tab admin đã mở trang này.
 * Trang ở chế độ này không ghi log tracking.
 */
(function () {
  'use strict';

  var messages = {
    vi: {
      intro: 'Chế độ chọn phần tử: rê chuột vào nút cần theo dõi rồi bấm vào nút đó.',
      pause: 'Tạm dừng để mở popup',
      paused: 'Đang tạm dừng: bạn thao tác như bình thường (thao tác là thật, ví dụ bấm Hủy nhóm sẽ hủy thật). Mở popup xong, bấm Tiếp tục chọn.',
      resume: 'Tiếp tục chọn',
      one: 'Khớp 1 phần tử.',
      many: 'Khớp {count} phần tử (các nút cùng loại đều được đếm).',
      button: 'Nút: “{text}”.',
      use: 'Dùng phần tử này',
      more: 'Dùng và chọn thêm',
      retry: 'Chọn lại',
      added: 'Đã thêm vào thao tác. Rê chuột và bấm vào phần tử tiếp theo, hoặc quay lại tab admin để lưu.',
      sent: 'Đã gửi về trang admin. Bạn có thể đóng tab này.',
      missing: 'Không tìm thấy tab admin đã mở trang này. Hãy mở lại từ trang cấu hình.'
    },
    en: {
      intro: 'Click the button you want to track.',
      pause: 'Pause to open a popup',
      paused: 'Selection is paused. Actions on this page take effect, including cancelling a group. Open the popup, then resume selection.',
      resume: 'Resume selection',
      one: 'Matches 1 element.',
      many: 'Matches {count} elements. All matching buttons will be counted.',
      button: 'Button: “{text}”.',
      use: 'Use this element',
      more: 'Use and select another',
      retry: 'Select again',
      added: 'Element added. Select another element or return to the admin tab to save.',
      sent: 'Selection sent to the admin tab. You can close this tab.',
      missing: 'The admin tab could not be found. Reopen the picker from tracking settings.'
    },
    zh: {
      intro: '請點選要追蹤的按鈕。',
      pause: '暫停選取以開啟彈出視窗',
      paused: '選取已暫停。在此頁面的操作會實際生效，包括取消團購。開啟彈出視窗後，請按「繼續選取」。',
      resume: '繼續選取',
      one: '符合 1 個元素。',
      many: '符合 {count} 個元素，所有符合的按鈕都會列入統計。',
      button: '按鈕文字為「{text}」。',
      use: '使用此元素',
      more: '使用並繼續選取',
      retry: '重新選取',
      added: '已加入追蹤動作。請選取下一個元素，或回到後台分頁儲存。',
      sent: '選取結果已送回後台，可以關閉此分頁。',
      missing: '找不到開啟此頁面的後台分頁。請從追蹤設定重新開啟選取工具。'
    }
  };
  var text = messages[document.documentElement.lang.split('-')[0]] || messages.vi;

  var BLUE = '#1a73e8';
  var GREEN = '#2e9f5b';
  var hoverBox = null;
  var matchBoxes = [];
  var bar = null;
  var chosen = null;
  var locked = false;
  var paused = false;

  function make(tag, css, text) {
    var node = document.createElement(tag);
    node.style.cssText = css;
    if (text) node.textContent = text;
    return node;
  }

  function isOwn(node) {
    return !!(bar && node && (node === bar || bar.contains(node)));
  }

  function esc(value) {
    return window.CSS && CSS.escape ? CSS.escape(value) : String(value).replace(/([^\w-])/g, '\\$1');
  }

  function count(selector) {
    try {
      return document.querySelectorAll(selector).length;
    } catch (error) {
      return 0;
    }
  }

  function stableClass(name) {
    return /^[A-Za-z][\w-]*$/.test(name) &&
      !/\d{3,}/.test(name) &&
      !/^(active|open|show|shown|hover|focus|selected|disabled|current|is-|has-|js-)/.test(name);
  }

  function segment(el) {
    var tag = el.tagName.toLowerCase();
    var classes = Array.prototype.filter.call(el.classList, stableClass).slice(0, 2).map(esc);
    var part = tag + (classes.length ? '.' + classes.join('.') : '');
    var parent = el.parentElement;
    if (parent) {
      var same = Array.prototype.filter.call(parent.children, function (child) { return child.tagName === el.tagName; });
      if (same.length > 1) part += ':nth-of-type(' + (same.indexOf(el) + 1) + ')';
    }
    return part;
  }

  // Ưu tiên: data-track → id → name → class ổn định → đường đi trong cây HTML.
  function buildSelector(el) {
    var track = el.getAttribute('data-track');
    if (track) return '[data-track="' + track.replace(/"/g, '\\"') + '"]';
    if (el.id && !/\d{4,}/.test(el.id) && count('#' + esc(el.id)) === 1) return '#' + esc(el.id);
    var tag = el.tagName.toLowerCase();
    var candidates = [];
    var name = el.getAttribute('name');
    var value = el.getAttribute('value');
    if (name) {
      candidates.push(tag + '[name="' + name.replace(/"/g, '\\"') + '"]' + (value ? '[value="' + value.replace(/"/g, '\\"') + '"]' : ''));
      candidates.push(tag + '[name="' + name.replace(/"/g, '\\"') + '"]');
    }
    var classes = Array.prototype.filter.call(el.classList, stableClass).slice(0, 3).map(esc);
    if (classes.length) {
      candidates.push(tag + '.' + classes.join('.'));
      candidates.push('.' + classes.join('.'));
    }
    for (var i = 0; i < candidates.length; i++) {
      try {
        if (el.matches(candidates[i]) && count(candidates[i]) <= 30) return candidates[i];
      } catch (error) { /* thử cách khác */ }
    }
    var parts = [];
    var node = el;
    for (var depth = 0; node && node.nodeType === 1 && node !== document.body && depth < 6; depth++) {
      parts.unshift(segment(node));
      var path = parts.join(' > ');
      if (count(path) === 1) return path;
      node = node.parentElement;
    }
    return parts.join(' > ');
  }

  function targetOf(node) {
    if (!node || !node.closest) return null;
    return node.closest('a,button,input[type="submit"],input[type="button"],[role="button"],label,[data-track]') || node;
  }

  function place(box, el, color) {
    var rect = el.getBoundingClientRect();
    box.style.left = rect.left + 'px';
    box.style.top = rect.top + 'px';
    box.style.width = rect.width + 'px';
    box.style.height = rect.height + 'px';
    box.style.borderColor = color;
    box.style.display = 'block';
  }

  function overlay(color) {
    var box = make('div', 'position:fixed;z-index:2147483646;pointer-events:none;border:2px solid ' + color + ';background:rgba(26,115,232,.12);border-radius:4px;display:none');
    document.body.appendChild(box);
    return box;
  }

  function clearMatches() {
    matchBoxes.forEach(function (box) { box.remove(); });
    matchBoxes = [];
  }

  function showMatches(selector) {
    clearMatches();
    var list;
    try {
      list = document.querySelectorAll(selector);
    } catch (error) {
      return;
    }
    Array.prototype.slice.call(list, 0, 60).forEach(function (el) {
      var box = overlay(GREEN);
      box.style.background = 'rgba(46,159,91,.15)';
      place(box, el, GREEN);
      matchBoxes.push(box);
    });
  }

  function setBar(message, selector, buttons) {
    bar.textContent = '';
    bar.appendChild(make('div', 'font-weight:600;margin-bottom:4px', message));
    if (selector) bar.appendChild(make('div', 'font:12px ui-monospace,Consolas,monospace;word-break:break-all;opacity:.9;margin-bottom:8px', selector));
    var row = make('div', 'display:flex;gap:8px;flex-wrap:wrap');
    buttons.forEach(function (item) {
      var button = make('button', 'border:0;border-radius:8px;padding:8px 14px;font:inherit;cursor:pointer;background:' + (item.primary ? '#fff' : 'rgba(255,255,255,.18)') + ';color:' + (item.primary ? '#111' : '#fff'), item.label);
      button.type = 'button';
      button.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        item.run();
      });
      row.appendChild(button);
    });
    if (buttons.length) bar.appendChild(row);
  }

  function intro() {
    locked = false;
    paused = false;
    chosen = null;
    clearMatches();
    setBar(text.intro, '', [
      { label: text.pause, primary: false, run: pause }
    ]);
  }

  // Tạm dừng: trang hoạt động bình thường để admin mở popup/menu, rồi "Tiếp tục chọn" để chọn nút nằm trong đó.
  function pause() {
    paused = true;
    locked = false;
    hoverBox.style.display = 'none';
    clearMatches();
    setBar(text.paused, '', [
      { label: text.resume, primary: true, run: intro }
    ]);
  }

  function pick(el) {
    var selector = buildSelector(el);
    var total = count(selector);
    chosen = { selector: selector, text: (el.innerText || el.value || '').replace(/\s+/g, ' ').trim().slice(0, 60) };
    locked = true;
    hoverBox.style.display = 'none';
    showMatches(selector);
    var note = total === 1 ? text.one : text.many.replace('{count}', total);
    setBar(note + (chosen.text ? ' ' + text.button.replace('{text}', function () { return chosen.text; }) : ''), selector, [
      { label: text.use, primary: true, run: function () { send(false); } },
      { label: text.more, primary: false, run: function () { send(true); } },
      { label: text.retry, primary: false, run: intro },
      { label: text.pause, primary: false, run: pause }
    ]);
  }

  function send(keepOpen) {
    if (!chosen) return;
    var ok = false;
    try {
      if (window.opener && !window.opener.closed) {
        window.opener.postMessage({ type: 'htk-pick', selector: chosen.selector, text: chosen.text }, window.location.origin);
        ok = true;
      }
    } catch (error) { /* tab admin đã đóng */ }
    clearMatches();
    if (ok && keepOpen === true) {
      intro();
      setBar(text.added, '', []);
    } else if (ok) {
      setBar(text.sent, chosen.selector, []);
      window.setTimeout(function () { try { window.close(); } catch (error) { /* trình duyệt chặn */ } }, 600);
    } else {
      setBar(text.missing, chosen.selector, []);
    }
  }

  function start() {
    bar = make('div', 'position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:2147483647;max-width:min(560px,calc(100% - 24px));background:#111;color:#fff;padding:12px 16px;border-radius:12px;font:14px/1.4 system-ui,sans-serif;box-shadow:0 6px 24px rgba(0,0,0,.35)');
    document.body.appendChild(bar);
    hoverBox = overlay(BLUE);
    intro();

    document.addEventListener('mousemove', function (event) {
      if (locked || paused) return;
      var el = event.target;
      if (isOwn(el)) {
        hoverBox.style.display = 'none';
        return;
      }
      el = targetOf(el);
      if (el) place(hoverBox, el, BLUE);
    }, true);

    document.addEventListener('click', function (event) {
      if (isOwn(event.target) || paused) return;
      event.preventDefault();
      event.stopPropagation();
      if (locked) return;
      var el = targetOf(event.target);
      if (el) pick(el);
    }, true);

    document.addEventListener('submit', function (event) {
      if (paused) return;
      event.preventDefault();
      event.stopPropagation();
    }, true);
  }

  if (document.body) start();
  else document.addEventListener('DOMContentLoaded', start);
})();
