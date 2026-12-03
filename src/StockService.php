<?php

declare(strict_types=1);

final class StockService
{
    public function __construct(private PDO $pdo, private ExcelImporter $excel)
    {
    }

    public function seedMappingsIfEmpty(string $path): void
    {
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM drug_code_maps')->fetchColumn() > 0 || !is_file($path)) {
            return;
        }
        $this->replaceMappings($path);
    }

    public function replaceMappings(string $path): int
    {
        $rows = $this->excel->read($path, ['working_code', 'drugcode', 'name']);
        $seenWorking = [];
        $seenDrug = [];
        foreach ($rows as $row) {
            $working = $this->code($row['working-code'] ?? '');
            $drug = $this->code($row['drugcode'] ?? '');
            if ($working === '' || $drug === '' || trim((string) ($row['name'] ?? '')) === '') {
                throw new RuntimeException('ไฟล์แมปมีข้อมูลว่างในแถวที่ ' . $row['_source_row']);
            }
            if (isset($seenWorking[$working]) || isset($seenDrug[$drug])) {
                throw new RuntimeException('ไฟล์แมปมีรหัสซ้ำในแถวที่ ' . $row['_source_row']);
            }
            $seenWorking[$working] = true;
            $seenDrug[$drug] = true;
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec('DELETE FROM drug_code_maps');
            $insert = $this->pdo->prepare('INSERT INTO drug_code_maps (working_code, drugcode, drug_name) VALUES (?, ?, ?)');
            foreach ($rows as $row) {
                $insert->execute([
                    $this->code($row['working-code']),
                    $this->code($row['drugcode']),
                    trim((string) $row['name']),
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return count($rows);
    }

    public function createMapping(string $workingCode, string $drugcode, string $drugName): int
    {
        [$workingCode, $drugcode, $drugName] = $this->validateMapping($workingCode, $drugcode, $drugName);
        try {
            $stmt = $this->pdo->prepare('INSERT INTO drug_code_maps (working_code, drugcode, drug_name) VALUES (?, ?, ?)');
            $stmt->execute([$workingCode, $drugcode, $drugName]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException('working_code หรือ drugcode นี้มีอยู่แล้ว กรุณาตรวจสอบรหัส');
            }
            throw $e;
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function updateMapping(int $id, string $workingCode, string $drugcode, string $drugName): void
    {
        if ($id <= 0) {
            throw new RuntimeException('ไม่พบรายการยาที่ต้องการแก้ไข');
        }
        [$workingCode, $drugcode, $drugName] = $this->validateMapping($workingCode, $drugcode, $drugName);
        try {
            $stmt = $this->pdo->prepare('UPDATE drug_code_maps SET working_code = ?, drugcode = ?, drug_name = ? WHERE id = ?');
            $stmt->execute([$workingCode, $drugcode, $drugName, $id]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException('working_code หรือ drugcode นี้ซ้ำกับรายการอื่น');
            }
            throw $e;
        }
        if ($stmt->rowCount() === 0 && !$this->mappingExists($id)) {
            throw new RuntimeException('ไม่พบรายการยาที่ต้องการแก้ไข');
        }
    }

    public function deleteMapping(int $id): void
    {
        if ($id <= 0) {
            throw new RuntimeException('ไม่พบรายการยาที่ต้องการลบ');
        }
        $stmt = $this->pdo->prepare('DELETE FROM drug_code_maps WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('ไม่พบรายการยาที่ต้องการลบ');
        }
    }

    public function importComparison(array $invcFile, array $jhcisFile): int
    {
        $invcRows = $this->excel->read($invcFile['tmp_name'], ['working_code', 'QTY_ON_HAND', 'packing', 'sum-qty']);
        $jhcisRows = $this->excel->read($jhcisFile['tmp_name'], ['drugcode', 'qty1', 'packing', 'sum-qty']);
        $this->pdo->beginTransaction();
        try {
            $batch = $this->pdo->prepare('INSERT INTO comparison_batches (invc_filename, jhcis_filename, invc_rows, jhcis_rows) VALUES (?, ?, ?, ?)');
            $batch->execute([$invcFile['name'], $jhcisFile['name'], count($invcRows), count($jhcisRows)]);
            $batchId = (int) $this->pdo->lastInsertId();

            $insertInvc = $this->pdo->prepare('INSERT INTO invc_stock_rows (batch_id, working_code, qty_on_hand, packing, sum_qty, source_row) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($invcRows as $row) {
                $code = $this->code($row['working-code'] ?? '');
                if ($code === '') {
                    continue;
                }
                $insertInvc->execute([$batchId, $code, $this->number($row['qty-on-hand']), $this->number($row['packing']), $this->number($row['sum-qty']), $row['_source_row']]);
            }

            $insertJhcis = $this->pdo->prepare('INSERT INTO jhcis_stock_rows (batch_id, drugcode, qty1, packing, sum_qty, source_row) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($jhcisRows as $row) {
                $code = $this->code($row['drugcode'] ?? '');
                if ($code === '') {
                    continue;
                }
                $insertJhcis->execute([$batchId, $code, $this->number($row['qty1']), $this->number($row['packing']), $this->number($row['sum-qty']), $row['_source_row']]);
            }
            $this->pdo->commit();
            return $batchId;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function currentDraftSummary(): array
    {
        $id = $this->currentDraftId();
        $stmt = $this->pdo->prepare('SELECT * FROM comparison_drafts WHERE id = ?');
        $stmt->execute([$id]);
        $draft = $stmt->fetch();
        $draft['ready'] = !empty($draft['invc_source_name']) && !empty($draft['jhcis_source_name']);
        return $draft;
    }

    public function unmappedCodes(): array
    {
        $draft = $this->currentDraftSummary();
        $useDraft = (int) $draft['invc_rows'] > 0 || (int) $draft['jhcis_rows'] > 0;

        if ($useDraft) {
            $invcSql = <<<'SQL'
SELECT r.working_code AS code, SUM(r.sum_qty) AS total_qty, COUNT(*) AS line_count
FROM invc_draft_rows r
LEFT JOIN drug_code_maps m ON m.working_code = r.working_code
WHERE r.draft_id = ? AND m.id IS NULL
GROUP BY r.working_code
ORDER BY r.working_code
SQL;
            $jhcisSql = <<<'SQL'
SELECT r.drugcode AS code, MAX(NULLIF(TRIM(r.drug_name), '')) AS drug_name,
       SUM(r.sum_qty) AS total_qty, COUNT(*) AS line_count
FROM jhcis_draft_rows r
LEFT JOIN drug_code_maps m ON m.drugcode = r.drugcode
LEFT JOIN jhcis_mapping_exclusions x ON x.drugcode = r.drugcode
WHERE r.draft_id = ? AND m.id IS NULL AND x.drugcode IS NULL
GROUP BY r.drugcode
ORDER BY r.drugcode
SQL;
            $sourceId = (int) $draft['id'];
            $sourceLabel = 'ข้อมูลชั่วคราวรอบปัจจุบัน';
        } else {
            $sourceId = (int) $this->pdo->query('SELECT id FROM comparison_batches ORDER BY imported_at DESC, id DESC LIMIT 1')->fetchColumn();
            if ($sourceId === 0) {
                return ['source' => 'ยังไม่มีข้อมูลสำหรับค้นหารหัส', 'invc' => [], 'jhcis' => []];
            }
            $invcSql = <<<'SQL'
SELECT r.working_code AS code, SUM(r.sum_qty) AS total_qty, COUNT(*) AS line_count
FROM invc_stock_rows r
LEFT JOIN drug_code_maps m ON m.working_code = r.working_code
WHERE r.batch_id = ? AND m.id IS NULL
GROUP BY r.working_code
ORDER BY r.working_code
SQL;
            $jhcisSql = <<<'SQL'
SELECT stock.code, names.drug_name, stock.total_qty, stock.line_count
FROM (
    SELECT r.drugcode AS code, SUM(r.sum_qty) AS total_qty, COUNT(*) AS line_count
    FROM jhcis_stock_rows r
    LEFT JOIN drug_code_maps m ON m.drugcode = r.drugcode
    LEFT JOIN jhcis_mapping_exclusions x ON x.drugcode = r.drugcode
    WHERE r.batch_id = ? AND m.id IS NULL AND x.drugcode IS NULL
    GROUP BY r.drugcode
) stock
LEFT JOIN (
    SELECT d.processed_batch_id AS batch_id, r.drugcode, MAX(NULLIF(TRIM(r.drug_name), '')) AS drug_name
    FROM comparison_drafts d
    INNER JOIN jhcis_draft_rows r ON r.draft_id = d.id
    WHERE d.processed_batch_id = ?
    GROUP BY d.processed_batch_id, r.drugcode
) names ON names.batch_id = ? AND names.drugcode = stock.code
ORDER BY stock.code
SQL;
            $sourceLabel = 'ผลเปรียบเทียบรอบล่าสุด #' . $sourceId;
        }

        $invc = $this->pdo->prepare($invcSql);
        $invc->execute([$sourceId]);
        $jhcis = $this->pdo->prepare($jhcisSql);
        $jhcis->execute($useDraft ? [$sourceId] : [$sourceId, $sourceId, $sourceId]);

        return ['source' => $sourceLabel, 'invc' => $invc->fetchAll(), 'jhcis' => $jhcis->fetchAll()];
    }

    public function jhcisExclusions(): array
    {
        return $this->pdo->query(<<<'SQL'
SELECT x.drugcode, x.drug_name, x.reason, m.id AS mapping_id
FROM jhcis_mapping_exclusions x
LEFT JOIN drug_code_maps m ON m.drugcode = x.drugcode
ORDER BY x.drugcode
SQL)->fetchAll();
    }

    public function addJhcisExclusion(string $code, string $name, string $reason): void
    {
        $code = $this->code($code);
        $name = trim($name);
        $reason = trim($reason);
        if ($code === '' || mb_strlen($code) > 100 || mb_strlen($name) > 255 || mb_strlen($reason) > 255) {
            throw new RuntimeException('กรุณาตรวจสอบรหัส ชื่อยา และเหตุผล');
        }

        $exists = $this->pdo->prepare('SELECT 1 FROM drug_code_maps WHERE drugcode = ?');
        $exists->execute([$code]);
        if ($exists->fetchColumn()) {
            throw new RuntimeException('รหัสนี้มีคู่แมปแล้ว จึงไม่สามารถยกเว้นได้');
        }
        $exists = $this->pdo->prepare('SELECT 1 FROM jhcis_mapping_exclusions WHERE drugcode = ?');
        $exists->execute([$code]);
        if ($exists->fetchColumn()) {
            throw new RuntimeException('รหัสนี้อยู่ในรายการยกเว้นแล้ว');
        }

        $candidate = null;
        foreach ($this->unmappedCodes()['jhcis'] as $row) {
            if ((string) $row['code'] === $code) {
                $candidate = $row;
                break;
            }
        }
        if ($candidate === null) {
            throw new RuntimeException('กรุณาเลือกรหัส JHCIS ที่ยังไม่แมพจากข้อมูลรอบปัจจุบัน');
        }
        $name = trim((string) ($candidate['drug_name'] ?? '')) ?: $name;
        if ($name === '') {
            throw new RuntimeException('ชุดข้อมูลนี้ไม่มีชื่อยา กรุณาระบุชื่อก่อนบันทึก');
        }

        try {
            $insert = $this->pdo->prepare(<<<'SQL'
INSERT INTO jhcis_mapping_exclusions (drugcode, drug_name, reason)
SELECT ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM drug_code_maps WHERE drugcode = ?)
SQL);
            $insert->execute([$code, $name, $reason, $code]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException('รหัสนี้อยู่ในรายการยกเว้นแล้ว');
            }
            throw $e;
        }
        if ($insert->rowCount() === 0) {
            throw new RuntimeException('รหัสนี้มีคู่แมปแล้ว จึงไม่สามารถยกเว้นได้');
        }
    }

    public function restoreJhcisExclusion(string $code): void
    {
        $statement = $this->pdo->prepare('DELETE FROM jhcis_mapping_exclusions WHERE drugcode = ?');
        $statement->execute([$this->code($code)]);
        if ($statement->rowCount() === 0) {
            throw new RuntimeException('ไม่พบรหัสนี้ในรายการยกเว้น');
        }
    }

    public function loadInvcDraft(array $file): int
    {
        $rows = $this->excel->read($file['tmp_name'], ['working_code', 'QTY_ON_HAND', 'packing', 'sum-qty']);
        return $this->replaceInvcDraft($rows, $file['name'], $this->currentDraftId());
    }

    public function useInvcPreview(array $preview): int
    {
        if (empty($preview['rows']) || empty($preview['draft']['id'])) {
            throw new RuntimeException('ไม่พบข้อมูล INVC ที่ยืนยันได้');
        }
        return $this->replaceInvcDraft($preview['rows'], $preview['source'], (int) $preview['draft']['id'],
            $preview['fetched_at'], $preview['draft']);
    }

    private function replaceInvcDraft(array $rows, string $source, int $draftId, ?string $fetchedAt = null, ?array $expectedDraft = null): int
    {
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare("SELECT invc_source_name, invc_rows, invc_loaded_at FROM comparison_drafts WHERE id = ? AND status = 'draft' FOR UPDATE");
            $lock->execute([$draftId]);
            $current = $lock->fetch();
            if (!$current || ($expectedDraft !== null && array_diff_assoc($current, $expectedDraft))) {
                throw new RuntimeException('ข้อมูลชั่วคราวเปลี่ยนไปแล้ว กรุณาเปิดหน้าใหม่ก่อนนำเข้า INVC');
            }
            $this->pdo->prepare('DELETE FROM invc_draft_rows WHERE draft_id = ?')->execute([$draftId]);
            $insert = $this->pdo->prepare('INSERT INTO invc_draft_rows (draft_id, working_code, qty_on_hand, packing, sum_qty, source_row) VALUES (?, ?, ?, ?, ?, ?)');
            $count = 0;
            foreach ($rows as $row) {
                $code = $expectedDraft !== null ? $row['working-code'] : $this->code($row['working-code'] ?? '');
                if ($code === '') {
                    continue;
                }
                $insert->execute([$draftId, $code, $this->number($row['qty-on-hand']), $this->number($row['packing']), $this->number($row['sum-qty']), $row['_source_row']]);
                $count++;
            }
            $update = $this->pdo->prepare('UPDATE comparison_drafts SET invc_source_name = ?, invc_rows = ?, invc_loaded_at = COALESCE(?, NOW()) WHERE id = ?');
            $update->execute([$source, $count, $fetchedAt, $draftId]);
            $this->pdo->commit();
            return $count;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function loadJhcisExcelDraft(array $file): int
    {
        $rows = $this->excel->read($file['tmp_name'], ['drugcode', 'qty1', 'packing', 'sum-qty']);
        $draftId = $this->currentDraftId();
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM jhcis_draft_rows WHERE draft_id = ?')->execute([$draftId]);
            $insert = $this->pdo->prepare('INSERT INTO jhcis_draft_rows (draft_id, drugcode, drug_name, drug_type, qty1, packing, sum_qty, source_row) VALUES (?, ?, NULL, NULL, ?, ?, ?, ?)');
            $count = 0;
            foreach ($rows as $row) {
                $code = $this->code($row['drugcode'] ?? '');
                if ($code === '') {
                    continue;
                }
                $insert->execute([$draftId, $code, $this->number($row['qty1']), $this->number($row['packing']), $this->number($row['sum-qty']), $row['_source_row']]);
                $count++;
            }
            $update = $this->pdo->prepare("UPDATE comparison_drafts SET jhcis_source_type = 'excel', jhcis_source_name = ?, jhcis_rows = ?, jhcis_loaded_at = NOW() WHERE id = ?");
            $update->execute([$file['name'], $count, $draftId]);
            $this->pdo->commit();
            return $count;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function useJhcisPreview(string $token): int
    {
        $preview = $this->pdo->prepare('SELECT * FROM jhcis_previews WHERE token = ? AND expires_at >= NOW()');
        $preview->execute([$token]);
        $header = $preview->fetch();
        if (!$header) {
            throw new RuntimeException('ข้อมูลตัวอย่างหมดอายุ กรุณาดึงจาก JHCISDB ใหม่');
        }
        $draftId = $this->currentDraftId();
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM jhcis_draft_rows WHERE draft_id = ?')->execute([$draftId]);
            $copy = $this->pdo->prepare('INSERT INTO jhcis_draft_rows (draft_id, drugcode, drug_name, drug_type, qty1, packing, sum_qty, source_row) SELECT ?, drugcode, drug_name, drug_type, qty1, packing, sum_qty, source_row FROM jhcis_preview_rows WHERE preview_token = ?');
            $copy->execute([$draftId, $token]);
            $count = $copy->rowCount();
            $update = $this->pdo->prepare("UPDATE comparison_drafts SET jhcis_source_type = 'database', jhcis_source_name = ?, jhcis_rows = ?, jhcis_loaded_at = ? WHERE id = ?");
            $update->execute([$header['source_label'], $count, $header['fetched_at'], $draftId]);
            $this->pdo->prepare('DELETE FROM jhcis_previews WHERE token = ?')->execute([$token]);
            $this->pdo->commit();
            return $count;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function processCurrentDraft(): int
    {
        $draft = $this->currentDraftSummary();
        if (!$draft['ready']) {
            throw new RuntimeException('ต้องมีข้อมูล INVC และ JHCIS ครบก่อนประมวลผล');
        }
        $this->pdo->beginTransaction();
        try {
            $batch = $this->pdo->prepare('INSERT INTO comparison_batches (invc_filename, jhcis_filename, invc_rows, jhcis_rows) VALUES (?, ?, ?, ?)');
            $batch->execute([$draft['invc_source_name'], $draft['jhcis_source_name'], $draft['invc_rows'], $draft['jhcis_rows']]);
            $batchId = (int) $this->pdo->lastInsertId();
            $invc = $this->pdo->prepare('INSERT INTO invc_stock_rows (batch_id, working_code, qty_on_hand, packing, sum_qty, source_row) SELECT ?, working_code, qty_on_hand, packing, sum_qty, source_row FROM invc_draft_rows WHERE draft_id = ?');
            $invc->execute([$batchId, $draft['id']]);
            $jhcis = $this->pdo->prepare('INSERT INTO jhcis_stock_rows (batch_id, drugcode, qty1, packing, sum_qty, source_row) SELECT ?, drugcode, qty1, packing, sum_qty, source_row FROM jhcis_draft_rows WHERE draft_id = ?');
            $jhcis->execute([$batchId, $draft['id']]);
            $done = $this->pdo->prepare("UPDATE comparison_drafts SET status = 'processed', processed_batch_id = ? WHERE id = ? AND status = 'draft'");
            $done->execute([$batchId, $draft['id']]);
            $this->pdo->commit();
            return $batchId;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function clearCurrentDraft(): void
    {
        $id = $this->currentDraftId();
        $this->pdo->prepare('DELETE FROM comparison_drafts WHERE id = ?')->execute([$id]);
        $this->pdo->exec('DELETE FROM jhcis_previews');
    }

    public function clearHistory(): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec("DELETE FROM comparison_drafts WHERE status = 'processed'");
            $this->pdo->exec('DELETE FROM comparison_batches');
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function comparisonRows(int $batchId, bool $applyJhcisExclusions = false): array
    {
        $sql = <<<'SQL'
WITH invc AS (
    SELECT working_code, SUM(sum_qty) invc_qty, COUNT(*) invc_lines
    FROM invc_stock_rows WHERE batch_id = :batch1 GROUP BY working_code
), jhcis AS (
    SELECT drugcode, SUM(sum_qty) jhcis_qty, COUNT(*) jhcis_lines
    FROM jhcis_stock_rows WHERE batch_id = :batch2 GROUP BY drugcode
), mapped AS (
    SELECT m.working_code, m.drugcode, m.drug_name,
           i.invc_qty, j.jhcis_qty, i.invc_lines, j.jhcis_lines, 0 unmapped
    FROM drug_code_maps m
    LEFT JOIN invc i ON i.working_code = m.working_code
    LEFT JOIN jhcis j ON j.drugcode = m.drugcode
), invc_unmapped AS (
    SELECT i.working_code, NULL drugcode, CONCAT('ไม่พบรหัสในตารางแมป: ', i.working_code) drug_name,
           i.invc_qty, NULL jhcis_qty, i.invc_lines, NULL jhcis_lines, 1 unmapped
    FROM invc i LEFT JOIN drug_code_maps m ON m.working_code = i.working_code
    WHERE m.id IS NULL
), jhcis_unmapped AS (
    SELECT NULL working_code, j.drugcode, CONCAT('ไม่พบรหัสในตารางแมป: ', j.drugcode) drug_name,
           NULL invc_qty, j.jhcis_qty, NULL invc_lines, j.jhcis_lines, 1 unmapped
    FROM jhcis j LEFT JOIN drug_code_maps m ON m.drugcode = j.drugcode
    WHERE m.id IS NULL
      AND (:apply_exclusions = 0 OR NOT EXISTS (
          SELECT 1 FROM jhcis_mapping_exclusions x WHERE x.drugcode = j.drugcode
      ))
)
SELECT *,
       CASE
         WHEN unmapped = 1 THEN 'unmapped'
         WHEN invc_qty IS NULL OR jhcis_qty IS NULL THEN 'missing'
         WHEN ABS(invc_qty - jhcis_qty) < 0.0001 THEN 'matched'
         ELSE 'mismatched'
       END status,
       COALESCE(invc_qty, 0) - COALESCE(jhcis_qty, 0) difference
FROM (
    SELECT * FROM mapped
    UNION ALL SELECT * FROM invc_unmapped
    UNION ALL SELECT * FROM jhcis_unmapped
) results
ORDER BY CASE
           WHEN unmapped = 1 THEN 0
           WHEN invc_qty IS NULL OR jhcis_qty IS NULL THEN 1
           WHEN ABS(invc_qty - jhcis_qty) >= 0.0001 THEN 2
           ELSE 3
         END,
         drug_name, working_code, drugcode
SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['batch1' => $batchId, 'batch2' => $batchId, 'apply_exclusions' => (int) $applyJhcisExclusions]);
        return $stmt->fetchAll();
    }

    private function code(mixed $value): string
    {
        if (is_float($value) && floor($value) === $value) {
            return number_format($value, 0, '.', '');
        }
        return trim((string) $value);
    }

    private function currentDraftId(): int
    {
        $id = (int) $this->pdo->query("SELECT id FROM comparison_drafts WHERE status = 'draft' ORDER BY id DESC LIMIT 1")->fetchColumn();
        if ($id > 0) {
            return $id;
        }
        $this->pdo->exec("INSERT INTO comparison_drafts (status) VALUES ('draft')");
        return (int) $this->pdo->lastInsertId();
    }

    private function validateMapping(string $workingCode, string $drugcode, string $drugName): array
    {
        $workingCode = $this->code($workingCode);
        $drugcode = $this->code($drugcode);
        $drugName = trim($drugName);
        if ($workingCode === '' || $drugcode === '' || $drugName === '') {
            throw new RuntimeException('กรุณากรอก working_code, drugcode และชื่อยาให้ครบ');
        }
        if (mb_strlen($workingCode) > 100 || mb_strlen($drugcode) > 100 || mb_strlen($drugName) > 255) {
            throw new RuntimeException('ข้อมูลยาวเกินกว่าที่ระบบรองรับ');
        }
        return [$workingCode, $drugcode, $drugName];
    }

    private function mappingExists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM drug_code_maps WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    private function number(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        $normalized = str_replace(',', '', trim((string) $value));
        if (!is_numeric($normalized)) {
            throw new RuntimeException('พบจำนวนที่ไม่ใช่ตัวเลข: ' . (string) $value);
        }
        return $normalized;
    }
}
