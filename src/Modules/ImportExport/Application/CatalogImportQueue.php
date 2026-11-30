<?php

declare(strict_types=1);

namespace Commerce\Modules\ImportExport\Application;

use Commerce\Core\I18n\CanonicalUiText;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Private, durable file-backed jobs. One lock per job serializes UI actions and worker batches. */
final readonly class CatalogImportQueue
{
    public function __construct(
        private UniversalCatalogImportService $import,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {}

    private function path(string $token): string
    {
        if (preg_match('/^[a-f0-9]{40}$/D', $token) !== 1) {
            throw new \DomainException(CanonicalUiText::get('import.universal.error.token'));
        }
        return $this->projectDir . '/var/import-staging/' . $token;
    }

    private function read(string $file): ?array
    {
        if (!is_file($file)) return null;
        $data = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        return is_array($data) ? $data : null;
    }

    private function write(string $file, array $data): void
    {
        $temp = $file . '.tmp';
        if (file_put_contents($temp, json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX) === false) {
            throw new \RuntimeException(\Commerce\Core\I18n\CanonicalUiText::get('runtime.error.catalog_import.checkpoint_write'));
        }
        chmod($temp, 0600);
        if (!rename($temp, $file)) throw new \RuntimeException(\Commerce\Core\I18n\CanonicalUiText::get('runtime.error.catalog_import.checkpoint_publish'));
    }

    private function locked(string $base, callable $callback): mixed
    {
        $lock = fopen($base . '.lock', 'c');
        if ($lock === false) throw new \RuntimeException(\Commerce\Core\I18n\CanonicalUiText::get('runtime.error.catalog_import.lock'));
        chmod($base . '.lock', 0600);
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException(\Commerce\Core\I18n\CanonicalUiText::get('runtime.error.catalog_import.lock'));
            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function enqueue(string $token, array $mapping, int $storeId, int $marketId, string $locale, ?array $updateFields = null,bool $existingOnly=false): void
    {
        $base = $this->path($token);
        if (!is_file($base . '.json')) throw new \DomainException(CanonicalUiText::get('import.universal.error.session_expired'));
        $this->locked($base, function () use ($base, $token, $mapping, $storeId, $marketId, $locale, $updateFields, $existingOnly): void {
            if (is_file($base . '.job.json')) throw new \DomainException(CanonicalUiText::get('import.universal.error.queued'));
            $meta = $this->read($base . '.json');
            if ((int) ($meta['store_id'] ?? 0) !== $storeId) throw new \DomainException(CanonicalUiText::get('import.universal.error.token'));
            $preview = $this->import->process($token, $mapping, $storeId, $marketId, $locale, false, 0, 1, false, $updateFields,$existingOnly);
            $this->write($base . '.job.json', ['token'=>$token,'name'=>(string)$meta['name'],'format'=>(string)$meta['format'],
                'store_id'=>$storeId,'market_id'=>$marketId,'locale'=>$locale,'mapping'=>$mapping,'update_fields'=>$updateFields,'existing_only'=>$existingOnly,'status'=>'queued',
                'offset'=>0,'total'=>(int)$preview['total'],'created'=>0,'updated'=>0,'failed'=>0,'skipped'=>0,'translation_failed'=>0,'errors'=>[]]);
        });
    }

    public function change(string $token, int $storeId, string $action): void
    {
        $base = $this->path($token);
        if (!is_file($base . '.job.json')) throw new \DomainException(CanonicalUiText::get('import.universal.error.token'));
        $this->locked($base, function () use ($base, $storeId, $action): void {
            $job = $this->read($base . '.job.json');
            if ((int) ($job['store_id'] ?? 0) !== $storeId) throw new \DomainException(CanonicalUiText::get('import.universal.error.token'));
            if ($action === 'pause' && $job['status'] === 'queued') $job['status'] = 'paused';
            if ($action === 'resume' && in_array($job['status'], ['paused','error'], true)) $job['status'] = 'queued';
            $this->write($base . '.job.json', $job);
        });
    }

    public function jobs(int $storeId): array
    {
        $out = [];
        foreach (glob($this->projectDir . '/var/import-staging/*.job.json') ?: [] as $file) {
            $job = $this->read($file);
            if ((int) ($job['store_id'] ?? 0) === $storeId) {
                unset($job['mapping']);
                $out[] = $job;
            }
        }
        return $out;
    }

    public function run(int $seconds = 20): int
    {
        $started = microtime(true);
        $processed = 0;
        do {
            $worked = false;
            foreach (glob($this->projectDir . '/var/import-staging/*.job.json') ?: [] as $file) {
                if (microtime(true) - $started >= $seconds) return $processed;
                $job = $this->read($file);
                if (($job['status'] ?? '') !== 'queued') continue;
                $base = $this->path((string) $job['token']);
                $this->locked($base, function () use ($file, $base, &$processed, &$worked): void {
                    $job = $this->read($file);
                    if (($job['status'] ?? '') !== 'queued') return;
                    $worked = true;
                    try {
                        $part = $this->import->process($job['token'], $job['mapping'], $job['store_id'], $job['market_id'], $job['locale'], true, $job['offset'], 100, true, $job['update_fields']??null,(bool)($job['existing_only']??false));
                        $job['offset'] += (int)$part['step'];
                        foreach (['created','updated','failed','skipped','translation_failed'] as $key) $job[$key] = (int)($job[$key]??0) + (int)($part[$key] ?? 0);
                        $job['errors'] = array_slice(array_merge($job['errors'], $part['errors'] ?? []), 0, 50);
                        $processed += (int)$part['step'];
                        if ($part['done']) $job['status'] = 'done';
                    } catch (\Throwable $e) {
                        $job['status'] = 'error';
                        $job['errors'] = array_slice([...$job['errors'], $e instanceof \DomainException ? $e->getMessage() : CanonicalUiText::get('import.universal.error.process')], -50);
                    }
                    $this->write($file, $job);
                    if ($job['status'] === 'done') {
                        @unlink($base . '.' . $job['format']);
                        @unlink($base . '.json');
                    }
                });
            }
        } while ($worked && microtime(true) - $started < $seconds);
        return $processed;
    }
}
