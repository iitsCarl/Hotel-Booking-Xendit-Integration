<?php

namespace DevCarl\Models;

use DevCarl\Common\Utils\FileUtils;
use DevCarl\Services\WidgetService;

class Widget
{
    protected $pms_db;
    protected $siteContext;

    public $id;
    public $lang;
    public $title;
    public $subtitle;
    public $showtitle;
    public $pos;
    public $allpages;
    public $pages;
    public $type;
    public $class;
    public $content;
    public $checked = 0;
    public $rank = 0;

    public $images = [];
    public $files = [];

    /**
     * Constructor to initialize the widget.
     *
     * @param Database $db The database connection object.
     */
    public function __construct($db, $siteContext)
    {
        $this->pms_db = $db;
        $this->siteContext = $siteContext;
    }

    /**
     * Populate the properties of the widget with data.
     *
     * @param array $data The data to populate the properties.
     */
    public function populateProperties($data)
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    /**
     * Render the widget content.
     *
     * @return string The rendered widget content.
     */
    public function render()
    {
        $widgetService = is_object($this->siteContext)
            && method_exists($this->siteContext, 'getWidgetService')
            ? $this->siteContext->getWidgetService()
            : null;
        if (!$widgetService instanceof WidgetService) {
            $widgetService = new WidgetService($this->pms_db, $this->siteContext);
        }

        return $widgetService->renderWidget($this);
    }

    /**
     * Retrieves the main file for the widget, either an image or other type.
     *
     * @param bool $isImg Specifies if the file is an image (true) or another type (false).
     * 
     * @return string|null Returns the file path if found, or null if not.
     */
    public function getMainFile($isImg = true)
    {
        $files = $isImg ? $this->images : $this->files;
        $directory = $isImg ? 'big' : 'other';
        foreach ($files as $file) {
            $filename = basename((string) $file['file']);
            if ((int) ($file['id'] ?? 0) <= 0 || $filename === '') {
                continue;
            }
            $path = 'medias/widget/' . $directory . '/' . (int) $file['id'] . '/' . $filename;
            $publicRoot = SYSBASE . 'public/';
            $absolutePath = $publicRoot . $path;
            $servedPath = $isImg ? FileUtils::preferredImagePath($absolutePath) : $absolutePath;
            if (is_file($servedPath)) {
                return FileUtils::publicFileUrl($servedPath);
            }
        }
        return null;
    }

    /**
     * Retrieve images associated with the widget.
     *
     * @param int|null $limit Maximum number of images to return.
     * @param string $size The size of the image ('big' by default).
     * 
     * @return array List of images URLs and labels.
     */
    public function getImages($limit = null, $size = 'big')
    {
        $images = [];
        if (!preg_match('/^[a-z0-9_-]+$/i', (string) $size)) {
            return $images;
        }
        $limit = $limit === null ? null : max(0, min(1000, (int) $limit));
        if ($limit === 0) {
            return $images;
        }
        foreach ($this->images as $image) {
            $imageUrl = 'medias/widget/' . $size . '/' . (int) $image['id'] . '/' . basename((string) $image['file']);
            $publicRoot = SYSBASE . 'public/';
            $absolutePath = $publicRoot . $imageUrl;
            if (is_file($absolutePath)) {
                $servedPath = FileUtils::preferredImagePath($absolutePath);
                $dimensions = @getimagesize($servedPath);
                $images[] = [
                    'url' => FileUtils::publicFileUrl($servedPath),
                    'label' => (string) ($image['label'] ?? ''),
                    'width' => is_array($dimensions) ? (int) $dimensions[0] : 0,
                    'height' => is_array($dimensions) ? (int) $dimensions[1] : 0
                ];
            }
            if ($limit !== null && count($images) >= $limit) {
                break;
            }
        }
        return $images;
    }
}
