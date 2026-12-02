<?php

namespace DevCarl\Services;

use DevCarl\Common\Utils\UrlUtils;

/**
 * JSON-LD for the rendered page. Blog articles already carry BlogPosting
 * microdata, so only site-level entities (home page) and the breadcrumb trail
 * are described here, which avoids duplicate entities.
 */
class StructuredDataService
{
    /**
     * @param object $siteContext
     * @param object $page Current page.
     * @param object|null $article Current article, if any.
     * @param string $currentName Name of the displayed page or article.
     * @param string $logoUrl Site logo URL (relative or absolute).
     * @return array JSON-LD graph nodes; empty without a canonical origin.
     */
    public function forPage($siteContext, $page, $article, $currentName, $logoUrl)
    {
        $origin = UrlUtils::canonical('/');
        if ($origin === '') {
            return [];
        }

        $home = $siteContext->getHome();
        $trail = [];
        if ($home && (int) ($page->home ?? 0) !== 1) {
            $trail[] = ['name' => (string) $home->name, 'path' => (string) $home->path];
            foreach ((array) ($page->breadcrumbs ?? []) as $parentId) {
                $parent = $siteContext->allPages[$parentId] ?? null;
                if ($parent) {
                    $trail[] = ['name' => (string) $parent->name, 'path' => (string) $parent->path];
                }
            }
            if ($article) {
                $trail[] = ['name' => (string) $page->name, 'path' => (string) $page->path];
                $trail[] = ['name' => (string) $currentName, 'path' => (string) $article->path];
            } else {
                $trail[] = ['name' => (string) $currentName, 'path' => (string) $page->path];
            }
        }

        $sameAs = [];
        foreach ((array) ($siteContext->socials ?? []) as $social) {
            $url = trim((string) ($social['url'] ?? ''));
            if (preg_match('~^https://~i', $url)) {
                $sameAs[] = $url;
            }
        }

        return $this->buildGraph([
            'is_home' => !$article && (int) ($page->home ?? 0) === 1,
            'site_name' => defined('PMS_SITE_TITLE') ? (string) PMS_SITE_TITLE : '',
            'organization_name' => defined('PMS_OWNER') && trim((string) PMS_OWNER) !== ''
                ? (string) PMS_OWNER
                : (defined('PMS_SITE_TITLE') ? (string) PMS_SITE_TITLE : ''),
            'site_url' => UrlUtils::canonical(DOCBASE, true),
            'logo' => $logoUrl !== '' ? UrlUtils::absolute($logoUrl) : '',
            'same_as' => $sameAs,
            'breadcrumbs' => array_map(static function ($item) {
                return ['name' => $item['name'], 'url' => UrlUtils::absolute($item['path'])];
            }, $trail)
        ]);
    }

    /**
     * Pure transformation kept public so the output stays testable.
     */
    public function buildGraph(array $data)
    {
        $graph = [];
        $siteUrl = (string) ($data['site_url'] ?? '');

        if (!empty($data['is_home']) && $siteUrl !== '') {
            if (trim((string) ($data['site_name'] ?? '')) !== '') {
                $graph[] = [
                    '@type' => 'WebSite',
                    '@id' => $siteUrl . '#website',
                    'name' => (string) $data['site_name'],
                    'url' => $siteUrl
                ];
            }
            if (trim((string) ($data['organization_name'] ?? '')) !== '') {
                $organization = [
                    '@type' => 'Organization',
                    '@id' => $siteUrl . '#organization',
                    'name' => (string) $data['organization_name'],
                    'url' => $siteUrl
                ];
                if (!empty($data['logo'])) {
                    $organization['logo'] = (string) $data['logo'];
                }
                if (!empty($data['same_as'])) {
                    $organization['sameAs'] = array_values((array) $data['same_as']);
                }
                $graph[] = $organization;
            }
        }

        $items = [];
        foreach ((array) ($data['breadcrumbs'] ?? []) as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            $url = (string) ($item['url'] ?? '');
            if ($name === '' || !preg_match('~^https?://~i', $url)) {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => count($items) + 1,
                'name' => $name,
                'item' => $url
            ];
        }
        if (count($items) >= 2) {
            $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }

        return $graph;
    }

    /**
     * Encode a graph for an inline script element; "<" is escaped so the
     * content can never close the element.
     */
    public function toJson(array $graph)
    {
        if ($graph === []) {
            return '';
        }

        $json = json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return is_string($json) ? $json : '';
    }
}
