# Quy định màu nút trên giao diện admin

Áp dụng cho nút mới viết và nút được sửa lại. Mỗi màn hình chỉ có **một nút chính**.

| Loại nút | Khi nào dùng | Nền | Viền | Chữ | Ảnh mẫu |
|---|---|---|---|---|---|
| **Nút chính** (primary) | Hành động chốt của màn hình: Lưu, Thêm vào giỏ, Xác nhận | `#ff3636` | không viền | trắng, đậm | "Thêm vào giỏ · 19.000đ" |
| **Nút phụ** (secondary) | Hành động bổ sung, không phải việc chốt: Điều phối, Thêm mới, Sửa | cam chuyển màu `linear-gradient(135deg, #ffa62b, #ff7a00)` | không viền, bo tròn hết cỡ | trắng, đậm | "Điều phối" |
| **Nút hủy** (cancel) | Bỏ thay đổi, đóng, quay lại | trắng | `2px solid #0000003d` (đen mờ) | đen | |

Nút chính và nút phụ không có viền nhìn thấy (CSS vẫn để viền `2px transparent` để ba loại nút cao bằng nhau).

## Trạng thái
- Hover nút chính: nền `#e62e2e`. Hover nút phụ: gradient đậm hơn `#ff9a12 → #f06c00`. Hover nút hủy: nền `#f4f4f4`.
- Nút chính và nút phụ bị khóa (`disabled`): mờ `opacity: .5`, con trỏ `not-allowed`, không đổi màu hover.
- Nút hủy bị khóa: nền xám nhạt `#eceff3`, không viền, chữ xám `#98a2b3`, con trỏ `not-allowed` (cùng kiểu nút "+ Tạo chức vụ" khi chưa nhập tên).

## Cách dùng trong code
Dùng ba lớp trong `assets/css/admin-permissions.css` (đi kèm lớp `btn`, không dùng lớp `primary` cũ):

```html
<button class="btn hrp-btn-primary">Lưu phân quyền</button>
<button class="btn hrp-btn-secondary">+ Thêm chức vụ</button>
<button class="btn hrp-btn-cancel">Hủy</button>
```

Màu nằm ở các biến trên `.admin-shell` (`--btn-primary-bg`, `--btn-secondary-bg`...). Muốn đổi màu thì sửa biến, không sửa từng nút.

## Áp dụng cụ thể

### Màn hình "Phân quyền chức vụ" (admin/accounts.php?tab=roles)
| Nút | Loại |
|---|---|
| **Đổi tên** (đầu khung bên phải) | Nút phụ |
| **Lưu** (biểu mẫu "Tạo chức vụ mới" ở cuối danh sách chức vụ; xám cho tới khi nhập tên) | Nút chính |
| **Hủy** (cạnh nút Lưu của biểu mẫu tạo chức vụ, xóa ô nhập) | Nút hủy |
| **Lưu** (trong biểu mẫu đổi tên) | Nút chính |
| **Lưu phân quyền** (thanh lưu dưới cùng) | Nút chính |
| **Hủy** (thanh lưu dưới cùng) | Nút hủy |

### Màn hình "Danh mục quyền" (admin/accounts.php?tab=catalog)
| Nút | Loại |
|---|---|
| **+ Thêm chức năng** (cuối danh sách chức năng) | Nút phụ |
| **Sửa chức năng**, **+ Thêm quyền thao tác** (khung chi tiết) | Nút phụ |
| **Lưu cấu hình** (hộp thoại Cấu hình quyền, hộp thoại thêm/sửa chức năng) | Nút chính |
| **Hủy** (cạnh nút Lưu cấu hình) | Nút hủy |

Tab "Tài khoản" chưa đổi sang quy định này. Khi sửa tab nào thì áp dụng bảng trên.

> Màu nút phụ cam (gradient) lấy theo ảnh nút "Điều phối" do user gửi 2026-12-04. Hai mã màu `#ffa62b` và `#ff7a00` là ước lượng bằng mắt (không có tệp ảnh để đo điểm ảnh); cần chính xác hơn thì thay bằng mã CSS thật của nút đó.
