<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

/**
 * Downloads the feed of a platform from the address typed by the hotel.
 *
 * The address is typed in the administration, so it is checked like any
 * outside input (server-side request forgery): http or https only, no
 * credentials, and every address the host resolves to must be public (no
 * private network, loopback, link-local such as the cloud metadata service,
 * nor shared address space). The connection is pinned to the address checked,
 * so that a second DNS answer cannot point elsewhere, and redirects are
 * followed one by one with the same checks. Feeds are small: the download is
 * cut after 2 MB and 15 seconds. A transport and a resolver can be given
 * instead of cURL and the DNS, for the tests.
 */
final class FeedFetcher
{
    public const MAX_BYTES = 2097152;
    private const MAX_REDIRECTS = 3;
    private const USER_AGENT = 'PandaMultiResorts-Calendar/1.0';

    /** @var callable|null fn(string $url, string $ip, string[] $headers): array{status:int,headers:array<string,string>,body:string} */
    private $transport;

    /** @var callable fn(string $host): string[] */
    private $resolver;

    public function __construct(?callable $transport = null, ?callable $resolver = null)
    {
        $this->transport = $transport;
        $this->resolver = $resolver ?? static function (string $host): array {
            $addresses = @gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (!empty($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }

            return array_values(array_unique($addresses));
        };
    }

    /**
     * @param string $etag Validators of the previous download: an unchanged feed answers 304.
     * @return array{status:int,body:string,etag:string,last_modified:string} Status 200, or 304 when unchanged.
     * @throws CalendarException
     */
    public function fetch(string $url, string $etag = '', string $lastModified = ''): array
    {
        $headers = ['Accept: text/calendar, text/plain;q=0.9, */*;q=0.1'];
        if ($etag !== '') {
            $headers[] = 'If-None-Match: ' . $etag;
        }
        if ($lastModified !== '') {
            $headers[] = 'If-Modified-Since: ' . $lastModified;
        }

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $ip] = $this->target($url);
            $response = $this->transport !== null ? ($this->transport)($url, $ip, $headers) : $this->curl($url, $host, $ip, $headers);
            $status = (int) $response['status'];
            if ($status >= 300 && $status < 400 && $status !== 304) {
                $location = trim((string) ($response['headers']['location'] ?? ''));
                if ($location === '') {
                    throw new CalendarException(CalendarException::HTTP, "The platform answered {$status} without an address.");
                }
                $url = self::follow($url, $location);
                continue;
            }
            if ($status === 304) {
                return ['status' => 304, 'body' => '', 'etag' => $etag, 'last_modified' => $lastModified];
            }
            if ($status === 404 || $status === 410) {
                throw new CalendarException(CalendarException::NOT_FOUND, "The platform answered {$status}.");
            }
            if ($status === 401 || $status === 403) {
                throw new CalendarException(CalendarException::DENIED, "The platform answered {$status}.");
            }
            if ($status < 200 || $status >= 300) {
                throw new CalendarException(CalendarException::HTTP, "The platform answered {$status}.");
            }

            return [
                'status' => 200,
                'body' => (string) $response['body'],
                'etag' => substr(trim((string) ($response['headers']['etag'] ?? '')), 0, 255),
                'last_modified' => substr(trim((string) ($response['headers']['last-modified'] ?? '')), 0, 100)
            ];
        }

        throw new CalendarException(CalendarException::HTTP, 'The platform redirects too many times.');
    }

    /**
     * Host of an address and the public IP address to connect to.
     *
     * @return array{0:string,1:string}
     * @throws CalendarException
     */
    public function target(string $url): array
    {
        $parts = self::check($url);
        $host = strtolower(trim($parts['host'], '[]'));
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);
        if ($addresses === []) {
            throw new CalendarException(CalendarException::DNS, "The host {$host} cannot be found.");
        }
        foreach ($addresses as $address) {
            if (!self::isPublic($address)) {
                throw new CalendarException(CalendarException::PRIVATE_ADDRESS, "The host {$host} is not on the internet.");
            }
        }
        usort($addresses, static function (string $a, string $b) {
            return (strpos($a, ':') !== false) <=> (strpos($b, ':') !== false);
        });

        return [$host, $addresses[0]];
    }

    /**
     * Parts of an address a feed may be downloaded from.
     *
     * @throws CalendarException
     */
    public static function check(string $url): array
    {
        $url = trim($url);
        $parts = strlen($url) <= 1000 && preg_match('/[\s\x00-\x1F\x7F]/', $url) !== 1 ? parse_url($url) : false;
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new CalendarException(CalendarException::ADDRESS, 'The address of the calendar is not valid.');
        }

        return $parts;
    }

    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            // Shared address space (100.64.0.0/10), left out by the filter.
            return (ip2long($ip) & 0xFFC00000) !== (ip2long('100.64.0.0') & 0xFFC00000);
        }
        $ip = strtolower($ip);
        if (strpos($ip, '::ffff:') === 0) {
            return self::isPublic(substr($ip, 7));
        }

        // Unique local (fc00::/7) and link-local (fe80::/10) addresses, whatever the PHP version.
        return preg_match('/^(f[cd]|fe[89ab])/', $ip) !== 1;
    }

    /**
     * Address a redirect points to.
     */
    private static function follow(string $base, string $location): string
    {
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $location) === 1) {
            return $location;
        }
        $parts = (array) parse_url($base);
        $scheme = (string) ($parts['scheme'] ?? 'https');
        if (strpos($location, '//') === 0) {
            return $scheme . ':' . $location;
        }
        $origin = $scheme . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (strpos($location, '/') === 0) {
            return $origin . $location;
        }
        $path = (string) ($parts['path'] ?? '/');

        return $origin . substr($path, 0, (int) strrpos($path, '/') + 1) . $location;
    }

    /**
     * @param string[] $headers
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    private function curl(string $url, string $host, string $ip, array $headers): array
    {
        if (!function_exists('curl_init')) {
            throw new CalendarException(CalendarException::NETWORK, 'The cURL extension of PHP is required to read the calendars.');
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));
        $body = '';
        $tooLarge = false;
        $received = [];

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (strpos($ip, ':') !== false ? '[' . $ip . ']' : $ip)],
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$received): int {
                $colon = strpos($line, ':');
                if ($colon !== false) {
                    $received[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            }
        ]);
        $done = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($tooLarge) {
            throw new CalendarException(CalendarException::TOO_LARGE, 'The calendar is larger than 2 MB.');
        }
        if ($done === false) {
            throw new CalendarException(CalendarException::NETWORK, 'The platform could not be reached: ' . $error);
        }

        return ['status' => $status, 'headers' => $received, 'body' => $body];
    }
}
