# Mini-game quay thẻ ở trang thanh toán (theo hệ mới)

## 1. Nguyên tắc

- **Server chọn ô trúng**, client chỉ chạy hiệu ứng rồi dừng đúng ô đó.
- **Server giữ kết quả theo phiên** cho đến khi đặt đơn. Tải lại trang hay đóng popup không được quay lại.
- Số lượt = `floor(số ly / drinks_per_chance)`. Chỉ đếm ly nước, không đếm topping bán lẻ và ly quà tặng.
- Đổi giỏ **không gọi API cập nhật phiên**: client tự tính lại số lượt, server đếm lại khi đặt đơn.

## 2. Dữ liệu

| Bảng                     | Vai trò                                                                                                                             |
| ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------- |
| `game_settings`          | `mini_game_enabled` ('1'/'0'), `mini_game_drinks_per_chance` (mặc định 2), `mini_game_background`                                   |
| `game_wheel_segments`    | Ô quà: nhãn vi/en/zh, ảnh, `percent`, `is_lucky_miss`, `voucher_id` (voucher mẫu), `active`                                         |
| `game_wallets`           | Ví lượt chơi. Phải có dòng trước khi ghi `game_plays` (khoá ngoại)                                                                  |
| `game_plays`             | Mỗi lượt quay: `wallet_token`, `segment_id`, `voucher_id`, `completed_at`                                                           |
| `checkout_game_sessions` | Phiên: `wallet_token`, `group_public_id`, `play_ids` (JSON), `drink_qty`, `granted_chances`, `played_chances`, `status`, `order_id` |

## 3. Nhận diện khách và phiên

- **Khách vãng lai:** mã ví 32 ký tự hex. Server sinh, client lưu `localStorage['game_wallet_token']` và gửi qua header `X-Wallet-Token`.
- **Khách đăng nhập:** chủ phiên là `member-{id}`.
- **Một phiên đang mở** = (chủ phiên, `group_public_id`, `status = 'web_open'`). Đơn lẻ thì `group_public_id = NULL`.
- Phiên chỉ được tạo ở **lượt quay đầu tiên**, không tạo khi mới vào trang.
- **Quay xong mới đăng nhập:** chuyển phiên của ví sang `member-{id}`, không cho quay thêm.
- Phiên không tự hết hạn, chỉ đóng khi đặt đơn (`completed`).

> ⚠️ **Không dùng `status = 'open'`.** Hàm `hcgs_sweep` của hệ cũ cho hết hạn mọi phiên `open` quá 15 phút theo giờ +07, trong khi hệ mới lưu giờ UTC. Nếu hai hệ chung DB, cần thống nhất thêm: cùng `member-{id}` sẽ thấy chung phiên `web_open`.

## 4. API

Response dạng `{ success, message, data }`.

| API                                                           | Dùng khi            | `data`                                                                                     |
| ------------------------------------------------------------- | ------------------- | ------------------------------------------------------------------------------------------ |
| `GET /api/v1/promotions/settings`                             | Vào checkout        | `{ buy_x_get_y, mini_game: { enabled, drinks_per_chance } }`                               |
| `GET /api/v1/mini-game`                                       | Mở popup            | `{ enabled, drinks_per_chance, background, segments[] }`                                   |
| `GET /api/v1/mini-game/session?public_id=`                    | Mở popup            | `{ wallet_token, results[] }`                                                              |
| `POST /api/v1/mini-game/spin` body `{ drink_qty, public_id }` | Bấm QUAY            | như trên, lượt mới nằm **cuối** `results`                                                  |
| `POST /api/v1/orders/voucher-preview`                         | Đóng popup, giỏ đổi | `discount_amount`, `total_amount`, `game_discount_amount`, `game_prizes[]`, `game_gifts[]` |

`segments[]`: `id, label_vi, label_en, label_zh, icon_image, percent, is_lucky_miss` (không trả `voucher_id`).

Mã lỗi: `MINI_GAME_IS_DISABLED` (422), `SPIN_CHANCE_IS_USED_UP` (409), `DRINK_QUANTITY_IS_INVALID`, `GROUP_ROOM_PUBLIC_ID_IS_INVALID`.

## 5. Luồng ở client

### 5.1. Vào trang checkout

1. Gọi `promotions/settings`. Mini-game bật thì hiện thẻ ưu đãi.
2. Số ly < `drinks_per_chance` thì khoá thẻ. Đang chọn mà giỏ giảm dưới mức thì tự bỏ chọn.

### 5.2. Bấm thẻ mini-game

1. `promotion_mode = 'draw'`, mở popup.
2. Gọi song song `mini-game` và `mini-game/session`.
3. Server trả `wallet_token` thì lưu lại.

```js
const totalTurns =
    enabled && segments.length >= 2
        ? Math.floor(itemCount / drinksPerChance)
        : 0;
const results = session.results.slice(0, totalTurns);
const remaining = Math.max(0, totalTurns - results.length);
```

### 5.3. Bấm QUAY

1. Chạy hiệu ứng, đồng thời gọi `spin`.
2. Có kết quả thì giảm tốc, dừng đúng ô `data.results.at(-1)`.
3. Lỗi (ví dụ đã quay hết ở tab khác) thì tải lại `mini-game/session`.

### 5.4. Đóng popup

Gọi lại `voucher-preview` để cập nhật tiền giảm và quà:

```json
{
    "items": [],
    "promotion_mode": "draw",
    "coupon_code": null,
    "gift_picks": {},
    "public_id": null,
    "game_wallet_token": "..."
}
```

## 6. Khách đổi giỏ (số ly thay đổi)

Ví dụ `drinks_per_chance = 2`:

| Thao tác | Số ly | Lượt được | Đã quay | Hiển thị                          |
| -------- | ----- | --------- | ------- | --------------------------------- |
| Quay hết | 4     | 2         | 2       | 2 quà, còn 0 lượt                 |
| Bớt ly   | 2     | 1         | 2       | chỉ quà đầu tiên                  |
| Thêm lại | 4     | 2         | 2       | hiện lại đủ 2 quà, không quay lại |
| Thêm nữa | 6     | 3         | 2       | còn 1 lượt                        |

Không xoá lượt đã quay. Đổi **loại nước** mà số ly giữ nguyên thì lượt không đổi, chỉ tính lại tiền giảm.

## 7. Xử lý ở server

### 7.1. Spin

1. Kiểm tra game bật và có ít nhất 2 ô `active`, `percent > 0`.
2. **Khoá theo chủ phiên** (10 giây, chờ tối đa 5 giây), rồi mở transaction.
3. `count(play_ids) >= floor(drink_qty / drinks_per_chance)` thì trả 409.
4. Chọn ô theo trọng số: `random_int(1, tổng percent)`.
5. Ghi `game_wallets` (insert ignore), `game_plays`, cập nhật phiên.

Ô chúc may mắn lưu `voucher_id = NULL`.

### 7.2. Đặt đơn (trong cùng transaction)

Client gửi `promotion_mode` và `game_wallet_token`.

1. **Đếm lại số ly từ đơn thật**, không tin `drink_qty` lúc quay.
2. Chỉ khi `promotion_mode = 'draw'`: lấy voucher của **N lượt đầu** (N = số lượt hợp lệ).
3. Voucher giảm tiền thì trừ vào đơn, tổng không vượt số còn phải trả. Không đạt `min_order` thì bỏ quà đó.
4. Quà tặng nước / topping cố định (`gift_drink`, `gift_topping`) thành dòng 0đ trong `order_items`. Quà khác (`pickup_gift`, "khách chọn"...) không trừ tiền, ghi phiếu `pending` cho cửa hàng xác nhận.
5. Cấp mã riêng từ voucher mẫu và đánh dấu đã dùng cho đơn.
6. Đóng phiên: `completed`, gắn `order_id`, giữ N lượt đầu.

> Lưu ý hiện trạng: phiên bị đóng ở **mọi** đơn. Khách quay xong rồi đổi sang ưu đãi khác mà đặt đơn thì mất quà đã trúng.

## 8. Checklist test

- [ ] Tải lại trang, mở popup: vẫn thấy quà cũ.
- [ ] Bớt ly rồi thêm lại: không được quay thêm.
- [ ] Hai tab cùng bấm QUAY: không vượt số lượt.
- [ ] Quay rồi đăng nhập: không được quay lại.
- [ ] Đơn nhóm và đơn lẻ có phiên riêng.
- [ ] Đặt đơn xong: giỏ mới bắt đầu phiên mới.
- [ ] Phiên để quá 15 phút không bị hệ cũ đóng.
