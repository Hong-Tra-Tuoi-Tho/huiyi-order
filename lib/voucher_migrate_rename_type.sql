-- VOUCHER-TEMP: đổi tên bảng voucher_type_defs thành voucher_type (khóa ngoại fk_voucher_type tự theo bảng).
-- Chạy sau voucher_migrate_drop_value_label.sql.

RENAME TABLE voucher_type_defs TO voucher_type;
