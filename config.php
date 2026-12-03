<?php

declare(strict_types=1);

return [
    'app_version' => 'V.1.5',
    'db_host' => getenv('DRUGCHECK_DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('DRUGCHECK_DB_PORT') ?: '3306',
    'db_name' => getenv('DRUGCHECK_DB_NAME') ?: 'drug_stock_check',
    'db_user' => getenv('DRUGCHECK_DB_USER') ?: 'root',
    'db_pass' => getenv('DRUGCHECK_DB_PASS') ?: '',
    'timezone' => 'Asia/Bangkok',
    'max_upload_bytes' => 20 * 1024 * 1024,
];
