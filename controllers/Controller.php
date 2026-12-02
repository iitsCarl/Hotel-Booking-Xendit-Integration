<?php

namespace DevCarl\Controllers;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\RecaptchaVerifier;
use DevCarl\Services\SiteContext;

class Controller
{
    protected $pms_db;
    protected $viewData = [];
    protected $assets;

    /**
     * Constructor for the Controller class.
     * Initializes the database connection.
     *
     * @param Database $db Database connection object.
     */
    public function __construct($db)
    {
        $this->pms_db = $db;
        SiteContext::get($db);
    }

    /**
     * Renders a view with associated data and includes the layout structure.
     *
     * @param string $view The name of the view file to render.
     */
    public function render($view)
    {
        $this->viewData['csrf_token'] = Csrf::generateToken();
        $formBuilder = SiteContext::get()->getFormBuilderService();
        foreach (['myPage', 'myArticle', 'myItem'] as $contentKey) {
            if (
                isset($this->viewData[$contentKey])
                && is_object($this->viewData[$contentKey])
                && is_string($this->viewData[$contentKey]->text ?? null)
            ) {
                // Sanitizing here, only for the displayed content, avoids a DOM
                // parse per catalogue item on every request. Shortcodes are
                // expanded afterwards because they emit trusted form markup.
                $renderedContent = clone $this->viewData[$contentKey];
                $renderedContent->text = $formBuilder->renderShortcodes(
                    HtmlUtils::sanitizeRichText($renderedContent->text)
                );
                $this->viewData[$contentKey] = $renderedContent;
            }
        }

        extract($this->viewData, EXTR_SKIP);
        ob_start();
        $viewPath = UrlUtils::getFromTemplate('views/' . $view . '.php', false);
        if(is_file($viewPath))
            require $viewPath;
        else
        UrlUtils::err404('View ' . $view . ' not found');

        $content = ob_get_clean();
        require UrlUtils::getFromTemplate('views/partials/head.php', false);
        require UrlUtils::getFromTemplate('views/partials/header.php', false);
        echo $content;
        require UrlUtils::getFromTemplate('views/partials/footer.php', false);
    }

    /**
     * Compatibility helper for custom front controllers.
     */
    protected function loadModel($model)
    {
        return new $model($this->pms_db);
    }

    /**
     * Compatibility helper for custom front controllers.
     */
    protected function verifyRecaptcha($response, $remoteAddress = '')
    {
        return RecaptchaVerifier::verify($response, $remoteAddress);
    }
}
