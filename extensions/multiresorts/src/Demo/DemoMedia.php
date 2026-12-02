<?php

namespace DevCarl\Extensions\Multiresorts\Demo;

use DevCarl\Common\Utils\FileUtils;
use PDO;

/**
 * Photos of the demo content, in demo/photos of the extension, attached to
 * the items of a module as the administration does: one row per language in
 * pm_{module}_file, and the image at the sizes of the module (big, medium,
 * small, from the medias section of its config.xml) in
 * public/medias/{module}/{size}/{file id}/. When the extension is enabled,
 * the photo is copied as it is at every size, and the task mr_demo_photos
 * writes it at the sizes later (DemoPhotoQueue): resizing them all took about
 * a minute on a server, too long for the request that enables it.
 */
final class DemoMedia
{
    private const SIZES = ['big', 'medium', 'small'];

    /** @var PDO */
    private $db;
    /** @var string Root of the site, with a trailing slash. */
    private $siteRoot;
    /** @var string Folder of the demo photos, with a trailing slash. */
    private $photos;
    /** @var array<string,array<string,array{int,int}>> Module => size => [width, height]. */
    private $sizes = [];
    /** @var bool Photos copied as they are, and written at their sizes by the task mr_demo_photos. */
    private $deferred;

    public function __construct(PDO $db, string $siteRoot, string $photos, bool $deferred = true)
    {
        $this->db = $db;
        $this->deferred = $deferred;
        $this->siteRoot = rtrim(str_replace('\\', '/', $siteRoot), '/') . '/';
        $this->photos = rtrim(str_replace('\\', '/', $photos), '/') . '/';
    }

    /**
     * Whether the demo photo exists.
     */
    public function has(string $key): bool
    {
        return preg_match('/^[a-z0-9-]+$/', $key) === 1 && is_file($this->photos . $key . '.jpg');
    }

    /**
     * Attach demo photos to an item, after those it has, in every language.
     *
     * @param string[] $keys Names of the photos in demo/photos, without extension.
     * @param int[] $languages Language ids.
     * @return int Photos attached.
     */
    public function attach(string $module, int $itemId, array $keys, array $languages): int
    {
        $this->assertModule($module);
        $table = 'pm_' . $module . '_file';
        $rank = (int) $this->scalar('SELECT COALESCE(MAX(`rank`), 0) FROM ' . $table . ' WHERE id_item = :item', [':item' => $itemId]);
        $insert = $this->db->prepare(
            'INSERT INTO ' . $table . ' (id, lang, id_item, home, checked, `rank`, file, label, type)'
            . ' VALUES (:id, :lang, :item, 0, 1, :rank, :file, :label, :type)'
        );
        $attached = 0;
        foreach ($keys as $key) {
            if (!$this->has($key)) {
                continue;
            }
            $id = (int) $this->scalar('SELECT COALESCE(MAX(id), 0) + 1 FROM ' . $table, []);
            $file = 'demo-' . $key . '.jpg';
            if (!$this->write($module, $id, $this->photos . $key . '.jpg', $file)) {
                continue;
            }
            $rank++;
            foreach ($languages as $language) {
                $insert->execute([':id' => $id, ':lang' => (int) $language, ':item' => $itemId, ':rank' => $rank, ':file' => $file, ':label' => '', ':type' => 'image']);
            }
            $attached++;
        }

        return $attached;
    }

    /**
     * Photos of an item, by the convention of demo/photos: the key alone
     * ("room-4") and its numbered photos ("hotel-4-1", "hotel-4-2"…).
     *
     * @return string[] In their order.
     */
    public function keys(string $prefix): array
    {
        $keys = [];
        foreach (glob($this->photos . '*.jpg') ?: [] as $path) {
            $key = basename($path, '.jpg');
            if (preg_match('/^' . preg_quote($prefix, '/') . '(-\d+)?$/', $key)) {
                $keys[] = $key;
            }
        }
        natsort($keys);

        return array_values($keys);
    }

    /**
     * Remove the photos of an item. The files of the demo are deleted; the
     * others (samples shipped with DevCarl CMS) stay on disk, unused, unless
     * $allFiles (the demo site replacing photos it has no licence for).
     */
    public function detach(string $module, int $itemId, bool $allFiles = false): void
    {
        $this->assertModule($module);
        $table = 'pm_' . $module . '_file';
        $select = $this->db->prepare('SELECT DISTINCT id, file FROM ' . $table . ' WHERE id_item = :item');
        $select->execute([':item' => $itemId]);
        foreach ($select->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $name = basename((string) $row['file']);
            if ($name === '' || (!$allFiles && strpos($name, 'demo-') !== 0)) {
                continue;
            }
            foreach (self::SIZES as $size) {
                $folder = $this->siteRoot . 'public/medias/' . $module . '/' . $size . '/' . (int) $row['id'] . '/';
                foreach ([$name, pathinfo($name, PATHINFO_FILENAME) . '.webp'] as $file) {
                    if (is_file($folder . $file)) {
                        unlink($folder . $file);
                    }
                }
                if (is_dir($folder) && (glob($folder . '*') ?: []) === []) {
                    rmdir($folder);
                }
            }
        }
        $this->db->prepare('DELETE FROM ' . $table . ' WHERE id_item = :item')->execute([':item' => $itemId]);
    }

    /**
     * Sizes of the images of a module, from the config.xml of the extension
     * or of DevCarl CMS.
     *
     * @return array<string,array{int,int}>
     */
    public function sizes(string $module): array
    {
        if (isset($this->sizes[$module])) {
            return $this->sizes[$module];
        }
        $sizes = ['big' => [1920, 1280], 'medium' => [800, 600], 'small' => [400, 300]];
        foreach ([dirname(__DIR__, 2) . '/admin/modules/', $this->siteRoot . 'admin/modules/'] as $folder) {
            $config = $folder . $module . '/config.xml';
            if (!is_file($config)) {
                continue;
            }
            $xml = @simplexml_load_file($config);
            if ($xml !== false && isset($xml->medias)) {
                foreach (self::SIZES as $size) {
                    if (isset($xml->medias->{$size})) {
                        $sizes[$size] = [(int) $xml->medias->{$size}['maxw'], (int) $xml->medias->{$size}['maxh']];
                    }
                }
            }
            break;
        }

        return $this->sizes[$module] = $sizes;
    }

    /**
     * A photo of the demo written at the sizes of its module, with its WebP
     * copies, over the copy made when the extension was enabled. Nothing is
     * written for a photo removed since.
     */
    public function resize(string $module, int $id, string $source, string $file): bool
    {
        $this->assertModule($module);
        $kept = $this->scalar('SELECT COUNT(*) FROM pm_' . $module . '_file WHERE id = :id AND file = :file', [':id' => $id, ':file' => $file]);
        if ((int) $kept === 0) {
            return true;
        }
        foreach ($this->sizes($module) as $size => [$width, $height]) {
            $folder = $this->siteRoot . 'public/medias/' . $module . '/' . $size . '/' . $id . '/';
            if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
                return false;
            }
            if (FileUtils::imgResize($source, $folder, $width, $height, null, $file) === false) {
                return false;
            }
        }

        return true;
    }

    private function write(string $module, int $id, string $source, string $file): bool
    {
        if (!$this->deferred) {
            foreach ($this->sizes($module) as $size => [$width, $height]) {
                $folder = $this->siteRoot . 'public/medias/' . $module . '/' . $size . '/' . $id . '/';
                if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
                    return false;
                }
                if (FileUtils::imgResize($source, $folder, $width, $height, null, $file) === false) {
                    return false;
                }
            }

            return true;
        }

        // The photo as it is at every size, shown at once; the task writes it at its sizes.
        foreach (array_keys($this->sizes($module)) as $size) {
            $folder = $this->siteRoot . 'public/medias/' . $module . '/' . $size . '/' . $id . '/';
            if ((!is_dir($folder) && !mkdir($folder, 0755, true)) || !copy($source, $folder . $file)) {
                return false;
            }
        }
        (new DemoPhotoQueue($this->db))->add(['module' => $module, 'id' => $id, 'source' => $source, 'file' => $file]);

        return true;
    }

    private function assertModule(string $module): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $module)) {
            throw new \InvalidArgumentException('Invalid module.');
        }
    }

    private function scalar(string $sql, array $params)
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }
}
