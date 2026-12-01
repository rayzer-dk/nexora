<?php

declare(strict_types=1);

$dir = $argv[1] ?? '';
if ($dir === '' || !is_dir($dir)) {
    fwrite(STDERR, "Usage: php tools/verify-packaged-release.php <production-dir>\n");
    exit(2);
}

$errors = [];
$release = json_decode((string) @file_get_contents($dir . '/resources/platform/release.json'), true);
$manifest = json_decode((string) @file_get_contents($dir . '/release-manifest.json'), true);
$composer = json_decode((string) @file_get_contents($dir . '/composer.json'), true);
$package = json_decode((string) @file_get_contents($dir . '/package.json'), true);

if (!is_array($release)) $errors[] = 'release.json is missing or invalid.';
if (!is_array($manifest)) $errors[] = 'release-manifest.json is missing or invalid.';
if (!is_array($composer)) $errors[] = 'composer.json is missing or invalid.';
if (!is_array($package)) $errors[] = 'package.json is missing or invalid.';

$schema = (string) ($release['database_schema'] ?? '');
if ($schema === '') $errors[] = 'database_schema is missing.';
if ((string) ($release['schema_version'] ?? '') !== $schema) $errors[] = 'schema_version differs from database_schema.';
if ((string) ($release['database']['schema'] ?? '') !== $schema) $errors[] = 'database.schema differs from database_schema.';
if ((string) ($manifest['schema'] ?? '') !== $schema) $errors[] = 'release-manifest schema differs from release.json.';
if (($manifest['channel'] ?? '') !== ($release['channel'] ?? '')) $errors[] = 'release-manifest channel differs from release.json.';
if (!in_array(($release['channel'] ?? ''), ['production', 'release-candidate'], true)) $errors[] = 'release.json channel is not a supported release channel.';
if (($manifest['version'] ?? '') !== ($release['version'] ?? '')) $errors[] = 'release-manifest version differs from release.json.';
if (($package['version'] ?? '') !== ($release['version'] ?? '')) $errors[] = 'package.json version differs from release.json.';
if (($manifest['php_validation_targets'] ?? []) !== ($release['php']['validation_targets'] ?? [])) $errors[] = 'PHP validation targets differ.';
if (preg_match('/^2\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?$/D', (string) ($manifest['build']['composer'] ?? '')) !== 1) $errors[] = 'Actual Composer build version is missing.';
foreach (['composer.lock' => 'composer_lock_sha256', 'package-lock.json' => 'package_lock_sha256'] as $file => $key) {
    if (is_file($dir . '/' . $file) && ($manifest['build'][$key] ?? null) !== hash_file('sha256', $dir . '/' . $file)) $errors[] = $file . ' hash differs from release manifest.';
}
if (($manifest['contains_vendor'] ?? false) !== true) $errors[] = 'release-manifest does not certify vendor runtime.';
if (($manifest['contains_compiled_assets'] ?? false) !== true) $errors[] = 'release-manifest does not certify compiled assets.';
if (!is_file($dir . '/composer.lock')) $errors[] = 'composer.lock is missing.';
if (!is_file($dir . '/package-lock.json')) $errors[] = 'package-lock.json is missing.';
if (!is_file($dir . '/vendor/autoload_runtime.php')) $errors[] = 'vendor runtime is missing.';
if (!is_file($dir . '/vendor/composer/InstalledVersions.php')) $errors[] = 'vendor/composer/InstalledVersions.php is missing: the package was built with Composer 1 and the installer would fail with "installed with Composer 1".';
if (!is_file($dir . '/public/build/.vite/manifest.json')) $errors[] = 'compiled Vite manifest is missing.';
// Every class under src/ must be resolvable by the shipped (authoritative) class map.
$classmapFile = $dir . '/vendor/composer/autoload_classmap.php';
if (is_file($classmapFile)) {
    $classmap = (string) file_get_contents($classmapFile);
    $missing = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir . '/src', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir . '/src/'), -4)); // Windows paths use backslashes
        $class = 'Commerce\\\\' . str_replace('/', '\\\\', $relative);
        if (!str_contains($classmap, "'" . $class . "'")) $missing[] = $relative;
    }
    if ($missing !== []) $errors[] = 'class map is stale, ' . count($missing) . ' classes missing, e.g. ' . implode(', ', array_slice($missing, 0, 3)) . '.';
} else {
    $errors[] = 'vendor/composer/autoload_classmap.php is missing.';
}
if (is_dir($dir . '/node_modules')) $errors[] = 'node_modules must not be shipped.';
if (is_file($dir . '/.env')) $errors[] = '.env must not be shipped; installer must create .env.local.';
if (is_file($dir . '/.env.local')) $errors[] = '.env.local must not be shipped.';

if ($errors !== []) {
    fwrite(STDERR, "PACKAGED RELEASE VERIFY: FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "PACKAGED RELEASE VERIFY: PASSED\n";
echo "version=" . ($release['version'] ?? '') . "\n";
echo "schema={$schema}\n";
