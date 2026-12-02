<?php

namespace DevCarl\Extensions\Multiresorts\Demo;

use PDO;

/**
 * Scheduled task (php bin/devcarl cron, every minute): the photos of the demo
 * content, copied as they are when the extension was enabled, written at the
 * sizes of their module with their WebP copies, a few at each run. The site
 * shows them from the start, heavier until then. Nothing to do once the queue
 * is empty.
 */
final class DemoPhotoTasks
{
    public const NAME = 'mr_demo_photos';
    public const INTERVAL = 1;
    /** About ten seconds of work on a server at each run. */
    public const BATCH = 12;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function optimize(): void
    {
        if (!$this->db instanceof PDO) {
            return;
        }
        $photos = (new DemoPhotoQueue($this->db))->take(self::BATCH);
        if ($photos === []) {
            return;
        }
        $siteRoot = defined('SYSBASE') ? SYSBASE : dirname(__DIR__, 4) . '/';
        $media = new DemoMedia($this->db, $siteRoot, dirname(__DIR__, 2) . '/demo/photos', false);
        foreach ($photos as $photo) {
            if (!$media->resize($photo['module'], $photo['id'], $photo['source'], $photo['file'])) {
                error_log('Multiresorts: the demo photo ' . $photo['file'] . ' could not be written at its sizes.');
            }
        }
    }
}
