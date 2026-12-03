<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$action = '';
try {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'load_invc_draft') {
        validate_excel_upload($_FILES['invc_file'] ?? [], $config['max_upload_bytes']);
        $count = $service->loadInvcDraft($_FILES['invc_file']);
        flash('success', "เตรียมข้อมูล INVC แล้ว {$count} แถว");
        header('Location: index.php#import');
        exit;
    }
    if ($action === 'load_jhcis_excel_draft') {
        validate_excel_upload($_FILES['jhcis_file'] ?? [], $config['max_upload_bytes']);
        $count = $service->loadJhcisExcelDraft($_FILES['jhcis_file']);
        flash('success', "เตรียมข้อมูล JHCIS จาก Excel แล้ว {$count} แถว");
        header('Location: index.php#import');
        exit;
    }
    if ($action === 'process_draft') {
        $batchId = $service->processCurrentDraft();
        flash('success', 'ประมวลผลเปรียบเทียบยอดคงคลังเรียบร้อยแล้ว');
        header('Location: index.php?batch=' . $batchId . '#report');
        exit;
    }
    if ($action === 'import_comparison') {
        validate_excel_upload($_FILES['invc_file'] ?? [], $config['max_upload_bytes']);
        validate_excel_upload($_FILES['jhcis_file'] ?? [], $config['max_upload_bytes']);
        $batchId = $service->importComparison($_FILES['invc_file'], $_FILES['jhcis_file']);
        flash('success', 'นำเข้าข้อมูล INVC และ JHCIS สำเร็จ พร้อมแสดงผลเปรียบเทียบแล้ว');
        header('Location: index.php?batch=' . $batchId . '#report');
        exit;
    }
    if ($action === 'replace_mappings') {
        validate_excel_upload($_FILES['mapping_file'] ?? [], $config['max_upload_bytes']);
        $count = $service->replaceMappings($_FILES['mapping_file']['tmp_name']);
        flash('success', "อัปเดตตารางแมปรหัสยาแล้ว {$count} รายการ");
        header('Location: index.php#mappings');
        exit;
    }
    if ($action === 'create_mapping') {
        $service->createMapping((string) ($_POST['working_code'] ?? ''), (string) ($_POST['drugcode'] ?? ''), (string) ($_POST['drug_name'] ?? ''));
        flash('success', 'เพิ่มรายการยาในตารางแมปแล้ว');
        header('Location: index.php#mappings');
        exit;
    }
    if ($action === 'create_mapping_settings') {
        $service->createMapping((string) ($_POST['working_code'] ?? ''), (string) ($_POST['drugcode'] ?? ''), (string) ($_POST['drug_name'] ?? ''));
        flash('success', 'บันทึกคู่รหัสยาแล้ว รายการถูกนำออกจากรหัสที่รอแมพ');
        header('Location: settings.php#unmapped');
        exit;
    }
    if ($action === 'update_mapping') {
        $service->updateMapping((int) ($_POST['id'] ?? 0), (string) ($_POST['working_code'] ?? ''), (string) ($_POST['drugcode'] ?? ''), (string) ($_POST['drug_name'] ?? ''));
        flash('success', 'แก้ไขรายการยาเรียบร้อยแล้ว');
        header('Location: index.php#mappings');
        exit;
    }
    if ($action === 'add_jhcis_exclusion') {
        $service->addJhcisExclusion((string) ($_POST['drugcode'] ?? ''), (string) ($_POST['drug_name'] ?? ''), (string) ($_POST['reason'] ?? ''));
        flash('success', 'เพิ่มรหัส JHCIS ในรายการยกเว้นแล้ว');
        header('Location: settings.php#jhcis-exclusions');
        exit;
    }
    if ($action === 'restore_jhcis_exclusion') {
        $service->restoreJhcisExclusion((string) ($_POST['drugcode'] ?? ''));
        flash('success', 'นำรหัส JHCIS ออกจากรายการยกเว้นแล้ว');
        header('Location: settings.php#jhcis-exclusions');
        exit;
    }
    if ($action === 'delete_mapping') {
        $service->deleteMapping((int) ($_POST['id'] ?? 0));
        flash('success', 'ลบรายการยาออกจากตารางแมปแล้ว');
        header('Location: index.php#mappings');
        exit;
    }
    if ($action === 'save_project_settings') {
        $saved = $settingsStore->load()['project_db'] ?? [];
        $values = database_settings_from_post($saved);
        test_project_connection($values);
        $settingsStore->saveSection('project_db', $values);
        flash('success', 'บันทึกและทดสอบการเชื่อมต่อฐานโปรเจกต์สำเร็จ');
        header('Location: settings.php#project-db');
        exit;
    }
    if ($action === 'save_jhcis_settings') {
        $saved = $settingsStore->load()['jhcis_db'] ?? [];
        $values = database_settings_from_post($saved, true);
        $result = JhcisService::testConnection($values);
        $settingsStore->saveSection('jhcis_db', $values);
        flash('success', 'เชื่อมต่อ JHCISDB สำเร็จ พบรายการที่เข้าเงื่อนไข ' . number_format($result['eligible_drugs']) . ' รายการ');
        header('Location: settings.php#jhcis-db');
        exit;
    }
    if ($action === 'save_invc_settings') {
        $values = InvcService::settings($_POST, $config['invc_db']);
        $result = (new InvcService($values))->fetch();
        $settingsStore->saveSection('invc_db', $values);
        unset($_SESSION['invc_preview']);
        flash('success', 'ทดสอบและบันทึก INVC สำเร็จ · ' . $result['kind'] . ' · ' . count($result['rows']) . ' แถว');
        header('Location: settings.php#invc-db');
        exit;
    }
    if ($action === 'clear_draft') {
        $service->clearCurrentDraft();
        flash('success', 'ล้างข้อมูลชั่วคราวแล้ว');
        header('Location: settings.php#cleanup');
        exit;
    }
    if ($action === 'clear_history') {
        if ((string) ($_POST['confirm_text'] ?? '') !== 'ล้างประวัติ') {
            throw new RuntimeException('กรุณาพิมพ์คำว่า ล้างประวัติ เพื่อยืนยัน');
        }
        $service->clearHistory();
        flash('success', 'ล้างประวัติการเปรียบเทียบแล้ว โดยไม่กระทบตารางแมปรหัสยา');
        header('Location: settings.php#cleanup');
        exit;
    }
    throw new RuntimeException('ไม่พบคำสั่งที่ร้องขอ');
} catch (Throwable $e) {
    flash('error', $e->getMessage());
    $settingsActions = ['create_mapping_settings', 'save_project_settings', 'save_jhcis_settings', 'save_invc_settings',
        'add_jhcis_exclusion', 'restore_jhcis_exclusion', 'clear_draft', 'clear_history'];
    $settingsLocation = match ($action) {
        'create_mapping_settings' => 'settings.php#unmapped',
        'save_invc_settings' => 'settings.php#invc-db',
        'add_jhcis_exclusion', 'restore_jhcis_exclusion' => 'settings.php#jhcis-exclusions',
        default => 'settings.php',
    };
    header('Location: ' . (in_array($action, $settingsActions, true) ? $settingsLocation : 'index.php'));
    exit;
}

function database_settings_from_post(array $saved, bool $withCharset = false): array
{
    $values = [
        'host' => trim((string) ($_POST['host'] ?? '')),
        'port' => trim((string) ($_POST['port'] ?? '3306')),
        'name' => trim((string) ($_POST['name'] ?? '')),
        'user' => trim((string) ($_POST['user'] ?? '')),
        'pass' => (string) ($_POST['pass'] ?? ''),
    ];
    if ($values['pass'] === '') {
        $values['pass'] = (string) ($saved['pass'] ?? '');
    }
    if ($withCharset) {
        $values['charset'] = (string) ($_POST['charset'] ?? 'utf8mb4');
    }
    if ($values['host'] === '' || $values['port'] === '' || $values['name'] === '' || $values['user'] === '') {
        throw new RuntimeException('กรุณากรอกข้อมูลการเชื่อมต่อให้ครบ');
    }
    if (!ctype_digit($values['port']) || (int) $values['port'] < 1 || (int) $values['port'] > 65535) {
        throw new RuntimeException('Port ไม่ถูกต้อง');
    }
    return $values;
}

function test_project_connection(array $values): void
{
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $values['host'], $values['port'], $values['name']);
    $test = new PDO($dsn, $values['user'], $values['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
    $test->query('SELECT 1')->fetchColumn();
}
