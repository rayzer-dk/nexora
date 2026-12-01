<?php

declare(strict_types=1);

use Commerce\Core\Recovery\RecoveryArchiveRestorer;

require dirname(__DIR__) . '/src/Core/I18n/CanonicalUiText.php';
require dirname(__DIR__) . '/src/Core/Recovery/RecoveryArchiveRestorer.php';

if (getenv('CI') !== 'true' || getenv('NEXORA_RECOVERY_FIXTURE') !== '1') {
    throw new RuntimeException('Only the disposable CI database is permitted.');
}
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=nexora_recovery_fixture;charset=utf8mb4', 'nexora', 'fixture', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'nexora_recovery_fixture' || $pdo->query('SHOW FULL TABLES')->fetchAll() !== []) {
    throw new RuntimeException('Recovery requires a fresh dedicated fixture database.');
}
function checkRecovery(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
$dir = sys_get_temp_dir() . '/nexora-recovery-fixture-' . bin2hex(random_bytes(8));
mkdir($dir, 0700, true);
mkdir($dir . '/src');
file_put_contents($dir . '/src/fixture.txt', 'old');
file_put_contents($dir . '/unmanaged.txt', 'preserve');
$data = json_encode(['id' => base64_encode('1'), 'label' => base64_encode('Товар ÆØÅ'), 'payload' => base64_encode("\x00\xff\x01"), 'optional' => null], JSON_THROW_ON_ERROR) . "\n";
$schema = ['format' => 1, 'tables' => [['name' => 'fixture_product', 'columns' => ['id', 'label', 'payload', 'optional'], 'data_file' => 'data/fixture_product.jsonl', 'row_count' => 1, 'sha256' => hash('sha256', $data), 'create_sql' => 'CREATE TABLE fixture_product (id BIGINT UNSIGNED PRIMARY KEY, label VARCHAR(100) NOT NULL, payload VARBINARY(10), optional VARCHAR(20) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4']]];
$manifest = ['format' => 1, 'snapshot_key' => 'fixture-roundtrip', 'managed_roots' => ['src'], 'managed_files' => []];
$make = static function (string $path, string $contents, bool $traversal = false) use ($schema, $manifest): void {
    $zip = new ZipArchive();
    checkRecovery($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Open archive');
    $zip->addFromString('snapshot.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $zip->addFromString('database/schema.json', json_encode($schema, JSON_THROW_ON_ERROR));
    $zip->addFromString('database/data/fixture_product.jsonl', $contents);
    $zip->addFromString('files/src/fixture.txt', 'restored');
    if ($traversal) $zip->addFromString('../escape.txt', 'reject');
    checkRecovery($zip->close(), 'Close archive');
};
try {
    $pdo->exec('CREATE TABLE stale_fixture (id INT PRIMARY KEY)');
    $restore = new RecoveryArchiveRestorer($dir);
    $make($dir . '/valid.zip', $data);
    $make($dir . '/damaged.zip', str_replace(base64_encode('1'), base64_encode('2'), $data));
    $make($dir . '/traversal.zip', $data, true);
    foreach (['damaged.zip', 'traversal.zip'] as $bad) {
        $rejected = false;
        try { $restore->restore($dir . '/' . $bad, $pdo); } catch (RuntimeException) { $rejected = true; }
        checkRecovery($rejected, 'Bad archive accepted: ' . $bad);
        checkRecovery($pdo->query("SHOW TABLES LIKE 'stale_fixture'")->fetchColumn() !== false, 'Database changed before validation');
        checkRecovery(file_get_contents($dir . '/src/fixture.txt') === 'old', 'Files changed before validation');
    }
    $result = $restore->restore($dir . '/valid.zip', $pdo);
    $row = $pdo->query('SELECT * FROM fixture_product')->fetch(PDO::FETCH_ASSOC);
    checkRecovery($result['database_restored'] && $result['files_restored'], 'Restore flags');
    checkRecovery((int) $row['id'] === 1 && $row['label'] === 'Товар ÆØÅ' && $row['payload'] === "\x00\xff\x01" && $row['optional'] === null, 'Data mismatch');
    checkRecovery($pdo->query("SHOW TABLES LIKE 'stale_fixture'")->fetchColumn() === false, 'Old table remains');
    checkRecovery((int) $pdo->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn() === 1, 'Foreign keys left disabled');
    checkRecovery(file_get_contents($dir . '/src/fixture.txt') === 'restored', 'Managed file not restored');
    checkRecovery(file_get_contents($dir . '/unmanaged.txt') === 'preserve', 'Unmanaged file modified');
    checkRecovery(!is_file($dir . '/var/maintenance.flag'), 'Maintenance not cleared');
    echo "Recovery roundtrip and invalid archive rejection: OK\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($dir);
}
