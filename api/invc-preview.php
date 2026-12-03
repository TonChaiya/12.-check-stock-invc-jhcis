<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

try {
    require dirname(__DIR__) . '/bootstrap.php';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo '{"ok":false}';
        exit;
    }
    verify_csrf();
    $request = json_decode(file_get_contents('php://input'), true);
    if (!is_array($request)) {
        throw new RuntimeException('คำขอ INVC ไม่ถูกต้อง');
    }

    if (($request['action'] ?? '') === 'preview') {
        unset($_SESSION['invc_preview']);
        $draft = $service->currentDraftSummary();
        $result = $invcService->fetch();
        $rows = $result['rows'];
        $preview = [
            'token' => bin2hex(random_bytes(32)),
            'source' => 'INVC SQL Server',
            'fetched_at' => date('Y-m-d H:i:s'),
            'expires_at' => time() + 1800,
            'draft' => array_intersect_key($draft, array_flip(['id', 'invc_source_name', 'invc_rows', 'invc_loaded_at'])),
            'rows' => $rows,
        ];
        if ($rows) {
            $_SESSION['invc_preview'] = $preview;
        }
        $response = [
            'token' => $rows ? $preview['token'] : null,
            'source' => $preview['source'],
            'fetched_at' => $preview['fetched_at'],
            'row_count' => count($rows),
            'packing_missing_count' => count(array_filter($rows, static fn (array $row): bool => $row['packing_missing'])),
            'rows' => array_slice($rows, 0, 500),
        ];
    } elseif (($request['action'] ?? '') === 'confirm') {
        $preview = $_SESSION['invc_preview'] ?? null;
        if (!InvcService::liveEnabled() || !$preview || $preview['expires_at'] < time()
            || !is_string($request['token'] ?? null) || !hash_equals($preview['token'], $request['token'])) {
            throw new RuntimeException('ข้อมูลตัวอย่าง INVC หมดอายุหรือไม่ถูกต้อง กรุณาดึงใหม่');
        }
        $response = ['count' => $service->useInvcPreview($preview)];
        unset($_SESSION['invc_preview']);
    } else {
        throw new RuntimeException('คำขอ INVC ไม่ถูกต้อง');
    }
    echo json_encode(['ok' => true, 'data' => $response], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code($error instanceof RuntimeException && !$error instanceof PDOException ? 422 : 500);
    $message = http_response_code() === 422 ? $error->getMessage() : 'ไม่สามารถเตรียมข้อมูล INVC ได้';
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
