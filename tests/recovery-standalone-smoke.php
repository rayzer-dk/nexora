<?php

declare(strict_types=1);

// Run recovery without Composer bootstrap. Invalid snapshot must produce its real
// diagnostic instead of failing to autoload the translation class.
$root = dirname(__DIR__);
function recoveryRun(array $args): array {
    global $root;
    $process = proc_open([PHP_BINARY, $root . '/bin/recovery.php', ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('Cannot start recovery');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $out, $err];
}
[$code, $out] = recoveryRun(['--version']);
if ($code !== 0 || !str_contains($out, PHP_VERSION)) throw new RuntimeException('Recovery version failed');
[$code, , $err] = recoveryRun(['--inspect', 'missing-' . bin2hex(random_bytes(12))]);
if ($code !== 1 || !str_contains($err, 'Recovery failed:') || (str_contains($err, 'not found') && str_contains($err, 'Class "'))) throw new RuntimeException('Recovery diagnostic failed: ' . $err);
// Check archive metadata before any destructive recovery operation, without a database.
require_once $root . '/src/Core/I18n/CanonicalUiText.php';
require_once $root . '/src/Core/Recovery/RecoveryArchiveRestorer.php';
$restorer = new \Commerce\Core\Recovery\RecoveryArchiveRestorer($root);
$validate = new ReflectionMethod($restorer, 'validateManifestPaths');
$key = '20261212-120000-0123456789abcdef';
$validate->invoke($restorer, ['snapshot_key' => $key, 'managed_roots' => ['src', 'public/media'], 'managed_files' => ['.env']]);
foreach ([
    ['snapshot_key' => '..'],
    ['snapshot_key' => '../../a'],
    ['snapshot_key' => $key, 'managed_roots' => ['.']],
    ['snapshot_key' => $key, 'managed_files' => ['src/../file']],
    ['snapshot_key' => $key, 'managed_files' => ['/src']],
    ['snapshot_key' => $key, 'managed_roots' => ['C:foo']],
    ['snapshot_key' => $key, 'managed_files' => ['src/./file']],
] as $invalid) {
    try {
        $validate->invoke($restorer, $invalid);
    } catch (RuntimeException) {
        continue;
    }
    throw new RuntimeException('Unsafe recovery manifest accepted');
}
echo "Standalone recovery smoke: OK\n";
