-- สร้างตาราง meta สำหรับจำโครงสร้างคอลัมน์ของไฟล์ Excel ล่าสุด
CREATE TABLE IF NOT EXISTS excel_schema (
    id INT AUTO_INCREMENT PRIMARY KEY,
    column_key VARCHAR(100) NOT NULL UNIQUE,
    column_label VARCHAR(255) NOT NULL,
    col_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ตารางเก็บข้อมูล Dynamic Record
CREATE TABLE IF NOT EXISTS excel_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    record_data LONGTEXT NOT NULL COMMENT 'JSON data of row',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
