<?php
if (!defined('HUIYI_DEVELOPER_DOCS')) { http_response_code(404); exit; }
return ['version'=>'19.16.1','markdown'=><<<'HUIYI_19161_DOC'
<a id="tieng-viet"></a>

# 19.16.1 — Ngôn ngữ giao diện quản trị

Ngày ghi nhận 26/11/2026, giờ Việt Nam.

## Thay đổi và quy trình

- Trong quản trị trên máy tính và điện thoại, người dùng có thể chọn tiếng Việt, tiếng Anh hoặc tiếng Trung phồn thể và nhận biết ngôn ngữ đang dùng. Trang đơn hàng giữ mã đơn và bộ lọc khi đổi ngôn ngữ. Nhãn đơn, phiếu giảm giá, trạng thái thông báo và mục trợ năng dùng ngôn ngữ đã chọn. Chân trang quản trị trên điện thoại đọc phiên bản ứng dụng từ tệp VERSION.
- Bảng thống kê truy cập dùng ngôn ngữ đã chọn cho thẻ số liệu, biểu đồ, ngày, cấu hình, thông báo nhập tệp, lỗi kiểm tra và tiêu đề trong tệp Excel. Công cụ chọn phần tử trên website dịch cả hướng dẫn tạm dừng, số phần tử khớp và kết quả gửi. Tên do quản trị viên nhập và dữ liệu cấu hình trong JSON giữ nguyên.
- Bộ lọc đơn và phần tóm tắt Excel dùng tên combo đã dịch nếu có. Khi thiếu bản dịch, hệ thống dùng tên tiếng Việt hoặc tên cũ. Biểu mẫu sửa combo ghi rõ ngôn ngữ cho từng ô. Nhóm mới có tên mặc định tương ứng với từng ô. Các mục chọn món đã ngừng bán ở trang banner và hướng dẫn thông báo ở trang thiết lập cũng được dịch.
- Lịch sử phiên bản có tiêu đề tiếng Anh khi xem bằng tiếng Anh. Nội dung nhật ký vẫn có toàn bộ tiếng Việt trước, sau đó là toàn bộ tiếng Trung phồn thể.

## Kiểm chứng

Dùng dữ liệu mẫu trên máy cục bộ để kiểm tra ba ngôn ngữ, liên kết có mã đơn và bộ lọc, cookie ngôn ngữ, mẫu thống kê, thông báo, tiêu đề lịch sử và lỗi cấu hình. Đã đọc lại các tệp Excel xuất từ bảng thống kê và danh sách đơn, đối chiếu cấu hình JSON. Trên Chrome ở chiều rộng 390 và 1280 px, đã thêm rồi xóa một nhóm combo và thử chọn, tạm dừng, chọn lại phần tử theo dõi trong cả ba ngôn ngữ. Bản vá không bổ sung thay đổi cấu trúc cơ sở dữ liệu.

Đã đối chiếu trang lịch sử và nội dung Markdown tải về của 19.16.1 bằng cả ba ngôn ngữ.

## Trạng thái triển khai

Ngày 26/11, quy trình triển khai order cho PR #81, commit `d5fdfb6`, hoàn tất lúc 10:32:40. Tệp VERSION công khai khi kiểm tra vẫn là 19.15.1. Đây là nền mã của gói cập nhật ngôn ngữ 19.16.1. Bản vá đã kiểm tra cục bộ và đang chờ triển khai.

Gói chỉ chứa các tệp thay đổi so với nền mã trên. Khi kiểm tra, shop dùng các tài nguyên giao diện cũ hơn và trả về 404 cho hai script tracker và tracking-picker. Cần đối chiếu và đồng bộ mã của shop trước khi áp dụng gói. Khi nghiệm thu trên shop, dùng thư mục website, cấu hình, dữ liệu tải lên và DB riêng của shop. Kiểm tra đăng nhập, đổi ngôn ngữ, thống kê và tải nhật ký trên shop trước khi bố trí cập nhật order.

---

<a id="traditional-chinese"></a>

# 19.16.1 — 後台語言介面修正

記錄日期為 2026 年 11 月 26 日，越南時間。

## 功能與受影響流程

- 桌面與手機後台可選越南文、英文、繁體中文，並識別目前選取的語言。訂單頁切換時保留訂單編號與篩選條件。訂單、優惠券、通知狀態及輔助操作標籤使用所選語言。手機後台頁尾從 VERSION 讀取應用程式版本。
- 流量統計的指標、圖表、日期、設定、匯入提示、驗證錯誤與 Excel 欄名使用所選語言。網站元素選取工具也翻譯了暫停提示、符合數量與傳送結果。管理員自訂名稱及匯出的 JSON 設定保留原值。
- 訂單篩選與 Excel 摘要優先使用已填寫的套餐譯名，缺少翻譯時沿用越文或舊名稱。套餐編輯表單標明各欄位的語言，新群組會把三語預設名稱各自填入正確欄位。橫幅頁已停售品項及設定頁的通知提示也會隨語言切換。
- 開發文件的版本標題支援英文。日誌內文維持完整越南文在上、完整繁體中文在下。

## 實際驗證

以本機測試資料核對三語切換、訂單參數、篩選條件、語言 Cookie、統計頁、通知、版本標題及設定驗證錯誤。實際讀回統計與訂單匯出的 Excel 檔，並核對 JSON 設定內容。在 390 與 1280 像素寬的 Chrome 中，三種語言均完成新增、移除套餐群組，以及追蹤元素的選取、暫停與重選。本次修正沒有新增資料庫結構變更。

三種語言下皆已核對 19.16.1 的版本頁與下載的 Markdown 全文。

## 部署狀態與待辦

11 月 26 日，order 的 PR #81（`d5fdfb6`）於越南時間 10:32:40 完成部署。核對時正式站公開 VERSION 仍為 19.15.1。本次 19.16.1 語言修正以該提交為基線，已完成本機測試，尚待部署。

更新包只含相對上述基線有變動的檔案。核對時 shop 使用較舊的介面資源，tracker 與 tracking-picker 兩個腳本均回應 404。需先核對並同步 shop 的程式基線，才能套用此差異包。驗收使用 shop 自己的網站目錄、設定、上傳檔與獨立資料庫。待 shop 完成登入、三語切換、統計與日誌下載驗收，再安排 order 更新。
HUIYI_19161_DOC
];
