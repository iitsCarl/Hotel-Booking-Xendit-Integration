<?php

namespace DevCarl\Extensions\Multiresorts\Media;

/**
 * Player of a YouTube or Vimeo video, from the address a user pastes: the
 * page of the video, its short link or its player. The YouTube player is the
 * one that sets no cookie before the video plays (youtube-nocookie.com).
 * Any other address gives no player.
 */
final class VideoEmbed
{
    public const YOUTUBE = 'youtube';
    public const VIMEO = 'vimeo';

    /**
     * @return array{provider:string,id:string,embed:string}|null
     */
    public static function parse(string $url): ?array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 500) {
            return null;
        }
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host']) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', (string) $parts['host']) ?? '');
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);

        $youtube = null;
        if ($host === 'youtu.be' && preg_match('~^/([A-Za-z0-9_-]{11})(/|$)~', $path, $match)) {
            $youtube = $match[1];
        } elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch' && is_string($query['v'] ?? null) && preg_match('/^[A-Za-z0-9_-]{11}$/', $query['v'])) {
                $youtube = $query['v'];
            } elseif (preg_match('~^/(embed|shorts|live|v)/([A-Za-z0-9_-]{11})(/|$)~', $path, $match)) {
                $youtube = $match[2];
            }
        }
        if ($youtube !== null) {
            return ['provider' => self::YOUTUBE, 'id' => $youtube, 'embed' => 'https://www.youtube-nocookie.com/embed/' . $youtube . '?rel=0'];
        }

        if ($host === 'vimeo.com' && preg_match('~^/(?:channels/[^/]+/|video/)?(\d{5,12})(?:/([0-9a-f]{6,20}))?/?$~', $path, $match)) {
            return self::vimeo($match[1], $match[2] ?? '');
        }
        if ($host === 'player.vimeo.com' && preg_match('~^/video/(\d{5,12})/?$~', $path, $match)) {
            return self::vimeo($match[1], is_string($query['h'] ?? null) && preg_match('/^[0-9a-f]{6,20}$/', $query['h']) ? $query['h'] : '');
        }

        return null;
    }

    /**
     * Name of the provider, for the notice under the player.
     */
    public static function providerName(string $provider): string
    {
        return $provider === self::VIMEO ? 'Vimeo' : 'YouTube';
    }

    /**
     * @return array{provider:string,id:string,embed:string}
     */
    private static function vimeo(string $id, string $hash): array
    {
        return ['provider' => self::VIMEO, 'id' => $id, 'embed' => 'https://player.vimeo.com/video/' . $id . '?dnt=1' . ($hash !== '' ? '&h=' . $hash : '')];
    }
}
