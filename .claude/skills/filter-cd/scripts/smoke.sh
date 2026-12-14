#!/usr/bin/env bash
# ทดสอบ API แบบเร็ว (ไม่ใช้ browser): lint + pivot + กัน SQL injection — พิมพ์แค่ PASS/FAIL
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/../../../.." && pwd)"
TMP="${TMPDIR:-/tmp}/filtercd"; J="$TMP/cookies.txt"; B="http://127.0.0.1:${PORT:-8099}"
fail=0; ok() { echo "PASS $1"; }; bad() { echo "FAIL $1"; fail=1; }

for f in "$ROOT"/*.php; do php -l "$f" >/dev/null 2>&1 || bad "lint $(basename "$f")"; done; ok "php lint"

key() { php -r '$l=$argv[1]; $pdo=null; require $argv[2]; $s=$pdo->prepare("SELECT column_key FROM excel_schema s JOIN users u ON u.id=s.user_id WHERE u.username=\"tester\" AND column_label=?"); $s->execute([$l]); echo $s->fetchColumn();' "$1" "$ROOT/db.php"; }
YEAR=$(key 'ปีที่เข้า'); PAY=$(key 'สถานะการชำระ')
[ -n "$YEAR" ] && [ -n "$PAY" ] || { bad "ไม่พบคอลัมน์ทดสอบ (รัน dev_up.sh ก่อน)"; exit 1; }

R=$(curl -s -b "$J" -d "action=pivot&row_col=$YEAR&series_col=$PAY" "$B/compare_action.php")
echo "$R" | python3 -c '
import json,sys; d=json.load(sys.stdin)
assert d["success"] and d["ordered"], d
tot={r["label"]:r["total"][0] for r in d["rows"]}
assert tot=={"2564":70,"2565":95,"2566":88,"2567":130,"2568":165}, tot
assert d["grand"]["total"][0]==548' && ok "pivot ปี x สถานะการชำระ" || bad "pivot: $R"

R=$(curl -s -b "$J" --data-urlencode "qs=f[$PAY]=ค้าง" -d "action=pivot&use_filters=1&row_col=$YEAR" "$B/compare_action.php")
echo "$R" | python3 -c 'import json,sys; d=json.load(sys.stdin); assert d["grand"]["total"][0]==95, d' && ok "pivot + ตัวกรองตารางหลัก (ค้างชำระ=95)" || bad "filter: $R"

R=$(curl -s -b "$J" -d "action=compare&mode=crosstab&col_x=x')) OR 1=1 -- &col_y=a&items_x=[{\"filter\":\"a\"}]&items_y=[{\"filter\":\"b\"}]" "$B/compare_action.php")
echo "$R" | grep -q '"success":false' && ok "SQL injection ถูกปฏิเสธ" || bad "injection: $R"

grep -iE "fatal|parse error" "$TMP/php.log" 2>/dev/null | tail -3
exit $fail
