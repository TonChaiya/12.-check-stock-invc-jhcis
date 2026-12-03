<?php

declare(strict_types=1);

final class InvcService
{
    private const MAX_ROWS = 10000;
    private const METADATA_SQL = <<<'SQL'
SELECT o.type, c.name, TYPE_NAME(c.system_type_id) AS column_type
FROM sys.objects o JOIN sys.columns c ON c.object_id = o.object_id
WHERE o.object_id = OBJECT_ID(N'dbo.INV_MD') AND o.type IN ('U', 'V')
SQL;
    private const STOCK_SQL = <<<'SQL'
SELECT WORKING_CODE, DRUG_NAME, CONVERT(varchar(80), QTY_ON_HAND, 2) AS QTY_ON_HAND,
       CONVERT(varchar(80), STD_RATIO3, 2) AS STD_RATIO3, SALE_UNIT, NOUSE
FROM dbo.INV_MD
WHERE NOUSE IS NULL OR UPPER(NOUSE) = 'N'
ORDER BY WORKING_CODE
SQL;
    private const WRITE_RIGHTS_SQL = <<<'SQL'
SELECT CASE WHEN COALESCE(HAS_PERMS_BY_NAME('dbo.INV_MD', 'OBJECT', 'INSERT'), 0) = 1
              OR COALESCE(HAS_PERMS_BY_NAME('dbo.INV_MD', 'OBJECT', 'UPDATE'), 0) = 1
              OR COALESCE(HAS_PERMS_BY_NAME('dbo.INV_MD', 'OBJECT', 'DELETE'), 0) = 1
              OR COALESCE(HAS_PERMS_BY_NAME('dbo.INV_MD', 'OBJECT', 'ALTER'), 0) = 1
            THEN 1 ELSE 0 END
SQL;

    public function __construct(private array $connection) {}

    public static function liveEnabled(): bool
    {
        return getenv('DRUGCHECK_INVC_LIVE') === '1';
    }

    public static function settings(array $input, array $saved): array
    {
        $password = (string) ($input['pass'] ?? '');
        $values = [
            'host' => trim((string) ($input['host'] ?? '')),
            'port' => trim((string) ($input['port'] ?? '')),
            'name' => trim((string) ($input['name'] ?? '')),
            'user' => trim((string) ($input['user'] ?? '')),
            'pass' => $password === '' ? ($saved['pass'] ?? '') : $password,
            'login_timeout' => self::boundedInteger($input['login_timeout'] ?? 5, 1, 30),
            'query_timeout' => self::boundedInteger($input['query_timeout'] ?? 15, 1, 60),
            'trust_certificate' => ($input['trust_certificate'] ?? null) === '1',
            'verified' => ($input['verified'] ?? null) === '1',
        ];
        self::validateSettings($values);
        return $values;
    }

    public function fetch(): array
    {
        if (!self::liveEnabled()) {
            throw new RuntimeException('การดึงจาก INVC ยังไม่ได้เปิดใช้งาน กรุณาใช้ไฟล์ Excel');
        }
        self::validateSettings($this->connection);
        if (!in_array('sqlsrv', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('PHP ยังไม่มีไดรเวอร์ pdo_sqlsrv');
        }

        $c = $this->connection;
        $port = $c['port'] ?? '';
        $server = str_contains($c['host'], '\\') ? $c['host'] : $c['host'] . ',' . ($port !== '' ? $port : '1433');
        $dsn = sprintf('sqlsrv:Server=%s;Database=%s;Encrypt=yes;TrustServerCertificate=%s;LoginTimeout=%d',
            $server, $c['name'], $c['trust_certificate'] ? 'yes' : 'no', $c['login_timeout']);

        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->setAttribute(PDO::SQLSRV_ATTR_QUERY_TIMEOUT, $c['query_timeout']);
            $type = self::checkMetadata($pdo->query(self::METADATA_SQL)->fetchAll());
            if ((int) $pdo->query(self::WRITE_RIGHTS_SQL)->fetchColumn() !== 0) {
                throw new RuntimeException('บัญชี INVC มีสิทธิ์แก้ไข dbo.INV_MD กรุณาใช้บัญชีอ่านอย่างเดียว');
            }
            $statement = $pdo->query(self::STOCK_SQL);
            $records = [];
            while (($row = $statement->fetch()) !== false) {
                if (count($records) >= self::MAX_ROWS) {
                    throw new RuntimeException('ข้อมูล INVC เกิน 10,000 แถว กรุณาใช้ไฟล์ Excel');
                }
                $records[] = $row;
            }
        } catch (PDOException $e) {
            $timeout = in_array((string) $e->getCode(), ['HYT00', 'HYT01', 'S1T00'], true);
            throw new RuntimeException($timeout
                ? 'หมดเวลารอการเชื่อมต่อหรืออ่านข้อมูล INVC'
                : 'เชื่อมต่อหรืออ่านข้อมูล INVC ไม่สำเร็จ กรุณาตรวจสอบการตั้งค่าและสิทธิ์อ่าน');
        }

        return ['kind' => $type, 'rows' => self::normalize($records)];
    }

    public static function normalize(array $records): array
    {
        $rows = [];
        foreach ($records as $index => $record) {
            if (!array_key_exists('NOUSE', $record)) {
                throw new RuntimeException('ไม่พบคอลัมน์ NOUSE ในข้อมูล INVC');
            }
            $flag = $record['NOUSE'];
            if ($flag !== null && strtoupper(rtrim((string) $flag, ' ')) !== 'N') {
                continue;
            }
            $number = $index + 1;
            $code = $record['WORKING_CODE'] ?? null;
            if (!is_string($code) || trim($code) === '' || !mb_check_encoding($code, 'UTF-8') || mb_strlen($code) > 100) {
                throw new RuntimeException("รหัส INVC ไม่ถูกต้องในแถว {$number}");
            }
            if (!array_key_exists('QTY_ON_HAND', $record) || !array_key_exists('STD_RATIO3', $record)) {
                throw new RuntimeException("คอลัมน์จำนวนหรือขนาดบรรจุไม่ครบในแถว {$number}");
            }
            $total = self::decimal($record['QTY_ON_HAND'], $number);
            $packing = self::decimal($record['STD_RATIO3'], $number);
            if ((float) $packing < 0) {
                throw new RuntimeException("ขนาดบรรจุติดลบในแถว {$number}");
            }
            $packages = (float) $packing > 0 ? number_format((float) $total / (float) $packing, 4, '.', '') : '0';
            self::decimal($packages, $number);
            $rows[] = [
                'working-code' => $code,
                'qty-on-hand' => $packages,
                'packing' => $packing,
                'sum-qty' => $total,
                '_source_row' => $number,
                'drug_name' => mb_substr((string) ($record['DRUG_NAME'] ?? ''), 0, 255),
                'sale_unit' => mb_substr((string) ($record['SALE_UNIT'] ?? ''), 0, 100),
                'packing_missing' => (float) $packing === 0.0,
            ];
        }
        return $rows;
    }

    private static function decimal(mixed $value, int $row): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D', (string) $value)) {
            throw new RuntimeException("จำนวน INVC ไม่ถูกต้องในแถว {$row}");
        }
        [$integer, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');
        if (strlen(ltrim($integer, '-0')) > 16 || strlen(rtrim($fraction, '0')) > 4) {
            throw new RuntimeException("จำนวน INVC เกินความละเอียดที่รองรับในแถว {$row}");
        }
        return (string) $value;
    }

    private static function checkMetadata(array $metadata): string
    {
        $types = array_column($metadata, 'column_type', 'name');
        $text = ['char', 'varchar', 'nchar', 'nvarchar'];
        $numeric = ['tinyint', 'smallint', 'int', 'bigint', 'decimal', 'numeric', 'money', 'smallmoney'];
        foreach (['WORKING_CODE', 'DRUG_NAME', 'SALE_UNIT', 'NOUSE'] as $column) {
            if (!in_array($types[$column] ?? null, $text, true)) {
                throw new RuntimeException('คอลัมน์ข้อความของ dbo.INV_MD ไม่ตรงกับรูปแบบที่รองรับ');
            }
        }
        foreach (['QTY_ON_HAND', 'STD_RATIO3'] as $column) {
            if (!in_array($types[$column] ?? null, $numeric, true)) {
                throw new RuntimeException('คอลัมน์จำนวนของ dbo.INV_MD ไม่ตรงกับรูปแบบที่รองรับ');
            }
        }
        return trim((string) $metadata[0]['type']) === 'V' ? 'view' : 'table';
    }

    private static function validateSettings(array $c): void
    {
        if (empty($c['verified'])) {
            throw new RuntimeException('กรุณายืนยันแหล่งข้อมูล SQL Server หน่วยยอด และบัญชีอ่านอย่างเดียวก่อนเปิดใช้');
        }
        $host = (string) ($c['host'] ?? '');
        $port = (string) ($c['port'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]{0,252}(?:\\\\[a-zA-Z0-9_-]{1,64})?$/D', $host)
            || !preg_match('/^[a-zA-Z0-9_. -]{1,128}$/D', (string) ($c['name'] ?? ''))
            || empty($c['user']) || ($c['pass'] ?? '') === '' || ($port !== '' && str_contains($host, '\\'))) {
            throw new RuntimeException('กรุณาตรวจชื่อเซิร์ฟเวอร์ ฐานข้อมูล และบัญชี INVC ใช้ instance หรือ port เพียงอย่างเดียว');
        }
        if ($port !== '') {
            self::boundedInteger($port, 1, 65535);
        }
        self::boundedInteger($c['login_timeout'] ?? null, 1, 30);
        self::boundedInteger($c['query_timeout'] ?? null, 1, 60);
    }

    private static function boundedInteger(mixed $value, int $min, int $max): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($number === false) {
            throw new RuntimeException("กรุณาระบุตัวเลขการเชื่อมต่อระหว่าง {$min} ถึง {$max}");
        }
        return $number;
    }
}
