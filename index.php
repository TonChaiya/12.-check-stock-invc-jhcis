<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

header('Content-Type: text/html; charset=UTF-8');

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$batches = $pdo->query('SELECT * FROM comparison_batches ORDER BY imported_at DESC, id DESC LIMIT 12')->fetchAll();
$selectedBatchId = (int) ($_GET['batch'] ?? ($batches[0]['id'] ?? 0));
$selectedBatch = null;
$rows = [];
$closedWithInvc = [];
$closedReference = [];
$closedLookupFailed = false;
if ($selectedBatchId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM comparison_batches WHERE id = ?');
    $stmt->execute([$selectedBatchId]);
    $selectedBatch = $stmt->fetch();
    if ($selectedBatch) {
        $rows = $service->comparisonRows($selectedBatchId, $selectedBatchId === (int) ($batches[0]['id'] ?? 0));
        $issueCodes = array_values(array_unique(array_filter(array_map(
            static fn (array $row): ?string => $row['status'] !== 'matched' && !empty($row['drugcode']) ? (string) $row['drugcode'] : null,
            $rows
        ))));
        try {
            $drugStatuses = $jhcisService->drugStatuses($issueCodes);
            $mainRows = [];
            foreach ($rows as $row) {
                $drugcode = trim((string) ($row['drugcode'] ?? ''));
                $drugStatus = $drugStatuses[$drugcode] ?? null;
                if ($row['status'] !== 'matched' && ($drugStatus['drugflag'] ?? '') === '2') {
                    $row['drugflag'] = '2';
                    $row['drug_type'] = $drugStatus['drugtype'];
                    $row['jhcis_drug_name'] = $drugStatus['drugname'];
                    if ($row['invc_qty'] !== null) {
                        $closedWithInvc[] = $row;
                    } else {
                        $closedReference[] = $row;
                    }
                    continue;
                }
                if (
                    $row['status'] === 'unmapped'
                    && $row['working_code'] === null
                    && $drugStatus !== null
                    && trim((string) $drugStatus['drugname']) !== ''
                ) {
                    $row['drug_name'] = $drugStatus['drugname'];
                }
                $mainRows[] = $row;
            }
            $rows = $mainRows;
        } catch (Throwable) {
            $closedLookupFailed = true;
        }
    }
}
$mappingCount = (int) $pdo->query('SELECT COUNT(*) FROM drug_code_maps')->fetchColumn();
$mappings = $pdo->query('SELECT id, working_code, drugcode, drug_name FROM drug_code_maps ORDER BY drug_name, working_code LIMIT 500')->fetchAll();
$draft = $service->currentDraftSummary();
$summary = ['total' => count($rows), 'matched' => 0, 'mismatched' => 0, 'missing' => 0, 'unmapped' => 0];
foreach ($rows as $row) {
    $summary[$row['status']]++;
}
$issues = array_values(array_filter($rows, fn ($row) => $row['status'] !== 'matched'));
$matched = array_values(array_filter($rows, fn ($row) => $row['status'] === 'matched'));
$closedCount = count($closedWithInvc) + count($closedReference);

function qty(mixed $value): string
{
    if ($value === null) {
        return '—';
    }
    $formatted = number_format((float) $value, 4, '.', ',');
    return rtrim(rtrim($formatted, '0'), '.');
}

$statusLabel = [
    'matched' => 'ตรงกัน',
    'mismatched' => 'จำนวนไม่ตรง',
    'missing' => 'ไม่มีข้อมูลอีกฝั่ง',
    'unmapped' => 'ยังไม่แมปรหัส',
];
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>คลังยาตรงกันไหม — INVC × JHCIS</title>
    <meta name="description" content="ระบบตรวจสอบยอดคงเหลือคลังยาใหญ่ระหว่าง INVC และ JHCIS">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/app.css?v=<?= (int) filemtime(__DIR__ . '/assets/app.css') ?>">
</head>
<body>
<?php if ($closedCount > 0): ?>
<button type="button" class="closed-drawer-tab" data-open-closed-drawer aria-controls="closed-drug-drawer" aria-expanded="false">
    <span>รหัสปิด</span><b><?= number_format($closedCount) ?></b>
</button>
<div class="closed-drawer-backdrop" data-closed-drawer-backdrop hidden></div>
<aside class="closed-drawer" id="closed-drug-drawer" data-closed-drawer aria-hidden="true" aria-labelledby="closed-drawer-title">
    <div class="closed-drawer-header">
        <div><p class="eyebrow">JHCIS drugflag = 2</p><h2 id="closed-drawer-title">รายการรหัสยาที่ปิดใช้งาน</h2><small>แยกออกจากรายการตรวจสอบหลัก <?= number_format($closedCount) ?> รายการ</small></div>
        <button type="button" class="dialog-close" data-close-closed-drawer aria-label="ปิดแถบรหัสยา">×</button>
    </div>
    <div class="closed-drawer-body">
        <section class="closed-group important">
            <div class="closed-group-title"><div><b>ปิดใช้งาน แต่ยังพบใน INVC</b><small>ควรตรวจว่า INVC ยังมีรหัสหรือยอดคงเหลือนี้อยู่หรือไม่</small></div><span><?= number_format(count($closedWithInvc)) ?></span></div>
            <?php if ($closedWithInvc): ?>
                <div class="closed-list"><?php foreach ($closedWithInvc as $row): ?>
                    <article class="closed-item"><div><b><?= e($row['jhcis_drug_name'] ?: $row['drug_name']) ?></b><small><code><?= e($row['working_code'] ?? '—') ?></code> → <code><?= e($row['drugcode']) ?></code></small></div><div class="closed-item-meta"><span>INVC <b><?= qty($row['invc_qty']) ?></b></span><span>flag <b>2</b></span></div></article>
                <?php endforeach; ?></div>
            <?php else: ?><div class="closed-empty">ไม่มีรายการจาก INVC</div><?php endif; ?>
        </section>
        <section class="closed-group reference">
            <div class="closed-group-title"><div><b>ปิดใช้งาน — อ้างอิงจากตารางแมป</b><small>ไม่พบรายการใน INVC หรือข้อมูล JHCIS รอบนี้ แต่คู่รหัสยังอยู่ในตารางแมป</small></div><span><?= number_format(count($closedReference)) ?></span></div>
            <?php if ($closedReference): ?>
                <div class="closed-list"><?php foreach ($closedReference as $row): ?>
                    <article class="closed-item"><div><b><?= e($row['jhcis_drug_name'] ?: $row['drug_name']) ?></b><small><code><?= e($row['working_code'] ?? '—') ?></code> → <code><?= e($row['drugcode']) ?></code></small></div><div class="closed-item-meta"><span>ไม่มีในรอบนี้</span><span>flag <b>2</b></span></div></article>
                <?php endforeach; ?></div>
            <?php else: ?><div class="closed-empty">ไม่มีรายการอ้างอิงจากตารางแมป</div><?php endif; ?>
        </section>
    </div>
</aside>
<?php endif; ?>
<header class="topbar">
    <a class="brand" href="index.php" aria-label="หน้าหลัก">
        <span class="brand-mark">Rx</span>
        <span><strong>คลังยาตรงกันไหม</strong><small>INVC × JHCIS</small></span>
    </a>
    <nav aria-label="เมนูหลัก">
        <a href="#import">นำเข้าข้อมูล</a>
        <a href="#report">ผลเปรียบเทียบ</a>
        <a href="#mappings">ตารางแมปรหัส</a>
        <a href="settings.php">ตั้งค่า</a>
    </nav>
</header>

<main>
    <section class="hero" id="import">
        <div class="hero-copy">
            <h1>ตรวจยอดคงเหลือคลังยาใหญ่ระหว่าง <span>JHCIS and INVC</span></h1>
            <p>นำเข้า Inventory Remain จาก INVC แล้วเลือกนำเข้า Excel หรือดึงยอดตรงจาก JHCISDB ระบบจะรวม <b>sum-qty</b> ตามรหัสที่แมปไว้และแยกรายการผิดปกติขึ้นด้านบน</p>
            <div class="map-health"><span class="pulse"></span> พร้อมใช้งาน <?= number_format($mappingCount) ?> คู่รหัสยา</div>
        </div>
        <div class="upload-card" data-stock-loader data-csrf="<?= e(csrf_token()) ?>" data-invc-ready="<?= $draft['invc_source_name'] ? '1' : '0' ?>">
            <div class="upload-heading">
                <div><span>รอบตรวจใหม่</span><h2>เตรียมข้อมูลให้ครบ 2 ฝั่ง</h2></div>
                <span class="step-pill" data-draft-state><?= $draft['ready'] ? 'พร้อมเทียบ' : 'กำลังเตรียม' ?></span>
            </div>
            <section class="source-loader <?= $draft['invc_source_name'] ? 'loaded' : '' ?>" data-source-invc>
                <div class="source-title"><span class="file-index">01</span><div><b>INVC · Inventory Remain</b><small data-source-detail><?= $draft['invc_source_name'] ? e($draft['invc_source_name']) . ' · ' . number_format((int) $draft['invc_rows']) . ' แถว' : 'ยังไม่มีข้อมูล' ?><?= $draft['invc_source_name'] === 'INVC SQL Server' ? ' · ' . e($draft['invc_loaded_at']) : '' ?></small></div><span class="source-state" data-source-state><?= $draft['invc_source_name'] ? 'พร้อม' : 'รอข้อมูล' ?></span></div>
                <div class="invc-source-actions">
                <form class="source-form" action="actions.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="load_invc_draft">
                    <label class="mini-file"><span data-file-name>เลือกไฟล์ Excel จาก INVC</span><input type="file" name="invc_file" accept=".xlsx,.xls" required data-file-input></label>
                    <button class="source-button" type="submit">นำเข้า Excel</button>
                </form>
                    <button class="source-button database" type="button" data-fetch-invc>ดึงจาก INVC</button>
                </div>
                <div class="template-download"><a href="downloads/INVC_Inventory_Remain_template.xlsx" download>ดาวน์โหลดตัวอย่าง INVC</a><a href="settings.php#invc-db">ตั้งค่าการเชื่อมต่อ INVC</a></div>
            </section>
            <section class="source-loader <?= $draft['jhcis_source_name'] ? 'loaded' : '' ?>" data-source-jhcis>
                <div class="source-title"><span class="file-index">02</span><div><b>JHCIS · คงคลังยา</b><small data-source-detail><?= $draft['jhcis_source_name'] ? e($draft['jhcis_source_name']) . ' · ' . number_format((int) $draft['jhcis_rows']) . ' แถว' : 'นำเข้า Excel หรือดึงจาก JHCISDB' ?></small></div><span class="source-state" data-source-state><?= $draft['jhcis_source_name'] ? 'พร้อม' : 'รอข้อมูล' ?></span></div>
                <div class="jhcis-source-actions">
                    <form class="source-form" action="actions.php" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="load_jhcis_excel_draft">
                        <label class="mini-file"><span data-file-name>เลือกไฟล์ Excel จาก JHCIS</span><input type="file" name="jhcis_file" accept=".xlsx,.xls" required data-file-input></label>
                        <button class="source-button" type="submit">Import Excel</button>
                    </form>
                    <button class="source-button database" type="button" data-fetch-jhcis>ดึงจาก JHCISDB</button>
                </div>
                <div class="template-download"><a href="downloads/JHCIS_rdrugrepository_list_template.xlsx" download>ดาวน์โหลดตัวอย่าง JHCIS</a><a href="settings.php#jhcis-db">ตั้งค่าการเชื่อมต่อ</a></div>
            </section>
            <form action="actions.php" method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="process_draft">
                <button class="primary-btn" type="submit" data-process-button <?= $draft['ready'] ? '' : 'disabled' ?>>ประมวลผลและเปรียบเทียบ <span>→</span></button>
            </form>
            <p class="privacy-note">ข้อมูลถูกจัดเก็บในฐานข้อมูลภายในเครื่องนี้</p>
        </div>
    </section>

    <?php if ($flash): ?>
        <div class="flash <?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="report-section" id="report">
        <div class="section-heading report-title">
            <div><p class="eyebrow">ผลการตรวจสอบ</p><h2><?= $selectedBatch ? 'รอบวันที่ ' . e(date('d/m/Y · H:i', strtotime($selectedBatch['imported_at']))) . ' น.' : 'ยังไม่มีผลเปรียบเทียบ' ?></h2></div>
            <div class="report-actions">
                <?php if ($batches): ?>
                    <label class="batch-select">รอบนำเข้า
                        <select onchange="location.href='index.php?batch='+this.value+'#report'">
                            <?php foreach ($batches as $batch): ?>
                                <option value="<?= (int) $batch['id'] ?>" <?= (int) $batch['id'] === $selectedBatchId ? 'selected' : '' ?>>#<?= (int) $batch['id'] ?> · <?= e(date('d/m/Y H:i', strtotime($batch['imported_at']))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php if ($selectedBatch): ?><a class="outline-btn" href="export.php?batch=<?= $selectedBatchId ?>">ส่งออก CSV</a><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="stats-grid">
            <article class="stat-card dark"><span>รายการทั้งหมด</span><strong><?= number_format($summary['total']) ?></strong><small>คู่รหัสในรายงาน</small></article>
            <article class="stat-card green"><span>ยอดตรงกัน</span><strong><?= number_format($summary['matched']) ?></strong><small><?= $summary['total'] ? round($summary['matched'] * 100 / $summary['total']) : 0 ?>% ของรายการทั้งหมด</small></article>
            <article class="stat-card red"><span>ต้องตรวจสอบ</span><strong><?= number_format($summary['mismatched'] + $summary['missing'] + $summary['unmapped']) ?></strong><small>จำนวนไม่ตรง / ข้อมูลไม่ครบ</small></article>
            <article class="stat-card amber"><span>ยังไม่แมปรหัส</span><strong><?= number_format($summary['unmapped']) ?></strong><small>ต้องเพิ่มในไฟล์ code map</small></article>
        </div>

        <?php if ($selectedBatch): ?>
            <div class="source-note">INVC: <b><?= e($selectedBatch['invc_filename']) ?></b> (<?= number_format((int) $selectedBatch['invc_rows']) ?> แถว) <span>·</span> JHCIS: <b><?= e($selectedBatch['jhcis_filename']) ?></b> (<?= number_format((int) $selectedBatch['jhcis_rows']) ?> แถว)</div>
            <?php if ($closedCount > 0): ?><div class="closed-report-note">แยกรหัสปิด <code>drugflag=2</code> จำนวน <b><?= number_format($closedCount) ?></b> รายการไว้ในแถบลอยด้านซ้ายแล้ว</div><?php endif; ?>
            <?php if ($closedLookupFailed): ?><div class="closed-report-note warning">ไม่สามารถตรวจสถานะ drugflag จาก JHCISDB ได้ รายการจึงยังแสดงรวมในรายงานหลัก</div><?php endif; ?>
        <?php endif; ?>

        <div class="result-panel issue-panel">
            <div class="panel-heading"><div><span class="panel-dot red-dot"></span><h3>รายการที่ต้องตรวจสอบ</h3><span class="count-badge"><?= number_format(count($issues)) ?></span></div><input type="search" placeholder="ค้นหาชื่อหรือรหัสยา" data-table-search="issues-table" aria-label="ค้นหารายการที่ต้องตรวจสอบ"></div>
            <?php if ($selectedBatch): ?>
                <?php renderTable($issues, 'issues-table', $statusLabel); ?>
            <?php else: ?>
                <div class="empty-state"><b>ยังไม่มีข้อมูลสำหรับเปรียบเทียบ</b><span>เลือกไฟล์ INVC และ JHCIS ด้านบนเพื่อเริ่มรอบตรวจ</span></div>
            <?php endif; ?>
        </div>

        <?php if ($selectedBatch): ?>
        <div class="result-panel match-panel">
            <div class="panel-heading"><div><span class="panel-dot green-dot"></span><h3>รายการที่ยอดตรงกัน</h3><span class="count-badge success"><?= number_format(count($matched)) ?></span></div><input type="search" placeholder="ค้นหาชื่อหรือรหัสยา" data-table-search="matched-table" aria-label="ค้นหารายการที่ยอดตรงกัน"></div>
            <?php renderTable($matched, 'matched-table', $statusLabel); ?>
        </div>
        <?php endif; ?>
    </section>

    <section class="mapping-section" id="mappings">
        <div class="section-heading">
            <div><p class="eyebrow">Code mapping</p><h2>ตารางเชื่อมรหัสยา</h2><p>working_code จาก INVC เชื่อมกับ drugcode จาก JHCIS</p></div>
            <div class="mapping-actions">
                <button class="primary-small" type="button" data-open-mapping>+ เพิ่มรายการยา</button>
                <a class="outline-btn" href="downloads/drug_code_map_template.xlsx" download>ดาวน์โหลดไฟล์ตัวอย่าง</a>
                <form class="mapping-upload" action="actions.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="replace_mappings">
                    <label class="outline-btn">อัปเดตไฟล์แมป<input type="file" name="mapping_file" accept=".xlsx,.xls" required onchange="if(confirm('การอัปเดตไฟล์จะแทนที่ตารางแมปทั้งหมด ต้องการดำเนินการต่อหรือไม่?'))this.form.submit();else this.value=''"></label>
                </form>
            </div>
        </div>
        <p class="format-hint">ไฟล์ต้องมีหัวคอลัมน์ <code>working_code</code>, <code>drugcode</code>, <code>name</code> เท่านั้น · ไฟล์ .xlsx รองรับภาษาไทยและ Unicode โดยตรง</p>
        <div class="mapping-card">
            <div class="mapping-toolbar"><span><b><?= number_format($mappingCount) ?></b> คู่รหัส</span><input type="search" placeholder="ค้นหาในตารางแมป" data-table-search="mapping-table" aria-label="ค้นหาตารางแมป"></div>
            <div class="table-wrap compact"><table id="mapping-table"><thead><tr><th>ชื่อยา</th><th>working_code</th><th>drugcode</th><th class="row-actions">จัดการ</th></tr></thead><tbody><?php foreach ($mappings as $map): ?><tr><td><b><?= e($map['drug_name']) ?></b></td><td><code><?= e($map['working_code']) ?></code></td><td><code><?= e($map['drugcode']) ?></code></td><td class="row-actions"><button type="button" class="text-btn" data-edit-mapping data-id="<?= (int) $map['id'] ?>" data-working-code="<?= e($map['working_code']) ?>" data-drugcode="<?= e($map['drugcode']) ?>" data-drug-name="<?= e($map['drug_name']) ?>">แก้ไข</button><form action="actions.php" method="post" onsubmit="return confirm('ยืนยันการลบรายการ <?= e($map['drug_name']) ?>?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_mapping"><input type="hidden" name="id" value="<?= (int) $map['id'] ?>"><button type="submit" class="text-btn danger">ลบ</button></form></td></tr><?php endforeach; ?></tbody></table></div>
        </div>
    </section>
</main>

<dialog class="preview-dialog" id="jhcis-preview-dialog">
    <div class="preview-shell">
        <div class="preview-topbar">
            <div class="preview-title"><h2>JHCISDB Preview</h2><small data-preview-meta>รายการคงคลังที่ดึงได้</small></div>
            <div class="preview-summary" data-preview-summary hidden><span>รายการ <b data-preview-count>0</b></span><span>ผลรวม <b data-preview-total>0</b></span><span>หมดคลัง <b data-preview-sold-out>0</b></span></div>
            <button type="button" class="dialog-close" data-close-preview aria-label="ปิด">×</button>
        </div>
        <div class="preview-loading" data-preview-loading>กำลังอ่านข้อมูลจาก JHCISDB…</div>
        <div data-preview-content hidden>
            <input class="preview-search" type="search" placeholder="ค้นหารหัสหรือชื่อยา" data-preview-search>
            <div class="table-wrap preview-table"><table><thead><tr><th>ประเภท</th><th>drugcode</th><th>ชื่อยา</th><th>ล็อต / วันหมดอายุ</th><th class="number">qty1</th><th class="number">packing</th><th class="number">sum-qty</th><th>สถานะ</th></tr></thead><tbody data-preview-rows></tbody></table></div>
            <p class="preview-note" data-preview-note></p>
            <div class="dialog-actions"><button type="button" class="outline-btn" data-close-preview>ยกเลิก</button><button type="button" class="primary-small" data-use-preview>ใช้ข้อมูลชุดนี้สำหรับเทียบคงคลัง</button></div>
        </div>
    </div>
</dialog>

<dialog class="preview-dialog" id="invc-preview-dialog" aria-labelledby="invc-preview-title">
    <div class="preview-shell">
        <div class="preview-topbar">
            <div class="preview-title"><h2 id="invc-preview-title">ข้อมูลคงคลัง INVC</h2><small data-invc-preview-meta></small></div>
            <form method="dialog"><button class="dialog-close" aria-label="ปิด">×</button></form>
        </div>
        <p class="preview-note" data-invc-preview-status role="status"></p>
        <div class="table-wrap preview-table invc-preview-table" data-invc-preview-table hidden>
            <table><thead><tr><th>WORKING_CODE</th><th>ชื่อยา</th><th class="number">จำนวนบรรจุ</th><th class="number">ขนาดบรรจุ</th><th>หน่วยขาย</th><th class="number">ยอดใช้เทียบ</th></tr></thead><tbody></tbody></table>
        </div>
        <div class="dialog-actions">
            <form method="dialog"><button class="outline-btn">ยกเลิก</button></form>
            <button type="button" class="primary-small" data-use-invc disabled>ใช้ข้อมูลชุดนี้สำหรับเทียบคงคลัง</button>
        </div>
    </div>
</dialog>

<dialog class="mapping-dialog" id="mapping-dialog">
    <form action="actions.php" method="post" id="mapping-form">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create_mapping" data-form-action>
        <input type="hidden" name="id" value="" data-form-id>
        <div class="dialog-heading"><div><p class="eyebrow">Code mapping</p><h2 data-dialog-title>เพิ่มรายการยา</h2></div><button type="button" class="dialog-close" data-close-mapping aria-label="ปิด">×</button></div>
        <label>ชื่อยา <span>*</span><input type="text" name="drug_name" maxlength="255" required placeholder="เช่น Paracetamol 500 mg tab" data-field-name></label>
        <div class="field-grid">
            <label>working_code จาก INVC <span>*</span><input type="text" name="working_code" maxlength="100" required placeholder="เช่น 1000010" data-field-working></label>
            <label>drugcode จาก JHCIS <span>*</span><input type="text" name="drugcode" maxlength="100" required placeholder="เช่น P3" data-field-drug></label>
        </div>
        <div class="dialog-actions"><button type="button" class="outline-btn" data-close-mapping>ยกเลิก</button><button type="submit" class="primary-small">บันทึกรายการ</button></div>
    </form>
</dialog>

<footer><span>คลังยาตรงกันไหม · <?= e($config['app_version']) ?> · ระบบตรวจสอบภายใน</span><span>คำนวณจากผลรวม sum-qty ตามรหัสยาที่แมป</span></footer>
<script src="assets/app.js?v=<?= (int) filemtime(__DIR__ . '/assets/app.js') ?>"></script>
</body>
</html>
<?php
function renderTable(array $rows, string $id, array $statusLabel): void
{
    if (!$rows) {
        echo '<div class="empty-state small"><b>ไม่มีรายการในหมวดนี้</b></div>';
        return;
    }
    echo '<div class="table-wrap"><table id="' . e($id) . '"><thead><tr><th>สถานะ</th><th>รายการยา</th><th>working_code</th><th>drugcode</th><th class="number">INVC</th><th class="number">JHCIS</th><th class="number">ผลต่าง</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $status = $row['status'];
        echo '<tr data-status="' . e($status) . '"><td><span class="status ' . e($status) . '">' . e($statusLabel[$status]) . '</span></td>';
        echo '<td><b>' . e($row['drug_name']) . '</b><small>' . ($row['unmapped'] ? 'กรุณาอัปเดตไฟล์แมปรหัสยา' : 'รวมตามรหัสจากทุกแถวในไฟล์') . '</small></td>';
        echo '<td><code>' . e($row['working_code'] ?? '—') . '</code></td><td><code>' . e($row['drugcode'] ?? '—') . '</code></td>';
        echo '<td class="number">' . qty($row['invc_qty']) . '</td><td class="number">' . qty($row['jhcis_qty']) . '</td><td class="number diff">' . qty($row['difference']) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
