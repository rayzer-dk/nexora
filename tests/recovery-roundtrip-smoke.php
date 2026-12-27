<?php

declare(strict_types=1);

use Commerce\Core\Recovery\RecoveryArchiveRestorer;

require dirname(__DIR__) . '/src/Core/I18n/CanonicalUiText.php';
require dirname(__DIR__) . '/src/Core/Recovery/RecoveryArchiveRestorer.php';

// A fresh dedicated database is mandatory for the full CI roundtrip.
$filesOnly = ($argv[1] ?? '') === '--files-only';
$pdo = null;
if (!$filesOnly) {
    if (getenv('CI') !== 'true' || getenv('NEXORA_RECOVERY_FIXTURE') !== '1') {
        throw new RuntimeException('Only the disposable CI database is permitted.');
    }
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=nexora_recovery_fixture;charset=utf8mb4', 'nexora', 'fixture', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'nexora_recovery_fixture' || $pdo->query('SHOW FULL TABLES')->fetchAll() !== []) {
        throw new RuntimeException('Recovery requires a fresh dedicated fixture database.');
    }
}
function checkRecovery(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
$dir = sys_get_temp_dir() . '/nexora-recovery-fixture-' . bin2hex(random_bytes(8));
checkRecovery(mkdir($dir, 0700, true), 'Create fixture directory');
try {
    checkRecovery(mkdir($dir . '/src'), 'Create fixture source');
    file_put_contents($dir . '/src/fixture.txt', 'old');
    file_put_contents($dir . '/unmanaged.txt', 'preserve');
    $data = json_encode(['id' => base64_encode('1'), 'label' => base64_encode('Товар ÆØÅ'), 'payload' => base64_encode("\x00\xff\x01"), 'optional' => null], JSON_THROW_ON_ERROR) . "\n";
    $schema = ['format' => 1, 'tables' => [['name' => 'fixture_product', 'columns' => ['id', 'label', 'payload', 'optional'], 'data_file' => 'data/fixture_product.jsonl', 'row_count' => 1, 'sha256' => hash('sha256', $data), 'create_sql' => 'CREATE TABLE fixture_product (id BIGINT UNSIGNED PRIMARY KEY, label VARCHAR(100) NOT NULL, payload VARBINARY(10), optional VARCHAR(20) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4']]];
    $manifest = ['format' => 1, 'snapshot_key' => '20261212-120000-0123456789abcdef', 'managed_roots' => ['src'], 'managed_files' => []];
    $archive = $dir . '/valid.zip';
    $zip = new ZipArchive();
    checkRecovery($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Open archive');
    checkRecovery($zip->addFromString('snapshot.json', json_encode($manifest, JSON_THROW_ON_ERROR)), 'Add manifest');
    checkRecovery($zip->addFromString('database/schema.json', json_encode($schema, JSON_THROW_ON_ERROR)), 'Add schema');
    checkRecovery($zip->addFromString('database/data/fixture_product.jsonl', $data), 'Add data');
    checkRecovery($zip->addFromString('files/src/fixture.txt', 'restored'), 'Add source file');
    checkRecovery($zip->close(), 'Close archive');

    if ($pdo !== null) {
        $pdo->exec('CREATE TABLE stale_fixture (id INT PRIMARY KEY)');
    }
    $restore = new RecoveryArchiveRestorer($dir);
    $result = $restore->restore($archive, $pdo, true, !$filesOnly);
    checkRecovery($result['files_restored'] && $result['database_restored'] === !$filesOnly, 'Restore flags');
    if ($pdo !== null) {
        $row = $pdo->query('SELECT * FROM fixture_product')->fetch(PDO::FETCH_ASSOC);
        checkRecovery((int) $row['id'] === 1 && $row['label'] === 'Товар ÆØÅ' && $row['payload'] === "\x00\xff\x01" && $row['optional'] === null, 'Data mismatch');
        checkRecovery($pdo->query("SHOW TABLES LIKE 'stale_fixture'")->fetchColumn() === false, 'Old table remains');
        checkRecovery((int) $pdo->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn() === 1, 'Foreign keys left disabled');
    }
    checkRecovery(file_get_contents($dir . '/src/fixture.txt') === 'restored', 'Managed file not restored');
    checkRecovery(file_get_contents($dir . '/unmanaged.txt') === 'preserve', 'Unmanaged file modified');
    checkRecovery(!is_file($dir . '/var/maintenance.flag'), 'Maintenance not cleared');
    echo $filesOnly ? "Recovery files-only roundtrip: OK\n" : "Recovery files and database roundtrip: OK\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($dir);
}
