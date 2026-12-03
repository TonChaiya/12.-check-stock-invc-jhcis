<?php

declare(strict_types=1);

ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/SettingsStore.php';
require __DIR__ . '/src/Database.php';
require __DIR__ . '/src/ExcelImporter.php';
require __DIR__ . '/src/StockService.php';
require __DIR__ . '/src/JhcisService.php';
require __DIR__ . '/src/InvcService.php';

$baseConfig = require __DIR__ . '/config.php';
$settingsStore = new SettingsStore(__DIR__ . '/storage');
$config = $settingsStore->mergedConfig($baseConfig);
date_default_timezone_set($config['timezone']);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$database = new Database($config);
$pdo = $database->ensureSchema();
$service = new StockService($pdo, new ExcelImporter());
$jhcisService = new JhcisService($pdo, $config['jhcis_db']);
$invcService = new InvcService($config['invc_db']);
$service->seedMappingsIfEmpty(__DIR__ . '/code-map/drugs_code_map.xlsx');

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    $provided = (string) ($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!hash_equals($_SESSION['csrf'] ?? '', $provided)) {
        throw new RuntimeException('เซสชันหมดอายุ กรุณาลองใหม่');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = compact('type', 'message');
}

function validate_excel_upload(array $file, int $maxBytes): void
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('กรุณาเลือกไฟล์ Excel ให้ครบ');
    }
    if (($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('ไฟล์มีขนาดเกิน 20 MB');
    }
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, ['xlsx', 'xls'], true)) {
        throw new RuntimeException('รองรับเฉพาะไฟล์ .xlsx และ .xls');
    }
}
