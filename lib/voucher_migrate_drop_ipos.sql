-- VOUCHER-TEMP: tách iPOS khỏi module voucher.
-- Chạy sau voucher_migrate_grant_fields_slim.sql.
--   Xóa điều kiện "Hạng thành viên iPOS" (chưa mã nào dùng; nếu có mã dùng thì lệnh này sẽ báo lỗi khóa ngoại, hãy gỡ điều kiện khỏi mã trước).
--   Tháng sinh nhật chỉ lấy từ tài khoản (members.birthday).

DELETE FROM voucher_grant_fields WHERE field_key = 'ipos_tier';
