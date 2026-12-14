// ตรวจหน้าเว็บด้วย Playwright: login → เปิด Compare → screenshot + จับ JS error
// ใช้: node .claude/skills/filter-cd/scripts/ui_check.js [ข้อความปุ่มคำถามด่วน]
// CDN (jsdelivr) ถูกบล็อกใน sandbox → ต้องมี node_modules: npm i --prefix /tmp/filtercd bootstrap@5.3.3 chart.js bootstrap-icons
const { chromium } = require('playwright');
const NM = (process.env.TMPDIR || '/tmp') + '/filtercd/node_modules/';
const OUT = (process.env.TMPDIR || '/tmp') + '/filtercd/compare.png';
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1400, height: 1000 } });
  const errs = [];
  p.on('pageerror', e => errs.push(e.message));
  p.on('console', m => m.type() === 'error' && !/net::ERR/.test(m.text()) && errs.push(m.text()));
  await p.route(/cdn\.jsdelivr\.net|fonts\.googleapis|fonts\.gstatic/, r => {
    const u = r.request().url(); let f = null, ct = 'text/css';
    if (u.includes('bootstrap.bundle')) { f = 'bootstrap/dist/js/bootstrap.bundle.min.js'; ct = 'application/javascript'; }
    else if (u.includes('bootstrap.min.css')) f = 'bootstrap/dist/css/bootstrap.min.css';
    else if (u.includes('bootstrap-icons.min.css')) f = 'bootstrap-icons/font/bootstrap-icons.min.css';
    else if (u.includes('/fonts/bootstrap-icons')) { f = 'bootstrap-icons/font/fonts/' + u.split('/fonts/')[1].split('?')[0]; ct = 'font/woff2'; }
    else if (u.endsWith('/npm/chart.js')) { f = 'chart.js/dist/chart.umd.js'; ct = 'application/javascript'; }
    return f ? r.fulfill({ path: NM + f, contentType: ct }) : r.fulfill({ status: 200, body: '' });
  });
  const B = 'http://127.0.0.1:' + (process.env.PORT || 8099);
  await p.goto(B + '/login.php');
  await p.fill('input[name=username]', 'tester');
  await p.fill('input[name=password]', 'test1234');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.click('text=Compare / Dashboard');
  await p.waitForSelector('#pvTable tbody tr', { timeout: 8000 });
  if (process.argv[2]) { await p.click('text=' + process.argv[2]); }
  await p.waitForTimeout(1000);
  console.log((await p.innerText('#pvSummary')).trim());
  await p.locator('#compareModal .modal-content').screenshot({ path: OUT });
  console.log('screenshot:', OUT);
  console.log(errs.length ? 'JS ERRORS: ' + errs.join(' | ') : 'JS ERRORS: none');
  await b.close();
})();
