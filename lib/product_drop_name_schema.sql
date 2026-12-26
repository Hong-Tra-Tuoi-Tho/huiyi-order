-- Bỏ cột products.name (bản sao của name_vi), dùng name_vi / name_en / name_zh.
-- Chạy 1 lần, SAU khi đã đưa code mới lên (code cũ còn đọc products.name sẽ lỗi).
-- Hệ mới (huiyi-tea-dev) dùng chung DB: phải bỏ cột name ở code Laravel trước khi chạy.

-- Nên xem trước: các món có name khác name_vi, giá trị name ở đây sẽ mất.
-- SELECT id, name, name_vi FROM products WHERE TRIM(COALESCE(name_vi, '')) <> '' AND name <> name_vi;

-- Món cũ chưa có tên tiếng Việt thì lấy từ name để không mất tên.
UPDATE products SET name_vi = name WHERE name_vi IS NULL OR TRIM(name_vi) = '';

ALTER TABLE products
    MODIFY COLUMN name_vi VARCHAR(160) NOT NULL,
    DROP COLUMN name;
