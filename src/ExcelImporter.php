<?php

declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\IOFactory;

final class ExcelImporter
{
    public function read(string $path, array $requiredHeaders): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($path)->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);
        if (!$rows) {
            throw new RuntimeException('ไฟล์ไม่มีข้อมูล');
        }

        $headerRow = array_shift($rows);
        $headerMap = [];
        foreach ($headerRow as $index => $header) {
            $key = $this->normalizeHeader((string) $header);
            if ($key !== '') {
                $headerMap[$key] = $index;
            }
        }

        foreach ($requiredHeaders as $header) {
            if (!array_key_exists($this->normalizeHeader($header), $headerMap)) {
                throw new RuntimeException("ไม่พบคอลัมน์ที่จำเป็น: {$header}");
            }
        }

        $result = [];
        foreach ($rows as $offset => $row) {
            $record = ['_source_row' => $offset + 2];
            $hasValue = false;
            foreach ($requiredHeaders as $header) {
                $key = $this->normalizeHeader($header);
                $value = $row[$headerMap[$key]] ?? null;
                $record[$key] = is_string($value) ? trim($value) : $value;
                $hasValue = $hasValue || ($value !== null && $value !== '');
            }
            if ($hasValue) {
                $result[] = $record;
            }
        }

        return $result;
    }

    private function normalizeHeader(string $header): string
    {
        return strtolower(trim(preg_replace('/\s+/', '', str_replace('_', '-', $header))));
    }
}
