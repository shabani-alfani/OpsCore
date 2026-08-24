<?php

namespace App\Services;

use InvalidArgumentException;

class SiteTargetNormalizer
{
    /** @return array{target:string,normalized_url:string,host:string,port:?int,scheme:string} */
    public function normalize(string $target): array
    {
        $target = trim($target);
        if ($target === '') {
            throw new InvalidArgumentException('Enter a site URL, hostname, or IP address.');
        }
        if (str_starts_with($target, '//')) {
            $target = 'https:'.$target;
        }
        $withScheme = preg_match('#^[a-z][a-z0-9+.-]*://#i', $target) ? $target : 'https://'.$target;
        $parts = parse_url($withScheme);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Use an HTTP/HTTPS URL, hostname, IP address, or IP:port target.');
        }
        $host = trim((string) $parts['host'], '[]');
        if ($host === '' || ! preg_match('/^[A-Za-z0-9._:-]+$/', $host)) {
            throw new InvalidArgumentException('The site host is not valid.');
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($port !== null && ($port < 1 || $port > 65535)) {
            throw new InvalidArgumentException('The site port must be between 1 and 65535.');
        }
        $path = ($parts['path'] ?? '') ?: '/';
        $authorityHost = str_contains($host, ':') ? '['.$host.']' : $host;
        $normalized = strtolower((string) $parts['scheme']).'://'.$authorityHost.($port ? ':'.$port : '').$path.(isset($parts['query']) ? '?'.$parts['query'] : '');

        return ['target' => $target, 'normalized_url' => $normalized, 'host' => $host, 'port' => $port, 'scheme' => strtolower((string) $parts['scheme'])];
    }
}
