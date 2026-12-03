<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

header('Content-Type: text/html; charset=UTF-8');

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$jhcis = $config['jhcis_db'];
$invc = $config['invc_db'] ?? [];
$invcEnabled = getenv('DRUGCHECK_INVC_LIVE') === '1';
$invcDriver = in_array('sqlsrv', PDO::getAvailableDrivers(), true);
$draft = $service->currentDraftSummary();
$unmapped = $service->unmappedCodes();
$jhcisExclusions = $service->jhcisExclusions();
$historyCount = (int) $pdo->query('SELECT COUNT(*) FROM comparison_batches')->fetchColumn();
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ตั้งค่าระบบ — คลังยาตรงกันไหม</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/app.css?v=<?= (int) filemtime(__DIR__ . '/assets/app.css') ?>">
</head>
<body>
<header class="topbar">
    <a class="brand" href="index.php"><span class="brand-mark">Rx</span><span><strong>คลังยาตรงกันไหม</strong><small>SETTINGS · <?= e($config['app_version']) ?></small></span></a>
    <nav><a href="index.php">กลับหน้าตรวจคลัง</a><a href="#unmapped">แมปรหัสที่เหลือ</a><a href="#jhcis-exclusions">รหัสยกเว้น</a><a href="#project-db">ฐานโปรเจกต์</a><a href="#jhcis-db">JHCISDB</a><a href="#invc-db">INVC</a><a href="#cleanup">ล้างข้อมูล</a></nav>
</header>

<main class="settings-page">
    <div class="settings-hero"><p class="eyebrow">System settings</p><h1>ตั้งค่าการเชื่อมต่อและข้อมูล</h1><p>รหัสผ่านจัดเก็บแบบเข้ารหัสฝั่งเครื่องแม่ข่าย และจะไม่แสดงกลับมาบนหน้าเว็บ</p></div>
    <?php if ($flash && $flash['type'] !== 'error'): ?><div class="flash <?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="settings-databases">
    <section class="settings-card" id="project-db">
        <div class="settings-heading"><div><span class="settings-number">01</span><h2>ฐานข้อมูลโปรเจกต์</h2><p>ฐานที่เก็บตารางแมป รอบตรวจ และข้อมูลชั่วคราว</p></div><span class="connection-badge online">กำลังเชื่อมต่อ</span></div>
        <form action="actions.php" method="post" class="settings-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_project_settings">
            <div class="settings-grid">
                <label>Host<input name="host" value="<?= e($config['db_host']) ?>" required></label>
                <label>Port<input name="port" value="<?= e($config['db_port']) ?>" inputmode="numeric" required></label>
                <label>Database<input name="name" value="<?= e($config['db_name']) ?>" required></label>
                <label>Username<input name="user" value="<?= e($config['db_user']) ?>" required></label>
                <label class="span-2">Password<input name="pass" type="password" placeholder="เว้นว่างเพื่อใช้รหัสผ่านเดิม" autocomplete="new-password"></label>
            </div>
            <div class="settings-footer"><small>ระบบจะทดสอบการเชื่อมต่อก่อนบันทึก หากทดสอบไม่ผ่านจะคงค่าเดิมไว้</small><button class="primary-small" type="submit">ทดสอบและบันทึก</button></div>
        </form>
    </section>

    <section class="settings-card" id="jhcis-db">
        <div class="settings-heading"><div><span class="settings-number">02</span><h2>ฐานข้อมูล JHCISDB</h2><p>ใช้บัญชีแบบอ่านอย่างเดียวสำหรับดึงยอดคงเหลือ</p></div><span class="connection-badge">รอทดสอบ</span></div>
        <form action="actions.php" method="post" class="settings-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_jhcis_settings">
            <div class="settings-grid">
                <label>Host<input name="host" value="<?= e($jhcis['host'] ?? '') ?>" required></label>
                <label>Port<input name="port" value="<?= e($jhcis['port'] ?? '3306') ?>" inputmode="numeric" required></label>
                <label>Database<input name="name" value="<?= e($jhcis['name'] ?? 'jhcisdb') ?>" required></label>
                <label>Username<input name="user" value="<?= e($jhcis['user'] ?? '') ?>" required></label>
                <label>Password<input name="pass" type="password" placeholder="เว้นว่างเพื่อใช้รหัสผ่านเดิม" autocomplete="new-password"></label>
                <label>Charset<select name="charset"><option value="utf8mb4" <?= ($jhcis['charset'] ?? '') === 'utf8mb4' ? 'selected' : '' ?>>UTF-8 (utf8mb4)</option><option value="utf8" <?= ($jhcis['charset'] ?? '') === 'utf8' ? 'selected' : '' ?>>UTF-8 รุ่นเก่า</option><option value="tis620" <?= ($jhcis['charset'] ?? '') === 'tis620' ? 'selected' : '' ?>>TIS-620</option><option value="latin1" <?= ($jhcis['charset'] ?? '') === 'latin1' ? 'selected' : '' ?>>Latin-1</option></select></label>
            </div>
            <div class="filter-summary"><b>เงื่อนไขข้อมูลที่ดึง</b><span>drugflag = 1</span><span>drugtype = 01 ยา</span><span>03 วัสดุการแพทย์</span><span>04 เวชภัณฑ์คุมกำเนิด</span><span>10 ยาสมุนไพร</span><span>11 เวชภัณฑ์ที่ไม่ใช่ยา</span></div>
            <div class="settings-footer"><small>ระบบจะตรวจตาราง cdrug, drugrepositorytakendetail และ drugrepositoryoutdetail ก่อนบันทึก</small><button class="primary-small" type="submit">ทดสอบและบันทึก</button></div>
        </form>
    </section>

    <section class="settings-card" id="invc-db">
        <div class="settings-heading">
            <div><span class="settings-number">03</span><h2>ฐานข้อมูล INVC</h2><p>SQL Server · บัญชีอ่านอย่างเดียว</p></div>
            <span class="connection-badge"><?= !$invcEnabled ? 'ยังไม่เปิดใช้' : (!$invcDriver ? 'ไม่มีไดรเวอร์' : (!empty($invc['verified']) ? 'ผ่านการทดสอบแล้ว' : 'รอทดสอบ')) ?></span>
        </div>
        <form action="actions.php" method="post" class="settings-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_invc_settings">
            <div class="settings-grid">
                <label>Host / instance<input name="host" value="<?= e($invc['host'] ?? '') ?>" placeholder="server หรือ server\instance" maxlength="318" required></label>
                <label>Port<input name="port" type="number" min="1" max="65535" placeholder="1433" value="<?= e($invc['port'] ?? '') ?>"></label>
                <label>Database<input name="name" maxlength="128" value="<?= e($invc['name'] ?? '') ?>" required></label>
                <label>Username<input name="user" value="<?= e($invc['user'] ?? '') ?>" required></label>
                <label class="span-2">Password<input name="pass" type="password" autocomplete="new-password" placeholder="เว้นว่างเพื่อใช้รหัสผ่านเดิม"></label>
                <label>เวลาเชื่อมต่อ (วินาที)<input name="login_timeout" type="number" min="1" max="30" value="<?= e($invc['login_timeout'] ?? 5) ?>" required></label>
                <label>เวลาอ่านข้อมูล (วินาที)<input name="query_timeout" type="number" min="1" max="60" value="<?= e($invc['query_timeout'] ?? 15) ?>" required></label>
            </div>
            <div class="invc-connection-options">
                <label><input type="checkbox" name="trust_certificate" value="1" <?= !empty($invc['trust_certificate']) ? 'checked' : '' ?>> ยอมรับใบรับรองเซิร์ฟเวอร์โดยไม่ตรวจสอบ (TLS ยังเปิดอยู่)</label>
                <label><input type="checkbox" name="verified" value="1" <?= !empty($invc['verified']) ? 'checked' : '' ?> required> ยืนยันว่า dbo.INV_MD เป็นแหล่ง INVC ที่ตรวจแล้ว, QTY_ON_HAND เป็นหน่วยเดียวกับ sum-qty ใน Excel และบัญชีมีสิทธิ์อ่านอย่างเดียว</label>
            </div>
            <div class="settings-footer"><small><?= !$invcEnabled ? 'ผู้ดูแลต้องเปิด DRUGCHECK_INVC_LIVE หลังยืนยันแหล่งข้อมูล' : 'ระบบเชื่อมต่อเมื่อกดทดสอบหรือดึงข้อมูลเท่านั้น' ?></small><button class="primary-small" type="submit" <?= !$invcEnabled || !$invcDriver ? 'disabled' : '' ?>>ทดสอบและบันทึก</button></div>
        </form>
    </section>
    </div>

    <section class="settings-card" id="unmapped">
        <div class="settings-heading"><div><span class="settings-number">04</span><h2>รหัสยายังไม่แมพ</h2><p>จับคู่รหัสจาก <?= e($unmapped['source']) ?> แล้วนำไปใช้กับการเปรียบเทียบทุกครั้งถัดไป</p></div><span class="connection-badge <?= (!$unmapped['invc'] && !$unmapped['jhcis']) ? 'online' : 'warning' ?>"><?= (!$unmapped['invc'] && !$unmapped['jhcis']) ? 'ไม่มีรหัสรอแมพ' : number_format(count($unmapped['invc']) + count($unmapped['jhcis'])) . ' รหัสรอแมพ' ?></span></div>
        <?php if ($unmapped['invc'] || $unmapped['jhcis']): ?>
            <form action="actions.php" method="post" class="settings-form unmapped-form" data-unmapped-form>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_mapping_settings">
                <div class="unmapped-grid">
                    <label><span>01 · working_code จาก INVC</span><input name="working_code" list="unmapped-invc-codes" required autocomplete="off" placeholder="เลือกหรือกรอกรหัส INVC"><datalist id="unmapped-invc-codes"><?php foreach ($unmapped['invc'] as $row): ?><option value="<?= e($row['code']) ?>"><?= number_format((float) $row['total_qty'], 0) ?> หน่วย</option><?php endforeach; ?></datalist></label>
                    <span class="mapping-arrow">→</span>
                    <label><span>02 · drugcode จาก JHCIS</span><input name="drugcode" list="unmapped-jhcis-codes" required autocomplete="off" placeholder="เลือกหรือกรอกรหัส JHCIS" data-unmapped-drug><datalist id="unmapped-jhcis-codes"><?php foreach ($unmapped['jhcis'] as $row): ?><option value="<?= e($row['code']) ?>" data-name="<?= e($row['drug_name'] ?? '') ?>"><?= !empty($row['drug_name']) ? e($row['drug_name']) . ' · ' : '' ?><?= number_format((float) $row['total_qty'], 0) ?> หน่วย</option><?php endforeach; ?></datalist></label>
                    <label class="unmapped-name"><span>ชื่อยา</span><input name="drug_name" maxlength="255" required data-unmapped-name placeholder="เลือก drugcode เพื่อเติมชื่อยา หรือกรอกชื่อยาเอง"></label>
                </div>
                <div class="settings-footer"><small>หาก working_code หรือ drugcode มีอยู่แล้ว ระบบจะปฏิเสธเพื่อป้องกันรายการซ้ำ</small><button class="primary-small" type="submit">บันทึกคู่รหัสนี้</button></div>
            </form>
        <?php else: ?>
            <div class="unmapped-empty"><b>ไม่มีรหัสที่รอแมพ</b><small>รหัสจาก INVC และ JHCIS ในชุดข้อมูลนี้ถูกจับคู่ครบแล้ว</small></div>
        <?php endif; ?>
    </section>

    <section class="settings-card" id="jhcis-exclusions">
        <div class="settings-heading">
            <div><span class="settings-number">05</span><h2>รหัส JHCIS ที่ยกเว้นการแมพ</h2><p>ซ่อนรหัสที่ยังไม่แมพจากรายการรอแมพและรายงานล่าสุด ข้อมูลต้นฉบับยังตรวจสอบได้จากประวัติและ CSV</p></div>
            <span class="connection-badge"><?= number_format(count($jhcisExclusions)) ?> รหัส</span>
        </div>
        <?php if ($unmapped['jhcis']): ?>
            <form action="actions.php" method="post" class="settings-form" data-jhcis-exclusion-form>
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_jhcis_exclusion">
                <div class="exclusion-fields">
                    <label><span>รหัส JHCIS</span><input name="drugcode" list="exclusion-jhcis-codes" maxlength="100" required autocomplete="off" placeholder="ค้นหาชื่อหรือรหัสยา" data-unmapped-drug>
                        <datalist id="exclusion-jhcis-codes">
                            <?php foreach ($unmapped['jhcis'] as $row): ?>
                                <option value="<?= e($row['code']) ?>" data-name="<?= e($row['drug_name'] ?? '') ?>"><?= e($row['drug_name'] ?? '') ?></option>
                            <?php endforeach; ?>
                        </datalist>
                    </label>
                    <label><span>ชื่อยา / รายการ</span><input name="drug_name" maxlength="255" data-unmapped-name placeholder="ระบุชื่อหากชุดข้อมูลไม่มีชื่อ"></label>
                    <label><span>เหตุผล (ไม่บังคับ)</span><input name="reason" maxlength="255"></label>
                    <button class="primary-small" type="submit">เพิ่มรหัสยกเว้น</button>
                </div>
            </form>
        <?php else: ?>
            <div class="unmapped-empty"><b>ไม่มีรหัส JHCIS ที่ยังไม่แมพให้เลือก</b><small>เลือกรหัสได้เมื่อมีข้อมูล JHCIS รอบปัจจุบันหรือรอบล่าสุด</small></div>
        <?php endif; ?>
        <?php if ($jhcisExclusions): ?>
            <div class="table-wrap exclusion-table">
                <table aria-label="รายการรหัส JHCIS ที่ยกเว้น"><thead><tr><th>รหัส JHCIS</th><th>ชื่อยา / รายการ</th><th>เหตุผล</th><th class="row-actions">จัดการ</th></tr></thead>
                    <tbody>
                    <?php foreach ($jhcisExclusions as $row): ?>
                        <tr>
                            <td><code><?= e($row['drugcode']) ?></code></td>
                            <td><?= e($row['drug_name']) ?><?php if ($row['mapping_id'] !== null): ?><small>มีคู่แมปแล้วและยังแสดงในรายงาน</small><?php endif; ?></td>
                            <td><?= e($row['reason'] !== '' ? $row['reason'] : '—') ?></td>
                            <td class="row-actions"><form action="actions.php" method="post">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="restore_jhcis_exclusion">
                                <input type="hidden" name="drugcode" value="<?= e($row['drugcode']) ?>">
                                <button class="outline-btn" type="submit" aria-label="คืนรหัส <?= e($row['drugcode']) ?>">คืนรหัส</button>
                            </form></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="settings-card danger-zone" id="cleanup">
        <div class="settings-heading"><div><span class="settings-number">06</span><h2>ล้างข้อมูล</h2><p>ไม่กระทบตารางแมปรหัสยา รายการยกเว้น และไฟล์ตัวอย่าง</p></div><span class="connection-badge warning">โปรดระวัง</span></div>
        <div class="cleanup-list">
            <div><div><b>ข้อมูลชั่วคราวรอบปัจจุบัน</b><small>INVC <?= number_format((int) $draft['invc_rows']) ?> แถว · JHCIS <?= number_format((int) $draft['jhcis_rows']) ?> แถว รวมถึง Preview ที่ยังไม่ยืนยัน</small></div><form action="actions.php" method="post" onsubmit="return confirm('ยืนยันการล้างข้อมูลชั่วคราวรอบปัจจุบัน?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="clear_draft"><button class="danger-button" type="submit">ล้างข้อมูลชั่วคราว</button></form></div>
            <div><div><b>ประวัติการเปรียบเทียบทั้งหมด</b><small><?= number_format($historyCount) ?> รอบ · เมื่อล้างแล้วไม่สามารถเรียกคืนจากหน้าเว็บได้</small></div><form action="actions.php" method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="clear_history"><input class="confirm-input" name="confirm_text" placeholder="พิมพ์ ล้างประวัติ"><button class="danger-button" type="submit">ล้างประวัติ</button></form></div>
        </div>
    </section>
</main>
<?php if ($flash && $flash['type'] === 'error'): ?>
<dialog class="alert-dialog" data-settings-alert aria-labelledby="settings-alert-title" aria-describedby="settings-alert-message">
    <div class="alert-dialog-icon" aria-hidden="true">!</div>
    <p class="eyebrow">ตรวจพบข้อมูลซ้ำหรือไม่ถูกต้อง</p>
    <h2 id="settings-alert-title">ไม่สามารถบันทึกรายการได้</h2>
    <p id="settings-alert-message"><?= e($flash['message']) ?></p>
    <button type="button" class="primary-small" data-close-settings-alert autofocus>รับทราบและกลับไปตรวจสอบ</button>
</dialog>
<?php endif; ?>
<footer><span>คลังยาตรงกันไหม · <?= e($config['app_version']) ?></span><span>หน้าตั้งค่าสำหรับผู้ดูแลระบบ</span></footer>
<script src="assets/app.js?v=<?= (int) filemtime(__DIR__ . '/assets/app.js') ?>"></script>
</body>
</html>
