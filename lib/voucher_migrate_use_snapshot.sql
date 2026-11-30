-- VOUCHER-TEMP: lịch sử dùng mã tự đủ nghĩa (voucher_code + voucher_snapshot) để cho phép xóa voucher đã dùng.
-- Chạy sau voucher_migrate_wallet_token.sql. Chỉ chạy trên DB cũ; DB mới dùng voucher_schema.sql.
-- Gồm 4 bước, chạy lần lượt:
--   1. Thêm cột (cho NULL tạm thời) và bỏ khóa ngoại tới vouchers / voucher_rewards.
--   2. Điền ngược bản chụp cho các dòng cũ từ bảng vouchers.
--   3. Đặt NOT NULL sau khi đã điền đủ.
-- Khóa ngoại tới members và orders giữ nguyên.

-- 1. Thêm cột, bỏ khóa ngoại.
ALTER TABLE voucher_uses
  ADD COLUMN voucher_code VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER voucher_id,
  ADD COLUMN voucher_snapshot JSON NULL AFTER used_at,
  ADD KEY idx_use_code (voucher_code),
  DROP FOREIGN KEY fk_use_voucher;

ALTER TABLE voucher_reward_grants
  ADD COLUMN voucher_code VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER voucher_id,
  ADD KEY idx_grant_code (voucher_code),
  DROP FOREIGN KEY fk_grant_voucher,
  DROP FOREIGN KEY fk_grant_reward;

-- 2. Điền ngược bản chụp (cấu trúc giống lib/voucher.php voucher_snapshot_data()).
UPDATE voucher_uses u
JOIN vouchers v ON v.id = u.voucher_id
SET u.voucher_code = v.code,
    u.voucher_snapshot = JSON_OBJECT(
      'v', 1,
      'code', v.code,
      'type', v.type,
      'value', v.value,
      'max_discount', v.max_discount,
      'buy_qty', v.buy_qty,
      'min_order', v.min_order,
      'rewards', COALESCE(
        (SELECT JSON_ARRAYAGG(JSON_OBJECT('kind', r.kind, 'qty', r.qty, 'config', r.config))
           FROM voucher_rewards r WHERE r.voucher_id = v.id),
        JSON_ARRAY())
    )
WHERE u.voucher_snapshot IS NULL;

UPDATE voucher_reward_grants g
JOIN vouchers v ON v.id = g.voucher_id
SET g.voucher_code = v.code
WHERE g.voucher_code IS NULL;

-- 3. Đặt NOT NULL (lỗi ở đây nghĩa là còn dòng chưa điền được ở bước 2: kiểm tra WHERE voucher_code IS NULL).
ALTER TABLE voucher_uses
  MODIFY voucher_code VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  MODIFY voucher_snapshot JSON NOT NULL;

ALTER TABLE voucher_reward_grants
  MODIFY voucher_code VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
