<?php

declare(strict_types=1);

final class SettingsStore
{
    private string $settingsFile;
    private string $keyFile;

    public function __construct(private string $directory)
    {
        $this->settingsFile = $directory . '/settings.php';
        $this->keyFile = $directory . '/key.php';
    }

    public function mergedConfig(array $base): array
    {
        $saved = $this->load();
        $project = $saved['project_db'] ?? [];
        foreach (['host' => 'db_host', 'port' => 'db_port', 'name' => 'db_name', 'user' => 'db_user', 'pass' => 'db_pass'] as $from => $to) {
            if (array_key_exists($from, $project)) {
                $base[$to] = (string) $project[$from];
            }
        }
        $base['jhcis_db'] = $saved['jhcis_db'] ?? [
            'host' => '127.0.0.1', 'port' => '3306', 'name' => 'jhcisdb',
            'user' => '', 'pass' => '', 'charset' => 'utf8mb4',
        ];
        $base['invc_db'] = $saved['invc_db'] ?? [];

        $envMap = [
            'DRUGCHECK_DB_HOST' => 'db_host', 'DRUGCHECK_DB_PORT' => 'db_port',
            'DRUGCHECK_DB_NAME' => 'db_name', 'DRUGCHECK_DB_USER' => 'db_user',
            'DRUGCHECK_DB_PASS' => 'db_pass',
        ];
        foreach ($envMap as $env => $key) {
            $value = getenv($env);
            if ($value !== false) {
                $base[$key] = $value;
            }
        }
        return $base;
    }

    public function load(): array
    {
        if (!is_file($this->settingsFile)) {
            return [];
        }
        $stored = require $this->settingsFile;
        if (!is_array($stored)) {
            return [];
        }
        foreach (['project_db', 'jhcis_db', 'invc_db'] as $section) {
            if (!empty($stored[$section]['pass'])) {
                $stored[$section]['pass'] = $this->decrypt((string) $stored[$section]['pass']);
            }
        }
        return $stored;
    }

    public function saveSection(string $section, array $values): void
    {
        if (!in_array($section, ['project_db', 'jhcis_db', 'invc_db'], true)) {
            throw new InvalidArgumentException('ไม่รู้จักหมวดการตั้งค่า');
        }
        $all = $this->load();
        $all[$section] = $values;
        foreach (['project_db', 'jhcis_db', 'invc_db'] as $name) {
            if (!empty($all[$name]['pass'])) {
                $all[$name]['pass'] = $this->encrypt((string) $all[$name]['pass']);
            }
        }
        $this->ensureDirectory();
        $content = "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($all, true) . ";\n";
        if (file_put_contents($this->settingsFile, $content, LOCK_EX) === false) {
            throw new RuntimeException('ไม่สามารถบันทึกการตั้งค่าได้');
        }
    }

    private function encrypt(string $plain): string
    {
        $key = $this->key();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('ไม่สามารถเข้ารหัสการตั้งค่าได้');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    private function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    private function key(): string
    {
        $this->ensureDirectory();
        if (!is_file($this->keyFile)) {
            $encoded = base64_encode(random_bytes(32));
            file_put_contents($this->keyFile, "<?php return '" . $encoded . "';\n", LOCK_EX);
        }
        $encoded = require $this->keyFile;
        $key = base64_decode((string) $encoded, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('กุญแจการตั้งค่าไม่ถูกต้อง');
        }
        return $key;
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new RuntimeException('ไม่สามารถสร้างโฟลเดอร์การตั้งค่าได้');
        }
    }
}
