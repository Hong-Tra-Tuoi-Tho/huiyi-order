-- VOUCHER-TEMP: cho phép vouchers.end_at = NULL (mã không giới hạn thời gian, chạy cho tới khi Tạm dừng hoặc xóa).
-- Chạy sau voucher_migrate_use_snapshot.sql. Chỉ chạy trên DB cũ; DB mới dùng voucher_schema.sql.
-- Dữ liệu cũ không đổi (mọi mã đang có end_at). Gỡ CHECK trước vì MySQL không cho sửa cột đang nằm trong CHECK.

ALTER TABLE vouchers DROP CHECK chk_voucher_time;

ALTER TABLE vouchers MODIFY end_at DATETIME NULL;

ALTER TABLE vouchers ADD CONSTRAINT chk_voucher_time CHECK (end_at IS NULL OR start_at < end_at);
