<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Method not allowed');
    }
    verify_csrf();
    $payload = json_decode((string) file_get_contents('php://input'), true);
    $token = (string) ($payload['token'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        throw new RuntimeException('ข้อมูล Preview ไม่ถูกต้อง');
    }
    $count = $service->useJhcisPreview($token);
    echo json_encode(['ok' => true, 'count' => $count], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
