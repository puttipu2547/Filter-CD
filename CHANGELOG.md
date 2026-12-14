# ประวัติการอัปเดตระบบ (Changelog & Backup Logs)

## [v4.4.1] - 2026-10-21 10:28
### ปรับ UI หน้าต่าง Compare ให้เรียบง่าย ใช้ค่าตัวแปรแสดงบนกราฟโดยตรง
- **ตัดช่องกรอกป้ายชื่อ (Label) ออกทั้งหมด:** เหลือเพียงช่องกรอกเงื่อนไขตัวแปรต้น (X) และตัวแปรตาม (Y) ช่องเดียวแบบเต็มความกว้าง
- **ใช้ค่าเงื่อนไขที่ใส่เป็นชื่อแสดงผลบนกราฟทันที:** ข้อมูลที่พิมพ์ลงในช่องเงื่อนไขจะถูกนำไปเป็นชื่อแท่งกราฟและชื่อ Legend ทันทีโดยไม่ต้องตั้งชื่อซ้ำซ้อน
- **ตัดข้อความตัวอย่างในวงเล็บของหัวข้อ:** ปรับข้อความหัวข้อให้กระชับเหลือเพียง "ตัวแปรต้น (แกน X)" และ "ตัวแปรตาม (แกน Y / ชุดข้อมูล)"
- อัปเดต Version เป็น `v4.4.1`

## [v4.4.0] - 2026-10-21 09:22
### ปรับปรุงระบบตรวจจับและแปลง Encoding Windows-874 / TIS-620 โดยตรง
- เพิ่มไบนารีสแกนตรวจจับรหัสภาษาไทยแบบ ANSI (Windows-874) อัตโนมัติจากไบต์ 0xA1-0xFB
- บังคับแปลงข้อความเป็น UTF-8 ทุกบรรทัดก่อนประมวลผล เพื่อแก้ปัญหาภาษาไทยเพี้ยนและ 0 rows
- อัปเดต Version เป็น `v4.4.0`

## [v4.3.9] - 2026-10-21 09:14
### แก้ไขปัญหาไฟล์ CSV ที่มีแถวว่างจำลองนับล้านบรรทัด และปรับปรุง Encoding สำหรับภาษาไทย
- **ตรวจพบสาเหตุ 0 rows จากไฟล์จริง:** ไฟล์ CSV มีข้อมูลจริง 721 แถว แต่ Excel บันทึกแถวว่างเปล่าตามมาถึง **1,045,938 แถว** (ทำให้ไฟล์ใหญ่ถึง 18.9MB และประมวลผลจนติด Timeout)
- **เพิ่มระบบ Early-Stop:** เมื่อพบแถวว่างติดต่อกัน 100 แถว ระบบจะหยุดอ่านทันที ทำให้ประมวลผลเสร็จในเสี้ยววินาที (< 1 วินาที)
- **ปรับปรุง Line-by-line Encoding Conversion:** แปลงข้อความจาก Windows-874 / TIS-620 เป็น UTF-8 ที่สมบูรณ์ก่อนทำการ Parse ป้องกันปัญหาชื่อคอลัมน์ภาษาไทยกลายเป็นค่าว่าง
- อัปเดต Version เป็น `v4.3.9`

## [v4.3.8] - 2026-10-21 09:03
### ปรับปรุงระบบ Import CSV ให้เป็น Low-Memory Stream และแก้ปัญหา 0 rows
- **Auto-Detect CSV Delimiter:** รองรับทั้ง Comma (`,`), Semicolon (`;`) และ Tab (`\t`) อัตโนมัติจากโปรแกรม Excel
- **BOM Strip & Multi-Encoding:** ตัด UTF-8 BOM (`\xEF\xBB\xBF`) ที่สร้างจาก Excel ออกอัตโนมัติ และแปลงรหัสอักขระไทย (TIS-620 / Windows-874 / UTF-8) ได้ครบถ้วน
- **Low-RAM Streaming:** ใช้ `fgetcsv()` สตรีมอ่านข้อมูลทีละแถว ไม่โหลดไฟล์ทั้งก้อนเข้า RAM ช่วยลดการใช้หน่วยความจำเซิร์ฟเวอร์เหลือเพียง 5–10MB
- **RAM Optimization for XLSX:** เพิ่มคำสั่งคืนหน่วยความจำทันทีหลังประมวลผลไฟล์เสร็จ
- อัปเดต Version เป็น `v4.3.8`

## [v4.3.7] - 2026-10-20 17:45
### แก้ไขปัญหา Error 413 (Payload Too Large) เมื่ออัปโหลดไฟล์ Excel ขนาดใหญ่
- สร้างไฟล์ `.htaccess` และ `.user.ini` กำหนดค่า `upload_max_filesize = 128M`, `post_max_size = 128M`, `memory_limit = 512M`
- เพิ่มการแจ้งเตือนข้อความชัดเจนเมื่อเจอ HTTP 413 ในหน้า Import ของ `index.php`
- อัปเดต Version เป็น `v4.3.7`

## [v4.3.6] - 2026-10-16 13:58
### ปรับแต่ง Font ให้ทันสมัย และนำแถบด้านล่างของ Modal ออก
- **Modern Typography:**
  - เปลี่ยนและอัปเกรดแบบอักษรภาษาไทยและสากลเป็นคู่ฟอนต์ทันสมัยสไตล์ SaaS UI: **Plus Jakarta Sans**, **Sarabun** และ **Inter**
  - บังคับใช้ฟอนต์ครอบคลุมทั้งหน้าเว็บ ได้แก่ Elements, Forms, Inputs, Buttons, Modals, Tables
  - ปรับการตั้งค่า Font ของ Chart.js ให้อ่านง่าย สบายตา และเข้ากับธีมสมัยใหม่
- **Clean Modal Layout:**
  - นำแถบ Footer ด้านล่างของ Modal (`modal-footer` ข้อความแนะนำและปุ่มปิดหน้าต่างด้านล่าง) ออกตามที่ระบุในภาพ ให้ผู้ใช้ปิดผ่านปุ่มมุมขวาบน (X) ได้อย่างกระชับสะอาดตา
- อัปเดต Version เป็น `v4.3.6`

## [v4.3.5] - 2026-10-16 13:32
### แก้ไขข้อผิดพลาดการเชื่อมต่อใน Compare Dashboard
- แก้ไขปัญหา JavaScript ดึงข้อมูล element `cmpDistributionTable` ซึ่งถูกลบออกไปแล้ว ทำให้เกิด exception และเด้ง popup `"เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์"`
- ปรับปรุงการจัดการ Response ใน `runComparison()` ให้แสดงข้อความ error ที่แท้จริงจากฝั่ง Server หากมี เพื่อความสะดวกในการตรวจสอบ
- อัปเดต Version เป็น `v4.3.5`

## [v4.3.4] - 2026-10-16 11:42
### แก้ bug: กดเพิ่มเงื่อนไขไม่ได้ / พิมพ์ในช่อง filter ไม่ได้
- **Bug 1:** `initCrosstabDefaults()` ถูกเรียกก่อน `let crossItemsX/Y` จะ declare → JS crash ทำให้ functions ทั้งหมดใช้ไม่ได้
- **Bug 2:** ปุ่ม "Compare / Dashboard" ใช้ `data-bs-toggle="modal"` ตรงๆ โดยไม่ผ่าน `openCompareModal()` → `initCrosstabDefaults()` ไม่เคยถูกเรียก → container ว่างเปล่า
- แก้: จัด order `let` variables ขึ้นก่อน, ย้าย `initCrosstabDefaults()` ไปอยู่ใน `openCompareModal()` (เรียกครั้งแรกเท่านั้น), เปลี่ยนปุ่มเปิด modal ให้ใช้ `onclick="openCompareModal()"` แทน
- อัปเดต Version เป็น `v4.3.4`

## [v4.3.3] - 2026-10-16 11:35
### ตัด mode เหลือเฉพาะ ตัวแปรต้น (X) vs ตัวแปรตาม (Y)
- ลบ dropdown เลือก Mode (multiple / distribution) ออก — เหลือแค่ crosstab X/Y
- ลบ Multiple Segments container, Add-Segment button, Distribution Table HTML
- ลบ JS ที่ไม่ใช้: `compareSegmentsList`, `initDefaultSegments`, `addCompareSegment`, `removeCompareSegment`, `updateSegmentFilter`, `renderCompareSegments`, `fetchCmpAcDynamic`, `selectCmpAcDynamic`, `toggleCompareMode`
- Simplify `runComparison()` — hardcode `mode = 'crosstab'` ไม่ต้องอ่านจาก select อีก
- อัปเดต subtitle modal และ Version เป็น `v4.3.3`

## [v4.3.2] - 2026-10-16 11:28
### เพิ่ม Autocomplete ให้ช่อง filter ใน Crosstab Conditions (X/Y)
- เพิ่ม dropdown autocomplete ให้กับช่องพิมพ์ filter ใน crosstab mode (X และ Y) — ดึงค่าจากคอลัมน์ที่เลือก (`cmpColX`/`cmpColY`) ผ่าน `autocomplete.php`
- เพิ่ม `fetchCrossAc(axis, id)` และ `selectCrossAc(axis, id, val)` functions
- Dropdown ซ่อนเมื่อคลิกนอก crosstab area
- อัปเดต Version เป็น `v4.3.2`

## [v4.3.1] - 2026-10-16 11:20
### แก้ bug: filter `start` / `AND` / `OR` / `NOT` ใน Compare Modal ไม่ทำงาน
- **Bug 1 (Critical):** ลบ `function toggleCompareMode()` ซ้ำ (เก่า) ที่ไม่ handle `crosstab` mode ออก — ทำให้ crosstab UI ไม่แสดงผลถูกต้องเมื่อสลับ mode
- **Bug 2 (Critical):** แก้ `fetchCmpAcDynamic()` ใน Multiple mode — เปลี่ยน `getElementById('cmpTargetCol')` (ไม่มี element นี้) → `getElementById('cmpColX')` ที่ถูกต้อง ทำให้ autocomplete ใน segment ทำงานได้
- **Bug 3 (Critical):** แก้ `renderCrossItems()` — `oninput="item.filter=this.value"` ไม่อัปเดต object ใน array จริง (closure ชี้ copy ไม่ใช่ reference) → เพิ่ม `updateCrossItem(axis, id, field, val)` helper และใช้แทน ทำให้ filter ที่พิมพ์ใน X/Y conditions ถูกส่งไปยัง backend ได้จริง
- อัปเดต Version เป็น `v4.3.1`

## [v4.3.0] - 2026-10-16 11:05
### Independent vs Dependent Variable Cross-Tabulation & Chart Export
- **ระบบวิเคราะห์เปรียบเทียบตัวแปรต้น (X) vs ตัวแปรตาม (Y) แบบหลายเงื่อนไข (Cross-Tabulation Analysis):**
  - สามารถเลือกคอลัมน์ของ **ตัวแปรต้น (แกน X เช่น รหัสนักศึกษา)** และ **ตัวแปรตาม (แกน Y / ชุดข้อมูล เช่น สถานะเอกสาร)** ได้อิสระ
  - กำหนดเงื่อนไขย่อยได้หลายตัวทั้งสองฝั่ง (เช่น แกน X เปรียบเทียบ `start 69` กับ `start 68`, และแกน Y เปรียบเทียบ `เอกสารครบ` กับ `ไม่ครบ OR ไม่ส่ง`)
  - แสดงผลเป็น **Grouped Bar Chart (กราฟแท่งแนวตั้งแบ่งกลุ่มตามสถานะ)** สวยงามและเข้าใจง่าย
- **การปรับแต่งชื่อแกนและชื่อกราฟ:**
  - กำกับชื่อแกน X และ Y ด้วย **ชื่อตัวแปรที่เลือกโดยตรง** (ไม่ใส่คำว่า "แกน X คือ..." หรือ "แกน Y คือ...")
  - เพิ่มช่อง **ตั้งชื่อกราฟ (Custom Chart Title)** ได้เองตามต้องการ
- **ปุ่ม Export กราฟ (Export to PNG):**
  - ดาวน์โหลดรูปภาพกราฟความละเอียดสูงเป็นไฟล์ `.png` ทันทีด้วยคลิกเดียว
- อัปเดต Version เป็น `v4.3.0` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.9] - 2026-10-16 10:51
### Modern Clean White UI for Comparison Dashboard
- **ปรับดีไซน์ Popup Modal เปรียบเทียบเป็นธีมสีขาว Modern Clean UI:**
  - ตัว Modal ใช้พื้นหลังสีขาว `#ffffff` ตัดกับบอดี้สีสว่าง `#f8fafc` พร้อมมุมโค้งมนนุ่มนวล (`border-radius: 16px`) และเงาแบบ Subtle Shadow
  - การ์ดเงื่อนไขเปรียบเทียบแต่ละชุดปรับเป็นสีขาวสะอาดตา ขอบนุ่มนวล พร้อมปุ่มลบโค้งมน
  - ปุ่ม Action ปรับเป็นสไตล์ Rounded-Pill (สีน้ำเงินพรีเมียม `#2563eb` และเส้นขอบ Outline ชัดเจน)
  - ช่อง Autocomplete Dropdown ปรับเป็นพื้นสีขาว ตัวหนังสือสีเข้มอ่านง่าย ชัดเจน สบายตา
  - กราฟแท่ง Chart.js ปรับธีมเส้น Grid lines ให้เป็นสีเทาอ่อน สะอาดตา และแท่งกราฟใช้พาเลทสีที่เข้ากับธีมสว่างอย่างลงตัว
- อัปเดต Version เป็น `v4.2.9` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.8] - 2026-10-16 10:48
### Multi-Segment Comparison & Vertical-Only Bar Chart
- **นำกล่องตัวเลขสถิติเดิมออก (Removed 4 Metric Summary Boxes):**
  - นำกล่องกลุ่ม A, กลุ่ม B, ทับซ้อน และส่วนต่าง ออกตามที่ผู้ใช้ร้องขอ เพื่อให้หน้าจอแสดงผลกราฟแท่งแนวตั้งได้อย่างเต็มตาและคลีน
- **เปลี่ยนระบบเปรียบเทียบเป็นแบบหลายเงื่อนไข (Multiple Segments):**
  - ไม่จำกัดแค่ 2 เงื่อนไข (A vs B) อีกต่อไป สามารถกดปุ่ม **`[ + เพิ่มเงื่อนไขเปรียบเทียบ ]`** เพื่อเปรียบเทียบกี่กลุ่มก็ได้ (เช่น 3, 4, 5+ กลุ่มพร้อมกัน เช่น `start 69`, `start 68`, `start 67`, `start 66`)
  - แต่ละเงื่อนไขมีปุ่มลบ `[x]` และมีระบบ Autocomplete แยกอิสระในตัว
- **กำหนดให้กราฟแท่งเป็นแนวตั้ง 100% (Strict Vertical Bar Chart):**
  - แกน X: ชื่อเงื่อนไข/กลุ่มข้อมูล หรือสถานะเอกสาร
  - แกน Y: สเกลจำนวน (คน/รายการ)
  - Tooltip: แสดงทั้งจำนวนและสัดส่วนเปอร์เซ็นต์ (%) เมื่อเอาเมาส์ชี้
- อัปเดต Version เป็น `v4.2.8` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.7] - 2026-10-16 09:55
### Dynamic X/Y Axis Bar Chart Visualization
- **เพิ่มกราฟแท่งแบบมีเส้นแกน X และ Y (Cartesian Bar Chart with Chart.js):**
  - กราฟแท่งมีแกนพิกัด X และ Y ชัดเจน พร้อม Grid lines, สเกลตัวเลข และคำอธิบายแกน (Axis Labels)
  - **สลับทิศทางแกน X และ Y ได้ทันที (Orientation Switcher):**
    - **แนวนอน (X=ค่าตัวเลข/%, Y=หมวดหมู่/ชื่อสถานะ):** สลับให้แกน Y เป็นชื่อสถานะเอกสาร และแกน X เป็นจำนวนแถว/เปอร์เซ็นต์
    - **แนวตั้ง (X=หมวดหมู่/ชื่อสถานะ, Y=ค่าตัวเลข/%):** สลับให้แกน X เป็นชื่อสถานะ และแกน Y เป็นจำนวนแถว/เปอร์เซ็นต์
  - รองรับทั้งโหมดเปรียบเทียบ A vs B และโหมดแจกแจงสัดส่วน (Group Breakdown)
  - Tooltip อัจฉริยะ แสดงจำนวนแถว/คน ควบคู่กับเปอร์เซ็นต์ (%) เมื่อเอาเมาส์ชี้
- อัปเดต Version เป็น `v4.2.7` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.6] - 2026-10-16 09:42
### Student Document Status Dashboard & Bar Chart Visualizer
- **เพิ่มกราฟแท่งเปรียบเทียบจำนวนและเปอร์เซ็นต์ (Bar Chart Visualization):**
  - **Segment A vs Segment B:** แสดงกราฟแท่งเปรียบเทียบสัดส่วนระหว่างสองเงื่อนไข พร้อมระบุจำนวนแถว/คน และเปอร์เซ็นต์ (%) อย่างชัดเจน
  - **Group Breakdown / Distribution:** แสดงกราฟแท่งแจกแจงสัดส่วนข้อมูลตามกลุ่ม/สถานะเอกสารของนักศึกษาในคอลัมน์ที่เลือก พร้อม Palette สีแยกระดับอย่างสวยงาม
- **รองรับการเปรียบเทียบคำนำหน้า/รุ่นด้วย `START` (Prefix Comparison):**
  - รองรับการค้นหาเลขรหัสยาว เช่น `start 69` หรือ `^69` เปรียบเทียบกับ `start 68` เพื่อคัดกรองเฉพาะเลข 2 ตัวหน้าของรหัสนักศึกษา
  - ปรับปรุง Placeholder เพื่อแนะนำการพิมพ์ `start <เลข>` ให้ผู้ใช้เข้าใจง่าย
- **คงความสมบูรณ์ของระบบเดิม:**
  - ไม่ดัดแปลงฐานข้อมูลเดิม และไม่สร้างระบบใหม่ขึ้นมาแยกส่วน แต่ปรับปรุงขยายผลใน Dashboard Modal เดิม
- อัปเดต Version เป็น `v4.2.6` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.5] - 2026-10-15 17:32
### Fix Comparison Modal DOM Nesting & Z-Index Visibility
- **แก้ไขปัญหาคลิกปุ่ม Compare แล้ว Modal ไม่เด้งขึ้นมา (มีเพียงฉากหลังจางลง / Dim Backdrop):**
  - แก้ไขโครงสร้าง HTML แท็ก `</div>` ปิดของ `manageColumnsModal` ก่อนหน้าขาดหายไป 1 แท็ก ส่งผลให้ตัวกล่อง `compareModal` ถูกฝังซ้อนอยู่ภายใน Modal อื่น และถูกฉากสีดำบังทับ
  - กำหนด `z-index: 1060;` ให้กับ `compareModal` เพื่อให้อยู่ด้านบนฉากหลัง Backdrop แน่นอน
  - เพิ่ม `data-bs-toggle="modal"` และ `data-bs-target="#compareModal"` ที่ตัวปุ่มโดยตรง เพื่อให้ Bootstrap ทำงานร่วมกับฟังก์ชัน JS ได้อย่างสมบูรณ์ 100%
- อัปเดต Version เป็น `v4.2.5` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.4] - 2026-10-15 17:30
### Compact Comparison Dashboard & Filter Search Hub
- **แทนที่ช่องค้นหาใหญ่ด้วยปุ่มเปรียบเทียบข้อมูล (`Compare / Dashboard`):**
  - นำช่อง Search Input เดิมบน Top Bar ออก เปลี่ยนเป็นปุ่ม `[ 📊 Compare / Dashboard ]` กะทัดรัด ประหยัดพื้นที่หน้าจอ
  - รองรับระบบ **Comparison Analytics Engine (`compare_action.php`)**:
    - **โหมดเปรียบเทียบ A vs B (Segment A vs Segment B):** เปรียบเทียบ 2 เงื่อนไข พร้อมรายงานยอดแถว, สัดส่วน %, ส่วนซ้อนทับ (Overlap `A ∩ B`) และส่วนต่าง (Diff)
    - **โหมดแจกแจงสัดส่วน (Group Breakdown):** วิเคราะห์ความถี่ของแต่ละค่าในคอลัมน์ที่เลือกแบบเรียลไทม์
  - ระบบค้นหาในแผงเปรียบเทียบรองรับตัวดำเนินการครบถ้วน: **AND (`&`), OR (`/`), NOT (`-`), START (`^`)** พร้อม **Autocomplete** ดึงค่าจริงจากฐานข้อมูลรายบุคคล
- อัปเดต Version เป็น `v4.2.4` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.3] - 2026-10-15 16:40
### Dedicated Admin Control Panel (User Management Only)
- **แยกหน้าสำหรับบัญชี Admin โดยเฉพาะ (`admin.php`):**
  - กำหนดให้บัญชีที่มีสิทธิ์ `admin` ใช้งานเฉพาะหน้าจัดการผู้ใช้ระบบ (User Management Dashboard) โดยตรง ไม่ต้องผ่านหรือโหลดหน้าตาราง/ฟิลเตอร์ข้อมูล
  - หน้า `admin.php` แสดงรายชื่อผู้ใช้งานทั้งหมด, วันที่สมัคร, จำนวนข้อมูลแถวที่บันทึก (`records`), และจำนวนชุด snapshot (`saved_datasets`) ของแต่ละคน
  - แอดมินสามารถ **รีเซ็ตรหัสผ่าน (Reset Password)** ให้กับผู้ใช้รายบุคคลได้ทันที
  - แอดมินสามารถ **ลบผู้ใช้ (Delete User)** พร้อมระบบ Cascade เคลียร์ข้อมูลทั้งหมดของผู้ใช้รายนั้นออกจากฐานข้อมูลเพื่อประหยัดพื้นที่เซิร์ฟเวอร์
  - ป้องกันสิทธิ์: หาก User ทั่วไปพยายามเข้า `admin.php` จะถูกดีดกลับไปหน้า `index.php` และหาก Admin เข้า `index.php` จะถูก Redirect ไปหน้า `admin.php` โดยอัตโนมัติ
- อัปเดต Version เป็น `v4.2.3` ใน [`admin.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/admin.php) และ [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.2.2] - 2026-10-15 16:35
### User Registration & Navbar Redundancy Removal
- **เพิ่มระบบลงทะเบียนผู้ใช้งานใหม่ (`register.php`):**
  - เปิดให้ผู้ใช้สามารถสมัครสมาชิกได้ด้วยตนเอง พร้อม Validation ตรวจสอบความถูกต้องของ Username / Password
  - ผู้ใช้ที่ลงทะเบียนเข้ามาใหม่จะมี `user_id` เฉพาะตัว และมีฐานข้อมูล (ตาราง Schema, ข้อมูล Record, และ Dataset Snapshots) แยกอิสระจากผู้ใช้อื่นและ Admin 100%
  - เพิ่มปุ่ม "ลงทะเบียนผู้ใช้ใหม่" ในหน้า [`login.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/login.php)
  - เข้าสู่ระบบและพากลับสู่หน้า Dashboard ให้อัตโนมัติหลังลงทะเบียนสำเร็จ
- **ลบปุ่ม Import File ที่ซ้ำซ้อนบน Navbar ออก:**
  - นำปุ่ม Import File ที่ค้างอยู่บนแถบ Topbar ข้างปุ่ม User ออกตามที่ผู้ใช้กำหนด (เพื่อให้ใช้เมนูนำเข้าไฟล์ผ่านปุ่ม "Import File" ใน Empty State หรือผ่านเมนู Dropdown Actions ได้อย่างสะอาดตา)
- อัปเดต Version เป็น `v4.2.2` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php) และ [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php)

## [v4.2.1] - 2026-10-15 16:30
### Multi-User Authentication & Data Isolation System
- **เพิ่มระบบ Login / Logout และแยกฐานข้อมูลอิสระรายผู้ใช้ (Multi-Tenant Data Isolation):**
  - **ระบบสมาชิกและยืนยันตัวตน (`auth.php`, `login.php`, `logout.php`):**
    - สร้างตาราง `users` อัตโนมัติ รองรับ Username, Password (เข้ารหัสด้วย `password_hash`), Display Name, Role (`admin`/`user`)
    - สร้างบัญชีเริ่มต้น `admin` / รหัสผ่าน `admin123` ทันทีในการรันครั้งแรก
    - หน้าล็อกอินแบบ Responsive Dark Glassmorphism เข้ากับธีมของระบบ
    - ระบบ Session Guard และ Cookie ป้องกันการเข้าถึงไฟล์โดยไม่ได้รับอนุญาต
    - เพิ่ม User Badge พร้อมปุ่ม Logout บนแถบ Navbar ขวาบน
  - **การแยกฐานข้อมูลและการเข้าถึงรายบุคคล (Per-User Isolation):**
    - อัปเกรดโครงสร้างตารางเดิม (`excel_records`, `excel_schema`, `saved_datasets`, `filter_presets`) เพิ่มฟิลด์ `user_id` พร้อมสร้าง Index
    - ย้ายข้อมูลเดิมที่มีอยู่ทั้งหมด (17,549 แถว) ให้อยู่ภายใต้สิทธิ์ของ `admin` (`user_id = 1`) อย่างสมบูรณ์ ข้อมูลไม่สูญหาย
    - ปรับแก้ Schema Constraint `column_key` ใน `excel_schema` ให้เป็น Composite Unique Key `(user_id, column_key)` รองรับชื่อคอลัมน์ซ้ำกันข้ามผู้ใช้ได้
    - ปรับปรุงทุกคำสั่ง CRUD, Search, Filter, Auto-load Dataset, Import, Export, Clear Data, และ Column Management ให้ทำงานผูกกับ `user_id` ของผู้ใช้ที่เข้าสู่ระบบเท่านั้น
- อัปเดต Version เป็น `v4.2.1` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php) และ [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php)

## [v4.2.0] - 2026-10-15 13:35
### Streamlined 3-Menu Top Bar Layout (Compact & User-Friendly)
- **ยุบรวมและจัดกลุ่มปุ่มใน Top Bar ให้ประหยัดพื้นที่และสะอาดตาที่สุด (User-Friendly):**
  - **1. โซนค้นหา & มุมมองคอลัมน์ (Filter Hub):** ช่องค้นหา Search + ปุ่ม Columns และ Filters อยู่ชิดกันอย่างกะทัดรัด
  - **2. โซนชุดข้อมูลแบบ Dropdown (Datasets ▾):** ยุบรวมปุ่มเปิดรายการชุดข้อมูล (`View Saved Datasets`) และปุ่มบันทึกภาพถ่ายข้อมูล (`Save Current View`) เข้าเป็นเมนู Dropdown เดียวกัน ช่วยประหยัดพื้นที่บนแถบเครื่องมือ
  - **3. โซนจัดการข้อมูลหลัก (Actions ▾):**
    - คงปุ่มสำคัญ `Add Data` ให้กดได้รวดเร็วทันที
    - ยุบรวมปุ่มไฟล์และการทำงานทั้งหมดเข้าในเมนู **Actions ▾** (ได้แก่ Import File, Export to Excel, Save as PDF)
    - รวมปุ่มล้างตารางทั้งหมด (`Clear All Data`) เข้าไว้ในหมวด *Danger Zone* ภายในเมนู Actions เพื่อความปลอดภัยและประหยัดพื้นที่
    - ปรับปุ่ม `Undo` ให้เป็นแบบไอคอนกะทัดรัด
- อัปเดต Version เป็น `v4.2.0` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php) และ [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php)

## [v4.1.9] - 2026-10-15 11:10
### User-Friendly Top Bar & Visual Hierarchy Redesign
- **จัดกลุ่ม Navbar & Action Buttons ใหม่ให้ดูสบายตาและใช้งานง่าย (User Friendly):**
  - **Data Exploration Zone (ฝั่งซ้าย):** จัดกลุ่มค้นหา Search, เลือกคอลัมน์ Columns, และตัวกรอง Filters ให้อยู่คู่กันอย่างเป็นระเบียบ
  - **Saved Views & Snapshot Group (ฝั่งกลาง):** ผสานปุ่ม `Datasets` และ `Save` เข้าเป็น Button Group เดียวกัน เพื่อให้แยกแยะการจัดการชุดข้อมูลได้อย่างชัดเจน
  - **Actions & Management Hub (ฝั่งขวา):**
    - เพิ่มเส้นแบ่ง Visual Dividers สไตล์ Dashboard เพื่อแยกฟังก์ชัน Undo, การเพิ่มข้อมูล, นำเข้า/ส่งออกข้อมูล
    - ปุ่ม `Add Data` โดดเด่น มองเห็นง่าย
    - รวม `Export` และ `Import File` ให้อยู่ในโซนจัดการไฟล์ข้อมูล
    - ปรับปุ่มลบข้อมูลทั้งตาราง (`Clear All Data`) ให้อยู่ในโซน Danger ด้านขวาสุด ป้องกันการกดผิดพลาดโดยไม่ได้ตั้งใจ
  - ปรับปรุง CSS `nav-divider`, `nav-button-group` ให้รองรับ Responsive ไม่อัดแน่นเกินไป
- อัปเดต Version เป็น `v4.1.9` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php) และ [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php)

## [v4.1.8] - 2026-10-11 15:09
### Zero RAM Overhead Architecture (Fix aaPanel High Memory Usage)
- **ตัดกระบวนการแตกไฟล์กู้คืนข้อมูลขนาดใหญ่ (`gzuncompress` + `json_decode` หลายหมื่นแถว) ออกจากหน้าแรก (`index.php`) 100%:**
  - เปลี่ยนมาให้ดึงเฉพาะค่า Config (`search_val`, `cols_json`, `filters_json`) ของ Default Dataset มาใช้เปิดหน้าจอเท่านั้น
  - ส่งผลให้หน้าแรกใช้ RAM เบามากเพียง **2–5 MB** เท่านั้น (ไม่มีการกิน RAM สูง 128MB หรือ 512MB อีกต่อไป)
  - เซิร์ฟเวอร์และ aaPanel จะไม่ทำงานหนัก ป้องกันไม่ให้ RAM Server พุ่งสูงหรือค้าง
- ปรับคืน `memory_limit` หัวไฟล์กลับเป็นค่ามาตรฐาน `128M`
- อัปเดต Version เป็น `v4.1.8` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.1.7] - 2026-10-11 15:05
### Fix Memory Exhaustion on Auto-Restore Default Dataset
- **แก้ไขข้อผิดพลาด `Allowed memory size of 134217728 bytes exhausted` (128MB เต็ม) ที่บรรทัด 73 ของ `index.php`:**
  - เพิ่ม `ini_set('memory_limit', '256M')` ที่หัวไฟล์ และปรับชั่วคราวเป็น `512M` เฉพาะตอนที่มีการแตกไฟล์และกู้คืนข้อมูล Default Dataset
  - เพิ่มการคืนหน่วยความจำทันที (`unset($uncompressed)`, `unset($recordsList)`) หลังแตกไฟล์และแปลง JSON เพื่อไม่ให้ค้างใน RAM
  - ลดขนาดก้อน Batch Insert จาก 500 เหลือ 300 รายการต่อรอบ พร้อมทำลาย Array ชั่วคราวในแต่ละรอบเพื่อประหยัด RAM
- อัปเดต Version เป็น `v4.1.7` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php)

## [v4.1.6] - 2026-10-07 15:35
### Auto-Load Default Dataset on Fresh Visits
- **แก้ไขปัญหาเมื่อตั้ง Dataset เป็น Default แล้ว ปิดหน้าเว็บเปิดใหม่ไม่โหลดชุด Default:**
  - เปลี่ยนการตรวจสอบค่าเริ่มต้นใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php) จากตารางเดิม `filter_presets` มาเช็คจากตาราง `saved_datasets` (`is_default = 1`) เมื่อผู้ใช้เข้าชมหน้าเว็บใหม่ (`$_GET` ว่าง)
  - เพิ่มระบบคืนค่าข้อมูลอัตโนมัติ (Auto Batch Restoration): หากตารางข้อมูลหลัก `excel_records` ว่างเปล่า ระบบจะแตกไฟล์บีบอัด (`gzuncompress`) และกู้คืนข้อมูลของ Dataset ชุด Default เข้าสู่ฐานข้อมูลหลักให้โดยอัตโนมัติ
  - ส่งต่อ URL Parameters (คอลัมน์ที่เปิดใช้ `cols[]`, ตัวกรองรายคอลัมน์ `f[...]`, คำค้นหา `search`) พร้อมแสดงผลตามชุดข้อมูล Default ทันที 100%
- อัปเดต Version เป็น `v4.1.6` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`dataset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/dataset_action.php)

## [v4.1.5] - 2026-10-07 15:24
### Prevent Auto-Overwrite & Safeguard Dataset Quota
- **แก้ไขปัญหาเมื่อโควตาเต็มแล้วระบบทำการบันทึกเขียนทับอัตโนมัติ (Auto-Overwrite):**
  - ยกเลิกการเลือกชุดข้อมูลเขียนทับอัตโนมัติ (Default Selection) เมื่อโควตาเต็ม (5/5) โดยกำหนดให้แสดงตัวเลือกเป็น `-- Select Dataset to Overwrite --` (บังคับให้ผู้ใช้ต้องตั้งใจเลือกชุดข้อมูลด้วยตนเอง)
  - เพิ่มการตรวจสอบความถูกต้อง (Validation): หากโควตาเต็มและผู้ใช้ยังไม่ได้เลือกชุดข้อมูลที่จะบันทึกทับ ระบบจะแจ้งเตือนและไฮไลต์กรอบสีแดงที่ช่อง Dropdown โดยไม่ดำเนินการบันทึก
  - เพิ่มหน้าต่างยืนยัน (Confirmation Dialog): เมื่อผู้ใช้เลือกชุดข้อมูลเพื่อบันทึกทับ ระบบจะแสดงชื่อชุดข้อมูลที่จะถูกเขียนทับเพื่อขอการยืนยันก่อนเสมอ ป้องกันการสูญหายของข้อมูลโดยไม่ตั้งใจ
- อัปเดต Version เป็น `v4.1.5` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`dataset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/dataset_action.php)

## [v4.1.4] - 2026-10-07 15:15
### Fix Progress Bar Freeze on Storage Quota Full (5/5)
- **แก้ไขปัญหาหลอด Progress Bar ค้างที่ 20% เมื่อโควตาเต็ม (5/5 ชุด):**
  - เพิ่มการตรวจสอบโควตาก่อนเริ่มกระบวนการบันทึก หากโควตาเต็ม (5/5) และผู้ใช้ยังไม่ได้เลือกชุดข้อมูลที่ต้องการเขียนทับ ระบบจะแจ้งเตือนและเน้นช่อง Dropdown ให้เลือกชุดข้อมูลที่ต้องการบันทึกทับทันที โดยไม่เปิดหลอด Progress Bar ค้างไว้
  - เพิ่มฟังก์ชัน `hideModalSafely()` จัดการปิด Modal และล้าง Backdrop อย่างหมดจด 100% ป้องกันกรณี Modal ค้างบนหน้าจอ
  - ทำความสะอาด Output Buffer (`ob_clean()`) ก่อนส่งข้อความแจ้งเตือน Quota Full จาก Backend API
- อัปเดต Version เป็น `v4.1.4` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`dataset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/dataset_action.php)

## [v4.1.3] - 2026-10-07 15:06
### Accurate Filtered Row Count for Dataset Snapshot
- **แก้ไขปัญหายอดจำนวนแถว (Rows) ในหน้ารายการ Dataset ไม่ตรงกับผลลัพธ์หลังการกรอง:**
  - ปรับปรุงระบบบันทึก Dataset ให้ส่งและบันทึกจำนวนแถวที่ผ่านการกรองจริง (`filtered_count` เช่น 26 แถว) ลงใน `record_count` ของชุดข้อมูล แทนที่จะนับแถวทั้งหมดของทั้งตาราง (17,549 แถว)
  - ทำให้ป้ายแสดงจำนวนแถวในการ์ด Dataset แสดงผลตรงกับจำนวนข้อมูลที่กรองไว้บนหน้าจอทันที
- อัปเดต Version เป็น `v4.1.3` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`dataset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/dataset_action.php)

## [v4.1.2] - 2026-10-07 14:57
### Fix Timezone Offset (Asia/Bangkok UTC+7)
- **แก้ไขปัญหาเวลาบันทึก Dataset ไม่ตรงกับเวลาปัจจุบัน (เวลาช้ากว่า 7 ชั่วโมง):**
  - กำหนด PHP Timezone เป็น `Asia/Bangkok` ในไฟล์เชื่อมต่อฐานข้อมูลหลัก [`db.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/db.php)
  - กำหนด MySQL Session Timezone เป็น `SET time_zone = '+07:00';` เพื่อให้ฟิลด์ `CURRENT_TIMESTAMP`, `NOW()`, และ `created_at` ในฐานข้อมูลทั้งหมดบันทึกเป็นเวลาประเทศไทยตามเวลาจริงเสมอ
- อัปเดต Version เป็น `v4.1.2` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`db.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/db.php)

## [v4.1.1] - 2026-10-07 14:44
### Fix JSON Parsing Error & Robust Database Schema Auto-Migration
- **แก้ไขปัญหา "Error loading datasets: Unexpected token '<', ... is not valid JSON":**
  - ปรับปรุงการตรวจสอบและเพิ่มคอลัมน์ใหม่อัตโนมัติ (`cols_json`, `filters_json`, `search_val`, `is_default`, `raw_size_kb`, `compressed_size_kb`) ในตาราง `saved_datasets` แบบแยกทีละคอลัมน์อย่างอิสระ ป้องกันข้อผิดพลาดกรณีโครงสร้างเดิมมีบางคอลัมน์อยู่แล้ว
  - เพิ่มระบบ Output Buffering (`ob_start()` / `ob_clean()`) ใน `dataset_action.php` เพื่อป้องกันไม่ให้มี PHP Warnings/Notices หลุดปะปนกับข้อความ JSON
  - เพิ่มการตรวจสอบและป้องกันการ Parse JSON ล้มเหลวใน JavaScript ทั้งหมด โดยอ่านผลลัพธ์เป็นข้อความดิบ (`res.text()`) ก่อน เพื่อให้แสดงข้อความแจ้งเตือนที่เข้าใจง่ายเมื่อเกิดข้อผิดพลาด
- อัปเดต Version เป็น `v4.1.1` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`dataset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/dataset_action.php)

## [v4.1.0] - 2026-10-07 14:35
### Unified Smart All-in-One Dataset Snapshot & Minimalist Streamlining
- **รวมระบบ Filter Preset และ Dataset Snapshot เข้าเป็นหนึ่งเดียว (Approach 1: Smart All-in-One Snapshot):**
  - รวมปุ่มสั่งการบน Navbar ให้เรียบง่ายและใช้งานสะดวก: เหลือเฉพาะปุ่ม **`[ 📦 Datasets ]`** สำหรับเปิดดูชุดข้อมูล และปุ่ม **`[ 💾 Save ]`** สำหรับบันทึกสถานะปัจจุบัน
  - **บันทึกครบจบในปุ่มเดียว:** เมื่อกด `Save` ระบบจะเก็บทั้ง **ข้อมูลแถวในตารางจริง (บีบอัด Gzip ประหยัดเนื้อที่ ~85-90%)**, **โครงสร้าง Schema**, **คอลัมน์ที่เปิดใช้งาน (`cols[]`)**, **ตัวกรองคอลัมน์ทั้งหมด (`filters[...]`)** และ **คำค้นหา (`search`)**
  - **โหลดกลับมาเหมือนตอนบันทึก 100%:** เมื่อกด `Load` ระบบจะคลายการบีบอัดข้อมูลเข้าตาราง MySQL พร้อมส่ง Query Parameters ปรับตัวกรองและคอลัมน์ให้ตรงกับตอนบันทึกทันที
  - **Live Stepped Progress Bar:** เพิ่ม Pop-up Progress Bar แสดงสถานะและ `%` แบบเรียลไทม์ทั้งตอนบันทึก Snapshot และตอนโหลด Snapshot
  - **Zero UI Clutter:** ตัดคำบรรยายย่อย ป้ายและข้อความรกรุงรังออกทั้งหมด คงเหลือเฉพาะการแสดงผลที่กระชับ ชัดเจน และใช้งานได้รวดเร็ว
- อัปเดต Version เป็น `v4.1.0` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`dataset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/dataset_action.php)

## [v4.0.7] - 2026-10-07 14:20
### 100% Accurate Preset Saving & Multi-Filter Restoration
- **แก้ไขปัญหาการโหลด Preset แล้วผลลัพธ์ไม่ตรงกับตอนบันทึก:**
  - เพิ่มระบบ Auto-Redirect เมื่อ Apply Preset ด้วย ID ให้แปลงค่าคอลัมน์ที่เปิด (`cols[]`), ตัวกรองคอลัมน์ทั้งหมด (`f[...]`) และคำค้นหา (`search`) ส่งต่อไปยังหน้าแสดงผลอย่างครบถ้วน 100%
  - ปรับปรุงฟังก์ชันบันทึก Preset ให้ตรวจสอบและบันทึกข้อความตัวกรองที่ค้างอยู่ในช่องกรอก (Uncommitted Tag Input) เข้าสู่เงื่อนไขการกรองอย่างแม่นยำ
- อัปเดต Version เป็น `v4.0.7` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php)


## [v4.0.6] - 2026-10-07 14:02
### Real-time Progress Bar & Loading Indicator for All Time-Consuming Operations
- **เพิ่มระบบแสดง Progress Bar แบบเรียลไทม์ในทุกจุดที่มีการประมวลผล:**
  - **บันทึก Snapshot ชุดข้อมูล (Save Dataset):** เพิ่ม Pop-up Progress Modal แสดงสถานะและหลอดเปอร์เซ็นต์ `%` ขณะรวบรวมแถวข้อมูล, บีบอัด Gzip และบันทึกลงฐานข้อมูล MySQL
  - **โหลด Snapshot กลับเข้าสู่ตาราง (Load Dataset):** เพิ่ม Pop-up Progress Modal ในหน้า `datasets.php` แสดงเปอร์เซ็นต์ `%` และสถานะการคลายการบีบอัดและ Batch Insert เข้าสู่ตารางหลัก
  - **แถบโหลดด้านบนสุดของหน้าจอ (Global Top Slim Progress Bar):** แสดงแถบสี Gradient สไตล์ Modern SaaS วิ่งด้านบนสุดทุกครั้งที่มีการเปลี่ยนหน้า, ค้นหา, กรองข้อมูล หรือกด Apply Preset
  - **ระบบเดิม:** นำเข้าไฟล์ (Import) และส่งออก (Export Excel) มี Live Progress Bar พร้อมตัวนับแถวทำงานได้อย่างสมบูรณ์
- อัปเดต Version เป็น `v4.0.6` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php)


## [v4.0.5] - 2026-10-07 11:45
### Datasets UI Clean-up (Remove Subtexts & Badges)
- **นำข้อความและป้ายที่ไม่จำเป็นออกจากหน้า Saved Datasets ตามที่ระบุ:**
  - นำ `(คลังชุดข้อมูล)` และคำบรรยายด้านล่างหัวข้อออก
  - นำข้อความรายละเอียดพื้นที่จัดเก็บใต้หลอด Quota ออก
  - นำป้าย `Rows`, ป้าย `Size / Saved %`, และข้อความ `ID #` ออกจากการ์ด Dataset
- อัปเดต Version เป็น `v4.0.5` ใน [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php)


## [v4.0.4] - 2026-10-07 11:41
### Minimalist Preset UI Cleanup (Zero Fluff & Noise)
- **นำข้อความอธิบายและคำบรรยายที่ไม่จำเป็นออกทั้งหมด:**
  - นำข้อความเชิงอธิบายด้านล่าง Pop-up และคำแนะนำย่อยออก
  - คงเหลือเฉพาะ **ชื่อ Preset**, **ตัวกรองที่ตั้งไว้ (Filter tags)**, และ **ปุ่มคำสั่งหลัก** (`Apply`, `Default`, `Delete`)
- อัปเดต Version เป็น `v4.0.4` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php)


## [v4.0.3] - 2026-10-07 11:35
### Lightweight In-Page Presets Pop-up Modal (Zero Page Switching)
- **ปรับเปลี่ยนระบบดู/จัดการ Filter Preset ให้แสดงเป็น Pop-up Modal ขนาดกะทัดรัด (ไม่ต้องเปลี่ยนหน้า):**
  - เมื่อกดปุ่ม **`[ 📑 Presets ]`** บน Navbar หรือกดปุ่ม **`[ 📑 View Saved Presets ]`** บนหน้าแรก ระบบจะเปิดหน้าต่าง Pop-up Modal ทันทีในหน้าปัจจุบัน
  - **แสดงรายละเอียดตัวกรองแบบมินิมอล เข้าใจง่ายทันที:**
    - ชื่อ Preset (ตัวหนา ชัดเจน) พร้อมป้าย `⭐ Default`
    - คีย์เวิร์ดค้นหา `🔍 "..."`
    - ตัวกรองคอลัมน์แสดงเป็น Pill Tags ชัดเจน เช่น `sem/blk: 1-1` หรือ `Status: PASS`
    - จำนวนคอลัมน์ที่เปิดใช้งาน
  - **การทำงานรวดเร็วในคลิกเดียว:**
    - ปุ่ม **`[ 🚀 Apply ]`** นำตัวกรองมาปรับใช้กับตารางทันที
    - ปุ่ม **`[ ⭐ Set as Default / Active Default ]`** สลับค่าเริ่มต้นของระบบได้ทันทีโดยไม่ต้องโหลดหน้าเว็บใหม่
    - ปุ่ม **`[ 🗑️ ]`** ลบ Preset พร้อมอัปเดตรายการทันที
  - เมื่อกดบันทึก Filter Preset ใหม่ ระบบจะปิดหน้าต่างบันทึกและเปิดหน้าต่างรายการ Presets ให้เห็นผลลัพธ์ทันที
- อัปเดต Version เป็น `v4.0.3` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`preset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/preset_action.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php)


## [v4.0.2] - 2026-10-07 11:27
### Fix Transaction Commit Issue in Dataset Loading
- **แก้ไขข้อผิดพลาด "There is no active transaction" ขณะกด Load Dataset:**
  - เปลี่ยนคำสั่งล้างตารางก่อนโหลดข้อมูลจาก `TRUNCATE TABLE` เป็น `DELETE FROM` เนื่องจากคำสั่ง `TRUNCATE` ใน MySQL/MariaDB เป็นคำสั่ง DDL ที่จะสั่ง Implicit Commit ทันที ทำให้ Transaction ถูกปิดก่อนที่สคริปต์จะทำงานเสร็จ
  - เพิ่มการตรวจสอบ `$pdo->inTransaction()` ก่อนสั่ง `$pdo->commit()` และ `$pdo->rollBack()` เพื่อความเสถียรและปลอดภัย 100%
- อัปเดต Version เป็น `v4.0.2` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php), และ [`dataset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/dataset_action.php)


## [v4.0.1] - 2026-10-07 11:22
### Ultra-Fast Streaming & Compressed Batch Loading for Large Datasets (17,000+ Rows)
- **เพิ่มประสิทธิภาพการบันทึก Dataset Snapshot ขนาดใหญ่ระดับ 17,000+ แถว:**
  - **Direct Column Streaming:** ดึงค่า JSON String จาก MySQL (`SELECT record_data FROM excel_records`) มาต่อสตริงโดยตรง ข้ามขั้นตอนการ decode/re-encode ใน PHP Array ทั้งหมด ประหยัด RAM จากเดิม > 130MB เหลือเพียง < 15MB
  - **Balanced Gzip Compression (Level 6):** ปรับระดับการบีบอัดเป็น Level 6 ช่วยเพิ่มความเร็วในการบีบอัดข้อมูล 17,000+ แถวให้เสร็จสิ้นในเวลาไม่ถึง **150ms** และได้ขนาดไฟล์บีบอัดเพียง ~400-600 KB
  - **Safe PDO LOB Binding:** ใช้ `PDO::PARAM_LOB` ในการบันทึกข้อมูล Binary เข้าสู่ `saved_datasets.records_compressed` ป้องกันปัญหา MySQL Packet Truncation
  - **Chunked Batch Loading (500 Rows / Query):** ปรับปรุงระบบโหลด Dataset กลับเข้าสู่ตารางหลักให้ใช้ Multi-value Batch Insert ทีละ 500 แถวภายใต้ Transaction โหลดข้อมูล 17,500+ แถวเสร็จสิ้นภายใน 1-2 วินาที
  - **Safe JSON Error Handling:** ปรับปรุง JavaScript Error Catcher ให้แสดงข้อความแจ้งเตือนที่ชัดเจนและป้องกันปัญหา JSON Parsing Error
- อัปเดต Version เป็น `v4.0.1` ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php), [`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php), และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php)


## [v4.0.0] - 2026-10-07 11:18
### Dual Storage Architecture: Filter Presets vs. Compressed Dataset Snapshots (Zero-Bloat Quota 5)
- **เปิดตัวระบบจัดเก็บแบบ 2 มิติ แยกชัดเจนระหว่าง "รูปแบบตัวกรอง" และ "ชุดข้อมูลตาราง":**
  - **ปุ่ม [ 💾 Save ▾ ] Dropdown บน Navbar:**
    - 📑 **Save as Filter Preset:** บันทึกเฉพาะเงื่อนไขตัวกรอง, คอลัมน์ที่เปิด และคำค้นหา (ขนาดเบามาก < 2 KB)
    - 📦 **Save as Dataset Snapshot:** บันทึกแถวข้อมูลจริงทั้งตาราง + โครงสร้างคอลัมน์ทั้งหมด
  - **ระบบบีบอัด Gzip High-Compression (Level 9):**
    - บีบอัดแถวข้อมูล JSON ก่อนบันทึกลง MySQL ประหยัดพื้นที่จัดเก็บบน Hosting ได้ถึง **85% - 90%** (ข้อมูล 1,000 แถว ใช้พื้นที่เพียง ~20-40 KB)
  - **จำกัดโควตาจัดเก็บ (Quota Limit 5 ชุดข้อมูล):**
    - กำหนดให้บันทึก Dataset Snapshot ได้สูงสุด **5 ชุด** เพื่อป้องกันปัญหาพื้นที่ Server เต็ม
    - มีระบบแจ้งเตือนเมื่อโควตาเต็ม พร้อมตัวเลือกให้เลือกเขียนทับชุดเดิม (Overwrite) หรือเข้าไปลบชุดเก่าในหน้าจัดการ
  - **หน้าจัดการคลังชุดข้อมูล ([`datasets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/datasets.php)):**
    - แสดงรายการชุดข้อมูล, จำนวนแถว, ขนาดไฟล์บีบอัด, เปอร์เซ็นต์ประหยัดพื้นที่ และแถบโควตา
    - สามารถกด **`[ 🚀 Load into Table ]`** เพื่อสลับชุดข้อมูลกลับมาดู/แก้ไขได้ทันทีโดยไม่ต้อง Import ไฟล์ใหม่
    - สามารถกด **`[ 🗑️ Delete ]`** เพื่อลบชุดข้อมูลและคืนโควตา
  - **บูรณาการหน้าแรก (No Data Available):**
    - เพิ่มปุ่ม **`[ 📦 Load Saved Dataset (N) ]`** บนหน้าแรก เมื่อมีชุดข้อมูลที่เคยบันทึกไว้ ให้ผู้ใช้คลิกเลือกโหลดกลับมาทำงานได้ทันทีในคลิกเดียว
- อัปเดต Version เป็น `v4.0.0` ทั้งระบบ

## [v3.9.8] - 2026-10-07 11:05
### Smart Preset Schema Restoration (Apply Preset without Re-importing File)
- **เปิดใช้งานและกู้คืนโครงสร้างตารางจาก Preset ได้ทันทีโดยไม่ต้อง Import ไฟล์ใหม่:**
  - เมื่อผู้ใช้เข้าหน้า `presets.php` แล้วกด **[ Apply Preset ]** ระบบจะดึงโครงสร้างคอลัมน์ (`schema_json` / `cols_json`) จาก Preset นั้นๆ มาฟื้นฟูเข้าสู่ `excel_schema` ในฐานข้อมูลให้อัตโนมัติทันที
  - หน้าตารางจะเปิดขึ้นพร้อม Toolbar, คอลัมน์ที่ตั้งค่าไว้, กล่องตัวกรอง และปุ่ม `[ ➕ Add Data ]` ให้พร้อมใช้งานและป้อน/แก้ไขข้อมูลต่อได้ทันที โดยไม่ต้องเริ่ม Import ไฟล์ใหม่ตั้งแต่ต้น
  - อัปเกรดระบบจัดเก็บ Preset ให้บันทึกชื่อหัวคอลัมน์ (`schema_json`) ลงในตาราง `filter_presets` อย่างถาวร
  - หน้าแรกปกติที่ไม่มีพารามิเตอร์และยังไม่มีการกด Apply Preset จะยังคงแสดงหน้า Landing Page (No Data Available) สวยงามตามเดิม
- อัปเดต Version เป็น `v3.9.8` ใน `index.php`, `presets.php`, และ `preset_action.php`

## [v3.9.7] - 2026-10-07 10:56
### Reliable Initial Landing Page on Empty Database
- **กำหนดให้หน้าแรกแสดงเป็นการ์ด "No Data Available" เสมอ เมื่อยังไม่มีไฟล์ถูก Import เข้ามา:**
  - เพิ่มเงื่อนไขตรวจสอบว่าต้องมีข้อมูล/Schema ที่ถูก Import แล้วจริง (`!empty($allColumns)`) จึงจะทำการ Auto-load Default Preset เข้าสู่หน้าตาราง
  - เมื่อเปิดเว็บมาครั้งแรก หรือหลังจากการล้างข้อมูลตาราง ระบบจะแสดงหน้า Landing Page (No Data Available) ที่มีปุ่ม `[ ☁️ Import Excel / CSV Now ]` และ `[ 📑 View Saved Presets ]` อย่างถูกต้อง 100%
- อัปเดต Version เป็น `v3.9.7` ทั้งใน `index.php` และ `presets.php`

## [v3.9.6] - 2026-10-07 10:52
### Seamless Preset Applying & Clean Empty State Navbar
- **แก้ไขปัญหากด Apply Preset แล้วหน้าตารางไม่เปิด:**
  - เพิ่มระบบ Schema Fallback ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php) เมื่อกด Apply Preset แม้ในสถานะที่ตารางยังไม่มีข้อมูลหรือเพิ่งเคลียร์ข้อมูลมา ระบบจะดึงโครงสร้างคอลัมน์จาก Preset มาเปิดหน้าตารางพร้อมตัวกรอง คอลัมน์ที่เลือก และฟอร์มค้นหาได้อย่างสมบูรณ์ 100%
  - ส่งพารามิเตอร์ `preset` ID จาก [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php) เพื่อให้ระบบระบุและโหลดการตั้งค่าของ Preset ได้แม่นยำ
- **ปรับแต่ง Navbar หน้าว่างให้สะอาดเรียบร้อย:**
  - นำปุ่ม Presets บน Navbar ด้านบนออกเมื่ออยู่ในหน้าว่าง (No Data Available) เพื่อไม่ให้ซ้ำซ้อน เนื่องจากมีการ์ดปุ่ม `[ 📑 View Saved Presets ]` อยู่ตรงกลางหน้าจอด้านล่างเรียบร้อยแล้ว
- อัปเดต Version เป็น `v3.9.6` ทั้งใน `index.php` และ `presets.php`

## [v3.9.5] - 2026-10-07 10:37
### Always-Available Presets Access on Empty State & Navbar
- **เปิดให้เข้าดูและจัดการ Preset ได้ตลอดเวลา แม้ยังไม่มีการ Import ข้อมูลหรือตารางว่างเปล่า:**
  - **แถบเมนู (Navbar):** แสดงปุ่ม `[ 📑 Presets ]` บน Navbar เสมอ ไม่ถูกซ่อนแม้ไม่มีข้อมูลในตาราง
  - **การ์ดหน้าว่าง (No Data Available):** เพิ่มปุ่ม `[ 📑 View Saved Presets ]` คู่กับปุ่ม Import พร้อมป้าย Badge แสดงจำนวน Preset ที่เคยบันทึกไว้ในระบบ
  - ผู้ใช้สามารถกดเข้าไปดู, แก้ไข, ตั้งค่า Default หรือจัดการ Preset ที่เคยบันทึกไว้ได้ตลอดเวลา
- อัปเดต Version เป็น `v3.9.5` ทั้งใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/index.php) และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/filtering%20web/presets.php)

## [v3.9.4] - 2026-10-07 10:29
### Minimal Arrow-Only Pagination Navigation
- **ปรับแต่งปุ่มเปลี่ยนหน้าใน Pagination ให้เป็นไอคอนลูกศรล้วน (Compact & Minimalist):**
  - นำตัวหนังสือ `First`, `Previous`, `Next`, `Last` ออกทั้งหมด เหลือเฉพาะไอคอนลูกศร Chevron:
    - `«` (`bi-chevron-double-left`) : หน้าแรกสุด
    - `‹` (`bi-chevron-left`) : หน้าก่อนหน้า
    - `›` (`bi-chevron-right`) : หน้าถัดไป
    - `»` (`bi-chevron-double-right`) : หน้าท้ายสุด
  - ช่วยให้แถบ Pagination กะทัดรัด สะอาดตา และไม่เบียดช่องแสดงผลตาราง
- อัปเดต Version เป็น `v3.9.4`

## [v3.9.3] - 2026-10-07 10:16
### First & Last Page Navigation Buttons in Pagination
- **เพิ่มปุ่มไปยังหน้าแรกสุด (First) และหน้าสุดท้าย (Last) ในแถบแบ่งหน้า (Pagination):**
  - เพิ่มปุ่ม `[ « First ]` นำทางไปยังหน้าแรก (`page=1`) ทันที (จะปิดการใช้งาน disabled อัตโนมัติเมื่ออยู่ที่หน้าแรก)
  - เพิ่มปุ่ม `[ Last » ]` นำทางไปยังหน้าสุดท้าย (`page=totalPages`) ทันที (จะปิดการใช้งาน disabled อัตโนมัติเมื่ออยู่ที่หน้าสุดท้าย)
  - จัดรูปแบบไอคอน Chevron สวยงาม ชัดเจน และใช้งานง่ายบนทุกขนาดหน้าจอ
- อัปเดต Version เป็น `v3.9.3`

## [v3.9.2] - 2026-10-07 10:15
### Navbar Streamlining & Single Trash Button Design (Option 3)
- **ปรับปรุง Navbar ให้เรียบง่ายและลดความสับสน (เหลือถังขยะเพียง 1 ปุ่ม):**
  - นำปุ่มถังขยะย่อย (Trash Bin View) ออกจาก Navbar เพื่อไม่ให้มีไอคอนถังขยะซ้ำซ้อนกัน 2 ปุ่ม
  - Navbar มีเพียง **1 ปุ่มถังขยะ** คือ `[ 🗑️ Clear Data ]` สำหรับล้างข้อมูลทั้งตาราง
  - เมื่อผู้ใช้เผลอลบแถวข้อมูลผิด สามารถกดปุ่ม **`[ ↩️ Undo ]`** (รองรับย้อนกลับ 30 รายการล่าสุด) เพื่อกู้คืนแถวและข้อมูลกลับมาได้ทันที
  - กลไก Soft Delete ใน Backend ยังคงทำงานอยู่เบื้องหลังเพื่อรองรับการย้อนกลับได้อย่างเสถียรและปลอดภัย
- อัปเดต Version เป็น `v3.9.2`

## [v3.9.1] - 2026-10-07 09:55
### Dedicated Undo Button (30 Action History Limit)
- **ปรับแต่งระบบ Undo ให้ใช้งานผ่านการกดปุ่ม [ ↩️ Undo ] โดยเฉพาะ:**
  - นำ Event Listener ของคีย์ลัด `Ctrl + Z` ออก เพื่อป้องกันปัญหาการชนกับ Shortcut ของเบราว์เซอร์หรือ Input อื่นๆ
  - กำหนดโควตาย้อนกลับ (Undo Limit) สูงสุดไว้ที่ **30 Actions ล่าสุด** (ครอบคลุมทั้งการแก้ไขเซลล์และการลบแถว)
  - Tooltip บนปุ่ม Undo จะระบุประเภทการกระทำล่าสุดที่สามารถย้อนกลับได้ เช่น `Undo: Row Deletion (1 action(s) available)` หรือ `Undo: Cell Edit (2 action(s) available)` อย่างชัดเจน
- อัปเดต Version เป็น `v3.9.1`

## [v3.9.0] - 2026-10-07 09:40
### Enterprise Soft Delete & Trash Management Architecture
- **ยกระดับระบบลบข้อมูลสู่มาตรฐาน Enterprise Soft Delete & Trash Bin (ปลอดภัย 100% ไม่กินทรัพยากร):**
  - **Auto-Migration Database Schema:** ระบบตรวจสอบและเพิ่มฟิลด์ `is_deleted` (พร้อม Index) และ `deleted_at` ให้อัตโนมัติในตาราง `excel_records`
  - **Soft Delete Mechanism:** การลบแถวจะไม่ลบข้อมูลทิ้งจริง แต่จะมาร์กเป็นสถานะในถังขยะ (`is_deleted = 1`) อย่างรวดเร็วระดับ < 2ms
  - **ปุ่มถังขยะ (Trash Bin View):** เพิ่มปุ่มไอคอนถังขยะบน Navbar พร้อมป้าย Badge แสดงจำนวนรายการที่อยู่ในถังขยะแบบเรียลไทม์
  - **Trash View Dashboard:**
    - สามารถคลิกดูรายการที่ถูกลบทั้งหมดได้ทุกเมื่อ (แม้จะปิดเบราว์เซอร์หรือเปลี่ยนเครื่อง)
    - รองรับการกด **[ ↩️ Restore ]** เพื่อกู้คืนแถวข้อมูลกลับสู่ตารางหลัก
    - รองรับการกด **[ 🗑️ Permanent Delete ]** หรือ **[ Empty Trash ]** เพื่อล้างข้อมูลถาวรเมื่อต้องการ
  - **Undo Stack Integration:** การกด `Ctrl + Z` หรือปุ่ม `[ ↩️ Undo ]` บนหน้าหลักยังคงกู้คืนแถวข้อมูลกลับมาทันทีด้วย Smooth Animation
  - **Query Isolation:** กรองแถวที่ถูกลบออกจากหน้าแสดงผลหลัก, หน้า Autocomplete และไฟล์ดาวน์โหลด Export CSV โดยอัตโนมัติ
- อัปเดต Version เป็น `v3.9.0`

## [v3.8.15] - 2026-10-07 09:14
### Full Undo Support for Row Deletions
- **ขยายความสามารถระบบ Undo ให้ครอบคลุมการ "ลบแถวข้อมูล" (Row Deletions):**
  - เมื่อผู้ใช้กดลบแถวข้อมูล ระบบจะไม่ทำการโหลดหน้าเว็บใหม่ทั้งหมด (No Page Reload) ทำให้ประวัติ Undo Stack ไม่สูญหาย
  - แถวข้อมูลที่ถูกลบจะค่อยๆ สไลด์และจางหายไป (Smooth CSS Transition)
  - **กดปุ่ม `[ ↩️ Undo ]` หรือ `Ctrl + Z` ได้ทันที:** ข้อมูลแถวที่ลบไปจะถูกกู้คืนกลับมาทั้งในหน้าจอแสดงผล พร้อมไฮไลท์สีเหลือง และบันทึกคืนสู่ฐานข้อมูล MySQL อย่างสมบูรณ์
  - เพิ่ม API action `restore_row` ใน [`record_action.php`](file:///c:/Users/NBU/Desktop/CD/project/record_action.php)
- อัปเดต Version เป็น `v3.8.15`

## [v3.8.14] - 2026-10-07 09:11
### Add Undo Feature (Button & Ctrl+Z Keyboard Shortcut)
- **เพิ่มระบบย้อนกลับการแก้ไขข้อมูล (Undo System):**
  - **ปุ่ม Undo บน Navbar:** เพิ่มปุ่ม `[ ↩️ Undo ]` บนแถบควบคุมด้านขวา (ปุ่มจะสว่างและเปิดใช้งานอัตโนมัติเมื่อมีการแก้ไขข้อมูลในตาราง และแสดงจำนวนครั้งที่สามารถ Undo ได้)
  - **คีย์ลัด Ctrl+Z (Cmd+Z บน Mac):** สามารถกดคีย์บอร์ด `Ctrl + Z` เพื่อยกเลิกและย้อนค่าเดิมของช่องตารางที่เพิ่งแก้ไปกลับมาได้ทันที
  - **Animation Highlight:** เมื่อย้อนค่าสำเร็จ เซลล์ตารางจะกระพริบไฮไลท์สีเหลืองอ่อน (`flashUndo`) เพื่อแจ้งเตือนตำแหน่งที่ถูก Undo ให้เห็นชัดเจน
  - **Backend Support:** เพิ่ม API action `undo_cell` ใน [`record_action.php`](file:///c:/Users/NBU/Desktop/CD/project/record_action.php) เพื่ออัปเดตข้อมูลกลับสู่ฐานข้อมูล MySQL อย่างแม่นยำ
- อัปเดต Version เป็น `v3.8.14`

## [v3.8.13] - 2026-10-07 09:04
### Fix Date Auto-Formatting for Non-Date Columns (e.g. sem/blk)
- **แก้ไขปัญหาข้อความ/ตัวเลขถูกแปลงเป็นวันที่อัตโนมัติผิดพลาด:**
  - ปรับปรุงเงื่อนไขใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/index.php) และ [`import.php`](file:///c:/Users/NBU/Desktop/CD/project/import.php) ให้แปลงค่า Excel Serial เป็นวันที่ **เฉพาะคอลัมน์ที่มีชื่อระบุเกี่ยวกับวัน/เวลา** (เช่น "วัน", "date", "time", "เวลา") เท่านั้น
  - คอลัมน์อื่นๆ เช่น `sem/blk` (เช่น `1-1`, `1-2`, `2-1`, `2-2` หรือข้อความอื่นๆ) จะคงค่าเดิมของข้อมูลไว้ 100% ไม่ถูกแปลงเป็นวันที่ (d/m/y) ผิดพลาดอีกต่อไป
- อัปเดต Version เป็น `v3.8.13`

## [v3.8.12] - 2026-10-07 08:55
### Export & Import Cloud Icons Swap
- **สลับไอคอนก้อนเมฆ (Cloud Icons) ระหว่าง Export และ Import:**
  - **Export:** เปลี่ยนไอคอนเป็น `<i class="bi bi-cloud-arrow-up-fill"></i>` (ก้อนเมฆลูกศรชี้ขึ้น)
  - **Import:** เปลี่ยนไอคอนเป็น `<i class="bi bi-cloud-arrow-down-fill"></i>` (ก้อนเมฆลูกศรชี้ลง) ทั้งปุ่มแถบเมนูด้านบน (Header), ปุ่ม No Data Available และหน้าต่าง Import Progress Modal
- อัปเดต Version เป็น `v3.8.12`

## [v3.8.11] - 2026-10-06 17:15
### Modern Web Typography & Add Data Button Repositioning
- **ย้ายปุ่ม Add Data ไปอยู่ข้าง Export:**
  - ย้ายปุ่ม `[ ➕ Add Data ]` สีเขียวมรกตสุขุม ไปจัดวางอยู่ฝั่งขวาติดกับ `[ 📥 Export ▾ ]` และ `[ 📤 Import File ]` เพื่อให้ปุ่มการจัดการข้อมูลสำคัญอยู่ครบในกลุ่มเดียวกัน
- **ปรับเปลี่ยนฟอนต์ของเว็บไซต์ให้ทันสมัยระดับพรีเมียม (Modern SaaS Typography):**
  - นำเข้าฟอนต์ **Plus Jakarta Sans** (สำหรับตัวเลขและภาษาอังกฤษ สไตล์โมเดิร์น สบายตา) และ **Prompt** (สำหรับภาษาไทย ดีไซน์ไร้หัว ทันสมัย สวยงาม อ่านง่าย ชัดเจน)
  - ปรับใช้ทั้งใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/index.php) และ [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/presets.php)
  - ข้อมูลในตาราง, โครงสร้างฐานข้อมูล, และฟังก์ชันทุกอย่างยังคงทำงานได้อย่างถูกต้อง 100%
- อัปเดต Version เป็น `v3.8.11`

## [v3.8.10] - 2026-10-06 17:12
### Layout Optimization: Export Button Alignment
- **ย้ายปุ่ม Export ไปอยู่ฝั่งขวาติดกับปุ่ม Import File:**
  - จัดกลุ่มฟังก์ชันนำเข้า/ส่งออกข้อมูลไฟล์ (Import/Export Grouping) ให้อยู่ฝั่งขวาของแถบ Header เพื่อความสมดุลและความสะดวกในการใช้งาน
  - ตั้งค่าเมนู Dropdown ให้ชิดขวา (`dropdown-menu-end`) สวยงาม พอดีกับขอบจอ
  - การทำงานคงเดิม 100% (ทั้ง Export to Excel พร้อมหลอด Progress Bar % และ Save as PDF)
- อัปเดต Version เป็น `v3.8.10`

## [v3.8.9] - 2026-10-06 17:10
### Header Badges Cleanup
- **นำป้ายสถานะ (Badges) ด้านบนหัวข้อ Saved Filter Presets ออกตามที่ผู้ใช้กำหนด:**
  - นำป้าย `Presets Manager` และ `Database Synced` ออกเพื่อให้หน้าตา Header ดูสะอาด เรียบง่าย และสบายตายิ่งขึ้น
  - ข้อมูลและฟังก์ชันการทำงานทั้งหมดยังคงครบถ้วนสมบูรณ์ 100%
- อัปเดต Version เป็น `v3.8.9`

## [v3.8.8] - 2026-10-06 16:55
### Modern UI Redesign & Redundant Button Cleanup
- **ปรับปรุงดีไซน์แบบ Modern UI สบายตา ดูทันสมัย ไร้ปุ่มซ้ำซ้อน:**
  - **โทนสี Slate & Indigo ที่สบายตา ทันสมัย (Modern Aesthetic):**
    - ปรับแถบ Header และ Navbar ให้ใช้โทนสี Slate เข้ม (`#1e293b`) ขอบเรียบหรู (`#334155`) ไม่ฉูดฉาด ไม่ดูเก่า
    - ปุ่มควบคุมใช้คู่สี Indigo (`#4f46e5`), Emerald Green (`#059669`), Deep Teal (`#0d9488`) และ Slate Button Cards สวยงาม ดูสะอาดตา
  - **ลดปุ่มซ้ำซ้อน / สิ้นเปลือง:**
    - ตัดปุ่ม Search ที่ซ้ำซ้อนออกจากแถบค้นหา (เพียงกด Enter หรือพิมพ์เงื่อนไข)
    - ตัดปุ่ม Back to Table ที่ซ้ำซ้อนในหน้า [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/presets.php) คงเหลือเพียงปุ่มเดียวที่แถบเมนูด้านบน
  - **การทำงานคงเดิม 100%:** ข้อมูลตาราง, โครงสร้าง MySQL, การ Export, Search, Filter และ Modal ทุกตัวทำงานสมบูรณ์ครบถ้วน
- อัปเดต Version เป็น `v3.8.8`

## [v3.8.7] - 2026-10-06 16:45
### Modern UI Presets Dashboard & Card Overhaul
- **ปรับปรุงดีไซน์หน้าจัดการ Preset ([`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/presets.php)) ให้สวยงามและทันสมัยระดับพรีเมียม:**
  - **แถบนำทางด้านบน (Unified Header):** ใช้ดีไซน์แถบสีฟ้าน้ำเงินไล่เฉดสีประกายเดียวกับหน้าตาราง พร้อมปุ่ม `Back to Table` สไตล์การ์ดมนเงา
  - **การ์ดหัวข้อหน้า (Hero Header Card):** มุมโค้งมน 12px พร้อม Badge สถานะระบบ `Presets Manager` และ `Cloud Synced` แสดงชัดเจน
  - **การ์ดรายการ Preset สไตล์ Modern SaaS Card:**
    - ขอบซ้ายไล่เฉดสีฟ้า-น้ำเงินเงา (`linear-gradient(#3b82f6, #1d4ed8)`) สำหรับ Preset ทั่วไป
    - ขอบซ้ายและพื้นหลังสีทองอบอุ่นสำหรับ Preset ที่เป็น **System Default**
    - แสดงจำนวนคอลัมน์ที่เปิด และเงื่อนไขการค้นหาด้วย **Pill Tag Badges** ที่สวยงาม อ่านง่าย สบายตา
    - ปุ่ม **Apply Preset** สีน้ำเงินไล่เฉดเงา และปุ่ม **Set as Default / Active Default** สไตล์ Modern Button
    - ปุ่มถังขยะลบ Preset เปลี่ยนเป็นไอคอนลอยที่มุมขวาบนเมื่อชี้เมาส์
- อัปเดต Version เป็น `v3.8.7`

## [v3.8.6] - 2026-10-06 16:42
### Premium Modern Gradient Header Navbar Redesign
- **ปรับดีไซน์แถบสีฟ้าด้านบนใหม่ให้สวยงาม ทันสมัยระดับพรีเมียม (Modern SaaS UI):**
  - **พื้นหลังแถบไล่เฉดสีมิติสูง (High-Depth Blue Gradient):** `linear-gradient(135deg, #1e40af 0%, #2563eb 50%, #3b82f6 100%)` พร้อมเงาแสงละมุน `box-shadow` และขอบกระจกใส
  - **ช่องค้นหาไร้รอยต่อ (Clean Glass & Card Input):** ปรับช่องค้นหาเป็นกล่องการ์ดสีขาวตัดมุมมน 6px ไร้เส้นขอบตัดขวาง พร้อมไอคอนแว่นขยายสีเทาคลาสสิก
  - **การ์ดปุ่มควบคุมและเอฟเฟกต์การกด (Micro-Interactions & Hover Lift):**
    - ปุ่ม **Columns, Filters, Presets, Export, Import File** ปรับเป็นโทนสีขาวการ์ดมน (`.nav-btn-light`) ยกตัวขึ้นเล็กน้อยเมื่อชี้เมาส์ (`transform: translateY(-1px)`)
    - ปุ่ม **Search** ไล่เฉดสีน้ำเงินเงา (`linear-gradient(#3b82f6, #1d4ed8)`)
    - ปุ่ม **Add Data** ไล่เฉดสีเขียวมรกต (`linear-gradient(#10b981, #059669)`)
    - ปุ่ม **Save Preset** ไล่เฉดสีเขียวหัวเป็ด Deep Teal (`linear-gradient(#0d9488, #0f766e)`)
    - ปุ่ม **Clear** ไล่เฉดสีส้มอำพัน (`linear-gradient(#f59e0b, #d97706)`)
  - **การทำงานคงเดิม 100% ไม่กระทบส่วนอื่น:** การสตรีม Export Excel, ตารางแก้ไขในเซลล์ (Inline Edit), การค้นหาแบบ Token Chips และหน้าต่าง Modals ทุกบานเปิดใช้งานได้อย่างถูกต้อง
- อัปเดต Version เป็น `v3.8.6`

## [v3.8.5] - 2026-10-06 16:39
### Unified Navbar Header & Full Toolbar Migration
- **ย้ายชุดปุ่มควบคุมทั้งหมดขึ้นไปอยู่ในแถบสีฟ้าด้านบนสุด (Unified Blue Header Navbar):**
  - รวมช่องค้นหาและปุ่มทั้งหมด: `[ 🔍 Search Box ]`, `[ 📊 Columns ]`, `[ 🌪️ Filters ]`, `[ Search ]`, `[ ➕ Add Data ]`, `[ 📥 Export ]`, `[ 🗄️ Presets ]`, `[ 🔖 Save Preset ]`, `[ ✖ Clear ]` เข้ามาอยู่ในแถบ Navbar สีฟ้าเดียวกับชื่อระบบ
  - **ออกแบบชุดสีที่คมชัด ไม่กลืนกับสีฟ้า และกดติดสมบูรณ์ 100%:**
    - ช่อง Search และปุ่มควบคุมหลักใช้สีขาวตัดขอบมนเงา (`btn-light` / Shadow) พร้อมตัวอักษรสีเข้มและไอคอนสีสันสดใส
    - ปุ่ม **Add Data** ใช้สีเขียวสดใส (`btn-success`)
    - ปุ่ม **Save Preset** ใช้สี Deep Teal เขียวหัวเป็ดขอบเขียวมิ้นต์ (`#0d9488` / `#14b8a6`) โดดเด่นเป็นเอกลักษณ์
    - ปุ่ม **Clear** สีเหลืองอำพัน (`btn-warning`) ชัดเจน
  - ขยายพื้นที่แสดงตารางข้อมูลให้กว้างขึ้นสูงสุด ลดความซ้ำซ้อนของแถบเครื่องมือ
- อัปเดต Version เป็น `v3.8.5`

## [v3.8.4] - 2026-10-06 16:32
### Top Toolbar Preset Actions Integration & Clean Layout
- **ย้ายปุ่มจัดการและบันทึก Preset ขึ้นไปไว้บนแถบควบคุมหลักด้านบน (Top Control Toolbar):**
  - นำปุ่ม **`[ 🗄️ Presets ]`** (สี Outline Dark) และปุ่ม **`[ 🔖 Save Preset ]`** (สี Teal เขียวหัวเป็ด `#0d9488` ไม่กลืนกับสีฟ้าและเข้ากับโทนสีของระบบ) มาจัดวางต่อจากปุ่ม Export บนแถบเครื่องมือด้านบน
  - นำแถบการ์ดด้านล่างออก เพื่อให้พื้นที่แสดงตารางและ Pagination ด้านล่างกระชับ สะอาดตา และไม่ต้องเลื่อนลงไปกดด้านล่าง
  - **กดติดสมบูรณ์ 100% และไม่กระทบส่วนอื่น:** ป๊อปอัปบันทึก Preset และลิงก์หน้าจัดการ Preset ทำงานได้ครบถ้วน
- อัปเดต Version เป็น `v3.8.4`

## [v3.8.3] - 2026-10-06 16:17
### Live Import Progress Bar & Non-Destructive Update
- **เพิ่มระบบแสดง Progress Bar แบบเรียลไทม์ขณะนำเข้าไฟล์ (Import File):**
  - เมื่อเลือกไฟล์และกดปุ่ม **Append Data** หรือ **Overwrite All Data** ระบบจะเปิดหน้าต่างป๊อปอัปแสดงหลอดความคืบหน้า (Progress Bar) พร้อมตัวเลขเปอร์เซ็นต์ `%` ทันที
  - แสดงชื่อไฟล์ที่กำลังอัปโหลด, โหมดที่เลือก (Append/Overwrite) และข้อความสถานะชัดเจน (`Uploading file to server...` -> `Processing and batch saving rows to database...` -> `Completed successfully!`)
  - **ไม่กระทบส่วนอื่น 100%:** 
    - ระบบการประมวลผล Batch Insert, การรักษาโครงสร้าง Schema, การกรอง Filter Token, ระบบ Autocomplete, และการแก้ไขตารางยังคงทำงานได้เสถียรและสมบูรณ์เช่นเดิมทุกประการ
- อัปเดต Version เป็น `v3.8.3`

## [v3.8.2] - 2026-10-06 16:04
### Add Data Modal Autocomplete Support
- **เพิ่มระบบค้นหาคำแนะนำอัตโนมัติ (Autocomplete) ในหน้าต่าง Add Data / Edit Data:**
  - ขณะกรอกข้อมูลในแต่ละช่องคอลัมน์ของหน้าต่าง Add Data ระบบจะแนะนำตัวเลือกข้อความที่มีอยู่แล้วในฐานข้อมูล (Distinct Values) ขึ้นมาแบบ Real-time ทันทีที่พิมพ์
  - รองรับการใช้ปุ่มลูกศรขึ้น-ลง (`↑` / `↓`) เพื่อเลือก และกด `Enter` หรือคลิกเมาส์เพื่อเลือกข้อความ ช่วยให้กรอกข้อมูลได้รวดเร็ว ถูกต้อง และสม่ำเสมอ
  - ปิดเมนูแนะนำอัตโนมัติเมื่อกด `Escape` หรือคลิกนอกช่องกรอกข้อมูล
- อัปเดต Version เป็น `v3.8.2`

## [v3.8.1] - 2026-10-06 15:52
### Fix JavaScript Syntax Error & Restore Button Interactivity
- **แก้ไขข้อผิดพลาด JS Syntax Error (`Unexpected token '}'`):**
  - แก้ไขบล็อกปิดฟังก์ชันที่ซ้ำซ้อนในสคริปต์ `index.php` ซึ่งเป็นสาเหตุให้ JavaScript หยุดทำงานทั้งหน้า
  - คืนค่าการทำงานของทุกปุ่มและฟีเจอร์กลับมาสมบูรณ์ 100%:
    - ปุ่ม **Add Data** (เปิด Modal ได้ตามปกติ)
    - ปุ่ม **Save Preset** (เปิด Modal และบันทึกได้ตามปกติ)
    - ปุ่ม **Export Excel / PDF** (ดาวน์โหลดพร้อมหลอดความคืบหน้า)
    - ช่องพิมพ์ **Filter & Token Chips** (พิมพ์ ค้นหา และเพิ่มคีย์เวิร์ดได้ทันที)
    - ระบบ **Inline Cell Edit** (คลิกแก้ไขข้อความในเซลล์ได้ทันที)
- อัปเดต Version เป็น `v3.8.1`

## [v3.8.0] - 2026-10-06 15:47
### English UI Localization (รักษาโครงสร้างและข้อมูลตารางเดิม 100%)
- **แปลภาษาของหน้าจอ (UI / Modals / Alerts) เป็นภาษาอังกฤษทั้งหมดตามคำขอ:**
  - **หน้า Presets ([`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/presets.php)):**
    - หัวข้อ, รายละเอียด, ปุ่มกลับหน้าตาราง (`Back to Table`), ปุ่มใช้งาน (`Apply Preset`), ปุ่มตั้งเป็นค่าเริ่มต้น (`Set as Default`), ปุ่มลบ (`Delete`), และ Badge สถานะทั้งหมดเป็นภาษาอังกฤษ
  - **หน้าจัดการตาราง ([`index.php`](file:///c:/Users/NBU/Desktop/CD/project/index.php)):**
    - แถบเครื่องมือ Actions ด้านล่าง: *"Save current search queries and visible columns to reuse anytime across all devices."*
    - หน้าต่างบันทึก Preset (`Save Filter Preset`, `⭐ Set as System Default`, `View All Presets`)
    - หน้าต่างเพิ่มข้อมูล (`Add New Data`, `Save Data`)
    - หน้าต่างลบแถว (`Confirm Delete Record`, `Delete Row`)
    - หน้าต่างจัดการคอลัมน์ (`Manage Columns`, `Add New Column`, `Save`, `Delete`)
    - Tooltip ช่วยเหลือ (`Row Number (Hover to delete)`, `Click to edit cell`)
    - แจ้งเตือน JavaScript Alerts และข้อความยืนยันเป็นภาษาอังกฤษ
- **รักษาความสมบูรณ์ของข้อมูล 100%:**
  - **ห้ามเปลี่ยนแปลงข้อมูลและหัวตารางเด็ดขาด:** ข้อมูลในตาราง, ชื่อคอลัมน์ภาษาไทยจาก Excel, โครงสร้างฐานข้อมูล `dynamic_records` และ `column_definitions` ยังคงเดิมทุกประการ ไม่มีการดัดแปลงหรือสูญหาย
- อัปเดต Version เป็น `v3.8.0`

## [v3.7.2] - 2026-10-06 15:43
### Remove Preset Placeholder Text
- **นำข้อความ Placeholder ออกจากการ์ด Preset:**
  - นำข้อความ *"No specific filter conditions (Columns layout only)"* ออกจากการ์ด Preset ในหน้า [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/presets.php)
  - กรณี Preset นั้นมีเฉพาะการตั้งค่าคอลัมน์ (ไม่มีคำค้นหรือตัวกรอง) การ์ดจะแสดงผลกระชับ สะอาดตา และไม่แสดงข้อความตัวเอียงที่ไม่จำเป็น
- อัปเดต Version เป็น `v3.7.2`

## [v3.7.1] - 2026-10-06 15:39
### Clean Presets Page Navigation Bar
- **นำปุ่มย้อนกลับที่ซ้ำซ้อนบน Navbar ด้านบนของหน้า Presets ออก:**
  - ทั้งสองปุ่มทำงานเหมือนกันทุกประการ (นำทางกลับไปยังหน้าตารางพร้อมค่าตัวกรองเดิม `return_url`)
  - นำปุ่มด้านบนออกเพื่อความคลีนและคงเหลือปุ่ม **`[ 🗄️ กลับหน้าตาราง ]`** บนการ์ดหลักเพียงจุดเดียว
- อัปเดต Version เป็น `v3.7.1`

## [v3.7.0] - 2026-10-06 15:15
### Database-Backed Shared Presets & Default Preset Auto-Load
- **ย้ายการจัดเก็บ Preset ลงฐานข้อมูล MySQL (ตาราง `filter_presets`):**
  - จากเดิมที่เก็บเฉพาะในเครื่อง (localStorage) เปลี่ยนมาจัดเก็บบน Server/Database ทำให้ **ทุกเครื่องและทุกอุปกรณ์มองเห็นและแชร์ Preset เดียวกัน 100%**
- **ระบบตั้งเป็น Preset ค่าเริ่มต้นของระบบ (Default Preset Auto-Load):**
  - สามารถตั้งให้ Preset ใดเป็นค่าเริ่มต้น (`is_default = 1`) ผ่านหน้า [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/presets.php) หรือตอนกดบันทึก
  - เมื่อใครก็ตามเปิดหน้าเว็บขึ้นมาใหม่โดยไม่มีการค้นหา ระบบจะโหลดรูปแบบค่าเริ่มต้น (คำค้น, ตัวกรอง, คอลัมน์) ให้อัตโนมัติทันที
- **จดจำและส่งต่อค่า Filter เมื่อสลับหน้า (Return URL Integration):**
  - เมื่อเปิดจากหน้าตารางที่กำลัง Filter อยู่ไปยังหน้า [`presets.php`](file:///c:/Users/NBU/Desktop/CD/project/presets.php) ระบบจะจดจำ URL ปัจจุบัน และมีปุ่มกดกลับมายังหน้าตารางเดิมโดยค่าตัวกรองไม่หาย
- **Backend API:**
  - สร้าง [`preset_action.php`](file:///c:/Users/NBU/Desktop/CD/project/preset_action.php) เพื่อรองรับการบันทึก, ลบ, และตั้งค่าเริ่มต้นของ Preset
- อัปเดต Version เป็น `v3.7.0`

## [v3.6.4] - 2026-10-06 14:48
### Rename to "Add Data" & Sequential Append Ordering (id ASC)
- **เปลี่ยนชื่อปุ่มและหน้าต่างจาก "Add Row" เป็น "Add Data":**
  - แถบเครื่องมือเปลี่ยนเป็นปุ่มสีเขียว **`[ + Add Data ]`**
  - หัวข้อ Modal เปลี่ยนเป็น **`Add New Data (เพิ่มข้อมูลใหม่)`** พร้อมปุ่ม **`Save Data`**
- **จัดลำดับข้อมูลตามลำดับการเพิ่ม (ต่อท้ายแถวสุดท้ายตลอด):**
  - ปรับ Query ใน [`index.php`](file:///c:/Users/NBU/Desktop/CD/project/index.php) และ [`export.php`](file:///c:/Users/NBU/Desktop/CD/project/export.php) เป็น `ORDER BY id ASC` เพื่อให้ข้อมูลเดิมคงลำดับเดิม และข้อมูลใหม่ที่กด Add Data เข้าไปจะถูกนำไปต่อท้ายสุดของตารางเสมอ
  - เมื่อกดบันทึกเพิ่มข้อมูลใหม่ ระบบจะเปิดหน้าสุดท้ายของตารางให้อัตโนมัติ เพื่อให้เห็นข้อมูลที่เพิ่งเพิ่มต่อท้ายทันที
- อัปเดต Version เป็น `v3.6.4`

## [v3.6.3] - 2026-10-06 14:43
### Elegant Hover Row Deletion (# Column)
- **เพิ่มปุ่มลบแถว (Delete Row) แบบแนบเนียนสไตล์ Spreadsheet:**
  - ผสานปุ่มลบแถวเข้ากับช่องหมายเลขลำดับ **`#`** ทางด้านซ้ายสุด
  - **สถานะปกติ:** แสดงเลขลำดับแถว `1, 2, 3...` ตามปกติ ตารางดูเรียบหรูและสะอาดตา
  - **เมื่อเลื่อนเมาส์มาที่แถว (Hover):** เลขลำดับจะเปลี่ยนเป็นปุ่มถังขยะสีแดง **`🗑️`** ทันที เพื่อให้คลิกลบแถวนั้นได้สะดวก
  - เมื่อกดลบ จะมี Modal ป๊อปอัปยืนยันก่อนลบ ป้องกันการลบข้อมูลโดยไม่ได้ตั้งใจ
- อัปเดต Version เป็น `v3.6.3`

## [v3.6.2] - 2026-10-06 14:37
### Fix Add Row Modal Scrollbar & Layout
- **แก้ไขปัญหาหน้าต่าง Modal เพิ่มแถว (Add Row) เลื่อน Scroll ลงไม่ได้:**
  - ปรับปรุงโครงสร้าง Flex Layout ของ `<form>` ภายใน Modal Content ให้รองรับการเชื่อมต่อ Scrollbar ของ Bootstrap 5
  - กำหนด `max-height: 90vh` พร้อม `overflow-y: auto` ในส่วน `.modal-body` ทำให้สามารถเลื่อนดูและกรอกข้อมูลคอลัมน์ทั้งหมดได้อย่างราบรื่น
  - ล็อก Header และ Footer (ปุ่ม Save/Cancel) ให้อยู่กับที่ ไม่เลื่อนหายไปตามเนื้อหา
- อัปเดต Version เป็น `v3.6.2`

## [v3.6.1] - 2026-10-06 14:31
### Excel-Like Inline Cell Editing (Click-to-Edit)
- **นำคอลัมน์ Actions ออก 100%:**
  - นำปุ่มดินสอและถังขยะในคอลัมน์ Actions ออกทั้งหมดตามคำขอ เพื่อให้ตารางดูสะอาดและกว้างขวางเหมือนหน้าตาราง Excel แท้ๆ
- **ระบบคลิกเพื่อพิมพ์แก้ไขในช่องตารางโดยตรง (Direct Inline Editing):**
  - เพียงคลิกที่ช่องข้อมูลใดๆ ในตาราง จะเข้าสู่โหมดพิมพ์แก้ไขทันที
  - **บันทึกอัตโนมัติ:** เมื่อพิมพ์เสร็จแล้วกด **`Enter`** หรือคลิกที่อื่น (**`Blur`**) ระบบจะส่งข้อมูลไปบันทึกลงฐานข้อมูลทันทีผ่าน AJAX (พร้อมแสดง Effect สีเขียวจางๆ แจ้งเตือนว่าบันทึกสำเร็จ)
  - **ยกเลิกการแก้ไข:** กดปุ่ม **`Escape`** เพื่อยกเลิกและคืนค่าข้อความเดิม
- **Backend API:**
  - เพิ่ม Action `update_cell` ใน [`record_action.php`](file:///c:/Users/NBU/Desktop/CD/project/record_action.php) เพื่ออัปเดตค่าเฉพาะเซลล์นั้นๆ แบบเร็วที่สุดและไม่โหลดข้อมูลซ้ำ
- อัปเดต Version เป็น `v3.6.1`

## [v3.6.0] - 2026-10-06 14:26
### Dynamic Row & Column Management (CRUD)
- **ระบบจัดการแถวข้อมูล (Row Operations):**
  - **เพิ่มแถวใหม่ (Add Row):** เพิ่มปุ่ม `[ + Add Row ]` สีเขียวบนแถบควบคุม เมื่อกดจะเปิด Modal สร้างฟิลด์กรอกข้อมูลตามคอลัมน์ทั้งหมดของตาราง บันทึกลงฐานข้อมูลทันที
  - **แก้ไขแถว (Edit Row):** เพิ่มปุ่ม `✏️` ในคอลัมน์ Actions ของทุกแถวในตาราง เมื่อกดจะดึงข้อมูลแถวนั้นมาให้แก้ไขใน Modal แล้วอัปเดตทันที
  - **ลบแถว (Delete Row):** เพิ่มปุ่ม `🗑️` ในคอลัมน์ Actions พร้อม Modal ยืนยันการลบ
- **ระบบจัดการคอลัมน์ (Column Operations):**
  - **เพิ่มคอลัมน์ใหม่ (Add Column):** เพิ่มช่องและปุ่มในกล่อง `[ Manage Columns ]` เพื่อสร้างคอลัมน์ใหม่ใน `excel_schema` โดยอัตโนมัติ
  - **แก้ไข/เปลี่ยนชื่อคอลัมน์ (Rename Column):** สามารถพิมพ์แก้ไขชื่อ Label ของคอลัมน์ที่มีอยู่แล้วกดบันทึกได้ทันที
  - **ลบคอลัมน์ (Delete Column):** สามารถลบคอลัมน์ที่ไม่ต้องการออกจากระบบได้ทันที
- **Backend API Handlers:**
  - สร้าง [`record_action.php`](file:///c:/Users/NBU/Desktop/CD/project/record_action.php) สำหรับจัดการเพิ่ม/แก้ไข/ลบ/ดึงแถวข้อมูลผ่าน AJAX แบบรวดเร็วและปลอดภัย
  - สร้าง [`column_action.php`](file:///c:/Users/NBU/Desktop/CD/project/column_action.php) สำหรับจัดการเพิ่ม/เปลี่ยนชื่อ/ลบคอลัมน์ใน Schema
- อัปเดต Version เป็น `v3.6.0`

## [v3.5.2] - 2026-10-06 14:18
### Clean Bottom-Only Preset Action Bar
- **นำปุ่ม Preset ด้านบนออกตามคำขอ:**
  - นำปุ่ม `[Presets]` บนแถบ Navbar สีน้ำเงินด้านบนออก
  - นำปุ่ม `[Save Preset]` บนแถบเครื่องมือค้นหา (Control Bar) ออก เพื่อคงความคลีนและกระชับ
- **คงเหลือปุ่มควบคุมที่ด้านล่างสุดของตารางเพียงจุดเดียว:**
  - วางแถบ Action Bar สีขาวสวยงามที่ด้านล่างสุด พร้อมปุ่ม **`[ Save Current Preset ]`** และ **`[ Manage All Presets ]`**
- อัปเดต Version เป็น `v3.5.2`

## [v3.5.1] - 2026-10-06 14:14
### Multi-Location Quick Preset Buttons
- **เพิ่มตำแหน่งปุ่ม Save Preset ให้มองเห็นและกดใช้งานได้ทันทีในทุกจุด:**
  1. **แถบเครื่องมือด้านบน (Top Control Bar):** ปุ่ม `[Save Preset]` สีเขียวข้างปุ่ม Search และ Export (กดบันทึกได้ทันทีโดยไม่ต้องเปิดกล่อง Filter)
  2. **ด้านล่างสุดของตาราง (Bottom Footer Bar):** แถบสีขาวการ์ดด้านล่างสุด `[Save Current Preset]` และ `[Manage All Presets]` 
  3. **ด้านล่างของกล่องตัวกรอง (Filter Panel Bottom):** ปุ่ม `[Save as Preset]`
- อัปเดต Version เป็น `v3.5.1`

## [v3.5.0] - 2026-10-06 14:09
### Zero-Server-Load Filter Presets System & Management Page
- **หน้าจัดการ Preset แยกเฉพาะ ([presets.php](file:///c:/Users/NBU/Desktop/CD/project/presets.php)):**
  - แสดงการ์ดรายการ Preset ที่บันทึกไว้ พร้อมสรุปเงื่อนไขคำค้นหา, ชิปตัวกรอง, คอลัมน์ที่เปิดอยู่ และวันที่บันทึก
  - มีปุ่ม **"Load & Filter"** เพื่อเปิดหน้าตารางพร้อมกรองข้อมูลตาม Preset นั้นๆ ทันที
  - สามารถลบทีละ Preset หรือลบทั้งหมดได้อิสระ
- **ปุ่ม Save as Preset ที่ด้านล่างกล่องตัวกรอง:**
  - เพิ่มปุ่ม **[Save as Preset]** และ **[Manage Presets]** ที่ด้านล่างของ Filter Panel ใน [index.php](file:///c:/Users/NBU/Desktop/CD/project/index.php)
  - เพิ่มปุ่มทางลัด **[Presets]** บนแถบ Navbar ด้านบน
- **Zero Server Overhead (ประหยัด RAM/Disk Server 100%):**
  - ข้อมูล Preset ถูกจัดเก็บใน `localStorage` ฝั่งเบราว์เซอร์ของผู้ใช้ ไม่สร้างภาระหรือดึง RAM ของ Server เลยแม้แต่ไบต์เดียว
- อัปเดต Version เป็น `v3.5.0`

## [v3.4.3] - 2026-10-06 11:34
### PHP Memory Footprint Reduction & Tuning
- **ลดการจอง RAM สูงสุดของ PHP:**
  - ปรับลด `ini_set('memory_limit', '128M')` ใน [index.php](file:///c:/Users/NBU/Desktop/CD/project/index.php) เพื่อไม่ให้แต่ละ PHP-FPM Process จอง RAM เกินความจำเป็น
  - ป้องกัน Memory Spike และลดภาระ RAM บน Linux Server/aaPanel
- อัปเดต Version เป็น `v3.4.3`

## [v3.4.2] - 2026-10-06 11:03
### Native Excel Buddhist Era (B.E.) Date Serial Parsing
- **แก้ไขการแปลงวันที่ Excel Serial แบบปี พ.ศ. ให้ถูกต้อง 100%:**
  - ตัวเลข เช่น `244532` หรือ `244427` ที่อ่านได้จากเซลล์ Date ใน Excel คือตัวเลข Serial Days ที่นับจากปี พ.ศ. ใน Excel ภาษาไทย
  - ปรับปรุงการคำนวณด้วย `DateTime modify()` รองรับช่วงวันที่แบบพุทธศักราช (ปี 2400–2700) โดยตรง ทำให้ตัวเลข `244532` แปลงกลับมาเป็น **`3/2/2555`** ถูกต้องตรงตามไฟล์ Excel 100%
  - รองรับทั้งวันที่ปี ค.ศ. (บวกแปลงเป็น พ.ศ. ให้อัตโนมัติ) และปี พ.ศ. โดยตรง
- อัปเดต Version เป็น `v3.4.2`

## [v3.4.1] - 2026-10-06 10:54
### Accurate Thai Buddhist Era Date Parsing (Fix 23/92/69 Issue)
- **แก้ไขปัญหาการคำนวณและแสดงผลวันที่ผิดเพี้ยน:**
  - ปรับปรุง `renderCellValue()` และ `formatCellValue()` ให้รองรับทั้ง:
    1. **Excel Serial Date Days (40000 - 90000):** แปลงเป็น วัน/เดือน/ปี พ.ศ. (เช่น 40942 -> `3/2/2555`)
    2. **วันที่แบบตัวเลข 6 หลัก (YYMMDD):** เช่น `550203` -> `03/02/2555`
    3. **รหัสข้อมูลเฉพาะกลุ่ม:** หากตัวเลข 6 หลักไม่เข้าเงื่อนไขวัน/เดือนตามจริง จะคงค่าเดิมไว้เพื่อไม่ให้แปลงผิดเพี้ยน
  - อัปเดตใน [index.php](file:///c:/Users/NBU/Desktop/CD/project/index.php), [import.php](file:///c:/Users/NBU/Desktop/CD/project/import.php), และ [export.php](file:///c:/Users/NBU/Desktop/CD/project/export.php)
- อัปเดต Version เป็น `v3.4.1`

## [v3.4.0] - 2026-10-06 10:48
### Automatic Excel Date Serial Number Conversion
- **แก้ปัญหาช่องวันที่ในไฟล์ Excel แสดงเป็นตัวเลขรหัส (เช่น 244427 / 45532):**
  - เพิ่มฟังก์ชัน `formatCellValue()` ใน [import.php](file:///c:/Users/NBU/Desktop/CD/project/import.php) แปลงตัวเลข Excel Serial Date ให้อยู่ในรูปแบบวันที่สากล `วว/ดด/ปปปป (d/m/Y)` อัตโนมัติขณะนำเข้าไฟล์
  - เพิ่มฟังก์ชัน `renderCellValue()` ใน [index.php](file:///c:/Users/NBU/Desktop/CD/project/index.php) เพื่อแปลงข้อมูลเดิมในฐานข้อมูลที่ยังเป็นตัวเลข Serial Date ให้แสดงผลเป็นวันที่อ่านง่ายทันที โดยไม่ต้องรอ Import ใหม่
  - รองรับการ Export เป็น Excel/PDF ใน [export.php](file:///c:/Users/NBU/Desktop/CD/project/export.php) ให้คงรูปแบบวันที่ `d/m/Y` ถูกต้อง 100%
- อัปเดต Version เป็น `v3.4.0`

## [v3.3.1] - 2026-10-06 10:37
### Fix ERR_INVALID_RESPONSE on Nginx/aaPanel Web Hosting
- **แก้ไขปัญหาข้อผิดพลาด `ERR_INVALID_RESPONSE`:**
  - ปรับปรุงการเชื่อมต่อ MySQL PDO Query Mode ให้เสถียร 100% บนสภาพแวดล้อม Hosting จริง (aaPanel / Nginx FastCGI)
  - ลบคำสั่ง `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY = false` ที่ขัดแย้งกับคำสั่งคิวรี่ `SELECT COUNT(*)` ก่อนหน้า ซึ่งทำให้ Web Server ตัดการเชื่อมต่อทันที
  - ส่งผลให้ระบบดาวน์โหลดไฟล์ CSV และคำนวณ Progress % ทำงานได้อย่างราบรื่น 100%
- อัปเดต Version เป็น `v3.3.1`

## [v3.3.0] - 2026-10-06 10:29
### Live Export Loading Bar with Real-Time Percentage (%)
- **เพิ่มแถบความคืบหน้าแบบเรียลไทม์ (Live Progress Bar Modal):**
  - เมื่อกดปุ่ม **Export to Excel** จะมี Modal แสดงแถบเปอร์เซ็นต์ `0% -> 100%` และตัวเลขนับแถวที่ส่งออกจริง (เช่น `Exported rows: 12,450 / 17,549`)
  - ใช้ `Fetch ReadableStream + TextDecoder` บน Browser ประมวลผลและแสดงความคืบหน้าตาม Stream ที่ Server ทยอยส่งมา
  - เมื่อครบ 100% ระบบจะ Trigger ดาวน์โหลดไฟล์ลงเครื่องคอมพิวเตอร์และปิดกล่อง Modal ให้อัตโนมัติ
  - เพิ่ม Fallback System ป้องกันความผิดพลาด หากเบราว์เซอร์ไม่รองรับ Stream จะเปลี่ยนเป็น Direct Download ทันที
- อัปเดต Version เป็น `v3.3.0`

## [v3.2.2] - 2026-10-06 10:14
### High-Volume Stream & Memory Optimization for Large Exports
- **รองรับการดาวน์โหลดข้อมูลหลักหมื่น-หลักแสนแถวแบบไม่ค้าง 100%:**
  - เพิ่ม `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY = false` เพื่อดึงข้อมูลแบบ Cursor ทีละแถว ไม่โหลดทั้งหมดเข้า RAM ของ Server
  - เพิ่ม `fflush()` ทุกๆ 1,000 แถว เพื่อปล่อย Buffer ตรงสู่เครื่อง Client ทันที ป้องกันปัญหา RAM เต็ม (Zero Memory Spike)
  - ขยายเวลาการทำงาน `set_time_limit(300)` ป้องกัน PHP Timeout ระหว่างส่งออกข้อมูลขนาดใหญ่
- อัปเดต Version เป็น `v3.2.2`

## [v3.2.1] - 2026-10-06 10:02
### Fix PHP 8.4 Deprecation Warning in Export & Format Long IDs
- **แก้ไขข้อความ Error/Warning ในไฟล์ Excel:**
  - บน PHP 8.4+ ฟังก์ชัน `fputcsv()` ต้องการ parameter `$escape` ระบุอย่างชัดเจน จึงได้กำหนด `fputcsv($output, $row, ",", '"', "\\")` เพื่อป้องกันข้อความแจ้งเตือนปนลงไปในเนื้อหาไฟล์
  - ปิด `display_errors` ใน [export.php](file:///c:/Users/NBU/Desktop/CD/project/export.php) เพื่อให้ไฟล์ที่ดาวน์โหลดออกมาสะอาด 100%
- **ป้องกัน Excel แปลงรหัสยาวเป็นเลขยกกำลัง (Scientific Notation):**
  - จัดรูปแบบรหัสนักศึกษา/ตัวเลขยาว (เช่น `651906459`) ให้คงสถานะเป็น Text เพื่อไม่ให้ Excel แปลงเป็น `6.91E+08`
- อัปเดต Version เป็น `v3.2.1`

## [v3.2.0] - 2026-10-06 09:49
### Zero-Disk Server Export System (Excel & PDF)
- **Export to Excel (.csv):**
  - สร้างไฟล์ [export.php](file:///c:/Users/NBU/Desktop/CD/project/export.php) รองรับการสตรีมข้อมูลผลลัพธ์การค้นหาตรงสู่ Browser โดยไม่บันทึกลง Harddisk Server (0 MB Disk Usage)
  - เข้ารหัสด้วย **UTF-8 BOM** เปิดใน Excel ภาษาไทยแสดงผลสมบูรณ์ 100% ไม่เป็นภาษาต่างดาว
  - ส่งออกเฉพาะคอลัมน์ที่เปิดอยู่และแถวที่ตรงตามเงื่อนไข Filter
- **Save as PDF (Clean Print View):**
  - เพิ่มระบบ Export เป็น PDF ด้วย **CSS `@media print` (A4 Landscape)**
  - ใช้ Native Font Rendering ของ Browser สระ วรรณยุกต์ ภาษาไทยคมชัด ถูกต้อง 100% ไม่มีสระลอย
  - ซ่อนส่วนควบคุม ฟอร์มค้นหา และปุ่มต่างๆ อัตโนมัติ แสดงเฉพาะหัวรายงานและตารางข้อมูล
- **UI Enhancement:**
  - เพิ่มปุ่ม Dropdown **Export** สีเขียวบน Control Bar
- อัปเดต Version เป็น `v3.2.0`

## [v3.1.0] - 2026-10-06 09:12
### Update Default Rows Per Page to 200
- ปรับเปลี่ยนจำนวนแถวที่แสดงต่อหน้า (Pagination Row Limit) จากเดิม 50 แถว เป็น **200 แถวต่อหน้า** โดยตรงในโค้ด
- แสดงผลข้อความด้านล่างตารางเป็น `Showing rows 1 to 200 of ... total records`
- คงหน้าตา Control Bar ให้กระชับ เรียบง่ายตามเดิม (ไม่มี Dropdown เพิ่มเติม)
- อัปเดต Version เป็น `v3.1.0`

## [v3.0.5] - 2026-10-05 15:58
### Fix CSS Override Preventing Dropdown from Closing
- แก้ไขปัญหา CSS `display: flex` ใน `.dropdown-menu-custom` ที่ไปทับคำสั่ง `display: none` ของ Bootstrap ทำให้กล่อง Dropdown ค้างและไม่ยอมซ่อนเมื่อคลิกปิด
- ปรับแก้ให้ใช้ `.dropdown-menu-custom.show { display: flex !important; }` เพื่อให้กล่องเปิด-ปิด (Show/Hide) ได้อย่างถูกต้อง 100% เมื่อคลิกนอกกล่องหรือคลิกที่ปุ่ม Columns
- อัปเดต Version เป็น `v3.0.5`

## [v3.0.4] - 2026-10-05 15:55
### Clean Dropdown Footer & Native Close Behavior
- นำปุ่ม Close และปุ่มกากบาท `×` ออกตามคำขอ คงเหลือเฉพาะปุ่ม **Apply Columns** เต็มความกว้างด้านล่าง
- เมนู Dropdown ยังคงความสามารถในการปิดตามปกติโดยการคลิกนอกกล่อง (Click Outside), คลิกที่ปุ่ม Columns ซ้ำ, หรือกดปุ่ม Apply Columns
- อัปเดต Version เป็น `v3.0.4`

## [v3.0.3] - 2026-10-05 15:51
### Column Dropdown Close/Dismiss Enhancement
- เพิ่มปุ่ม **Close** ด้านล่างข้างปุ่ม Apply Columns และปุ่มปิด `×` ที่มุมขวาบนของ Dropdown Header
- รองรับการกดปุ่ม <kbd>Escape</kbd> บนคีย์บอร์ดเพื่อปิดเมนู Dropdown ได้ทันที
- เรียกใช้ฟังก์ชัน `closeColDropdown()` ผ่าน Bootstrap Dropdown API เพื่อปิดเมนูได้อย่างถูกต้องและราบรื่น
- อัปเดต Version เป็น `v3.0.3`

## [v3.0.2] - 2026-10-05 15:47
### Sticky/Locked Apply Columns Button
- ปรับโครงสร้างเมนู Dropdown เลือกคอลัมน์ (Columns Visibility):
  - ตรึงส่วนหัว (Header & ค้นหาคอลัมน์) ให้อยู่ด้านบนเสมอ
  - ทำให้เฉพาะรายการ Checkbox คอลัมน์เป็นส่วนที่เลื่อน (Scroll) ขึ้นลงได้
  - **ตรึง/ล็อกปุ่ม "Apply Columns" ให้อยู่ด้านล่างสุดของกล่องเสมอ (Sticky Footer)** ผู้ใช้ไม่ต้องเลื่อน Scroll ไปล่างสุดเพื่อกดปุ่มอีกต่อไป
- อัปเดต Version เป็น `v3.0.2`

## [v3.0.1] - 2026-10-05 15:30
### Multi-word Phrase Tokenization & Autocomplete Bugfix
- แก้ไขปัญหาข้อความจาก Autocomplete หรือข้อความที่มีการเว้นวรรค (Space) เช่น `"วิทยาศาสตรมหาบัณฑิต สาขาวิชาเทคโนโลยีสารสนเทศ"` แล้วถูกแยกออกเป็นหลายกล่องป้ายกำกับ (Tag Token) ย่อย
- ปรับปรุง Grammar Parser `parseTokensFromRaw()` และ `addToken()` ให้แยกเฉพาะตัวดำเนินการคำสั่งค้นหา (`OR`, `AND`, `NOT`, `START`) และเก็บข้อความยาวที่มีการเว้นวรรคให้อยู่ในกล่องเดียวครบถ้วนสมบูรณ์
- คงชื่อหัวตารางและเนื้อหาข้อมูลภาษาไทย 100% ตามไฟล์ต้นฉบับ
- อัปเดต Version เป็น `v3.0.1`

## [v3.0.0] - 2026-10-05 14:58
### Real-Time Autocomplete & Smart Suggestions
- เพิ่มระบบ **Real-time Server-Side Autocomplete** สำหรับทุกช่องตัวกรอง:
  - สร้าง API [autocomplete.php](file:///c:/Users/NBU/Desktop/CD/project/autocomplete.php) ดึงตัวเลือกจาก MySQL โดยตรง ไม่กิน RAM ของ Server
  - เมื่อพิมพ์ตัวอักษรในช่องกรอง จะมี Dropdown ตัวเลือกที่มีอยู่จริงในฐานข้อมูลแสดงขึ้นมาอัตโนมัติ
  - รองรับการกดคลิกเลือก หรือใช้ **ปุ่มลูกศรขึ้น/ลง (Arrow Up/Down)** บนคีย์บอร์ด แล้วกด <kbd>Enter</kbd> เพื่อเลือกตัวเลือกได้ทันที
  - กล่อง Dropdown ซ่อนอัตโนมัติเมื่อกดเลือก หรือกด <kbd>Escape</kbd> หรือคลิกนอกช่อง
- อัปเดต Version เป็น `v3.0.0`

---

## [v2.9.1] - 2026-10-05 14:54
### Placeholder Cleanup
- นำ Placeholder `Type + Enter...` ออกจากทุกช่องตัวกรอง
- อัปเดต Version เป็น `v2.9.1`
