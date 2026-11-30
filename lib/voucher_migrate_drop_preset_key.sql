-- VOUCHER-TEMP: bỏ cột preset_key của voucher_grant_fields.
-- Chạy sau voucher_migrate_drop_ipos.sql.
--   source = 'column': source_table + source_column là bảng và cột đọc thẳng.
--   source = 'preset': source_table để trống, source_column là tên phép tính viết sẵn trong code.

ALTER TABLE voucher_grant_fields DROP CHECK chk_grant_field_source;

UPDATE voucher_grant_fields SET source_column = preset_key WHERE source = 'preset';

ALTER TABLE voucher_grant_fields DROP COLUMN preset_key;

ALTER TABLE voucher_grant_fields ADD CONSTRAINT chk_grant_field_source CHECK (
  (source = 'column' AND source_table IS NOT NULL AND source_column IS NOT NULL)
  OR (source = 'preset' AND source_table IS NULL AND source_column IS NOT NULL)
);
