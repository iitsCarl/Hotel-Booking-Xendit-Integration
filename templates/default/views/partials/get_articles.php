<?php

use DevCarl\Common\Utils\HtmlUtils;

$html = '';

foreach ($articles as $article) {
    $tagClasses = [];
    foreach ($article->getTags() as $tagId) {
        $tagId = (int) $tagId;
        if ($tagId > 0) {
            $tagClasses[] = 'tag' . $tagId;
        }
    }
    $tags = $tagClasses ? ' ' . implode(' ', $tagClasses) : '';
    $path = HtmlUtils::url($article->path);
    $title = HtmlUtils::escape($article->title);

    $html .= '<article class="col-lg-' . $grid . ' col-md-6 over isotopeItem' . $tags
        . '" itemscope itemtype="https://schema.org/Article">'
        . '<div class="project-item-card">'
        . '<a itemprop="url" href="' . $path . '" class="d-block popup-link img-container md">';

    $img = $article->getMainImage('medium', false);
    if (!empty($img['path'])) {
        $html .= '<img alt="' . $title . '" src="' . HtmlUtils::url($img['path'])
            . '" width="' . (int) $img['w'] . '" height="' . (int) $img['h']
            . '" loading="lazy" decoding="async">';
    }

    $html .= '</a><div class="contents">'
        . '<a itemprop="url" href="' . $path . '" class="project-link"><i class="fa-light fa-plus"></i></a>'
        . '<span>' . HtmlUtils::escape($article->subtitle) . '</span>'
        . '<h3><a href="' . $path . '">' . $title . '</a></h3>'
        . '</div></div></article>';
}

echo $html;
