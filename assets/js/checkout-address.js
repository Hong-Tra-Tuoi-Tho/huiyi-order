/* Checkout: autocomplete Tỉnh/Thành phố + Phường/Xã (assets/data/vietnam-provinces.json).
 * Khách bắt buộc chọn từ danh sách; địa chỉ đầy đủ ghép vào input ẩn name="address". */
(function () {
  var root = document.querySelector('[data-address-cascade]');
  if (!root) return;

  var form = root.closest('form');
  var provInput = root.querySelector('[data-province-input]');
  var provList = root.querySelector('[data-province-list]');
  var provName = root.querySelector('[data-province-name]');
  var provCode = root.querySelector('[data-province-code]');
  var wardInput = root.querySelector('[data-ward-input]');
  var wardList = root.querySelector('[data-ward-list]');
  var wardName = root.querySelector('[data-ward-name]');
  var wardCode = root.querySelector('[data-ward-code]');
  var street = root.querySelector('[data-street-input]');
  var full = root.querySelector('[data-address-full]');

  var provinces = [];
  var currentProv = null;

  function norm(s) {
    return String(s || '')
      .toLowerCase()
      .replace(/đ/g, 'd')
      .normalize('NFD')
      .replace(/[̀-ͯ]/g, '')
      .replace(/[^a-z0-9 ]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  // Bỏ tiền tố "Thành phố / Tỉnh / Phường / Xã / Thị trấn" để gõ "ba dinh" vẫn khớp.
  function bare(s) {
    return norm(s).replace(/^(thanh pho|tinh|phuong|xa|dac khu|thi tran)\s+/, '');
  }

  function matches(item, q) {
    var nq = norm(q);
    var bq = bare(q);
    if (!nq) return true;
    var names = [item.name].concat(item.old_names || []);
    for (var i = 0; i < names.length; i++) {
      var n = norm(names[i]);
      if (n.indexOf(nq) !== -1 || bare(names[i]).indexOf(bq) !== -1) return true;
    }
    return false;
  }

  function composeAddress() {
    var parts = [];
    var s = street.value.trim();
    var w = wardName.value;
    var p = provName.value;
    var ns = norm(s);
    if (s) parts.push(s);
    if (w && ns.indexOf(norm(w)) === -1) parts.push(w);
    if (p && ns.indexOf(norm(p)) === -1) parts.push(p);
    full.value = parts.join(', ').slice(0, 255);
  }

  function closeList(list) {
    list.hidden = true;
    list.innerHTML = '';
  }

  function render(list, items, onPick) {
    list.innerHTML = '';
    if (!items.length) {
      var empty = document.createElement('li');
      empty.className = 'addr-empty';
      empty.textContent = list.getAttribute('data-empty') || 'Không tìm thấy';
      list.appendChild(empty);
    }
    items.slice(0, 60).forEach(function (item) {
      var li = document.createElement('li');
      li.setAttribute('role', 'option');
      li.textContent = item.name;
      // mousedown để chạy trước blur của input
      li.addEventListener('mousedown', function (e) {
        e.preventDefault();
        onPick(item);
      });
      list.appendChild(li);
    });
    list.hidden = false;
  }

  function pickProvince(p) {
    var changed = !currentProv || currentProv.code !== p.code;
    currentProv = p;
    provInput.value = p.name;
    provName.value = p.name;
    provCode.value = p.code;
    provInput.setCustomValidity('');
    closeList(provList);
    wardInput.disabled = false;
    if (changed) clearWard();
    composeAddress();
    wardInput.focus();
  }

  function clearWard() {
    wardInput.value = '';
    wardName.value = '';
    wardCode.value = '';
  }

  function pickWard(w) {
    wardInput.value = w.name;
    wardName.value = w.name;
    wardCode.value = w.code;
    wardInput.setCustomValidity('');
    closeList(wardList);
    composeAddress();
    street.focus();
  }

  // Ô đã chọn xong thì chữ trong ô là tên đã chọn: không dùng nó để lọc, mở lại phải thấy đủ danh sách.
  function showProvinces() {
    var query = provCode.value ? '' : provInput.value;
    render(provList, provinces.filter(function (p) { return matches(p, query); }), pickProvince);
  }

  function showWards() {
    if (!currentProv) return;
    var query = wardCode.value ? '' : wardInput.value;
    render(wardList, currentProv.wards.filter(function (w) { return matches(w, query); }), pickWard);
  }

  provInput.addEventListener('focus', showProvinces);
  provInput.addEventListener('input', function () {
    // Gõ lại = bỏ lựa chọn cũ, buộc chọn lại từ danh sách.
    currentProv = null;
    provName.value = '';
    provCode.value = '';
    wardInput.disabled = true;
    clearWard();
    composeAddress();
    showProvinces();
  });
  provInput.addEventListener('blur', function () { setTimeout(function () { closeList(provList); }, 100); });

  wardInput.addEventListener('focus', showWards);
  wardInput.addEventListener('input', function () {
    wardName.value = '';
    wardCode.value = '';
    composeAddress();
    showWards();
  });
  wardInput.addEventListener('blur', function () { setTimeout(function () { closeList(wardList); }, 100); });

  [[provInput, provList], [wardInput, wardList]].forEach(function (pair) {
    pair[0].addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeList(pair[1]);
      if (e.key === 'Enter' && !pair[1].hidden) {
        var first = pair[1].querySelector('li[role="option"]');
        if (first) {
          e.preventDefault();
          first.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
        }
      }
    });
  });

  [[provInput, showProvinces], [wardInput, showWards]].forEach(function (pair) {
    // Bôi đen sẵn tên đang chọn để gõ là thay luôn; bấm lại vào ô đang focus cũng mở danh sách.
    pair[0].addEventListener('focus', function () {
      setTimeout(function () { pair[0].select(); }, 0);
    });
    pair[0].addEventListener('click', pair[1]);
  });

  street.addEventListener('input', composeAddress);

  form.addEventListener('submit', function (e) {
    if (root.getAttribute('data-fallback')) return;
    composeAddress();
    var msgProv = root.getAttribute('data-msg-province') || 'Vui lòng chọn Tỉnh/Thành phố từ danh sách';
    var msgWard = root.getAttribute('data-msg-ward') || 'Vui lòng chọn Phường/Xã từ danh sách';
    provInput.setCustomValidity(provCode.value ? '' : msgProv);
    wardInput.setCustomValidity(wardCode.value ? '' : msgWard);
    if (!provCode.value || !wardCode.value) {
      e.preventDefault();
      e.stopImmediatePropagation();
      (provCode.value ? wardInput : provInput).reportValidity();
    }
  }, true);

  var url = root.getAttribute('data-json-url');
  fetch(url, { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      provinces = data;
      // Khôi phục lựa chọn sau khi submit lỗi.
      var pc = provCode.value;
      var wc = wardCode.value;
      if (pc) {
        var p = provinces.filter(function (x) { return x.code === pc; })[0];
        if (p) {
          currentProv = p;
          provInput.value = p.name;
          provName.value = p.name;
          wardInput.disabled = false;
          var w = p.wards.filter(function (x) { return x.code === wc; })[0];
          if (w) {
            wardInput.value = w.name;
            wardName.value = w.name;
          } else {
            clearWard();
          }
        }
      }
      composeAddress();
    })
    .catch(function () {
      // Không tải được dữ liệu: cho nhập tay để không chặn đặt hàng.
      provInput.disabled = true;
      wardInput.disabled = true;
      provInput.required = false;
      wardInput.required = false;
      street.name = 'address';
      full.disabled = true;
      root.setAttribute('data-fallback', '1');
    });
})();
