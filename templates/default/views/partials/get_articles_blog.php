<?php

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Utils\DateUtils;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\HtmlUtils;

$html = '';

foreach ($articles as $article) {
    $excerptSource = $siteContext->getFormBuilderService()->stripShortcodes((string) $article->text);
    $articleText = HtmlUtils::escape(StrUtils::strtrunc(StrUtils::ripTags($excerptSource), 170));
    $publishDate = (int) ($article->publish_date ?: $article->add_date);
    $path = HtmlUtils::url($article->path);
    $title = HtmlUtils::escape($article->title);
    $tagClasses = [];
    foreach ($article->getTags() as $tagId) {
        $tagId = (int) $tagId;
        if ($tagId > 0) {
            $tagClasses[] = 'tag' . $tagId;
        }
    }
    $tags = $tagClasses ? ' ' . implode(' ', $tagClasses) : '';

    $html .= '<article class="single-blog-post col-lg-' . $gridColumns . $tags
        . '" itemprop="blogPosts" itemscope itemtype="https://schema.org/BlogPosting">'
        . '<link itemprop="mainEntityOfPage" href="' . HtmlUtils::url(UrlUtils::absolute($article->path)) . '">';

    $img = $article->getMainImage('big', false);
    if (!empty($img['path'])) {
        $html .= '<a itemprop="url" href="' . $path . '">'
            . '<figure class="post-featured-thumb img-container mb0" itemprop="image" itemscope itemtype="https://schema.org/ImageObject">'
            . '<img alt="' . $title . '" src="' . HtmlUtils::url($img['path']) . '" itemprop="url" width="'
            . (int) $img['w'] . '" height="' . (int) $img['h'] . '" loading="lazy" decoding="async">'
            . '<meta itemprop="height" content="' . (int) $img['h'] . '">'
            . '<meta itemprop="width" content="' . (int) $img['w'] . '">'
            . '</figure></a>';
    }

    $html .= '<div class="post-content"><a href="' . $path . '"><h2 itemprop="name headline">'
        . $title . '</h2></a><p>' . $articleText . '</p>'
        . '<div class="d-flex justify-content-between align-items-center mt-30"><div class="post-meta">'
        . '<i class="fa-light fa-fw fa-thumbtack"></i><span><time itemprop="dateCreated datePublished dateModified" datetime="'
        . HtmlUtils::escape(date('c', $publishDate)) . '">'
        . HtmlUtils::escape(!PMS_RTL_DIR ? DateUtils::strftime(PMS_DATE_FORMAT, $publishDate) : DateUtils::strftime('%F', $publishDate))
        . '</time></span>'
        . ' <i class="fa-light fa-fw fa-comment"></i> <span>' . (int) $article->num_comments . ' '
        . HtmlUtils::escape(mb_strtolower(StrUtils::countLabel($article->num_comments, $siteContext->texts['COMMENT'] ?? '', $siteContext->texts['COMMENTS'] ?? ''), 'UTF-8')) . '</span>';

    foreach ($article->authors as $author) {
        $html .= ' <i class="fa-light fa-fw fa-user"></i> <span itemprop="creator author publisher">'
            . HtmlUtils::escape($author['login'] ?? '') . '</span>';
    }
    foreach ($article->tags_values as $tagValue) {
        $html .= ' <i class="fa-light fa-fw fa-tag"></i> <span>'
            . HtmlUtils::escape($tagValue['value'] ?? '') . '</span>';
    }

    $html .= '</div><div class="post-link"><a href="' . $path
        . '"><i class="fa-light fa-arrow-right"></i> '
        . HtmlUtils::escape($siteContext->texts['READMORE'] ?? '')
        . '</a></div></div></div></article>';
}

echo $html;
