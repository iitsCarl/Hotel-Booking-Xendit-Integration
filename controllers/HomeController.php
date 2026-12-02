<?php

namespace DevCarl\Controllers;

class HomeController extends PageController
{
    /**
     * Displays the homepage by loading and rendering the corresponding data.
     *
     * @param object $myPage The page object representing the homepage.
     * @param bool $autoRender Whether to automatically render the view (default is true).
     */
    public function view($myPage, $autoRender = true)
    {
        parent::view($myPage, false);
        // The slides shown by the slideshow widget of the top of the page, whose legends carry the h1.
        $this->viewData['slides'] = $myPage->hasWidget('hero', 'slideshow') ? $myPage->getSlides() : [];

        if ($autoRender) {
            $this->render($myPage->getPageTemplate());
        }
    }
}
