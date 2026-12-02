<?php

namespace DevCarl\Models;

use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Utils\StrUtils;

class Article extends Content
{
    public $lang;
    public $title;
    public $subtitle;
    public $title_tag;
    public $alias;
    public $short_text;
    public $descr;
    public $text;
    public $url;
    public $tags;
    public $robots = 'index,follow';
    public $id_page;
    public $users = [];
    public $authors = [];
    public $home = 0;
    public $checked = 0;
    public $rank = 0;
    public $add_date;
    public $edit_date;
    public $publish_date;
    public $unpublish_date;
    public $comment = 0;
    public $rating = 0;
    public $show_langs = [];
    public $hide_langs = [];
    public $path;

    public $tags_values;

    /**
     * Retrieve images associated with the article.
     *
     * @param int|null $limit Maximum number of images to return.
     * @param string $size The size of the image ('big' by default).
     * 
     * @return array List of images URLs and labels.
     */
    public function getImages($limit = null, $size = 'big')
    {
        $images = [];
        if (!in_array($size, ['big', 'medium', 'small'], true)) {
            $size = 'big';
        }
        foreach ($this->images as $image) {
            $imageUrl = 'medias/article/' . $size . '/' . (int) $image['id'] . '/' . basename((string) $image['file']);
            $publicRoot = SYSBASE . 'public/';
            $servedPath = FileUtils::preferredImagePath($publicRoot . $imageUrl);
            if (is_file($servedPath)) {
                $images[] = [
                    'url' => FileUtils::publicFileUrl($servedPath),
                    'label' => (string) ($image['label'] ?? '')
                ];
            }
            if ($limit !== null && count($images) >= $limit) {
                break;
            }
        }
        return $images;
    }

    /**
     * Retrieve videos associated with the article.
     *
     * @param int|null $limit Maximum number of videos to return.
     * 
     * @return array List of videos URLs and labels.
     */
    public function getVideos($limit = null)
    {
        $videos = [];
        foreach ($this->videos as $video) {
            $videoPath = SYSBASE . 'public/medias/article/other/' . (int) $video['id'] . '/' . basename((string) $video['file']);
            if (is_file($videoPath)) {
                $videos[] = [
                    'url' => FileUtils::publicFileUrl($videoPath),
                    'label' => $video['label']
                ];
            }
            if ($limit !== null && count($videos) >= $limit) {
                break;
            }
        }
        return $videos;
    }
    
    /**
     * Populate the article properties with data.
     *
     * @param array $articleData Associative array containing article data.
     */
    public function populateProperties($articleData)
    {
        foreach ($articleData as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    /**
     * Retrieve a short version of the article text.
     *
     * @return string Shortened text or a truncated version of the full text.
     */
    public function getShortText()
    {
        return !empty($this->short_text) ? $this->short_text : StrUtils::strtrunc(StrUtils::ripTags($this->text), 155);
    }

    /**
     * Get tags associated with the article.
     *
     * @return array List of tags.
     */
    public function getTags()
    {
        return !empty($this->tags) ? explode(',', $this->tags) : [];
    }
}
