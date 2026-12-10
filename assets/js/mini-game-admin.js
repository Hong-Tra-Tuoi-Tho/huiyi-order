(function () {
    'use strict';
    const root = document.querySelector('[data-hms]');
    const bootElement = document.getElementById('hms-boot');
    if (!root || !bootElement) return;

    const boot = JSON.parse(bootElement.textContent);
    const $ = function (name) { return root.querySelector('[data-hms-' + name + ']'); };
    const HISTORY_KEY = 'mini_game_test_history';
    const HISTORY_LIMIT = 50;
    let state = boot.state;
    // Tỉ lệ đang gõ dở (chưa lưu). Tab Kiểm tra dùng luôn giá trị này.
    const drafts = {};
    let order = null;
    let spinning = false;
    let toastTimer = null;
    let queue = Promise.resolve();

    // Tên ô theo ngôn ngữ đang chọn, thiếu thì lấy tiếng Việt.
    function nameOf(segment) {
        return segment['name_' + boot.lang] || segment.name_vi;
    }

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function imageUrl(path) {
        return /^https?:\/\//i.test(path) ? path : boot.base + path;
    }

    function backgroundCss(value) {
        if (/^(linear-gradient|radial-gradient)\(/i.test(value) || /^#[0-9a-f]{3,8}$/i.test(value)) return value;
        return 'url("' + encodeURI(imageUrl(value)) + '") center / cover';
    }

    function savedSegment(id) {
        return state.segments.find(function (segment) { return segment.id === id; });
    }

    function segments() {
        return state.segments.map(function (segment) {
            if (drafts[segment.id] === undefined) return segment;
            return Object.assign({}, segment, { percent: Number(drafts[segment.id]) || 0 });
        });
    }

    function activeSegments() {
        return segments().filter(function (segment) { return segment.active; });
    }

    function totalPercent(list) {
        return list.reduce(function (sum, segment) { return sum + segment.percent; }, 0);
    }

    function configIssue() {
        const active = activeSegments();
        if (active.length < 2) return tr('Cần ít nhất 2 ô đang bật');
        if (active.some(function (segment) { return !segment.lucky && !segment.voucher_id; })) return tr('Mỗi ô có quà phải gắn voucher');
        if (totalPercent(active) !== 100) return tr('Tổng tỉ lệ các ô đang bật phải đúng 100%');
        return '';
    }

    function toast(message, isError) {
        const box = $('toast');
        box.textContent = message;
        box.classList.toggle('is-error', !!isError);
        box.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { box.hidden = true; }, 4000);
    }

    // Các lần lưu chạy lần lượt để phản hồi cũ không đè dữ liệu mới.
    function send(data) {
        data.set('csrf', boot.csrf);
        const run = queue.then(function () {
            return fetch(boot.url, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function (response) { return response.json(); })
                .catch(function () { return { ok: false, message: tr('Có lỗi xảy ra, vui lòng tải lại trang.') }; })
                .then(function (result) {
                    if (result.ok) state = result.state;
                    return result;
                });
        });
        queue = run;
        return run;
    }

    function post(action, fields) {
        const data = new FormData();
        data.set('action', action);
        Object.keys(fields).forEach(function (key) { data.set(key, fields[key]); });
        return send(data).then(function (result) {
            toast(result.message, !result.ok);
            return result;
        });
    }

    /* ---------- Cài đặt chung (tự lưu) ---------- */
    let drinksTimer = null;
    // Giá trị đang chờ lưu, để hai thay đổi liên tiếp không đè nhau.
    let wanted = null;
    let settingsRequest = 0;

    function saveSettings(change) {
        wanted = Object.assign({}, wanted || state.settings, change);
        const mine = ++settingsRequest;
        const fields = {
            enabled: wanted.enabled ? '1' : '0',
            drinks_per_chance: String(wanted.drinks_per_chance)
        };
        // Chỉ gửi nền khi chính lần này đổi nền, để không đè ảnh vừa tải lên.
        if (change.background !== undefined) fields.background = change.background;
        post('save_settings', fields).then(function (result) {
            if (mine !== settingsRequest) return;
            wanted = null;
            // Server từ chối thì trả màn hình về giá trị đã lưu.
            if (!result.ok) {
                $('drinks').value = state.settings.drinks_per_chance;
            }
            renderSettings();
            renderSegments();
        });
    }

    function renderSettings() {
        const settings = state.settings;
        $('enabled').checked = settings.enabled;
        $('status').textContent = settings.enabled ? tr('Đang bật') : tr('Đang tắt');
        if (document.activeElement !== $('drinks')) $('drinks').value = settings.drinks_per_chance;
        $('drinks-hint').textContent = tr('Mỗi %s ly trong đơn được 1 lượt chơi.', settings.drinks_per_chance);

        const isPreset = boot.presets.indexOf(settings.background) !== -1;
        const swatches = $('swatches');
        swatches.textContent = '';
        boot.presets.forEach(function (preset, index) {
            const button = element('button', 'hms-swatch' + (preset === settings.background ? ' is-selected' : ''));
            button.type = 'button';
            button.style.background = preset;
            button.setAttribute('aria-label', tr('Nền %s', index + 1));
            button.addEventListener('click', function () { saveSettings({ background: preset }); });
            swatches.appendChild(button);
        });
        const custom = element('button', 'hms-swatch' + (isPreset ? '' : ' is-selected'), '+');
        custom.type = 'button';
        custom.setAttribute('aria-label', tr('Tải ảnh nền từ máy'));
        custom.title = tr('Tải ảnh nền từ máy');
        // Đang dùng ảnh riêng thì ô này hiện chính ảnh đó.
        if (!isPreset) {
            custom.textContent = '';
            custom.style.background = backgroundCss(settings.background);
        }
        custom.addEventListener('click', function () { $('bg-file').click(); });
        swatches.appendChild(custom);
        $('board').style.background = backgroundCss(settings.background);
    }

    $('enabled').addEventListener('change', function () {
        const turnOn = $('enabled').checked;
        if (turnOn && state.settings.flip_enabled
            && !window.confirm(tr('Bật vòng quay sẽ tắt game lật thẻ. Tiếp tục?'))) {
            $('enabled').checked = false;
            return;
        }
        saveSettings({ enabled: turnOn });
    });
    $('drinks').addEventListener('input', function () {
        clearTimeout(drinksTimer);
        const value = $('drinks').value;
        if (value === '') return;
        drinksTimer = setTimeout(function () { saveSettings({ drinks_per_chance: value }); }, 700);
    });
    $('bg-file').addEventListener('change', function () {
        const file = $('bg-file').files[0];
        if (!file) return;
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1 || file.size > 2 * 1024 * 1024) {
            $('bg-file').value = '';
            toast(tr('Ảnh nền phải là jpg, png, webp và không quá 2MB.'), true);
            return;
        }
        post('upload_background', { background_image: file }).then(function () {
            // Xóa lựa chọn để chọn lại đúng file đó vẫn chạy.
            $('bg-file').value = '';
            renderSettings();
        });
    });

    /* ---------- Bảng các ô ---------- */
    function visual(segment) {
        if (segment.image) {
            const image = element('img', 'hms-thumb');
            image.src = imageUrl(segment.image);
            image.alt = '';
            return image;
        }
        return element('span', 'hms-thumb', segment.lucky ? '🍀' : '🎁');
    }

    function voucherCode(segment) {
        if (segment.lucky || !segment.voucher_id) return '—';
        const found = state.vouchers.find(function (voucher) { return voucher.id === segment.voucher_id; });
        return found ? found.code : '#' + segment.voucher_id;
    }

    function renderTotal() {
        const active = activeSegments();
        const total = totalPercent(active);
        const issue = configIssue();
        $('total-text').textContent = tr('Tổng tỉ lệ: %s% / 100%', total);
        $('bar').style.width = Math.min(total, 100) + '%';
        $('chip').textContent = issue || tr('Hợp lệ · %s ô đang bật', active.length);
        $('total').classList.toggle('is-invalid', !!issue);
    }

    function commitPercent(id, input) {
        const draft = drafts[id];
        const saved = savedSegment(id);
        if (draft === undefined || !saved) return;
        const value = Number(draft);
        if (draft === '' || !Number.isInteger(value) || value < 0 || value > 100) {
            delete drafts[id];
            input.value = saved.percent;
            toast(tr('Tỉ lệ phải là số nguyên từ 0 đến 100.'), true);
            renderTotal();
            return;
        }
        if (value === saved.percent) {
            delete drafts[id];
            return;
        }
        // Giữ bản nháp tới khi server trả lời để thanh tổng không nhảy về số cũ.
        post('set_percent', { id: id, percent: String(value) }).then(function (result) {
            if (drafts[id] === draft) delete drafts[id];
            if (!result.ok) input.value = savedSegment(id).percent;
            renderTotal();
        });
    }

    function renderSegments() {
        const locked = state.settings.enabled;
        const body = $('rows');
        body.textContent = '';
        $('add').disabled = locked;
        $('locked').hidden = !locked;
        if (!state.segments.length) {
            const cell = body.insertRow().insertCell();
            cell.colSpan = 5;
            cell.textContent = tr('Chưa có ô nào, bấm "Thêm ô" để bắt đầu');
        }
        state.segments.forEach(function (segment) {
            const id = segment.id;
            const row = body.insertRow();
            row.classList.toggle('is-inactive', !segment.active);
            row.insertCell().appendChild(visual(segment));

            const name = row.insertCell();
            name.appendChild(element('strong', '', nameOf(segment)));
            if (segment.lucky) name.appendChild(element('small', '', tr('Không có quà')));

            const percentCell = row.insertCell();
            const input = element('input', 'hms-percent');
            input.type = 'number';
            input.min = '0';
            input.max = '100';
            input.step = '1';
            input.value = segment.percent;
            input.disabled = locked;
            input.setAttribute('aria-label', tr('Tỉ lệ trúng của %s', nameOf(segment)));
            input.addEventListener('input', function () {
                drafts[id] = input.value;
                renderTotal();
            });
            input.addEventListener('blur', function () { commitPercent(id, input); });
            input.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') input.blur();
            });
            percentCell.appendChild(input);
            percentCell.appendChild(element('span', '', ' %'));

            row.insertCell().textContent = voucherCode(segment);

            const actions = row.insertCell();
            actions.className = 'hms-actions';
            const edit = element('button', 'btn hrp-btn-secondary', tr('Sửa'));
            edit.type = 'button';
            edit.disabled = locked;
            edit.addEventListener('click', function () { openDialog(savedSegment(id)); });
            const toggle = element('input', 'hms-switch');
            toggle.type = 'checkbox';
            toggle.checked = segment.active;
            toggle.disabled = locked;
            toggle.setAttribute('aria-label', tr('Bật ô %s', nameOf(segment)));
            toggle.addEventListener('change', function () {
                toggle.disabled = true;
                post('set_active', { id: id, active: toggle.checked ? '1' : '0' }).then(renderSegments);
            });
            actions.appendChild(edit);
            actions.appendChild(toggle);
        });
        renderTotal();
    }

    /* ---------- Hộp thoại thêm / sửa ô ---------- */
    const dialog = $('dialog');
    const form = $('form');
    let removeImage = false;

    function showPreview(source) {
        const preview = $('image-preview');
        preview.hidden = !source;
        if (source) preview.src = source;
        $('image-remove').hidden = !source;
    }

    function applyLucky() {
        const lucky = $('lucky').checked;
        $('voucher-field').hidden = lucky;
        form.elements.voucher_id.required = !lucky;
    }

    function openDialog(segment) {
        form.reset();
        $('form-error').hidden = true;
        $('dialog-title').textContent = segment ? tr('Sửa ô') : tr('Thêm ô mới');
        form.elements.id.value = segment ? segment.id : '0';
        ['name_vi', 'name_en', 'name_zh'].forEach(function (key) {
            form.elements[key].value = segment ? segment[key] : '';
        });
        form.elements.percent.value = segment ? segment.percent : 0;
        $('lucky').checked = !!(segment && segment.lucky);
        const select = form.elements.voucher_id;
        select.textContent = '';
        select.add(new Option(state.vouchers.length ? tr('Chọn voucher') : tr('Chưa có voucher mẫu để chọn'), ''));
        state.vouchers.forEach(function (voucher) { select.add(new Option(voucher.label, String(voucher.id))); });
        const known = segment && state.vouchers.some(function (voucher) { return voucher.id === segment.voucher_id; });
        select.value = known ? String(segment.voucher_id) : '';
        removeImage = false;
        showPreview(segment && segment.image ? imageUrl(segment.image) : '');
        applyLucky();
        dialog.showModal();
    }

    $('add').addEventListener('click', function () { openDialog(null); });
    $('cancel').addEventListener('click', function () { dialog.close(); });
    $('lucky').addEventListener('change', applyLucky);
    form.elements.image.addEventListener('change', function () {
        const file = form.elements.image.files[0];
        const error = $('form-error');
        error.hidden = true;
        if (!file) return;
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1 || file.size > 100 * 1024) {
            form.elements.image.value = '';
            error.textContent = tr('Ảnh phải là jpg, png, webp và không quá 100KB.');
            error.hidden = false;
            return;
        }
        removeImage = false;
        showPreview(URL.createObjectURL(file));
    });
    $('image-remove').addEventListener('click', function () {
        form.elements.image.value = '';
        removeImage = true;
        showPreview('');
    });
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        const data = new FormData(form);
        data.set('action', 'save_segment');
        data.set('is_lucky_miss', $('lucky').checked ? '1' : '0');
        data.set('remove_image', removeImage ? '1' : '0');
        $('save').disabled = true;
        send(data).then(function (result) {
            $('save').disabled = false;
            if (!result.ok) {
                $('form-error').textContent = result.message;
                $('form-error').hidden = false;
                return;
            }
            dialog.close();
            toast(result.message);
            renderSegments();
        });
    });

    /* ---------- Tab Kiểm tra (chỉ chạy trên trình duyệt) ---------- */
    function pickable() {
        return activeSegments().filter(function (segment) { return segment.percent > 0; });
    }

    function randomInt(maximum) {
        return crypto.getRandomValues(new Uint32Array(1))[0] % maximum;
    }

    // Cùng cách chọn với server: số ngẫu nhiên 1..tổng %, trừ dần từng ô.
    function pick(list) {
        let roll = randomInt(totalPercent(list)) + 1;
        for (let i = 0; i < list.length; i++) {
            roll -= list[i].percent;
            if (roll <= 0) return list[i];
        }
        return null;
    }

    // Vị trí thẻ trên vòng được xáo, chỉ đổi cách hiển thị chứ không đổi tỉ lệ.
    function ringSegments() {
        const list = pickable();
        const ids = list.map(function (segment) { return segment.id; });
        if (!order || order.length !== ids.length || ids.some(function (id) { return order.indexOf(id) === -1; })) {
            order = ids.slice();
            for (let i = order.length - 1; i > 0; i--) {
                const j = randomInt(i + 1);
                const swap = order[i];
                order[i] = order[j];
                order[j] = swap;
            }
        }
        return order.map(function (id) { return list.find(function (segment) { return segment.id === id; }); });
    }

    function renderRing() {
        if (spinning) return;
        const ring = $('ring');
        ring.querySelectorAll('.hms-tile').forEach(function (tile) { tile.remove(); });
        const list = ringSegments();
        const size = list.length > 1 ? Math.min(22, 36 * 2 * Math.sin(Math.PI / list.length) * 0.9) : 22;
        list.forEach(function (segment, index) {
            const angle = 2 * Math.PI * index / list.length - Math.PI / 2;
            const tile = element('div', 'hms-tile');
            tile.style.width = size + '%';
            tile.style.left = (50 + 36 * Math.cos(angle)) + '%';
            tile.style.top = (50 + 36 * Math.sin(angle)) + '%';
            tile.appendChild(visual(segment));
            tile.appendChild(element('span', '', nameOf(segment)));
            ring.appendChild(tile);
        });
        $('spin').disabled = list.length < 2;
        $('simulate').disabled = list.length === 0;
        $('notice').textContent = list.length < 2 ? tr('Cần ít nhất 2 ô đang bật') : tr('Bấm "QUAY" để thử vận may!');
        const issue = configIssue();
        $('test-alert').textContent = (issue ? issue + '. ' : '') + tr('Quay thử dùng đúng cấu hình đang nhập (kể cả chưa lưu).');
    }

    function readHistory() {
        try {
            const history = JSON.parse(localStorage.getItem(HISTORY_KEY));
            return Array.isArray(history) ? history : [];
        } catch (error) {
            return [];
        }
    }

    function writeHistory(history) {
        try {
            localStorage.setItem(HISTORY_KEY, JSON.stringify(history.slice(0, HISTORY_LIMIT)));
        } catch (error) {
            // Trình duyệt chặn lưu thì bỏ qua, không ảnh hưởng quay thử.
        }
    }

    function renderHistory() {
        const box = $('history');
        box.textContent = '';
        const history = readHistory();
        if (!history.length) box.appendChild(element('li', '', tr('Chưa có lần quay thử nào')));
        history.forEach(function (item) {
            box.appendChild(element('li', '', new Date(item.at).toLocaleTimeString('vi-VN') + ' · ' + item.name));
        });
    }

    $('spin').addEventListener('click', function () {
        const list = ringSegments();
        if (spinning || list.length < 2) return;
        spinning = true;
        $('spin').disabled = true;
        $('shuffle').disabled = true;
        $('notice').textContent = tr('Đang quay...');
        const won = pick(list);
        const tiles = $('ring').querySelectorAll('.hms-tile');
        // Chạy 3 vòng rồi chậm dần, dừng đúng ô đã chọn.
        const steps = list.length * 3 + list.indexOf(won);
        let step = 0;
        (function move() {
            tiles.forEach(function (tile, index) { tile.classList.toggle('is-lit', index === step % list.length); });
            if (step === steps) {
                spinning = false;
                $('spin').disabled = false;
                $('shuffle').disabled = false;
                const code = 'TEST-' + crypto.getRandomValues(new Uint32Array(1))[0].toString(36).toUpperCase().slice(0, 6);
                $('notice').textContent = won.lucky
                    ? tr('Rất tiếc, lần này chưa trúng quà.')
                    : tr('Chúc mừng! %s', nameOf(won) + ' · ' + code);
                writeHistory([{ at: Date.now(), name: nameOf(won) }].concat(readHistory()));
                renderHistory();
                return;
            }
            const progress = step / steps;
            step++;
            setTimeout(move, 70 + 380 * Math.pow(progress, 3));
        }());
    });
    $('shuffle').addEventListener('click', function () {
        order = null;
        renderRing();
    });
    $('clear').addEventListener('click', function () {
        writeHistory([]);
        renderHistory();
    });
    $('simulate').addEventListener('click', function () {
        const list = pickable();
        if (!list.length) return;
        const total = totalPercent(list);
        const hits = {};
        for (let i = 0; i < 1000; i++) {
            const won = pick(list);
            hits[won.id] = (hits[won.id] || 0) + 1;
        }
        const body = $('sim-rows');
        body.textContent = '';
        list.forEach(function (segment) {
            const expected = segment.percent / total * 100;
            const actual = (hits[segment.id] || 0) / 10;
            const row = body.insertRow();
            [nameOf(segment), expected.toFixed(1) + '%', actual.toFixed(1) + '%', (actual - expected).toFixed(1) + '%'].forEach(function (text) {
                row.insertCell().textContent = text;
            });
        });
        $('sim').hidden = false;
    });

    root.querySelectorAll('[data-hms-tab]').forEach(function (button) {
        button.addEventListener('click', function () {
            const name = button.dataset.hmsTab;
            root.querySelectorAll('[data-hms-tab]').forEach(function (other) {
                other.setAttribute('aria-selected', other === button ? 'true' : 'false');
            });
            root.querySelectorAll('[data-hms-panel]').forEach(function (panel) {
                panel.hidden = panel.dataset.hmsPanel !== name;
            });
            if (name === 'test') {
                renderRing();
                renderHistory();
            }
        });
    });

    renderSettings();
    renderSegments();
}());
