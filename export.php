<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$batchId = max(0, (int) ($_GET['batch'] ?? 0));
if (!$batchId) {
    http_response_code(404);
    exit('ไม่พบรอบนำเข้า');
}
$batchStmt = $pdo->prepare('SELECT * FROM comparison_batches WHERE id = ?');
$batchStmt->execute([$batchId]);
$batch = $batchStmt->fetch();
if (!$batch) {
    http_response_code(404);
    exit('ไม่พบรอบนำเข้า');
}
$rows = $service->comparisonRows($batchId);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="drug-stock-comparison-' . $batchId . '.csv"');
$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['สถานะ', 'ชื่อยา', 'working_code', 'drugcode', 'INVC sum-qty', 'JHCIS sum-qty', 'ผลต่าง']);
foreach ($rows as $row) {
    fputcsv($out, [$row['status'], $row['drug_name'], $row['working_code'], $row['drugcode'], $row['invc_qty'], $row['jhcis_qty'], $row['difference']]);
}
fclose($out);
