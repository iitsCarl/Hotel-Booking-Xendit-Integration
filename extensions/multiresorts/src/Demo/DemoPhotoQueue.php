<?php

namespace DevCarl\Extensions\Multiresorts\Demo;

use DevCarl\Common\Services\OptionStore;

/**
 * Photos of the demo content copied as they are when the extension is
 * enabled, waiting to be written at the sizes of their module by the task
 * mr_demo_photos (DemoPhotoTasks): resizing some sixty photos, with their
 * WebP copies, took about a minute on a server, too long for the request that
 * enables the extension.
 */
final class DemoPhotoQueue
{
    public const SCOPE = '_multiresorts_demo';
    public const NAME = 'photos';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param array{module:string,id:int,source:string,file:string} $photo
     */
    public function add(array $photo): void
    {
        $store = new OptionStore($this->db);
        $queue = $store->get(self::SCOPE, self::NAME, []);
        $queue = is_array($queue) ? $queue : [];
        $queue[] = $photo;
        $store->set(self::SCOPE, self::NAME, $queue);
    }

    /**
     * The next photos to write at their sizes, taken out of the queue.
     *
     * @return array<int,array{module:string,id:int,source:string,file:string}>
     */
    public function take(int $count): array
    {
        $store = new OptionStore($this->db);
        $queue = $store->get(self::SCOPE, self::NAME, []);
        if (!is_array($queue) || $queue === []) {
            return [];
        }
        [$taken, $rest] = self::split($queue, $count);
        if ($rest === []) {
            $store->delete(self::SCOPE, self::NAME);
        } else {
            $store->set(self::SCOPE, self::NAME, $rest);
        }

        return $taken;
    }

    public function count(): int
    {
        $queue = (new OptionStore($this->db))->get(self::SCOPE, self::NAME, []);

        return is_array($queue) ? count($queue) : 0;
    }

    /**
     * The first photos of a queue, and those left, keeping only well-formed entries.
     *
     * @param array<int,mixed> $queue
     * @return array{0:array<int,array{module:string,id:int,source:string,file:string}>,1:array<int,array{module:string,id:int,source:string,file:string}>}
     */
    public static function split(array $queue, int $count): array
    {
        $valid = array_values(array_filter($queue, static function ($photo): bool {
            return is_array($photo)
                && is_string($photo['module'] ?? null) && preg_match('/^[a-z][a-z0-9_]*$/', $photo['module'])
                && is_int($photo['id'] ?? null) && $photo['id'] > 0
                && is_string($photo['source'] ?? null) && $photo['source'] !== ''
                && is_string($photo['file'] ?? null) && preg_match('/^demo-[a-z0-9-]+\.jpg$/', $photo['file']);
        }));

        return [array_slice($valid, 0, max(0, $count)), array_slice($valid, max(0, $count))];
    }
}
