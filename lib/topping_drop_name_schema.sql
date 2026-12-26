-- Bỏ cột toppings.name (bản sao của name_vi), dùng name_vi / name_en / name_zh.
-- Chạy 1 lần, SAU khi đã đưa code mới lên (code cũ còn đọc toppings.name sẽ lỗi).
-- Hệ mới (huiyi-tea-dev) dùng chung DB: phải bỏ cột name ở code Laravel trước khi chạy.

-- Nên xem trước: các topping có name khác name_vi, giá trị name ở đây sẽ mất.
-- SELECT id, name, name_vi FROM toppings WHERE TRIM(COALESCE(name_vi, '')) <> '' AND name <> name_vi;

-- Topping cũ chưa có tên tiếng Việt thì lấy từ name để không mất tên.
UPDATE toppings SET name_vi = name WHERE name_vi IS NULL OR TRIM(name_vi) = '';

ALTER TABLE toppings
    MODIFY COLUMN name_vi VARCHAR(120) NOT NULL,
    DROP COLUMN name;
