<?php

declare(strict_types=1);

namespace Commerce\Modules\ImportExport\Application;

use Commerce\Core\I18n\CanonicalUiText;
use Commerce\Core\Security\OutboundUrlPolicy;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Public HTTPS only. Every hop is independently resolved and pinned before connecting. */
final readonly class RemoteCatalogDownload
{
    private const MAX_BYTES = 100000000;

    public function __construct(private HttpClientInterface $http) {}

    private static function invalid(): \DomainException
    {
        return new \DomainException(CanonicalUiText::get('import.universal.error.remote'));
    }

    /** @return array{host:string,ip:string} */
    public static function publicTarget(string $url): array
    {
        try {
            (new OutboundUrlPolicy())->assertPublicHttps($url);
        } catch (\RuntimeException) {
            throw self::invalid();
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['port'] ?? 443) !== 443 || isset($parts['fragment']) || strlen($url) > 4096) throw self::invalid();
        $host = strtolower((string)($parts['host'] ?? ''));
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $ips = [$host];
        } else {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            $ips = [];
            foreach (is_array($records) ? $records : [] as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($ip)) $ips[] = $ip;
            }
        }
        if ($ips === []) throw self::invalid();
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) throw self::invalid();
        }
        return ['host'=>$host,'ip'=>$ips[0]];
    }

    public function download(string $url, string $target): void
    {
        $client = new NoPrivateNetworkHttpClient($this->http);
        $url = trim($url);
        $started = microtime(true);
        for ($hop = 0; $hop <= 3; ++$hop) {
            $resolved = self::publicTarget($url);
            $remaining = 90 - (microtime(true) - $started);
            if ($remaining <= 0) throw self::invalid();
            $response = $client->request('GET', $url, [
                'max_redirects'=>0,'timeout'=>15,'max_duration'=>$remaining,
                'resolve'=>[$resolved['host']=>$resolved['ip']], 'no_proxy'=>'*',
                'headers'=>['Accept'=>'application/xml,text/xml,text/csv,application/json,*/*','User-Agent'=>'NexoraCatalogImport/1.0'],
            ]);
            $status = $response->getStatusCode();
            if ($status >= 300 && $status < 400 && $hop < 3) {
                $next = (string)($response->getHeaders(false)['location'][0] ?? '');
                $response->cancel();
                if (str_starts_with($next, '/') && !str_starts_with($next, '//')) $next = 'https://' . $resolved['host'] . $next;
                $url = $next;
                continue;
            }
            if ($status < 200 || $status >= 300) {
                $response->cancel();
                throw self::invalid();
            }
            $length = $response->getHeaders(false)['content-length'][0] ?? null;
            if ($length !== null && (int)$length > self::MAX_BYTES) {
                $response->cancel();
                throw self::invalid();
            }
            $out = fopen($target, 'wb');
            if ($out === false) {
                $response->cancel();
                throw self::invalid();
            }
            $bytes = 0;
            try {
                foreach ($client->stream($response) as $chunk) {
                    $data = $chunk->getContent();
                    $bytes += strlen($data);
                    if ($bytes > self::MAX_BYTES || fwrite($out,$data) !== strlen($data)) throw self::invalid();
                }
                if ($bytes === 0) throw self::invalid();
                return;
            } finally {
                fclose($out);
                $response->cancel();
            }
        }
        throw self::invalid();
    }
}
