<?php

declare(strict_types=1);

namespace Commerce\Core\Runtime;

use Commerce\Core\Platform\PlatformVersion;
use Composer\InstalledVersions;
use Doctrine\DBAL\Connection;
use Throwable;

final class ComponentInventory
{
    public function __construct(
        private readonly string $projectDir,
        private readonly ?Connection $connection = null,
    ) {
    }

    public function collect(): array
    {
        $composer = $this->readJson($this->projectDir . '/composer.json');
        $package = $this->readJson($this->projectDir . '/package.json');
        $composerLock = $this->readJson($this->projectDir . '/composer.lock');
        $packageLock = $this->readJson($this->projectDir . '/package-lock.json');
        $release = $this->readJson($this->projectDir . '/resources/platform/release.json');
        $manifest = $this->readJson($this->projectDir . '/release-manifest.json');
        $build = ($manifest['version'] ?? null) === PlatformVersion::VERSION && is_array($manifest['build'] ?? null)
            ? $manifest['build'] : [];

        $extensions = [];
        $requiredExtensions = array_map(static fn (string $name): string => substr($name, 4), array_filter(array_keys($composer['require'] ?? []), static fn (string $name): bool => str_starts_with($name, 'ext-')));
        $extensionNames = array_unique([...$requiredExtensions, 'redis', 'imagick', 'grpc', 'protobuf', 'Zend OPcache']);
        sort($extensionNames, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($extensionNames as $extension) {
            $extensions[$extension] = extension_loaded($extension)
                ? (phpversion($extension) ?: 'built-in')
                : 'missing';
        }

        $composerRows = [];
        foreach (($composer['require'] ?? []) as $name => $constraint) {
            if ($name === 'php' || str_starts_with($name, 'ext-')) {
                continue;
            }

            $installed = 'not-installed';
            if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($name)) {
                $installed = InstalledVersions::getPrettyVersion($name) ?? 'installed';
            }

            $composerRows[] = [
                'name' => (string) $name,
                'required' => (string) $constraint,
                'installed' => $installed,
            ];
        }

        $frontend = [];
        foreach (($package['dependencies'] ?? []) + ($package['devDependencies'] ?? []) as $name => $constraint) {
            $frontend[] = ['name' => (string) $name, 'required' => (string) $constraint];
        }

        // Preserve the original JSON fields; the expanded inventory distinguishes real PHP
        // installations from locked build dependencies (node_modules is not shipped).
        $phpPackages = [];
        foreach (['packages' => false, 'packages-dev' => true] as $section => $dev) {
            foreach (($composerLock[$section] ?? []) as $entry) {
                $name = (string) $entry['name'];
                $direct = isset($composer['require'][$name]) || isset($composer['require-dev'][$name]);
                $installed = class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($name)
                    ? InstalledVersions::getPrettyVersion($name) : null;
                $phpPackages[] = [
                    'name' => $name,
                    'version' => (string) $entry['version'],
                    'installed' => $installed,
                    'direct' => $direct,
                    'dev' => $dev,
                    'license' => implode(', ', (array) ($entry['license'] ?? [])),
                ];
            }
        }
        $jsPackages = [];
        foreach (($packageLock['packages'] ?? []) as $location => $entry) {
            if ($location === '' || !isset($entry['version'])) {
                continue;
            }
            $name = (string) preg_replace('#^.*node_modules/#', '', (string) $location);
            $jsPackages[] = [
                'name' => $name,
                'location' => (string) $location,
                'version' => (string) $entry['version'],
                'direct' => $location === 'node_modules/' . $name && (isset($package['dependencies'][$name]) || isset($package['devDependencies'][$name])),
                'dev' => !empty($entry['dev']),
                'license' => (string) ($entry['license'] ?? ''),
            ];
        }
        usort($phpPackages, static fn (array $a, array $b): int => [$a['dev'], !$a['direct'], $a['name']] <=> [$b['dev'], !$b['direct'], $b['name']]);
        usort($jsPackages, static fn (array $a, array $b): int => [$a['dev'], !$a['direct'], $a['name'], $a['location']] <=> [$b['dev'], !$b['direct'], $b['name'], $b['location']]);
        $vendored = [];
        foreach (glob($this->projectDir . '/public/assets/workbox/v*/SHA256.json') ?: [] as $manifest) {
            $metadata = $this->readJson($manifest);
            if (isset($metadata['version']) && is_file(dirname($manifest) . '/workbox-sw.js')) {
                $vendored[] = ['name' => 'Google Workbox', 'version' => (string) $metadata['version']];
            }
        }

        $database = ['driver' => 'unavailable', 'version' => 'unavailable'];
        try {
            if ($this->connection !== null) {
                $database = [
                    'driver' => $this->connection->getDriver()::class,
                    'version' => (string) $this->connection->fetchOne('SELECT VERSION()'),
                ];
            }
        } catch (Throwable) {
            // Component Center must remain available during an unhealthy database state.
        }

        return [
            'platform' => [
                'version' => PlatformVersion::VERSION,
                'channel' => PlatformVersion::CHANNEL,
                'extension_api' => PlatformVersion::EXTENSION_API,
                'php_range' => sprintf('>=%s <%s', PlatformVersion::MIN_PHP, PlatformVersion::MAX_PHP_EXCLUSIVE),
                'php_validation_targets' => $release['php']['validation_targets'] ?? [],
                'database_schema' => PlatformVersion::DATABASE_SCHEMA,
            ],
            'runtime' => [
                'php' => PHP_VERSION,
                'sapi' => PHP_SAPI,
            ],
            'build' => $build,
            'database' => $database,
            'php_extensions' => $extensions,
            'composer' => $composerRows,
            'frontend' => $frontend,
            'php_packages' => $phpPackages,
            'js_packages' => $jsPackages,
            'vendored' => $vendored,
            'required_extensions' => $requiredExtensions,
        ];
    }

    private function readJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }
}
