#!/usr/bin/env bash
# เปิดสภาพแวดล้อมทดสอบ: MariaDB + PHP built-in server + ผู้ใช้ tester + ข้อมูลตัวอย่าง
# ใช้: bash .claude/skills/filter-cd/scripts/dev_up.sh   (รันซ้ำได้ ไม่พัง)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../../../.." && pwd)"
PORT="${PORT:-8099}"
TMP="${TMPDIR:-/tmp}/filtercd"; mkdir -p "$TMP"

# อ่านค่าฐานข้อมูลจาก db.php (ไม่เก็บรหัสผ่านซ้ำในไฟล์อื่น)
get() { grep -oP "^\\\$$1\s*=\s*'\K[^']*" "$ROOT/db.php"; }
DB=$(get dbname); U=$(get username); PW=$(get password)

command -v mysqld >/dev/null || { apt-get install -y mariadb-server >/dev/null 2>&1 || (apt-get update >/dev/null && apt-get install -y mariadb-server >/dev/null); }
if ! mysqladmin ping >/dev/null 2>&1; then
  (mysqld_safe --user=mysql >/dev/null 2>&1 &)
  for _ in $(seq 1 40); do mysqladmin ping >/dev/null 2>&1 && break; sleep 0.5; done
fi
mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB\` CHARACTER SET utf8mb4; CREATE USER IF NOT EXISTS '$U'@'localhost' IDENTIFIED BY '$PW'; GRANT ALL ON \`$DB\`.* TO '$U'@'localhost';"

# โครงสร้างที่โค้ดใช้จริง (avs.sql ในโปรเจกต์ยังไม่มี user_id / is_deleted)
mysql "$DB" <<'SQL'
CREATE TABLE IF NOT EXISTS excel_schema (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT DEFAULT 1, column_key VARCHAR(100) NOT NULL,
  column_label VARCHAR(255) NOT NULL, col_order INT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_col (user_id, column_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS excel_records (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT DEFAULT 1, record_data LONGTEXT NOT NULL,
  is_deleted TINYINT(1) DEFAULT 0, deleted_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_user_id (user_id))
  ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL

if ! curl -s -o /dev/null "http://127.0.0.1:$PORT/login.php"; then
  (php -S "127.0.0.1:$PORT" -t "$ROOT" >"$TMP/php.log" 2>&1 &)
  sleep 1
fi

# ผู้ใช้ทดสอบ + นำเข้าข้อมูลตัวอย่าง (overwrite ทุกครั้ง)
J="$TMP/cookies.txt"; rm -f "$J"; B="http://127.0.0.1:$PORT"
curl -s -c "$J" -b "$J" -o /dev/null -d "username=tester&password=test1234&confirm_password=test1234" "$B/register.php"
curl -s -c "$J" -b "$J" -o /dev/null -d "username=tester&password=test1234" "$B/login.php"
[ -f "$ROOT/sample_data/students_test.csv" ] || php "$ROOT/sample_data/generate_students.php" > "$ROOT/sample_data/students_test.csv"
curl -s -c "$J" -b "$J" -H "Accept: application/json" -F import_mode=overwrite -F "excel_file=@$ROOT/sample_data/students_test.csv" "$B/import.php"; echo
echo "READY  url=$B  user=tester/test1234  cookies=$J  phplog=$TMP/php.log"
