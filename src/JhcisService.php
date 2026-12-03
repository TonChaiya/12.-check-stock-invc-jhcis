<?php

declare(strict_types=1);

final class JhcisService
{
    private const DRUG_TYPES = ['01', '03', '04', '10', '11'];

    public function __construct(private PDO $projectPdo, private array $connection)
    {
    }

    public static function connect(array $connection): PDO
    {
        $charset = self::charset((string) ($connection['charset'] ?? 'utf8mb4'));
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $connection['host'] ?? '127.0.0.1',
            $connection['port'] ?? '3306',
            $connection['name'] ?? 'jhcisdb',
            $charset
        );
        $pdo = new PDO($dsn, (string) ($connection['user'] ?? ''), (string) ($connection['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 8,
        ]);
        $pdo->exec('SET NAMES ' . ($charset === 'utf8mb4' ? 'utf8' : $charset));
        return $pdo;
    }

    public static function testConnection(array $connection): array
    {
        $pdo = self::connect($connection);
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $required = [
            'cdrug' => ['drugcode', 'drugname', 'drugtype', 'drugflag'],
            'drugrepositorytakendetail' => ['takenno', 'drugcode', 'lotno', 'dateexpire', 'packamount', 'lotamount'],
            'drugrepositoryoutdetail' => ['drugcode', 'lotno', 'dateexpire', 'packamount', 'lotamount'],
        ];
        $database = (string) ($connection['name'] ?? '');
        $stmt = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?');
        $stmt->execute([$database]);
        $available = [];
        foreach ($stmt->fetchAll() as $column) {
            $available[strtolower($column['TABLE_NAME'])][strtolower($column['COLUMN_NAME'])] = true;
        }
        $missing = [];
        foreach ($required as $table => $columns) {
            foreach ($columns as $column) {
                if (empty($available[$table][$column])) {
                    $missing[] = $table . '.' . $column;
                }
            }
        }
        if ($missing) {
            throw new RuntimeException('เชื่อมต่อได้ แต่ไม่พบโครงสร้าง JHCIS ที่ต้องใช้: ' . implode(', ', $missing));
        }
        $count = (int) $pdo->query("SELECT COUNT(*) FROM cdrug WHERE drugflag = '1' AND drugtype IN ('01','03','04','10','11')")->fetchColumn();
        return ['version' => $version, 'eligible_drugs' => $count];
    }

    public function fetchAndStorePreview(): array
    {
        $pdo = self::connect($this->connection);
        $rows = $this->displayRows($pdo->query($this->inventorySql())->fetchAll());
        $token = bin2hex(random_bytes(32));
        $total = 0.0;
        $negative = 0;
        $soldOut = 0;
        foreach ($rows as $row) {
            $total += (float) $row['sum_qty'];
            if ((float) $row['qty1'] < 0) {
                $negative++;
            }
            if ($row['stock_status'] === 'sold_out') {
                $soldOut++;
            }
        }
        $label = sprintf('JHCISDB %s/%s', $this->connection['host'] ?? '', $this->connection['name'] ?? '');

        $this->projectPdo->beginTransaction();
        try {
            $this->projectPdo->exec('DELETE FROM jhcis_previews WHERE expires_at < NOW()');
            $header = $this->projectPdo->prepare('INSERT INTO jhcis_previews (token, source_label, row_count, total_sum_qty, negative_count, fetched_at, expires_at) VALUES (?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 30 MINUTE))');
            $header->execute([$token, $label, count($rows), $total, $negative]);
            $insert = $this->projectPdo->prepare('INSERT INTO jhcis_preview_rows (preview_token, drugcode, drug_name, drug_type, qty1, packing, sum_qty, source_row) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($rows as $index => $row) {
                $insert->execute([$token, $row['drugcode'], $row['drug_name'], $row['drug_type'], $row['qty1'], $row['packing'], $row['sum_qty'], $index + 1]);
            }
            $this->projectPdo->commit();
        } catch (Throwable $e) {
            $this->projectPdo->rollBack();
            throw $e;
        }

        $stored = $this->projectPdo->prepare('SELECT fetched_at FROM jhcis_previews WHERE token = ?');
        $stored->execute([$token]);
        $fetchedAt = (string) $stored->fetchColumn();
        return [
            'token' => $token,
            'source' => $label,
            'row_count' => count($rows),
            'total_sum_qty' => $total,
            'negative_count' => $negative,
            'sold_out_count' => $soldOut,
            'fetched_at' => $fetchedAt,
            'rows' => array_slice($rows, 0, 500),
            'truncated' => count($rows) > 500,
        ];
    }

    public function drugStatuses(array $drugcodes): array
    {
        $codes = [];
        foreach ($drugcodes as $drugcode) {
            $code = trim((string) $drugcode);
            if ($code !== '') {
                $codes[$code] = $code;
            }
        }
        if (!$codes) {
            return [];
        }

        $pdo = self::connect($this->connection);
        $statuses = [];
        foreach (array_chunk(array_values($codes), 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $pdo->prepare("SELECT drugcode, drugflag, drugtype, drugname FROM cdrug WHERE drugcode IN ({$placeholders})");
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll() as $row) {
                $statuses[trim((string) $row['drugcode'])] = [
                    'drugflag' => trim((string) $row['drugflag']),
                    'drugtype' => trim((string) $row['drugtype']),
                    'drugname' => (string) $row['drugname'],
                ];
            }
        }
        return $statuses;
    }

    private function inventorySql(): string
    {
        return <<<'SQL'
SELECT
    c.drugtype AS drug_type,
    c.drugcode AS drugcode,
    c.drugname AS drug_name,
    lots.lotno AS lot_no,
    lots.dateexpire AS date_expire,
    lots.received_qty,
    lots.latest_taken_no,
    stock.packamount AS packing,
    stock.qty1 AS qty1,
    stock.qty1 * stock.packamount AS sum_qty
FROM cdrug c
LEFT JOIN (
    SELECT
        movement.drugcode,
        movement.packamount,
        SUM(movement.quantity) AS qty1
    FROM (
        SELECT drugcode, packamount, lotamount AS quantity
        FROM drugrepositorytakendetail
        UNION ALL
        SELECT drugcode, packamount, -lotamount AS quantity
        FROM drugrepositoryoutdetail
    ) movement
    GROUP BY movement.drugcode, movement.packamount
) stock ON stock.drugcode = c.drugcode
LEFT JOIN (
    SELECT
        drugcode,
        packamount,
        TRIM(lotno) AS lotno,
        dateexpire,
        SUM(lotamount) AS received_qty,
        MAX(takenno) AS latest_taken_no
    FROM drugrepositorytakendetail
    GROUP BY drugcode, packamount, TRIM(lotno), dateexpire
) lots ON lots.drugcode = stock.drugcode AND lots.packamount = stock.packamount
WHERE c.drugflag = '1'
  AND c.drugtype IN ('01','03','04','10','11')
ORDER BY c.drugname, c.drugcode, stock.packamount, lots.dateexpire DESC, lots.latest_taken_no DESC, lots.lotno DESC
SQL;
    }

    private function displayRows(array $rawRows): array
    {
        $byDrug = [];
        foreach ($rawRows as $row) {
            $byDrug[(string) $row['drugcode']][] = $row;
        }

        $rows = [];
        foreach ($byDrug as $drugRows) {
            $byPacking = [];
            foreach ($drugRows as $row) {
                $byPacking[(string) ($row['packing'] ?? '')][] = $row;
            }

            $hasStock = false;
            foreach ($byPacking as $packingRows) {
                $remaining = (float) ($packingRows[0]['qty1'] ?? 0);
                $packing = (float) ($packingRows[0]['packing'] ?? 0);
                if ($remaining <= 0 || $packing <= 0) {
                    continue;
                }

                $hasStock = true;
                foreach ($packingRows as $row) {
                    $received = max(0.0, (float) ($row['received_qty'] ?? 0));
                    $lotRemaining = min($remaining, $received);
                    if ($lotRemaining <= 0) {
                        continue;
                    }
                    $row['qty1'] = $lotRemaining;
                    $row['sum_qty'] = $lotRemaining * $packing;
                    $row['stock_status'] = 'in_stock';
                    $rows[] = $row;
                    $remaining -= $lotRemaining;
                    if ($remaining <= 0.000001) {
                        break;
                    }
                }

                if ($remaining > 0.000001) {
                    $row = $packingRows[0];
                    $row['lot_no'] = '';
                    $row['date_expire'] = null;
                    $row['qty1'] = $remaining;
                    $row['sum_qty'] = $remaining * $packing;
                    $row['stock_status'] = 'in_stock';
                    $rows[] = $row;
                }
            }

            if ($hasStock) {
                continue;
            }

            $row = $drugRows[0];
            $row['lot_no'] = '';
            $row['date_expire'] = null;
            $row['packing'] = 0;
            $row['qty1'] = 0;
            $row['sum_qty'] = 0;
            $row['stock_status'] = 'sold_out';
            $rows[] = $row;
        }

        return $rows;
    }

    private static function charset(string $charset): string
    {
        return in_array($charset, ['utf8mb4', 'utf8', 'tis620', 'latin1'], true) ? $charset : 'utf8mb4';
    }
}
