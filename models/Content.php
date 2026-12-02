<?php

namespace DevCarl\Models;

use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Services\CommentService;

class Content
{
    protected $pms_db;
    protected $commentService;
    protected $siteContext;

    public $id;
    public $comment;
    public $itemComments = [];
    public $num_comments = 0;
    public $images = [];
    public $files = [];
    public $videos = [];

    /**
     * Constructor to initialize the database and website properties.
     *
     * @param object $db The database connection object.
     * @param object|null $siteContext The website object.
     */
    public function __construct($db, $siteContext)
    {
        $this->pms_db = $db;
        $this->siteContext = $siteContext;
    }

    /**
     * Content type naming the media folder (public/medias/{type}/) and the
     * comment item type.
     */
    public function getContentType(): string
    {
        return $this instanceof Article ? 'article' : 'page';
    }

    /**
     * Get the path of the main image for the content.
     *
     * @param string $size The size of the image (e.g., 'big').
     * @param bool $full_url Whether to return the full URL or just the path.
     * @param int $min_w The minimum width required for the image.
     * 
     * @return string The path or URL to the main image, or an empty string if the image width is less than $min_w.
     */
    public function getMainImagePath($size = 'big', $full_url = false, $min_w = 0)
    {
        $imgpath = null;
        $images = $this->images ?? [];

        if (!empty($images)) {
            $row = $images[0];
            $type = $this->getContentType();
            $size = in_array($size, ['big', 'medium', 'small'], true) ? $size : 'big';
            $path = 'medias/' . $type . '/' . $size . '/' . (int) $row['id'] . '/' . basename((string) $row['file']);
            $publicRoot = SYSBASE . 'public/';
            $full_path = FileUtils::preferredImagePath($publicRoot . $path);

            if (file_exists($full_path)) {
                $s = @getimagesize($full_path);
                if (!is_array($s) || $s[0] < $min_w) {
                    return null;
                }
            } else {
                return null;
            }

            $imgpath = FileUtils::publicFileUrl($full_path);

            if ($full_url) {
                $imgpath = UrlUtils::getUrl(true) . $imgpath;
            }
        }
        return $imgpath;
    }

    /**
     * Get the details of the main image including path, label, width, and height.
     *
     * @param string $size The size of the image (e.g., 'big').
     * @param bool $full_url Whether to return the full URL or just the path.
     * 
     * @return array An associative array containing image details such as path, label, width, and height.
     */
    public function getMainImage($size = 'big', $full_url = false)
    {
        $mainImg = ['path' => '', 'label' => '', 'w' => 0, 'h' => 0];
        $images = $this->images ?? [];

        if (!empty($images)) {
            $imgRow = $images[0];
            $type = $this->getContentType();
            $size = in_array($size, ['big', 'medium', 'small'], true) ? $size : 'big';
            $path = 'medias/' . $type . '/' . $size . '/' . (int) $imgRow['id'] . '/' . basename((string) $imgRow['file']);
            $publicRoot = SYSBASE . 'public/';
            $abspath = FileUtils::preferredImagePath($publicRoot . $path);
            if (file_exists($abspath)) {
                $s = @getimagesize($abspath);
                if (!is_array($s)) {
                    return $mainImg;
                }
                $mainImg['w'] = $s[0];
                $mainImg['h'] = $s[1];
                $mainImg['label'] = $imgRow['label'];
                $mainImg['path'] = FileUtils::publicFileUrl($abspath);
                
                if ($full_url) {
                    $mainImg['path'] = UrlUtils::getUrl(true) . $mainImg['path'];
                }
            }
        }
        return $mainImg;
    }
    
    /**
     * Get the details of the main video including path, label, width, and height.
     *
     * @param bool $full_url Whether to return the full URL or just the path.
     * 
     * @return array An associative array containing video details such as path, label.
     */
    public function getMainVideo($full_url = false)
    {
        $mainVid = ['path' => '', 'label' => ''];
        $videos = $this->videos ?? [];

        if (!empty($videos)) {
            $vidRow = $videos[0];
            $type = $this->getContentType();
            $path = 'medias/' . $type . '/other/' . (int) $vidRow['id'] . '/' . basename((string) $vidRow['file']);
            $abspath = SYSBASE . 'public/' . $path;
            if (file_exists($abspath)) {
                $mainVid['label'] = $vidRow['label'];
                $webm_path = SYSBASE . 'public/' . preg_replace('/\.\w+$/', '.webm', $path);
                $mainVid['path'] = FileUtils::publicFileUrl(file_exists($webm_path) ? $webm_path : $abspath);
                
                if ($full_url) {
                    $mainVid['path'] = UrlUtils::getUrl(true) . $mainVid['path'];
                }
            }
        }
        return $mainVid;
    }

    /**
     * Load comments for the current content (e.g., page or article).
     */
    public function loadComments()
    {
        $this->commentService = new CommentService($this->pms_db);
        $itemType = $this->getContentType();
        $this->itemComments = $this->commentService->getComments($itemType, $this->id);
        $this->num_comments = count($this->itemComments);
    }
}
