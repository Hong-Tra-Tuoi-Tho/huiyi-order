// Gọi lại được cho vòng quay mới dựng (trang giỏ thay nội dung khi đổi số lượng); phần tử đã khởi tạo thì bỏ qua.
window.initWheel = function (root) {
    if (!root || root.dataset.ready) {
        return;
    }
    root.dataset.ready = '1';

    const data = JSON.parse(root.querySelector('[data-wheel-data]').textContent);
    const text = data.text;
    const ring = root.querySelector('[data-wheel-ring]');
    const spinButton = root.querySelector('[data-wheel-spin]');
    const notice = root.querySelector('[data-wheel-notice]');
    const popup = root.querySelector('[data-wheel-popup]');
    let balance = data.balance;
    let spinning = false;

    function element(tag, className, content) {
        const node = document.createElement(tag);
        node.className = className;
        if (content) {
            node.textContent = content;
        }
        return node;
    }

    // Các ô xếp thành vòng tròn quanh nút QUAY.
    const size = data.segments.length > 1
        ? Math.min(23, 38 * 2 * Math.sin(Math.PI / data.segments.length) * 0.92)
        : 23;
    const tiles = data.segments.map(function (segment, index) {
        const angle = 2 * Math.PI * index / data.segments.length - Math.PI / 2;
        const tile = element('div', 'wheel-tile');
        tile.style.width = size + '%';
        tile.style.left = (50 + 38 * Math.cos(angle)) + '%';
        tile.style.top = (50 + 38 * Math.sin(angle)) + '%';
        tile.title = segment.name;
        // Có ảnh thì ảnh phủ kín ô, không có ảnh mới hiện biểu tượng kèm tên.
        if (segment.image) {
            const image = element('img', '');
            image.src = segment.image;
            image.alt = segment.name;
            tile.appendChild(image);
        } else {
            tile.appendChild(element('b', '', segment.lucky ? '🍀' : '🎁'));
            tile.appendChild(element('span', '', segment.name));
        }
        ring.appendChild(tile);
        return tile;
    });

    function refresh() {
        root.querySelector('[data-wheel-balance]').textContent = String(balance);
        spinButton.disabled = spinning || balance < 1 || tiles.length < 1;
    }

    function light(index) {
        tiles.forEach(function (tile, position) {
            tile.classList.toggle('is-lit', position === index);
        });
    }

    // Chạy 3 vòng rồi chậm dần, dừng đúng ô server đã chọn.
    function animate(target) {
        return new Promise(function (resolve) {
            const steps = tiles.length * 3 + target;
            let step = 0;
            (function move() {
                light(step % tiles.length);
                if (step === steps) {
                    resolve();
                    return;
                }
                step++;
                const slow = Math.max(0, step - (steps - 8));
                setTimeout(move, 70 + slow * 35);
            })();
        });
    }

    function prizeArt(segment) {
        if (segment.image) {
            const image = element('img', '');
            image.src = segment.image;
            image.alt = '';
            return image;
        }
        return element('b', '', segment.lucky ? '🍀' : '🎁');
    }

    // Đưa kết quả vừa quay xuống danh sách bên dưới vòng quay.
    function keepPrize(segment) {
        const box = root.querySelector('[data-wheel-won]');
        const list = box.querySelector('ul');
        const item = element('li', '');
        const art = prizeArt(segment);
        // Danh sách chỉ hiện biểu tượng: tên quà để ở chú thích và cho trình đọc màn hình.
        item.title = segment.name;
        if (segment.image) {
            art.alt = segment.name;
        } else {
            art.setAttribute('role', 'img');
            art.setAttribute('aria-label', segment.name);
        }
        item.appendChild(art);
        list.prepend(item);
        box.hidden = false;
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    // Hiện ảnh ô trúng 3 giây (chạm để đóng sớm), đóng xong mới lưu quà xuống danh sách.
    function showResult(segment) {
        const art = popup.querySelector('[data-wheel-popup-art]');
        art.textContent = '';
        art.appendChild(prizeArt(segment));
        popup.querySelector('[data-wheel-popup-title]').textContent = segment.lucky
            ? text.miss
            : text.win.replace('{name}', segment.name);
        popup.hidden = false;
        notice.textContent = '';

        function close() {
            clearTimeout(timer);
            popup.removeEventListener('click', close);
            popup.hidden = true;
            notice.textContent = '';
            keepPrize(segment);
        }
        const timer = setTimeout(close, 3000);
        popup.addEventListener('click', close);
    }

    // Một dòng trong popup: ảnh quà, bên cạnh là tên khuyến mãi (lấy từ chú thích của icon).
    function prizeRow(item) {
        const row = element('li', '');
        const icon = element('span', 'wheel-all-icon');
        const art = item.firstElementChild.cloneNode(true);
        // Tên đã hiện bằng chữ nên ảnh không cần đọc lại.
        art.setAttribute('aria-hidden', 'true');
        icon.appendChild(art);
        row.appendChild(icon);
        row.appendChild(element('strong', '', item.title));
        return row;
    }

    // Nút + : đưa toàn bộ quà sang popup rồi mở.
    const all = root.querySelector('[data-wheel-all]');
    root.querySelector('[data-wheel-more]').addEventListener('click', function () {
        const rows = Array.from(root.querySelectorAll('[data-wheel-won] li'), prizeRow);
        all.querySelector('ul').replaceChildren(...rows);
        all.hidden = false;
    });
    all.addEventListener('click', function (event) {
        if (event.target === all || event.target.closest('.wheel-all-close')) {
            all.hidden = true;
        }
    });

    spinButton.addEventListener('click', function () {
        if (spinning || balance < 1) {
            return;
        }
        spinning = true;
        notice.textContent = text.spinning;
        refresh();

        fetch(data.api, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf: data.csrf, group: data.group })
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (reply) {
                const target = reply.ok
                    ? data.segments.findIndex(function (segment) { return segment.id === reply.segment_id; })
                    : -1;
                if (target < 0) {
                    throw new Error(reply.error || 'unavailable');
                }
                root.dataset.played = '1';
                return animate(target).then(function () {
                    spinning = false;
                    balance = reply.balance;
                    // Số lượt còn lại dùng cho câu hỏi "còn lượt chưa chơi" khi gửi đơn.
                    const form = document.querySelector('[data-checkout-form]');
                    if (form) {
                        form.dataset.gameRemaining = String(balance);
                    }
                    refresh();
                    showResult(data.segments[target]);
                });
            })
            .catch(function () {
                // Đã quay hết ở tab khác, cấu hình vừa đổi hoặc mất mạng: đóng popup thì trang tải lại đúng số lượt.
                root.dataset.played = '1';
                notice.textContent = text.error;
            });
    });

    light(0);
    refresh();
};
window.initWheel(document.querySelector('[data-wheel]'));
