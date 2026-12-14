<?php
define('APP_VERSION', '4.1.6');
ini_set('memory_limit', '128M');
require_once 'db.php';

// ตรวจสอบและสร้างตาราง filter_presets
$pdo->exec("CREATE TABLE IF NOT EXISTS filter_presets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    preset_name VARCHAR(255) NOT NULL,
    search_val TEXT NULL,
    cols_json TEXT NULL,
    filters_json TEXT NULL,
    is_default TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

// ดึงรายการ Schema ทั้งหมดเพื่อแสดงชื่อ Label ประกอบกับ Preset
$schemaList = $pdo->query("SELECT column_key, column_label FROM excel_schema ORDER BY col_order ASC, id ASC")->fetchAll();
$allColumns = [];
foreach ($schemaList as $col) {
    $allColumns[$col['column_key']] = $col['column_label'];
}

// ดึงรายการ Presets ทั้งหมดจากฐานข้อมูล MySQL
$presetsList = $pdo->query("SELECT * FROM filter_presets ORDER BY is_default DESC, id DESC")->fetchAll();

// จัดการ URL สำหรับกดกลับไปยังตารางที่กำลังเปิดอยู่
$returnUrl = $_GET['return_url'] ?? 'index.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Saved Filter Presets - Data Filter System</title>
    <!-- Google Fonts: Plus Jakarta Sans & Prompt -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Prompt:wght@300;400;500;600&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { 
            background-color: #f8fafc; 
            font-family: 'Plus Jakarta Sans', 'Prompt', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; 
            font-size: 0.88rem; 
            color: #1e293b; 
        }
        
        /* Modern App Header Navbar matching Slate theme */
        .app-navbar {
            background-color: #1e293b;
            border-bottom: 1px solid #334155;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
        .nav-brand-text {
            font-size: 0.95rem;
            letter-spacing: 0.3px;
        }
        .nav-btn-back {
            background-color: #334155;
            color: #f8fafc;
            border: 1px solid #475569;
            font-size: 0.80rem;
            font-weight: 600;
            border-radius: 6px;
            padding: 5px 12px;
            transition: all 0.15s ease-in-out;
            text-decoration: none;
        }
        .nav-btn-back:hover {
            background-color: #475569;
            color: #ffffff;
            border-color: #64748b;
            transform: translateY(-1px);
        }

        /* Preset Card Styles */
        .page-header-card {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }
        .preset-card {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            height: 100%;
        }
        .preset-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: #6366f1;
            border-top-left-radius: 12px;
            border-bottom-left-radius: 12px;
        }
        .preset-card.is-default-card {
            border-color: #fde68a;
            background: linear-gradient(180deg, #fffdf5 0%, #ffffff 100%);
        }
        .preset-card.is-default-card::before {
            background: #f59e0b;
        }
        .preset-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 16px -4px rgba(0, 0, 0, 0.08), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            border-color: #cbd5e1;
        }
        .filter-tag {
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #e2e8f0;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 0.74rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-apply-preset {
            background-color: #4f46e5;
            border: 1px solid #4338ca;
            color: #ffffff;
            font-size: 0.80rem;
            font-weight: 600;
            border-radius: 6px;
            padding: 4px 12px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            transition: all 0.15s ease;
        }
        .btn-apply-preset:hover {
            background-color: #4338ca;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 2px 6px rgba(79, 70, 229, 0.3);
        }
        .btn-default-badge {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
            font-size: 0.75rem;
            font-weight: 600;
            border-radius: 6px;
            padding: 4px 10px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .btn-default-badge:hover {
            background: #fde68a;
            color: #78350f;
        }
        .btn-set-default {
            background: #ffffff;
            color: #64748b;
            border: 1px solid #cbd5e1;
            font-size: 0.75rem;
            font-weight: 500;
            border-radius: 6px;
            padding: 4px 10px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .btn-set-default:hover {
            background: #f8fafc;
            color: #1e293b;
            border-color: #94a3b8;
        }
        .btn-del-preset {
            color: #94a3b8;
            background: transparent;
            border: none;
            border-radius: 6px;
            padding: 4px 8px;
            transition: all 0.15s ease;
        }
        .btn-del-preset:hover {
            color: #ef4444;
            background: #fef2f2;
        }
    </style>
</head>
<body>

<!-- Modern Sticky Header -->
<nav class="navbar navbar-expand-lg navbar-dark app-navbar py-2 shadow-sm mb-3 sticky-top">
    <div class="container-fluid px-3 d-flex justify-content-between align-items-center">
        <a class="navbar-brand d-flex align-items-center text-white text-decoration-none py-0" href="<?= htmlspecialchars($returnUrl) ?>">
            <i class="bi bi-file-earmark-spreadsheet-fill text-warning me-2 fs-5"></i>
            <span class="fw-bold nav-brand-text">Data Search & Filter System</span>
        </a>
        <div class="d-flex align-items-center gap-2">
            <a href="datasets.php?return_url=<?= urlencode($returnUrl) ?>" class="btn btn-outline-secondary btn-sm py-1 px-2 text-white-50 border-secondary" title="View Saved Datasets">
                <i class="bi bi-box-seam-fill me-1"></i> Datasets
            </a>
            <a href="<?= htmlspecialchars($returnUrl) ?>" class="nav-btn-back d-flex align-items-center">
                <i class="bi bi-arrow-left me-1"></i> Back to Main
            </a>
            <span class="badge border border-slate-600 text-white-50 px-2 py-1" style="font-size: 0.75rem; background: #334155;">v<?= APP_VERSION ?></span>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-lg-4 mb-4">
    <div class="row justify-content-center">
        <div class="col-xxl-9 col-xl-10 col-lg-11 col-12">
            
            <!-- Page Title Card -->
            <div class="page-header-card p-3 p-md-4 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h4 class="fw-bold mb-1 text-dark" style="font-size: 1.25rem;">Saved Filter Presets</h4>
                        <p class="text-muted small mb-0">
                            Saved search queries and column layouts are shared across all devices via the database.
                        </p>
                    </div>
                    <?php if (!empty($presetsList)): ?>
                        <div>
                            <button type="button" class="btn btn-outline-danger btn-sm px-3 py-2 fw-semibold rounded-2" onclick="clearAllPresets()">
                                <i class="bi bi-trash3 me-1"></i> Clear All Presets
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (empty($presetsList)): ?>
                <!-- Empty State -->
                <div id="emptyPresetState" class="card border-0 text-center py-5 shadow-sm bg-white rounded-3">
                    <div class="card-body py-4">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 64px; height: 64px; background: #eef2ff; color: #4f46e5;">
                            <i class="bi bi-bookmark-plus fs-2"></i>
                        </div>
                        <h5 class="fw-bold text-dark mb-1">No Saved Presets Yet</h5>
                        <p class="text-muted small mb-3 mx-auto" style="max-width: 420px;">
                            Set your search terms and column view in the table, then click <strong>"Save Preset"</strong> in the top toolbar to store your preset here.
                        </p>
                        <a href="<?= htmlspecialchars($returnUrl) ?>" class="btn btn-primary btn-sm px-4 py-2 fw-semibold rounded-2 shadow-sm" style="background-color: #4f46e5; border-color: #4338ca;">
                            <i class="bi bi-arrow-left me-1"></i> Back to Table
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <!-- List of Saved Presets from Database -->
                <div class="row g-3">
                    <?php foreach ($presetsList as $preset): ?>
                        <?php
                            $pId = (int)$preset['id'];
                            $pName = $preset['preset_name'];
                            $pSearch = $preset['search_val'];
                            $pCols = json_decode($preset['cols_json'], true) ?: [];
                            $pFilters = json_decode($preset['filters_json'], true) ?: [];
                            $isDefault = (int)$preset['is_default'] === 1;

                            // สร้าง URL สำหรับกดเปิด
                            $params = [];
                            if (!empty($pSearch)) $params['search'] = $pSearch;
                            if (!empty($pCols)) $params['cols'] = $pCols;
                            if (!empty($pFilters)) $params['f'] = $pFilters;
                            $params['preset'] = $pId;
                            $openUrl = 'index.php?' . http_build_query($params);
                        ?>
                        <div class="col-md-6 col-12" id="preset_card_<?= $pId ?>">
                            <div class="preset-card p-3 <?= $isDefault ? 'is-default-card' : '' ?>">
                                
                                <div class="d-flex justify-content-between align-items-start mb-2 ps-1">
                                    <div>
                                        <div class="d-flex align-items-center gap-1 mb-1">
                                            <?php if ($isDefault): ?>
                                                <span class="badge bg-warning text-dark px-2 py-1" style="font-size: 0.70rem;">
                                                    <i class="bi bi-star-fill me-1"></i>System Default
                                                </span>
                                            <?php endif; ?>
                                            <span class="badge bg-light text-muted border" style="font-size: 0.70rem;">
                                                <i class="bi bi-clock me-1"></i><?= date('d/m/Y H:i', strtotime($preset['created_at'])) ?>
                                            </span>
                                        </div>
                                        <h6 class="fw-bold mb-0 text-dark" style="font-size: 0.95rem;">
                                            <i class="bi bi-bookmark-check-fill me-1" style="color: #4f46e5;"></i> <?= htmlspecialchars($pName) ?>
                                        </h6>
                                    </div>
                                    <button type="button" class="btn btn-del-preset" onclick="deletePreset(<?= $pId ?>)" title="Delete Preset">
                                        <i class="bi bi-trash3 fs-6"></i>
                                    </button>
                                </div>

                                <!-- Preset Details (Columns & Filters) -->
                                <div class="my-2 ps-1">
                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                        <span class="filter-tag" style="background: #eef2ff; color: #4338ca; border-color: #c7d2fe;">
                                            <i class="bi bi-columns-gap"></i> <?= count($pCols) ?> Visible Column<?= count($pCols) > 1 ? 's' : '' ?>
                                        </span>

                                        <?php if (!empty($pSearch)): ?>
                                            <span class="filter-tag">
                                                <i class="bi bi-search text-muted"></i> Search: <strong>"<?= htmlspecialchars($pSearch) ?>"</strong>
                                            </span>
                                        <?php endif; ?>

                                        <?php foreach ($pFilters as $k => $v): ?>
                                            <span class="filter-tag">
                                                <strong style="color: #4f46e5;"><?= htmlspecialchars($allColumns[$k] ?? $k) ?>:</strong> <?= htmlspecialchars($v) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Card Footer Actions -->
                                <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center ps-1">
                                    <div>
                                        <?php if ($isDefault): ?>
                                            <button type="button" class="btn-default-badge" onclick="toggleDefault(<?= $pId ?>, 0)" title="Click to remove as system default">
                                                <i class="bi bi-star-fill me-1 text-warning"></i> Active Default
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn-set-default" onclick="toggleDefault(<?= $pId ?>, 1)" title="Set this preset as default for all users">
                                                <i class="bi bi-star me-1"></i> Set as Default
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <a href="<?= htmlspecialchars($openUrl) ?>" class="btn btn-apply-preset">
                                            <i class="bi bi-play-circle-fill me-1"></i> Apply Preset
                                        </a>
                                    </div>
                                </div>

                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
async function toggleDefault(presetId, state) {
    const formData = new FormData();
    formData.append('action', 'set_default');
    formData.append('id', presetId);
    formData.append('state', state);

    try {
        const res = await fetch('preset_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            window.location.reload();
        } else {
            alert('Failed to set default preset: ' + (result.msg || ''));
        }
    } catch (e) {
        alert('Server connection error: ' + e.message);
    }
}

async function deletePreset(presetId) {
    if (!confirm('Are you sure you want to delete this preset?')) return;

    const formData = new FormData();
    formData.append('action', 'delete_preset');
    formData.append('id', presetId);

    try {
        const res = await fetch('preset_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            const card = document.getElementById('preset_card_' + presetId);
            if (card) card.remove();
            window.location.reload();
        } else {
            alert('Failed to delete: ' + (result.msg || ''));
        }
    } catch (e) {
        alert('Server connection error: ' + e.message);
    }
}

async function clearAllPresets() {
    if (!confirm('⚠️ Warning: Are you sure you want to delete ALL presets from the database?')) return;

    const formData = new FormData();
    formData.append('action', 'clear_all');

    try {
        const res = await fetch('preset_action.php', {
            method: 'POST',
            body: formData
        });
        const result = await res.json();
        if (result.success) {
            window.location.reload();
        } else {
            alert('Failed to clear: ' + (result.msg || ''));
        }
    } catch (e) {
        alert('Server connection error: ' + e.message);
    }
}
</script>
</body>
</html>
