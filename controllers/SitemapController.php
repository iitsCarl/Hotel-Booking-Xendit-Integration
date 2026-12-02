<?php

namespace DevCarl\Controllers;

use DevCarl\Services\SitemapService;

class SitemapController
{
    private $pms_db;

    public function __construct($db)
    {
        $this->pms_db = $db;
    }

    public function index()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        header_remove('Set-Cookie');
        header_remove('Pragma');
        header_remove('Expires');

        if (defined('PMS_MAINTENANCE_MODE') && (int) PMS_MAINTENANCE_MODE !== 0) {
            http_response_code(503);
            header('Retry-After: 3600');
            header('Cache-Control: no-store');
            header('Content-Type: text/plain; charset=UTF-8');
            if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
                echo 'Sitemap unavailable during maintenance.';
            }
            return;
        }

        try {
            $sitemap = (new SitemapService($this->pms_db))->build();
            $xml = (string) ($sitemap['xml'] ?? '');
            if ($xml === '') {
                throw new \RuntimeException('The generated sitemap is empty.');
            }
        } catch (\Throwable $exception) {
            error_log('Unable to generate sitemap: ' . $exception->getMessage());
            http_response_code(503);
            header('Retry-After: 300');
            header('Cache-Control: no-store');
            header('Content-Type: text/plain; charset=UTF-8');
            if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
                echo 'Sitemap temporarily unavailable.';
            }
            return;
        }

        $etag = '"' . hash('sha256', $xml) . '"';
        $requestEtagHeader = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        $requestEtags = array_map('trim', explode(',', $requestEtagHeader));
        $matchesEtag = in_array('*', $requestEtags, true)
            || in_array($etag, $requestEtags, true)
            || in_array('W/' . $etag, $requestEtags, true);

        header('Content-Type: application/xml; charset=UTF-8');
        header('Cache-Control: public, max-age=300');
        header('ETag: ' . $etag);
        header('X-Content-Type-Options: nosniff');
        $lastModified = (int) ($sitemap['last_modified'] ?? 0);
        if ($lastModified > 0) {
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
        }

        $modifiedSince = strtotime((string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
        $matchesLastModified = $requestEtagHeader === ''
            && $lastModified > 0
            && $modifiedSince !== false
            && $modifiedSince >= $lastModified;

        if ($matchesEtag || $matchesLastModified) {
            http_response_code(304);
            return;
        }

        header('Content-Length: ' . strlen($xml));
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
            echo $xml;
        }
    }
}
