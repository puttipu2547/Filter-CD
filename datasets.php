<?php
define('APP_VERSION', '4.2.2');
ini_set('memory_limit', '128M');
require_once 'auth.php';
requireLogin();
$currentUser = getCurrentUser();
$currentUserId = (int)$currentUser['id'];

define('MAX_DATASET_QUOTA', 5);

// ดึงรายการชุดข้อมูลเฉพาะของ User คนนี้
$dsStmt = $pdo->prepare("SELECT id, dataset_name, record_count, schema_json, raw_size_kb, compressed_size_kb, created_at, updated_at FROM saved_datasets WHERE user_id = :uid ORDER BY id DESC");
$dsStmt->execute([':uid' => $currentUserId]);
$datasets = $dsStmt->fetchAll();

$quotaUsed = count($datasets);
$quotaPercent = ($quotaUsed / MAX_DATASET_QUOTA) * 100;

$totalRawKb = 0;
$totalCompKb = 0;
foreach ($datasets as $ds) {
    $totalRawKb += (float)$ds['raw_size_kb'];
    $totalCompKb += (float)$ds['compressed_size_kb'];
}
$overallSavings = $totalRawKb > 0 ? round((1 - ($totalCompKb / $totalRawKb)) * 100, 1) : 0;

$returnUrl = $_GET['return_url'] ?? 'index.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Saved Datasets - Data Filter System</title>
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

        .page-header-card {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }
        .dataset-card {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
            height: 100%;
        }
        .dataset-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
            border-color: #cbd5e1;
        }
        .btn-load-dataset {
            background: #4f46e5;
            color: #ffffff;
            font-size: 0.82rem;
            font-weight: 600;
            border-radius: 6px;
            padding: 6px 14px;
            border: none;
            transition: all 0.15s ease;
        }
        .btn-load-dataset:hover {
            background: #4338ca;
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(79, 70, 229, 0.35);
        }
        .btn-del-dataset {
            color: #94a3b8;
            background: transparent;
            border: none;
            border-radius: 6px;
            padding: 4px 8px;
            transition: all 0.15s ease;
        }
        .btn-del-dataset:hover {
            color: #ef4444;
            background: #fef2f2;
        }
        .stat-pill {
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 0.72rem;
            font-weight: 600;
        }
    </style>
</head>
<body>

<!-- Modern Sticky Header -->
<nav class="navbar navbar-expand-lg navbar-dark app-navbar py-2 shadow-sm mb-3 sticky-top">
    <div class="container-fluid px-3 d-flex justify-content-between align-items-center">
        <a class="navbar-brand d-flex align-items-center text-white text-decoration-none py-0" href="<?= htmlspecialchars($returnUrl) ?>">
            <i class="bi bi-box-seam-fill text-indigo me-2 fs-5" style="color: #818cf8 !important;"></i>
            <span class="fw-bold nav-brand-text">Data Search & Filter System</span>
        </a>
        <div class="d-flex align-items-center gap-2">
            <a href="presets.php?return_url=<?= urlencode($returnUrl) ?>" class="btn btn-outline-secondary btn-sm py-1 px-2 text-white-50 border-secondary" title="View Filter Presets">
                <i class="bi bi-bookmark-plus-fill me-1"></i> Presets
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
            
            <!-- Page Title Card with Storage Quota -->
            <div class="page-header-card p-3 p-md-4 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h4 class="fw-bold mb-0 text-dark" style="font-size: 1.25rem;">
                            <i class="bi bi-box-seam-fill text-primary me-2"></i>Saved Datasets
                        </h4>
                    </div>
                    
                    <!-- Quota & Storage Indicator -->
                    <div class="bg-light p-2 px-3 rounded-3 border" style="min-width: 240px;">
                        <div class="d-flex justify-content-between align-items-center mb-1 small">
                            <span class="fw-bold text-dark"><i class="bi bi-hdd-network me-1"></i>Storage Quota:</span>
                            <span class="fw-bold <?= $quotaUsed >= MAX_DATASET_QUOTA ? 'text-danger' : 'text-primary' ?>">
                                <?= $quotaUsed ?> / <?= MAX_DATASET_QUOTA ?> Datasets
                            </span>
                        </div>
                        <div class="progress" style="height: 6px; background-color: #e2e8f0;">
                            <div class="progress-bar <?= $quotaUsed >= MAX_DATASET_QUOTA ? 'bg-danger' : 'bg-primary' ?>" 
                                 role="progressbar" 
                                 style="width: <?= $quotaPercent ?>%;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (empty($datasets)): ?>
                <!-- Empty State -->
                <div class="card border-0 text-center py-5 shadow-sm bg-white rounded-3">
                    <div class="card-body py-4">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 64px; height: 64px; background: #eef2ff; color: #4f46e5;">
                            <i class="bi bi-box-seam fs-2"></i>
                        </div>
                        <h5 class="fw-bold text-dark mb-1">No Saved Datasets Yet</h5>
                        <a href="<?= htmlspecialchars($returnUrl) ?>" class="btn btn-primary btn-sm px-4 py-2 fw-semibold rounded-2 shadow-sm mt-3" style="background-color: #4f46e5; border-color: #4338ca;">
                            <i class="bi bi-arrow-left me-1"></i> Back to Main
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <!-- List of Saved Datasets -->
                <div class="row g-3">
                    <?php foreach ($datasets as $ds): ?>
                        <?php
                            $dsId = (int)$ds['id'];
                            $dsName = $ds['dataset_name'];
                            $rc = (int)$ds['record_count'];
                            $schema = json_decode($ds['schema_json'], true) ?: [];
                            $colCount = count($schema);
                        ?>
                        <div class="col-md-6 col-12" id="dataset_card_<?= $dsId ?>">
                            <div class="dataset-card p-3">
                                
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="d-flex align-items-center gap-1 mb-1">
                                            <span class="badge bg-light text-muted border" style="font-size: 0.70rem;">
                                                <i class="bi bi-clock me-1"></i><?= date('d/m/Y H:i', strtotime($ds['created_at'])) ?>
                                            </span>
                                        </div>
                                        <h6 class="fw-bold mb-0 text-dark" style="font-size: 0.95rem;">
                                            <i class="bi bi-box-seam-fill me-1 text-primary"></i> <?= htmlspecialchars($dsName) ?>
                                        </h6>
                                    </div>
                                    <button type="button" class="btn btn-del-dataset" onclick="deleteDataset(<?= $dsId ?>, '<?= htmlspecialchars(addslashes($dsName)) ?>')" title="Delete Dataset">
                                        <i class="bi bi-trash3 fs-6"></i>
                                    </button>
                                </div>

                                <!-- Columns details -->
                                <div class="my-2 small">
                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                        <span class="stat-pill bg-light text-secondary border">
                                            <i class="bi bi-columns-gap me-1"></i> <?= $colCount ?> Columns
                                        </span>
                                    </div>
                                    <div class="text-muted text-truncate small" style="font-size: 0.75rem;">
                                        Columns: <?= htmlspecialchars(implode(', ', array_slice(array_column($schema, 'column_label'), 0, 5))) ?><?= $colCount > 5 ? '...' : '' ?>
                                    </div>
                                </div>

                                <!-- Card Footer Actions -->
                                <div class="mt-auto pt-2 border-top d-flex justify-content-end align-items-center">
                                    <div>
                                        <button type="button" class="btn btn-load-dataset" onclick="loadDataset(<?= $dsId ?>, '<?= htmlspecialchars(addslashes($dsName)) ?>', <?= $rc ?>)">
                                            <i class="bi bi-arrow-down-circle-fill me-1"></i> Load into Table
                                        </button>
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

<!-- Modal Load Dataset Progress with Real-time % and Status -->
<div class="modal fade" id="loadDatasetProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header py-2 text-white" style="background: #4f46e5;">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-box-seam-fill me-2"></i>Loading Dataset into Table...
                </h6>
            </div>
            <div class="modal-body py-4 px-4 text-center">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-muted" id="loadStatusText">Preparing dataset...</span>
                    <span class="badge fs-6 text-white" id="loadPercentBadge" style="background: #4f46e5;">0%</span>
                </div>
                
                <div class="progress mb-2" style="height: 14px; border-radius: 7px; background-color: #e2e8f0;">
                    <div id="loadProgressBar" 
                         class="progress-bar progress-bar-striped progress-bar-animated" 
                         role="progressbar" 
                         style="width: 0%; background: #4f46e5; transition: width 0.3s ease;"></div>
                </div>

                <div class="small text-muted d-flex justify-content-between" id="loadDatasetDetails">
                    <span id="loadDatasetName" class="text-truncate" style="max-width: 260px;">Dataset: -</span>
                    <span id="loadRowCountLabel">0 rows</span>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
async function loadDataset(id, name, rowCount) {
    if (!confirm(`🚀 ต้องการโหลดชุดข้อมูล "${name}" (${rowCount.toLocaleString()} แถว) เข้าสู่ตารางหลักหรือไม่?\n\n(ข้อมูลที่อยู่ในตารางปัจจุบันจะถูกแทนที่ด้วยชุดข้อมูลนี้)`)) {
        return;
    }

    // Show Progress Modal
    const modalEl = document.getElementById('loadDatasetProgressModal');
    const modal = new bootstrap.Modal(modalEl);
    const pBar = document.getElementById('loadProgressBar');
    const pBadge = document.getElementById('loadPercentBadge');
    const pStatus = document.getElementById('loadStatusText');
    const pName = document.getElementById('loadDatasetName');
    const pRows = document.getElementById('loadRowCountLabel');

    if (pName) pName.textContent = 'Dataset: ' + name;
    if (pRows) pRows.textContent = rowCount.toLocaleString() + ' rows';
    if (pBar) pBar.style.width = '15%';
    if (pBadge) pBadge.textContent = '15%';
    if (pStatus) pStatus.textContent = 'Fetching compressed snapshot...';

    modal.show();

    // Simulated progress steps
    let progressTimer = setInterval(() => {
        let currentW = parseInt(pBar.style.width) || 15;
        if (currentW < 85) {
            currentW += Math.floor(Math.random() * 12) + 5;
            if (currentW > 85) currentW = 85;
            pBar.style.width = currentW + '%';
            pBadge.textContent = currentW + '%';
            if (currentW > 35 && currentW <= 60) {
                pStatus.textContent = 'Decompressing snapshot data...';
            } else if (currentW > 60) {
                pStatus.textContent = 'Batch inserting ' + rowCount.toLocaleString() + ' rows into database...';
            }
        }
    }, 200);

    const formData = new FormData();
    formData.append('action', 'load_dataset');
    formData.append('id', id);

    try {
        const res = await fetch('dataset_action.php', { method: 'POST', body: formData });
        const result = await res.json();
        clearInterval(progressTimer);

        if (result.success) {
            pBar.style.width = '100%';
            pBadge.textContent = '100%';
            pStatus.textContent = 'Completed successfully!';
            setTimeout(() => {
                modal.hide();
                window.location.href = result.target_url || 'index.php';
            }, 600);
        } else {
            modal.hide();
            alert('โหลดชุดข้อมูลไม่สำเร็จ: ' + (result.msg || ''));
        }
    } catch (e) {
        clearInterval(progressTimer);
        modal.hide();
        alert('เกิดข้อผิดพลาดในการโหลดชุดข้อมูล: ' + e.message);
    }
}

async function deleteDataset(id, name) {
    if (!confirm(`🗑️ คุณแน่ใจหรือไม่ว่าต้องการลบชุดข้อมูล "${name}"?\n(การลบจะช่วยคืนพื้นที่โควตาสำหรับบันทึกชุดข้อมูลใหม่)`)) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'delete_dataset');
    formData.append('id', id);

    try {
        const res = await fetch('dataset_action.php', { method: 'POST', body: formData });
        const result = await res.json();
        if (result.success) {
            const card = document.getElementById('dataset_card_' + id);
            if (card) {
                card.style.transition = 'all 0.3s ease';
                card.style.opacity = '0';
                card.style.transform = 'scale(0.9)';
                setTimeout(() => window.location.reload(), 300);
            } else {
                window.location.reload();
            }
        } else {
            alert('ลบชุดข้อมูลไม่สำเร็จ: ' + (result.msg || ''));
        }
    } catch (e) {
        alert('เกิดข้อผิดพลาดในการลบชุดข้อมูล: ' + e.message);
    }
}
</script>
</body>
</html>
