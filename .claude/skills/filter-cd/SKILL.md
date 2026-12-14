---
name: filter-cd
description: ใช้ทุกครั้งที่แก้ไข ทดสอบ หรือตอบคำถามเกี่ยวกับโปรเจกต์ Filter-CD (เว็บ PHP+MySQL นำเข้า Excel/CSV แล้วค้นหา กรอง เปรียบเทียบข้อมูลนักศึกษา) มีแผนที่ไฟล์ จุด grep กฎการแก้ และสคริปต์เปิดสภาพแวดล้อม/ทดสอบที่ประหยัด token
---

# Filter-CD: ทำงานแบบประหยัด token

## กฎเหล็ก
1. **แก้เฉพาะส่วนที่ผู้ใช้สั่ง** ห้ามแตะไฟล์หรือฟีเจอร์อื่น แม้จะเจอบั๊กหรือของที่ควรปรับปรุง ให้แจ้งในคำตอบแทน
2. **ห้าม Read `index.php` ทั้งไฟล์** (~4,000 บรรทัด) ให้ `grep -n` หาจุดตาม anchor ด้านล่าง แล้ว `sed -n 'A,Bp'` อ่านเฉพาะช่วงนั้น
3. **ห้ามเปิดไฟล์ CSV ใหญ่** (`สถานะนักศึกษาต่างชาติ*.csv` มีแถวว่างกว่า 1 ล้านแถว) และไฟล์นี้มีข้อมูลส่วนบุคคลจริง ให้ใช้ `sample_data/students_test.csv` แทน
4. **ใช้สคริปต์ใน `scripts/` ทดสอบ** แทนการเขียนคำสั่งเอง ซึ่งจะพิมพ์ผลแค่ PASS/FAIL
5. ข้อความที่ผู้ใช้เห็นเป็นภาษาไทย และตอบผู้ใช้เป็นภาษาไทยแบบสั้นๆ

## แผนที่โค้ด
| งาน | ไฟล์ / anchor สำหรับ grep |
|---|---|
| ตารางหลัก, กรอง `f[col]`, `search` | `index.php` บรรทัดต้นๆ: `$whereClauses`, `$activeFilterCount` |
| Navbar / ปุ่ม | `index.php`: `id="mainFilterForm"` |
| Modal ต่างๆ | `index.php`: `grep -n 'class="modal fade"'` |
| Compare แบบสรุปอัตโนมัติ (Pivot) | HTML `id="cmpPivotPane"`, JS `// Compare: โหมดสรุปอัตโนมัติ`, `function initPivot` (ปุ่มคำถามด่วนเดาคอลัมน์จาก regex ใน `pvColumnsGuess`) |
| Compare แบบกำหนดกลุ่มเอง | HTML `id="cmpCustomPane"`, JS `function runComparison`, `renderCmpChart` |
| API ของ Compare | `compare_action.php`: `action=pivot` และ `action=compare` (โหมด crosstab/multiple/distribution) |
| SQL ตัวกรอง / pivot / ตรวจคอลัมน์ | `compare_lib.php`: `fc_valid_col`, `fc_condition_sql`, `fc_base_where`, `fc_pivot` |
| Import | `import.php` (CSV แบบ stream + แปลง Windows-874, XLSX ผ่าน `SimpleXLSX.php`) |
| แก้ข้อมูลแถว / คอลัมน์ | `record_action.php` / `column_action.php` |
| Snapshot / Preset | `dataset_action.php`, `datasets.php` / `preset_action.php`, `presets.php` |
| Auth และ migration อัตโนมัติ | `auth.php` (admin จะถูกส่งไป `admin.php` เท่านั้น) |

**รูปแบบข้อมูล:** `excel_schema(user_id, column_key='col_<md5>', column_label)` และ `excel_records(user_id, record_data JSON, is_deleted)` ค่าในแต่ละเซลล์อ่านด้วย `JSON_UNQUOTE(JSON_EXTRACT(record_data,'$."col_x"'))`
**ความปลอดภัย:** ชื่อคอลัมน์จาก client ต้องผ่าน `fc_valid_col()` ก่อนนำไปต่อ SQL เสมอ ส่วนค่าที่ใช้กรองต้องเป็น bind parameter
**Syntax ตัวกรอง:** `คำ` (LIKE %คำ%), `A OR B`, `A AND B`, `NOT x` / `!x`, `START x` / `^x`

## ทดสอบ (เรียงจากถูกไปแพง)
```bash
bash .claude/skills/filter-cd/scripts/dev_up.sh      # MariaDB + php -S :8099 + user tester/test1234 + import ข้อมูลตัวอย่าง (รันซ้ำได้)
bash .claude/skills/filter-cd/scripts/smoke.sh       # lint + API pivot + injection → PASS/FAIL
node .claude/skills/filter-cd/scripts/ui_check.js "การชำระเงินแต่ละปี"   # เฉพาะงาน UI: สรุป + screenshot + JS error
```
- `ui_check.js` ต้องมี `npm i --prefix /tmp/filtercd bootstrap@5.3.3 chart.js bootstrap-icons` ก่อน (sandbox บล็อก cdn.jsdelivr.net สคริปต์จึงเสิร์ฟไฟล์จากเครื่องแทน)
- ดู screenshot เฉพาะเมื่องานเป็นงานหน้าตา เพราะรูปใช้ token มาก
- ข้อมูลตัวอย่างสร้างใหม่ได้ด้วย `php sample_data/generate_students.php > sample_data/students_test.csv` (ใช้ seed คงที่ ผลเท่าเดิมทุกครั้ง: ปี 2564–2568 = 70/95/88/130/165, ค้างชำระ 95 คน)
- ถ้าเปลี่ยนข้อมูลตัวอย่าง ต้องแก้ค่าที่คาดไว้ใน `smoke.sh` ด้วย

## ธรรมเนียมของโปรเจกต์
- ทุกครั้งที่ปล่อยเวอร์ชัน ให้เพิ่มหัวข้อใน `CHANGELOG.md` (บนสุด รูปแบบ `## [vX.Y.Z] - YYYY-MM-DD HH:MM`) และเปลี่ยน `APP_VERSION` ใน `index.php` แต่ต้องทำเมื่อผู้ใช้ขอหรืออนุญาตเท่านั้น
- ไม่มี framework, ไม่มี build step และหน้าเว็บโหลด Bootstrap 5.3 / Chart.js / bootstrap-icons จาก CDN
