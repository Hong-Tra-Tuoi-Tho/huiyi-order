-- VOUCHER-TEMP: chặn cùng một điều kiện bị lưu hai lần cho một mã.
-- Chạy sau voucher_migrate_assign_created.sql.
--
-- Khóa gồm (mã, điều kiện, toán tử, giá trị) nên vẫn cho phép:
--   - khoảng giá trị: order_total >= 100000 và order_total <= 500000
--   - nhiều tháng sinh nhật khi chọn "khớp một trong": birthday_month = 1 và birthday_month = 2
-- Giá trị là TEXT nên chỉ so 191 ký tự đầu; code (voucher_grant_save_rules) đã bỏ dòng trùng hệt trước khi lưu.
-- Khóa duy nhất bắt đầu bằng voucher_id nên thay luôn chỉ mục idx_grant_rule_voucher (khóa ngoại dùng nó được).

DELETE r1 FROM voucher_grant_rules r1
JOIN voucher_grant_rules r2
  ON r2.voucher_id = r1.voucher_id
 AND r2.grant_field_key = r1.grant_field_key
 AND r2.grant_fields_kind_op = r1.grant_fields_kind_op
 AND LEFT(r2.grant_fields_kind_value, 191) = LEFT(r1.grant_fields_kind_value, 191)
 AND r2.id < r1.id;

ALTER TABLE voucher_grant_rules
  ADD UNIQUE KEY uq_grant_rule (voucher_id, grant_field_key, grant_fields_kind_op, grant_fields_kind_value(191)),
  DROP INDEX idx_grant_rule_voucher;
